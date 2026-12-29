<?php

namespace App\Command;

use App\Service\NotificationPurgeService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LockableTrait;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:notifications:purge',
    description: 'Purge expired notifications.'
)]
class PurgeNotificationsCommand extends Command
{
    use LockableTrait;

    public function __construct(
        private readonly NotificationPurgeService $notificationPurgeService
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $io = new SymfonyStyle($input, $output);

        if (!$this->lock('app:notifications:process')) {
            $io->warning(
                'Notifications are already being processed.'
            );

            return Command::SUCCESS;
        }

        try {
            $result = $this->notificationPurgeService->purge();

            $io->table(
                ['Status', 'Deleted'],
                [
                    ['Completed', $result['completed']],
                    ['Error', $result['error']],
                    ['Cancelled', $result['cancelled']],
                    ['Total', array_sum($result)],
                ]
            );

            $io->success(
                'Notification purge completed successfully.'
            );

        } finally {
            $this->release();
        }

        return Command::SUCCESS;
    }
}
