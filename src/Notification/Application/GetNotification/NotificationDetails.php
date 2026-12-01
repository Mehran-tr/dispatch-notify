<?php

declare(strict_types=1);

namespace App\Notification\Application\GetNotification;

use App\Notification\Domain\Notification;
use App\Shared\Application\Contract\DeliveryStatus;

final readonly class NotificationDetails
{
    /**
     * @param array<string, mixed>                        $content
     * @param array{sent: int, failed: int, pending: int} $summary
     * @param list<DeliveryStatus>                        $deliveries
     */
    public function __construct(
        public string $id,
        public string $userId,
        public string $type,
        public string $status,
        public array $content,
        public string $urgency,
        public string $category,
        public int $ttlSeconds,
        public ?int $deviceCount,
        public string $createdAt,
        public ?string $sendAt,
        public ?string $deferredUntil,
        public ?string $suppressionReason,
        public ?string $dispatchedAt,
        public array $summary,
        public array $deliveries,
    ) {
    }

    /** @param list<DeliveryStatus> $deliveries */
    public static function of(Notification $n, array $deliveries): self
    {
        $summary = ['sent' => 0, 'failed' => 0, 'pending' => 0];
        foreach ($deliveries as $d) {
            match ($d->status) {
                'sent' => ++$summary['sent'],
                'failed' => ++$summary['failed'],
                default => ++$summary['pending'],
            };
        }

        return new self(
            $n->id()->toString(),
            $n->userId()->toString(),
            $n->type(),
            $n->status()->value,
            $n->content()->toArray(),
            $n->urgency()->value,
            $n->category()->value,
            $n->ttlSeconds(),
            $n->deviceCount(),
            $n->createdAt()->format(\DATE_ATOM),
            $n->sendAt()?->format(\DATE_ATOM),
            $n->deferredUntil()?->format(\DATE_ATOM),
            $n->suppressionReason(),
            $n->dispatchedAt()?->format(\DATE_ATOM),
            $summary,
            $deliveries,
        );
    }
}
