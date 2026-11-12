<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['key', 'label', 'type', 'options', 'help_text', 'is_required', 'maps_to', 'sort_order'])]
class FeedbackQuestion extends Model
{
    public const TYPES = ['rating', 'single_choice', 'multi_choice', 'text', 'textarea'];

    /** Answers that are promoted onto the feedback row for reporting. */
    public const MAPPINGS = ['resolution_outcome', 'overall_rating', 'comments'];

    protected function casts(): array
    {
        return ['options' => 'array', 'is_required' => 'boolean'];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(FeedbackForm::class, 'feedback_form_id');
    }
}
