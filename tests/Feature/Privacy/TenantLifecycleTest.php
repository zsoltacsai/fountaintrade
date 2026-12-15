<?php

declare(strict_types=1);

namespace Tests\Feature\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycle;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Privacy\CustomerTenantData;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Purchasing\Models\Supplier;
use FountainTrade\Purchasing\Privacy\SupplierTenantData;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class TenantLifecycleTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('exports');
        config(['core_privacy.export_disk' => 'exports']);
        $this->enableFeature('core.tenant-lifecycle');
        $this->tenant = Tenant::create(['name' => 'Lifecycle Store', 'country_code' => 'HU']);
        $this->other = Tenant::create(['name' => 'Bystander Store', 'country_code' => 'HU']);
        $this->actAsTenant($this->tenant);
        $this->profile($this->tenant);
    }

    public function test_an_owner_exports_the_workspace_and_only_its_own_data_is_included(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->customer($this->tenant, 'Zita Zöld', 'zita@example.test');
        $this->customer($this->other, 'Béla Barna', 'bela@example.test');

        $id = (int) $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.export.request'))
            ->assertStatus(202)
            ->json('request.id');

        $this->assertSame('ready', DB::table('core_tenant_lifecycle_requests')->where('id', $id)->value('status'));

        $response = $this->actingAs($owner)->get(route('core.tenant-lifecycle.export.download', $id))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="workspace-export-'.$id.'.json"');
        $content = (string) $response->getContent();

        $this->assertStringContainsString('zita@example.test', $content);
        $this->assertStringNotContainsString('bela@example.test', $content);
        $this->assertStringContainsString($owner->email, $content);
        $this->assertStringContainsString('contact@lifecycle.example', $content);

        $entry = DB::table('core_audit_logs')->where('action', 'privacy.access.exported')->first();
        $this->assertNotNull($entry);
        $this->assertStringContainsString('tenant_export', (string) $entry->context);
        $this->assertStringNotContainsString('zita@example.test', (string) $entry->context);
        $this->assertSame(1, DB::table('core_notifications')->where('tenant_id', $this->tenant->id)->count());
    }

    public function test_an_export_of_another_workspace_or_an_expired_export_is_not_downloadable(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $id = (int) $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.export.request'))->json('request.id');

        $intruder = $this->memberWithRole($this->other, SystemRole::Owner);
        $this->actAsTenant($this->other);
        $this->actingAs($intruder)->get(route('core.tenant-lifecycle.export.download', $id))->assertNotFound();

        $this->actAsTenant($this->tenant);
        DB::table('core_tenant_lifecycle_requests')->where('id', $id)->update(['expires_at' => now()->subMinute()]);
        $this->actingAs($owner)->get(route('core.tenant-lifecycle.export.download', $id))->assertNotFound();

        $this->assertSame(0, Artisan::call('ft:tenant-exports:prune'));
        $this->assertSame('expired', DB::table('core_tenant_lifecycle_requests')->where('id', $id)->value('status'));
        $this->assertEmpty(Storage::disk('exports')->allFiles());
    }

    public function test_a_member_without_the_privacy_permission_has_no_access(): void
    {
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);

        $this->actingAs($manager)->getJson(route('core.tenant-lifecycle.index'))->assertForbidden();
        $this->actingAs($manager)->postJson(route('core.tenant-lifecycle.export.request'))->assertForbidden();
    }

    public function test_deletion_needs_the_password_and_is_revocable_during_the_grace_period(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.deletion.request'), ['password' => 'wrong'])
            ->assertStatus(422);
        $this->assertSame(0, DB::table('core_tenant_lifecycle_requests')->count());

        $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.deletion.request'), ['password' => 'password'])
            ->assertStatus(202)
            ->assertJsonPath('request.status', 'pending');

        $scheduled = CarbonImmutable::parse((string) DB::table('core_tenant_lifecycle_requests')->value('scheduled_for'));
        $this->assertEqualsWithDelta(30, now()->diffInDays($scheduled), 1);
        $this->assertSame(1, DB::table('core_notifications')->where('tenant_id', $this->tenant->id)->count());

        $this->actingAs($owner)->deleteJson(route('core.tenant-lifecycle.deletion.cancel'))
            ->assertOk()
            ->assertJsonPath('cancelled', true);
        $this->assertSame('cancelled', DB::table('core_tenant_lifecycle_requests')->value('status'));

        $this->assertSame([], app(TenantLifecycle::class)->purgeDue(CarbonImmutable::now()->addDays(90)));
        $this->assertNotNull(Tenant::query()->find($this->tenant->id));
    }

    public function test_only_the_owner_can_request_the_deletion(): void
    {
        $this->memberWithRole($this->tenant, SystemRole::Owner);
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);

        $this->actingAs($manager)->postJson(route('core.tenant-lifecycle.deletion.request'), ['password' => 'password'])
            ->assertForbidden();
        $this->assertSame(0, DB::table('core_tenant_lifecycle_requests')->count());
    }

    public function test_the_purge_erases_personal_data_keeps_the_accounting_records_and_spares_other_workspaces(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $bystanderOwner = $this->memberWithRole($this->other, SystemRole::Owner);
        $customer = $this->customer($this->tenant, 'Zita Zöld', 'zita@example.test');
        $bystander = $this->customer($this->other, 'Béla Barna', 'bela@example.test');
        $supplier = $this->supplier($this->tenant, 'Gizi Supplier');
        $this->sale($this->tenant, $customer->id, 'Zita calls on Mondays');
        $otherSale = $this->sale($this->other, $bystander->id, 'Keep this note');
        $invoiceId = $this->invoice($this->tenant, 'Zita Zöld', '12345678-1-42');
        $this->credentials($this->tenant);
        $this->credentials($this->other);

        $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.deletion.request'), ['password' => 'password'])->assertStatus(202);

        $lifecycle = app(TenantLifecycle::class);
        $this->assertSame([], $lifecycle->purgeDue(CarbonImmutable::now()->addDays(10)));
        $this->assertSame([$this->tenant->id], $lifecycle->purgeDue(CarbonImmutable::now()->addDays(31)));

        $this->assertSame('[anonymized #'.$customer->id.']', Customer::forTenant($this->tenant->id, fn () => Customer::query()->find($customer->id))->name);
        $this->assertNull(Customer::forTenant($this->tenant->id, fn () => Customer::query()->find($customer->id))->email);
        $this->assertSame('[anonymized #'.$supplier->id.']', Supplier::forTenant($this->tenant->id, fn () => Supplier::query()->find($supplier->id))->name);
        $this->assertNull(DB::table('pos_sales')->where('tenant_id', $this->tenant->id)->value('note'));
        $this->assertSame('Zita Zöld', DB::table('invoicing_invoices')->where('id', $invoiceId)->value('buyer_name'));
        $this->assertSame(0, DB::table('invoicing_provider_settings')->where('tenant_id', $this->tenant->id)->count());
        $this->assertSame(0, DB::table('invoicing_nav_technical_user_settings')->where('tenant_id', $this->tenant->id)->count());
        $this->assertSame(0, DB::table('core_tenant_user')->where('tenant_id', $this->tenant->id)->count());
        $this->assertSame('[deleted]', DB::table('core_tenant_profiles')->where('tenant_id', $this->tenant->id)->value('contact_name'));
        $this->assertNull(Tenant::query()->find($this->tenant->id));
        $this->assertNotNull(Tenant::withTrashed()->find($this->tenant->id));

        $this->assertSame('Béla Barna', Customer::forTenant($this->other->id, fn () => Customer::query()->find($bystander->id))->name);
        $this->assertSame('Keep this note', DB::table('pos_sales')->where('id', $otherSale)->value('note'));
        $this->assertSame(1, DB::table('invoicing_provider_settings')->where('tenant_id', $this->other->id)->count());
        $this->assertSame(1, DB::table('core_tenant_user')->where('tenant_id', $this->other->id)->count());
        $this->assertNotNull(Tenant::query()->find($this->other->id));
        $this->assertNotNull($bystanderOwner->fresh());

        $row = DB::table('core_tenant_lifecycle_requests')->where('type', 'deletion')->first();
        $this->assertSame('completed', $row->status);
        $outcome = json_decode((string) $row->outcome, true);
        $bySource = array_column($outcome['erasure'], null, 'source');
        $this->assertSame(1, $bySource['customers']['anonymized']);
        $this->assertSame(1, $bySource['invoicing']['retained']);
        $this->assertSame('accounting_records', $bySource['invoicing']['retention_basis']);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'tenant.deletion.executed')->count());
    }

    public function test_a_failing_eraser_leaves_the_request_pending_for_a_retry(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->customer($this->tenant, 'Zita Zöld', 'zita@example.test');
        $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.deletion.request'), ['password' => 'password'])->assertStatus(202);

        $this->app->bind('test.failing-eraser', fn (): TenantDataEraser => new class implements TenantDataEraser
        {
            public function priority(): int
            {
                return 2000;
            }

            public function eraseTenant(int $tenantId): ErasureOutcome
            {
                throw new RuntimeException('boom');
            }
        });
        $this->app->tag(['test.failing-eraser'], TenantDataEraser::ERASER_TAG);

        $this->assertSame([], app(TenantLifecycle::class)->purgeDue(CarbonImmutable::now()->addDays(31)));
        $this->assertSame('pending', DB::table('core_tenant_lifecycle_requests')->where('type', 'deletion')->value('status'));
        $this->assertNotNull(Tenant::query()->find($this->tenant->id));
        $this->assertSame('Zita Zöld', Customer::forTenant($this->tenant->id, fn () => Customer::query()->first())->name);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'tenant.deletion.failed')->count());
    }

    public function test_the_purge_runs_once_and_a_second_pass_neither_recounts_rows_nor_repeats_the_audit(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->customer($this->tenant, 'Zita Zöld', 'zita@example.test');
        $this->supplier($this->tenant, 'Gizi Supplier');
        $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.deletion.request'), ['password' => 'password'])->assertStatus(202);
        $lifecycle = app(TenantLifecycle::class);
        $due = CarbonImmutable::now()->addDays(31);

        $this->assertSame([$this->tenant->id], $lifecycle->purgeDue($due));
        $this->assertSame([], $lifecycle->purgeDue($due));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'tenant.deletion.executed')->count());

        $this->assertSame(0, app(CustomerTenantData::class)->eraseTenant($this->tenant->id)->anonymized);
        $this->assertSame(0, app(SupplierTenantData::class)->eraseTenant($this->tenant->id)->anonymized);
    }

    public function test_a_deletion_request_cancelled_before_the_purge_is_not_executed(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.deletion.request'), ['password' => 'password'])->assertStatus(202);
        $lifecycle = app(TenantLifecycle::class);
        $lifecycle->cancelDeletion($this->tenant->id, $owner->id);

        $this->assertSame([], $lifecycle->purgeDue(CarbonImmutable::now()->addDays(31)));
        $this->assertNotNull(Tenant::query()->find($this->tenant->id));
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'tenant.deletion.executed')->count());
    }

    public function test_a_second_request_while_one_is_active_returns_the_same_request(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $lifecycle = app(TenantLifecycle::class);

        $first = $lifecycle->requestDeletion($this->tenant->id, $owner->id);
        $second = $lifecycle->requestDeletion($this->tenant->id, $owner->id);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, DB::table('core_tenant_lifecycle_requests')->where('type', 'deletion')->count());
        $this->assertSame(1, DB::table('core_notifications')->where('tenant_id', $this->tenant->id)->count());
    }

    public function test_a_failed_storage_write_fails_the_export_request_without_notifying_the_owner(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('put')->once()->andReturn(false);
        Storage::set('exports', $disk);

        $id = (int) $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.export.request'))
            ->assertStatus(202)
            ->json('request.id');

        $request = DB::table('core_tenant_lifecycle_requests')->where('id', $id)->first();

        $this->assertSame('failed', $request->status);
        $this->assertNull($request->file_path);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'tenant.export.failed')->count());
        $this->assertSame(0, DB::table('core_notifications')->where('tenant_id', $this->tenant->id)->count());
    }

    public function test_an_export_stuck_in_pending_can_be_requested_again_after_the_stale_window(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $stale = (int) DB::table('core_tenant_lifecycle_requests')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'type' => 'export',
            'status' => 'pending',
            'requested_by' => $owner->id,
            'requested_at' => now()->subHours(3),
            'created_at' => now()->subHours(3),
            'updated_at' => now()->subHours(3),
        ]);
        $fresh = app(TenantLifecycle::class);

        $request = $fresh->requestExport($this->tenant->id, $owner->id);

        $this->assertNotSame($stale, $request->id);
        $this->assertSame('failed', DB::table('core_tenant_lifecycle_requests')->where('id', $stale)->value('status'));
        $this->assertSame('ready', DB::table('core_tenant_lifecycle_requests')->where('id', $request->id)->value('status'));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'tenant.export.failed')->count());

        $recent = (int) DB::table('core_tenant_lifecycle_requests')->insertGetId([
            'tenant_id' => $this->other->id,
            'type' => 'export',
            'status' => 'pending',
            'requested_by' => null,
            'requested_at' => now()->subMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame($recent, $fresh->requestExport($this->other->id, $owner->id)->id);
    }

    public function test_the_deletion_notice_shows_the_date_in_the_language_of_the_recipient(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner, ['locale' => 'hu']);
        $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.deletion.request'), ['password' => 'password'])->assertStatus(202);

        $scheduled = CarbonImmutable::parse((string) DB::table('core_tenant_lifecycle_requests')->value('scheduled_for'));
        $data = json_decode((string) DB::table('core_notifications')->where('tenant_id', $this->tenant->id)->value('data'), true);

        $this->assertStringContainsString(app(IntlFormatter::class)->formatDate($scheduled, 'hu'), $data['body']);
        $this->assertStringNotContainsString($scheduled->toDateString(), $data['body']);
        $this->assertSame(__('core::notifications.lifecycle.deletion_scheduled.title', [], 'hu'), $data['title']);
    }

    public function test_the_purge_command_supports_a_dry_run(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.deletion.request'), ['password' => 'password'])->assertStatus(202);
        DB::table('core_tenant_lifecycle_requests')->update(['scheduled_for' => now()->subMinute()]);

        $this->assertSame(0, Artisan::call('ft:tenants:purge', ['--dry-run' => true]));
        $this->assertNotNull(Tenant::query()->find($this->tenant->id));

        $this->assertSame(0, Artisan::call('ft:tenants:purge'));
        $this->assertNull(Tenant::query()->find($this->tenant->id));
    }

    private function profile(Tenant $tenant): void
    {
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenant->id,
            'company_type' => 'company',
            'legal_name' => 'Lifecycle Store Ltd.',
            'vat_status' => 'general',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '6720',
            'headquarters_city' => 'Szeged',
            'headquarters_street_name' => 'Kárász',
            'contact_name' => 'Contact Person',
            'contact_email' => 'contact@lifecycle.example',
            'invoice_notification_email' => 'billing@lifecycle.example',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function customer(Tenant $tenant, string $name, string $email): Customer
    {
        return Customer::forTenant($tenant->id, fn (): Customer => Customer::query()->create([
            'name' => $name,
            'type' => CustomerType::PrivatePerson,
            'email' => $email,
            'phone' => '+3611234567',
            'tax_number' => null,
            'country_code' => 'HU',
            'postal_code' => '1051',
            'city' => 'Budapest',
            'address_line' => 'Fő utca 1.',
            'active' => true,
        ]));
    }

    private function supplier(Tenant $tenant, string $name): Supplier
    {
        return Supplier::forTenant($tenant->id, fn (): Supplier => Supplier::query()->create([
            'name' => $name,
            'email' => 'supplier@example.test',
            'active' => true,
        ]));
    }

    private function sale(Tenant $tenant, int $customerId, string $note): int
    {
        return Sale::forTenant((string) $tenant->id, fn (): int => Sale::query()->create([
            'location_id' => 1,
            'customer_id' => $customerId,
            'currency_code' => 'HUF',
            'payment_method' => 'card',
            'net_total' => 1000,
            'vat_total' => 270,
            'gross_total' => 1270,
            'paid_total' => 1270,
            'change_total' => 0,
            'note' => $note,
            'receipt_token' => bin2hex(random_bytes(32)),
            'completed_at' => now(),
        ])->id);
    }

    private function invoice(Tenant $tenant, string $buyerName, string $taxNumber): int
    {
        return (int) DB::table('invoicing_invoices')->insertGetId([
            'tenant_id' => $tenant->id,
            'status' => 'draft',
            'buyer_name' => $buyerName,
            'buyer_tax_number' => $taxNumber,
            'buyer_country_code' => 'HU',
            'currency_code' => 'HUF',
            'net_total' => 1000,
            'vat_total' => 270,
            'gross_total' => 1270,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function credentials(Tenant $tenant): void
    {
        DB::table('invoicing_provider_settings')->insert([
            'tenant_id' => $tenant->id,
            'active_provider_code' => 'szamlazz',
            'credentials_by_provider' => 'encrypted-blob',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('invoicing_nav_technical_user_settings')->insert([
            'tenant_id' => $tenant->id,
            'credentials' => 'encrypted-blob',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
