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
    public function __construct(private ErrorReference $references) {}

    public function __invoke(Response $response, Throwable $exception, Request $request): Response
    {
        if (config('app.debug') || ! $this->shouldConceal($response, $exception)) {
            return $response;
        }

        $status = $response->getStatusCode();
        $reference = $this->references->for($exception);
        $message = __('errors.server');

        if ($request->expectsJson() || $request->is('api/*')) {
            return new JsonResponse(['message' => $message, 'reference' => $reference], $status);
        }

        return response()->view('errors.server', [
            'status' => $status,
            'message' => $message,
            'reference' => $reference,
        ], $status);
    }

    private function shouldConceal(Response $response, Throwable $exception): bool
    {
        if ($response->getStatusCode() < 500) {
            return false;
        }

        return ! ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() === Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
