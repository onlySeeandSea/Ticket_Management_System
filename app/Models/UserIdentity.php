<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** External SSO identity (Google Workspace / Microsoft 365). Reserved for a later phase. */
#[Fillable(['provider', 'provider_user_id'])]
class UserIdentity extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
