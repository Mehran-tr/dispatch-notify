<?php

declare(strict_types=1);

namespace App\Notification\Application\FanOut;

use App\Notification\Application\Port\FrequencyCap;
use App\Notification\Application\Rendering\NotificationRendering;
use App\Notification\Domain\Category;
use App\Notification\Domain\Notification;
use App\Notification\Domain\NotificationId;
use App\Notification\Domain\NotificationRepository;
use App\Shared\Application\Bus\AsyncMessageHandler;
use App\Shared\Application\Bus\MessagePublisher;
use App\Shared\Application\Contract\DeviceDirectory;
use App\Shared\Application\Contract\RecipientPreferences;
use App\Shared\Application\Message\DeliverToDevice;
use App\Shared\Application\Metrics\Metric;
use App\Shared\Application\Metrics\Metrics;
use App\Shared\Application\Transaction\TransactionManager;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Decides *whether and when* a notification goes out, then does 1 notification -> N deliveries.
 *
 *   not yet due (sendAt / quiet hours)  -> re-queue itself with a delay
 *   muted / capped / would expire       -> suppress
 *   otherwise                           -> one DeliverToDevice per active device
 *
 * Everything happens inside one transaction, and the delayed re-queue goes to the Doctrine
 * transport, so the state change and the next job are committed atomically (outbox).
 *
 * Failure model: if the process dies after publishing deliveries but before committing, the
 * outbox redelivers this job and the deliveries are published again. Harmless: the Delivery
 * consumer is idempotent on (notificationId, subscriptionId). See ADR-0004.
 */
final readonly class FanOutNotificationHandler implements AsyncMessageHandler
{
    public function __construct(
        private NotificationRepository $notifications,
        private DeviceDirectory $devices,
        private RecipientPreferences $preferences,
        private FrequencyCap $frequencyCap,
        private MessagePublisher $publisher,
        private TransactionManager $transactions,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private Metrics $metrics,
    ) {
    }

    public function __invoke(FanOutNotification $message): void
    {
        $this->transactions->run(function () use ($message): void {
            $notification = $this->notifications->get(NotificationId::fromString($message->notificationId));
            if (null === $notification) {
                $this->logger->warning('Fan-out skipped: notification not found', ['notificationId' => $message->notificationId]);

                return;
            }

            if (!$notification->isAwaitingFanOut()) {
                return; // dispatched, suppressed or cancelled: a redelivered or outdated job
            }

            $this->process($notification, $message);
            $this->notifications->save($notification);
        });
    }

    private function process(Notification $notification, FanOutNotification $message): void
    {
        $now = $this->clock->now();

        // Early arrival (clock skew, manual replay): wait for the rest of the delay.
        if ($notification->notBefore() > $now) {
            $this->publisher->publish($message, self::secondsBetween($now, $notification->notBefore()));

            return;
        }

        if ($now > $notification->expiresAt()) {
            $notification->suppress('Expired before it could be sent.', $now);
            $this->decided('suppressed');

            return;
        }

        $decision = $this->preferences->decide(
            $notification->clientAppId(),
            $notification->userId(),
            $notification->type(),
            $notification->category()->value,
            $notification->urgency()->value,
            $now,
        );

        if ($decision->suppress) {
            $notification->suppress($decision->reason ?? 'Muted by the user.', $now);
            $this->decided('suppressed');

            return;
        }

        if (null !== $decision->deferUntil) {
            if ($decision->deferUntil > $notification->expiresAt()) {
                $notification->suppress('Would expire during the recipient\'s quiet hours.', $now);
                $this->decided('suppressed');

                return;
            }

            $notification->defer($decision->deferUntil);
            $this->decided('deferred');
            $this->publisher->publish($message, self::secondsBetween($now, $decision->deferUntil));
            $this->logger->info('Notification deferred', ['notificationId' => $message->notificationId, 'until' => $decision->deferUntil->format(\DATE_ATOM)]);

            return;
        }

        if (Category::Bulk === $notification->category() && !$this->frequencyCap->tryConsume($notification->clientAppId(), $notification->userId())) {
            $notification->suppress('Bulk frequency cap reached for this user.', $now);
            $this->decided('suppressed');

            return;
        }

        $rendered = NotificationRendering::of($notification);
        $devices = $this->devices->activeDevicesOf($notification->clientAppId(), $notification->userId());
        foreach ($devices as $device) {
            $this->publisher->publish(DeliverToDevice::for($rendered, $device->subscriptionId));
        }

        $notification->markDispatched(\count($devices), $now);
        $this->decided('dispatched');
        // End-to-end latency proxy: from the moment it was allowed to go out until fan-out ran.
        $this->metrics->observe(Metric::DISPATCH_LAG, max(0.0, (float) $now->format('U.u') - (float) $notification->notBefore()->format('U.u')), ['category' => $notification->category()->value]);
        $this->logger->info('Notification fanned out', ['notificationId' => $message->notificationId, 'devices' => \count($devices)]);
    }

    private function decided(string $decision): void
    {
        $this->metrics->increment(Metric::FANOUT_DECISIONS, ['decision' => $decision]);
    }

    private static function secondsBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return max(1, $to->getTimestamp() - $from->getTimestamp());
    }
}
