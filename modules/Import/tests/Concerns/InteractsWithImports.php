<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Import\Models\ImportRun;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

trait InteractsWithImports
{
    protected function prepareImports(): void
    {
        Storage::fake((string) config('import.disk'));
        $this->enableFeature('import.customers');
        $this->enableFeature('import.suppliers');
    }

    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Manager, string $plan = 'start'): array
    {
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Import Store',
            'slug' => 'import-store-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, $plan, actor: 'test');

        return [$tenantId, $this->memberOf($tenantId, $role)];
    }

    protected function memberOf(int $tenantId, SystemRole|int $role): User
    {
        $user = $role === SystemRole::Owner
            ? User::factory()->withTwoFactor()->create()
            : User::factory()->create();

        DB::table('core_tenant_user')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $role instanceof SystemRole
            ? DB::table('core_roles')
                ->whereNull('tenant_id')
                ->where('guard_name', TenantPermissions::GUARD)
                ->where('name', $role->value)
                ->value('id')
            : $role;

        DB::table('core_model_has_roles')->insert([
            'role_id' => $roleId,
            'model_type' => (new User)->getMorphClass(),
            'model_id' => $user->id,
            'tenant_id' => $tenantId,
        ]);

        return $user;
    }

    /**
     * @param  list<string>  $permissions
     */
    protected function customRoleId(int $tenantId, string $name, array $permissions): int
    {
        $roleId = (int) DB::table('core_roles')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => $name,
            'guard_name' => TenantPermissions::GUARD,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (DB::table('core_permissions')->whereIn('name', $permissions)->where('guard_name', TenantPermissions::GUARD)->pluck('id') as $permissionId) {
            DB::table('core_role_has_permissions')->insert(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }

        return $roleId;
    }

    protected function actAsTenant(int $tenantId): string
    {
        $key = 'import-selection-'.$tenantId.'-'.bin2hex(random_bytes(8));

        $this->seedCountries();

        $this->app->make(ManagesTenantContext::class)->set((string) $tenantId);
        $this->withSession(['core.tenant' => ['tenant_id' => $tenantId, 'key' => $key]]);

        return $key;
    }

    protected function seedCountries(): void
    {
        foreach ([
            ['HU', 'Magyarország', 'Hungary', 'HUF', 'hu', 'Europe/Budapest'],
            ['DE', 'Németország', 'Germany', 'EUR', 'de', 'Europe/Berlin'],
        ] as [$code, $nameHu, $nameEn, $currency, $locale, $timezone]) {
            DB::table('core_countries')->insertOrIgnore([
                'code' => $code,
                'name_hu' => $nameHu,
                'name_en' => $nameEn,
                'default_currency' => $currency,
                'default_locale' => $locale,
                'default_timezone' => $timezone,
                'capability_level' => 'full',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    protected function csvFile(string $content, string $name = 'customers.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    /**
     * @return TestResponse<Response>
     */
    protected function uploadCsv(User $user, string $content, string $name = 'customers.csv', string $target = 'customers'): TestResponse
    {
        return $this->actingAs($user)->post(route('import.runs.store'), [
            'target' => $target,
            'file' => $this->csvFile($content, $name),
        ], ['Accept' => 'application/json']);
    }

    protected function uploadedRun(User $user, string $content, string $name = 'customers.csv', string $target = 'customers'): ImportRun
    {
        $response = $this->uploadCsv($user, $content, $name, $target);
        $response->assertCreated();

        return ImportRun::query()->withoutGlobalScopes()->findOrFail((int) $response->json('run.id'));
    }

    /**
     * @param  array<string, int|null>  $mapping
     * @param  array<string, string>  $options
     * @return TestResponse<Response>
     */
    protected function saveMapping(User $user, ImportRun $run, array $mapping, array $options = []): TestResponse
    {
        return $this->actingAs($user)->putJson(route('import.runs.mapping.update', ['run' => $run->id]), [
            'mapping' => $mapping,
            'options' => $options,
            'encoding' => $run->encoding ?? 'UTF-8',
            'delimiter' => 'semicolon',
            'header_row' => 1,
        ]);
    }

    protected function runStatus(ImportRun $run): string
    {
        return ImportRun::query()->withoutGlobalScopes()->findOrFail($run->id)->status->value;
    }
}
