<?php

namespace App\Enums;

/**
 * Ticket lifecycle.
 *
 * NEW -> ACCEPTED -> IN_PROGRESS <-> PENDING_REQUESTER -> RESOLVED -> CLOSED
 *                                                          |
 *                                                          v
 *                                                       REOPENED -> ACCEPTED / IN_PROGRESS
 * Any open status -> CANCELED (withdrawn by the requester or voided by MIS).
 */
enum TicketStatus: string
{
    case New = 'new';
    case Accepted = 'accepted';
    case InProgress = 'in_progress';
    case PendingRequester = 'pending_requester';
    case Resolved = 'resolved';
    case Closed = 'closed';
    case Reopened = 'reopened';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Accepted => 'Accepted',
            self::InProgress => 'In Progress',
            self::PendingRequester => 'Pending Requester',
            self::Resolved => 'Resolved',
            self::Closed => 'Closed',
            self::Reopened => 'Reopened',
            self::Canceled => 'Canceled',
        };
    }

    /** Flux badge colour. */
    public function color(): string
    {
        return match ($this) {
            self::New => 'blue',
            self::Accepted => 'indigo',
            self::InProgress => 'amber',
            self::PendingRequester => 'orange',
            self::Resolved => 'green',
            self::Closed => 'zinc',
            self::Reopened => 'red',
            self::Canceled => 'zinc',
        };
    }

    /**
     * Value for the "Status of Transaction" column of the Clients' Login Sheet
     * (Completed, Pending, Canceled, Processing).
     */
    public function loginSheetLabel(): string
    {
        return match ($this) {
            self::New, self::Accepted => 'Pending',
            self::InProgress, self::PendingRequester, self::Reopened => 'Processing',
            self::Resolved, self::Closed => 'Completed',
            self::Canceled => 'Canceled',
        };
    }

    /**
     * Statuses this status may move to. Enforced by TicketWorkflow; who may
     * perform each move is enforced by TicketPolicy.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::New => [self::Accepted, self::Closed, self::Canceled],
            self::Accepted => [self::InProgress, self::PendingRequester, self::Resolved, self::Closed, self::Canceled],
            self::InProgress => [self::InProgress, self::PendingRequester, self::Resolved, self::Closed, self::Canceled],
            self::PendingRequester => [self::InProgress, self::Resolved, self::Closed, self::Canceled],
            self::Resolved => [self::Closed, self::Reopened],
            self::Closed => [self::Reopened],
            self::Reopened => [self::Accepted, self::InProgress, self::PendingRequester, self::Resolved, self::Closed, self::Canceled],
            self::Canceled => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /** Statuses that count as "open work" for queues and SLA tracking. */
    public function isOpen(): bool
    {
        return ! in_array($this, [self::Resolved, self::Closed, self::Canceled], true);
    }

    /** @return list<self> */
    public static function openStatuses(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isOpen()));
    }
}
