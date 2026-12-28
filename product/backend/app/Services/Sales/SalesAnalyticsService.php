<?php

namespace App\Services\Sales;

use App\Models\MarketingLead;
use App\Models\Sales\SalesConversation;
use App\Models\Sales\SalesDeal;
use App\Models\Sales\SalesDripEnrollment;
use App\Models\Sales\SalesPipelineStage;
use App\Models\WhatsAppCampaignRecipient;

class SalesAnalyticsService
{
    /**
     * Computes organization-scoped revenue funnel, AI qualification efficiency,
     * and Phase 2 campaign/drip engagement metrics.
     *
     * @return array<string, mixed>
     */
    public function summary(string $organizationId): array
    {
        $totalLeads = MarketingLead::where('organization_id', $organizationId)->count();
        $convertedLeads = MarketingLead::where('organization_id', $organizationId)
            ->where('status', 'converted')
            ->count();

        $deals = SalesDeal::where('organization_id', $organizationId)->get();
        $hotDeals = $deals->where('score_tier', 'hot')->count();
        $warmDeals = $deals->where('score_tier', 'warm')->count();
        $coldDeals = $deals->where('score_tier', 'cold')->count();
        $totalPipelineValue = (int) $deals->sum('estimated_value');
        $avgLeadScore = $deals->count() > 0 ? round((float) $deals->avg('lead_score'), 1) : 0.0;

        $totalConversations = SalesConversation::where('organization_id', $organizationId)->count();
        $qualifiedConversations = SalesConversation::where('organization_id', $organizationId)
            ->whereIn('status', ['qualified', 'handoff'])
            ->count();
        $qualificationRate = $totalConversations > 0
            ? round(($qualifiedConversations / $totalConversations) * 100, 1)
            : 0.0;

        $stages = SalesPipelineStage::where('organization_id', $organizationId)
            ->orderBy('position')
            ->with('deals')
            ->get()
            ->map(fn (SalesPipelineStage $stage): array => [
                'id' => $stage->id,
                'name' => $stage->name,
                'slug' => $stage->slug,
                'deal_count' => $stage->deals->count(),
                'total_value' => (int) $stage->deals->sum('estimated_value'),
            ])
            ->values()
            ->all();

        $orgLeadIds = MarketingLead::where('organization_id', $organizationId)->pluck('id');
        $broadcastSent = WhatsAppCampaignRecipient::whereIn('lead_id', $orgLeadIds)
            ->where('status', 'accepted')
            ->count();
        $broadcastFailed = WhatsAppCampaignRecipient::whereIn('lead_id', $orgLeadIds)
            ->where('status', 'failed')
            ->count();

        $activeDrips = SalesDripEnrollment::where('organization_id', $organizationId)
            ->where('status', 'active')
            ->count();
        $completedDrips = SalesDripEnrollment::where('organization_id', $organizationId)
            ->where('status', 'completed')
            ->count();

        return [
            'overview' => [
                'total_leads' => $totalLeads,
                'converted_leads' => $convertedLeads,
                'total_pipeline_value' => $totalPipelineValue,
                'avg_lead_score' => $avgLeadScore,
                'qualification_rate_pct' => $qualificationRate,
            ],
            'score_breakdown' => [
                'hot' => $hotDeals,
                'warm' => $warmDeals,
                'cold' => $coldDeals,
            ],
            'stage_funnel' => $stages,
            'automation' => [
                'broadcast_accepted' => $broadcastSent,
                'broadcast_failed' => $broadcastFailed,
                'drip_enrollments_active' => $activeDrips,
                'drip_enrollments_completed' => $completedDrips,
            ],
        ];
    }
}
