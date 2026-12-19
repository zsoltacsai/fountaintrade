<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Receipts;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Pos\Receipts\DocumentKind;
use FountainTrade\Pos\Receipts\ReceiptMail;
use FountainTrade\Pos\Settings\PosSettings;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class DocumentKindTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_the_document_is_a_blokk_until_the_tenant_turns_the_receipt_name_on(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->enableFeature('pos.receipt-email');
        Mail::fake();
        app()->setLocale('hu');

        $this->actingAs($manager)->getJson(route('pos.settings.edit'))
            ->assertOk()
            ->assertJsonPath('use_receipt_name', false);

        $sale = $this->actingAs($manager)->postJson(route('pos.store'), $this->salePayload($locationId))->assertCreated();
        $saleId = (int) $sale->json('sale.id');

        $this->actingAs($manager)
            ->getJson(route('pos.sales.receipt', ['sale' => $saleId]))
            ->assertOk()
            ->assertJsonPath('receipt.document_kind', 'slip');

        $this->actingAs($manager)
            ->postJson(route('pos.sales.receipt-email', ['sale' => $saleId]), ['email' => 'buyer@example.com'])
            ->assertStatus(202);

        Mail::assertQueued(ReceiptMail::class, function (ReceiptMail $mail): bool {
            $html = $mail->render();

            return $mail->documentKind === DocumentKind::Slip
                && str_contains((string) $mail->envelope()->subject, 'számú blokk')
                && str_contains($html, 'Blokk megnyitása')
                && ! str_contains(mb_strtolower($html), 'nyugta');
        });
    }

    public function test_turning_the_receipt_name_on_renames_the_online_page_the_public_page_and_the_email(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->enableFeature('pos.receipt-email');
        Mail::fake();
        app()->setLocale('hu');

        $this->actingAs($manager)
            ->putJson(route('pos.settings.update'), ['use_receipt_name' => true])
            ->assertOk()
            ->assertJsonPath('use_receipt_name', true);

        $this->assertSame(DocumentKind::Receipt, $this->app->make(PosSettings::class)->documentKind());

        $sale = $this->actingAs($manager)->postJson(route('pos.store'), $this->salePayload($locationId))->assertCreated();
        $saleId = (int) $sale->json('sale.id');
        $token = (string) $sale->json('receipt.token');

        $this->actingAs($manager)
            ->get(route('pos.sales.receipt', ['sale' => $saleId]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('pos/Receipt')
                ->where('documentKind', 'receipt')
                ->where('receipt.document_kind', 'receipt'));

        $this->actingAs($manager)
            ->get(route('pos.sales.show', ['sale' => $saleId]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('documentKind', 'receipt'));

        $this->actingAs($manager)
            ->get(route('pos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('documentKind', 'receipt'));

        $this->actingAs($manager)
            ->postJson(route('pos.sales.receipt-email', ['sale' => $saleId]), ['email' => 'buyer@example.com'])
            ->assertStatus(202);

        Mail::assertQueued(ReceiptMail::class, function (ReceiptMail $mail): bool {
            $html = $mail->render();

            return $mail->documentKind === DocumentKind::Receipt
                && str_contains((string) $mail->envelope()->subject, 'számú nyugta')
                && str_contains($html, 'Nyugta megnyitása')
                && ! str_contains(mb_strtolower($html), 'blokk');
        });

        $this->app->make(ManagesTenantContext::class)->clear();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->getJson(route('pos.receipt.public', ['token' => $token]))
            ->assertOk()
            ->assertJsonPath('receipt.document_kind', 'receipt');
    }

    public function test_the_receipt_name_is_isolated_between_tenants(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $locationB = $this->createLocation($tenantB);

        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)->putJson(route('pos.settings.update'), ['use_receipt_name' => true])->assertOk();

        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->getJson(route('pos.settings.edit'))
            ->assertOk()
            ->assertJsonPath('use_receipt_name', false);

        $sale = $this->actingAs($managerB)->postJson(route('pos.store'), $this->salePayload($locationB))->assertCreated();
        $token = (string) $sale->json('receipt.token');

        $this->app->make(ManagesTenantContext::class)->clear();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->getJson(route('pos.receipt.public', ['token' => $token]))
            ->assertOk()
            ->assertJsonPath('receipt.document_kind', 'slip');

        $this->assertSame(
            1,
            DB::table('pos_settings')->where('key', PosSettings::USE_RECEIPT_NAME)->where('tenant_id', $tenantA)->count(),
        );
        $this->assertSame(
            0,
            DB::table('pos_settings')->where('key', PosSettings::USE_RECEIPT_NAME)->where('tenant_id', $tenantB)->count(),
        );
    }

    public function test_only_a_user_with_the_settings_permission_can_change_the_receipt_name(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)
            ->putJson(route('pos.settings.update'), ['use_receipt_name' => true])
            ->assertForbidden();

        $this->assertSame(0, DB::table('pos_settings')->where('key', PosSettings::USE_RECEIPT_NAME)->count());
    }

    public function test_the_change_is_audited_and_an_invalid_value_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->putJson(route('pos.settings.update'), ['use_receipt_name' => 'maybe'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('use_receipt_name');

        $this->actingAs($manager)->putJson(route('pos.settings.update'), ['use_receipt_name' => true])->assertOk();
        $this->actingAs($manager)->putJson(route('pos.settings.update'), ['use_receipt_name' => true])->assertOk();

        $this->assertSame(
            1,
            DB::table('core_audit_logs')->where('action', 'pos.settings.updated')->where('tenant_id', $tenantId)->count(),
        );
    }
}
