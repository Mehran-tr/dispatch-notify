<?php

declare(strict_types=1);

namespace App\Tests\Unit\ClientApp\Domain;

use App\ClientApp\Domain\FcmServiceAccount;
use App\Shared\Domain\Exception\InvalidValue;
use App\Tests\Support\TestServiceAccount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FcmServiceAccountTest extends TestCase
{
    public function testAcceptsAGoogleKeyFileAndKeepsOnlyWhatIsNeeded(): void
    {
        $account = FcmServiceAccount::fromJson(TestServiceAccount::json('acme-delivery-prod'));

        self::assertSame('acme-delivery-prod', $account->projectId);
        $stored = json_decode($account->toJson(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($stored);
        self::assertSame(['type', 'project_id', 'client_email', 'private_key', 'token_uri'], array_keys($stored));
    }

    /** @param callable(array<int|string, mixed>): array<int|string, mixed> $break */
    #[DataProvider('brokenKeyFiles')]
    public function testRejectsBrokenKeyFiles(callable $break): void
    {
        $data = json_decode(TestServiceAccount::json(), true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($data));
        /** @var array<string, mixed> $data */
        $this->expectException(InvalidValue::class);
        FcmServiceAccount::fromJson(json_encode($break($data), \JSON_THROW_ON_ERROR));
    }

    /** @return iterable<string, array{callable(array<int|string, mixed>): array<int|string, mixed>}> */
    public static function brokenKeyFiles(): iterable
    {
        yield 'not a service account' => [static fn (array $d): array => ['type' => 'authorized_user'] + $d];
        yield 'missing project' => [static function (array $d): array {
            unset($d['project_id']);

            return $d;
        }];
        yield 'garbage key' => [static fn (array $d): array => ['private_key' => "-----BEGIN PRIVATE KEY-----\nnope\n-----END PRIVATE KEY-----"] + $d];
        yield 'http token uri' => [static fn (array $d): array => ['token_uri' => 'http://evil.example/token'] + $d];
    }

    public function testRejectsNonJson(): void
    {
        $this->expectException(InvalidValue::class);
        FcmServiceAccount::fromJson('not json');
    }
}
