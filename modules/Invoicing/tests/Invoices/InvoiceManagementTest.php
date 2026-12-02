<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Invoices\IssueInvoice;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class InvoiceManagementTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['invoicing.development_issuer.enabled' => true]);
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get(route('invoicing.index'))->assertRedirect(route('login'));
    }

    public function test_a_manager_sees_an_empty_list_and_can_manage(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('invoicing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('invoicing/Index')
                ->has('invoices', 0)
                ->where('canManage', true)
                ->where('currency', 'HUF'));
    }

    public function test_a_draft_invoice_is_created_with_a_buyer_snapshot_and_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('invoicing.store'), $this->invoicePayload())
            ->assertRedirect(route('invoicing.index'))
            ->assertSessionHasNoErrors();

        $invoice = Invoice::withoutTenantScope()->with('lines')->firstOrFail();

        $this->assertSame($tenantId, $invoice->tenant_id);
        $this->assertSame('draft', $invoice->status->value);
        $this->assertSame('Kiss Anna', $invoice->buyer_name);
        $this->assertSame('HU', $invoice->buyer_country_code);
        $this->assertSame('Budapest', $invoice->buyer_city);
        $this->assertSame('HUF', $invoice->currency_code);
        $this->assertSame(1000, $invoice->net_total);
        $this->assertSame(270, $invoice->vat_total);
        $this->assertSame(1270, $invoice->gross_total);
        $this->assertSame(1, $invoice->lines->count());
        $this->assertSame('Consulting', $invoice->lines->first()->description);

        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'invoicing.invoice.drafted',
            'tenant_id' => $tenantId,
            'subject_type' => 'invoicing_invoice',
            'subject_id' => $invoice->id,
            'actor_id' => $manager->id,
        ]);
    }

    public function test_business_terms_and_explicit_vat_metadata_are_preserved(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $vatRates = Mockery::mock(VatRateResolver::class);
        $vatRates->shouldReceive('find')->andReturn(new VatRateData(
            'HU',
            'standard',
            'Általános forgalmi adó',
            'Standard rate',
            2700,
            VatTreatment::Standard,
            CarbonImmutable::parse('2026-01-01'),
        ));
        $this->app->instance(VatRateResolver::class, $vatRates);

        $this->actingAs($manager)
            ->postJson(route('invoicing.store'), $this->invoicePayload([
                'buyer_street' => 'Fő utca',
                'buyer_house_number' => '12/B',
                'invoice_date' => '2026-12-01',
                'fulfillment_date' => '2026-12-01',
                'due_date' => '2026-12-15',
                'payment_method' => 'transfer',
                'language_code' => 'hu',
                'lines' => [[
                    'description' => 'Consulting',
                    'quantity' => '1',
                    'unit_price' => '1000',
                    'vat_rate_bp' => 2700,
                    'unit' => 'hour',
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertCreated()
            ->assertJsonPath('invoice.buyer_street', 'Fő utca')
            ->assertJsonPath('invoice.buyer_house_number', '12/B')
            ->assertJsonPath('invoice.invoice_date', '2026-12-01')
            ->assertJsonPath('invoice.fulfillment_date', '2026-12-01')
            ->assertJsonPath('invoice.due_date', '2026-12-15')
            ->assertJsonPath('invoice.payment_method', 'transfer')
            ->assertJsonPath('invoice.language_code', 'hu')
            ->assertJsonPath('invoice.lines.0.unit', 'hour')
            ->assertJsonPath('invoice.lines.0.vat_rate_code', 'standard');

        $invoice = Invoice::withoutTenantScope()->with('lines')->firstOrFail();
        $this->assertSame($tenantId, $invoice->tenant_id);
        $this->assertSame('standard', $invoice->lines->first()->vat_rate_code);
        $lineData = $invoice->toData()->lines[0];
        $this->assertSame(VatTreatment::Standard, $lineData->vatTreatment);
        $this->assertSame('standard', DB::table('invoicing_invoice_lines')->where('invoice_id', $invoice->id)->value('vat_treatment'));
    }

    public function test_vat_treatment_resolution_uses_the_invoice_date(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $rates = Mockery::mock(VatRateResolver::class);
        $rates->shouldReceive('find')
            ->once()
            ->withArgs(static fn (string $country, string $code, \DateTimeInterface $date): bool => $country === 'HU' && $code === 'standard' && $date->format('Y-m-d') === '2011-06-01')
            ->andReturn(new VatRateData('HU', 'standard', 'Standard', 'Standard', 2500, VatTreatment::Standard, CarbonImmutable::parse('2009-07-01')));
        $this->app->instance(VatRateResolver::class, $rates);

        $this->actingAs($manager)->postJson(route('invoicing.store'), $this->invoicePayload([
            'invoice_date' => '2011-06-01',
            'lines' => [[
                'description' => 'Historical rate',
                'quantity' => '1',
                'unit_price' => '1000',
                'vat_rate_bp' => 2500,
                'vat_rate_code' => 'standard',
            ]],
        ]))->assertCreated();

        $invoice = Invoice::withoutTenantScope()->with('lines')->firstOrFail();
        $this->assertSame(VatTreatment::Standard->value, $invoice->lines->first()->vat_treatment);
    }

    public function test_a_manager_can_issue_a_draft_once_and_the_number_is_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        $operationKey = 'invoice-issue-'.bin2hex(random_bytes(12));

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => $operationKey])
            ->assertOk()
            ->assertJsonPath('invoice.status', 'issued')
            ->assertJsonPath('invoice.invoice_type', 'normal')
            ->assertJsonPath('invoice.invoice_number', sprintf('FT-%d-%s-000001', $tenantId, now()->format('Y')));

        $invoice->refresh();
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update(['legal_name' => 'Updated Legal Name']);

        $this->assertSame('issued', $invoice->status->value);
        $this->assertNotNull($invoice->issued_at);
        $this->assertSame(1, DB::table('invoicing_number_series')->where('tenant_id', $tenantId)->value('last_number'));
        $this->assertSame('Invoice Store Ltd.', $invoice->seller_snapshot['legalName']);
        $this->assertSame('Szeged', $invoice->seller_snapshot['city']);
        $this->assertNotSame('Updated Legal Name', $invoice->seller_snapshot['legalName']);
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'invoicing.invoice.issued',
            'tenant_id' => $tenantId,
            'subject_id' => $invoice->id,
        ]);

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => $operationKey])
            ->assertOk()
            ->assertJsonPath('invoice.invoice_number', $invoice->invoice_number);

        $this->assertSame(1, DB::table('invoicing_number_series')->where('tenant_id', $tenantId)->value('last_number'));
    }

    public function test_each_invoice_number_series_is_tenant_scoped_and_increments_atomically(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);

        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)->post(route('invoicing.store'), $this->invoicePayload());
        $firstA = Invoice::withoutTenantScope()->where('tenant_id', $tenantA)->firstOrFail();
        $this->actingAs($managerA)->postJson(route('invoicing.issue', ['invoice' => $firstA->id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk()->assertJsonPath('invoice.invoice_number', sprintf('FT-%d-%s-000001', $tenantA, now()->format('Y')));

        $this->actingAs($managerA)->post(route('invoicing.store'), $this->invoicePayload());
        $secondA = Invoice::withoutTenantScope()->where('tenant_id', $tenantA)->orderByDesc('id')->firstOrFail();
        $this->actingAs($managerA)->postJson(route('invoicing.issue', ['invoice' => $secondA->id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk()->assertJsonPath('invoice.invoice_number', sprintf('FT-%d-%s-000002', $tenantA, now()->format('Y')));

        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->post(route('invoicing.store'), $this->invoicePayload());
        $firstB = Invoice::withoutTenantScope()->where('tenant_id', $tenantB)->firstOrFail();
        $this->actingAs($managerB)->postJson(route('invoicing.issue', ['invoice' => $firstB->id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk()->assertJsonPath('invoice.invoice_number', sprintf('FT-%d-%s-000001', $tenantB, now()->format('Y')));
    }

    public function test_issuing_requires_a_seller_profile_and_keeps_the_invoice_as_a_draft(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->delete();

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), [
                'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice');

        $this->assertSame('draft', $invoice->fresh()->status->value);
        $this->assertNull(DB::table('invoicing_number_series')->where('tenant_id', $tenantId)->value('last_number'));
    }

    public function test_issuing_is_disabled_without_a_provider(): void
    {
        config(['invoicing.development_issuer.enabled' => false]);
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), [
                'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice');

        $this->assertSame('draft', $invoice->fresh()->status->value);
        $this->assertNull(DB::table('invoicing_number_series')->where('tenant_id', $tenantId)->value('last_number'));
    }

    public function test_the_development_issuer_cannot_issue_in_production(): void
    {
        config(['invoicing.development_issuer.enabled' => true]);
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        $this->app->detectEnvironment(static fn (): string => 'production');

        try {
            $this->app->make(IssueInvoice::class)->issue(
                $invoice,
                'invoice-issue-'.bin2hex(random_bytes(12)),
                $manager->id,
            );
            self::fail('Production must not issue with the development provider.');
        } catch (InvalidInvoice $exception) {
            $this->assertSame('provider_unavailable', $exception->reason);
        }

        $this->assertSame('draft', $invoice->fresh()->status->value);
        $this->assertNull(DB::table('invoicing_number_series')->where('tenant_id', $tenantId)->value('last_number'));
    }

    public function test_the_invoice_seller_profile_directory_requires_tenant_context(): void
    {
        $this->expectException(MissingTenantContext::class);

        $this->app->make(TenantInvoiceProfileDirectory::class)->current();
    }

    public function test_the_issued_seller_snapshot_is_isolated_to_the_current_tenant(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantB)->update(['legal_name' => 'Other Tenant Ltd.']);
        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->where('tenant_id', $tenantA)->firstOrFail();

        $this->actingAs($managerA)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), [
                'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
            ])
            ->assertOk();

        $this->assertSame('Invoice Store Ltd.', $invoice->fresh()->seller_snapshot['legalName']);
        $this->assertNotSame('Other Tenant Ltd.', $invoice->fresh()->seller_snapshot['legalName']);
    }

    public function test_a_modification_draft_keeps_its_original_invoice_link(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
            'invoice_date' => '2026-11-30',
            'fulfillment_date' => '2026-12-01',
            'due_date' => '2026-12-15',
            'payment_method' => 'transfer',
            'language_code' => 'hu',
        ]));
        $original = Invoice::withoutTenantScope()->firstOrFail();
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $original->id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk();

        $this->actingAs($manager)
            ->postJson(route('invoicing.modification', ['invoice' => $original->id]), $this->invoicePayload([
                'invoice_date' => '2026-12-02',
                'note' => 'Price correction',
                'lines' => [[
                    'description' => 'Consulting',
                    'quantity' => '1',
                    'unit_price' => '1200',
                    'vat_rate_bp' => 2700,
                ]],
            ]))
            ->assertCreated()
            ->assertJsonPath('invoice.status', 'draft')
            ->assertJsonPath('invoice.invoice_type', 'modification')
            ->assertJsonPath('invoice.original_invoice_id', $original->id)
            ->assertJsonPath('invoice.invoice_date', '2026-12-02')
            ->assertJsonPath('invoice.fulfillment_date', '2026-12-01')
            ->assertJsonPath('invoice.due_date', '2026-12-15')
            ->assertJsonPath('invoice.payment_method', 'transfer')
            ->assertJsonPath('invoice.language_code', 'hu')
            ->assertJsonPath('invoice.gross_total', 1524);

        $modification = Invoice::withoutTenantScope()->where('invoice_type', 'modification')->firstOrFail();
        $this->assertSame($original->seller_snapshot, $modification->seller_snapshot);
    }

    public function test_a_storno_draft_reverses_the_issued_invoice_and_cannot_be_duplicated(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $original = Invoice::withoutTenantScope()->firstOrFail();
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $original->id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk();

        $this->actingAs($manager)
            ->postJson(route('invoicing.storno', ['invoice' => $original->id]))
            ->assertCreated()
            ->assertJsonPath('invoice.status', 'draft')
            ->assertJsonPath('invoice.invoice_type', 'storno')
            ->assertJsonPath('invoice.original_invoice_id', $original->id)
            ->assertJsonPath('invoice.net_total', -1000)
            ->assertJsonPath('invoice.vat_total', -270)
            ->assertJsonPath('invoice.gross_total', -1270);

        $storno = Invoice::withoutTenantScope()->where('invoice_type', 'storno')->firstOrFail();
        $this->assertSame($original->seller_snapshot, $storno->seller_snapshot);
        $this->assertSame($original->lines()->firstOrFail()->vat_treatment, $storno->lines()->firstOrFail()->vat_treatment);

        $this->actingAs($manager)
            ->postJson(route('invoicing.storno', ['invoice' => $original->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice');
    }

    public function test_an_issued_invoice_cannot_be_updated_or_deleted(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();

        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk();

        $this->actingAs($manager)
            ->putJson(route('invoicing.update', ['invoice' => $invoice->id]), $this->invoicePayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice');

        $this->actingAs($manager)
            ->deleteJson(route('invoicing.destroy', ['invoice' => $invoice->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice');

        $this->assertDatabaseHas('invoicing_invoices', [
            'tenant_id' => $tenantId,
            'id' => $invoice->id,
            'status' => 'issued',
        ]);
    }

    public function test_updating_replaces_the_lines_and_totals_and_is_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();

        $this->actingAs($manager)
            ->put(route('invoicing.update', ['invoice' => $invoice->id]), $this->invoicePayload([
                'buyer_name' => 'Nagy Bt.',
                'lines' => [
                    ['description' => 'First', 'quantity' => '2', 'unit_price' => '500', 'vat_rate_bp' => 2700],
                    ['description' => 'Second', 'quantity' => '1', 'unit_price' => '100', 'vat_rate_bp' => 0],
                ],
            ]))
            ->assertRedirect(route('invoicing.index'))
            ->assertSessionHasNoErrors();

        $invoice->refresh()->load('lines');

        $this->assertSame('Nagy Bt.', $invoice->buyer_name);
        $this->assertSame(2, $invoice->lines->count());
        $this->assertSame(1100, $invoice->net_total);
        $this->assertSame(270, $invoice->vat_total);
        $this->assertSame(1370, $invoice->gross_total);
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'invoicing.invoice.updated',
            'tenant_id' => $tenantId,
            'subject_id' => $invoice->id,
        ]);
    }

    public function test_a_draft_can_be_deleted_and_the_deletion_is_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();

        $this->actingAs($manager)
            ->delete(route('invoicing.destroy', ['invoice' => $invoice->id]))
            ->assertRedirect(route('invoicing.index'));

        $this->assertNull(Invoice::withoutTenantScope()->find($invoice->id));
        $this->assertSame(0, DB::table('invoicing_invoice_lines')->count());
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'invoicing.invoice.deleted',
            'tenant_id' => $tenantId,
        ]);
    }

    public function test_the_country_code_is_normalized_to_upper_case(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('invoicing.store'), $this->invoicePayload(['buyer_country_code' => 'de']))
            ->assertRedirect(route('invoicing.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('DE', Invoice::withoutTenantScope()->value('buyer_country_code'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidInvoices(): iterable
    {
        yield 'missing buyer' => [['buyer_name' => ''], 'buyer_name'];
        yield 'missing country' => [['buyer_country_code' => ''], 'buyer_country_code'];
        yield 'country too long' => [['buyer_country_code' => 'HUN'], 'buyer_country_code'];
        yield 'empty lines' => [['lines' => []], 'lines'];
        yield 'line without description' => [['lines' => [[
            'description' => '',
            'quantity' => '1',
            'unit_price' => '100',
            'vat_rate_bp' => 2700,
        ]]], 'lines.0.description'];
        yield 'invalid quantity' => [['lines' => [[
            'description' => 'Line',
            'quantity' => 'abc',
            'unit_price' => '100',
            'vat_rate_bp' => 2700,
        ]]], 'lines.0.quantity'];
        yield 'invalid vat rate' => [['lines' => [[
            'description' => 'Line',
            'quantity' => '1',
            'unit_price' => '100',
            'vat_rate_bp' => 20000,
        ]]], 'lines.0.vat_rate_bp'];
        yield 'due date before fulfillment' => [[
            'fulfillment_date' => '2026-12-15',
            'due_date' => '2026-12-14',
        ], 'due_date'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidInvoices')]
    public function test_invalid_invoice_input_is_rejected(array $overrides, string $field): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('invoicing.store'), array_replace($this->invoicePayload(), $overrides))
            ->assertSessionHasErrors($field);

        $this->assertSame(0, Invoice::withoutTenantScope()->count());
    }

    public function test_the_draft_list_is_scoped_to_the_tenant(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->post(route('invoicing.store'), $this->invoicePayload(['buyer_name' => 'B buyer']));

        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->getJson(route('invoicing.index'))
            ->assertOk()
            ->assertJsonCount(0, 'invoices');

        $foreignId = (int) Invoice::withoutTenantScope()->value('id');
        $this->actingAs($managerA)
            ->putJson(route('invoicing.update', ['invoice' => $foreignId]), $this->invoicePayload(['buyer_name' => 'Hijacked']))
            ->assertNotFound();
        $this->actingAs($managerA)
            ->deleteJson(route('invoicing.destroy', ['invoice' => $foreignId]))
            ->assertNotFound();

        $this->assertSame('B buyer', Invoice::withoutTenantScope()->value('buyer_name'));
    }

    public function test_the_draft_endpoint_returns_json(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('invoicing.store'), $this->invoicePayload())
            ->assertCreated()
            ->assertJsonPath('invoice.gross_total', 1270)
            ->assertJsonPath('invoice.status', 'draft')
            ->assertJsonCount(1, 'invoice.lines');
    }
}
