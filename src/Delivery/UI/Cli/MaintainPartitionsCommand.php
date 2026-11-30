<?php

declare(strict_types=1);

namespace App\Delivery\UI\Cli;

use App\Delivery\Infrastructure\Persistence\Doctrine\DeliveryPartitions;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Runs daily via the maintenance schedule: keeps future months ready and drops expired ones. */
#[AsCommand(name: 'app:deliveries:partitions', description: 'Create upcoming monthly partitions of the delivery log and drop expired ones.')]
final class MaintainPartitionsCommand extends Command
{
    public function __construct(
        private readonly DeliveryPartitions $partitions,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('months-ahead', null, InputOption::VALUE_REQUIRED, 'Partitions to keep ready beyond the current month', '3')
            ->addOption('retention-days', null, InputOption::VALUE_REQUIRED, 'Drop months that ended more than this many days ago', '90')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only print what would change');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $monthsAhead = $input->getOption('months-ahead');
        $retentionDays = $input->getOption('retention-days');
        \assert(is_numeric($monthsAhead) && is_numeric($retentionDays));
        $dryRun = (bool) $input->getOption('dry-run');
        $now = $this->clock->now();

        $created = $this->partitions->ensureAhead($now, (int) $monthsAhead, $dryRun);
        $dropped = $this->partitions->dropOlderThan($now->modify(\sprintf('-%d days', (int) $retentionDays)), $dryRun);

        $prefix = $dryRun ? '[dry-run] ' : '';
        $io->writeln($prefix.'Created: '.([] === $created ? 'none' : implode(', ', $created)));
        $io->writeln($prefix.'Dropped: '.([] === $dropped ? 'none' : implode(', ', $dropped)));

        return Command::SUCCESS;
    }
}
