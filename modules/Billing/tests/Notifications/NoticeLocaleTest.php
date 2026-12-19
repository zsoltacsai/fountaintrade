<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Notifications;

use App\Models\User;
use FountainTrade\Billing\Notifications\NoticeSender;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Money\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class NoticeLocaleTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    /**
     * @return array{title: string, body: string}
     */
    private function sentTo(User $owner): array
    {
        $row = DB::table('core_notifications')->where('notifiable_id', $owner->id)->latest('created_at')->firstOrFail();
        $data = json_decode((string) $row->data, true, 512, JSON_THROW_ON_ERROR);

        return ['title' => (string) $data['title'], 'body' => (string) $data['body']];
    }

    private function sendPriceChange(int $tenantId): void
    {
        $plan = $this->app->make(PlanRepository::class)->find('starter');
        $this->assertNotNull($plan);

        $this->app->make(NoticeSender::class)->send($tenantId, 'price_change', [
            'plan' => static fn (string $locale): string => $locale === 'hu' ? $plan->nameHu : $plan->nameEn,
            'old' => static fn (string $locale): string => Money::ofMinor(5990, 'HUF')->format($locale),
            'new' => static fn (string $locale): string => Money::ofMinor(11980, 'HUF')->format($locale),
            'date' => '2027-02-01',
        ]);
    }

    public function test_the_notice_follows_the_locale_of_the_recipient_not_of_the_request(): void
    {
        App::setLocale('en');
        [$tenantId, $hungarian] = $this->tenantWithMember();
        $hungarian->forceFill(['locale' => 'hu'])->save();

        $this->sendPriceChange($tenantId);

        $notice = $this->sentTo($hungarian);
        $this->assertSame('Árváltozás 2027-02-01 naptól', $notice['title']);
        $this->assertStringContainsString('Kezdő', $notice['body']);
        $this->assertStringContainsString('Ft', $notice['body']);
        $this->assertSame('en', App::getLocale());
    }

    public function test_an_english_recipient_gets_english_text_and_amounts(): void
    {
        App::setLocale('hu');
        [$tenantId, $english] = $this->tenantWithMember();
        $english->forceFill(['locale' => 'en'])->save();

        $this->sendPriceChange($tenantId);

        $notice = $this->sentTo($english);
        $this->assertSame('Price change from 2027-02-01', $notice['title']);
        $this->assertStringNotContainsString('Ft', $notice['body']);
        $this->assertSame('hu', App::getLocale());
    }

    public function test_a_recipient_without_a_preference_gets_the_locale_of_the_workspace(): void
    {
        App::setLocale('en');
        [$tenantId, $owner] = $this->tenantWithMember();
        $owner->forceFill(['locale' => null])->save();
        DB::table('tenants')->where('id', $tenantId)->update(['settings' => json_encode(['locale' => 'hu'])]);

        $this->sendPriceChange($tenantId);

        $this->assertSame('Árváltozás 2027-02-01 naptól', $this->sentTo($owner)['title']);
    }
}
