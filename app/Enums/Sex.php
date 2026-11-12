<?php

namespace App\Enums;

/** Recorded for the Clients' Login Sheet (M / F columns). */
enum Sex: string
{
    case Male = 'M';
    case Female = 'F';

    public function label(): string
    {
        return match ($this) {
            self::Male => 'Male',
            self::Female => 'Female',
        };
    }
}
