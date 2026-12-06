<?php

namespace App\Http\Controllers\Api\V1\Hr;

use App\Http\Controllers\Controller;
use App\Models\HrAsset;
use App\Models\HrAssetEvent;
use App\Models\HrPurchaseOrder;
use App\Models\HrVendor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProcurementController extends Controller
{
    private const ALLOWED_TRANSITIONS = [
        'requested' => 'dept_approved',
        'dept_approved' => 'budget_approved',
        'budget_approved' => 'po_issued',
        'po_issued' => 'goods_received',
        'goods_received' => 'completed',
    ];

    public function index(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $status = trim((string) $request->query('status', ''));
        $perPage = max(10, min(50, (int) $request->query('per_page', 15)));

        $query = HrPurchaseOrder::query()
            ->with(['vendor:id,name,category', 'requester:id,name', 'approver:id,name'])
            ->where('organization_id', $orgId);

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $paginated = $query->latest()->paginate($perPage);

        $vendors = HrVendor::query()
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->get();

        $exposure = DB::table('hr_purchase_orders')
            ->where('organization_id', $orgId)
            ->selectRaw("
                COUNT(*) as total_pos,
                SUM(CASE WHEN status NOT IN ('completed', 'rejected') THEN 1 ELSE 0 END) as open_pos,
                COALESCE(SUM(CASE WHEN status NOT IN ('completed', 'rejected') THEN total_amount ELSE 0 END), 0) as pending_commitment,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN total_amount ELSE 0 END), 0) as completed_spend
            ")
            ->first();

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
            'vendors' => $vendors,
            'analytics' => [
                'total_pos' => (int) ($exposure->total_pos ?? 0),
                'open_pos' => (int) ($exposure->open_pos ?? 0),
                'pending_commitment' => (int) ($exposure->pending_commitment ?? 0),
                'completed_spend' => (int) ($exposure->completed_spend ?? 0),
            ],
        ]);
    }

    public function storeVendor(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'category' => ['nullable', 'string', 'max:60'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email', 'max:160'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'gst_or_tax_id' => ['nullable', 'string', 'max:60'],
        ]);

        $vendor = HrVendor::query()->create([
            'organization_id' => $request->user()->organization_id,
            'name' => trim($validated['name']),
            'category' => $validated['category'] ?? 'it_hardware',
            'contact_name' => $validated['contact_name'] ?? null,
            'contact_email' => $validated['contact_email'] ?? null,
            'contact_phone' => $validated['contact_phone'] ?? null,
            'gst_or_tax_id' => $validated['gst_or_tax_id'] ?? null,
            'status' => 'active',
        ]);

        return response()->json(['data' => $vendor], 201);
    }

    public function storeOrder(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'asset_category' => ['required', 'in:it_equipment,mobile_devices,office_equipment,furniture,network_equipment,facilities,software_assets,other'],
            'vendor_id' => ['nullable', 'uuid'],
            'quantity' => ['required', 'integer', 'min:1', 'max:500'],
            'unit_cost' => ['required', 'integer', 'min:0'],
            'justification' => ['nullable', 'string', 'max:1000'],
        ]);

        // Automatic inventory check before creating purchase request
        $availableStock = HrAsset::query()
            ->where('organization_id', $orgId)
            ->where('category', $validated['asset_category'])
            ->where('status', 'in_stock')
            ->count();

        $seq = HrPurchaseOrder::query()->where('organization_id', $orgId)->count() + 1001;
        $totalAmount = (int) $validated['quantity'] * (int) $validated['unit_cost'];

        $order = HrPurchaseOrder::query()->create([
            'organization_id' => $orgId,
            'vendor_id' => $validated['vendor_id'] ?? null,
            'requested_by' => $request->user()->id,
            'po_number' => 'PO-' . $seq,
            'title' => trim($validated['title']),
            'asset_category' => $validated['asset_category'],
            'quantity' => (int) $validated['quantity'],
            'unit_cost' => (int) $validated['unit_cost'],
            'total_amount' => $totalAmount,
            'inventory_checked' => true,
            'available_stock_at_request' => $availableStock,
            'status' => 'requested',
            'justification' => $validated['justification'] ?? null,
        ]);

        return response()->json([
            'data' => $order->load(['vendor:id,name', 'requester:id,name']),
            'inventory_check' => [
                'available_in_stock' => $availableStock,
                'message' => $availableStock > 0
                    ? "{$availableStock} matching asset(s) are already in stock — verify before issuing PO."
                    : 'Zero matching assets in stock — cleared for procurement.',
            ],
        ], 201);
    }

    public function advanceOrder(Request $request, HrPurchaseOrder $order): JsonResponse
    {
        if ($order->organization_id !== $request->user()->organization_id) {
            abort(403, 'Forbidden: purchase order belongs to another organization.');
        }

        $next = self::ALLOWED_TRANSITIONS[$order->status] ?? null;
        if (! $next) {
            return response()->json(['message' => 'Purchase order is already finalized.'], 422);
        }

        $registeredAssets = [];

        DB::transaction(function () use ($order, $next, $request, &$registeredAssets): void {
            $updates = ['status' => $next];
            if (in_array($next, ['dept_approved', 'budget_approved', 'po_issued'], true)) {
                $updates['approved_by'] = $request->user()->id;
                $updates['approved_at'] = now();
            }
            if ($next === 'goods_received') {
                $updates['received_at'] = now();

                // Auto-register received goods into Company Asset Master (capped safely at 20 per batch)
                $countToCreate = min(20, max(1, (int) $order->quantity));
                $baseSeq = HrAsset::query()->where('organization_id', $order->organization_id)->count() + 1001;

                for ($i = 0; $i < $countToCreate; $i++) {
                    $asset = HrAsset::query()->create([
                        'organization_id' => $order->organization_id,
                        'vendor_id' => $order->vendor_id,
                        'purchase_order_id' => $order->id,
                        'asset_code' => 'AST-' . ($baseSeq + $i),
                        'name' => $order->title,
                        'category' => $order->asset_category,
                        'purchase_date' => now()->toDateString(),
                        'purchase_cost' => $order->unit_cost,
                        'current_book_value' => $order->unit_cost,
                        'condition' => 'new',
                        'status' => 'in_stock',
                        'notes' => "Auto-registered upon goods receipt of {$order->po_number}.",
                    ]);

                    HrAssetEvent::query()->create([
                        'organization_id' => $order->organization_id,
                        'asset_id' => $asset->id,
                        'actor_user_id' => $request->user()->id,
                        'event_type' => 'registered',
                        'from_status' => 'ordered',
                        'to_status' => 'in_stock',
                        'notes' => "Goods received against {$order->po_number}.",
                    ]);

                    $registeredAssets[] = $asset->asset_code;
                }
            }

            $order->update($updates);
        });

        return response()->json([
            'data' => $order->fresh(['vendor:id,name', 'requester:id,name', 'approver:id,name']),
            'registered_assets' => $registeredAssets,
        ]);
    }
}
