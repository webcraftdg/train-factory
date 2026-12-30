<?php

declare(strict_types=1);

namespace App\Tests\TrainFactory\Functional;

use App\Entity\{Activity, Block, Exercise, Notification, RefreshToken, Session, SessionPlanning, User};
use App\Enum\{NotificationActionStatus, NotificationStatus, NotificationType, Visibility};
use App\Repository\NotificationRepository;
use App\Tests\TrainFactory\Support\{DatabaseTestCase, Fixtures};
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\DataProvider;

final class AccountDeletionCompletionApiTest extends DatabaseTestCase
{
    public static function completionCases(): iterable
    {
        yield 'club admin, email pending' => [false, NotificationStatus::PENDING];
        yield 'super admin, email sent' => [true, NotificationStatus::COMPLETED];
        yield 'club admin, email error' => [false, NotificationStatus::ERROR];
    }

    public static function administratorDeletionCases(): iterable
    {
        yield 'admin avec successeur' => [User::ROLE_ADMIN, true];
        yield 'dernier admin' => [User::ROLE_ADMIN, false];
        yield 'créateur sans admin' => [User::ROLE_CREATOR, false];
    }

    #[DataProvider('completionCases')]
    public function testEligibleDeletionPreservesResourcesAndCompletesRequest(
        bool $bySuperAdmin,
        NotificationStatus $mailStatus
    ): void {
        $org = $this->organization();
        $admin = $this->user(User::ROLE_ADMIN, $org);
        $creator = $this->user(User::ROLE_CREATOR, $org);
        $actor = $bySuperAdmin
            ? $this->user(User::ROLE_SUPER_ADMIN, null)
            : $admin;

        $adminId = $admin->getId();
        $userId = $creator->getId();
        $email = $creator->getEmail();
        $creatorJwt = $this->token($creator);
        $adminJwt = $this->token($admin);
        $actorJwt = $this->token($actor);

        // Création de la séance et de tous ses sous-éléments via l'API.
        $data = Fixtures::sessionData();
        $data['visibility'] = Visibility::PRIVATE->value;
        $data['blocks'][0]['visibility'] = Visibility::PRIVATE->value;
        $data['blocks'][0]['activities'][0]['visibility'] = Visibility::ORGANIZATION->value;

        $this->api('POST', '/api/sessions', $creatorJwt, $data);
        self::assertResponseStatusCodeSame(201);
        $session = $this->json();
        $sessionId = $session['id'];
        $blockId = $session['blocks'][0]['id'];
        $activityId = $session['blocks'][0]['activities'][0]['id'];
        $exerciseIds = array_column(
            $session['blocks'][0]['activities'][0]['exercises'],
            'id'
        );
        self::assertNotEmpty($exerciseIds);

        $planningDate = (new DateTimeImmutable('+1 day'))->format('Y-m-d');

        $this->api('POST', '/api/session/plannings', $creatorJwt, [
            'session' => (string) $sessionId,
            'date' => $planningDate,
            'visibility' => Visibility::PRIVATE->value,
        ]);
        self::assertResponseStatusCodeSame(201);
        $planningId = $this->json()['id'];

        // Demande réelle : désactivation du compte et mise en attente.
        $this->api('POST', '/api/users/'.$userId.'/request-deletion', $creatorJwt, [
            'confirmed' => true,
        ]);
        self::assertResponseStatusCodeSame(201);
        $notificationId = $this->json()['id'];

        $notification = $this->reload(Notification::class, $notificationId);
        self::assertNotNull($notification);
        $token = bin2hex(random_bytes(32));
        $payload = $notification->getPayload();

        // Simuler le temps écoulé sans changer l'horloge ni le code métier.
        $payload['dateRequest'] = (new DateTimeImmutable('-8 days'))
            ->format(DateTimeInterface::ATOM);
        $payload['dateEligible'] = (new DateTimeImmutable('-1 day'))
            ->format(DateTimeInterface::ATOM);
        $payload['cancellationTokenHash'] = hash('sha256', $token);

        $notification->setPayload($payload)->setStatus($mailStatus);
        $this->em()->flush();

        // Simuler un éventuel refresh token résiduel, après la demande.
        $ownToken = $this->createRefreshToken($email);
        $otherToken = $this->createRefreshToken($admin->getUserIdentifier());

        $this->api('GET', '/api/notifications/account-deletion-requests/count', $adminJwt);
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->json()['count']);

        $this->api('GET', '/api/users', $adminJwt);
        self::assertResponseIsSuccessful();
        $users = array_column($this->json(), null, 'id');
        self::assertArrayHasKey($userId, $users);
        self::assertFalse($users[$userId]['active']);
        self::assertTrue($users[$userId]['canDelete']);
        self::assertArrayHasKey('accountDeletionRequest', $users[$userId]);
        self::assertNotNull($users[$userId]['accountDeletionRequest']);

        // Suppression effective.
        $this->api('DELETE', '/api/users/'.$userId, $actorJwt);
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->reload(User::class, $userId));

        // Toutes les ressources restent présentes avec le même identifiant.
        $resources = [
            [Session::class, $sessionId],
            [Block::class, $blockId],
            [Activity::class, $activityId],
            [SessionPlanning::class, $planningId],
        ];

        foreach ($exerciseIds as $exerciseId) {
            $resources[] = [Exercise::class, $exerciseId];
        }

        foreach ($resources as [$class, $id]) {
            $resource = $this->em()->find($class, $id);
            self::assertNotNull($resource, $class.' supprimé à tort');
            self::assertSame($adminId, $resource->getUser()->getId(), $class);
            self::assertSame(Visibility::ORGANIZATION, $resource->getVisibility(), $class);
        }

        $planning = $this->em()->find(SessionPlanning::class, $planningId);
        self::assertSame($sessionId, $planning->getSession()->getId());
        self::assertSame($planningDate, $planning->getDate()->format('Y-m-d'));

        // La séance reste lisible et ses relations/ordres sont conservés.
        $this->api('GET', '/api/sessions/'.$sessionId, $adminJwt);
        self::assertResponseIsSuccessful();
        $after = $this->json();
        self::assertSame($session['name'], $after['name']);
        self::assertSame($session['duration'], $after['duration']);
        self::assertSame($blockId, $after['blocks'][0]['id']);
        self::assertSame($activityId, $after['blocks'][0]['activities'][0]['id']);
        self::assertSame($exerciseIds, array_column(
            $after['blocks'][0]['activities'][0]['exercises'],
            'id'
        ));

        $closed = $this->reload(Notification::class, $notificationId);
        self::assertNotNull($closed);
        self::assertSame(NotificationActionStatus::COMPLETED, $closed->getActionStatus());
        self::assertSame(
            $mailStatus === NotificationStatus::COMPLETED
                ? NotificationStatus::COMPLETED
                : NotificationStatus::CANCELLED,
            $closed->getStatus()
        );
        self::assertNull($closed->getPayload()['cancellationTokenHash']);

        $repository = self::getContainer()->get(NotificationRepository::class);
        self::assertFalse($repository->hasPendingAccountDeletionRequest($userId));
        self::assertNull($repository->findPendingAccountDeletionRequest($userId));
        self::assertNull($repository->findAccountDeletionRequestByTokenHash(hash('sha256', $token)));

        $confirmations = $repository->findBy([
            'email' => $email,
            'type' => NotificationType::ACCOUNT_DELETED->value,
        ]);

        self::assertCount(1, $confirmations);
        self::assertSame(NotificationStatus::PENDING, $confirmations[0]->getStatus());
        self::assertSame(NotificationActionStatus::COMPLETED, $confirmations[0]->getActionStatus());

        $refreshTokens = $this->em()->getRepository(RefreshToken::class);
        self::assertNull($refreshTokens->findOneBy(['refreshToken' => $ownToken]));
        self::assertNotNull($refreshTokens->findOneBy(['refreshToken' => $otherToken]));

        $this->api('GET', '/api/notifications/account-deletion-requests/count', $adminJwt);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->json()['count']);

        $this->api('GET', '/api/users', $adminJwt);
        self::assertResponseIsSuccessful();
        self::assertNotContains($userId, array_column($this->json(), 'id'));
    }

    public static function refusalCases(): iterable
    {
        yield 'club admin before deadline' => [false, false, NotificationStatus::PENDING];
        yield 'super admin before deadline' => [true, false, NotificationStatus::COMPLETED];
        yield 'email processing' => [false, true, NotificationStatus::PROCESSING];
    }

    #[DataProvider('refusalCases')]
    public function testDeletionRefusedWithoutModifyingDatabase(
        bool $bySuperAdmin,
        bool $eligible,
        NotificationStatus $mailStatus
    ): void {
        $org = $this->organization();
        $admin = $this->user(User::ROLE_ADMIN, $org);
        $creator = $this->user(User::ROLE_CREATOR, $org, false);
        $actor = $bySuperAdmin
            ? $this->user(User::ROLE_SUPER_ADMIN, null)
            : $admin;

        $userId = $creator->getId();
        $email = $creator->getEmail();
        $token = bin2hex(random_bytes(32));

        $payload = Fixtures::payload($creator, $token)
            ->setDateRequest(new DateTimeImmutable($eligible ? '-8 days' : 'now'))
            ->setDateEligible(new DateTimeImmutable($eligible ? '-1 day' : '+7 days'));

        $notification = Fixtures::notification($creator, $token)
            ->setPayload($payload->toArray())
            ->setStatus($mailStatus);

        $exercise = Fixtures::exercise('Exercice privé', $creator)
            ->setVisibility(Visibility::PRIVATE);

        $this->persist($notification, $exercise);
        $notificationId = $notification->getId();
        $exerciseId = $exercise->getId();

        // wrapInTransaction() peut fermer l'EntityManager en cas d'erreur.
        // On vérifie donc les données persistées via la même connexion DBAL.
        $connection = $this->em()->getConnection();

        $this->api('DELETE', '/api/users/'.$userId, $this->token($actor));
        self::assertResponseStatusCodeSame(409);

        $expectedMessage = $eligible
            ? 'Cette demande ne peut pas être traitée actuellement.'
            : 'Le délai de réflexion n’est pas terminé.';
        self::assertSame($expectedMessage, $this->json()['message']);

        $account = $connection->fetchAssociative(
            'SELECT id, active FROM `user` WHERE id = ?',
            [$userId]
        );
        self::assertNotFalse($account);
        self::assertSame(0, (int) $account['active']);

        $request = $connection->fetchAssociative(
            'SELECT status, action_status, payload FROM notification WHERE id = ?',
            [$notificationId]
        );
        self::assertNotFalse($request);
        self::assertSame($mailStatus->value, $request['status']);
        self::assertSame(NotificationActionStatus::PENDING->value, $request['action_status']);
        $after = json_decode($request['payload'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($payload->toArray()['dateEligible'], $after['dateEligible']);
        self::assertSame(hash('sha256', $token), $after['cancellationTokenHash']);

        $resource = $connection->fetchAssociative(
            'SELECT user_id, visibility FROM exercise WHERE id = ?',
            [$exerciseId]
        );
        self::assertNotFalse($resource);
        self::assertSame($userId, (int) $resource['user_id']);
        self::assertSame(Visibility::PRIVATE->value, $resource['visibility']);

        self::assertSame(0, (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM notification WHERE type = ? AND email = ?',
            [NotificationType::ACCOUNT_DELETED->value, $email]
        ));
    }

    public static function permissionsCases(): iterable
    {
        yield 'active creator, own admin' => [true, true];
        yield 'inactive creator, outside admin' => [false, false];
    }

    #[DataProvider('permissionsCases')]
    public function testAdminCannotDeleteUnauthorizedAccount(
        bool $active,
        bool $sameOrganization
    ): void {
        $org = $this->organization();
        $admin = $this->user(
            User::ROLE_ADMIN,
            $sameOrganization ? $org : $this->organization()
        );
        $creator = $this->user(User::ROLE_CREATOR, $org, $active);
        $id = $creator->getId();

        $this->api('DELETE', '/api/users/'.$id, $this->token($admin));
        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->reload(User::class, $id));
    }

    public function testInactiveAccountWithoutRequestCanBeDeletedByOwnAdmin(): void
    {
        $org = $this->organization();
        $admin = $this->user(User::ROLE_ADMIN, $org);
        $user = $this->user(User::ROLE_CREATOR, $org, false);
        $id = $user->getId();
        $email = $user->getEmail();

        $this->api('DELETE', '/api/users/'.$id, $this->token($admin));
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->reload(User::class, $id));

        $confirmation = $this->em()->getRepository(Notification::class)->findOneBy([
            'email' => $email,
            'type' => NotificationType::ACCOUNT_DELETED->value,
        ]);
        self::assertNotNull($confirmation);
        self::assertSame(NotificationActionStatus::COMPLETED, $confirmation->getActionStatus());
        self::assertSame(NotificationStatus::PENDING, $confirmation->getStatus());
    }

    private function createRefreshToken(string $username): string
    {
        $rawToken = bin2hex(random_bytes(32));
        $token = new RefreshToken();
        $token->setRefreshToken($rawToken);
        $token->setUsername($username);
        $token->setValid(new DateTime('+1 day'));
        $this->persist($token);

        return $rawToken;
    }

    #[DataProvider('administratorDeletionCases')]
    public function testSuperAdminDeletesAccountAndPreservesOrganization(
        string $role,
        bool $hasSuccessor
    ): void {
        $organization = $this->organization();
        $organizationId = $organization->getId();

        $superAdmin = $this->user(User::ROLE_SUPER_ADMIN, null);
        $user = $this->user($role, $organization);
        $coach = $this->user(User::ROLE_COACH, $organization);

        $successor = $hasSuccessor
            ? $this->user(User::ROLE_ADMIN, $organization)
            : $superAdmin;

        $userId = $user->getId();
        $coachId = $coach->getId();
        $successorId = $successor->getId();

        $exercise = Fixtures::exercise('Exercice test', $user)
            ->setVisibility(Visibility::PRIVATE);

        $session = Fixtures::session($user, Visibility::ORGANIZATION);

        $this->persist($exercise, $session);

        $exerciseId = $exercise->getId();
        $sessionId = $session->getId();

        $this->api(
            'POST',
            '/api/users/'.$userId.'/request-deletion',
            $this->token($user),
            ['confirmed' => true]
        );

        self::assertResponseStatusCodeSame(201);

        $notification = $this->reload(
            Notification::class,
            $this->json()['id']
        );

        $payload = $notification->getPayload();
        $payload['dateEligible'] = (new DateTimeImmutable('-1 day'))
            ->format(DateTimeInterface::ATOM);

        $notification->setPayload($payload);
        $this->em()->flush();

        $this->api(
            'DELETE',
            '/api/users/'.$userId,
            $this->token($superAdmin)
        );

        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->reload(User::class, $userId));

        $expectedVisibility = $hasSuccessor
            ? Visibility::ORGANIZATION
            : Visibility::PRIVATE;

        foreach ([
            [Exercise::class, $exerciseId],
            [Session::class, $sessionId],
        ] as [$class, $id]) {
            $resource = $this->em()->find($class, $id);

            self::assertNotNull($resource);
            self::assertSame($successorId, $resource->getUser()->getId());
            self::assertSame($expectedVisibility, $resource->getVisibility());
        }

        $coach = $this->em()->find(User::class, $coachId);

        self::assertNotNull($coach);
        self::assertTrue($coach->isActive());
        self::assertSame(
            $organizationId,
            $coach->getOrganization()->getId()
        );
    }

    public function testAdminCannotDeleteAnotherAdmin(): void
    {
        $organization = $this->organization();

        $admin = $this->user(User::ROLE_ADMIN, $organization);

        $target = $this->user(
            User::ROLE_ADMIN,
            $organization,
            false
        );

        $id = $target->getId();

        $this->api(
            'DELETE',
            '/api/users/'.$id,
            $this->token($admin)
        );

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->reload(User::class, $id));
    }
}
