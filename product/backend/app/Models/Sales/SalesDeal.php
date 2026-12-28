<?php

namespace App\Models\Sales;

use App\Models\MarketingLead;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesDeal extends Model
{
    use HasUuids;

    protected $table = 'sales_deals';

    protected $fillable = [
        'organization_id',
        'lead_id',
        'conversation_id',
        'stage_id',
        'owner_user_id',
        'title',
        'estimated_value',
        'currency',
        'lead_score',
        'score_tier',
        'ai_summary',
    ];

    protected function casts(): array
    {
        return [
            'estimated_value' => 'integer',
            'lead_score' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(MarketingLead::class, 'lead_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SalesConversation::class, 'conversation_id');
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(SalesPipelineStage::class, 'stage_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }
}
