<?php

declare(strict_types=1);

namespace App\ClientApp\UI\Cli;

use App\ClientApp\Application\ConfigureFcm\ConfigureFcm;
use App\Shared\Application\Bus\CommandBus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:client-app:configure-fcm', description: 'Attach a Firebase service account (JSON key file) to a client app, so it can send to Android/iOS via FCM.')]
final class ConfigureFcmCommand extends Command
{
    public function __construct(private readonly CommandBus $commandBus)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('client-app', InputArgument::REQUIRED, 'Client app ID')
            ->addArgument('key-file', InputArgument::REQUIRED, 'Path to the service account JSON (Firebase console → Project settings → Service accounts)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $clientAppId = $input->getArgument('client-app');
        $path = $input->getArgument('key-file');
        \assert(\is_string($clientAppId) && \is_string($path));

        $json = is_file($path) ? file_get_contents($path) : false;
        if (false === $json) {
            $io->error(\sprintf('Cannot read "%s".', $path));

            return Command::FAILURE;
        }

        $projectId = $this->commandBus->dispatch(new ConfigureFcm($clientAppId, $json));
        \assert(\is_string($projectId));

        $io->success(\sprintf('FCM configured for Firebase project "%s". The key is stored encrypted; you can delete the file.', $projectId));

        return Command::SUCCESS;
    }
}
