<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final readonly class ConcealInternalErrors
{
    public function __construct(
        private ErrorReference $references,
        private ErrorPage $pages,
    ) {}

    public function __invoke(Response $response, Throwable $exception, Request $request): Response
    {
        if (config('app.debug') || ! $this->shouldConceal($response, $exception)) {
            return $response;
        }

        $status = $response->getStatusCode();
        $reference = $this->references->for($exception);

        if ($request->expectsJson() || $request->is('api/*')) {
            return new JsonResponse(['message' => __('errors.server'), 'reference' => $reference], $status);
        }

        return $this->pages->render($status, $request, reference: $reference);
    }

    private function shouldConceal(Response $response, Throwable $exception): bool
    {
        if ($response->getStatusCode() < 500) {
            return false;
        }

        return ! ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() === Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
