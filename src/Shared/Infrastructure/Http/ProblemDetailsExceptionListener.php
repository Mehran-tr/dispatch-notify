<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Domain\Exception\Conflict;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Turns every exception on API routes into an RFC 9457 "problem details" JSON response,
 * so clients get one consistent error shape. Internal details are only exposed in debug mode.
 *
 * Priority 0 runs after the Security exception listener (priority 1), which converts
 * access-denied errors into HTTP exceptions that we then render here.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 0)]
final readonly class ProblemDetailsExceptionListener
{
    public function __construct(
        private LoggerInterface $logger,
        #[Autowire('%kernel.debug%')]
        private bool $debug,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $path = $event->getRequest()->getPathInfo();
        if (!str_starts_with($path, '/v1/') && '/health' !== $path) {
            return;
        }

        $e = $event->getThrowable();
        [$status, $title, $detail, $extra] = $this->describe($e);

        if ($status >= 500) {
            $this->logger->error('Unhandled exception on API route', ['exception' => $e, 'path' => $path]);
        }

        $body = ['type' => 'about:blank', 'title' => $title, 'status' => $status] + (null !== $detail ? ['detail' => $detail] : []) + $extra;

        $headers = ['Content-Type' => 'application/problem+json'];
        if ($e instanceof HttpExceptionInterface) {
            $headers += $e->getHeaders();
        }

        $event->setResponse(new JsonResponse($body, $status, $headers));
    }

    /** @return array{int, string, string|null, array<string, mixed>} */
    private function describe(\Throwable $e): array
    {
        $validation = $e->getPrevious() instanceof ValidationFailedException ? $e->getPrevious() : null;
        if ($validation instanceof ValidationFailedException) {
            return [Response::HTTP_UNPROCESSABLE_ENTITY, 'Validation failed', null, ['violations' => $this->violations($validation)]];
        }

        return match (true) {
            $e instanceof NotFound => [Response::HTTP_NOT_FOUND, 'Not found', $e->getMessage(), []],
            $e instanceof Conflict => [Response::HTTP_CONFLICT, 'Conflict', $e->getMessage(), []],
            $e instanceof DomainException => [Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid request', $e->getMessage(), []],
            // Two concurrent registrations of the same endpoint: safe for the client to retry.
            $e instanceof UniqueConstraintViolationException => [Response::HTTP_CONFLICT, 'Conflict', 'Concurrent modification, please retry.', []],
            $e instanceof HttpExceptionInterface => [$e->getStatusCode(), Response::$statusTexts[$e->getStatusCode()] ?? 'Error', $e->getMessage() ?: null, []],
            default => [Response::HTTP_INTERNAL_SERVER_ERROR, 'Internal server error', $this->debug ? $e->getMessage() : null, []],
        };
    }

    /** @return list<array{field: string, message: string}> */
    private function violations(ValidationFailedException $e): array
    {
        $out = [];
        /** @var ConstraintViolationInterface $violation */
        foreach ($e->getViolations() as $violation) {
            $out[] = ['field' => $violation->getPropertyPath(), 'message' => (string) $violation->getMessage()];
        }

        return $out;
    }
}
