<?php

namespace App\Enum;

enum NotificationActionStatus: string
{
    case PENDING = 'pending';

    case PROCESSING = 'processing';

    case COMPLETED = 'completed';

    case ERROR = 'error';

    case CANCELLED = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::PENDING => 'En attente',
            self::PROCESSING => 'En cours de traitement',
            self::COMPLETED => 'Envoyée',
            self::ERROR => 'Erreur d’envoi',
            self::CANCELLED => 'Annulée',
        };
    }

    public function getCssClass(): string
    {
        return match ($this) {
            self::PENDING => 'bg-amber-100 text-amber-800',
            self::PROCESSING => 'bg-blue-100 text-blue-800',
            self::COMPLETED => 'bg-green-100 text-green-800',
            self::ERROR => 'bg-red-100 text-red-800',
            self::CANCELLED => 'bg-slate-100 text-slate-600',
        };
    }
}
