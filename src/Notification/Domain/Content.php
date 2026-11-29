<?php

declare(strict_types=1);

namespace App\Notification\Domain;

use App\Shared\Domain\Exception\InvalidValue;

/**
 * What the user sees. Channel-neutral: each channel's payload is rendered from it.
 * Doctrine embeddable (mapped in Infrastructure), so it is stored inline in the notifications row.
 */
final readonly class Content
{
    public const int TITLE_MAX_LENGTH = 120;
    public const int BODY_MAX_LENGTH = 1000;
    public const int URL_MAX_LENGTH = 2048;
    public const int DATA_MAX_KEYS = 20;
    /** Web Push payloads are capped at 4096 bytes *after* encryption; keep the plaintext well below. */
    public const int MAX_PAYLOAD_BYTES = 3072;

    /** @param array<string, scalar|null> $data */
    private function __construct(
        private string $title,
        private string $body,
        private ?string $url,
        private ?string $tag,
        private array $data,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function create(string $title, string $body, ?string $url = null, ?string $tag = null, array $data = []): self
    {
        $title = trim($title);
        $body = trim($body);

        if ('' === $title || mb_strlen($title) > self::TITLE_MAX_LENGTH) {
            throw InvalidValue::because(\sprintf('Title must be 1-%d characters long.', self::TITLE_MAX_LENGTH));
        }
        if (mb_strlen($body) > self::BODY_MAX_LENGTH) {
            throw InvalidValue::because(\sprintf('Body must be at most %d characters long.', self::BODY_MAX_LENGTH));
        }

        return new self($title, $body, self::validUrl($url), self::validTag($tag), self::validData($data));
    }

    public function title(): string
    {
        return $this->title;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function url(): ?string
    {
        return $this->url;
    }

    /** Also used as the Web Push "Topic" (collapse key), hence the strict format. */
    public function tag(): ?string
    {
        return $this->tag;
    }

    /** @return array<string, scalar|null> */
    public function data(): array
    {
        return $this->data;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'tag' => $this->tag, 'data' => $this->data];
    }

    private static function validUrl(?string $url): ?string
    {
        if (null === $url || '' === $url) {
            return null;
        }

        $isRelative = str_starts_with($url, '/') && !str_starts_with($url, '//');
        $isHttps = 'https' === parse_url($url, \PHP_URL_SCHEME) && '' !== (string) parse_url($url, \PHP_URL_HOST);

        if (\strlen($url) > self::URL_MAX_LENGTH || !($isRelative || $isHttps)) {
            throw InvalidValue::because('URL must be a relative path ("/orders/42") or an https:// URL.');
        }

        return $url;
    }

    private static function validTag(?string $tag): ?string
    {
        if (null === $tag || '' === $tag) {
            return null;
        }

        if (1 !== preg_match('/^[A-Za-z0-9_\-]{1,32}$/', $tag)) {
            throw InvalidValue::because('Tag must be 1-32 characters: letters, digits, "-" or "_".');
        }

        return $tag;
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<string, scalar|null>
     */
    private static function validData(array $data): array
    {
        if (\count($data) > self::DATA_MAX_KEYS) {
            throw InvalidValue::because(\sprintf('Data may contain at most %d keys.', self::DATA_MAX_KEYS));
        }

        $valid = [];
        foreach ($data as $key => $value) {
            if (!\is_string($key) || 1 !== preg_match('/^[A-Za-z0-9_.\-]{1,64}$/', $key)) {
                throw InvalidValue::because('Data keys must be 1-64 characters: letters, digits, ".", "-" or "_".');
            }
            if (null !== $value && !\is_scalar($value)) {
                throw InvalidValue::because(\sprintf('Data value "%s" must be a string, number, boolean or null.', $key));
            }
            $valid[$key] = $value;
        }

        return $valid;
    }
}
