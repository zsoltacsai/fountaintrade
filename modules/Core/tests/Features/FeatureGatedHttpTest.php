<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Features;

use App\Models\User;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Features\FeatureValueRepository;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class FeatureGatedHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->defineFeature('core.gated');
        $this->defineFeature('core.other');

        Route::middleware(['web', 'auth', 'feature:core.gated'])->group(function (): void {
            Route::get('/_test/gated', fn (): array => ['ok' => true]);
            Route::post('/_test/gated', fn (): array => ['ok' => true]);
            Route::get('/_test/gated/{user}', fn (User $user): array => ['id' => $user->id]);
        });

        Route::middleware(['web', 'auth', 'feature:core.gated,core.other'])->get('/_test/both', fn (): array => ['ok' => true]);
        Route::middleware(['web', 'feature:core.undefined'])->get('/_test/undefined', fn (): array => ['ok' => true]);
    }

    public function test_a_disabled_flag_answers_404_for_a_guest_instead_of_a_login_redirect(): void
    {
        $this->get('/_test/gated')->assertNotFound();
        $this->getJson('/_test/gated')->assertNotFound();
    }

    public function test_a_disabled_flag_answers_404_for_every_method_and_before_route_binding(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/_test/gated')->assertNotFound();
        $this->actingAs($user)->post('/_test/gated')->assertNotFound();
        $this->actingAs($user)->getJson('/_test/gated/'.$user->id)->assertNotFound();
    }

    public function test_an_enabled_flag_lets_the_request_through(): void
    {
        $user = User::factory()->create();
        $this->enableFeature('core.gated');

        $this->actingAs($user)->getJson('/_test/gated')->assertOk()->assertExactJson(['ok' => true]);
        $this->actingAs($user)->postJson('/_test/gated')->assertOk();
        $this->actingAs($user)->getJson('/_test/gated/'.$user->id)->assertOk()->assertExactJson(['id' => $user->id]);
    }

    public function test_after_the_flag_check_the_usual_authentication_still_applies(): void
    {
        $this->enableFeature('core.gated');

        $this->get('/_test/gated')->assertRedirect('/login');
    }

    public function test_a_user_scoped_flag_opens_the_route_only_for_that_user(): void
    {
        $tester = User::factory()->create();
        $other = User::factory()->create();
        $this->enableFeature('core.gated', FeatureScope::user($tester->id));

        $this->actingAs($tester)->getJson('/_test/gated')->assertOk();
        $this->actingAs($other)->getJson('/_test/gated')->assertNotFound();
        $this->app->make('auth')->forgetGuards();
        $this->getJson('/_test/gated')->assertNotFound();
    }

    public function test_every_listed_flag_must_be_on(): void
    {
        $user = User::factory()->create();
        $this->enableFeature('core.gated');

        $this->actingAs($user)->getJson('/_test/both')->assertNotFound();

        $this->enableFeature('core.other');

        $this->actingAs($user)->getJson('/_test/both')->assertOk();
    }

    public function test_an_undefined_flag_answers_404(): void
    {
        $this->getJson('/_test/undefined')->assertNotFound();
    }

    public function test_the_shared_props_contain_only_the_enabled_flags(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page): Assert => $page->where('features', []));

        $this->enableFeature('core.gated');
        $this->enableFeature('core.other', FeatureScope::user($user->id));
        $this->disableFeature('core.other', FeatureScope::platform());

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page): Assert => $page->where('features', ['core.gated', 'core.other']));

        $other = User::factory()->create();

        $this->actingAs($other)->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page): Assert => $page->where('features', ['core.gated']));
    }

    public function test_a_page_with_a_gated_route_and_shared_props_reads_the_flags_with_at_most_one_query(): void
    {
        $user = User::factory()->create();
        $this->enableFeature('core.gated');
        $this->enableFeature('core.other');
        $this->app->make('cache')->store()->flush();
        $this->app->forgetScopedInstances();

        $queries = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            if (str_contains($query->sql, FeatureValueRepository::TABLE)) {
                $queries++;
            }
        });

        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
        $this->assertSame(1, $queries);

        $queries = 0;
        $this->app->forgetScopedInstances();
        $this->actingAs($user)->getJson('/_test/both')->assertOk();
        $this->assertSame(0, $queries);
    }
}
