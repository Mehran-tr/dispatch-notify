<?php

declare(strict_types=1);

namespace App\ClientApp\Infrastructure\Security;

use App\ClientApp\Domain\ApiKey;
use App\ClientApp\Domain\ClientAppRepository;
use App\Shared\Domain\Exception\InvalidValue;
use App\Shared\Infrastructure\Security\ClientAppUser;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Authenticates server-to-server calls with an `X-Api-Key` header, plus an HMAC request
 * signature when one is sent or the app requires it (RequestSignatureVerifier).
 */
final class ApiKeyAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public const string HEADER = 'X-Api-Key';

    public function __construct(
        private readonly ClientAppRepository $clientApps,
        private readonly RequestSignatureVerifier $signatures,
    ) {
    }

    public function supports(Request $request): bool
    {
        // Every request on the firewall must authenticate; a missing header is a failure, not "skip".
        return true;
    }

    public function authenticate(Request $request): Passport
    {
        $header = $request->headers->get(self::HEADER);
        if (null === $header || '' === $header) {
            throw new CustomUserMessageAuthenticationException(\sprintf('Missing %s header.', self::HEADER));
        }

        try {
            $hash = ApiKey::fromString($header)->hash();
        } catch (InvalidValue) {
            throw new CustomUserMessageAuthenticationException('Invalid API key.');
        }

        return new SelfValidatingPassport(new UserBadge($hash, function (string $hash) use ($request): ClientAppUser {
            $clientApp = $this->clientApps->byApiKeyHash($hash)
                ?? throw new CustomUserMessageAuthenticationException('Invalid API key.');

            $this->signatures->verify($request, $clientApp);

            return new ClientAppUser($clientApp->id(), $clientApp->name());
        }));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return self::unauthorized(strtr($exception->getMessageKey(), $exception->getMessageData()));
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return self::unauthorized(\sprintf('Missing %s header.', self::HEADER));
    }

    private static function unauthorized(string $detail): JsonResponse
    {
        return new JsonResponse(
            ['type' => 'about:blank', 'title' => 'Unauthorized', 'status' => Response::HTTP_UNAUTHORIZED, 'detail' => $detail],
            Response::HTTP_UNAUTHORIZED,
            ['Content-Type' => 'application/problem+json', 'WWW-Authenticate' => 'ApiKey header="'.self::HEADER.'"'],
        );
    }
}
