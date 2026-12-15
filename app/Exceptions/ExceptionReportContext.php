<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\Request;
use Throwable;

final readonly class ExceptionReportContext
{
    public function __construct(private ErrorReference $references) {}

    /**
     * @return array<string, mixed>
     */
    public function __invoke(Throwable $exception): array
    {
        $context = ['error_reference' => $this->references->for($exception)];

        $request = app()->runningInConsole() ? null : request();

        if ($request instanceof Request) {
            $context['request'] = [
                'method' => $request->getMethod(),
                'path' => '/'.ltrim($request->route()?->uri() ?? 'unrouted', '/'),
                'route' => $request->route()?->getName(),
                'input_keys' => array_keys($request->input()),
            ];
        }

        return $context;
    }
}
