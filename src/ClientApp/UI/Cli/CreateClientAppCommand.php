<?php

declare(strict_types=1);

namespace App\ClientApp\UI\Cli;

use App\ClientApp\Application\CreateClientApp\CreateClientApp;
use App\ClientApp\Application\CreateClientApp\CreatedClientApp;
use App\Shared\Application\Bus\CommandBus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:client-app:create', description: 'Register a client application and print its API key (shown once).')]
final class CreateClientAppCommand extends Command
{
    public function __construct(private readonly CommandBus $commandBus)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'Human-readable name, e.g. "acme-delivery"');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $name = $input->getArgument('name');
        \assert(\is_string($name));

        $created = $this->commandBus->dispatch(new CreateClientApp($name));
        \assert($created instanceof CreatedClientApp);

        $io->success(\sprintf('Client app "%s" created.', $created->name));
        $io->definitionList(
            ['ID' => $created->id],
            ['API key' => $created->plainApiKey],
        );
        $io->warning('Store the API key now. Only its hash is kept, so it cannot be shown again.');

        return Command::SUCCESS;
    }
}
