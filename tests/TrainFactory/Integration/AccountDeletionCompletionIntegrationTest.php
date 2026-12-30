<?php

declare(strict_types=1);

namespace App\Tests\TrainFactory\Integration;

use App\Entity\{Notification, RefreshToken, User};
use App\Enum\{NotificationActionStatus, NotificationStatus, NotificationType, Visibility};
use App\Repository\{NotificationRepository, UserRepository};
use App\Service\{AccountDeletionService, NotificationService, RefreshTokenService};
use App\Tests\TrainFactory\Support\{DatabaseTestCase, Fixtures};
use DateTime;
use DateTimeImmutable;
use RuntimeException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class AccountDeletionCompletionIntegrationTest extends DatabaseTestCase
{
    public function testFailureRollsBackResourceTransferTokensAndNotifications(): void
    {
        $org = $this->organization();
        $admin = $this->user(User::ROLE_ADMIN, $org);
        $user = $this->user(User::ROLE_CREATOR, $org, false);
        $userId = $user->getId();
        $email = $user->getEmail();
        $cancellationToken = bin2hex(random_bytes(32));

        $payload = Fixtures::payload($user, $cancellationToken)
            ->setDateRequest(new DateTimeImmutable('-8 days'))
            ->setDateEligible(new DateTimeImmutable('-1 day'));

        $notification = Fixtures::notification($user, $cancellationToken)
            ->setPayload($payload->toArray())
            ->setStatus(NotificationStatus::COMPLETED);

        $exercise = Fixtures::exercise('Exercice privé', $user)
            ->setVisibility(Visibility::PRIVATE);

        $rawRefreshToken = bin2hex(random_bytes(32));
        $refreshToken = new RefreshToken();
        $refreshToken->setRefreshToken($rawRefreshToken);
        $refreshToken->setUsername($user->getUserIdentifier());
        $refreshToken->setValid(new DateTime('+1 day'));

        $this->persist($notification, $exercise, $refreshToken);
        $notificationId = $notification->getId();
        $exerciseId = $exercise->getId();

        $em = $this->em();
        $connection = $em->getConnection();
        $container = self::getContainer();

        $realNotifications = $container->get(NotificationService::class);
        $notifications = $this->createMock(NotificationService::class);
        $notifications->expects(self::once())
            ->method('create')
            ->willReturnCallback(static function (
                string $email,
                NotificationType $type,
                ?array $payload = null
            ) use ($em, $realNotifications): Notification {
                // Force les écritures avant l'erreur pour tester le rollback réel.
                $realNotifications->create($email, $type, $payload)
                    ->setActionStatus(NotificationActionStatus::COMPLETED);
                $em->flush();
                throw new RuntimeException('Échec simulé avant la suppression définitive.');
            });

        // Les permissions sont testées séparément via les tests fonctionnels.
        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn(true);

        $service = new AccountDeletionService(
            $em,
            $container->get(NotificationRepository::class),
            $notifications,
            $container->get(UserRepository::class),
            $container->get(RefreshTokenService::class),
            $authorization
        );

        try {
            $service->delete($user, $admin);
            self::fail('L’exception simulée devait interrompre la suppression.');
        } catch (RuntimeException $exception) {
            self::assertSame(
                'Échec simulé avant la suppression définitive.',
                $exception->getMessage()
            );
        }

        // L'EntityManager peut être fermé : vérification SQL sur la connexion
        // utilisée par la transaction du test.
        $account = $connection->fetchAssociative(
            'SELECT id, active FROM `user` WHERE id = ?',
            [$userId]
        );
        self::assertNotFalse($account);
        self::assertSame(0, (int) $account['active']);

        $resource = $connection->fetchAssociative(
            'SELECT user_id, visibility FROM exercise WHERE id = ?',
            [$exerciseId]
        );
        self::assertNotFalse($resource);
        self::assertSame($userId, (int) $resource['user_id']);
        self::assertSame(Visibility::PRIVATE->value, $resource['visibility']);

        $request = $connection->fetchAssociative(
            'SELECT status, action_status, payload FROM notification WHERE id = ?',
            [$notificationId]
        );
        self::assertNotFalse($request);
        self::assertSame(NotificationStatus::COMPLETED->value, $request['status']);
        self::assertSame(NotificationActionStatus::PENDING->value, $request['action_status']);
        $after = json_decode($request['payload'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(
            hash('sha256', $cancellationToken),
            $after['cancellationTokenHash']
        );

        self::assertSame(0, (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM notification WHERE type = ? AND email = ?',
            [NotificationType::ACCOUNT_DELETED->value, $email]
        ));

        self::assertSame(1, (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM refresh_tokens WHERE refresh_token = ?',
            [$rawRefreshToken]
        ));
    }
}
