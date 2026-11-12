<?php

namespace App\Enums;

/** "Basic Profile" client types on the Transactions Form (FM-TM-MIS-03). */
enum UserType: string
{
    case Student = 'student';
    case Faculty = 'faculty';
    case NonAcademic = 'non_academic';
    case Visitor = 'visitor';

    public function label(): string
    {
        return match ($this) {
            self::Student => 'Student',
            self::Faculty => 'Faculty',
            self::NonAcademic => 'Non-Acad Personnel',
            self::Visitor => 'Visitor',
        };
    }

    /** Types that can self-register (visitors have no institutional email; MIS logs them as walk-ins). */
    public static function selfRegisterable(): array
    {
        return [self::Student, self::Faculty, self::NonAcademic];
    }

    public function idNumberLabel(): string
    {
        return $this === self::Student ? 'Student No.' : 'Employee No.';
    }
}
