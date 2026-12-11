<?php

namespace App\Enum;

enum ActiveState : string
{
    case ACTIVE = 'activer';
    case DESACTIVER = 'desactiver';

     public function label() : string
    {
        return match ($this) {
            self::ACTIVE => 'Activer',
            self::DESACTIVER => 'Désactiver',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::ACTIVE => 'blue',
            self::DESACTIVER => 'red',
        };
    }

    public function getBorderClass(): string
    {
        return match ($this) {
            self::ACTIVE => 'border-4 border-blue-500',
            self::DESACTIVER => 'border-4 border-red-500',
        };
    }

    public function getBadgeClass(): string
    {
        return match ($this) {
            self::ACTIVE  => 'bg-blue-100 text-blue-800',
            self::DESACTIVER => 'bg-red-200 text-red-700',
        };
    }
}
