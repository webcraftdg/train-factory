<?php

namespace App\Command;

use App\Enum\NotificationStatus;
use App\Repository\NotificationRepository;
use App\Service\NotificationProcessor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LockableTrait;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:notifications:process',
    description: 'Process pending notifications.'
)]
class ProcessNotificationsCommand extends Command
{
    use LockableTrait;

    public function __construct(
        private readonly NotificationRepository $notificationRepository,
        private readonly NotificationProcessor $notificationProcessor
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'limit',
            null,
            InputOption::VALUE_REQUIRED,
            'Maximum number of notifications to process.',
            50
        );
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $io = new SymfonyStyle($input, $output);

        $limit = filter_var(
            $input->getOption('limit'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($limit === false) {
            $io->error('The limit must be a positive integer.');

            return Command::INVALID;
        }

        if (!$this->lock()) {
            $io->warning('Notifications are already being processed.');

            return Command::SUCCESS;
        }

        try {
            $recovered = $this->notificationProcessor
                ->recoverStalled($limit);

            $retried = $this->notificationProcessor
                ->prepareRetries($limit);

            $notifications = $this->notificationRepository
                ->findPending($limit);

            $completed = 0;
            $errors = 0;
            $cancelled = 0;

            foreach ($notifications as $notification) {
                $success = $this->notificationProcessor->process($notification);

                if ($notification->getStatus() === NotificationStatus::CANCELLED) {
                    ++$cancelled;
                } elseif ($success === true) {
                    ++$completed;
                } else {
                    ++$errors;
                }
            }

            $io->table(
                ['Status', 'Count'],
                [
                    ['Recovered', $recovered],
                    ['Prepared for retry', $retried],
                    ['Processed', count($notifications)],
                    ['Completed', $completed],
                    ['Cancelled', $cancelled],
                    ['Errors', $errors],
                ]
            );

            if ($errors > 0) {
                $io->warning('Some notifications could not be sent.');
            } else {
                $io->success('Notifications processed successfully.');
            }

        } finally {
            $this->release();
        }

        return $errors > 0
            ? Command::FAILURE
            : Command::SUCCESS;
    }
}
