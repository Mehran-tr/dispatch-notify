<?php

declare(strict_types=1);

namespace App\Subscription\UI\Cli;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Seeds load-test devices straight in SQL (generate_series): 1.5M rows in about a minute, where
 * going through the API or the ORM would take hours. Devices point at an unroutable host and are
 * only ever "sent" by the simulated gateway (WEB_PUSH_GATEWAY=simulated).
 *
 * Users are "lt-user-0" ... "lt-user-{N-1}"; device n belongs to user n mod N, so with 1.5
 * devices per user, half the users have two devices.
 */
#[AsCommand(name: 'app:load-test:seed', description: 'Seed load-test users and Web Push devices for a client app (never in production).')]
final class SeedLoadTestDevicesCommand extends Command
{
    // Format-valid fixture keys: the simulated gateway never encrypts anything.
    private const string P256DH = 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM';
    private const string AUTH = 'tBHItJI5svbpez7KI4CCXg';

    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('client-app', null, InputOption::VALUE_REQUIRED, 'Client app ID that owns the devices')
            ->addOption('users', null, InputOption::VALUE_REQUIRED, 'Number of users', '1000000')
            ->addOption('devices-per-user', null, InputOption::VALUE_REQUIRED, 'Average devices per user', '1.5')
            ->addOption('chunk', null, InputOption::VALUE_REQUIRED, 'Rows per INSERT', '100000')
            ->addOption('reset', null, InputOption::VALUE_NONE, 'Delete previously seeded load-test devices first');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $clientAppId = $input->getOption('client-app');
        $users = $input->getOption('users');
        $perUser = $input->getOption('devices-per-user');
        $chunk = $input->getOption('chunk');
        if (!\is_string($clientAppId) || !is_numeric($users) || !is_numeric($perUser) || !is_numeric($chunk)) {
            $io->error('Usage: app:load-test:seed --client-app=<uuid> [--users=1000000] [--devices-per-user=1.5]');

            return Command::INVALID;
        }

        $users = (int) $users;
        $total = (int) round($users * (float) $perUser);
        $chunk = max(1, (int) $chunk);

        if ($input->getOption('reset')) {
            $deleted = $this->connection->executeStatement("DELETE FROM subscriptions WHERE client_app_id = ? AND user_id LIKE 'lt-user-%'", [$clientAppId]);
            $io->writeln(\sprintf('Deleted %d previous load-test devices.', $deleted));
        }

        $io->progressStart($total);
        $started = microtime(true);
        for ($from = 1; $from <= $total; $from += $chunk) {
            $to = min($total, $from + $chunk - 1);
            $this->connection->executeStatement(<<<'SQL'
                INSERT INTO subscriptions (id, client_app_id, user_id, channel, address, address_fingerprint, credentials,
                                           user_agent, status, created_at, last_seen_at)
                SELECT gen_random_uuid(),
                       CAST(:app AS uuid),
                       'lt-user-' || ((n - 1) % CAST(:users AS bigint)),
                       'web_push',
                       'https://push.loadtest.invalid/' || n,
                       encode(sha256(convert_to('web_push|https://push.loadtest.invalid/' || n, 'UTF8')), 'hex'),
                       jsonb_build_object('p256dh', CAST(:p256dh AS text), 'auth', CAST(:auth AS text)),
                       'k6 load test',
                       'active',
                       now(),
                       now()
                FROM generate_series(CAST(:from AS bigint), CAST(:to AS bigint)) AS n
                ON CONFLICT (client_app_id, address_fingerprint) DO NOTHING
                SQL, ['app' => $clientAppId, 'users' => $users, 'p256dh' => self::P256DH, 'auth' => self::AUTH, 'from' => $from, 'to' => $to]);
            $io->progressAdvance($to - $from + 1);
        }
        $io->progressFinish();

        $this->connection->executeStatement('ANALYZE subscriptions');
        $io->success(\sprintf('%d devices for %d users in %.1f s.', $total, $users, microtime(true) - $started));

        return Command::SUCCESS;
    }
}
