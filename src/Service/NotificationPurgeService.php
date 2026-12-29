<?php

namespace App\Service;

use App\Enum\NotificationStatus;
use App\Repository\NotificationRepository;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class NotificationPurgeService
{
    public function __construct(
        private readonly NotificationRepository $repository,
        #[Autowire('%app.notification.retention_completed%')]
        private readonly int $retentionCompleted,
        #[Autowire('%app.notification.retention_error%')]
        private readonly int $retentionError,
        #[Autowire('%app.notification.retention_cancelled%')]
        private readonly int $retentionCancelled,
        #[Autowire('%app.notification.max_attempts%')]
        private readonly int $maxAttempts
    ) {
    }

    /**
     * @return array<string, int>
     */
    public function purge(): array
    {
        $now = new DateTimeImmutable();

        return [
            NotificationStatus::COMPLETED->value =>
                $this->repository->purge(
                    NotificationStatus::COMPLETED,
                    $now->modify('-'.$this->retentionCompleted.' days')
                ),

            NotificationStatus::ERROR->value =>
                $this->repository->purge(
                    NotificationStatus::ERROR,
                    $now->modify('-'.$this->retentionError.' days'),
                    $this->maxAttempts
                ),

            NotificationStatus::CANCELLED->value =>
                $this->repository->purge(
                    NotificationStatus::CANCELLED,
                    $now->modify('-'.$this->retentionCancelled.' days')
                ),
        ];
    }
}
