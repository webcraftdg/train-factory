<?php
declare(strict_types=1);

namespace App\Tests\TrainFactory\Unit;

use App\Command\{ProcessNotificationsCommand, PurgeNotificationsCommand};
use App\Repository\NotificationRepository;
use App\Service\{NotificationProcessor, NotificationPurgeService};
use App\Tests\TrainFactory\Support\Fixtures;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class NotificationCommandTest extends TestCase
{
    public function testInvalidLimitDoesNotStartProcessing(): void
    {
        $repo = $this->createMock(NotificationRepository::class);
        $repo->expects(self::never())->method('findPending');
        $processor = $this->createMock(NotificationProcessor::class);
        $processor->expects(self::never())->method('process');
        $tester = new CommandTester(new ProcessNotificationsCommand($repo, $processor));
        self::assertSame(Command::INVALID, $tester->execute(['--limit' => '0']));
    }

    public function testCommandReportsPartialFailure(): void
    {
        $notifications = [Fixtures::notification(), Fixtures::notification()];
        $repo = $this->createMock(NotificationRepository::class);
        $repo->expects(self::once())->method('findPending')->with(10)->willReturn($notifications);
        $processor = $this->createMock(NotificationProcessor::class);
        $processor->expects(self::once())->method('recoverStalled')->with(10)->willReturn(1);
        $processor->expects(self::once())->method('prepareRetries')->with(10)->willReturn(2);
        $processor->expects(self::exactly(2))->method('process')->willReturn(true, false);
        $tester = new CommandTester(new ProcessNotificationsCommand($repo, $processor));
        self::assertSame(Command::FAILURE, $tester->execute(['--limit' => '10']));
        self::assertStringContainsString('Some notifications could not be sent', $tester->getDisplay());
    }

    public function testPurgeCommand(): void
    {
        $service = $this->createMock(NotificationPurgeService::class);
        $service->expects(self::once())->method('purge')->willReturn(['completed' => 2, 'error' => 1, 'cancelled' => 0]);
        $tester = new CommandTester(new PurgeNotificationsCommand($service));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('Notification purge completed successfully', $tester->getDisplay());
    }
}
