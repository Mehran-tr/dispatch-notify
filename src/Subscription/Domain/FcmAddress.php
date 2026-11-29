<?php

declare(strict_types=1);

namespace App\Subscription\Domain;

use App\Shared\Domain\Exception\InvalidValue;

/** A Firebase Cloud Messaging registration token (Android / iOS via FCM). */
final readonly class FcmAddress implements PushAddress
{
    public const int TOKEN_MAX_LENGTH = 4096;
    private const string PATTERN = '/^[A-Za-z0-9_:\-]+$/';

    private function __construct(private string $token)
    {
    }

    public static function from(string $token): self
    {
        if ('' === $token || \strlen($token) > self::TOKEN_MAX_LENGTH || 1 !== preg_match(self::PATTERN, $token)) {
            throw InvalidValue::because('FCM registration token is malformed.');
        }

        return new self($token);
    }

    public function channel(): Channel
    {
        return Channel::Fcm;
    }

    public function value(): string
    {
        return $this->token;
    }

    public function credentials(): ?array
    {
        return null;
    }

    public function fingerprint(): string
    {
        return hash('sha256', Channel::Fcm->value.'|'.$this->token);
    }
}
