<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\Sex;
use App\Enums\TicketResult;
use App\Enums\TicketSource;
use App\Enums\TicketStatus;
use App\Enums\UserType;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\TicketAssignment;
use App\Models\TicketCategory;
use App\Models\TicketInternalNote;
use App\Models\TicketMessage;
use App\Models\TicketPriority;
use App\Models\TicketStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The only place ticket state changes. Every method:
 *  - runs in a transaction and row-locks the ticket,
 *  - validates the status transition (TicketStatus::allowedTransitions),
 *  - records status history / assignment history,
 *  - writes an audit log entry.
 *
 * Authorization (WHO may do it) is checked by TicketPolicy in the caller.
 */
class TicketWorkflow
{
    public function __construct(
        private readonly TicketNumberGenerator $numbers,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Online request by an account holder (the digital Transactions Form).
     *
     * @param  array{category_id:int, subject?:?string, description:string, location?:?string, details?:array, priority_id?:?int, contact_number?:?string}  $data
     */
    public function submit(User $requester, array $data, TicketSource $source = TicketSource::Web): Ticket
    {
        Validator::make($data, [
            'category_id' => ['required', 'integer'],
            'subject' => ['nullable', 'string', 'max:200'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'location' => ['nullable', 'string', 'max:200'],
            'priority_id' => ['nullable', 'integer', Rule::exists('ticket_priorities', 'id')->where('is_active', true)->where('level', '<=', 3)],
        ], [], ['category_id' => __('transaction type')])->validate();

        $category = $this->selectableCategory((int) $data['category_id']);
        $details = $this->validateDetails($category, $data['details'] ?? []);

        return DB::transaction(function () use ($requester, $data, $source, $category, $details) {
            $ticket = $this->newTicket($category, $details, $data, $source);
            $ticket->requester_id = $requester->id;
            $ticket->department_id = $requester->department_id;
            $this->fillClientFromUser($ticket, $requester, $data);
            $ticket->save();

            $this->history($ticket, null, TicketStatus::New, $requester, null, $source);
            $this->audit->log('ticket.created', $ticket, new: ['ticket_number' => $ticket->ticket_number, 'source' => $source->value], actor: $requester, source: $source->value);

            return $ticket;
        });
    }

    /**
     * Walk-in transaction encoded by MIS staff from the paper Transactions Form.
     * The client may or may not have an account ($client['requester_id']).
     *
     * @param  array{client_type:string, client_id_number:?string, client_last_name:string, client_first_name:string, client_middle_initial:?string, client_sex:?string, client_contact_number:?string, requester_id:?int}  $client
     * @param  array{category_id:int, subject?:?string, description?:?string, location?:?string, details?:array, priority_id?:?int}  $data
     */
    public function logWalkIn(User $staff, array $client, array $data, bool $assistNow = true): Ticket
    {
        Validator::make($data, [
            'category_id' => ['required', 'integer'],
            'subject' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:200'],
            'priority_id' => ['nullable', 'integer', Rule::exists('ticket_priorities', 'id')->where('is_active', true)],
        ], [], ['category_id' => __('transaction type')])->validate();

        $category = $this->selectableCategory((int) $data['category_id']);
        $details = $this->validateDetails($category, $data['details'] ?? []);

        Validator::make($client, [
            'client_type' => ['required', Rule::enum(UserType::class)],
            'client_id_number' => ['nullable', 'string', 'max:50'],
            'client_last_name' => ['required', 'string', 'max:100'],
            'client_first_name' => ['required', 'string', 'max:100'],
            'client_middle_initial' => ['nullable', 'string', 'max:5'],
            'client_sex' => ['nullable', Rule::enum(Sex::class)],
            'client_contact_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'requester_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
        ])->validate();

        $ticket = DB::transaction(function () use ($staff, $client, $data, $category, $details) {
            $ticket = $this->newTicket($category, $details, $data, TicketSource::Staff);
            $requester = isset($client['requester_id']) ? User::find($client['requester_id']) : null;

            $ticket->forceFill([
                'requester_id' => $requester?->id,
                'logged_by_id' => $staff->id,
                'department_id' => $requester?->department_id,
                'client_type' => $client['client_type'],
                'client_id_number' => $client['client_id_number'] ?: null,
                'client_last_name' => trim($client['client_last_name']),
                'client_first_name' => trim($client['client_first_name']),
                'client_middle_initial' => ($client['client_middle_initial'] ?? null) ? rtrim(trim($client['client_middle_initial']), '.') : null,
                'client_sex' => $client['client_sex'] ?: null,
                'client_contact_number' => $client['client_contact_number'] ?: null,
            ])->save();

            $this->history($ticket, null, TicketStatus::New, $staff, __('Walk-in transaction logged by MIS.'), TicketSource::Staff);
            $this->audit->log('ticket.walk_in_logged', $ticket, new: ['ticket_number' => $ticket->ticket_number], actor: $staff);

            return $ticket;
        });

        return $assistNow ? $this->claim($ticket, $staff) : $ticket;
    }

    /** What a locked-out guest can ask for, mapped to transaction types. */
    public const GUEST_ACCOUNT_TYPES = [
        'portal' => ['label' => 'Student / employee portal', 'category' => 'password-reset', 'details' => []],
        'email' => ['label' => 'Institutional email', 'category' => 'account-access', 'details' => ['account_type' => 'Institutional email']],
        'lms' => ['label' => 'Learning management system', 'category' => 'account-access', 'details' => ['account_type' => 'Learning management system']],
        'computer' => ['label' => 'Computer / laboratory login', 'category' => 'account-access', 'details' => ['account_type' => 'Computer / domain login']],
        'other' => ['label' => 'Other account', 'category' => 'account-access', 'details' => ['account_type' => 'Other']],
    ];

    /**
     * Account-recovery request from someone who cannot log in.
     * Returns the ticket and the one-time tracking code (only its hash is stored).
     *
     * @return array{0: Ticket, 1: string}
     */
    public function submitGuest(array $input): array
    {
        $data = Validator::make($input, [
            'account' => ['required', Rule::in(array_keys(self::GUEST_ACCOUNT_TYPES))],
            'client_type' => ['required', Rule::enum(UserType::class)->only(UserType::selfRegisterable())],
            'client_id_number' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9\-]+$/'],
            'client_last_name' => ['required', 'string', 'max:100'],
            'client_first_name' => ['required', 'string', 'max:100'],
            'client_middle_initial' => ['nullable', 'string', 'max:5'],
            'client_sex' => ['required', Rule::enum(Sex::class)],
            'client_contact_number' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'client_email' => ['nullable', 'email', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'account' => __('account'),
            'client_id_number' => __('Student/Employee No.'),
            'client_contact_number' => __('contact number'),
        ])->validate();

        $map = self::GUEST_ACCOUNT_TYPES[$data['account']];
        $category = $this->selectableCategory((int) TicketCategory::where('slug', $map['category'])->value('id'));
        $details = $this->validateDetails($category, $map['details']);
        // No look-alike characters (0/O, 1/I/L) so it can be read back over the phone.
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $code = implode('', array_map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, 8)));

        $ticket = DB::transaction(function () use ($data, $map, $category, $details, $code) {
            $ticket = $this->newTicket($category, $details, [
                'subject' => __('Account access: :account', ['account' => $map['label']]),
                'description' => $data['description'] ?? null,
            ], TicketSource::Guest);

            $ticket->forceFill([
                'client_type' => $data['client_type'],
                'client_id_number' => strtoupper(trim($data['client_id_number'])),
                'client_last_name' => trim($data['client_last_name']),
                'client_first_name' => trim($data['client_first_name']),
                'client_middle_initial' => ($data['client_middle_initial'] ?? null) ? rtrim(trim($data['client_middle_initial']), '.') : null,
                'client_sex' => $data['client_sex'],
                'client_contact_number' => trim($data['client_contact_number']),
                'client_email' => isset($data['client_email']) ? Str::lower(trim($data['client_email'])) : null,
                'tracking_token_hash' => hash('sha256', $code),
            ])->save();

            $this->history($ticket, null, TicketStatus::New, null, __('Submitted without logging in (account access request).'), TicketSource::Guest);
            $this->audit->log('ticket.guest_submitted', $ticket, new: ['ticket_number' => $ticket->ticket_number], actor: null, source: TicketSource::Guest->value);

            return $ticket;
        });

        return [$ticket, $code];
    }

    /** Look up a guest ticket by number + tracking code (constant-time comparison). */
    public static function findForTracking(string $number, string $code): ?Ticket
    {
        $ticket = Ticket::where('ticket_number', strtoupper(trim($number)))->whereNotNull('tracking_token_hash')->first();

        return $ticket && hash_equals($ticket->tracking_token_hash, hash('sha256', strtoupper(trim($code))))
            ? $ticket
            : null;
    }

    /** "Assisted by": staff takes responsibility for an unassigned ticket. */
    public function claim(Ticket $ticket, User $staff): Ticket
    {
        return DB::transaction(function () use ($ticket, $staff) {
            $ticket = $this->lock($ticket);

            if ($ticket->assigned_to_id !== null) {
                throw ValidationException::withMessages([
                    'ticket' => $ticket->assigned_to_id === $staff->id
                        ? __('You already handle this transaction.')
                        : __('This transaction was already claimed by :name.', ['name' => $ticket->assignee?->name]),
                ]);
            }

            $this->transition($ticket, TicketStatus::Accepted, $staff, __('Claimed'));
            $ticket->assigned_to_id = $staff->id;
            $ticket->accepted_at ??= now();
            $ticket->first_responded_at ??= now(); // acceptance counts as MIS's first response
            $ticket->save();

            $this->recordAssignment($ticket, $staff, $staff, 'claim');
            $this->audit->log('ticket.claimed', $ticket, actor: $staff);

            return $ticket;
        });
    }

    /** Supervisor assigns or transfers a ticket. */
    public function assign(Ticket $ticket, User $assignee, User $actor, ?string $remarks = null): Ticket
    {
        if (! $assignee->is_active || ! $assignee->hasPermission(Permission::TicketsClaim)) {
            throw ValidationException::withMessages(['assignee' => __(':name cannot be assigned transactions.', ['name' => $assignee->name])]);
        }

        return DB::transaction(function () use ($ticket, $assignee, $actor, $remarks) {
            $ticket = $this->lock($ticket);
            $this->ensureOpen($ticket);

            if ($ticket->assigned_to_id === $assignee->id) {
                return $ticket;
            }

            $previous = $ticket->assigned_to_id;
            if (in_array($ticket->status, [TicketStatus::New, TicketStatus::Reopened], true)) {
                $this->transition($ticket, TicketStatus::Accepted, $actor, __('Assigned to :name', ['name' => $assignee->name]));
            }

            $ticket->assigned_to_id = $assignee->id;
            $ticket->accepted_at ??= now();
            $ticket->first_responded_at ??= now();
            $ticket->save();

            $this->recordAssignment($ticket, $assignee, $actor, $previous ? 'transfer' : 'assign', $remarks);
            $this->audit->log('ticket.assigned', $ticket, ['assigned_to_id' => $previous], ['assigned_to_id' => $assignee->id], $actor);

            return $ticket;
        });
    }

    /** Start work / ask the requester for information. */
    public function changeStatus(Ticket $ticket, TicketStatus $to, User $actor, ?string $remarks = null): Ticket
    {
        if (! in_array($to, [TicketStatus::InProgress, TicketStatus::PendingRequester], true)) {
            throw new \InvalidArgumentException('Use recordResult/close/cancel/reopen for '.$to->value);
        }

        if ($to === TicketStatus::PendingRequester && blank($remarks)) {
            throw ValidationException::withMessages(['remarks' => __('Tell the requester what information you need.')]);
        }

        return DB::transaction(function () use ($ticket, $to, $actor, $remarks) {
            $ticket = $this->lock($ticket);
            $this->transition($ticket, $to, $actor, $remarks);
            $ticket->save();

            if ($to === TicketStatus::PendingRequester && $remarks) {
                // The request for information is part of the requester-visible conversation.
                $this->storeMessage($ticket, $actor, $remarks);
            }

            return $ticket;
        });
    }

    /**
     * RESULTS section of the Transactions Form.
     * Accomplished -> RESOLVED, Unaccomplished -> CLOSED, follow-up/endorsement -> stays IN PROGRESS.
     */
    public function recordResult(Ticket $ticket, TicketResult $result, User $actor, ?string $remarks = null, ?string $endorsedTo = null): Ticket
    {
        Validator::make(['remarks' => $remarks, 'endorsed_to' => $endorsedTo], [
            'remarks' => [$result->requiresReason() ? 'required' : 'nullable', 'string', 'max:2000'],
            'endorsed_to' => [$result->requiresEndorsee() ? 'required' : 'nullable', 'string', 'max:150'],
        ], [
            'remarks.required' => __('Please state the reason(s).'),
            'endorsed_to.required' => __('State the office or person this was endorsed to.'),
        ])->validate();

        return DB::transaction(function () use ($ticket, $result, $actor, $remarks, $endorsedTo) {
            $ticket = $this->lock($ticket);
            $this->ensureOpen($ticket);

            // Walk-ins handled on the spot may skip ACCEPTED; make the path explicit.
            if (in_array($ticket->status, [TicketStatus::New, TicketStatus::Reopened], true)) {
                if ($ticket->assigned_to_id === null) {
                    $ticket->assigned_to_id = $actor->id;
                    $this->recordAssignment($ticket, $actor, $actor, 'claim');
                }
                $ticket->accepted_at ??= now();
                $ticket->first_responded_at ??= now();
                $this->transition($ticket, TicketStatus::Accepted, $actor, null);
            }

            $target = $result->targetStatus();
            $label = $result->label().($endorsedTo ? ' '.$endorsedTo : '');
            $this->transition($ticket, $target, $actor, trim($label.($remarks ? ': '.$remarks : '')));

            $ticket->result = $result;
            $ticket->endorsed_to = $result->requiresEndorsee() ? $endorsedTo : null;
            $ticket->result_recorded_at = now();

            if ($target === TicketStatus::Resolved) {
                $ticket->resolution_summary = $remarks ?: $result->label();
                $ticket->resolved_by_id = $actor->id;
                $ticket->resolved_at = now();
            }

            if ($target === TicketStatus::Closed) {
                $ticket->resolution_summary = $remarks;
                $ticket->resolved_by_id = $actor->id;
                $ticket->closed_by_id = $actor->id;
                $ticket->closed_at = now();
            }

            $ticket->save();
            $this->audit->log('ticket.result_recorded', $ticket, new: ['result' => $result->value, 'status' => $target->value], actor: $actor);

            return $ticket;
        });
    }

    /** Requester confirms the transaction is complete (digital "client signature"). Closes the ticket. */
    public function acknowledge(Ticket $ticket, User $requester): Ticket
    {
        return DB::transaction(function () use ($ticket, $requester) {
            $ticket = $this->lock($ticket);

            if ($ticket->status !== TicketStatus::Resolved) {
                throw ValidationException::withMessages(['ticket' => __('Only resolved transactions can be confirmed.')]);
            }

            $ticket->client_acknowledged_at = now();
            $this->transition($ticket, TicketStatus::Closed, $requester, __('Completion confirmed by client.'));
            $ticket->closed_by_id = $requester->id;
            $ticket->closed_at = now();
            $ticket->save();

            $this->audit->log('ticket.acknowledged', $ticket, actor: $requester);

            return $ticket;
        });
    }

    public function close(Ticket $ticket, User $actor, ?string $remarks = null): Ticket
    {
        return DB::transaction(function () use ($ticket, $actor, $remarks) {
            $ticket = $this->lock($ticket);
            $this->transition($ticket, TicketStatus::Closed, $actor, $remarks);
            $ticket->closed_by_id = $actor->id;
            $ticket->closed_at = now();
            $ticket->save();

            $this->audit->log('ticket.closed', $ticket, actor: $actor);

            return $ticket;
        });
    }

    public function cancel(Ticket $ticket, User $actor, string $reason): Ticket
    {
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => __('Please give a reason for canceling.')]);
        }

        return DB::transaction(function () use ($ticket, $actor, $reason) {
            $ticket = $this->lock($ticket);
            $this->transition($ticket, TicketStatus::Canceled, $actor, $reason);
            $ticket->canceled_by_id = $actor->id;
            $ticket->canceled_at = now();
            $ticket->save();

            $this->endCurrentAssignment($ticket);
            $this->audit->log('ticket.canceled', $ticket, new: ['reason' => $reason], actor: $actor);

            return $ticket;
        });
    }

    /** Back to the MIS queue (keeps the previous handler assigned so they see it again). */
    public function reopen(Ticket $ticket, User $actor, string $reason): Ticket
    {
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => __('Please tell MIS what is still wrong.')]);
        }

        return DB::transaction(function () use ($ticket, $actor, $reason) {
            $ticket = $this->lock($ticket);
            $this->transition($ticket, TicketStatus::Reopened, $actor, $reason);
            $ticket->reopened_count++;
            $ticket->result = null;
            $ticket->endorsed_to = null;
            $ticket->resolved_at = null;
            $ticket->closed_at = null;
            $ticket->client_acknowledged_at = null;
            $ticket->save();

            $this->storeMessage($ticket, $actor, __('Reopened: :reason', ['reason' => $reason]));
            $this->audit->log('ticket.reopened', $ticket, new: ['reason' => $reason], actor: $actor);

            return $ticket;
        });
    }

    /** Requester-visible message. A requester reply to a PENDING REQUESTER ticket resumes work. */
    public function addMessage(Ticket $ticket, User $author, string $body, TicketSource $source = TicketSource::Web): TicketMessage
    {
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 5000) {
            throw ValidationException::withMessages(['body' => __('Message must be between 1 and 5000 characters.')]);
        }

        return DB::transaction(function () use ($ticket, $author, $body, $source) {
            $ticket = $this->lock($ticket);

            if (in_array($ticket->status, [TicketStatus::Closed, TicketStatus::Canceled], true)) {
                throw ValidationException::withMessages(['body' => __('This transaction is no longer open for messages.')]);
            }

            $message = $this->storeMessage($ticket, $author, $body, $source);

            if ($author->id === $ticket->requester_id && $ticket->status === TicketStatus::PendingRequester) {
                $this->transition($ticket, TicketStatus::InProgress, $author, __('Requester replied.'), $source);
                $ticket->save();
            }

            return $message;
        });
    }

    public function addInternalNote(Ticket $ticket, User $author, string $body): TicketInternalNote
    {
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 5000) {
            throw ValidationException::withMessages(['note' => __('Note must be between 1 and 5000 characters.')]);
        }

        $note = new TicketInternalNote;
        $note->forceFill(['ticket_id' => $ticket->id, 'user_id' => $author->id, 'body' => $body])->save();

        return $note;
    }

    // ---------------------------------------------------------------------

    private function newTicket(TicketCategory $category, array $details, array $data, TicketSource $source): Ticket
    {
        $priority = isset($data['priority_id']) && $data['priority_id']
            ? TicketPriority::active()->findOrFail($data['priority_id'])
            : ($category->defaultPriority ?? TicketPriority::where('slug', 'normal')->firstOrFail());

        [$sequence, $number] = $this->numbers->next();

        $subject = trim((string) ($data['subject'] ?? ''));
        if ($subject === '') {
            $specify = collect($details)->firstWhere('key', 'specify')['value'] ?? null;
            $subject = $category->name.($specify ? ': '.$specify : '');
        }

        $ticket = new Ticket;
        $ticket->forceFill([
            'ticket_number' => $number,
            'sequence_number' => $sequence,
            'category_id' => $category->id,
            'priority_id' => $priority->id,
            'subject' => mb_substr($subject, 0, 200),
            'description' => ($data['description'] ?? null) ?: null,
            'location' => ($data['location'] ?? null) ?: null,
            'category_details' => $details ?: null,
            'status' => TicketStatus::New,
            'source' => $source,
        ]);

        $sla = SlaPolicy::where('is_active', true)
            ->where('priority_id', $priority->id)
            ->where(fn ($q) => $q->where('category_id', $category->id)->orWhereNull('category_id'))
            ->orderByRaw('category_id is null') // category-specific override first
            ->first();

        if ($sla) {
            $ticket->response_due_at = now()->addMinutes($sla->response_minutes);
            $ticket->resolution_due_at = now()->addMinutes($sla->resolution_minutes);
        }

        return $ticket;
    }

    /**
     * Basic Profile snapshot. Accounts store a single "name", so the form lets the
     * requester confirm Last / First / M.I. (prefilled by guessName()).
     */
    private function fillClientFromUser(Ticket $ticket, User $user, array $data): void
    {
        $guess = self::guessName($user->name);

        Validator::make($data, [
            'client_last_name' => ['nullable', 'string', 'max:100'],
            'client_first_name' => ['nullable', 'string', 'max:100'],
            'client_middle_initial' => ['nullable', 'string', 'max:5'],
            'contact_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
        ])->validate();

        $mi = trim((string) ($data['client_middle_initial'] ?? $guess['middle_initial'] ?? ''));

        $ticket->forceFill([
            'client_type' => $user->user_type ?? UserType::Student,
            'client_id_number' => $user->id_number,
            'client_last_name' => trim((string) (($data['client_last_name'] ?? null) ?: $guess['last_name'])),
            'client_first_name' => trim((string) (($data['client_first_name'] ?? null) ?: $guess['first_name'])),
            'client_middle_initial' => $mi !== '' ? rtrim($mi, '.') : null,
            'client_sex' => $user->sex,
            'client_contact_number' => (($data['contact_number'] ?? null) ?: $user->phone) ?: null,
        ]);
    }

    /**
     * Best-effort split of "Juan P. Dela Cruz" into parts. Always shown to the
     * user for confirmation; never relied on silently.
     *
     * @return array{first_name:string,middle_initial:?string,last_name:string}
     */
    public static function guessName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        if (count($parts) < 2) {
            return ['first_name' => trim($name), 'middle_initial' => null, 'last_name' => trim($name)];
        }

        // A token like "P." or "P" is the middle initial; everything after it is the surname.
        foreach ($parts as $i => $part) {
            if ($i > 0 && $i < count($parts) - 1 && preg_match('/^[A-Za-z]\.?$/', $part)) {
                return [
                    'first_name' => implode(' ', array_slice($parts, 0, $i)),
                    'middle_initial' => rtrim($part, '.'),
                    'last_name' => implode(' ', array_slice($parts, $i + 1)),
                ];
            }
        }

        return ['first_name' => implode(' ', array_slice($parts, 0, -1)), 'middle_initial' => null, 'last_name' => end($parts)];
    }

    /** Only active child categories ("transaction types") can be chosen, not groups. */
    private function selectableCategory(int $id): TicketCategory
    {
        $category = TicketCategory::active()->with(['fields' => fn ($q) => $q->where('is_active', true), 'defaultPriority'])->find($id);

        if (! $category || ($category->parent_id === null && TicketCategory::where('parent_id', $category->id)->exists())) {
            throw ValidationException::withMessages(['category_id' => __('Please choose a transaction type.')]);
        }

        return $category;
    }

    /**
     * Validate dynamic category fields and return a labelled snapshot.
     *
     * @return list<array{key:string,label:string,value:mixed}>
     */
    private function validateDetails(TicketCategory $category, array $input): array
    {
        $rules = [];
        foreach ($category->fields as $field) {
            $r = [$field->is_required ? 'required' : 'nullable'];
            $r = [...$r, ...match ($field->type) {
                'number' => ['integer', 'min:0', 'max:1000000'],
                'select' => ['string', Rule::in($field->options ?? [])],
                'textarea' => ['string', 'max:2000'],
                default => ['string', 'max:255'],
            }];
            $rules["details.{$field->key}"] = $r;
        }

        $attributes = $category->fields->mapWithKeys(fn ($f) => ["details.{$f->key}" => $f->label])->all();
        Validator::make(['details' => $input], $rules, [], $attributes)->validate();

        return $category->fields
            ->filter(fn ($f) => filled($input[$f->key] ?? null))
            ->map(fn ($f) => ['key' => $f->key, 'label' => $f->label, 'value' => $input[$f->key]])
            ->values()
            ->all();
    }

    private function lock(Ticket $ticket): Ticket
    {
        return Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
    }

    private function ensureOpen(Ticket $ticket): void
    {
        if (! $ticket->status->isOpen()) {
            throw ValidationException::withMessages(['ticket' => __('This transaction is already :status.', ['status' => strtolower($ticket->status->label())])]);
        }
    }

    private function transition(Ticket $ticket, TicketStatus $to, ?User $actor, ?string $remarks, TicketSource $source = TicketSource::Web): void
    {
        $from = $ticket->status;

        if (! $from->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'ticket' => __('A :from transaction cannot be moved to :to.', ['from' => $from->label(), 'to' => $to->label()]),
            ]);
        }

        $ticket->status = $to;
        $this->history($ticket, $from, $to, $actor, $remarks, $source);
    }

    private function history(Ticket $ticket, ?TicketStatus $from, TicketStatus $to, ?User $actor, ?string $remarks, TicketSource $source = TicketSource::Web): void
    {
        $h = new TicketStatusHistory;
        $h->forceFill([
            'ticket_id' => $ticket->id,
            'from_status' => $from,
            'to_status' => $to,
            'changed_by_id' => $actor?->id,
            'remarks' => $remarks ? mb_substr($remarks, 0, 1000) : null,
            'source' => $source,
            'created_at' => now(),
        ])->save();
    }

    private function recordAssignment(Ticket $ticket, User $assignee, User $by, string $type, ?string $remarks = null): void
    {
        $this->endCurrentAssignment($ticket);

        $a = new TicketAssignment;
        $a->forceFill([
            'ticket_id' => $ticket->id,
            'assigned_to_id' => $assignee->id,
            'assigned_by_id' => $by->id,
            'type' => $type,
            'remarks' => $remarks,
            'assigned_at' => now(),
        ])->save();
    }

    private function endCurrentAssignment(Ticket $ticket): void
    {
        TicketAssignment::where('ticket_id', $ticket->id)->whereNull('ended_at')->update(['ended_at' => now()]);
    }

    private function storeMessage(Ticket $ticket, User $author, string $body, TicketSource $source = TicketSource::Web): TicketMessage
    {
        $message = new TicketMessage;
        $message->forceFill(['ticket_id' => $ticket->id, 'user_id' => $author->id, 'body' => $body, 'source' => $source])->save();

        if ($author->isMis() && $author->id !== $ticket->requester_id && $ticket->first_responded_at === null) {
            Ticket::whereKey($ticket->id)->update(['first_responded_at' => now()]);
            $ticket->first_responded_at = now();
        }

        return $message;
    }
}
