<?php

namespace App\Service;

use App\Entity\Notification;
use App\Entity\User;
use App\Enum\NotificationActionStatus;
use App\Enum\NotificationStatus;
use App\Enum\NotificationType;
use App\Model\Notification\AccountDeletionRequestPayload;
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
        private readonly int $processingTimeout,
        #[Autowire('%app.base_url%')]
        private readonly string $baseUrl,
        #[Autowire('%app.account_deletion.reflection_days%')]
        private readonly int $reflectionDays,
        private readonly AccountDeletionRequestService $accountDeletionRequestService,
    ) {
    }

    public function process(Notification $notification): bool
    {
        $success = false;

        if ($notification->getStatus() !== NotificationStatus::PENDING) {
            throw new \LogicException(
                'Only pending notifications can be processed.'
            );
        }

        if (
            $notification->getType() === NotificationType::ACCOUNT_DELETION_REQUEST
            && $notification->getActionStatus() === NotificationActionStatus::CANCELLED
        ) {
            $notification->setStatus(NotificationStatus::CANCELLED);
            $this->entityManager->flush();
            return $success;
        }

        $notification
            ->setStatus(NotificationStatus::PROCESSING)
            ->incrementAttempts();

        $this->entityManager->flush();


        try {
            $this->sendNotification($notification);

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

    private function sendNotification(Notification $notification): void
    {
        $context = $notification->getPayload() ?? [];

        if ($notification->getType() === NotificationType::ACCOUNT_DELETED) {
            $context['dateDeleted'] = $notification
                ->getDateCreate()->format(\DateTimeInterface::ATOM);
        }
        match ($notification->getType()) {
            NotificationType::ACCOUNT_DELETION_REQUEST =>
                $this->sendAccountDeletionRequest($notification),

            default =>
                $this->mailer->send(
                    $this->createEmail(
                        $notification->getEmail(),
                        $notification->getType(),
                        $context
                    )
                ),
        };
    }

    private function sendAccountDeletionRequest(
        Notification $notification
    ): void {
        $payload = AccountDeletionRequestPayload::fromArray(
            $notification->getPayload()
        );

        if ($payload->getDateRecipientSent() === null) {
            $user = $this->entityManager->find(
                User::class,
                $payload->getUserId()
            );

            if ($user === null) {
                throw new \LogicException('Utilisateur introuvable.');
            }

            $recipient = $this->accountDeletionRequestService->resolveRecipient($user);

            $notification->setEmail($recipient->getEmail());


            $context = $payload->toArray();

            unset($context['cancellationTokenHash']);

            $this->mailer->send(
                $this->createEmail(
                    $notification->getEmail(),
                    $notification->getType(),
                    $context
                )
            );

            $payload->setDateRecipientSent(new DateTimeImmutable());

            $notification->setPayload($payload->toArray());

            $this->entityManager->flush();
        }

        if ($payload->getDateAcknowledgementSent() === null) {
            $this->sendAccountDeletionAcknowledgement(
                $notification,
                $payload
            );
        }
    }

    private function createEmail(
        string $email,
        NotificationType $type,
        array $context = []
    ): TemplatedEmail {
        if (array_key_exists('email', $context)) {
            $context['userEmail'] = $context['email'];
            unset($context['email']);
        }

        return (new TemplatedEmail())
            ->from(new Address(
                $this->mailerFrom,
                $this->mailerFromName
            ))
            ->to($email)
            ->subject('TrainFactory - ' . $type->getLabel())
            ->htmlTemplate($this->getTemplate($type))
            ->context($context);
    }

    private function sendAccountDeletionAcknowledgement(
        Notification $notification,
        AccountDeletionRequestPayload $payload
    ): void {
        $now = new DateTimeImmutable();

        $cancellationToken = bin2hex(random_bytes(32));

        $payload
            ->setCancellationTokenHash(
                hash('sha256', $cancellationToken)
            )
            ->setDateEligible(
                $now->modify('+' . $this->reflectionDays . ' days')
            );

        $notification->setPayload($payload->toArray());

        $this->entityManager->flush();

        $cancellationUrl = rtrim($this->baseUrl, '/')
            . '/notification/cancel/'
            . $cancellationToken;

        $context = $payload->toArray();

        unset($context['cancellationTokenHash']);

        $context['cancellationUrl'] = $cancellationUrl;
        $context['reflectionDays'] = $this->reflectionDays;

        $this->mailer->send(
            $this->createEmail(
                $payload->getEmail(),
                NotificationType::ACCOUNT_DELETION_REQUEST_ACKNOWLEDGED,
                $context
            )
        );

        $payload->setDateAcknowledgementSent(
            new DateTimeImmutable()
        );

        $notification->setPayload($payload->toArray());

        $this->entityManager->flush();
    }

    private function getTemplate(NotificationType $type): string
    {
        return 'emails/account/'.match ($type) {
            NotificationType::ACCOUNT_DELETION_REQUEST => 'deletion_request.html.twig',
            NotificationType::ACCOUNT_DELETION_REQUEST_ACKNOWLEDGED => 'deletion_request_acknowledged.html.twig',
            NotificationType::ACCOUNT_DELETED => 'deleted.html.twig',
            NotificationType::ACCOUNT_DELETION_CANCELLED => 'deletion_cancelled.html.twig',
            NotificationType::ACCOUNT_DELETION_CANCELLATION_ACKNOWLEDGED => 'deletion_cancellation_acknowledged.html.twig',
            NotificationType::ORGANIZATION_EMPTY => 'organization_empty.html.twig',
        };
    }
}
