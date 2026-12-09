<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Http\Middleware\LimitHeavyRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class LimitHeavyRequestsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'heavy-requests.store' => 'array',
            'heavy-requests.per_tenant' => 1,
            'heavy-requests.global' => 2,
            'heavy-requests.retry_after_seconds' => 7,
        ]);

        Route::middleware('heavy')->get('/heavy-probe', static function (Request $request): JsonResponse {
            return new JsonResponse(['tenant' => $request->query('tenant')]);
        });

        Route::middleware(['heavy:2,5'])->get('/heavy-probe-wide', static fn (): JsonResponse => new JsonResponse(['ok' => true]));
    }

    public function test_a_request_passes_and_frees_its_slot_afterwards(): void
    {
        $this->getJson('/heavy-probe?tenant=7')->assertOk();
        $this->getJson('/heavy-probe?tenant=7')->assertOk();

        $this->assertTrue(Cache::store('array')->lock('heavy-requests:tenant:ip:127.0.0.1:0', 5)->get());
    }

    public function test_a_second_concurrent_request_of_the_same_tenant_is_refused_with_retry_after(): void
    {
        $held = Cache::store('array')->lock('heavy-requests:tenant:ip:127.0.0.1:0', 60);
        $this->assertTrue($held->get());

        $this->getJson('/heavy-probe')
            ->assertStatus(429)
            ->assertHeader('Retry-After', '7')
            ->assertJsonPath('scope', 'tenant');
    }

    public function test_another_tenant_is_not_affected_by_a_busy_tenant(): void
    {
        $this->assertTrue(Cache::store('array')->lock('heavy-requests:tenant:ip:127.0.0.1:0', 60)->get());

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->getJson('/heavy-probe')->assertOk();
    }

    public function test_the_global_limit_refuses_and_gives_the_tenant_slot_back(): void
    {
        $this->assertTrue(Cache::store('array')->lock('heavy-requests:global:0', 60)->get());
        $this->assertTrue(Cache::store('array')->lock('heavy-requests:global:1', 60)->get());

        $this->getJson('/heavy-probe')->assertStatus(429)->assertJsonPath('scope', 'global');

        $this->assertTrue(Cache::store('array')->lock('heavy-requests:tenant:ip:127.0.0.1:0', 5)->get());
    }

    public function test_the_slot_counts_can_be_set_on_the_route(): void
    {
        $this->assertTrue(Cache::store('array')->lock('heavy-requests:tenant:ip:127.0.0.1:0', 60)->get());

        $this->getJson('/heavy-probe-wide')->assertOk();
    }

    public function test_the_slot_is_released_when_the_handler_throws(): void
    {
        Route::middleware('heavy')->get('/heavy-fails', static function (): never {
            throw new \RuntimeException('boom');
        });

        $this->withoutExceptionHandling();

        try {
            $this->getJson('/heavy-fails');
            $this->fail('The handler should have thrown.');
        } catch (\RuntimeException) {
        }

        $this->assertTrue(Cache::store('array')->lock('heavy-requests:tenant:ip:127.0.0.1:0', 5)->get());
        $this->assertTrue(Cache::store('array')->lock('heavy-requests:global:0', 5)->get());
    }

    public function test_the_tenant_attribute_selects_the_slot_scope(): void
    {
        Route::get('/heavy-tenant', static fn (): JsonResponse => new JsonResponse(['ok' => true]))
            ->middleware([TenantStub::class, 'heavy']);

        $this->assertTrue(Cache::store('array')->lock('heavy-requests:tenant:42:0', 60)->get());

        $this->getJson('/heavy-tenant')->assertStatus(429);
    }
}

final class TenantStub
{
    public function handle(Request $request, \Closure $next): mixed
    {
        $request->attributes->set(LimitHeavyRequests::TENANT_ATTRIBUTE, 42);

        return $next($request);
    }
}
