<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class AdminInvoicingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['platform.admins' => ['admin@example.com']]);
    }

    public function test_guests_and_regular_users_do_not_find_the_page(): void
    {
        $this->get('/admin/invoicing')->assertNotFound();

        $this->actingAs(User::factory()->create(['email' => 'user@example.com', 'email_verified_at' => now()]))
            ->get('/admin/invoicing')
            ->assertNotFound();
    }

    public function test_an_administrator_without_two_factor_is_sent_to_the_security_page(): void
    {
        $this->actingAs($this->admin(['two_factor_secret' => null, 'two_factor_confirmed_at' => null]))
            ->get('/admin/invoicing')
            ->assertRedirect(route('security.edit'));
    }

    public function test_the_administrator_sees_the_own_invoicer_view(): void
    {
        $this->actingAs($this->admin())
            ->get('/admin/invoicing')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('admin/Invoicing')
                ->where('metrics.tax_reports.pending', 0)
                ->where('metrics.nav.breaker_open', false)
                ->where('tenants', [])
                ->where('outages', [])
                ->where('delivery_tenants', []),
            );
    }

    public function test_the_page_is_linked_from_the_admin_overview(): void
    {
        $this->assertSame('/admin/invoicing', route('admin.invoicing', absolute: false));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function admin(array $attributes = []): User
    {
        return User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
            'two_factor_secret' => encrypt('secret'),
            'two_factor_confirmed_at' => now(),
            ...$attributes,
        ]);
    }
}
