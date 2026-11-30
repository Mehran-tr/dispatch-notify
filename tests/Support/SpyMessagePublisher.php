<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Bus\MessagePublisher;

final class SpyMessagePublisher implements MessagePublisher
{
    /** @var list<object> */
    public array $published = [];

    /** @var list<int> delay (seconds) of each published message, same order as */
    public array $delays = [];

    public function publish(object $message, int $delaySeconds = 0): void
    {
        $this->published[] = $message;
        $this->delays[] = $delaySeconds;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    public function ofType(string $class): array
    {
        return array_values(array_filter($this->published, static fn (object $m): bool => $m instanceof $class));
    }
}
