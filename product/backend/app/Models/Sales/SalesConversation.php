<?php

namespace App\Models\Sales;

use App\Models\MarketingLead;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SalesConversation extends Model
{
    use HasUuids;

    protected $table = 'sales_conversations';

    protected $fillable = [
        'organization_id',
        'lead_id',
        'channel',
        'status',
        'ai_paused',
        'current_step',
        'extracted_data',
        'assigned_user_id',
        'last_message_at',
    ];

    protected function casts(): array
    {
        return [
            'ai_paused' => 'boolean',
            'extracted_data' => 'array',
            'last_message_at' => 'datetime',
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

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SalesMessage::class, 'conversation_id')->orderBy('created_at');
    }

    public function deal(): HasOne
    {
        return $this->hasOne(SalesDeal::class, 'conversation_id');
    }
}
