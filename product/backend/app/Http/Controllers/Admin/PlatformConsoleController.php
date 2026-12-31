<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Platform\PlatformExtension;
use App\Models\Platform\PlatformLicence;
use App\Models\Platform\PlatformTenantProfile;
use App\Models\Product;
use App\Services\Platform\LicenceIssuer;
use App\Services\Platform\TenantCodeService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PlatformConsoleController extends Controller
{
    public function __construct(
        private readonly LicenceIssuer $issuer,
        private readonly TenantCodeService $tenantCodes,
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeSuper($request);

        $product = Product::where('slug', 'aprilo-dineflow')->first();

        return view('admin.super.platform.index', [
            'product' => $product,
            'plans' => $product ? Plan::where('product_id', $product->id)->orderBy('sort_order')->get() : collect(),
            'tenants' => PlatformTenantProfile::orderBy('tenant_code')->limit(200)->get(),
            'licences' => PlatformLicence::with('organization')->orderByDesc('created_at')->limit(100)->get(),
            'extensions' => PlatformExtension::withCount('versions')->orderBy('extension_code')->get(),
            'organizations' => Organization::orderBy('name')->limit(500)->get(['id', 'name']),
        ]);
    }

    public function registerTenant(Request $request): RedirectResponse
    {
        $this->authorizeSuper($request);
        $data = $request->validate([
            'organization_id' => ['required', 'uuid', 'exists:organizations,id'],
            'business_name' => ['required', 'string', 'max:255'],
            'deployment_tier' => ['nullable', 'in:shared,dedicated'],
        ]);

        $profile = $this->tenantCodes->ensureProfile(Organization::findOrFail($data['organization_id']), $data);

        return back()->with('status', "Tenant {$profile->tenant_code} registered.");
    }

    public function issueLicence(Request $request): RedirectResponse
    {
        $this->authorizeSuper($request);
        $data = $request->validate([
            'organization_id' => ['required', 'uuid', 'exists:organizations,id'],
            'plan_slug' => ['required', 'string', 'exists:plans,slug'],
        ]);

        $product = Product::where('slug', 'aprilo-dineflow')->first();
        $plan = $product ? Plan::where('slug', $data['plan_slug'])->where('product_id', $product->id)->first() : null;
        if (! $plan) {
            return back()->withErrors(['plan_slug' => 'Plan does not belong to DineFlow (or product not seeded).']);
        }

        $licence = $this->issuer->issue(
            Organization::findOrFail($data['organization_id']),
            $product,
            $plan,
            actorUserId: (string) $request->user()->id,
        );

        return back()->with('status', "Licence v{$licence->licence_version} issued ({$licence->licence_key}).");
    }

    public function revokeLicence(Request $request, PlatformLicence $licence): RedirectResponse
    {
        $this->authorizeSuper($request);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->issuer->revoke($licence, $data['reason'], (string) $request->user()->id);

        return back()->with('status', 'Licence revoked.');
    }

    private function authorizeSuper(Request $request): void
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Super admin access required.');
    }
}
