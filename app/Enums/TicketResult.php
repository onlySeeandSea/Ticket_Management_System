<?php

namespace App\Enums;

/**
 * "RESULTS (To be accomplished by MIS Staff)" on the Transactions Form.
 * Recording a result moves the ticket to the status returned by targetStatus().
 */
enum TicketResult: string
{
    case AccomplishedFirst = 'accomplished_first';
    case AccomplishedFollowUp = 'accomplished_follow_up';
    case Unaccomplished = 'unaccomplished';
    case ForFollowUp = 'for_follow_up';
    case ForEndorsement = 'for_endorsement';

    public function label(): string
    {
        return match ($this) {
            self::AccomplishedFirst => 'Accomplished (1st transaction/request)',
            self::AccomplishedFollowUp => 'Accomplished (after follow-up)',
            self::Unaccomplished => 'Unaccomplished',
            self::ForFollowUp => 'For Follow-up',
            self::ForEndorsement => 'For Approval of/Endorsement to',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::AccomplishedFirst => 'Accomplished',
            self::AccomplishedFollowUp => 'Accomplished (follow-up)',
            self::Unaccomplished => 'Unaccomplished',
            self::ForFollowUp => 'For follow-up',
            self::ForEndorsement => 'Endorsed',
        };
    }

    /**
     * Accomplished -> RESOLVED (requester confirms + feedback).
     * Unaccomplished -> CLOSED (a reason is required).
     * Follow-up / endorsement -> stays open as IN PROGRESS.
     */
    public function targetStatus(): TicketStatus
    {
        return match ($this) {
            self::AccomplishedFirst, self::AccomplishedFollowUp => TicketStatus::Resolved,
            self::Unaccomplished => TicketStatus::Closed,
            self::ForFollowUp, self::ForEndorsement => TicketStatus::InProgress,
        };
    }

    public function requiresReason(): bool
    {
        return $this === self::Unaccomplished;
    }

    public function requiresEndorsee(): bool
    {
        return $this === self::ForEndorsement;
    }
}
