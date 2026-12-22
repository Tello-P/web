<?php

namespace App\Command;

use App\ApiResource\ModerationQueueItem;
use App\State\ModerationQueueProvider;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Sprint 6 (I6.4): exits non-zero when the moderation queue exceeds a
 * configurable threshold, making it cron-friendly. Run via:
 *
 *   php bin/console app:moderation:check-queue-size
 *   php bin/console app:moderation:check-queue-size --threshold=100
 *
 * It counts the same items an admin sees in GET /api/admin/moderation.
 *
 * In a production environment, wire this into a cron job and pipe the output
 * to an alerting channel of your choice (email, webhook, etc.).
 */
#[AsCommand(
    name: 'app:moderation:check-queue-size',
    description: 'Exits with code 1 if the pending moderation queue exceeds a threshold.',
)]
final class CheckModerationQueueSizeCommand extends Command
{
    private const DEFAULT_THRESHOLD = 50;

    public function __construct(
        private readonly ModerationQueueProvider $queue,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'threshold',
            't',
            InputOption::VALUE_REQUIRED,
            'Maximum number of pending items before alerting.',
            self::DEFAULT_THRESHOLD,
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $threshold = (int) $input->getOption('threshold');

        $byType = array_count_values(array_map(static fn (ModerationQueueItem $item): string => $item->type, $this->queue->items()));
        $total = array_sum($byType);

        $io->writeln(sprintf(
            'Pending moderation: %s → total %d (threshold: %d)',
            [] === $byType ? 'nothing' : implode(', ', array_map(static fn (string $type, int $n): string => $n.' '.$type, array_keys($byType), $byType)),
            $total,
            $threshold,
        ));

        if ($total > $threshold) {
            $io->error(sprintf('Queue size %d exceeds threshold %d — manual review required.', $total, $threshold));

            return Command::FAILURE;
        }

        $io->success(sprintf('Queue size %d is within acceptable limits.', $total));

        return Command::SUCCESS;
    }
}
