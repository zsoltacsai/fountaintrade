<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final readonly class RenderClientErrors
{
    private const array STATUSES = [401, 403, 404, 410, 419, 429, 503];

    private const array MESSAGE_STATUSES = [403, 410];

    private const string DEFAULT_UNAUTHORIZED_MESSAGE = 'This action is unauthorized.';

    public function __construct(private ErrorPage $pages) {}

    public function __invoke(Response $response, Throwable $exception, Request $request): Response
    {
        $status = $response->getStatusCode();

        if (! in_array($status, self::STATUSES, true) || $request->expectsJson() || $request->is('api/*')) {
            return $response;
        }

        $retryAfter = $this->pages->retryAfter($response);

        if ($status === 429 && $request->inertia() && $request->hasSession()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $this->pages->throttleNotice($request, $retryAfter)]);

            return back();
        }

        return $this->pages->render(
            status: $status,
            request: $request,
            customMessage: $this->customMessage($status, $exception),
            retryAfter: $retryAfter,
        );
    }

    private function customMessage(int $status, Throwable $exception): ?string
    {
        if (! in_array($status, self::MESSAGE_STATUSES, true) || ! $exception instanceof HttpExceptionInterface) {
            return null;
        }

        $message = trim($exception->getMessage());

        return $message === '' || $message === self::DEFAULT_UNAUTHORIZED_MESSAGE ? null : $message;
    }
}
