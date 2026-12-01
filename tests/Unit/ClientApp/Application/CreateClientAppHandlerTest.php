<?php

declare(strict_types=1);

namespace App\Tests\Unit\ClientApp\Application;

use App\ClientApp\Application\CreateClientApp\CreateClientApp;
use App\ClientApp\Application\CreateClientApp\CreateClientAppHandler;
use App\ClientApp\Domain\ApiKey;
use App\ClientApp\Domain\ClientApp;
use App\ClientApp\Domain\ClientAppRepository;
use App\Shared\Domain\ClientAppId;
use App\Tests\Support\FakeSecretCipher;
use App\Tests\Support\FixedVapidKeyGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class CreateClientAppHandlerTest extends TestCase
{
    public function testSecretsAreReturnedOnceAndStoredEncryptedOrHashed(): void
    {
        $repository = new class implements ClientAppRepository {
            public ?ClientApp $saved = null;

            public function save(ClientApp $clientApp): void
            {
                $this->saved = $clientApp;
            }

            public function byId(ClientAppId $id): ?ClientApp
            {
                return $this->saved;
            }

            public function byApiKeyHash(string $apiKeyHash): ?ClientApp
            {
                return $this->saved;
            }
        };

        $created = (new CreateClientAppHandler($repository, new FakeSecretCipher(), new FixedVapidKeyGenerator(), new MockClock()))(
            new CreateClientApp('acme-delivery', requireSignedRequests: true),
        );

        $app = $repository->saved;
        self::assertNotNull($app);
        self::assertSame(ApiKey::fromString($created->plainApiKey)->hash(), $app->apiKeyHash());
        self::assertStringStartsWith('dn_sig_', $created->plainSigningSecret);
        self::assertSame('enc:'.base64_encode($created->plainSigningSecret), $app->encryptedSigningSecret());
        self::assertSame(FixedVapidKeyGenerator::PUBLIC_KEY, $app->vapidPublicKey());
        self::assertSame('enc:'.base64_encode(FixedVapidKeyGenerator::PRIVATE_KEY), $app->encryptedVapidPrivateKey());
        self::assertTrue($app->requiresSignedRequests());
    }
}
