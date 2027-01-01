<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Integration;

use App\Entity\{Notification, RefreshToken, User};
use App\Enum\{NotificationActionStatus, NotificationStatus};
use App\Repository\NotificationRepository;
use App\Service\{AccountDeletionRequestService, NotificationProcessor, NotificationService, RefreshTokenService};
use App\Tests\TrainFactory\Support\{DatabaseTestCase, Fixtures};
use DateTime;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Mailer\MailerInterface;

final class AccountDeletionIntegrationTest extends DatabaseTestCase
{
    public function testRequestPersistsAndRevokesOnlyOwnRefreshTokensThenCancellationReactivates(): void
    {
        $org = $this->organization();
        $admin = $this->user(User::ROLE_ADMIN, $org);
        $requester = $this->user(User::ROLE_CREATOR, $org);
        $uid = $requester->getId();
        $refreshA = bin2hex(random_bytes(32));
        $refreshB = bin2hex(random_bytes(32));
        $other = bin2hex(random_bytes(32));
        foreach ([[$refreshA, $requester], [$refreshB, $requester], [$other, $admin]] as [$raw, $user]) {
            $refresh = new RefreshToken();
            $refresh->setRefreshToken($raw);
            $refresh->setUsername($user->getUserIdentifier());
            $refresh->setValid(new DateTime('+1 day'));
            $this->persist($refresh);
        }
        $service = self::getContainer()->get(AccountDeletionRequestService::class);
        $n = $service->create($requester);
        $id = $n->getId();
        $this->em()->clear();
        $n = $this->em()->find(Notification::class, $id);
        self::assertSame($admin->getEmail(), $n->getEmail());
        self::assertFalse($this->em()->find(User::class, $uid)->isActive());
        $repo = $this->em()->getRepository(RefreshToken::class);
        self::assertNull($repo->findOneBy(['refreshToken' => $refreshA]));
        self::assertNull($repo->findOneBy(['refreshToken' => $refreshB]));
        self::assertNotNull($repo->findOneBy(['refreshToken' => $other]));

        // SMTP simulé, mais dépôt et flush Doctrine réels.
        $mailer = $this->createMock(MailerInterface::class);
        $rawToken = '';
        $mailer->expects(self::exactly(2))->method('send')->willReturnCallback(static function (TemplatedEmail $email) use (&$rawToken): void {
            if (isset($email->getContext()['cancellationUrl'])) {
                $rawToken = basename($email->getContext()['cancellationUrl']);
            }
        });
        $processor = new NotificationProcessor($this->em(), self::getContainer()->get(NotificationRepository::class),
            $mailer, new NullLogger(), 'noreply@example.test', 'TrainFactory', 5, 15, 30, 'https://example.test', 7, $service);
        self::assertTrue($processor->process($n));
        self::assertMatchesRegularExpression(
            '/\A[a-f0-9]{64}\z/',
            $rawToken
        );
        $n = $this->reload(Notification::class, $id);
        self::assertSame(NotificationStatus::COMPLETED, $n->getStatus());
        self::assertSame(hash('sha256', $rawToken), $n->getPayload()['cancellationTokenHash']);

        $service->cancel($rawToken);
        self::assertTrue($this->reload(User::class, $uid)->isActive());
        self::assertSame(NotificationActionStatus::CANCELLED, $this->em()->find(Notification::class, $id)->getActionStatus());
        self::assertNull($service->findByCancellationToken($rawToken));
    }

    public function testRecipientRepositorySkipsInactiveUsers(): void
    {
        $org = $this->organization();
        $this->user(User::ROLE_ADMIN, $org, false);
        $active = $this->user(User::ROLE_ADMIN, $org);
        $this->user(User::ROLE_ADMIN, $this->organization());
        $repo = self::getContainer()->get(\App\Repository\UserRepository::class);
        self::assertSame($active->getId(), $repo->findActiveByRole(User::ROLE_ADMIN, $org)?->getId());
    }
    public function testFailureRollsBackNotificationAndUserDeactivation(): void
    {
        $org = $this->organization();
        $this->user(User::ROLE_ADMIN, $org);
        $user = $this->user(User::ROLE_CREATOR, $org);
        $id = $user->getId();
        $em = $this->em();
        $connection = $em->getConnection();
        $refresh = $this->createMock(RefreshTokenService::class);
        $refresh->expects(self::once())->method('revokeAll')->willReturnCallback(static function () use ($em): void {
            // Force les écritures avant l'erreur : le rollback doit réellement les annuler.
            $em->flush();
            throw new \RuntimeException('Erreur simulée');
        });
        $service = new AccountDeletionRequestService(
            self::getContainer()->get(NotificationService::class),
            $em,
            7,
            self::getContainer()->get(NotificationRepository::class),
            self::getContainer()->get(\App\Repository\UserRepository::class),
            $refresh,
            self::getContainer()->get(Security::class));
        try {
            $service->create($user);
            self::fail('Exception attendue');
        } catch (\RuntimeException $exception) {
            self::assertSame('Erreur simulée', $exception->getMessage());
        }
        // L'EntityManager peut être fermé par wrapInTransaction : vérification SQL directe.
        self::assertSame(1, (int) $connection->fetchOne('SELECT active FROM `user` WHERE id = ?', [$id]));
        self::assertSame(0, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM notification WHERE JSON_UNQUOTE(JSON_EXTRACT(payload, '$.userId')) = ?", [(string) $id]
        ));
    }

    public static function recipientReplacementCases(): iterable
    {
        yield 'another administrator takes over' => [true];
        yield 'no administrator, fallback to super administrator' => [false];
    }

    #[DataProvider('recipientReplacementCases')]
    public function testQueuedRequestIsReroutedWhenOriginalAdminBecomesInactive(
        bool $hasSuccessor
    ): void {
        $org = $this->organization();
        $oldAdmin = $this->user(User::ROLE_ADMIN, $org);
        $requester = $this->user(User::ROLE_CREATOR, $org);

        $service = self::getContainer()->get(AccountDeletionRequestService::class);
        $notification = $service->create($requester);
        $id = $notification->getId();

        self::assertSame($oldAdmin->getEmail(), $notification->getEmail());

        $oldAdmin->setActive(false);
        $this->em()->flush();

        if ($hasSuccessor) {
            $replacement = $this->user(User::ROLE_ADMIN, $org);
        } else {
            $this->user(User::ROLE_SUPER_ADMIN, null);
            // Si la base de test contient déjà un super-administrateur actif,
            // le repository sélectionne le premier selon son ordre habituel.
            $replacement = self::getContainer()->get(\App\Repository\UserRepository::class)
                ->findActiveByRole(User::ROLE_SUPER_ADMIN);
        }

        self::assertNotNull($replacement);
        $newEmail = $replacement->getEmail();
        self::assertNotSame($oldAdmin->getEmail(), $newEmail);

        $recipients = [];
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::exactly(2))
            ->method('send')
            ->willReturnCallback(static function (TemplatedEmail $email) use (&$recipients): void {
                $recipients[] = $email->getTo()[0]->getAddress();
            });

        $processor = new NotificationProcessor(
            $this->em(),
            self::getContainer()->get(NotificationRepository::class),
            $mailer,
            new NullLogger(),
            'noreply@example.test',
            'TrainFactory',
            5,
            15,
            30,
            'https://example.test',
            7,
            $service
        );

        self::assertTrue($processor->process($notification));
        self::assertSame([$newEmail, $requester->getEmail()], $recipients);

        $fresh = $this->reload(Notification::class, $id);
        self::assertSame($newEmail, $fresh->getEmail());
        self::assertSame(NotificationStatus::COMPLETED, $fresh->getStatus());
        self::assertSame(NotificationActionStatus::PENDING, $fresh->getActionStatus());
    }
}
