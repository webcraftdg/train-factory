<?php

namespace App\Enum;

enum DurationUnit: string
{
    case MINUTE = 'minute';
    case SECOND = 'second';

    public function getLabel(): string
    {
        return match ($this) {
            self::MINUTE => 'Minutes',
            self::SECOND => 'Secondes',
        };
    }

    public function getSymbol(): string
    {
        return match ($this) {
            self::MINUTE => 'min',
            self::SECOND => 's',
        };
    }

     public function toSeconds(int $duration): int
    {
        return match ($this) {
            self::MINUTE => $duration * 60,
            self::SECOND => $duration,
        };
    }
}
