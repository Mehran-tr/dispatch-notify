<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Metrics;

use Prometheus\CollectorRegistry;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Queue depth is the single most useful scaling signal: if `deliveries` keeps growing, add
 * delivery workers. Read at scrape time from each transport (PostgreSQL and RabbitMQ both
 * support message counts), so there is nothing to keep in sync.
 */
final readonly class QueueDepthCollector
{
    public const array TRANSPORTS = ['fanout', 'events', 'deliveries', 'deliveries_bulk', 'failed'];

    public function __construct(
        private CollectorRegistry $registry,
        #[Autowire(service: 'messenger.receiver_locator')]
        private ContainerInterface $receivers,
    ) {
    }

    public function collect(): void
    {
        $gauge = $this->registry->getOrRegisterGauge(PrometheusMetrics::NAMESPACE, 'queue_messages', 'Messages waiting per transport', ['transport']);

        foreach (self::TRANSPORTS as $transport) {
            if (!$this->receivers->has($transport)) {
                continue;
            }

            try {
                $receiver = $this->receivers->get($transport);
                if ($receiver instanceof MessageCountAwareInterface) {
                    $gauge->set($receiver->getMessageCount(), [$transport]);
                }
            } catch (\Throwable) {
                // Broker unreachable: leave the last value; the scrape itself must not fail.
            }
        }
    }
}
