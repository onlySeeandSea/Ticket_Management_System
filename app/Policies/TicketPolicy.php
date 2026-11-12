<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

/**
 * Record-level rules for a single transaction. Role-level abilities come from
 * App\Enums\Permission; this policy combines them with ownership/assignment.
 */
class TicketPolicy
{
    /** Days after resolution/closure during which the requester may reopen. */
    public const REOPEN_WINDOW_DAYS = 30;

    public function view(User $user, Ticket $ticket): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return $this->isRequester($user, $ticket)
            || $user->hasPermission(Permission::TicketsViewAll)
            || ($user->hasPermission(Permission::TicketsViewQueue) && (
                $ticket->assigned_to_id === $user->id
                || $ticket->logged_by_id === $user->id
                || ($ticket->assigned_to_id === null && $ticket->status->isOpen())
            ));
    }

    public function claim(User $user, Ticket $ticket): bool
    {
        return $user->hasPermission(Permission::TicketsClaim)
            && $ticket->assigned_to_id === null
            && $ticket->status->isOpen();
    }

    public function assign(User $user, Ticket $ticket): bool
    {
        return $user->hasPermission(Permission::TicketsAssign) && $ticket->status->isOpen();
    }

    /** Start work / mark pending requester. */
    public function updateStatus(User $user, Ticket $ticket): bool
    {
        return $ticket->status->isOpen()
            && $ticket->status !== TicketStatus::New
            && $user->hasPermission(Permission::TicketsUpdateStatus)
            && ($this->isHandler($user, $ticket) || $user->hasPermission(Permission::TicketsAssign));
    }

    /** RESULTS section (accomplished / unaccomplished / follow-up / endorsement). */
    public function recordResult(User $user, Ticket $ticket): bool
    {
        return $ticket->status->isOpen()
            && $user->hasPermission(Permission::TicketsResolve)
            && ($this->isHandler($user, $ticket)
                || $user->hasPermission(Permission::TicketsAssign)
                || ($ticket->assigned_to_id === null && $user->hasPermission(Permission::TicketsClaim)));
    }

    public function close(User $user, Ticket $ticket): bool
    {
        return $ticket->status === TicketStatus::Resolved && $user->hasPermission(Permission::TicketsClose);
    }

    public function cancel(User $user, Ticket $ticket): bool
    {
        if (! $ticket->status->isOpen()) {
            return false;
        }

        // Requesters may withdraw a request nobody has picked up yet.
        if ($this->isRequester($user, $ticket) && $ticket->status === TicketStatus::New) {
            return true;
        }

        return $user->hasPermission(Permission::TicketsAssign)
            || ($this->isHandler($user, $ticket) && $user->hasPermission(Permission::TicketsUpdateStatus));
    }

    public function reopen(User $user, Ticket $ticket): bool
    {
        if (! in_array($ticket->status, [TicketStatus::Resolved, TicketStatus::Closed], true)) {
            return false;
        }

        if ($user->hasPermission(Permission::TicketsAssign)) {
            return true;
        }

        $since = $ticket->closed_at ?? $ticket->resolved_at ?? $ticket->updated_at;

        return $this->isRequester($user, $ticket) && $since->gt(now()->subDays(self::REOPEN_WINDOW_DAYS));
    }

    /** Requester confirms completion (digital client signature). */
    public function acknowledge(User $user, Ticket $ticket): bool
    {
        return $this->isRequester($user, $ticket) && $ticket->status === TicketStatus::Resolved;
    }

    public function reply(User $user, Ticket $ticket): bool
    {
        if (in_array($ticket->status, [TicketStatus::Closed, TicketStatus::Canceled], true)) {
            return false;
        }

        return $this->isRequester($user, $ticket)
            || $this->isHandler($user, $ticket)
            || $user->hasPermission(Permission::TicketsViewAll);
    }

    public function viewInternalNotes(User $user, Ticket $ticket): bool
    {
        return $user->hasPermission(Permission::TicketsInternalNotes) && $this->view($user, $ticket);
    }

    public function addInternalNote(User $user, Ticket $ticket): bool
    {
        return $this->viewInternalNotes($user, $ticket);
    }

    public function print(User $user, Ticket $ticket): bool
    {
        return $this->view($user, $ticket);
    }

    private function isRequester(User $user, Ticket $ticket): bool
    {
        return $ticket->requester_id !== null && $ticket->requester_id === $user->id;
    }

    private function isHandler(User $user, Ticket $ticket): bool
    {
        return $ticket->assigned_to_id !== null && $ticket->assigned_to_id === $user->id;
    }
}
