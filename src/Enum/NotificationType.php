<?php

namespace App\Enum;

enum NotificationType: string
{
    case ACCOUNT_DELETION_REQUEST = 'account_deletion_request';
    case ACCOUNT_DELETION_REQUEST_ACKNOWLEDGED = 'account_deletion_request_acknowledged';
    case ACCOUNT_DELETED = 'account_deleted';
    case ACCOUNT_DELETION_CANCELLED = 'account_deletion_cancelled';
    case ACCOUNT_DELETION_CANCELLATION_ACKNOWLEDGED = 'account_deletion_cancellation_acknowledged';
    case ORGANIZATION_EMPTY = 'organization_empty';

    public function getLabel(): string
    {
        return match ($this) {
            self::ACCOUNT_DELETION_REQUEST => 'Demande de suppression de compte',
            self::ACCOUNT_DELETION_REQUEST_ACKNOWLEDGED => 'Accusé de réception de la demande de suppression',
            self::ACCOUNT_DELETED => 'Confirmation de suppression du compte',
            self::ACCOUNT_DELETION_CANCELLED => 'Annulation de la demande de suppression',
            self::ACCOUNT_DELETION_CANCELLATION_ACKNOWLEDGED => 'Confirmation de l’annulation de la demande',
            self::ORGANIZATION_EMPTY => 'Organisation sans utilisateur',
        };
    }
}
