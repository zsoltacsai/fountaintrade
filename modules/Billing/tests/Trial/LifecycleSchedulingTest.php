<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Trial;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Console\RunLifecycle;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Billing\Trial\TrialClaims;
use FountainTrade\Billing\Trial\TrialStarter;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LifecycleSchedulingTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    private function runsNow(): bool
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(static fn (Event $event): bool => str_contains((string) $event->command, RunLifecycle::NAME));

        $this->assertInstanceOf(Event::class, $event);

        return $event->filtersPass($this->app);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function flags(): iterable
    {
        yield 'subscriptions' => ['billing.subscriptions'];
        yield 'trial' => ['billing.trial'];
        yield 'enforcement' => ['billing.enforcement'];
    }

    #[DataProvider('flags')]
    public function test_the_lifecycle_runner_runs_when_any_billing_flag_is_on(string $flag): void
    {
        $this->assertFalse($this->runsNow());

        $this->enableFeature($flag);

        $this->assertTrue($this->runsNow());
    }

    public function test_a_start_that_lost_the_race_to_itself_does_not_audit_a_denial(): void
    {
        config(['billing.identity_key' => 'test-identity-key']);
        $this->enableFeature('billing.trial');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->createProfile($tenantId, '12345678-2-42', 'owner@example.test');

        $claims = $this->app->make(TrialClaims::class);
        $identities = $claims->identities('12345678-2-42', 'owner@example.test', $owner->email);
        $this->assertTrue($claims->claim($tenantId, $identities, CarbonImmutable::now()));

        $this->assertNull($this->app->make(TrialStarter::class)->start($tenantId, $owner->id));

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'billing.trial.denied')->count());
        $this->assertTrue($claims->heldBy($tenantId, $identities));
    }
}
