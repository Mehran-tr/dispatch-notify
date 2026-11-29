<?php

declare(strict_types=1);

namespace App\Subscription\Domain;

use App\Shared\Domain\Exception\InvalidValue;

/**
 * A browser PushSubscription (W3C Push API): HTTPS endpoint of the browser vendor's push
 * service + the client's P-256 public key and auth secret used for payload encryption (RFC 8291).
 */
final readonly class WebPushAddress implements PushAddress
{
    public const int ENDPOINT_MAX_LENGTH = 2048;
    private const string BASE64URL = '/^[A-Za-z0-9_\-]+={0,2}$/';

    private function __construct(
        private string $endpoint,
        private string $p256dh,
        private string $auth,
    ) {
    }

    public static function from(string $endpoint, ?string $p256dh, ?string $auth): self
    {
        if (\strlen($endpoint) > self::ENDPOINT_MAX_LENGTH) {
            throw InvalidValue::because('Web Push endpoint is too long.');
        }

        $parts = parse_url($endpoint);
        if (false === $parts || 'https' !== ($parts['scheme'] ?? null) || '' === ($parts['host'] ?? '')) {
            throw InvalidValue::because('Web Push endpoint must be an absolute https:// URL.');
        }

        // 65-byte uncompressed P-256 point => 87 base64url chars; 16-byte auth secret => 22 chars.
        return new self(
            $endpoint,
            self::base64Url($p256dh, 'keys.p256dh', 80, 100),
            self::base64Url($auth, 'keys.auth', 16, 32),
        );
    }

    public function channel(): Channel
    {
        return Channel::WebPush;
    }

    public function value(): string
    {
        return $this->endpoint;
    }

    /** @return array{p256dh: string, auth: string} */
    public function credentials(): array
    {
        return ['p256dh' => $this->p256dh, 'auth' => $this->auth];
    }

    public function fingerprint(): string
    {
        return hash('sha256', Channel::WebPush->value.'|'.$this->endpoint);
    }

    private static function base64Url(?string $value, string $field, int $min, int $max): string
    {
        if (null === $value || \strlen($value) < $min || \strlen($value) > $max || 1 !== preg_match(self::BASE64URL, $value)) {
            throw InvalidValue::because(\sprintf('%s must be a base64url string of %d-%d characters.', $field, $min, $max));
        }

        return $value;
    }
}
