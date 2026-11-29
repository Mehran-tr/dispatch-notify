<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription\Application;

use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;
use App\Subscription\Application\RegisterSubscription\RegisterSubscription;
use App\Subscription\Application\RegisterSubscription\RegisterSubscriptionHandler;
use App\Subscription\Domain\Subscription;
use App\Tests\Support\InMemorySubscriptionRepository;
use App\Tests\Support\PushFixtures;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class RegisterSubscriptionHandlerTest extends TestCase
{
    private InMemorySubscriptionRepository $repository;
    private MockClock $clock;
    private RegisterSubscriptionHandler $handler;
    private string $clientAppId;

    protected function setUp(): void
    {
        $this->repository = new InMemorySubscriptionRepository();
        $this->clock = new MockClock('2026-11-23 10:00:00');
        $this->handler = new RegisterSubscriptionHandler($this->repository, $this->clock);
        $this->clientAppId = ClientAppId::generate()->toString();
    }

    public function testRegistersNewSubscription(): void
    {
        $result = ($this->handler)($this->command('user-1'));

        self::assertTrue($result->created);
        self::assertSame(1, $this->repository->count());
    }

    public function testRegisteringSameEndpointAgainIsAnUpsert(): void
    {
        $first = ($this->handler)($this->command('user-1'));
        $this->clock->sleep(60);
        $second = ($this->handler)($this->command('user-1'));

        self::assertFalse($second->created);
        self::assertSame($first->subscriptionId, $second->subscriptionId);
        self::assertSame(1, $this->repository->count());
    }

    public function testSameEndpointInAnotherTenantIsASeparateSubscription(): void
    {
        ($this->handler)($this->command('user-1'));
        $other = ($this->handler)($this->command('user-1', clientAppId: ClientAppId::generate()->toString()));

        self::assertTrue($other->created);
        self::assertSame(2, $this->repository->count());
    }

    public function testEvictsLeastRecentlySeenDeviceAtTheLimit(): void
    {
        $firstId = null;
        for ($i = 0; $i < Subscription::MAX_ACTIVE_PER_USER; ++$i) {
            $result = ($this->handler)($this->command('user-1', endpointSuffix: 'device-'.$i));
            $firstId ??= $result->subscriptionId;
            $this->clock->sleep(1);
        }

        ($this->handler)($this->command('user-1', endpointSuffix: 'one-too-many'));

        $active = $this->repository->activeOfUser(ClientAppId::fromString($this->clientAppId), UserId::fromString('user-1'));
        self::assertCount(Subscription::MAX_ACTIVE_PER_USER, $active);
        self::assertNotContains($firstId, array_map(static fn (Subscription $s): string => $s->id()->toString(), $active));
    }

    private function command(string $userId, string $endpointSuffix = 'abc123', ?string $clientAppId = null): RegisterSubscription
    {
        return new RegisterSubscription(
            clientAppId: $clientAppId ?? $this->clientAppId,
            userId: $userId,
            channel: 'web_push',
            address: PushFixtures::endpoint($endpointSuffix),
            keys: PushFixtures::keys(),
            userAgent: 'PHPUnit',
        );
    }
}
