<?php

declare(strict_types=1);

namespace App\Tests\TrainFactory\Functional;

use App\Entity\{Notification, User};
use App\Enum\{NotificationActionStatus, NotificationStatus, NotificationType};
use App\Repository\NotificationRepository;
use App\Tests\TrainFactory\Support\{DatabaseTestCase, Fixtures};
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class AccountDeletionCancellationTest extends DatabaseTestCase
{
    public static function cancellationCases(): iterable
    {
        yield 'admin - email non envoyé' => [
            User::ROLE_ADMIN, User::ROLE_CREATOR, NotificationStatus::PENDING, false,
        ];
        yield 'admin - erreur email' => [
            User::ROLE_ADMIN, User::ROLE_COACH, NotificationStatus::ERROR, false,
        ];
        yield 'super admin - demande d’un admin, email envoyé' => [
            User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN, NotificationStatus::COMPLETED, true,
        ];
    }

    #[DataProvider('cancellationCases')]
    public function testAuthorizedAdministratorCancelsRequest(
        string $actorRole,
        string $targetRole,
        NotificationStatus $status,
        bool $hasToken
    ): void {
        $organization = $this->organization();
        $actor = $this->user(
            $actorRole,
            $actorRole === User::ROLE_SUPER_ADMIN ? null : $organization
        );
        $target = $this->user($targetRole, $organization, false);
        $actorId = $actor->getId();
        $targetId = $target->getId();
        $email = $target->getEmail();
        $jwt = $this->token($actor);

        $token = $hasToken ? bin2hex(random_bytes(32)) : null;
        $notification = $this->pendingRequest($target, $status, $token);
        $notificationId = $notification->getId();

        // Le Normalizer doit exposer l'action autorisée avant l'annulation.
        $this->api('GET', '/api/users', $jwt);
        self::assertResponseIsSuccessful();
        $users = array_column($this->json(), null, 'id');
        self::assertArrayHasKey($targetId, $users);
        self::assertFalse($users[$targetId]['active']);
        self::assertTrue($users[$targetId]['canCancelDeletion']);
        self::assertSame(
            $notificationId,
            (int) $users[$targetId]['accountDeletionRequest']['notificationId']
        );

        $this->api('GET', '/api/notifications/account-deletion-requests/count', $jwt);
        self::assertResponseIsSuccessful();
        $previousCount = $this->json()['count'];
        self::assertGreaterThanOrEqual(1, $previousCount);

        $this->api('POST', $this->apiUrl($targetId, $notificationId), $jwt, [
            'confirmed' => true,
        ]);
        self::assertResponseStatusCodeSame(204);
        $this->assertCancelled($targetId, $notificationId, $actorId, $status);

        $repository = self::getContainer()->get(NotificationRepository::class);
        self::assertFalse($repository->hasPendingAccountDeletionRequest($targetId));
        if ($token !== null) {
            self::assertNull(
                $repository->findAccountDeletionRequestByTokenHash(hash('sha256', $token))
            );
        }

        $this->api('GET', '/api/notifications/account-deletion-requests/count', $jwt);
        self::assertResponseIsSuccessful();
        self::assertSame($previousCount - 1, $this->json()['count']);

        $this->api('GET', '/api/users', $jwt);
        self::assertResponseIsSuccessful();
        $users = array_column($this->json(), null, 'id');
        self::assertArrayHasKey($targetId, $users);
        self::assertTrue($users[$targetId]['active']);
        self::assertFalse($users[$targetId]['canCancelDeletion']);
        self::assertNull($users[$targetId]['accountDeletionRequest']);

        // Le compte peut réellement se reconnecter.
        $this->api('POST', '/api/login', null, [
            'email' => $email,
            'password' => self::PASSWORD,
        ]);
        self::assertResponseIsSuccessful();
        self::assertNotEmpty($this->json()['token']);
    }

    public static function invalidConfirmations(): iterable
    {
        yield 'absente' => [[]];
        yield 'false' => [['confirmed' => false]];
        yield 'entier' => [['confirmed' => 1]];
        yield 'chaîne' => [['confirmed' => 'true']];
    }

    #[DataProvider('invalidConfirmations')]
    public function testApiRequiresExplicitBooleanConfirmation(array $data): void
    {
        $organization = $this->organization();
        $actor = $this->user(User::ROLE_ADMIN, $organization);
        $target = $this->user(User::ROLE_CREATOR, $organization, false);
        $token = bin2hex(random_bytes(32));
        $notification = $this->pendingRequest($target, NotificationStatus::PENDING, $token);
        $connection = $this->em()->getConnection();

        $this->api(
            'POST',
            $this->apiUrl($target->getId(), $notification->getId()),
            $this->token($actor),
            $data
        );
        self::assertResponseStatusCodeSame(400);
        $this->assertRequestUnchanged(
            $connection, $target->getId(), $notification->getId(),
            $target->getEmail(), $token
        );
    }

    public static function forbiddenActors(): iterable
    {
        yield 'admin autre organisation' => [User::ROLE_ADMIN, false, User::ROLE_CREATOR];
        yield 'createur meme organisation' => [User::ROLE_CREATOR, true, User::ROLE_COACH];
        yield 'admin cible un autre admin' => [User::ROLE_ADMIN, true, User::ROLE_ADMIN];
        yield 'super admin cible un autre super admin' => [
            User::ROLE_SUPER_ADMIN, false, User::ROLE_SUPER_ADMIN,
        ];
    }

    #[DataProvider('forbiddenActors')]
    public function testUnauthorizedActorCannotCancel(
        string $actorRole,
        bool $sameOrganization,
        string $targetRole
    ): void {
        $organization = $this->organization();
        $actor = $this->user(
            $actorRole,
            $actorRole === User::ROLE_SUPER_ADMIN
                ? null
                : ($sameOrganization ? $organization : $this->organization())
        );
        $target = $this->user(
            $targetRole,
            $targetRole === User::ROLE_SUPER_ADMIN ? null : $organization,
            false
        );
        $token = bin2hex(random_bytes(32));
        $notification = $this->pendingRequest($target, NotificationStatus::PENDING, $token);
        $connection = $this->em()->getConnection();

        $this->api(
            'POST',
            $this->apiUrl($target->getId(), $notification->getId()),
            $this->token($actor),
            ['confirmed' => true]
        );
        self::assertResponseStatusCodeSame(403);
        $this->assertRequestUnchanged(
            $connection, $target->getId(), $notification->getId(),
            $target->getEmail(), $token
        );
    }

    public function testStaleNotificationIdCannotCancelNewRequest(): void
    {
        $organization = $this->organization();
        $actor = $this->user(User::ROLE_ADMIN, $organization);
        $target = $this->user(User::ROLE_CREATOR, $organization, false);
        $token = bin2hex(random_bytes(32));

        // Première demande déjà annulée, suivie d'une nouvelle demande.
        $old = Fixtures::notification($target)
            ->setActionStatus(NotificationActionStatus::CANCELLED)
            ->setStatus(NotificationStatus::CANCELLED);
        $this->persist($old);
        $current = $this->pendingRequest($target, NotificationStatus::PENDING, $token);
        $connection = $this->em()->getConnection();

        $this->api(
            'POST',
            $this->apiUrl($target->getId(), $old->getId()),
            $this->token($actor),
            ['confirmed' => true]
        );
        self::assertResponseStatusCodeSame(409);

        // Le rollback Doctrine peut fermer l'EntityManager : lecture DBAL.
        $this->assertRequestUnchanged(
            $connection, $target->getId(), $current->getId(),
            $target->getEmail(), $token
        );
    }

    public function testInactiveAccountWithoutRequestCannotBeReactivatedThroughCancellation(): void
    {
        $organization = $this->organization();
        $actor = $this->user(User::ROLE_ADMIN, $organization);
        $target = $this->user(User::ROLE_CREATOR, $organization, false);
        $targetId = $target->getId();
        $connection = $this->em()->getConnection();

        $this->api(
            'POST',
            $this->apiUrl($targetId, 1),
            $this->token($actor),
            ['confirmed' => true]
        );
        self::assertResponseStatusCodeSame(409);
        self::assertSame(0, (int) $connection->fetchOne(
            'SELECT active FROM `user` WHERE id = ?', [$targetId]
        ));
        self::assertSame(0, $this->confirmationCount($connection, $target->getEmail()));
    }

    public function testCancellationCannotBeRepeated(): void
    {
        $organization = $this->organization();
        $actor = $this->user(User::ROLE_ADMIN, $organization);
        $target = $this->user(User::ROLE_CREATOR, $organization, false);
        $notification = $this->pendingRequest($target, NotificationStatus::PENDING);
        $url = $this->apiUrl($target->getId(), $notification->getId());
        $jwt = $this->token($actor);
        $connection = $this->em()->getConnection();

        $this->api('POST', $url, $jwt, ['confirmed' => true]);
        self::assertResponseStatusCodeSame(204);
        $this->api('POST', $url, $jwt, ['confirmed' => true]);
        self::assertResponseStatusCodeSame(409);

        self::assertSame(1, (int) $connection->fetchOne(
            'SELECT active FROM `user` WHERE id = ?', [$target->getId()]
        ));
        self::assertSame(1, $this->confirmationCount($connection, $target->getEmail()));
    }

    public function testBoCancellationRequiresCsrfAndConfirmation(): void
    {
        $actor = $this->user(User::ROLE_SUPER_ADMIN, null);
        $target = $this->user(User::ROLE_ADMIN, $this->organization(), false);
        $actorId = $actor->getId();
        $targetId = $target->getId();
        $email = $target->getEmail();
        $token = bin2hex(random_bytes(32));
        $notification = $this->pendingRequest($target, NotificationStatus::PENDING, $token);
        $notificationId = $notification->getId();
        $url = '/bo/users/'.$targetId.'/request-deletion/'.$notificationId.'/cancel';
        $connection = $this->em()->getConnection();

        $config = self::getContainer()->get('security.firewall.map')
            ->getFirewallConfig(Request::create('/bo/users'));
        self::assertNotNull($config);
        self::assertFalse($config->isStateless());
        $this->client->loginUser(
            $actor,
            $config->getContext() ?? $config->getName()
        );

        $crawler = $this->client->request('GET', '/bo/users');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[action="'.$url.'"]');
        self::assertCount(1, $form);
        $csrf = $form->filter('input[name="_token"]')->attr('value');
        self::assertNotEmpty($csrf);

        // La lecture du BO ne doit pas annuler la demande.
        $this->assertRequestUnchanged($connection, $targetId, $notificationId, $email, $token);

        $this->client->request('POST', $url, ['_token' => 'invalid', 'confirmed' => '1']);
        self::assertResponseStatusCodeSame(403);
        $this->assertRequestUnchanged($connection, $targetId, $notificationId, $email, $token);

        // Envoyer directement le formulaire sans cocher la confirmation.
        $this->client->request('POST', $url, ['_token' => $csrf]);
        self::assertResponseRedirects('/bo/users', 303);
        $this->assertRequestUnchanged($connection, $targetId, $notificationId, $email, $token);

        // Récupérer le jeton du formulaire réellement réaffiché.
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $csrf = $crawler->filter('form[action="'.$url.'"] input[name="_token"]')->attr('value');
        self::assertNotEmpty($csrf);

        $this->client->request('POST', $url, ['_token' => $csrf, 'confirmed' => '1']);
        self::assertResponseRedirects('/bo/users', 303);
        $this->assertCancelled(
            $targetId, $notificationId, $actorId, NotificationStatus::PENDING
        );

        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('form[action="'.$url.'"]'));
    }

    private function apiUrl(int $userId, int $notificationId): string
    {
        return '/api/users/'.$userId.'/request-deletion/'.$notificationId.'/cancel';
    }

    private function pendingRequest(
        User $target,
        NotificationStatus $status,
        ?string $token = null
    ): Notification {
        $payload = Fixtures::payload($target, $token)
            ->setDateRequest(new DateTimeImmutable())
            ->setDateEligible(new DateTimeImmutable('+7 days'));
        $notification = Fixtures::notification($target, $token)
            ->setPayload($payload->toArray())
            ->setStatus($status);
        $this->persist($notification);

        return $notification;
    }

    private function assertCancelled(
        int $userId,
        int $notificationId,
        int $actorId,
        NotificationStatus $originalStatus
    ): void {
        $user = $this->reload(User::class, $userId);
        self::assertNotNull($user);
        self::assertTrue($user->isActive());
        $notification = $this->em()->find(Notification::class, $notificationId);
        self::assertNotNull($notification);
        self::assertSame(NotificationActionStatus::CANCELLED, $notification->getActionStatus());
        self::assertSame(
            $originalStatus === NotificationStatus::COMPLETED
                ? NotificationStatus::COMPLETED
                : NotificationStatus::CANCELLED,
            $notification->getStatus()
        );
        $payload = $notification->getPayload();
        self::assertNull($payload['cancellationTokenHash']);
        self::assertSame($actorId, $payload['cancelledBy']);
        self::assertSame('admin', $payload['cancellationSource']);
        self::assertNotEmpty($payload['dateCancelled']);
        self::assertNotFalse(
            DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $payload['dateCancelled'])
        );

        $confirmations = $this->em()->getRepository(Notification::class)->findBy([
            'email' => $user->getEmail(),
            'type' => NotificationType::ACCOUNT_DELETION_CANCELLATION_ACKNOWLEDGED->value,
        ]);
        self::assertCount(1, $confirmations);
        self::assertSame(NotificationStatus::PENDING, $confirmations[0]->getStatus());
        self::assertSame(NotificationActionStatus::COMPLETED, $confirmations[0]->getActionStatus());
    }

    private function assertRequestUnchanged(
        Connection $connection,
        int $userId,
        int $notificationId,
        string $email,
        string $token
    ): void {
        self::assertSame(0, (int) $connection->fetchOne(
            'SELECT active FROM `user` WHERE id = ?', [$userId]
        ));
        $row = $connection->fetchAssociative(
            'SELECT status, action_status, payload FROM notification WHERE id = ?',
            [$notificationId]
        );
        self::assertNotFalse($row);
        self::assertSame(NotificationStatus::PENDING->value, $row['status']);
        self::assertSame(NotificationActionStatus::PENDING->value, $row['action_status']);
        $payload = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(hash('sha256', $token), $payload['cancellationTokenHash']);
        self::assertNull($payload['dateCancelled'] ?? null);
        self::assertSame(0, $this->confirmationCount($connection, $email));
    }

    private function confirmationCount(Connection $connection, string $email): int
    {
        return (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM notification WHERE type = ? AND email = ?',
            [NotificationType::ACCOUNT_DELETION_CANCELLATION_ACKNOWLEDGED->value, $email]
        );
    }
}
