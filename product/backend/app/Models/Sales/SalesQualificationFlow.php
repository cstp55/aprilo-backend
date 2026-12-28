<?php

namespace App\Models\Sales;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesQualificationFlow extends Model
{
    use HasUuids;

    protected $table = 'sales_qualification_flows';

    protected $fillable = [
        'organization_id',
        'name',
        'vertical',
        'is_active',
        'system_prompt',
        'greeting_text',
        'handoff_message',
        'required_fields',
        'hot_threshold',
        'warm_threshold',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'required_fields' => 'array',
            'hot_threshold' => 'integer',
            'warm_threshold' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
