<?php

declare(strict_types=1);

namespace App\Delivery\UI\Cli;

use App\Delivery\Application\RecoverDeliveries\RecoverDeliveries;
use App\Delivery\Application\RecoverDeliveries\RecoveryReport;
use App\Shared\Application\Bus\CommandBus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Runs every minute via the maintenance schedule; also safe to run by hand. */
#[AsCommand(name: 'app:deliveries:recover', description: 'Recover deliveries stuck after a worker crash or a lost retry message.')]
final class RecoverDeliveriesCommand extends Command
{
    public function __construct(private readonly CommandBus $commandBus)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum deliveries to recover in this run', '500');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = $input->getOption('limit');
        \assert(is_numeric($limit));

        $report = $this->commandBus->dispatch(new RecoverDeliveries((int) $limit));
        \assert($report instanceof RecoveryReport);

        (new SymfonyStyle($input, $output))->writeln(\sprintf(
            'Recovered: %d lost attempt(s), %d overdue retry(ies); failed: %d.',
            $report->lostAttempts,
            $report->overdueRetries,
            $report->failed,
        ));

        return Command::SUCCESS;
    }
}
