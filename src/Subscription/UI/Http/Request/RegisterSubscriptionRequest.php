<?php

declare(strict_types=1);

namespace App\Subscription\UI\Http\Request;

use App\Shared\Domain\UserId;
use App\Subscription\Domain\Channel;
use App\Subscription\Domain\Subscription;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Shape validation only (types, presence, length). Business rules (URL scheme, key format)
 * stay in the domain value objects so they hold no matter which entry point is used.
 *
 * Accepts the browser's PushSubscription.toJSON() shape: {endpoint, keys: {p256dh, auth}}.
 */
final readonly class RegisterSubscriptionRequest
{
    /** @param array<string, mixed> $keys */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: UserId::MAX_LENGTH)]
        public string $userId = '',
        #[Assert\NotBlank]
        #[Assert\Choice(callback: [Channel::class, 'values'])]
        public string $channel = '',

        /** Web Push endpoint URL or FCM registration token. */
        #[Assert\NotBlank]
        #[Assert\Length(max: 4096)]
        public string $endpoint = '',
        #[Assert\All([new Assert\Type('string')])]
        public array $keys = [],
        #[Assert\Length(max: Subscription::USER_AGENT_MAX_LENGTH)]
        public ?string $userAgent = null,
    ) {
    }
}
