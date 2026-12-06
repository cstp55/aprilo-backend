<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrAsset;
use App\Models\HrAssetEvent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AssetManagementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $search = trim((string) $request->query('search', ''));
        $category = trim((string) $request->query('category', ''));
        $status = trim((string) $request->query('status', ''));
        $perPage = max(10, min(100, (int) $request->query('per_page', 20)));

        $query = HrAsset::query()
            ->with(['assignee:id,name,email', 'vendor:id,name', 'department:id,name'])
            ->where('organization_id', $orgId);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('asset_code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('serial_number', 'like', "%{$search}%")
                    ->orWhere('manufacturer', 'like', "%{$search}%");
            });
        }

        if ($category !== '' && $category !== 'all') {
            $query->where('category', $category);
        }

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $paginated = $query->latest()->paginate($perPage);

        // Real SQL Aggregations
        $totals = DB::table('hr_assets')
            ->where('organization_id', $orgId)
            ->selectRaw("
                COUNT(*) as total_assets,
                SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END) as assigned_count,
                SUM(CASE WHEN status = 'in_stock' THEN 1 ELSE 0 END) as in_stock_count,
                SUM(CASE WHEN status = 'under_maintenance' THEN 1 ELSE 0 END) as maintenance_count,
                COALESCE(SUM(purchase_cost), 0) as total_purchase_cost,
                COALESCE(SUM(current_book_value), 0) as total_book_value
            ")
            ->first();

        $byCategory = DB::table('hr_assets')
            ->where('organization_id', $orgId)
            ->selectRaw('category, COUNT(*) as count, COALESCE(SUM(current_book_value), 0) as book_value')
            ->groupBy('category')
            ->orderByDesc('count')
            ->get();

        $employees = User::query()
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'email']);

        return response()->json([
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
            ],
            'analytics' => [
                'total_assets' => (int) ($totals->total_assets ?? 0),
                'assigned_count' => (int) ($totals->assigned_count ?? 0),
                'in_stock_count' => (int) ($totals->in_stock_count ?? 0),
                'maintenance_count' => (int) ($totals->maintenance_count ?? 0),
                'total_purchase_cost' => (int) ($totals->total_purchase_cost ?? 0),
                'total_book_value' => (int) ($totals->total_book_value ?? 0),
                'by_category' => $byCategory,
            ],
            'employees' => $employees,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'in:it_equipment,mobile_devices,office_equipment,furniture,network_equipment,facilities,software_assets,other'],
            'manufacturer' => ['nullable', 'string', 'max:100'],
            'model_name' => ['nullable', 'string', 'max:120'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'purchase_date' => ['nullable', 'date'],
            'purchase_cost' => ['nullable', 'integer', 'min:0'],
            'warranty_expiry_date' => ['nullable', 'date'],
            'location' => ['nullable', 'string', 'max:120'],
            'condition' => ['nullable', 'in:new,good,fair,damaged'],
            'vendor_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $asset = DB::transaction(function () use ($orgId, $request, $validated): HrAsset {
            $seq = HrAsset::query()->where('organization_id', $orgId)->count() + 1001;
            $cost = (int) ($validated['purchase_cost'] ?? 0);

            $asset = HrAsset::query()->create([
                'organization_id' => $orgId,
                'asset_code' => 'AST-' . $seq,
                'name' => trim($validated['name']),
                'category' => $validated['category'],
                'manufacturer' => $validated['manufacturer'] ?? null,
                'model_name' => $validated['model_name'] ?? null,
                'serial_number' => $validated['serial_number'] ?? null,
                'purchase_date' => $validated['purchase_date'] ?? now()->toDateString(),
                'purchase_cost' => $cost,
                'current_book_value' => $cost,
                'warranty_expiry_date' => $validated['warranty_expiry_date'] ?? null,
                'location' => $validated['location'] ?? 'Head Office',
                'condition' => $validated['condition'] ?? 'new',
                'status' => 'in_stock',
                'vendor_id' => $validated['vendor_id'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            HrAssetEvent::query()->create([
                'organization_id' => $orgId,
                'asset_id' => $asset->id,
                'actor_user_id' => $request->user()->id,
                'event_type' => 'registered',
                'from_status' => null,
                'to_status' => 'in_stock',
                'notes' => "Asset {$asset->asset_code} registered into company inventory.",
            ]);

            return $asset;
        });

        return response()->json(['data' => $asset->load(['assignee:id,name,email', 'events.actor:id,name'])], 201);
    }

    public function show(Request $request, HrAsset $asset): JsonResponse
    {
        if ($asset->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: asset belongs to another organization.');
        }

        return response()->json([
            'data' => $asset->load(['assignee:id,name,email', 'vendor:id,name', 'purchaseOrder:id,po_number,title', 'events.actor:id,name', 'events.employee:id,name']),
        ]);
    }

    public function assign(Request $request, HrAsset $asset): JsonResponse
    {
        if ($asset->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: asset belongs to another organization.');
        }

        $validated = $request->validate([
            'employee_user_id' => ['required', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $employee = User::query()
            ->where('organization_id', $asset->organization_id)
            ->findOrFail($validated['employee_user_id']);

        $prevStatus = $asset->status;

        DB::transaction(function () use ($asset, $employee, $prevStatus, $request, $validated): void {
            $asset->update([
                'assigned_to_user_id' => $employee->id,
                'status' => 'assigned',
                'assigned_at' => now(),
                'employee_acknowledged' => false,
            ]);

            HrAssetEvent::query()->create([
                'organization_id' => $asset->organization_id,
                'asset_id' => $asset->id,
                'actor_user_id' => $request->user()->id,
                'employee_user_id' => $employee->id,
                'event_type' => 'assigned',
                'from_status' => $prevStatus,
                'to_status' => 'assigned',
                'notes' => $validated['notes'] ?? "Assigned to {$employee->name}.",
            ]);
        });

        return response()->json(['data' => $asset->fresh(['assignee:id,name,email', 'events.actor:id,name'])]);
    }

    public function returnAsset(Request $request, HrAsset $asset): JsonResponse
    {
        if ($asset->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: asset belongs to another organization.');
        }

        $validated = $request->validate([
            'condition' => ['nullable', 'in:new,good,fair,damaged'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $prevStatus = $asset->status;
        $prevAssignee = $asset->assigned_to_user_id;

        DB::transaction(function () use ($asset, $prevStatus, $prevAssignee, $request, $validated): void {
            $asset->update([
                'assigned_to_user_id' => null,
                'status' => 'in_stock',
                'condition' => $validated['condition'] ?? $asset->condition,
                'employee_acknowledged' => false,
            ]);

            HrAssetEvent::query()->create([
                'organization_id' => $asset->organization_id,
                'asset_id' => $asset->id,
                'actor_user_id' => $request->user()->id,
                'employee_user_id' => $prevAssignee,
                'event_type' => 'returned',
                'from_status' => $prevStatus,
                'to_status' => 'in_stock',
                'notes' => $validated['notes'] ?? 'Asset returned to company inventory.',
            ]);
        });

        return response()->json(['data' => $asset->fresh(['assignee:id,name,email', 'events.actor:id,name'])]);
    }
}
