<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrOrganizationSetting;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Hr\Connectors\RecruitmentConnectorRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class HrSettingsController extends Controller
{
    public function __construct(
        private readonly RecruitmentConnectorRegistry $connectorRegistry
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $org = $user->organization;

        $setting = HrOrganizationSetting::query()->firstOrCreate(
            ['organization_id' => $org->id],
            [
                'company_display_name' => $org->name,
                'primary_color' => '#059669',
                'secondary_color' => '#0f172a',
                'subscription_status' => 'active',
            ]
        );

        $roles = Role::query()
            ->with('permissions:id,slug,name')
            ->where(function ($q) use ($org): void {
                $q->where('organization_id', $org->id)
                    ->orWhereIn('slug', ['hr_admin', 'dept_manager', 'hr_recruiter', 'recruitment_manager', 'employee']);
            })
            ->orderBy('name')
            ->get();

        $availablePermissions = Permission::query()
            ->where(function ($q): void {
                $q->where('slug', 'like', 'hr.%')
                    ->orWhere('slug', 'like', 'employee.%');
            })
            ->orderBy('slug')
            ->get(['id', 'slug', 'name']);

        $connectors = $this->connectorRegistry->ensureDefaultConnections($org);

        return response()->json([
            'data' => $this->formatSetting($setting),
            'roles' => $roles,
            'available_permissions' => $availablePermissions,
            'connectors' => $connectors,
        ]);
    }

    public function updateBranding(Request $request): JsonResponse
    {
        $org = $request->user()->organization;

        $validated = $request->validate([
            'company_display_name' => ['nullable', 'string', 'max:160'],
            'company_tagline' => ['nullable', 'string', 'max:200'],
            'primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'signatory_name' => ['nullable', 'string', 'max:120'],
            'signatory_title' => ['nullable', 'string', 'max:120'],
            'company_address' => ['nullable', 'string', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:80'],
            'logo' => ['nullable', 'image', 'max:2048'],
        ]);

        $setting = HrOrganizationSetting::query()->firstOrCreate(
            ['organization_id' => $org->id],
            ['company_display_name' => $org->name]
        );

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('hr-logos/' . $org->id, 'public');
            $validated['logo_path'] = $path;
        }
        unset($validated['logo']);

        $setting->update($validated);

        return response()->json([
            'data' => $this->formatSetting($setting->fresh()),
        ]);
    }

    public function storeRole(Request $request): JsonResponse
    {
        $org = $request->user()->organization;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'permission_slugs' => ['required', 'array', 'min:1'],
            'permission_slugs.*' => ['required', 'string'],
        ]);

        $slug = 'hr_custom_' . Str::slug($validated['name'], '_') . '_' . substr((string) Str::uuid(), 0, 6);

        $role = Role::query()->create([
            'organization_id' => $org->id,
            'name' => trim($validated['name']),
            'slug' => $slug,
            'description' => $validated['description'] ?? 'Custom HR desk access role.',
            'is_system' => false,
        ]);

        // Only attach safe HR/employee permissions (never allow privilege escalation to super-admin permissions)
        $permIds = Permission::query()
            ->whereIn('slug', $validated['permission_slugs'])
            ->where(function ($q): void {
                $q->where('slug', 'like', 'hr.%')
                    ->orWhere('slug', 'like', 'employee.%');
            })
            ->pluck('id')
            ->all();

        $role->permissions()->sync($permIds);

        return response()->json([
            'data' => $role->load('permissions:id,slug,name'),
        ], 201);
    }

    /**
     * Tenant submits an activation/renewal request to Aprilo Infotech Super Admin
     * when their demo or subscription has expired.
     */
    public function requestActivation(Request $request): JsonResponse
    {
        $org = $request->user()->organization;

        $validated = $request->validate([
            'note' => ['required', 'string', 'min:10', 'max:1500'],
        ]);

        $setting = HrOrganizationSetting::query()->firstOrCreate(
            ['organization_id' => $org->id],
            ['company_display_name' => $org->name]
        );

        $setting->update([
            'activation_request_status' => 'pending',
            'activation_request_note' => trim($validated['note']),
            'activation_requested_at' => now(),
        ]);

        return response()->json([
            'data' => $this->formatSetting($setting->fresh()),
            'message' => 'Activation request submitted to Aprilo Infotech Super Admin.',
        ]);
    }

    /**
     * Super Admin responds to a tenant's activation request, leaves a message visible
     * inside the expiry overlay, and optionally activates/extends access.
     */
    public function superAdminRespond(Request $request, string $organizationId): JsonResponse
    {
        if (! $request->user()->isSuperAdmin()) {
            abort(403, 'Only Aprilo Infotech Super Admin can respond to activation requests.');
        }

        $validated = $request->validate([
            'super_admin_response_message' => ['required', 'string', 'max:1500'],
            'subscription_status' => ['nullable', 'in:active,demo_active,demo_expired,suspended'],
            'activation_request_status' => ['nullable', 'in:pending,approved,rejected'],
            'extend_demo_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $setting = HrOrganizationSetting::query()->firstOrCreate(
            ['organization_id' => $organizationId]
        );

        $updates = [
            'super_admin_response_message' => trim($validated['super_admin_response_message']),
            'super_admin_responded_at' => now(),
        ];

        if (! empty($validated['subscription_status'])) {
            $updates['subscription_status'] = $validated['subscription_status'];
        }
        if (! empty($validated['activation_request_status'])) {
            $updates['activation_request_status'] = $validated['activation_request_status'];
        }
        if (! empty($validated['extend_demo_days'])) {
            $updates['subscription_status'] = 'demo_active';
            $updates['demo_expires_at'] = now()->addDays((int) $validated['extend_demo_days']);
        }

        $setting->update($updates);

        return response()->json([
            'data' => $this->formatSetting($setting->fresh()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function formatSetting(HrOrganizationSetting $setting): array
    {
        return [
            'id' => $setting->id,
            'organization_id' => $setting->organization_id,
            'company_display_name' => $setting->company_display_name,
            'company_tagline' => $setting->company_tagline,
            'logo_path' => $setting->logo_path,
            'logo_url' => $setting->logo_path ? Storage::disk('public')->url($setting->logo_path) : null,
            'primary_color' => $setting->primary_color ?: '#059669',
            'secondary_color' => $setting->secondary_color ?: '#0f172a',
            'signatory_name' => $setting->signatory_name,
            'signatory_title' => $setting->signatory_title,
            'company_address' => $setting->company_address,
            'registration_number' => $setting->registration_number,
            'subscription_status' => $setting->subscription_status,
            'demo_expires_at' => $setting->demo_expires_at?->toIso8601String(),
            'is_demo_expired' => $setting->isDemoExpired(),
            'activation_request_status' => $setting->activation_request_status,
            'activation_request_note' => $setting->activation_request_note,
            'activation_requested_at' => $setting->activation_requested_at?->toIso8601String(),
            'super_admin_response_message' => $setting->super_admin_response_message,
            'super_admin_responded_at' => $setting->super_admin_responded_at?->toIso8601String(),
        ];
    }
}
