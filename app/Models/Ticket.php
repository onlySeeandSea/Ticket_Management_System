<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\Sex;
use App\Enums\TicketResult;
use App\Enums\TicketSource;
use App\Enums\TicketStatus;
use App\Enums\UserType;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A ticket is one "transaction" in the MIS office's terms (Transactions Form
 * FM-TM-MIS-03 / Clients' Login Sheet row).
 *
 * Fully guarded on purpose: status, assignment, results and lifecycle
 * timestamps only change through App\Services\TicketWorkflow.
 */
#[Hidden(['tracking_token_hash'])]
class Ticket extends Model
{
    use SoftDeletes;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'source' => TicketSource::class,
            'result' => TicketResult::class,
            'client_type' => UserType::class,
            'client_sex' => Sex::class,
            'category_details' => 'array',
            'sequence_number' => 'integer',
            'accepted_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'result_recorded_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
            'canceled_at' => 'datetime',
            'client_acknowledged_at' => 'datetime',
            'response_due_at' => 'datetime',
            'resolution_due_at' => 'datetime',
            'escalated_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'ticket_number';
    }

    /** "Last Name, First Name, Middle Initial" as on the Clients' Login Sheet. */
    protected function clientName(): Attribute
    {
        return Attribute::get(fn () => trim(sprintf(
            '%s, %s%s',
            $this->client_last_name,
            $this->client_first_name,
            $this->client_middle_initial ? ' '.rtrim($this->client_middle_initial, '.').'.' : '',
        ), ', '));
    }

    /** The 5-digit number shown on the Clients' Login Sheet, e.g. 00073. */
    protected function sequenceLabel(): Attribute
    {
        return Attribute::get(fn () => str_pad((string) $this->sequence_number, (int) config('helpdesk.sequence_digits', 5), '0', STR_PAD_LEFT));
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id')->withTrashed();
    }

    /** MIS staff member who encoded a walk-in transaction. */
    public function loggedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by_id')->withTrashed();
    }

    /** "Assisted by" on the Transactions Form. */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id')->withTrashed();
    }

    /** "Accomplished by" on the Transactions Form. */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_id')->withTrashed();
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id')->withTrashed();
    }

    public function canceledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'canceled_by_id')->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class, 'category_id')->withTrashed();
    }

    public function priority(): BelongsTo
    {
        return $this->belongsTo(TicketPriority::class, 'priority_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('created_at')->orderBy('id');
    }

    /** MIS-only. Never load this relation in requester-facing code or API resources. */
    public function internalNotes(): HasMany
    {
        return $this->hasMany(TicketInternalNote::class)->orderBy('created_at')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class);
    }

    /** Attachments safe to show the requester. */
    public function publicAttachments(): HasMany
    {
        return $this->attachments()->where('is_internal', false);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TicketAssignment::class)->orderBy('assigned_at');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(TicketStatusHistory::class)->orderBy('created_at')->orderBy('id');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(Feedback::class);
    }

    public function discordChannel(): HasOne
    {
        return $this->hasOne(DiscordTicketChannel::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', TicketStatus::openStatuses());
    }

    public function scopeUnassigned(Builder $query): void
    {
        $query->whereNull('assigned_to_id');
    }

    /**
     * Restrict a query to tickets the user may see:
     *  - view_all: everything
     *  - view_queue (MIS staff): own requests, tickets assigned to them,
     *    tickets they logged, unassigned open tickets
     *  - otherwise: only their own requests
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasPermission(Permission::TicketsViewAll)) {
            return;
        }

        $query->where(function (Builder $q) use ($user) {
            $q->where('requester_id', $user->id);

            if ($user->hasPermission(Permission::TicketsViewQueue)) {
                $q->orWhere('assigned_to_id', $user->id)
                    ->orWhere('logged_by_id', $user->id)
                    ->orWhere(fn (Builder $q) => $q->whereNull('assigned_to_id')->whereIn('status', TicketStatus::openStatuses()));
            }
        });
    }
}
