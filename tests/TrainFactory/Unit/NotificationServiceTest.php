<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Unit;

use App\Entity\Notification;
use App\Enum\{NotificationActionStatus, NotificationStatus, NotificationType};
use App\Repository\NotificationRepository;
use App\Service\{NotificationPurgeService, NotificationService};
use App\Tests\TrainFactory\Support\Fixtures;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validation;

final class NotificationServiceTest extends TestCase
{
    private function service(EntityManagerInterface $em): NotificationService
    {
        return new NotificationService($em, Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator());
    }

    public function testCreatePersistsWithoutEarlyFlush(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist')->with(self::isInstanceOf(Notification::class));
        $em->expects(self::never())->method('flush');
        $n = $this->service($em)->create('hello@example.test', NotificationType::ACCOUNT_DELETED, ['userId' => 42]);
        self::assertSame(NotificationStatus::PENDING, $n->getStatus());
        self::assertSame(['userId' => 42], $n->getPayload());
    }

    public function testInvalidEmailIsNotPersisted(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');
        $this->expectException(ValidationFailedException::class);
        $this->service($em)->create('not-an-email', NotificationType::ACCOUNT_DELETED);
    }

    public function testRetryResetsTechnicalStateButKeepsBusinessState(): void
    {
        $n = Fixtures::notification()->setStatus(NotificationStatus::ERROR)->setAttempts(3)->setLastError('SMTP');
        $this->service($this->createStub(EntityManagerInterface::class))->retry($n);
        self::assertSame(NotificationStatus::PENDING, $n->getStatus());
        self::assertSame(NotificationActionStatus::PENDING, $n->getActionStatus());
        self::assertSame(0, $n->getAttempts());
        self::assertNull($n->getLastError());
    }

    public static function statuses(): iterable
    {
        foreach (NotificationStatus::cases() as $status) {
            yield $status->value => [$status];
        }
    }

    #[DataProvider('statuses')]
    public function testCancelTechnicalNotification(NotificationStatus $status): void
    {
        $n = Fixtures::notification()->setStatus($status);
        $service = $this->service($this->createStub(EntityManagerInterface::class));
        if (!in_array($status, [NotificationStatus::PENDING, NotificationStatus::ERROR], true)) {
            $this->expectException(\LogicException::class);
        }
        $service->cancel($n);
        self::assertSame(NotificationStatus::CANCELLED, $n->getStatus());
        self::assertSame(NotificationActionStatus::PENDING, $n->getActionStatus());
    }

    public function testRetryOnCompletedRejected(): void
    {
        $this->expectException(\LogicException::class);
        $this->service($this->createStub(EntityManagerInterface::class))->retry(Fixtures::notification()->setStatus(NotificationStatus::COMPLETED));
    }

    public function testPurgeUsesDifferentRetentionAndAttemptLimits(): void
    {
        $repo = $this->createMock(NotificationRepository::class);
        $seen = [];
        $repo->expects(self::exactly(3))->method('purge')->willReturnCallback(function ($status, DateTimeImmutable $limit, $min = null) use (&$seen): int {
            $seen[$status->value] = [$limit, $min];
            return match ($status) { NotificationStatus::COMPLETED => 1, NotificationStatus::ERROR => 2, NotificationStatus::CANCELLED => 3 };
        });
        $result = (new NotificationPurgeService($repo, 30, 60, 90, 5))->purge();
        self::assertSame(['completed' => 1, 'error' => 2, 'cancelled' => 3], $result);
        foreach (['completed' => 30, 'error' => 60, 'cancelled' => 90] as $status => $days) {
            self::assertEqualsWithDelta((new DateTimeImmutable('-'.$days.' days'))->getTimestamp(), $seen[$status][0]->getTimestamp(), 5);
        }
        self::assertSame(5, $seen['error'][1]);
        self::assertNull($seen['completed'][1]);
    }
}
