<?php

declare(strict_types=1);

namespace App\Delivery\Domain\Channel;

/**
 * Outbound port, one adapter per channel (Web Push, FCM, APNs, email...).
 * Adding a channel = one new class implementing this; it is picked up automatically
 * (tagged in config/services.yaml).
 *
 * Implementations must not throw for provider errors: they return a SendResult.
 * Exceptions are reserved for bugs and misconfiguration.
 */
interface ChannelSender
{
    public function supports(string $channel): bool;

    public function send(PushMessage $message): SendResult;

    /**
     * Sends several messages at once, concurrently where the channel allows it. This is where the
     * throughput comes from: a worker waits for one round-trip per batch instead of one per message.
     *
     * @param list<PushMessage> $messages
     *
     * @return list<SendResult> one result per message, in the same order
     */
    public function sendBatch(array $messages): array;
}
