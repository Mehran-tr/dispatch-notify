<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\ClientApp\Application\CreateClientApp\CreateClientApp;
use App\ClientApp\Application\CreateClientApp\CreatedClientApp;
use App\ClientApp\Domain\RequestSignature;
use App\Shared\Application\Bus\CommandBus;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Boots the real kernel against PostgreSQL. DAMA wraps each test in a transaction that is
 * rolled back afterwards, so tests are isolated and fast.
 */
abstract class ApiTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    protected function createClientApp(string $name = 'test-app', bool $requireSigning = false): CreatedClientApp
    {
        $bus = static::getContainer()->get(CommandBus::class);

        $created = $bus->dispatch(new CreateClientApp($name, $requireSigning));
        \assert($created instanceof CreatedClientApp);

        return $created;
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string>     $extraServer
     */
    protected function api(string $method, string $uri, ?string $apiKey, ?array $body = null, array $extraServer = []): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'] + $extraServer;
        if (null !== $apiKey) {
            $server['HTTP_X_API_KEY'] = $apiKey;
        }

        $this->client->request($method, $uri, server: $server, content: null === $body ? null : json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed>|null $body */
    protected function signedApi(CreatedClientApp $app, string $method, string $uri, ?array $body = null, ?int $timestamp = null, ?string $secret = null): void
    {
        $content = null === $body ? '' : json_encode($body, \JSON_THROW_ON_ERROR);
        $timestamp ??= time();
        $signature = RequestSignature::compute($secret ?? $app->plainSigningSecret, $timestamp, $method, $uri, $content);

        $this->api($method, $uri, $app->plainApiKey, $body, [
            'HTTP_X_SIGNATURE' => $signature,
            'HTTP_X_SIGNATURE_TIMESTAMP' => (string) $timestamp,
        ]);
    }

    /** @return array<string, mixed> */
    protected function json(): array
    {
        $decoded = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($decoded));

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
