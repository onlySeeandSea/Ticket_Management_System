<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Discord channel / message IDs mirrored for a ticket (Phase 5). */
class DiscordTicketChannel extends Model
{
    protected $guarded = ['*'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
