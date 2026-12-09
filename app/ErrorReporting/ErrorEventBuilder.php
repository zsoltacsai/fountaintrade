<?php

declare(strict_types=1);

namespace App\ErrorReporting;

use App\Exceptions\ErrorReference;
use App\Logging\SensitiveDataRedactor;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

final readonly class ErrorEventBuilder
{
    public function __construct(
        private SensitiveDataRedactor $redactor,
        private ErrorReference $references,
        private TenantContext $tenants,
        private string $environment,
        private string $release,
        private string $hashKey,
        private int $maxMessageLength,
        private int $maxFrames,
        private string $basePath,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Throwable $exception, ?Request $request): array
    {
        $event = [
            'event_id' => str_replace('-', '', (string) Str::uuid()),
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'platform' => 'php',
            'level' => 'error',
            'logger' => 'fountaintrade',
            'release' => $this->release,
            'environment' => $this->environment,
            'exception' => ['values' => $this->exceptionValues($exception)],
            'tags' => array_filter([
                'error_reference' => $this->references->for($exception),
                'route' => $request?->route()?->getName(),
                'tenant' => $this->tenantHash(),
                'runtime' => app()->runningInConsole() ? 'console' : 'http',
            ], static fn (?string $value): bool => $value !== null && $value !== ''),
            'contexts' => ['runtime' => ['name' => 'php', 'version' => PHP_VERSION]],
        ];

        if ($request instanceof Request) {
            $event['request'] = array_filter([
                'method' => $request->getMethod(),
                'url' => $this->requestUrl($request),
            ], static fn (?string $value): bool => $value !== null);
        }

        return $event;
    }

    public function fingerprint(Throwable $exception): string
    {
        return sha1($exception::class.'|'.$exception->getFile().'|'.$exception->getLine());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function exceptionValues(Throwable $exception): array
    {
        $chain = [];

        for ($current = $exception, $depth = 0; $current !== null && $depth < 5; $current = $current->getPrevious(), $depth++) {
            $chain[] = [
                'type' => $current::class,
                'value' => $this->scrub($current->getMessage()),
                'stacktrace' => ['frames' => $this->frames($current)],
            ];
        }

        return array_reverse($chain);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function frames(Throwable $exception): array
    {
        $frames = [[
            'filename' => $this->relativePath($exception->getFile()),
            'lineno' => $exception->getLine(),
            'function' => '{throw site}',
        ]];

        foreach (array_slice($exception->getTrace(), 0, $this->maxFrames) as $frame) {
            $frames[] = array_filter([
                'filename' => isset($frame['file']) ? $this->relativePath($frame['file']) : null,
                'lineno' => $frame['line'] ?? null,
                'function' => (isset($frame['class']) ? $frame['class'].'::' : '').$frame['function'],
            ], static fn (mixed $value): bool => $value !== null);
        }

        return array_reverse($frames);
    }

    private function relativePath(string $path): string
    {
        $base = rtrim($this->basePath, '/').'/';

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : basename($path);
    }

    private function scrub(string $text): string
    {
        $text = $this->redactor->redactString($text);
        $text = (string) preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[EMAIL]', $text);
        $text = (string) preg_replace('/\b(?:\d{1,3}\.){3}\d{1,3}\b/', '[IP]', $text);
        $text = (string) preg_replace('/\b(?:[0-9a-f]{0,4}:){2,7}[0-9a-f]{0,4}\b/i', '[IP]', $text);
        $text = (string) preg_replace('/\+?\d[\d\s().-]{7,}\d/', '[NUMBER]', $text);

        return mb_substr($text, 0, $this->maxMessageLength);
    }

    private function requestUrl(Request $request): ?string
    {
        $uri = $request->route()?->uri();

        return is_string($uri) ? rtrim((string) config('app.url'), '/').'/'.ltrim($uri, '/') : null;
    }

    private function tenantHash(): ?string
    {
        try {
            $tenantId = $this->tenants->currentTenantId();
        } catch (Throwable) {
            return null;
        }

        return $tenantId === null ? null : substr(hash_hmac('sha256', $tenantId, $this->hashKey), 0, 16);
    }
}
