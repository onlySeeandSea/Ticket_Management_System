<?php

namespace App\Enums;

/** Channel a ticket or message came through. */
enum TicketSource: string
{
    case Web = 'web';
    case Guest = 'guest'; // submitted without logging in (e.g. locked-out students)
    case Discord = 'discord';
    case Email = 'email';
    case Staff = 'staff'; // logged by MIS on behalf of a requester (walk-in / phone)

    public function label(): string
    {
        return match ($this) {
            self::Web => 'Website',
            self::Guest => 'Website (not logged in)',
            self::Discord => 'Discord',
            self::Email => 'Email',
            self::Staff => 'Walk-in (logged by MIS)',
        };
    }
}
