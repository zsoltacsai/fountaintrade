<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\PrivateApi;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiMode;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithPrivateApi;
use FountainTrade\Invoicing\Tests\Fakes\FakeInvoiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Mockery;
use Tests\TestCase;

final class PrivateApiInvoiceTest extends TestCase
{
    use InteractsWithPrivateApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enablePrivateApi();
        Queue::fake();
        $rates = Mockery::mock(VatRateResolver::class);
        $rates->shouldReceive('find')->andReturn(new VatRateData(
            'HU',
            'standard',
            'Általános forgalmi adó',
            'Standard rate',
            2700,
            VatTreatment::Standard,
            CarbonImmutable::parse('2026-01-01'),
        ));
        $this->app->instance(VatRateResolver::class, $rates);
        FakeInvoiceProvider::$ready = true;
        FakeInvoiceProvider::$issueResult = null;
        FakeInvoiceProvider::$issueFailure = null;
        FakeInvoiceProvider::$issueCalls = 0;
        config(['invoicing.providers.fake' => FakeInvoiceProvider::class]);
    }

    public function test_self_reports_the_token_state_without_revealing_internals(): void
    {
        $access = $this->serviceAccess();

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))
            ->assertOk()
            ->assertHeader('X-Request-Id')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.client_key', 'shop-1')
            ->assertJsonPath('data.currency', 'HUF')
            ->assertJsonPath('data.can_issue', false)
            ->assertJsonPath('data.scopes', PrivateApiScope::defaults())
            ->assertJsonMissingPath('data.tenant_id')
            ->assertJsonMissingPath('data.user_id');
    }

    public function test_a_draft_is_created_with_a_server_side_date_and_the_service_user_as_actor(): void
    {
        $access = $this->serviceAccess();
        $payload = $this->apiPayload();

        $response = $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $this->idempotencyKey()));

        $response->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.external_reference', $payload['external_reference'])
            ->assertJsonPath('data.currency', 'HUF')
            ->assertJsonPath('data.net_total', 2000)
            ->assertJsonPath('data.gross_total', 2540)
            ->assertJsonPath('data.has_pdf', false)
            ->assertJsonMissingPath('data.buyer_name')
            ->assertJsonMissingPath('data.seller');

        $invoice = Invoice::withoutTenantScope()->findOrFail((int) $response->json('data.id'));
        $this->assertSame($access['tenantId'], $invoice->tenant_id);
        $this->assertSame($access['user']->id, $invoice->actor_id);
        $this->assertSame(CarbonImmutable::now('Europe/Budapest')->toDateString(), $invoice->invoice_date->toDateString());
        $this->assertSame(1, DB::table('core_audit_logs')->where('tenant_id', $access['tenantId'])->where('action', 'invoicing.invoice.drafted')->where('actor_id', $access['user']->id)->count());
    }

    public function test_the_idempotency_key_is_required_and_validated(): void
    {
        $access = $this->serviceAccess();

        $this->postJson(self::API.'/invoices', $this->apiPayload(), $this->bearer($access['raw']))
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'idempotency_key_required')
            ->assertJsonStructure(['error' => ['code', 'message', 'request_id']]);
        $this->postJson(self::API.'/invoices', $this->apiPayload(), $this->bearer($access['raw'], 'short'))
            ->assertStatus(400);
    }

    public function test_a_replayed_request_returns_the_same_invoice(): void
    {
        $access = $this->serviceAccess();
        $key = $this->idempotencyKey();
        $payload = $this->apiPayload();

        $first = $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $key))->assertCreated();
        $second = $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $key))
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, Invoice::withoutTenantScope()->count());
    }

    public function test_the_same_key_with_a_different_body_conflicts(): void
    {
        $access = $this->serviceAccess();
        $key = $this->idempotencyKey();
        $payload = $this->apiPayload();

        $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $key))->assertCreated();
        $this->postJson(self::API.'/invoices', [...$payload, 'note' => 'changed'], $this->bearer($access['raw'], $key))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'idempotency_conflict');

        $this->assertSame(1, Invoice::withoutTenantScope()->count());
    }

    public function test_the_same_external_reference_never_makes_a_second_invoice(): void
    {
        $access = $this->serviceAccess();
        $payload = $this->apiPayload(['external_reference' => 'order-1001']);

        $first = $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $this->idempotencyKey()))->assertCreated();
        $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.id', $first->json('data.id'));
        $this->postJson(self::API.'/invoices', [...$payload, 'note' => 'other'], $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'external_reference_conflict')
            ->assertJsonPath('error.details.invoice_id', $first->json('data.id'));

        $this->assertSame(1, Invoice::withoutTenantScope()->count());
    }

    public function test_unknown_and_forbidden_fields_are_rejected(): void
    {
        $access = $this->serviceAccess();
        $payload = $this->apiPayload(['invoice_date' => '2026-01-01', 'tenant_id' => 99, 'seller' => ['name' => 'x']]);

        $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonPath('error.details.invoice_date', 'unknown_field')
            ->assertJsonPath('error.details.tenant_id', 'unknown_field')
            ->assertJsonPath('error.details.seller', 'unknown_field');

        $this->assertSame(0, Invoice::withoutTenantScope()->count());
    }

    public function test_field_errors_name_the_field_and_the_rule(): void
    {
        $access = $this->serviceAccess();

        $response = $this->postJson(self::API.'/invoices', $this->apiPayload([
            'buyer_name' => '',
            'lines' => [['description' => 'x', 'quantity' => 'abc', 'unit_price' => '10', 'vat_rate_bp' => 2700, 'extra' => 1]],
        ]), $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(422)
            ->assertJsonPath('error.details.buyer_name', 'required');

        $details = $response->json('error.details');
        $this->assertSame('regex', $details['lines.0.quantity']);
        $this->assertSame('array', $details['lines.0']);
    }

    public function test_a_foreign_currency_is_refused(): void
    {
        $access = $this->serviceAccess();

        $this->postJson(self::API.'/invoices', $this->apiPayload(['currency' => 'EUR']), $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'currency_unsupported');
    }

    public function test_a_zero_rate_line_needs_an_explicit_vat_code(): void
    {
        $access = $this->serviceAccess();
        $line = ['description' => 'Exempt', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 0];

        $this->postJson(self::API.'/invoices', $this->apiPayload(['lines' => [$line]]), $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'vat_code_required');
        $this->postJson(self::API.'/invoices', $this->apiPayload(['lines' => [[...$line, 'vat_rate_code' => 'standard']]]), $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertCreated();
    }

    public function test_expected_totals_guard_against_rounding_surprises(): void
    {
        $access = $this->serviceAccess();

        $this->postJson(self::API.'/invoices', $this->apiPayload(['expected_totals' => ['net' => 2000, 'vat' => 540, 'gross' => 2541]]), $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'totals_mismatch')
            ->assertJsonPath('error.details.gross', '2540');

        $this->assertSame(0, Invoice::withoutTenantScope()->count());
        $this->assertSame(0, DB::table('invoicing_api_requests')->count());

        $this->postJson(self::API.'/invoices', $this->apiPayload(['expected_totals' => ['net' => 2000, 'vat' => 540, 'gross' => 2540]]), $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertCreated();
    }

    public function test_a_malformed_or_oversized_body_is_refused(): void
    {
        $access = $this->serviceAccess();
        $headers = $this->bearer($access['raw'], $this->idempotencyKey());

        $this->call('POST', self::API.'/invoices', [], [], [], $this->server($headers), '{not json')->assertStatus(400)->assertJsonPath('error.code', 'malformed_request');
        $this->call('POST', self::API.'/invoices', [], [], [], $this->server($headers), '[1,2]')->assertStatus(400);

        config(['invoicing.private_api.max_body_bytes' => 50]);
        $this->call('POST', self::API.'/invoices', [], [], [], $this->server($headers), (string) json_encode($this->apiPayload()))
            ->assertStatus(413)
            ->assertJsonPath('error.code', 'payload_too_large');
    }

    public function test_scopes_are_enforced_with_a_403_for_a_valid_token(): void
    {
        $readOnly = $this->serviceAccess(scopes: [PrivateApiScope::InvoicesRead->value], clientKey: 'reader');
        $createOnly = $this->serviceAccess(scopes: [PrivateApiScope::InvoicesCreate->value], clientKey: 'writer');

        $this->postJson(self::API.'/invoices', $this->apiPayload(), $this->bearer($readOnly['raw'], $this->idempotencyKey()))
            ->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
        $this->postJson(self::API.'/invoices', $this->apiPayload(['issue' => true]), $this->bearer($createOnly['raw'], $this->idempotencyKey()))
            ->assertForbidden();
        $this->getJson(self::API.'/invoices/1', $this->bearer($createOnly['raw']))->assertForbidden();
        $this->postJson(self::API.'/invoices/1/issue', [], $this->bearer($createOnly['raw'], $this->idempotencyKey()))->assertForbidden();
        $this->assertSame(0, Invoice::withoutTenantScope()->count());
    }

    public function test_a_role_without_manage_permission_loses_the_create_scope(): void
    {
        $access = $this->serviceAccess(SystemRole::Accountant, [PrivateApiScope::InvoicesRead->value], 'accountant', ceiling: [PrivateApiScope::InvoicesRead->value]);

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertOk()->assertJsonPath('data.scopes', [PrivateApiScope::InvoicesRead->value]);
    }

    public function test_invoices_are_only_visible_to_the_creating_client_in_the_same_tenant(): void
    {
        $shop = $this->serviceAccess(clientKey: 'shop-1');
        $other = $this->serviceAccess(clientKey: 'shop-2', tenantId: $shop['tenantId'], user: $shop['user'], grantId: $shop['grant']->id);
        $payload = $this->apiPayload(['external_reference' => 'order-7']);

        $created = $this->postJson(self::API.'/invoices', $payload, $this->bearer($shop['raw'], $this->idempotencyKey()))->assertCreated();
        $id = (int) $created->json('data.id');

        $this->getJson(self::API.'/invoices/'.$id, $this->bearer($shop['raw']))->assertOk()->assertJsonPath('data.id', $id);
        $this->getJson(self::API.'/invoices?external_reference=order-7', $this->bearer($shop['raw']))->assertOk()->assertJsonPath('data.id', $id);
        $this->getJson(self::API.'/invoices/'.$id, $this->bearer($other['raw']))->assertNotFound()->assertJsonPath('error.code', 'invoice_not_found');
        $this->getJson(self::API.'/invoices?external_reference=order-7', $this->bearer($other['raw']))->assertNotFound();

        $second = $this->postJson(self::API.'/invoices', $payload, $this->bearer($other['raw'], $this->idempotencyKey()))->assertCreated();
        $this->assertNotSame($id, $second->json('data.id'));
        $this->getJson(self::API.'/invoices?external_reference', $this->bearer($shop['raw']))->assertStatus(422);
    }

    public function test_another_tenants_token_cannot_see_or_issue_the_invoice(): void
    {
        $a = $this->serviceAccess(scopes: PrivateApiScope::values(), clientKey: 'shop-1');
        $b = $this->serviceAccess(scopes: PrivateApiScope::values(), clientKey: 'shop-1');
        $created = $this->postJson(self::API.'/invoices', $this->apiPayload(['external_reference' => 'order-9']), $this->bearer($a['raw'], $this->idempotencyKey()))->assertCreated();
        $id = (int) $created->json('data.id');

        $this->getJson(self::API.'/invoices/'.$id, $this->bearer($b['raw']))->assertNotFound();
        $this->getJson(self::API.'/invoices?external_reference=order-9', $this->bearer($b['raw']))->assertNotFound();
        $this->postJson(self::API.'/invoices/'.$id.'/issue', [], $this->bearer($b['raw'], $this->idempotencyKey()))->assertNotFound();
        $this->assertSame(InvoiceStatus::Draft, Invoice::withoutTenantScope()->findOrFail($id)->status);
    }

    public function test_a_sandbox_grant_makes_drafts_but_never_reaches_the_provider(): void
    {
        $access = $this->serviceAccess(scopes: PrivateApiScope::values(), mode: PrivateApiMode::Sandbox);
        $this->actAsTenant($access['tenantId']);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))
            ->assertOk()
            ->assertJsonPath('data.mode', 'sandbox')
            ->assertJsonPath('data.can_issue', false);
        $created = $this->postJson(self::API.'/invoices', $this->apiPayload(['issue' => true]), $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'sandbox_mode');
        $draft = Invoice::withoutTenantScope()->where('status', 'draft')->firstOrFail();
        $this->postJson(self::API.'/invoices/'.$draft->id.'/issue', [], $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'sandbox_mode');

        $this->assertSame(0, FakeInvoiceProvider::$issueCalls);
        $this->assertSame([409, 409], DB::table('invoicing_api_requests')->orderBy('id')->pluck('response_status')->map(static fn ($status): int => (int) $status)->all());
        $this->assertSame(InvoiceStatus::Draft, $draft->fresh()->status);
        $this->assertSame($draft->id, $created->json('error.details.invoice_id'));
    }

    public function test_a_live_grant_reports_its_mode(): void
    {
        $access = $this->serviceAccess(scopes: PrivateApiScope::values());

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))
            ->assertOk()
            ->assertJsonPath('data.mode', 'live');
    }

    public function test_issuing_is_unavailable_without_a_provider_and_keeps_the_draft(): void
    {
        $access = $this->serviceAccess(scopes: PrivateApiScope::values());

        $this->postJson(self::API.'/invoices', $this->apiPayload(['issue' => true]), $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'issuing_unavailable');

        $this->assertSame(1, Invoice::withoutTenantScope()->where('status', 'draft')->count());
        $this->assertSame(0, FakeInvoiceProvider::$issueCalls);
    }

    public function test_issuing_goes_through_the_provider_once_and_is_idempotent(): void
    {
        $access = $this->serviceAccess(scopes: PrivateApiScope::values());
        $this->actAsTenant($access['tenantId']);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        FakeInvoiceProvider::$issueResult = new InvoiceProviderResult(
            InvoiceStatus::Issued,
            'provider-1',
            'FAKE-2026-1',
            issuedAt: CarbonImmutable::now(),
            invoiceDate: CarbonImmutable::now(),
        );
        $payload = $this->apiPayload(['issue' => true, 'lines' => [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 2700, 'vat_rate_code' => 'standard']]]);
        $key = $this->idempotencyKey();

        $first = $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $key))
            ->assertOk()
            ->assertJsonPath('data.status', 'issued')
            ->assertJsonPath('data.invoice_number', 'FAKE-2026-1');
        $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $key))
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.id', $first->json('data.id'));
        $this->postJson(self::API.'/invoices/'.$first->json('data.id').'/issue', [], $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertOk()
            ->assertJsonPath('data.status', 'issued');

        $this->assertSame(1, FakeInvoiceProvider::$issueCalls);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing.invoice.issued')->count());
    }

    public function test_an_uncertain_provider_answer_is_a_202_and_is_never_resent(): void
    {
        $access = $this->serviceAccess(scopes: PrivateApiScope::values());
        $this->actAsTenant($access['tenantId']);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $payload = $this->apiPayload(['issue' => true, 'lines' => [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 2700, 'vat_rate_code' => 'standard']]]);
        $key = $this->idempotencyKey();

        $first = $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $key))
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'uncertain');
        $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(202)
            ->assertJsonPath('data.id', $first->json('data.id'));
        $this->postJson(self::API.'/invoices/'.$first->json('data.id').'/issue', [], $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(202);

        $this->assertSame(1, FakeInvoiceProvider::$issueCalls);
    }

    public function test_an_unprepared_provider_stops_the_issue_and_the_gate_error_hides_the_cause(): void
    {
        $access = $this->serviceAccess(scopes: PrivateApiScope::values());
        $this->actAsTenant($access['tenantId']);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        FakeInvoiceProvider::$ready = false;

        $created = $this->postJson(self::API.'/invoices', $this->apiPayload(), $this->bearer($access['raw'], $this->idempotencyKey()))->assertCreated();
        $this->postJson(self::API.'/invoices/'.$created->json('data.id').'/issue', [], $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'issuing_unavailable')
            ->assertJsonMissingPath('error.details.reason');

        $this->assertSame(0, FakeInvoiceProvider::$issueCalls);
    }

    public function test_a_definitive_provider_rejection_answers_409_with_an_error_reference_and_allows_a_retry(): void
    {
        $access = $this->serviceAccess(scopes: PrivateApiScope::values());
        $this->actAsTenant($access['tenantId']);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        FakeInvoiceProvider::$issueFailure = InvoiceProviderRejected::because('provider_http_error', 422);
        $payload = $this->apiPayload(['issue' => true, 'lines' => [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 2700, 'vat_rate_code' => 'standard']]]);

        $response = $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'issuing_unavailable')
            ->assertJsonMissingPath('error.details.reason');

        $this->assertMatchesRegularExpression('/^[0-9a-z]{26}$/', (string) $response->json('error.details.error_reference'));
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertNull($invoice->operation_key);

        FakeInvoiceProvider::$issueFailure = null;
        FakeInvoiceProvider::$issueResult = new InvoiceProviderResult(InvoiceStatus::Issued, 'provider-1', 'FAKE-2026-1', issuedAt: CarbonImmutable::now(), invoiceDate: CarbonImmutable::now());

        $this->postJson(self::API.'/invoices/'.$invoice->id.'/issue', [], $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertOk()
            ->assertJsonPath('data.status', 'issued');
    }

    public function test_the_issue_endpoint_requires_a_matching_idempotency_key(): void
    {
        $access = $this->serviceAccess(scopes: PrivateApiScope::values());
        $first = $this->postJson(self::API.'/invoices', $this->apiPayload(), $this->bearer($access['raw'], $this->idempotencyKey()))->assertCreated();
        $second = $this->postJson(self::API.'/invoices', $this->apiPayload(), $this->bearer($access['raw'], $this->idempotencyKey()))->assertCreated();
        $key = $this->idempotencyKey();

        $this->postJson(self::API.'/invoices/'.$first->json('data.id').'/issue', [], $this->bearer($access['raw']))->assertStatus(400);
        $this->postJson(self::API.'/invoices/'.$first->json('data.id').'/issue', [], $this->bearer($access['raw'], $key))->assertStatus(409);
        $this->postJson(self::API.'/invoices/'.$second->json('data.id').'/issue', [], $this->bearer($access['raw'], $key))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'idempotency_conflict');
    }

    public function test_the_per_token_limits_answer_429_only_for_valid_tokens(): void
    {
        config(['invoicing.private_api.limits.per_minute' => 3]);
        RateLimiter::clear('private-api:'.'x');
        $access = $this->serviceAccess();

        for ($call = 0; $call < 3; $call++) {
            $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertOk();
        }

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'rate_limited')
            ->assertHeader('Retry-After');
        $this->getJson(self::API.'/self', ['Authorization' => 'Bearer vdl_bbbbbbbbbbbb.'.str_repeat('D', 43)])->assertNotFound();
    }

    public function test_writes_have_a_tighter_limit(): void
    {
        config(['invoicing.private_api.limits.write_per_minute' => 2]);
        $access = $this->serviceAccess();

        $this->postJson(self::API.'/invoices', $this->apiPayload(), $this->bearer($access['raw'], $this->idempotencyKey()))->assertCreated();
        $this->postJson(self::API.'/invoices', $this->apiPayload(), $this->bearer($access['raw'], $this->idempotencyKey()))->assertCreated();
        $this->postJson(self::API.'/invoices', $this->apiPayload(), $this->bearer($access['raw'], $this->idempotencyKey()))->assertStatus(429);
        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertOk();
    }

    public function test_the_daily_issue_cap_is_enforced_per_grant(): void
    {
        $access = $this->serviceAccess(scopes: PrivateApiScope::values());
        DB::table('invoicing_api_grants')->where('id', $access['grant']->id)->update(['daily_issue_limit' => 1]);
        $this->actAsTenant($access['tenantId']);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $ids = [];

        foreach ([1, 2] as $index) {
            $ids[] = $this->postJson(self::API.'/invoices', $this->apiPayload(['lines' => [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 2700, 'vat_rate_code' => 'standard']]]), $this->bearer($access['raw'], $this->idempotencyKey()))->assertCreated()->json('data.id');
        }

        $this->postJson(self::API.'/invoices/'.$ids[0].'/issue', [], $this->bearer($access['raw'], $this->idempotencyKey()))->assertStatus(202);
        $this->postJson(self::API.'/invoices/'.$ids[1].'/issue', [], $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'rate_limited');
        $this->assertSame(1, FakeInvoiceProvider::$issueCalls);
    }

    public function test_every_authenticated_call_is_logged_without_a_body(): void
    {
        $access = $this->serviceAccess();
        $payload = $this->apiPayload(['buyer_name' => 'Secret Buyer Name']);
        $response = $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $this->idempotencyKey()))->assertCreated();

        $call = DB::table('invoicing_api_calls')->first();

        $this->assertNotNull($call);
        $this->assertSame($access['tenantId'], (int) $call->tenant_id);
        $this->assertSame($access['issued']->token->keyId, $call->key_id);
        $this->assertSame('POST', $call->method);
        $this->assertSame('private-api.invoices.store', $call->route);
        $this->assertSame(201, (int) $call->status);
        $this->assertSame($response->headers->get('X-Request-Id'), $call->request_id);
        $this->assertSame($response->json('data.id'), (int) $call->invoice_id);
        $this->assertStringNotContainsString('Secret Buyer Name', json_encode((array) $call, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($access['raw'], json_encode((array) $call, JSON_THROW_ON_ERROR));
    }

    public function test_the_last_use_of_the_token_is_recorded(): void
    {
        $access = $this->serviceAccess();

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertOk();

        $row = DB::table('invoicing_api_tokens')->where('id', $access['issued']->token->id)->first();
        $this->assertNotNull($row->last_used_at);
        $this->assertSame('127.0.0.1', $row->last_used_ip);
    }

    public function test_the_same_idempotency_key_and_payload_from_two_clients_never_share_an_invoice(): void
    {
        $first = $this->serviceAccess(scopes: PrivateApiScope::values(), clientKey: 'shop-a');
        $second = $this->serviceAccess(scopes: PrivateApiScope::values(), clientKey: 'shop-b', tenantId: $first['tenantId'], user: $first['user'], grantId: $first['grant']->id);
        $key = $this->idempotencyKey();
        $payload = $this->apiPayload(['external_reference' => 'order-shared']);

        $a = $this->postJson(self::API.'/invoices', $payload, $this->bearer($first['raw'], $key))->assertCreated();
        $b = $this->postJson(self::API.'/invoices', $payload, $this->bearer($second['raw'], $key))->assertCreated();

        $this->assertNotSame($a->json('data.id'), $b->json('data.id'));
        $this->assertFalse($b->headers->has('Idempotent-Replayed'));
        $countBefore = Invoice::withoutTenantScope()->count();
        $this->assertSame(2, $countBefore);

        $this->getJson(self::API.'/invoices/'.$a->json('data.id'), $this->bearer($second['raw']))->assertNotFound();
        $this->postJson(self::API.'/invoices/'.$a->json('data.id').'/issue', [], $this->bearer($second['raw'], $this->idempotencyKey()))->assertNotFound();
        $this->postJson(self::API.'/invoices', $payload, $this->bearer($first['raw'], $key))
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.id', $a->json('data.id'));
        $this->assertSame($countBefore, Invoice::withoutTenantScope()->count());
    }

    public function test_a_draft_level_rejection_returns_no_internal_reason(): void
    {
        $access = $this->serviceAccess();
        $payload = $this->apiPayload(['lines' => [['description' => 'Consulting', 'quantity' => '0', 'unit_price' => '1000', 'vat_rate_bp' => 2700, 'vat_rate_code' => 'standard']]]);

        $response = $this->postJson(self::API.'/invoices', $payload, $this->bearer($access['raw'], $this->idempotencyKey()))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonMissingPath('error.details');

        $this->assertStringNotContainsString('invalid_line', (string) $response->getContent());
        $this->assertSame(0, Invoice::withoutTenantScope()->count());
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    private function server(array $headers): array
    {
        $server = ['CONTENT_TYPE' => 'application/json'];

        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return $server;
    }
}
