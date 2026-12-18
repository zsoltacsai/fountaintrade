<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Prices;

use App\Models\User;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\PublicPriceCatalog;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Guarantee\PriceLockManager;
use FountainTrade\Billing\Guarantee\TenantPriceQuoter;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Billing\Models\PriceLock;
use FountainTrade\Billing\Prices\InvalidPriceVersion;
use FountainTrade\Billing\Prices\PriceList;
use FountainTrade\Billing\Prices\PriceMatrix;
use FountainTrade\Billing\Prices\PriceVersionActivator;
use FountainTrade\Billing\Prices\PriceVersionCreator;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class PriceVersionActivationTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableBilling();
        $this->enableFeature('billing.price-activation');
        $this->seedPrices();
        $this->admin = $this->platformAdmin();
    }

    private function createDraft(string $monthly = '4990', string $yearly = '49900'): int
    {
        $matrix = $this->app->make(PriceMatrix::class)->activeMajorAmounts();
        $matrix['plan:starter']['HUF']['monthly'] = $monthly;
        $matrix['plan:starter']['HUF']['yearly'] = $yearly;

        return $this->app->make(PriceVersionCreator::class)->createDraft($matrix, $this->admin->id, 'Test draft');
    }

    private function starterTotal(): int
    {
        return $this->app->make(PublicPriceCatalog::class)->quote('starter', [], 'HUF', BillingCycle::Monthly)->total->minorAmount();
    }

    private function draftVersion(): int
    {
        return (int) Price::query()->where('status', Price::STATUS_DRAFT)->max('price_version');
    }

    private function activeVersion(): ?int
    {
        return $this->app->make(PriceList::class)->activeVersion();
    }

    public function test_the_actions_are_a_404_while_the_activation_flag_is_off(): void
    {
        $version = $this->createDraft();
        $this->disableFeature('billing.price-activation');

        $this->actingAs($this->admin)->post('/admin/billing/prices/'.$version.'/activate', ['reason' => 'Go'])->assertNotFound();
        $this->actingAs($this->admin)->post('/admin/billing/prices/'.$version.'/discard', ['reason' => 'No'])->assertNotFound();
        $this->assertSame(1, $this->activeVersion());
        $this->assertSame(Price::STATUS_DRAFT, Price::query()->where('price_version', $version)->value('status'));
    }

    public function test_the_service_refuses_to_run_while_the_activation_flag_is_off(): void
    {
        $version = $this->createDraft();
        $this->disableFeature('billing.price-activation');

        try {
            $this->app->make(PriceVersionActivator::class)->activate($version, $this->admin->id, 'Go');
            $this->fail('The activation must be refused while the flag is off.');
        } catch (InvalidPriceVersion $exception) {
            $this->assertSame(InvalidPriceVersion::DISABLED, $exception->reason);
        }

        $this->assertSame(1, $this->activeVersion());
    }

    public function test_only_a_platform_admin_with_two_factor_can_activate_or_discard(): void
    {
        $version = $this->createDraft();
        $plain = User::factory()->create();

        $this->actingAs($plain)->post('/admin/billing/prices/'.$version.'/activate', ['reason' => 'Go'])->assertForbidden();
        $this->actingAs($plain)->post('/admin/billing/prices/'.$version.'/discard', ['reason' => 'No'])->assertForbidden();

        [, $owner] = $this->tenantWithMember(SystemRole::Owner);
        $this->actingAs($owner)->post('/admin/billing/prices/'.$version.'/activate', ['reason' => 'Go'])->assertForbidden();

        $this->admin->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        $this->actingAs($this->admin)->post('/admin/billing/prices/'.$version.'/activate', ['reason' => 'Go'])->assertRedirect();

        $this->assertSame(1, $this->activeVersion());
        $this->assertSame(Price::STATUS_DRAFT, Price::query()->where('price_version', $version)->value('status'));
    }

    public function test_activation_swaps_the_live_version_stamps_it_and_is_audited(): void
    {
        $version = $this->createDraft();
        $this->assertSame(5990, $this->starterTotal());

        $this->actingAs($this->admin)
            ->post('/admin/billing/prices/'.$version.'/activate', ['reason' => 'Autumn go-live'])
            ->assertRedirect()
            ->assertSessionHas('status', 'billing-price-version-activated')
            ->assertSessionHasNoErrors();

        $this->assertSame($version, $this->activeVersion());
        $this->assertSame(4990, $this->starterTotal());
        $this->assertSame($version, $this->app->make(PublicPriceCatalog::class)->quote('starter', [], 'HUF', BillingCycle::Monthly)->priceVersion);
        $this->assertSame(104, Price::query()->where('price_version', $version)->where('status', Price::STATUS_ACTIVE)->whereNotNull('valid_from')->whereNull('valid_until')->count());
        $this->assertSame(104, Price::query()->where('price_version', 1)->where('status', Price::STATUS_RETIRED)->whereNotNull('valid_until')->count());
        $this->assertSame(0, Price::query()->where('status', Price::STATUS_DRAFT)->count());

        $audit = DB::table('core_audit_logs')->where('action', 'billing.price_version.activated')->sole();
        $this->assertNull($audit->tenant_id);
        $this->assertSame($this->admin->id, (int) $audit->actor_id);
        $context = json_decode((string) $audit->context, true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame($version, $context['price_version']);
        $this->assertSame(1, $context['previous_version']);
        $this->assertSame(2, $context['changed_rows']);
        $this->assertSame(0, $context['added_rows']);
        $this->assertSame('Autumn go-live', $context['reason']);
    }

    public function test_a_reason_is_required(): void
    {
        $version = $this->createDraft();

        $this->actingAs($this->admin)->post('/admin/billing/prices/'.$version.'/activate', [])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post('/admin/billing/prices/'.$version.'/discard', ['reason' => 'x'])->assertSessionHasErrors('reason');

        $this->assertSame(1, $this->activeVersion());
        $this->assertSame(Price::STATUS_DRAFT, Price::query()->where('price_version', $version)->value('status'));
    }

    public function test_an_active_version_cannot_be_activated_again_and_an_unknown_one_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/billing/prices/1/activate', ['reason' => 'Again'])
            ->assertSessionHasErrors(['version' => __('billing::prices.errors.version.not_draft')]);

        $this->actingAs($this->admin)
            ->post('/admin/billing/prices/99/activate', ['reason' => 'Ghost'])
            ->assertSessionHasErrors(['version' => __('billing::prices.errors.version.not_found')]);

        $version = $this->createDraft();
        $this->actingAs($this->admin)->post('/admin/billing/prices/'.$version.'/activate', ['reason' => 'First'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)
            ->post('/admin/billing/prices/'.$version.'/activate', ['reason' => 'Second'])
            ->assertSessionHasErrors(['version' => __('billing::prices.errors.version.not_draft')]);

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'billing.price_version.activated')->count());
        $this->assertSame($version, $this->activeVersion());
    }

    public function test_a_draft_that_is_not_newer_than_the_active_version_is_rejected(): void
    {
        $older = $this->createDraft('4990', '49900');
        $newer = $this->createDraft('4690', '46900');

        $this->actingAs($this->admin)->post('/admin/billing/prices/'.$newer.'/activate', ['reason' => 'Newer'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)
            ->post('/admin/billing/prices/'.$older.'/activate', ['reason' => 'Older'])
            ->assertSessionHasErrors(['version' => __('billing::prices.errors.version.not_newer')]);

        $this->assertSame($newer, $this->activeVersion());
        $this->assertSame(Price::STATUS_DRAFT, Price::query()->where('price_version', $older)->value('status'));
        $this->assertSame(4690, $this->starterTotal());
    }

    public function test_a_draft_that_misses_a_live_price_cannot_be_activated(): void
    {
        $version = $this->createDraft();
        Price::query()->where('price_version', $version)->where('item_slug', 'starter')->where('currency', 'HUF')->where('cycle', 'monthly')->delete();

        $this->actingAs($this->admin)
            ->post('/admin/billing/prices/'.$version.'/activate', ['reason' => 'Incomplete'])
            ->assertSessionHasErrors(['version' => __('billing::prices.errors.version.incomplete')]);

        $this->assertSame(1, $this->activeVersion());
        $this->assertSame(5990, $this->starterTotal());
        $this->assertSame(0, Price::query()->where('price_version', 1)->where('status', '!=', Price::STATUS_ACTIVE)->count());
    }

    public function test_a_price_lock_keeps_the_locked_version_after_the_activation(): void
    {
        $this->enableFeature('billing.price-guarantee');
        [$lockedTenant] = $this->tenantWithMember(SystemRole::Owner, 'Locked Store');
        [$otherTenant] = $this->tenantWithMember(SystemRole::Owner, 'Other Store');
        $this->createSubscription($lockedTenant, SubscriptionStatus::Active, BillingMode::Paid, 'starter');
        $this->createSubscription($otherTenant, SubscriptionStatus::Active, BillingMode::Paid, 'starter');
        $this->app->make(PriceLockManager::class)->grant($lockedTenant, 'HUF', PriceLock::ADMIN, null, 'Test');

        $version = $this->createDraft();
        $this->actingAs($this->admin)->post('/admin/billing/prices/'.$version.'/activate', ['reason' => 'Go'])->assertSessionHasNoErrors();

        $quoter = $this->app->make(TenantPriceQuoter::class);
        $locked = $quoter->quote($lockedTenant, 'starter', [], 'HUF', BillingCycle::Monthly);
        $other = $quoter->quote($otherTenant, 'starter', [], 'HUF', BillingCycle::Monthly);

        $this->assertSame(1, $locked->priceVersion);
        $this->assertSame(5990, $locked->total->minorAmount());
        $this->assertSame($version, $other->priceVersion);
        $this->assertSame(4990, $other->total->minorAmount());
    }

    public function test_a_draft_can_be_discarded_without_touching_the_live_prices(): void
    {
        $version = $this->createDraft();

        $this->actingAs($this->admin)
            ->post('/admin/billing/prices/'.$version.'/discard', ['reason' => 'Wrong numbers'])
            ->assertRedirect()
            ->assertSessionHas('status', 'billing-price-version-discarded')
            ->assertSessionHasNoErrors();

        $this->assertSame(104, Price::query()->where('price_version', $version)->where('status', Price::STATUS_DISCARDED)->count());
        $this->assertSame(1, $this->activeVersion());
        $this->assertSame(5990, $this->starterTotal());

        $audit = DB::table('core_audit_logs')->where('action', 'billing.price_version.discarded')->sole();
        $context = json_decode((string) $audit->context, true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame($version, $context['price_version']);
        $this->assertSame('Wrong numbers', $context['reason']);

        $this->actingAs($this->admin)
            ->post('/admin/billing/prices/'.$version.'/activate', ['reason' => 'Late'])
            ->assertSessionHasErrors(['version' => __('billing::prices.errors.version.not_draft')]);
        $this->assertSame(1, $this->activeVersion());
    }

    public function test_only_a_draft_can_be_discarded(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/billing/prices/1/discard', ['reason' => 'Oops'])
            ->assertSessionHasErrors(['version' => __('billing::prices.errors.version.not_draft')]);

        $this->actingAs($this->admin)
            ->post('/admin/billing/prices/99/discard', ['reason' => 'Ghost'])
            ->assertSessionHasErrors(['version' => __('billing::prices.errors.version.not_found')]);

        $this->assertSame(1, $this->activeVersion());
        $this->assertSame(104, Price::query()->where('price_version', 1)->where('status', Price::STATUS_ACTIVE)->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'billing.price_version.discarded')->count());
    }

    public function test_the_index_lists_the_changes_of_a_draft_and_the_activation_state(): void
    {
        $version = $this->createDraft();

        $this->actingAs($this->admin)
            ->get('/admin/billing/prices')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('admin/billing/Prices')
                ->where('activation_enabled', true)
                ->has('drafts', 1)
                ->where('drafts.0.version', $version)
                ->where('drafts.0.rows', 104)
                ->where('drafts.0.added', 0)
                ->where('drafts.0.missing', 0)
                ->where('drafts.0.activatable', true)
                ->has('drafts.0.changed', 2)
                ->where('drafts.0.changed.0.key', 'plan:starter')
                ->where('drafts.0.changed.0.currency', 'HUF')
                ->where('drafts.0.changed.0.from', '5990')
                ->where('drafts.0.changed.0.to', '4990'));

        $this->disableFeature('billing.price-activation');
        $this->actingAs($this->admin)
            ->get('/admin/billing/prices')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('activation_enabled', false)->has('drafts', 1));
    }
}
