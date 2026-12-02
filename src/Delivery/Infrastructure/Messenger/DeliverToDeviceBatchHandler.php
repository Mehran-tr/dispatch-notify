<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Messenger;

use App\Delivery\Application\DeliverToDevice\DeliverToDeviceHandler;
use App\Shared\Application\Message\DeliverToDevice;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Handler\Acknowledger;
use Symfony\Component\Messenger\Handler\BatchHandlerInterface;
use Symfony\Component\Messenger\Handler\BatchHandlerTrait;

/**
 * Messenger adapter that turns the delivery queue into batches. The worker keeps up to
 * DELIVERY_BATCH_SIZE messages un-acked, hands them to the application service in one call
 * (concurrent provider requests), then acks them together. An idle worker flushes a partial
 * batch at once, so low traffic adds no latency.
 *
 * Without an Acknowledger (sync transport in tests), a message is processed immediately.
 * Framework-specific on purpose: the Application layer stays a plain service (deliverAll()).
 */
#[AsMessageHandler(bus: 'async.bus')]
final class DeliverToDeviceBatchHandler implements BatchHandlerInterface
{
    use BatchHandlerTrait;

    public function __construct(
        private readonly DeliverToDeviceHandler $deliveries,
        #[Autowire(env: 'int:DELIVERY_BATCH_SIZE')]
        private readonly int $batchSize = 50,
    ) {
    }

    public function __invoke(DeliverToDevice $message, ?Acknowledger $ack = null): mixed
    {
        return $this->handle($message, $ack);
    }

    /** @param list<array{DeliverToDevice, Acknowledger}> $jobs */
    private function process(array $jobs): void
    {
        try {
            $this->deliveries->deliverAll(array_map(static fn (array $job): DeliverToDevice => $job[0], $jobs));
        } catch (\Throwable $e) {
            // Infrastructure failure (e.g. DB down): let Messenger retry the whole batch.
            // Already-recorded deliveries are skipped on redelivery by the idempotency check.
            foreach ($jobs as [, $ack]) {
                $ack->nack($e);
            }

            return;
        }

        foreach ($jobs as [, $ack]) {
            $ack->ack();
        }
    }

    private function getBatchSize(): int
    {
        return max(1, $this->batchSize);
    }
}
