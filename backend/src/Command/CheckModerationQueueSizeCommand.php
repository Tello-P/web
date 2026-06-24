<?php

namespace App\Command;

use App\Enum\ProfessorStatus;
use App\Repository\ProfessorRepository;
use App\Repository\ReportRepository;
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
 * The queue size is the union of:
 * - Professors in Pending status (awaiting publish/reject decision)
 * - Distinct reviews or professors that have at least one pending Report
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
        private readonly ProfessorRepository $professors,
        private readonly ReportRepository $reports,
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

        $pendingProfessors = \count($this->professors->findBy(['status' => ProfessorStatus::Pending]));
        $reportedReviews = \count($this->reports->findReviewIdsWithPendingReport());
        $reportedProfessors = \count($this->reports->findProfessorIdsWithPendingReport());
        $total = $pendingProfessors + $reportedReviews + $reportedProfessors;

        $io->writeln(sprintf(
            'Pending moderation: %d professors, %d reported reviews, %d reported professors → total %d (threshold: %d)',
            $pendingProfessors,
            $reportedReviews,
            $reportedProfessors,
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
