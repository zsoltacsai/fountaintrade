<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests\Authorization;

use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PermissionMatrixTest extends TestCase
{
    use InteractsWithChannelsTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function cells(): iterable
    {
        $matrix = [
            'channels.connections.view' => [SystemRole::Owner, SystemRole::Manager],
            'channels.connections.manage' => [SystemRole::Owner],
            'channels.settings.manage' => [SystemRole::Owner, SystemRole::Manager],
            'channels.links.manage' => [SystemRole::Owner, SystemRole::Manager],
            'channels.sync.view' => [SystemRole::Owner, SystemRole::Manager],
            'channels.sync.manage' => [SystemRole::Owner, SystemRole::Manager],
            'channels.orders.view' => [SystemRole::Owner, SystemRole::Manager, SystemRole::Accountant],
            'channels.orders.approve' => [SystemRole::Owner, SystemRole::Manager],
        ];

        foreach ($matrix as $permission => $allowedRoles) {
            foreach (SystemRole::cases() as $role) {
                yield "{$permission} {$role->value}" => [$permission, $role->value, in_array($role, $allowedRoles, true)];
            }
        }
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds(string $permission, string $role, bool $allowed): void
    {
        $this->enableFeature('channels.connections');
        [$tenantId, $user] = $this->tenantWithMember(SystemRole::from($role));
        $this->actAsTenant($tenantId);

        if ($permission === 'channels.connections.view') {
            $response = $this->actingAs($user)->getJson(route('channels.index'));

            $allowed ? $response->assertOk() : $response->assertForbidden();

            return;
        }

        $granted = $this->app->make(TenantPermissions::class)->allows($user, $permission);

        $this->assertSame($allowed, $granted, $permission.' for '.$role);
    }
}
