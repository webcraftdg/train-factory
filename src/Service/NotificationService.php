<?php

namespace App\Service;

use App\Entity\Notification;
use App\Enum\NotificationStatus;
use App\Enum\NotificationType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class NotificationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator
    ) {
    }

    public function create(
        string $email,
        NotificationType $type,
        ?array $payload = null
    ): Notification {
        $notification = new Notification();

        $notification
            ->setEmail($email)
            ->setType($type)
            ->setPayload($payload);

        $violations = $this->validator->validate($notification);

        if (count($violations) > 0) {
            throw new ValidationFailedException(
                $notification,
                $violations
            );
        }

        $this->entityManager->persist($notification);

        return $notification;
    }

    public function retry(Notification $notification): void
    {
        if ($notification->getStatus() !== NotificationStatus::ERROR) {
            throw new \LogicException(
                'Only failed notifications can be retried.'
            );
        }

        $notification
            ->setStatus(NotificationStatus::PENDING)
            ->setAttempts(0)
            ->setLastError(null);
    }

    public function cancel(Notification $notification): void
    {
        if (!in_array(
            $notification->getStatus(),
            [
                NotificationStatus::PENDING,
                NotificationStatus::ERROR
            ],
            true
        )) {
            throw new \LogicException(
                'This notification cannot be cancelled.'
            );
        }

        $notification->setStatus(NotificationStatus::CANCELLED);
    }
}
