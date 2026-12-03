<?php

declare(strict_types=1);

namespace App\Tests\Unit\ClientApp\Application;

use App\ClientApp\Application\ConfigureFcm\ConfigureFcm;
use App\ClientApp\Application\ConfigureFcm\ConfigureFcmHandler;
use App\ClientApp\Application\CreateClientApp\CreateClientApp;
use App\ClientApp\Application\CreateClientApp\CreateClientAppHandler;
use App\ClientApp\Domain\Exception\ClientAppNotFound;
use App\ClientApp\Infrastructure\Contract\RepositoryFcmCredentialsProvider;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;
use App\Tests\Support\FakeSecretCipher;
use App\Tests\Support\FixedVapidKeyGenerator;
use App\Tests\Support\InMemoryClientAppRepository;
use App\Tests\Support\TestServiceAccount;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ConfigureFcmHandlerTest extends TestCase
{
    private InMemoryClientAppRepository $apps;
    private string $appId;

    protected function setUp(): void
    {
        $this->apps = new InMemoryClientAppRepository();
        $this->appId = (new CreateClientAppHandler($this->apps, new FakeSecretCipher(), new FixedVapidKeyGenerator(), new MockClock()))(
            new CreateClientApp('acme-delivery'),
        )->id;
    }

    public function testStoresTheServiceAccountEncryptedAndTheProviderReadsItBack(): void
    {
        $projectId = (new ConfigureFcmHandler($this->apps, new FakeSecretCipher()))(new ConfigureFcm($this->appId, TestServiceAccount::json('acme-delivery-prod')));

        self::assertSame('acme-delivery-prod', $projectId);
        $stored = $this->apps->byId(ClientAppId::fromString($this->appId))?->encryptedFcmServiceAccount();
        self::assertNotNull($stored);
        self::assertStringStartsWith('enc:', $stored, 'never stored in plain text');

        $credentials = (new RepositoryFcmCredentialsProvider($this->apps, new FakeSecretCipher()))->forClientApp(ClientAppId::fromString($this->appId));
        self::assertNotNull($credentials);
        self::assertSame('acme-delivery-prod', $credentials->projectId);
        self::assertSame('push@acme-delivery-prod.iam.gserviceaccount.com', $credentials->clientEmail);
    }

    public function testAppWithoutServiceAccountAndNoFallbackHasNoCredentials(): void
    {
        $provider = new RepositoryFcmCredentialsProvider($this->apps, new FakeSecretCipher());

        self::assertNull($provider->forClientApp(ClientAppId::fromString($this->appId)));
    }

    public function testRejectsAnInvalidKeyFile(): void
    {
        $this->expectException(InvalidValue::class);
        (new ConfigureFcmHandler($this->apps, new FakeSecretCipher()))(new ConfigureFcm($this->appId, '{"type":"service_account"}'));
    }

    public function testUnknownClientApp(): void
    {
        $this->expectException(ClientAppNotFound::class);
        (new ConfigureFcmHandler($this->apps, new FakeSecretCipher()))(new ConfigureFcm(ClientAppId::generate()->toString(), TestServiceAccount::json()));
    }
}
