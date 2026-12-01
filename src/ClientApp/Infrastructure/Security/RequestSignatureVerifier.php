<?php

declare(strict_types=1);

namespace App\ClientApp\Infrastructure\Security;

use App\ClientApp\Application\Port\SecretCipher;
use App\ClientApp\Domain\ClientApp;
use App\ClientApp\Domain\RequestSignature;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Verifies X-Signature on top of the API key. A signature is checked whenever one is sent;
 * it is mandatory only for apps created with --require-signing.
 *
 * Replay protection: each signature is accepted once (remembered in Redis for twice the
 * tolerance window), and only within ±5 minutes of its timestamp.
 */
final readonly class RequestSignatureVerifier
{
    public const string SIGNATURE_HEADER = 'X-Signature';
    public const string TIMESTAMP_HEADER = 'X-Signature-Timestamp';

    public function __construct(
        private SecretCipher $cipher,
        private ClockInterface $clock,
        #[Autowire(service: 'cache.replay_guard')]
        private CacheItemPoolInterface $seenSignatures,
    ) {
    }

    /** @throws CustomUserMessageAuthenticationException */
    public function verify(Request $request, ClientApp $clientApp): void
    {
        $signature = $request->headers->get(self::SIGNATURE_HEADER);
        if (null === $signature || '' === $signature) {
            if ($clientApp->requiresSignedRequests()) {
                throw new CustomUserMessageAuthenticationException(\sprintf('This client app requires signed requests (%s).', self::SIGNATURE_HEADER));
            }

            return;
        }

        $encryptedSecret = $clientApp->encryptedSigningSecret()
            ?? throw new CustomUserMessageAuthenticationException('This client app has no signing secret.');

        $timestamp = $request->headers->get(self::TIMESTAMP_HEADER, '');
        if (!ctype_digit((string) $timestamp) || !RequestSignature::isFresh((int) $timestamp, $this->clock->now())) {
            throw new CustomUserMessageAuthenticationException(\sprintf('Missing or stale %s (allowed skew: %d s).', self::TIMESTAMP_HEADER, RequestSignature::TOLERANCE_SECONDS));
        }

        $pathAndQuery = $request->getPathInfo().(null !== $request->getQueryString() ? '?'.$request->getQueryString() : '');
        if (!RequestSignature::matches($this->cipher->decrypt($encryptedSecret), $signature, (int) $timestamp, $request->getMethod(), $pathAndQuery, $request->getContent())) {
            throw new CustomUserMessageAuthenticationException('Invalid request signature.');
        }

        $seen = $this->seenSignatures->getItem('sig_'.hash('sha256', $signature));
        if ($seen->isHit()) {
            throw new CustomUserMessageAuthenticationException('Replayed request.');
        }
        $this->seenSignatures->save($seen->set(true)->expiresAfter(2 * RequestSignature::TOLERANCE_SECONDS));
    }
}
