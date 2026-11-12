<?php

namespace App\Enums;

/**
 * Built-in roles. Their slugs are stable identifiers; display names and
 * permission sets are stored in the database and editable by administrators.
 */
enum RoleSlug: string
{
    case Requester = 'requester';
    case MisStaff = 'mis_staff';
    case Supervisor = 'supervisor';
    case Administrator = 'administrator';

    public function label(): string
    {
        return match ($this) {
            self::Requester => 'Requester',
            self::MisStaff => 'MIS Personnel',
            self::Supervisor => 'MIS Supervisor',
            self::Administrator => 'System Administrator',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Requester => 'Students, faculty, and personnel who submit support requests.',
            self::MisStaff => 'MIS personnel who claim and resolve tickets.',
            self::Supervisor => 'Oversees the queue, assigns tickets, and reviews performance.',
            self::Administrator => 'Full system configuration and account management.',
        };
    }

    /** Whether this role belongs to the MIS office (i.e. handles tickets). */
    public function isMis(): bool
    {
        return $this !== self::Requester;
    }
}
