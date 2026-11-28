<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;

final class TenantQueuePropagator
{
    private const string PAYLOAD_KEY = 'tenant_id';

    /** @var list<string|null> */
    private array $stack = [];

    private bool $listenersRegistered = false;

    public function __construct(
        private readonly Container $container,
    ) {}

    public function registerListeners(Dispatcher $events): void
    {
        if ($this->listenersRegistered) {
            return;
        }

        $this->listenersRegistered = true;

        $events->listen(JobProcessing::class, function (JobProcessing $event): void {
            $this->beforeJob($event);
        });

        $events->listen(JobAttempted::class, function (JobAttempted $event): void {
            $this->afterJob($event);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function payload(?string $connection, ?string $queue, array $payload): array
    {
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $command = $data['command'] ?? null;

        if ($command instanceof TenantAware) {
            $tenantId = $command->tenantId();
        } else {
            $tenantId = $this->container->make(TenantContext::class)->currentTenantId();
        }

        if ($tenantId === null || (string) $tenantId === '') {
            return [self::PAYLOAD_KEY => null];
        }

        return [self::PAYLOAD_KEY => (string) $tenantId];
    }

    public function beforeJob(JobProcessing $event): void
    {
        $this->stack[] = $this->container->make(TenantContext::class)->currentTenantId();

        $payload = $event->job->payload();
        $tenantId = $payload[self::PAYLOAD_KEY] ?? null;

        $this->container->make(ManagesTenantContext::class)->set(
            is_int($tenantId) || is_string($tenantId) ? $tenantId : null,
        );
    }

    public function afterJob(JobAttempted $event): void
    {
        $previous = $this->stack === [] ? null : array_pop($this->stack);

        $this->container->make(ManagesTenantContext::class)->set($previous);
    }
}
