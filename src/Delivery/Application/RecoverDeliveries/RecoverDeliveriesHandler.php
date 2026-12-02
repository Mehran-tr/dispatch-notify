<?php

declare(strict_types=1);

namespace App\Delivery\Application\RecoverDeliveries;

use App\Delivery\Domain\Channel\SendResult;
use App\Delivery\Domain\Delivery;
use App\Delivery\Domain\DeliveryRepository;
use App\Delivery\Domain\DeliveryStatus;
use App\Delivery\Domain\FailureKind;
use App\Delivery\Domain\RetryPolicy;
use App\Shared\Application\Bus\CommandHandler;
use App\Shared\Application\Bus\MessagePublisher;
use App\Shared\Application\Contract\NotificationRenderer;
use App\Shared\Application\Contract\RenderedNotification;
use App\Shared\Application\Message\DeliverToDevice;
use App\Shared\Application\Metrics\Metric;
use App\Shared\Application\Metrics\Metrics;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Safety net for the two gaps an at-least-once pipeline leaves open:
 *
 *  1. A worker dies mid-send: the row stays "sending" past its lease. Counted as a transient
 *     failure, so it goes through the normal retry policy (with its attempt budget).
 *  2. A worker dies between committing "retrying" and publishing the retry message: the row
 *     stays "retrying" past its due time. The retry message is re-published.
 *
 * Duplicates this might create (e.g. a slow but alive worker) are absorbed by the
 * attempt-number check in Delivery::beginAttempt().
 */
final readonly class RecoverDeliveriesHandler implements CommandHandler
{
    public function __construct(
        private DeliveryRepository $deliveries,
        private NotificationRenderer $notifications,
        private MessagePublisher $publisher,
        private RetryPolicy $retryPolicy,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private Metrics $metrics,
    ) {
    }

    public function __invoke(RecoverDeliveries $command): RecoveryReport
    {
        $now = $this->clock->now();
        $lost = $overdue = $failed = 0;

        $due = $this->deliveries->dueForRecovery($now->modify(\sprintf('-%d seconds', $command->graceSeconds)), $command->limit);

        foreach ($due as $delivery) {
            $rendered = $this->notifications->render($delivery->notificationId());

            if (null === $rendered) {
                $delivery->fail(FailureKind::Permanent, 'Notification no longer exists.', $now);
                ++$failed;
            } elseif (DeliveryStatus::Sending === $delivery->status()) {
                if ($this->recoverLostAttempt($delivery, $rendered, $now)) {
                    ++$lost;
                } else {
                    ++$failed;
                }
            } else {
                $delivery->deferRecovery($now);
                $this->publisher->publish(DeliverToDevice::for($rendered, $delivery->subscriptionId(), $delivery->attempts() + 1));
                ++$overdue;
            }

            $this->deliveries->save($delivery);
        }

        $report = new RecoveryReport($lost, $overdue, $failed);
        foreach (['lost_attempt' => $lost, 'overdue_retry' => $overdue, 'failed' => $failed] as $kind => $count) {
            if ($count > 0) {
                $this->metrics->increment(Metric::DELIVERIES_RECOVERED, ['kind' => $kind], $count);
            }
        }
        if ($report->total() > 0) {
            $this->logger->warning('Recovered stuck deliveries', ['lostAttempts' => $lost, 'overdueRetries' => $overdue, 'failed' => $failed]);
        }

        return $report;
    }

    /** @return bool true when a retry was scheduled, false when the delivery was failed instead */
    private function recoverLostAttempt(Delivery $delivery, RenderedNotification $rendered, \DateTimeImmutable $now): bool
    {
        $retryIn = $delivery->record(
            SendResult::transientFailure('Attempt lost: the worker stopped before recording a result.'),
            $now,
            $this->retryPolicy,
            new \DateTimeImmutable($rendered->expiresAt),
        );

        if (null === $retryIn) {
            return false;
        }

        $this->publisher->publish(DeliverToDevice::for($rendered, $delivery->subscriptionId(), $delivery->attempts() + 1), $retryIn);

        return true;
    }
}
