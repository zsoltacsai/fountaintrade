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
        $roles = null;

        foreach (file(dirname(__DIR__, 4).'/docs/permissions.md', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (! str_starts_with($line, '|')) {
                $roles = null;

                continue;
            }

            $columns = array_map('trim', explode('|', trim($line, '|')));

            if ($columns[0] === 'Jogosultság') {
                $roles = array_map(
                    static fn (string $header): ?string => preg_match('/\(([a-z-]+)\)$/', $header, $match) === 1 ? $match[1] : null,
                    $columns,
                );

                continue;
            }

            if ($roles === null || preg_match('/^`(channels\.[a-z0-9.-]+)`$/', $columns[0], $match) !== 1) {
                continue;
            }

            foreach ($roles as $index => $role) {
                if ($role !== null) {
                    yield "{$match[1]} {$role}" => [$match[1], $role, ($columns[$index] ?? '') === '✓'];
                }
            }
        }
    }

    public function test_the_document_lists_every_declared_permission(): void
    {
        $declared = array_keys(json_decode((string) file_get_contents(dirname(__DIR__, 2).'/module.json'), true)['permissions']);
        $documented = array_unique(array_map(static fn (array $cell): string => $cell[0], iterator_to_array(self::cells(), false)));

        sort($declared);
        sort($documented);

        $this->assertSame($declared, $documented);
    }

    #[DataProvider('cells')]
    public function test_each_permission_cell_holds(string $permission, string $role, bool $allowed): void
    {
        $this->enableFeature('channels.connections');
        [$tenantId, $user] = $this->tenantWithMember(SystemRole::from($role));
        $this->actAsTenant($tenantId);

        if ($permission === 'channels.connections.view') {
            foreach (['channels.index', 'channels.help'] as $route) {
                $response = $this->actingAs($user)->get(route($route));

                $allowed ? $response->assertOk() : $response->assertForbidden();
            }
        }

        $granted = $this->app->make(TenantPermissions::class)->allows($user, $permission);

        $this->assertSame($allowed, $granted, $permission.' for '.$role);
    }
}
