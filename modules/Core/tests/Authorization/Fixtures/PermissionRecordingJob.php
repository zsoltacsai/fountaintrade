<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Authorization\Fixtures;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Gate;

final class PermissionRecordingJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** @var list<array{tenant_id: string|null, permissions: list<string>, can_view_members: bool}> */
    public static array $observations = [];

    public function __construct(public readonly int $userId) {}

    /**
     * @return list<array{tenant_id: string|null, permissions: list<string>, can_view_members: bool}>
     *
     * @phpstan-impure
     */
    public static function observations(): array
    {
        return self::$observations;
    }

    public function handle(TenantContext $tenants, TenantPermissions $permissions): void
    {
        $user = User::query()->findOrFail($this->userId);

        self::$observations[] = [
            'tenant_id' => $tenants->currentTenantId(),
            'permissions' => $permissions->permissionsFor($user),
            'can_view_members' => Gate::forUser($user)->allows('core.members.view'),
        ];
    }
}
