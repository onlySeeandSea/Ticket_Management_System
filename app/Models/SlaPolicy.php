<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['priority_id', 'category_id', 'response_minutes', 'resolution_minutes', 'escalate_after_minutes', 'reminder_interval_minutes', 'is_active'])]
class SlaPolicy extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function priority(): BelongsTo
    {
        return $this->belongsTo(TicketPriority::class, 'priority_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class, 'category_id');
    }
}
