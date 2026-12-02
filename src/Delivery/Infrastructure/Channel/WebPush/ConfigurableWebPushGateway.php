<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\WebPush;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Selects the real push library or the load-test simulator (WEB_PUSH_GATEWAY=minishlink|simulated). */
final readonly class ConfigurableWebPushGateway implements WebPushGateway
{
    public function __construct(
        private MinishlinkWebPushGateway $real,
        private SimulatedWebPushGateway $simulated,
        #[Autowire(env: 'WEB_PUSH_GATEWAY')]
        private string $mode = 'minishlink',
    ) {
    }

    public function sendBatch(array $requests): array
    {
        return match ($this->mode) {
            'minishlink' => $this->real->sendBatch($requests),
            'simulated' => $this->simulated->sendBatch($requests),
            default => throw new \LogicException(\sprintf('Unknown WEB_PUSH_GATEWAY "%s" (use "minishlink" or "simulated").', $this->mode)),
        };
    }
}
