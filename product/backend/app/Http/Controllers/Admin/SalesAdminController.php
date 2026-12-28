<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EcommerceConnection;
use App\Models\MarketingLead;
use App\Models\Product;
use App\Models\Sales\SalesAutomationRule;
use App\Models\Sales\SalesChannel;
use App\Models\Sales\SalesConversation;
use App\Models\Sales\SalesDeal;
use App\Models\Sales\SalesDripSequence;
use App\Models\WhatsAppCampaign;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SalesAdminController extends Controller
{
    public function dashboard(Request $request): View
    {
        $user = $request->user();
        $isSuper = $user->isSuperAdmin();
        $orgId = $isSuper ? $request->query('organization_id') : $user->organization_id;

        $leadsCount = MarketingLead::when($orgId, fn ($q) => $q->where('organization_id', $orgId))->count();
        $conversationsCount = SalesConversation::when($orgId, fn ($q) => $q->where('organization_id', $orgId))->count();
        $dealsQuery = SalesDeal::when($orgId, fn ($q) => $q->where('organization_id', $orgId));
        $dealsCount = (clone $dealsQuery)->count();
        $hotDealsCount = (clone $dealsQuery)->where('score_tier', 'hot')->count();
        $pipelineValue = (int) (clone $dealsQuery)->sum('estimated_value');

        $whatsappChannelsCount = SalesChannel::when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('type', 'whatsapp')
            ->where('is_active', true)
            ->count();

        $dripSequencesCount = SalesDripSequence::when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('is_active', true)
            ->count();

        $automationRulesCount = SalesAutomationRule::when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('is_active', true)
            ->count();

        $commerceStoresCount = EcommerceConnection::when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('status', 'active')
            ->count();

        $campaignsCount = WhatsAppCampaign::count();

        $recentDeals = SalesDeal::with(['organization', 'lead', 'stage'])
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->latest()
            ->limit(15)
            ->get();

        $salesProduct = Product::with('plans')->where('slug', 'aprilo-sales')->first();

        return view('admin.sales.dashboard', compact(
            'isSuper',
            'leadsCount',
            'conversationsCount',
            'dealsCount',
            'hotDealsCount',
            'pipelineValue',
            'whatsappChannelsCount',
            'dripSequencesCount',
            'automationRulesCount',
            'commerceStoresCount',
            'campaignsCount',
            'recentDeals',
            'salesProduct'
        ));
    }
}
