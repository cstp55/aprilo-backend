<?php

namespace App\Models\Sales;

use App\Models\MarketingLead;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesDripEnrollment extends Model
{
    use HasUuids;

    protected $table = 'sales_drip_enrollments';

    protected $fillable = [
        'organization_id',
        'sequence_id',
        'lead_id',
        'conversation_id',
        'current_step_index',
        'status',
        'next_run_at',
        'last_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'current_step_index' => 'integer',
            'next_run_at' => 'datetime',
            'last_sent_at' => 'datetime',
        ];
    }

    public function sequence(): BelongsTo
    {
        return $this->belongsTo(SalesDripSequence::class, 'sequence_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(MarketingLead::class, 'lead_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SalesConversation::class, 'conversation_id');
    }
}
