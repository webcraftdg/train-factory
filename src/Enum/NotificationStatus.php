<?php

namespace App\Enum;

enum NotificationStatus: string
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
}
