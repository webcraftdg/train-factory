<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Integration;

use App\Entity\{Notification, User};
use App\Enum\{NotificationActionStatus, NotificationStatus, NotificationType};
use App\Repository\NotificationRepository;
use App\Tests\TrainFactory\Support\{DatabaseTestCase, Fixtures};
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;

final class NotificationRepositoryTest extends DatabaseTestCase
{
    private function repository(): NotificationRepository
    {
        return self::getContainer()->get(NotificationRepository::class);
    }

    private function age(Notification $notification, string $date): void
    {
        // Les callbacks Doctrine remplacent dateUpdate lors d'un flush : on utilise SQL seulement pour fixer le temps du test.
        $this->em()->getConnection()->executeStatement('UPDATE notification SET date_update = ? WHERE id = ?', [$date, $notification->getId()]);
        $this->em()->clear();
    }

    public function testJsonLookupByUserAndToken(): void
    {
        $user = $this->user(User::ROLE_CREATOR, $this->organization());
        $token = str_repeat('c', 64);
        $n = Fixtures::notification($user, $token);
        $this->persist($n);
        $id = $n->getId();
        $uid = $user->getId();
        $this->em()->clear();
        $repo = $this->repository();
        self::assertTrue($repo->hasPendingAccountDeletionRequest($uid));
        self::assertFalse($repo->hasPendingAccountDeletionRequest(PHP_INT_MAX));
        self::assertSame($id, $repo->findAccountDeletionRequestByTokenHash(hash('sha256', $token))?->getId());
        self::assertNull($repo->findAccountDeletionRequestByTokenHash(hash('sha256', 'wrong')));
        $n = $repo->find($id);
        $n->setActionStatus(NotificationActionStatus::CANCELLED);
        $this->em()->flush();
        self::assertFalse($repo->hasPendingAccountDeletionRequest($uid));
        self::assertNull($repo->findAccountDeletionRequestByTokenHash(hash('sha256', $token)));
    }

    public function testPendingRetryAndStalledFilters(): void
    {
        $pending = Fixtures::notification();
        $eligible = Fixtures::notification()->setStatus(NotificationStatus::ERROR)->setAttempts(2);
        $exhausted = Fixtures::notification()->setStatus(NotificationStatus::ERROR)->setAttempts(5);
        $recent = Fixtures::notification()->setStatus(NotificationStatus::ERROR)->setAttempts(1);
        $stalled = Fixtures::notification()->setStatus(NotificationStatus::PROCESSING);
        $this->persist($pending, $eligible, $exhausted, $recent, $stalled);
        $old = (new DateTimeImmutable('-2 days'))->format('Y-m-d H:i:s');
        foreach ([$eligible, $exhausted, $stalled] as $entity) {
            $this->age($entity, $old);
        }
        $repo = $this->repository();
        $ids = static fn(array $list) => array_map(static fn(Notification $n) => $n->getId(), $list);
        self::assertContains($pending->getId(), $ids($repo->findPending(1000)));
        $retryIds = $ids($repo->findRetryable(5, new DateTimeImmutable('-1 hour'), 1000));
        self::assertContains($eligible->getId(), $retryIds);
        self::assertNotContains($exhausted->getId(), $retryIds);
        self::assertNotContains($recent->getId(), $retryIds);
        self::assertContains($stalled->getId(), $ids($repo->findStalled(new DateTimeImmutable('-1 hour'), 1000)));
        self::assertContains($eligible->getId(), $ids($repo->findWithFilters(NotificationStatus::ERROR, NotificationActionStatus::PENDING, NotificationType::ACCOUNT_DELETION_REQUEST, 1000)));
    }

    #[Group('regression')]
    public function testPurgeMustNeverRemoveUnresolvedBusinessRequest(): void
    {
        $user = $this->user(User::ROLE_CREATOR, $this->organization());
        $n = Fixtures::notification($user)->setStatus(NotificationStatus::COMPLETED);
        $this->persist($n);
        $id = $n->getId();
        $this->age($n, '2020-01-01 10:00:00');
        $this->repository()->purge(NotificationStatus::COMPLETED, new DateTimeImmutable('-30 days'));
        self::assertNotNull($this->reload(Notification::class, $id), 'Une demande métier en attente ne doit jamais être purgée.');
    }
    #[Group('regression')]
    public function testTechnicalNotificationCanHaveCompletedActionStatus(): void
    {
        $notification = (new Notification())
            ->setEmail('system@example.test')
            ->setType(NotificationType::ACCOUNT_DELETED)
            ->setActionStatus(NotificationActionStatus::COMPLETED);

        $this->persist($notification);

        $id = $notification->getId();

        self::assertSame(
            NotificationActionStatus::COMPLETED,
            $this->reload(Notification::class, $id)->getActionStatus()
        );
    }
}
