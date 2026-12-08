<?php

declare(strict_types=1);

namespace Tests\Feature\Privacy;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Purchasing\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DataSubjectRightsTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.privacy-requests');
        $this->tenant = Tenant::create(['name' => 'Rights Store', 'country_code' => 'HU']);
        $this->actAsTenant($this->tenant);
    }

    public function test_an_owner_erases_a_customer_and_the_accounting_records_stay(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $customer = $this->customer('Zita Zöld', 'zita@example.test', '12345678-1-42');
        $other = $this->customer('Béla Barna', 'bela@example.test', '87654321-1-42');
        $saleId = $this->sale($customer->id, 'Zita calls on Mondays');
        $invoiceId = $this->invoice('Zita Zöld', '12345678-1-42');
        $requestId = $this->openRequest($owner, 'erasure', $customer->id);

        $this->actingAs($owner)->postJson(route('core.privacy-requests.erase', $requestId))
            ->assertOk()
            ->assertJsonPath('request.status', 'completed');

        $customer->refresh();
        $this->assertSame('[anonymized #'.$customer->id.']', $customer->name);
        $this->assertNull($customer->email);
        $this->assertNull($customer->tax_number);
        $this->assertNull($customer->city);
        $this->assertFalse($customer->active);
        $this->assertSame('Béla Barna', $other->refresh()->name);

        $sale = DB::table('pos_sales')->where('id', $saleId)->first();
        $this->assertSame($customer->id, (int) $sale->customer_id);
        $this->assertNull($sale->note);
        $this->assertSame(1270, (int) $sale->gross_total);
        $this->assertSame('Zita Zöld', DB::table('invoicing_invoices')->where('id', $invoiceId)->value('buyer_name'));

        $outcome = json_decode((string) DB::table('core_privacy_requests')->where('id', $requestId)->value('outcome'), true);
        $bySource = array_column($outcome['erasure'], null, 'source');
        $this->assertSame(1, $bySource['customers']['anonymized']);
        $this->assertSame(1, $bySource['pos_sales']['retained']);
        $this->assertSame(1, $bySource['invoicing_invoices']['retained']);
        $this->assertSame('accounting_records', $bySource['invoicing_invoices']['retention_basis']);

        $audit = (string) DB::table('core_audit_logs')->where('action', 'privacy.erased')->value('context');
        $this->assertStringNotContainsString('zita', strtolower($audit));
        $this->assertStringNotContainsString('12345678', $audit);
    }

    public function test_an_access_request_exports_every_module_and_logs_the_export(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $customer = $this->customer('Zita Zöld', 'zita@example.test', '12345678-1-42');
        $this->sale($customer->id, 'Prefers card');
        $this->invoice('Zita Zöld', '12345678-1-42');
        $requestId = $this->openRequest($owner, 'access', $customer->id);

        $response = $this->actingAs($owner)->get(route('core.privacy-requests.export', $requestId))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="privacy-request-'.$requestId.'.json"');
        $document = json_decode((string) $response->getContent(), true);

        $this->assertSame('zita@example.test', $document['customers']['records'][0]['email']);
        $this->assertSame('Prefers card', $document['pos_sales']['records'][0]['note']);
        $this->assertSame('Zita Zöld', $document['invoicing_invoices']['records'][0]['buyer_name']);

        $entry = DB::table('core_audit_logs')->where('action', 'privacy.access.exported')->first();
        $this->assertNotNull($entry);
        $this->assertStringContainsString('data_subject_request', (string) $entry->context);
        $this->assertStringNotContainsString('zita@example.test', (string) $entry->context);
    }

    public function test_the_csv_export_neutralises_spreadsheet_formulas(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $customer = $this->customer('=HYPERLINK("http://evil.test")', 'zita@example.test');
        $requestId = $this->openRequest($owner, 'portability', $customer->id);

        $response = $this->actingAs($owner)->get(route('core.privacy-requests.export', ['privacyRequest' => $requestId, 'format' => 'csv']));

        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString("'=HYPERLINK", (string) $response->getContent());
        $this->assertStringNotContainsString(',=HYPERLINK', (string) $response->getContent());
    }

    public function test_only_an_access_or_portability_request_can_be_exported_and_only_an_erasure_erased(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $customer = $this->customer('Zita Zöld', 'zita@example.test');
        $erasure = $this->openRequest($owner, 'erasure', $customer->id);
        $access = $this->openRequest($owner, 'access', $customer->id);

        $this->actingAs($owner)->get(route('core.privacy-requests.export', $erasure))->assertStatus(422);
        $this->actingAs($owner)->postJson(route('core.privacy-requests.erase', $access))->assertStatus(422);
        $this->assertSame('Zita Zöld', $customer->refresh()->name);
    }

    public function test_a_supplier_is_anonymised_and_its_receipts_stay(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $supplier = Supplier::forTenant($this->tenant->id, fn (): Supplier => Supplier::query()->create([
            'name' => 'Sole Trader Kft.',
            'email' => 'trader@example.test',
            'phone' => '+3612345678',
            'notes' => 'Direct line',
            'active' => true,
        ]));
        DB::table('purchasing_receipts')->insert([
            'tenant_id' => $this->tenant->id,
            'supplier_id' => $supplier->id,
            'supplier_name' => 'Sole Trader Kft.',
            'location_id' => 1,
            'currency_code' => 'HUF',
            'net_total' => 1000,
            'vat_total' => 270,
            'gross_total' => 1270,
            'note' => 'Call Gizi on 06 30 123 4567',
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $accessId = $this->openRequest($owner, 'access', $supplier->id, 'supplier');
        $export = $this->actingAs($owner)->get(route('core.privacy-requests.export', $accessId))->assertOk();
        $this->assertStringContainsString('Call Gizi on 06 30 123 4567', (string) $export->getContent());
        $requestId = $this->openRequest($owner, 'erasure', $supplier->id, 'supplier');

        $this->actingAs($owner)->postJson(route('core.privacy-requests.erase', $requestId))->assertOk();
        $this->assertNull(DB::table('purchasing_receipts')->where('supplier_id', $supplier->id)->value('note'));

        $supplier->refresh();
        $this->assertSame('[anonymized #'.$supplier->id.']', $supplier->name);
        $this->assertNull($supplier->email);
        $this->assertNull($supplier->phone);
        $this->assertNull($supplier->notes);
        $this->assertSame(1, DB::table('purchasing_receipts')->where('supplier_id', $supplier->id)->count());
        $outcome = json_decode((string) DB::table('core_privacy_requests')->where('id', $requestId)->value('outcome'), true);
        $this->assertSame(1, $outcome['erasure'][0]['retained']);
    }

    public function test_an_unknown_unsupported_or_foreign_subject_is_not_found(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $foreign = Tenant::create(['name' => 'Other Store', 'country_code' => 'HU']);
        $foreignCustomer = Customer::forTenant($foreign->id, fn (): Customer => Customer::query()->create([
            'name' => 'Foreign',
            'type' => CustomerType::PrivatePerson,
            'active' => true,
        ]));

        foreach ([['customer', 999999], ['customer', $foreignCustomer->id], ['planet', 1]] as [$type, $id]) {
            $this->actingAs($owner)->postJson(route('core.privacy-requests.store'), [
                'type' => 'access', 'subject_type' => $type, 'subject_id' => $id, 'channel' => 'email',
            ])->assertNotFound();
        }

        $this->assertSame(0, DB::table('core_privacy_requests')->count());
    }

    public function test_a_member_without_the_privacy_permission_and_a_disabled_feature_are_refused(): void
    {
        $manager = $this->memberWithRole($this->tenant, SystemRole::Manager);
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $customer = $this->customer('Zita Zöld', 'zita@example.test');

        $this->actingAs($manager)->getJson(route('core.privacy-requests.index'))->assertForbidden();
        $this->actingAs($manager)->postJson(route('core.privacy-requests.store'), [
            'type' => 'access', 'subject_type' => 'customer', 'subject_id' => $customer->id, 'channel' => 'email',
        ])->assertForbidden();

        $this->actingAs($owner)->getJson(route('core.privacy-requests.index'))->assertOk();
    }

    public function test_requests_can_be_extended_rejected_and_completed_but_not_reopened(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $customer = $this->customer('Zita Zöld', 'zita@example.test');
        $first = $this->openRequest($owner, 'rectification', $customer->id);
        $second = $this->openRequest($owner, 'objection', $customer->id);

        $this->actingAs($owner)->postJson(route('core.privacy-requests.extend', $first))->assertOk()->assertJsonPath('request.extended', true);
        $this->actingAs($owner)->postJson(route('core.privacy-requests.complete', $first))->assertOk()->assertJsonPath('request.status', 'completed');
        $this->actingAs($owner)->postJson(route('core.privacy-requests.reject', $second), ['reason' => 'nonsense'])->assertUnprocessable();
        $this->actingAs($owner)->postJson(route('core.privacy-requests.reject', $second), ['reason' => 'identity_unverified'])->assertOk();
        $this->actingAs($owner)->postJson(route('core.privacy-requests.complete', $second))->assertStatus(409);
    }

    public function test_the_register_lists_the_open_requests_first_with_their_deadline(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $customer = $this->customer('Zita Zöld', 'zita@example.test');
        $done = $this->openRequest($owner, 'rectification', $customer->id);
        $open = $this->openRequest($owner, 'access', $customer->id);
        $this->actingAs($owner)->postJson(route('core.privacy-requests.complete', $done))->assertOk();

        $response = $this->actingAs($owner)->getJson(route('core.privacy-requests.index'))->assertOk();

        $response->assertJsonPath('requests.0.id', $open)->assertJsonPath('requests.0.overdue', false);
        $this->assertGreaterThan(0, $response->json('requests.0.days_left'));
        $this->assertSame('completed', $response->json('requests.1.status'));
        $this->assertStringNotContainsString('zita', strtolower((string) $response->getContent()));
    }

    public function test_opening_a_second_request_of_the_same_type_for_the_same_person_returns_the_open_one(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $customer = $this->customer('Zita Zöld', 'zita@example.test');
        $payload = ['type' => 'access', 'subject_type' => 'customer', 'subject_id' => $customer->id, 'channel' => 'email'];

        $first = $this->actingAs($owner)->postJson(route('core.privacy-requests.store'), $payload)->assertCreated()->json('request.id');
        $second = $this->actingAs($owner)->postJson(route('core.privacy-requests.store'), [...$payload, 'channel' => 'phone'])->assertOk()->json('request.id');
        $otherType = $this->actingAs($owner)->postJson(route('core.privacy-requests.store'), [...$payload, 'type' => 'erasure'])->assertCreated()->json('request.id');

        $this->assertSame($first, $second);
        $this->assertNotSame($first, $otherType);
        $this->assertSame(2, DB::table('core_privacy_requests')->count());
        $this->assertSame(2, DB::table('core_audit_logs')->where('action', 'privacy.request.opened')->count());

        $this->actingAs($owner)->postJson(route('core.privacy-requests.complete', $first))->assertOk();
        $again = $this->actingAs($owner)->postJson(route('core.privacy-requests.store'), $payload)->assertCreated()->json('request.id');

        $this->assertNotSame($first, $again);
    }

    public function test_the_request_register_is_paginated(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        foreach (range(1, 30) as $subjectId) {
            DB::table('core_privacy_requests')->insert([
                'tenant_id' => $this->tenant->id,
                'type' => 'access',
                'status' => 'open',
                'subject_type' => 'customer',
                'subject_id' => (string) $subjectId,
                'regime' => 'eu',
                'channel' => 'email',
                'received_at' => now(),
                'due_at' => now()->addDays(30),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $first = $this->actingAs($owner)->getJson(route('core.privacy-requests.index'))->assertOk();
        $second = $this->actingAs($owner)->getJson(route('core.privacy-requests.index', ['page' => 2]))->assertOk();

        $this->assertCount(25, $first->json('requests'));
        $this->assertSame(['page' => 1, 'last_page' => 2, 'total' => 30], $first->json('pagination'));
        $this->assertCount(5, $second->json('requests'));
        $this->assertSame(2, $second->json('pagination.page'));
        $this->assertEmpty(array_intersect(array_column($first->json('requests'), 'id'), array_column($second->json('requests'), 'id')));
    }

    private function openRequest(object $owner, string $type, int $subjectId, string $subjectType = 'customer'): int
    {
        return (int) $this->actingAs($owner)->postJson(route('core.privacy-requests.store'), [
            'type' => $type, 'subject_type' => $subjectType, 'subject_id' => $subjectId, 'channel' => 'email',
        ])->assertCreated()->json('request.id');
    }

    private function customer(string $name, ?string $email, ?string $taxNumber = null): Customer
    {
        return Customer::forTenant($this->tenant->id, fn (): Customer => Customer::query()->create([
            'name' => $name,
            'type' => CustomerType::PrivatePerson,
            'email' => $email,
            'phone' => '+3611234567',
            'tax_number' => $taxNumber,
            'country_code' => 'HU',
            'postal_code' => '1051',
            'city' => 'Budapest',
            'address_line' => 'Fő utca 1.',
            'active' => true,
        ]));
    }

    private function sale(int $customerId, string $note): int
    {
        return Sale::forTenant((string) $this->tenant->id, fn (): int => Sale::query()->create([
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

    private function invoice(string $buyerName, string $taxNumber): int
    {
        return (int) DB::table('invoicing_invoices')->insertGetId([
            'tenant_id' => $this->tenant->id,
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
}
