<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Receipts;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Models\OfflineConflict;
use FountainTrade\Pos\Receipts\ReceiptEmailer;
use FountainTrade\Pos\Receipts\ReceiptMail;
use FountainTrade\Pos\Tests\Concerns\InteractsWithOfflineDevices;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ReceiptEmailTest extends TestCase
{
    use InteractsWithOfflineDevices;
    use InteractsWithPosTenants;
    use RefreshDatabase;

    private int $tenantId;

    private int $locationId;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        [$this->tenantId, $this->cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->locationId = $this->createLocation($this->tenantId);
        $this->actAsTenant($this->tenantId);
    }

    public function test_the_online_endpoint_is_not_found_while_the_flag_is_off(): void
    {
        $saleId = $this->createSale();

        $this->actingAs($this->cashier)
            ->postJson(route('pos.sales.receipt-email', ['sale' => $saleId]), ['email' => 'buyer@example.com'])
            ->assertNotFound();

        Mail::assertNothingQueued();
    }

    public function test_a_cashier_queues_the_receipt_for_a_sale_and_it_is_audited_with_a_masked_address(): void
    {
        $this->enableFeature('pos.receipt-email');
        $saleId = $this->createSale();

        $this->actingAs($this->cashier)
            ->postJson(route('pos.sales.receipt-email', ['sale' => $saleId]), ['email' => ' Buyer@Example.com '])
            ->assertStatus(202)
            ->assertJsonPath('queued', true);

        Mail::assertQueued(ReceiptMail::class, function (ReceiptMail $mail) use ($saleId): bool {
            return $mail->hasTo('Buyer@Example.com')
                && str_contains($mail->receiptUrl, '/receipt/')
                && $mail->lines[0]['name'] === 'Manual line'
                && $mail->totals['payable'] !== ''
                && $saleId > 0;
        });

        $audit = DB::table('core_audit_logs')->where('action', 'pos.receipt.emailed')->first();
        $this->assertNotNull($audit);
        $this->assertStringContainsString('B***@Example.com', (string) $audit->context);
        $this->assertStringNotContainsString('Buyer@Example.com', (string) $audit->context);
    }

    public function test_the_page_flow_redirects_with_a_toast_and_validates_the_address(): void
    {
        $this->enableFeature('pos.receipt-email');
        $saleId = $this->createSale();

        $this->actingAs($this->cashier)
            ->from(route('pos.sales.show', ['sale' => $saleId]))
            ->post(route('pos.sales.receipt-email', ['sale' => $saleId]), ['email' => 'not-an-address'])
            ->assertRedirect(route('pos.sales.show', ['sale' => $saleId]))
            ->assertSessionHasErrors('email');

        $this->actingAs($this->cashier)
            ->post(route('pos.sales.receipt-email', ['sale' => $saleId]), ['email' => 'buyer@example.com'])
            ->assertRedirect(route('pos.sales.show', ['sale' => $saleId]));

        Mail::assertQueued(ReceiptMail::class, 1);

        $this->actingAs($this->cashier)->get(route('pos.sales.show', ['sale' => $saleId]))
            ->assertInertia(fn (Assert $page) => $page->where('receiptEmailEnabled', true));
    }

    public function test_the_receipt_of_another_tenant_cannot_be_mailed(): void
    {
        $this->enableFeature('pos.receipt-email');
        $saleId = $this->createSale();

        [$otherTenant, $otherCashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($otherTenant);

        $this->actingAs($otherCashier)
            ->postJson(route('pos.sales.receipt-email', ['sale' => $saleId]), ['email' => 'buyer@example.com'])
            ->assertNotFound();

        Mail::assertNothingQueued();
    }

    public function test_an_offline_sale_with_an_address_queues_the_receipt_once_and_not_on_a_replay(): void
    {
        $this->enableFeature('pos.offline');
        $this->enableFeature('pos.receipt-email');
        [, $token] = $this->pairedDevice($this->tenantId, $this->locationId);

        $payload = $this->offlineSale(1, ['receipt_email' => 'buyer@example.com']);

        $this->apiPost('pos.api.sales.store', $token, $payload)->assertCreated();
        $this->apiPost('pos.api.sales.store', $token, $payload)->assertOk();

        Mail::assertQueued(ReceiptMail::class, 1);
        Mail::assertQueued(ReceiptMail::class, fn (ReceiptMail $mail): bool => $mail->hasTo('buyer@example.com'));
    }

    public function test_an_offline_sale_does_not_mail_while_the_flag_is_off_or_the_address_is_invalid(): void
    {
        $this->enableFeature('pos.offline');
        [, $token] = $this->pairedDevice($this->tenantId, $this->locationId);

        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1, ['receipt_email' => 'buyer@example.com']))->assertCreated();
        Mail::assertNothingQueued();

        $this->enableFeature('pos.receipt-email');
        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(2, ['receipt_email' => 'not-an-address']))->assertStatus(422);
        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(2))->assertCreated();
        Mail::assertNothingQueued();
    }

    public function test_a_conflicting_offline_sale_mails_only_after_acceptance_and_the_address_is_scrubbed(): void
    {
        $this->enableFeature('pos.offline');
        $this->enableFeature('pos.receipt-email');
        [, $token] = $this->pairedDevice($this->tenantId, $this->locationId);
        $manager = $this->addTenantMember($this->tenantId, SystemRole::Manager);

        $conflictId = (int) $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1, [
            'receipt_email' => 'buyer@example.com',
            'device_completed_at' => now()->addHour()->toIso8601String(),
        ]))->assertAccepted()->json('conflict.id');

        Mail::assertNothingQueued();
        $this->assertStringContainsString('buyer@example.com', (string) DB::table('pos_offline_conflicts')->where('id', $conflictId)->value('payload'));

        $this->actingAs($manager)->postJson(route('pos.conflicts.accept', ['conflict' => $conflictId]))->assertOk();

        Mail::assertQueued(ReceiptMail::class, 1);
        $this->assertStringNotContainsString('buyer@example.com', (string) DB::table('pos_offline_conflicts')->where('id', $conflictId)->value('payload'));
        $this->assertSame('accepted', OfflineConflict::query()->findOrFail($conflictId)->status->value);
    }

    public function test_a_rejected_conflict_drops_the_address(): void
    {
        $this->enableFeature('pos.offline');
        $this->enableFeature('pos.receipt-email');
        [, $token] = $this->pairedDevice($this->tenantId, $this->locationId);
        $manager = $this->addTenantMember($this->tenantId, SystemRole::Manager);

        $conflictId = (int) $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1, [
            'receipt_email' => 'buyer@example.com',
            'device_completed_at' => now()->addHour()->toIso8601String(),
        ]))->assertAccepted()->json('conflict.id');

        $this->actingAs($manager)->postJson(route('pos.conflicts.reject', ['conflict' => $conflictId]))->assertOk();

        Mail::assertNothingQueued();
        $this->assertStringNotContainsString('buyer@example.com', (string) DB::table('pos_offline_conflicts')->where('id', $conflictId)->value('payload'));
    }

    public function test_the_catalog_tells_the_terminal_whether_the_receipt_email_is_enabled(): void
    {
        $this->enableFeature('pos.offline');
        [, $token] = $this->pairedDevice($this->tenantId, $this->locationId);

        $this->getJson(route('pos.api.catalog'), ['Authorization' => 'Bearer '.$token])->assertJsonPath('settings.receipt_email', false);

        $this->enableFeature('pos.receipt-email');
        $this->getJson(route('pos.api.catalog'), ['Authorization' => 'Bearer '.$token])->assertJsonPath('settings.receipt_email', true);
    }

    public function test_the_address_mask_keeps_only_the_first_character_and_the_domain(): void
    {
        $this->assertSame('b***@example.com', ReceiptEmailer::mask('buyer@example.com'));
        $this->assertSame('***', ReceiptEmailer::mask('nonsense'));
    }

    private function createSale(): int
    {
        return (int) $this->actingAs($this->cashier)
            ->postJson(route('pos.store'), $this->salePayload($this->locationId))
            ->assertCreated()
            ->json('sale.id');
    }
}
