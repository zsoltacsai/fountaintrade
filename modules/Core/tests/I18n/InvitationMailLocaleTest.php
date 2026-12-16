<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\I18n;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Database\Seeders\CountryVatSeeder;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class InvitationMailLocaleTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.invitations');
        $this->seed(CountryVatSeeder::class);
    }

    public function test_new_invitee_gets_the_tenant_locale_even_from_an_english_inviter(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Acme Bolt', 'country_code' => 'HU', 'currency_code' => 'HUF']);
        $this->grantPlan($tenant);
        $inviter = $this->createMember($tenant, 'en');

        $this->invite($tenant, $inviter, 'new.colleague@example.test');

        $this->assertSame('en', App::getLocale());

        $email = $this->lastSentEmail();
        $this->assertSame('Meghívást kaptál a(z) Acme Bolt munkaterületre', $email->getSubject());
        $this->assertStringContainsString('Pénztáros szerepkörrel', (string) $email->getHtmlBody());
        $this->assertStringContainsString('<html lang="hu">', (string) $email->getHtmlBody());
    }

    public function test_tenant_language_setting_overrides_the_country_default(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Acme Bolt', 'country_code' => 'HU', 'currency_code' => 'HUF', 'settings' => ['locale' => 'en']]);
        $this->grantPlan($tenant);
        $inviter = $this->createMember($tenant, 'hu');

        $this->invite($tenant, $inviter, 'new.colleague@example.test');

        $email = $this->lastSentEmail();
        $this->assertSame('You have been invited to join Acme Bolt', $email->getSubject());
        $this->assertStringContainsString('the Cashier role', (string) $email->getHtmlBody());
    }

    public function test_existing_account_gets_its_own_locale(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Acme Bolt', 'country_code' => 'HU', 'currency_code' => 'HUF', 'settings' => ['locale' => 'en']]);
        $this->grantPlan($tenant);
        $inviter = $this->createMember($tenant, 'en');
        User::factory()->create(['email' => 'existing@example.test', 'locale' => 'hu']);

        $this->invite($tenant, $inviter, 'existing@example.test');

        $this->assertSame('Meghívást kaptál a(z) Acme Bolt munkaterületre', $this->lastSentEmail()->getSubject());
    }

    public function test_inviter_locale_is_used_when_the_tenant_locale_is_not_supported(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Bucharest Shop', 'country_code' => 'RO', 'currency_code' => 'RON']);
        $this->grantPlan($tenant);
        $inviter = $this->createMember($tenant, 'hu');

        $this->invite($tenant, $inviter, 'new.colleague@example.test');

        $this->assertSame('Meghívást kaptál a(z) Bucharest Shop munkaterületre', $this->lastSentEmail()->getSubject());
    }

    private function invite(Tenant $tenant, User $inviter, string $email): void
    {
        $this->app->make(ManagesTenantContext::class)->set($tenant->id);

        $this->actingAs($inviter)
            ->withHeaders(['Accept-Language' => 'en-US,en;q=0.9'])
            ->postJson(route('core.invitations.store'), ['email' => $email, 'role' => 'cashier'])
            ->assertCreated();
    }

    private function createMember(Tenant $tenant, string $locale): User
    {
        return $this->memberWithRole($tenant, SystemRole::Owner, ['locale' => $locale]);
    }

    private function lastSentEmail(): Email
    {
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        $sent = $transport->messages()->last();
        $this->assertInstanceOf(SentMessage::class, $sent);

        $email = $sent->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);

        return $email;
    }
}
