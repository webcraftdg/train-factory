<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Unit;

use App\Entity\{Notification, User};
use App\Enum\{NotificationActionStatus, NotificationStatus, NotificationType};
use App\Exception\HttpException;
use App\Repository\{NotificationRepository, UserRepository};
use App\Service\{AccountDeletionRequestService, NotificationService, RefreshTokenService};
use App\Tests\TrainFactory\Support\Fixtures;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AccountDeletionRequestServiceTest extends TestCase
{
    private function createService(
        ?EntityManagerInterface $em = null,
        ?NotificationRepository $notifications = null,
        ?UserRepository $users = null,
        ?NotificationService $notificationService = null,
        ?RefreshTokenService $refresh = null
    ): AccountDeletionRequestService {
        $em ??= $this->createStub(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(
            static fn(callable $callback) => $callback($em)
        );

        return new AccountDeletionRequestService(
            $notificationService ?? $this->createStub(NotificationService::class),
            $em,
            7,
            $notifications ?? $this->createStub(NotificationRepository::class),
            $users ?? $this->createStub(UserRepository::class),
            $refresh ?? $this->createStub(RefreshTokenService::class)
        );
    }

    public static function recipients(): iterable
    {
        yield 'creator -> club admin' => [User::ROLE_CREATOR, true, true, false, false];
        yield 'coach -> club admin' => [User::ROLE_COACH, true, true, false, false];
        yield 'trainee -> fallback' => [User::ROLE_TRAINEE, true, false, false, false];
        yield 'admin -> system' => [User::ROLE_ADMIN, true, true, true, true];
        yield 'without org -> system' => [User::ROLE_CREATOR, false, false, false, false];
    }

    #[DataProvider('recipients')]
    public function testRequestDisablesAccountAndCreatesSingleNotification(string $role, bool $hasOrg, bool $localAdmin, bool $deleteOrg, bool $deleteUsers): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $notifications = $this->createMock(NotificationRepository::class);
        $users = $this->createMock(UserRepository::class);
        $notificationService = $this->createMock(NotificationService::class);
        $refresh = $this->createMock(RefreshTokenService::class);

        $org = $hasOrg ? Fixtures::organization(1) : null;
        $user = Fixtures::user($role, $org, 42);
        $admin = Fixtures::user(User::ROLE_ADMIN, $org, 2);
        $super = Fixtures::user(User::ROLE_SUPER_ADMIN, null, 3);
        $em->expects(self::once())->method('refresh')->with($user, LockMode::PESSIMISTIC_WRITE);
        $notifications->expects(self::once())->method('hasPendingAccountDeletionRequest')->with(42)->willReturn(false);
        $users->expects(self::exactly($hasOrg && $role !== User::ROLE_ADMIN && !$localAdmin ? 2 : 1))
            ->method('findActiveByRole')->willReturnCallback(static fn($requestedRole) => $requestedRole === User::ROLE_SUPER_ADMIN ? $super : ($localAdmin ? $admin : null));
        $expectedRecipient = $hasOrg && $role !== User::ROLE_ADMIN && $localAdmin ? $admin : $super;
        $notificationService->expects(self::once())->method('create')
            ->with($expectedRecipient->getEmail(), NotificationType::ACCOUNT_DELETION_REQUEST, self::isArray())
            ->willReturnCallback(static fn($email, $type, $payload) => (new Notification())->setEmail($email)->setType($type)->setPayload($payload));
        $refresh->expects(self::once())->method('revokeAll')->with($user);
        $service = $this->createService($em, $notifications, $users, $notificationService, $refresh);
        $notification = $service->create($user, $deleteOrg, $deleteUsers);
        self::assertFalse($user->isActive());
        self::assertSame(NotificationActionStatus::PENDING, $notification->getActionStatus());
        self::assertSame(NotificationStatus::PENDING, $notification->getStatus());
        $payload = $notification->getSerializedPayload();
        self::assertSame(42, $payload->getUserId());
        self::assertSame($user->getEmail(), $payload->getEmail());
        self::assertSame($org?->getId(), $payload->getOrganizationId());
        self::assertSame($deleteOrg, $payload->isDeleteOrganization());
        self::assertSame($deleteUsers, $payload->isDeleteOrganizationUsers());
        self::assertEquals($payload->getDateRequest()->modify('+7 days'), $payload->getDateEligible());
    }

    public static function invalidRequests(): iterable
    {
        yield 'super admin' => [User::ROLE_SUPER_ADMIN, false, true, false, false, false, 403];
        yield 'creator cannot delete club' => [User::ROLE_CREATOR, true, true, true, false, false, 403];
        yield 'admin without club' => [User::ROLE_ADMIN, false, true, true, false, false, 403];
        yield 'delete users without club' => [User::ROLE_ADMIN, true, true, false, true, false, 400];
        yield 'duplicate' => [User::ROLE_CREATOR, true, true, false, false, true, 409];
        yield 'inactive' => [User::ROLE_CREATOR, true, false, false, false, false, 403];
        yield 'no responsible recipient' => [User::ROLE_CREATOR, true, true, false, false, false, 503];
    }

    #[DataProvider('invalidRequests')]
    public function testInvalidRequestDoesNotCreateNotificationOrRevoke(string $role, bool $hasOrg, bool $active, bool $deleteOrg, bool $deleteUsers, bool $duplicate, int $code): void
    {
        $notifications = $this->createStub(NotificationRepository::class);
        $users = $this->createStub(UserRepository::class);
        $notificationService = $this->createMock(NotificationService::class);
        $refresh = $this->createMock(RefreshTokenService::class);

        $user = Fixtures::user($role, $hasOrg ? Fixtures::organization(1) : null, 42, $active);
        $notifications->method('hasPendingAccountDeletionRequest')->willReturn($duplicate);
        $users->method('findActiveByRole')->willReturn(null);
        $notificationService->expects(self::never())->method('create');
        $refresh->expects(self::never())->method('revokeAll');

        $service = $this->createService(
            notifications: $notifications,
            users: $users,
            notificationService: $notificationService,
            refresh: $refresh
        );
        try {
            $service->create($user, $deleteOrg, $deleteUsers);
            self::fail('Exception attendue');
        } catch (HttpException $e) {
            self::assertSame($code, $e->getCode());
            self::assertSame($active, $user->isActive());
        }
    }

    public function testCancellationTokenFormatAndHash(): void
    {
        $notifications = $this->createMock(NotificationRepository::class);
        $token = str_repeat('a', 64);
        $notification = Fixtures::notification(null, $token);
        $notifications->expects(self::once())->method('findAccountDeletionRequestByTokenHash')
            ->with(hash('sha256', $token))->willReturn($notification);

        $service = $this->createService(notifications: $notifications);
        self::assertNull($service->findByCancellationToken('invalid'));
        self::assertNull($service->findByCancellationToken(str_repeat('A', 64)));
        self::assertSame($notification, $service->findByCancellationToken($token));
    }

    public function testValidCancellationReactivatesUserAndConsumesToken(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $notifications = $this->createStub(NotificationRepository::class);
        $users = $this->createMock(UserRepository::class);
        $token = str_repeat('b', 64);
        $user = Fixtures::user(User::ROLE_CREATOR, null, 42, false);
        $notification = Fixtures::notification($user, $token);
        $notifications->method('findAccountDeletionRequestByTokenHash')->willReturn($notification);
        $users->expects(self::once())->method('find')->with(42)->willReturn($user);
        $em->expects(self::exactly(2))->method('refresh');

        $service = $this->createService($em, $notifications, $users);
        $service->cancel($token);
        self::assertTrue($user->isActive());
        self::assertSame(NotificationActionStatus::CANCELLED, $notification->getActionStatus());
        self::assertNull($notification->getPayload()['cancellationTokenHash']);
    }

    public function testUnknownTokenIsRejected(): void
    {
        $notifications = $this->createStub(NotificationRepository::class);
        $notifications->method('findAccountDeletionRequestByTokenHash')->willReturn(null);
        $service = $this->createService(notifications: $notifications);
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(404);
        $service->cancel(str_repeat('a', 64));
    }

    public function testChangedStatusDuringCancellationIsRejected(): void
    {
        $notifications = $this->createStub(NotificationRepository::class);
        $users = $this->createMock(UserRepository::class);
        $token = str_repeat('b', 64);
        $notification = Fixtures::notification(null, $token)->setActionStatus(NotificationActionStatus::COMPLETED);
        $notifications->method('findAccountDeletionRequestByTokenHash')->willReturn($notification);
        $users->expects(self::never())->method('find');
        $service = $this->createService(notifications: $notifications, users: $users);
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(409);
        $service->cancel($token);
    }

    public function testMissingUserDuringCancellationIsRejected(): void
    {
        $notifications = $this->createStub(NotificationRepository::class);
        $users = $this->createStub(UserRepository::class);
        $token = str_repeat('b', 64);
        $notifications->method('findAccountDeletionRequestByTokenHash')->willReturn(Fixtures::notification(null, $token));
        $users->method('find')->willReturn(null);
        $service = $this->createService(notifications: $notifications, users: $users);
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(404);
        $service->cancel($token);
    }
}
