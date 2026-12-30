<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Unit;

use App\Entity\{Notification, User};
use App\Enum\{NotificationActionStatus, NotificationStatus, NotificationType};
use App\Repository\NotificationRepository;
use App\Service\{AccountDeletionRequestService, NotificationProcessor};
use App\Tests\TrainFactory\Support\Fixtures;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\{DataProvider, Group};
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;

final class NotificationProcessorTest extends TestCase
{
    private function createProcessor(
        ?MailerInterface $mailer = null,
        ?NotificationRepository $repo = null,
        ?LoggerInterface $logger = null,
        ?AccountDeletionRequestService $requestService = null,
        ?EntityManagerInterface $em = null
    ): NotificationProcessor {
        if ($em === null) {
            $emStub = $this->createStub(EntityManagerInterface::class);
            $emStub->method('find')->willReturn(
                Fixtures::user(User::ROLE_CREATOR, id: 42, active: false)
            );
            $em = $emStub;
        }

        if ($requestService === null) {
            $requestServiceStub = $this->createStub(AccountDeletionRequestService::class);
            $requestServiceStub->method('resolveRecipient')->willReturn(
                Fixtures::user(User::ROLE_ADMIN)->setEmail('admin@example.test')
            );
            $requestService = $requestServiceStub;
        }

        return new NotificationProcessor(
            $em,
            $repo ?? $this->createStub(NotificationRepository::class),
            $mailer ?? $this->createStub(MailerInterface::class),
            $logger ?? $this->createStub(LoggerInterface::class),
            'noreply@example.test',
            'TrainFactory',
            5,
            15,
            30,
            'https://example.test/',
            7,
            $requestService
        );
    }

    public function testTwoEmailsOneNotificationAndHashedToken(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $notification = Fixtures::notification();
        $messages = [];
        $mailer->expects(self::exactly(2))->method('send')->willReturnCallback(function (TemplatedEmail $email) use (&$messages, $notification): void {
            self::assertSame(NotificationStatus::PROCESSING, $notification->getStatus());
            $messages[] = $email;
        });
        $processor = $this->createProcessor(mailer: $mailer);
        self::assertTrue($processor->process($notification));
        self::assertSame(NotificationStatus::COMPLETED, $notification->getStatus());
        self::assertSame(NotificationActionStatus::PENDING, $notification->getActionStatus());
        self::assertSame(1, $notification->getAttempts());
        self::assertSame('admin@example.test', $messages[0]->getTo()[0]->getAddress());
        self::assertSame('requester@example.test', $messages[1]->getTo()[0]->getAddress());
        self::assertSame('emails/account/deletion_request.html.twig', $messages[0]->getHtmlTemplate());
        self::assertSame('emails/account/deletion_request_acknowledged.html.twig', $messages[1]->getHtmlTemplate());
        $context = $messages[1]->getContext();
        $token = basename($context['cancellationUrl']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        self::assertSame(hash('sha256', $token), $notification->getPayload()['cancellationTokenHash']);
        self::assertArrayNotHasKey('cancellationTokenHash', $context);
        self::assertArrayNotHasKey('cancellationTokenHash', $messages[0]->getContext());
        self::assertSame(7, $context['reflectionDays']);
        self::assertNotNull($notification->getPayload()['dateRecipientSent']);
        self::assertNotNull($notification->getPayload()['dateAcknowledgementSent']);
        self::assertStringNotContainsString($token, json_encode($notification->getPayload(), JSON_THROW_ON_ERROR));
    }

    public function testFailureAndRetryDoesNotResendFirstEmail(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $logger = $this->createMock(LoggerInterface::class);
        $notification = Fixtures::notification();
        $recipients = [];
        $mailer->expects(self::exactly(3))->method('send')->willReturnCallback(function (TemplatedEmail $email) use (&$recipients): void {
            $recipients[] = $email->getTo()[0]->getAddress();
            if (count($recipients) === 2) {
                throw new \RuntimeException('SMTP unavailable');
            }
        });
        $logger->expects(self::once())->method('error');
        $processor = $this->createProcessor(mailer: $mailer, logger: $logger);
        self::assertFalse($processor->process($notification));
        self::assertSame(NotificationStatus::ERROR, $notification->getStatus());
        self::assertSame('SMTP unavailable', $notification->getLastError());
        self::assertNotNull($notification->getPayload()['dateRecipientSent']);
        self::assertNull($notification->getPayload()['dateAcknowledgementSent']);
        $notification->setStatus(NotificationStatus::PENDING);
        self::assertTrue($processor->process($notification));
        self::assertSame(['admin@example.test', 'requester@example.test', 'requester@example.test'], $recipients);
        self::assertSame(2, $notification->getAttempts());
        self::assertNull($notification->getLastError());
    }

    public function testFailureOfFirstEmailLeavesBothUnsent(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $notification = Fixtures::notification();
        $mailer->expects(self::once())->method('send')->willThrowException(new \RuntimeException('SMTP unavailable'));
        $processor = $this->createProcessor(mailer: $mailer);
        self::assertFalse($processor->process($notification));
        self::assertNull($notification->getPayload()['dateRecipientSent']);
        self::assertNull($notification->getPayload()['dateAcknowledgementSent']);
        self::assertSame(NotificationStatus::ERROR, $notification->getStatus());
    }

    public static function otherTypes(): iterable
    {
        yield [NotificationType::ACCOUNT_DELETION_REQUEST_ACKNOWLEDGED, 'deletion_request_acknowledged'];
        yield [NotificationType::ACCOUNT_DELETED, 'deleted'];
        yield [NotificationType::ORGANIZATION_EMPTY, 'organization_empty'];
        yield [NotificationType::ACCOUNT_DELETION_CANCELLED, 'deletion_cancelled'];
        yield [NotificationType::ACCOUNT_DELETION_CANCELLATION_ACKNOWLEDGED, 'deletion_cancellation_acknowledged'];
    }

    #[DataProvider('otherTypes')]
    public function testOtherNotificationTemplates(
        NotificationType $type,
        string $template
    ): void {
        $mailer = $this->createMock(MailerInterface::class);
        $dateCreate = new DateTimeImmutable('2026-12-30T13:00:00+01:00');

        $notification = (new Notification())
            ->setEmail('user@example.test')
            ->setType($type)
            ->setPayload(['firstname' => 'Jean'])
            ->setDateCreate($dateCreate);

        $expectedContext = ['firstname' => 'Jean'];

        if ($type === NotificationType::ACCOUNT_DELETED) {
            $expectedContext['dateDeleted'] = $dateCreate
                ->format(\DateTimeInterface::ATOM);
        }

        $mailer->expects(self::once())
            ->method('send')
            ->with(self::callback(
                static fn(TemplatedEmail $email) =>
                    $email->getHtmlTemplate() ===
                        'emails/account/'.$template.'.html.twig'
                    && $email->getContext() === $expectedContext
            ));

        $processor = $this->createProcessor(mailer: $mailer);

        self::assertTrue($processor->process($notification));
    }

    public function testNonPendingCannotBeProcessed(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $this->expectException(\LogicException::class);
        $processor = $this->createProcessor(mailer: $mailer);
        $processor->process(Fixtures::notification()->setStatus(NotificationStatus::COMPLETED));
    }

    public function testPrepareRetriesAndRecoverStalled(): void
    {
        $repo = $this->createMock(NotificationRepository::class);
        $logger = $this->createMock(LoggerInterface::class);
        $error = Fixtures::notification()->setStatus(NotificationStatus::ERROR)->setAttempts(2);
        $stalled = Fixtures::notification()->setStatus(NotificationStatus::PROCESSING);
        $repo->expects(self::once())->method('findRetryable')->with(5, self::callback(static fn(DateTimeImmutable $date) => abs($date->getTimestamp() - time() + 900) < 5), 10)->willReturn([$error]);
        $repo->expects(self::once())->method('findStalled')->with(self::callback(static fn(DateTimeImmutable $date) => abs($date->getTimestamp() - time() + 1800) < 5), 10)->willReturn([$stalled]);
        $logger->expects(self::once())->method('warning');
        $processor = $this->createProcessor(repo: $repo, logger: $logger);
        self::assertSame(1, $processor->prepareRetries(10));
        self::assertSame(NotificationStatus::PENDING, $error->getStatus());
        self::assertSame(2, $error->getAttempts());
        self::assertSame(1, $processor->recoverStalled(10));
        self::assertSame(NotificationStatus::ERROR, $stalled->getStatus());
        self::assertNotEmpty($stalled->getLastError());
    }

    #[Group('regression')]
    public function testAcknowledgementContainsActualPublicRoute(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $url = null;
        $mailer->method('send')->willReturnCallback(static function (TemplatedEmail $email) use (&$url): void {
            $url = $email->getContext()['cancellationUrl'] ?? $url;
        });
        $processor = $this->createProcessor(mailer: $mailer);
        self::assertTrue($processor->process(Fixtures::notification()));
        self::assertMatchesRegularExpression('~^https://example\.test/notification/cancel/[a-f0-9]{64}$~', $url);
    }
    #[Group('regression')]
    public function testCancelledBusinessRequestMustNotSendDeletionRequestEmails(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $notification = Fixtures::notification()->setActionStatus(NotificationActionStatus::CANCELLED);
        $mailer->expects(self::never())->method('send');
        $processor = $this->createProcessor(mailer: $mailer);
        try {
            $processor->process($notification);
        } catch (\LogicException) {
            // Le refus explicite du traitement est également acceptable.
        }
    }

    public function testPendingRecipientIsResolvedAgainBeforeFirstEmail(): void
    {
        $notification = Fixtures::notification();
        $newEmail = 'new-admin@example.test';

        $requests = $this->createMock(AccountDeletionRequestService::class);
        $requests->expects(self::once())
            ->method('resolveRecipient')
            ->willReturn(Fixtures::user(User::ROLE_ADMIN)->setEmail($newEmail));

        $recipients = [];
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::exactly(2))
            ->method('send')
            ->willReturnCallback(static function (TemplatedEmail $email) use (&$recipients): void {
                $recipients[] = $email->getTo()[0]->getAddress();
            });

        $processor = $this->createProcessor(
            mailer: $mailer,
            requestService: $requests
        );

        self::assertTrue($processor->process($notification));
        self::assertSame([$newEmail, 'requester@example.test'], $recipients);
        self::assertSame($newEmail, $notification->getEmail());
        self::assertSame(NotificationStatus::COMPLETED, $notification->getStatus());
    }

    public function testMissingRequesterDoesNotSendDeletionRequestEmails(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('find')->willReturn(null);

        $requests = $this->createMock(AccountDeletionRequestService::class);
        $requests->expects(self::never())->method('resolveRecipient');

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');

        $notification = Fixtures::notification();

        $processor = $this->createProcessor(
            mailer: $mailer,
            requestService: $requests,
            em: $em
        );

        self::assertFalse($processor->process($notification));
        self::assertSame(NotificationStatus::ERROR, $notification->getStatus());
        self::assertNull($notification->getPayload()['dateRecipientSent']);
        self::assertNull($notification->getPayload()['dateAcknowledgementSent']);
    }
}
