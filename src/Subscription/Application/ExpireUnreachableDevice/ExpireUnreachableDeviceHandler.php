<?php

declare(strict_types=1);

namespace App\Subscription\Application\ExpireUnreachableDevice;

use App\Shared\Application\Bus\AsyncMessageHandler;
use App\Shared\Application\Message\DeviceUnreachable;
use App\Shared\Application\Metrics\Metric;
use App\Shared\Application\Metrics\Metrics;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;
use App\Subscription\Domain\SubscriptionId;
use App\Subscription\Domain\SubscriptionRepository;
use Psr\Log\LoggerInterface;

/**
 * Token hygiene: a device the push service reported dead stops receiving fan-out. Without this,
 * dead subscriptions pile up (browsers silently drop them all the time) and every future
 * notification wastes a provider call, and eventually a rate-limit budget, on each of them.
 */
final readonly class ExpireUnreachableDeviceHandler implements AsyncMessageHandler
{
    public function __construct(
        private SubscriptionRepository $subscriptions,
        private TransactionManager $transactions,
        private LoggerInterface $logger,
        private Metrics $metrics,
    ) {
    }

    public function __invoke(DeviceUnreachable $event): void
    {
        try {
            $clientAppId = ClientAppId::fromString($event->clientAppId);
            $id = SubscriptionId::fromString($event->subscriptionId);
        } catch (InvalidValue) {
            $this->logger->warning('DeviceUnreachable with malformed IDs ignored', ['subscriptionId' => $event->subscriptionId]);

            return;
        }

        $this->transactions->run(function () use ($clientAppId, $id, $event): void {
            $subscription = $this->subscriptions->byId($clientAppId, $id);
            if (null === $subscription) {
                return;
            }

            if ($subscription->expire($event->reason, new \DateTimeImmutable($event->detectedAt))) {
                $this->subscriptions->save($subscription);
                $this->metrics->increment(Metric::DEVICES_EXPIRED);
                $this->logger->info('Subscription expired: device unreachable', ['subscriptionId' => $event->subscriptionId]);
            }
        });
    }
}
