<?php

declare(strict_types=1);

namespace App\Notification\Application\SendNotification;

use App\Notification\Application\FanOut\FanOutNotification;
use App\Notification\Domain\Category;
use App\Notification\Domain\Content;
use App\Notification\Domain\Exception\IdempotencyKeyReused;
use App\Notification\Domain\IdempotencyKey;
use App\Notification\Domain\Notification;
use App\Notification\Domain\NotificationId;
use App\Notification\Domain\NotificationRepository;
use App\Notification\Domain\Urgency;
use App\Shared\Application\Bus\CommandHandler;
use App\Shared\Application\Bus\MessagePublisher;
use App\Shared\Application\Metrics\Metric;
use App\Shared\Application\Metrics\Metrics;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;
use App\Shared\Domain\UserId;
use Psr\Clock\ClockInterface;

/**
 * Accepts a notification and queues its fan-out.
 *
 * Runs on the command bus inside one DB transaction. The fan-out message is routed to the
 * Doctrine transport, i.e. inserted into the *same* database in the *same* transaction:
 * that is the transactional outbox. Either both the notification and its fan-out job exist,
 * or neither does.
 */
final readonly class SendNotificationHandler implements CommandHandler
{
    public function __construct(
        private NotificationRepository $notifications,
        private MessagePublisher $publisher,
        private ClockInterface $clock,
        private Metrics $metrics,
    ) {
    }

    public function __invoke(SendNotification $command): AcceptedNotification
    {
        $clientAppId = ClientAppId::fromString($command->clientAppId);
        $idempotencyKey = null === $command->idempotencyKey ? null : IdempotencyKey::fromString($command->idempotencyKey);
        $ttl = $command->ttlSeconds ?? Notification::DEFAULT_TTL_SECONDS;
        $urgency = Urgency::tryFrom($command->urgency ?? Urgency::Normal->value)
            ?? throw InvalidValue::because(\sprintf('Urgency must be one of: %s.', implode(', ', Urgency::values())));
        $category = Category::tryFrom($command->category ?? Category::Transactional->value)
            ?? throw InvalidValue::because(\sprintf('Category must be one of: %s.', implode(', ', Category::values())));
        $sendAt = self::parseSendAt($command->sendAt);
        $fingerprint = self::fingerprint($command, $ttl, $urgency, $category);

        if (null !== $idempotencyKey) {
            $previous = $this->notifications->byIdempotencyKey($clientAppId, $idempotencyKey);
            if (null !== $previous) {
                if (!$previous->matchesRequest($fingerprint)) {
                    throw IdempotencyKeyReused::withDifferentPayload();
                }

                return new AcceptedNotification($previous->id()->toString(), replayed: true);
            }
        }

        $notification = Notification::accept(
            NotificationId::generate(),
            $clientAppId,
            UserId::fromString($command->userId),
            $command->type,
            Content::create($command->title, $command->body, $command->url, $command->tag, $command->data),
            $ttl,
            $urgency,
            $idempotencyKey,
            $fingerprint,
            $now = $this->clock->now(),
            $category,
            $sendAt,
        );

        $this->notifications->save($notification);

        // Scheduled notifications wait in the outbox (Doctrine transport honours delays via available_at).
        $delay = max(0, $notification->notBefore()->getTimestamp() - $now->getTimestamp());
        $this->publisher->publish(new FanOutNotification($notification->id()->toString()), $delay);
        $this->metrics->increment(Metric::NOTIFICATIONS_ACCEPTED, ['category' => $notification->category()->value]);

        return new AcceptedNotification($notification->id()->toString(), replayed: false);
    }

    /** Canonical hash of everything that defines the request (defaults applied), for Idempotency-Key checks. */
    private static function fingerprint(SendNotification $c, int $ttl, Urgency $urgency, Category $category): string
    {
        $data = $c->data;
        ksort($data);

        return hash('sha256', json_encode(
            [$c->userId, $c->type, $c->title, $c->body, $c->url, $c->tag, $data, $ttl, $urgency->value, $category->value, $c->sendAt],
            \JSON_THROW_ON_ERROR,
        ));
    }

    private static function parseSendAt(?string $sendAt): ?\DateTimeImmutable
    {
        if (null === $sendAt || '' === $sendAt) {
            return null;
        }

        $parsed = \DateTimeImmutable::createFromFormat(\DATE_ATOM, $sendAt)
            ?: \DateTimeImmutable::createFromFormat('Y-m-d\\TH:i:s.vP', $sendAt);
        if (false === $parsed) {
            throw InvalidValue::because('sendAt must be an ISO-8601 date-time with offset, e.g. "2026-12-01T09:00:00+01:00".');
        }

        return $parsed;
    }
}
