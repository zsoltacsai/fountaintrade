<?php

declare(strict_types=1);

namespace App\ErrorReporting;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Request;
use Throwable;

final readonly class ErrorReporter
{
    public function __construct(
        private ?ErrorReportingDsn $dsn,
        private ErrorEventBuilder $builder,
        private Http $http,
        private Cache $cache,
        private float $sampleRate,
        private int $dedupeSeconds,
        private int $timeout,
    ) {}

    public function enabled(): bool
    {
        return $this->dsn instanceof ErrorReportingDsn && $this->sampleRate > 0.0;
    }

    public function capture(Throwable $exception): void
    {
        try {
            if (! $this->enabled() || ! $this->sampled() || ! $this->firstOccurrence($exception)) {
                return;
            }

            $request = app()->runningInConsole() ? null : request();
            $event = $this->builder->build($exception, $request instanceof Request ? $request : null);

            if (app()->runningInConsole()) {
                $this->send($event);

                return;
            }

            app()->terminating(function () use ($event): void {
                $this->send($event);
            });
        } catch (Throwable) {
        }
    }

    /**
     * @param  array<string, mixed>  $event
     */
    public function send(array $event): ?int
    {
        if (! $this->dsn instanceof ErrorReportingDsn) {
            return null;
        }

        try {
            $envelope = implode("\n", [
                json_encode(['event_id' => $event['event_id'], 'sent_at' => gmdate('Y-m-d\TH:i:s\Z')], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                json_encode(['type' => 'event'], JSON_THROW_ON_ERROR),
                json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            ])."\n";

            return $this->http
                ->withHeaders(['X-Sentry-Auth' => 'Sentry sentry_version=7, sentry_client=fountaintrade/1.0, sentry_key='.$this->dsn->publicKey])
                ->withBody($envelope, 'application/x-sentry-envelope')
                ->connectTimeout(1)
                ->timeout(max(1, $this->timeout))
                ->post($this->dsn->envelopeUrl)
                ->status();
        } catch (Throwable) {
            return null;
        }
    }

    public function sendTestEvent(): ?int
    {
        return $this->send($this->builder->build(new TestErrorReport('FountainTrade error reporting test event'), null));
    }

    private function sampled(): bool
    {
        return $this->sampleRate >= 1.0 || random_int(1, 1_000_000) <= (int) round($this->sampleRate * 1_000_000);
    }

    private function firstOccurrence(Throwable $exception): bool
    {
        if ($this->dedupeSeconds <= 0) {
            return true;
        }

        try {
            return $this->cache->add('error-reporting:'.$this->builder->fingerprint($exception), 1, $this->dedupeSeconds);
        } catch (Throwable) {
            return true;
        }
    }
}
