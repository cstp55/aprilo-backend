<?php

namespace App\Models\Sales;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesMessage extends Model
{
    use HasUuids;

    protected $table = 'sales_messages';

    protected $fillable = [
        'organization_id',
        'conversation_id',
        'direction',
        'sender',
        'sender_user_id',
        'body',
        'external_message_id',
        'status',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SalesConversation::class, 'conversation_id');
    }
}
