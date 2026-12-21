<?php

namespace App\Service;

use App\Entity\Notification;
use App\Enum\NotificationStatus;
use App\Enum\NotificationType;
use App\Repository\NotificationRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

class NotificationProcessor
{
   public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly NotificationRepository $notificationRepository,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.mailer.from%')]
        private readonly string $mailerFrom,
        #[Autowire('%app.mailer.from_name%')]
        private readonly string $mailerFromName,
        #[Autowire('%app.notification.max_attempts%')]
        private readonly int $maxAttempts,
        #[Autowire('%app.notification.retry_delay%')]
        private readonly int $retryDelay,
        #[Autowire('%app.notification.processing_timeout%')]
        private readonly int $processingTimeout
    ) {
    }

    public function process(Notification $notification): bool
    {
        if ($notification->getStatus() !== NotificationStatus::PENDING) {
            throw new \LogicException(
                'Only pending notifications can be processed.'
            );
        }

        $notification
            ->setStatus(NotificationStatus::PROCESSING)
            ->incrementAttempts();

        $this->entityManager->flush();

        $success = false;

        try {
            $email = $this->createEmail($notification);

            $this->mailer->send($email);

            $notification
                ->setStatus(NotificationStatus::COMPLETED)
                ->setDateSent(new DateTimeImmutable())
                ->setLastError(null);

            $success = true;

        } catch (\Exception $exception) {
            $notification
                ->setStatus(NotificationStatus::ERROR)
                ->setLastError($exception->getMessage());

            $this->logger->error(
                'Notification sending failed.',
                [
                    'notificationId' => $notification->getId(),
                    'type' => $notification->getType()->value,
                ]
            );
        }

        $this->entityManager->flush();

        return $success;
    }

    public function prepareRetries(int $limit = 50): int
    {
        $dateLimit = (new DateTimeImmutable())
            ->modify('-'.$this->retryDelay.' minutes');

        $notifications = $this->notificationRepository->findRetryable(
            $this->maxAttempts,
            $dateLimit,
            $limit
        );

        foreach ($notifications as $notification) {
            $notification->setStatus(NotificationStatus::PENDING);
        }

        $this->entityManager->flush();

        return count($notifications);
    }

    public function recoverStalled(int $limit = 50): int
    {
        $dateLimit = (new DateTimeImmutable())
            ->modify('-'.$this->processingTimeout.' minutes');

        $notifications = $this->notificationRepository->findStalled(
            $dateLimit,
            $limit
        );

        foreach ($notifications as $notification) {
            $notification
                ->setStatus(NotificationStatus::ERROR)
                ->setLastError(
                    'Notification processing interrupted. Delivery status unknown.'
                );

            $this->logger->warning(
                'Stalled notification recovered.',
                [
                    'notificationId' => $notification->getId(),
                    'attempts' => $notification->getAttempts(),
                ]
            );
        }

        $this->entityManager->flush();

        return count($notifications);
    }

    private function createEmail(
        Notification $notification
    ): TemplatedEmail {
        $type = $notification->getType();

        return (new TemplatedEmail())
            ->from(new Address(
                $this->mailerFrom,
                $this->mailerFromName
            ))
            ->to($notification->getEmail())
            ->subject('TrainFactory - '.$type->getLabel())
            ->htmlTemplate($this->getTemplate($type))
            ->context($notification->getPayload() ?? []);
    }

    private function getTemplate(NotificationType $type): string
    {
        return 'emails/account/'.match ($type) {
            NotificationType::ACCOUNT_DELETION_REQUEST
                => 'deletion_request.html.twig',

            NotificationType::ACCOUNT_DELETION_REQUEST_ACKNOWLEDGED
                => 'deletion_request_acknowledged.html.twig',

            NotificationType::ACCOUNT_DELETED
                => 'deleted.html.twig',

            NotificationType::ACCOUNT_DELETION_CANCELLED
                => 'deletion_cancelled.html.twig',

            NotificationType::ACCOUNT_DELETION_CANCELLATION_ACKNOWLEDGED
                => 'deletion_cancellation_acknowledged.html.twig',
        };
    }
}
