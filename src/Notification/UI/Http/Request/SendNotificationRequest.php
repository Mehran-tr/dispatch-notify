<?php

declare(strict_types=1);

namespace App\Notification\UI\Http\Request;

use App\Notification\Domain\Category;
use App\Notification\Domain\Content;
use App\Notification\Domain\Notification;
use App\Notification\Domain\Urgency;
use App\Shared\Domain\UserId;
use Symfony\Component\Validator\Constraints as Assert;

/** Shape validation only; business rules live in the domain (Content, Notification). */
final readonly class SendNotificationRequest
{
    /** @param array<string, mixed> $data */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: UserId::MAX_LENGTH)]
        public string $userId = '',
        #[Assert\NotBlank]
        #[Assert\Length(max: 64)]
        public string $type = '',
        #[Assert\NotBlank]
        #[Assert\Length(max: Content::TITLE_MAX_LENGTH)]
        public string $title = '',
        #[Assert\Length(max: Content::BODY_MAX_LENGTH)]
        public string $body = '',
        #[Assert\Length(max: Content::URL_MAX_LENGTH)]
        public ?string $url = null,
        #[Assert\Length(max: 32)]
        public ?string $tag = null,
        #[Assert\Count(max: Content::DATA_MAX_KEYS)]
        public array $data = [],
        #[Assert\Range(min: 0, max: Notification::MAX_TTL_SECONDS)]
        public ?int $ttl = null,
        #[Assert\Choice(callback: [Urgency::class, 'values'])]
        public ?string $urgency = null,
        #[Assert\Choice(callback: [Category::class, 'values'])]
        public ?string $category = null,
        #[Assert\DateTime(format: \DATE_ATOM, message: 'sendAt must be ISO-8601 with offset, e.g. 2026-12-01T09:00:00+01:00.')]
        public ?string $sendAt = null,
    ) {
    }
}
