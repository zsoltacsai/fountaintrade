<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy\Fixtures;

use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class ExplicitTenantJob implements ShouldQueue, TenantAware
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** @var list<array{tenant_id: string|null, notes: list<string>}> */
    public static array $observations = [];

    public function __construct(
        public readonly int|string|null $targetTenantId,
        public readonly ?string $createTitle = null,
    ) {}

    public static function reset(): void
    {
        self::$observations = [];
    }

    public function tenantId(): int|string|null
    {
        return $this->targetTenantId;
    }

    public function handle(TenantContext $tenants): void
    {
        $notes = TenantScopedNote::query()->orderBy('id')->pluck('title')->all();
        self::$observations[] = [
            'tenant_id' => $tenants->currentTenantId(),
            'notes' => array_values(array_map(static fn (mixed $title): string => (string) $title, $notes)),
        ];

        if ($this->createTitle !== null) {
            TenantScopedNote::create(['title' => $this->createTitle]);
        }
    }
}
