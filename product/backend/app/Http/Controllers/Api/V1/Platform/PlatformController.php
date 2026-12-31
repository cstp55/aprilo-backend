<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Platform\PlatformExtension;
use App\Models\Platform\PlatformLicence;
use App\Models\Platform\PlatformTenantProfile;
use App\Models\Product;
use App\Services\Platform\Ed25519LicenceSigner;
use App\Services\Platform\LicenceIssuer;
use App\Services\Platform\TenantCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Aprilo Platform control-plane API (v1). Two audiences:
 *  - Super admins (Sanctum): tenants, licences, extensions.
 *  - Application planes (service token): keyring + signed snapshot pull.
 */
class PlatformController extends Controller
{
    public function __construct(
        private readonly LicenceIssuer $issuer,
        private readonly TenantCodeService $tenantCodes,
        private readonly Ed25519LicenceSigner $signer,
    ) {}

    /** Public keyring for offline verification (no secrets). */
    public function keys(): JsonResponse
    {
        return $this->ok(['keys' => $this->signer->publicKeyring(), 'algorithm' => 'Ed25519']);
    }

    /** Service-token authenticated pull of the latest signed licence for a tenant. */
    public function snapshot(Request $request, string $tenantCode): JsonResponse
    {
        $expected = (string) config('platform_control.service_tokens.dineflow_pull_token');
        $given = (string) $request->bearerToken();
        if ($expected === '' || ! hash_equals($expected, $given)) {
            return $this->fail('UNAUTHORIZED', 'Invalid service token.', 401);
        }

        $profile = PlatformTenantProfile::where('tenant_code', $tenantCode)->first();
        if (! $profile) {
            return $this->fail('TENANT_NOT_FOUND', 'Unknown tenant.', 404);
        }

        $licence = PlatformLicence::query()
            ->where('organization_id', $profile->organization_id)
            ->whereHas('product', fn ($q) => $q->where('slug', 'aprilo-dineflow'))
            ->orderByDesc('licence_version')
            ->first();

        if (! $licence) {
            return $this->fail('LICENCE_NOT_FOUND', 'No licence issued.', 404);
        }

        return $this->ok($this->issuer->envelope($licence));
    }

    public function tenants(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessSuper($request)) {
            return $deny;
        }

        $rows = PlatformTenantProfile::query()->orderBy('tenant_code')->paginate(25);

        return $this->ok($rows->items(), ['total' => $rows->total(), 'page' => $rows->currentPage()]);
    }

    public function registerTenant(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessSuper($request)) {
            return $deny;
        }

        $data = $request->validate([
            'organization_id' => ['required', 'uuid', 'exists:organizations,id'],
            'business_name' => ['required', 'string', 'max:255'],
            'primary_contact_email' => ['nullable', 'email'],
            'primary_contact_phone' => ['nullable', 'string', 'max:32'],
            'deployment_tier' => ['nullable', 'in:shared,dedicated'],
        ]);

        $org = Organization::findOrFail($data['organization_id']);
        $profile = $this->tenantCodes->ensureProfile($org, $data);

        return $this->ok($profile, [], 201);
    }

    public function issueLicence(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessSuper($request)) {
            return $deny;
        }

        $data = $request->validate([
            'organization_id' => ['required', 'uuid', 'exists:organizations,id'],
            'plan_slug' => ['required', 'string', 'exists:plans,slug'],
        ]);

        $product = Product::where('slug', 'aprilo-dineflow')->first();
        if (! $product) {
            return $this->fail('PRODUCT_NOT_SEEDED', 'DineFlow product is not seeded.', 422);
        }
        $plan = Plan::where('slug', $data['plan_slug'])->where('product_id', $product->id)->first();
        if (! $plan) {
            return $this->fail('PLAN_MISMATCH', 'Plan does not belong to DineFlow.', 422);
        }

        $licence = $this->issuer->issue(
            Organization::findOrFail($data['organization_id']),
            $product,
            $plan,
            actorUserId: (string) $request->user()->id,
        );

        return $this->ok($this->issuer->envelope($licence), ['licence_key' => $licence->licence_key], 201);
    }

    public function revokeLicence(Request $request, string $licenceId): JsonResponse
    {
        if ($deny = $this->denyUnlessSuper($request)) {
            return $deny;
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $licence = PlatformLicence::findOrFail($licenceId);
        $this->issuer->revoke($licence, $data['reason'], (string) $request->user()->id);

        return $this->ok(['status' => $licence->fresh()->status]);
    }

    public function extensions(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessSuper($request)) {
            return $deny;
        }

        return $this->ok(PlatformExtension::query()->with('versions')->orderBy('extension_code')->get());
    }

    private function denyUnlessSuper(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->isSuperAdmin()) {
            return $this->fail('FORBIDDEN', 'Super admin access required.', 403);
        }

        return null;
    }

    private function ok(mixed $data, array $meta = [], int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data, 'meta' => (object) $meta], $status);
    }

    private function fail(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status);
    }
}
