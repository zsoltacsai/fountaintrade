<?php

declare(strict_types=1);

namespace Tests\Feature\Deploy;

use App\Console\Commands\SmokeTest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SmokeTestCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_it_passes_when_every_page_and_the_database_answer(): void
    {
        Http::fake(['http://web-green/*' => Http::response('ok', 200)]);

        $this->artisan('ft:smoke', ['--url' => 'http://web-green/'])
            ->expectsOutput('ok   health-live')
            ->expectsOutput('ok   health-ready')
            ->expectsOutput('ok   home')
            ->expectsOutput('ok   login')
            ->expectsOutput('ok   database-write-read')
            ->assertSuccessful();

        Http::assertSentCount(count(SmokeTest::PAGES));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://web-green/health/ready');
        $this->assertFalse(DB::table(SmokeTest::PROBE_TABLE)->where('key', 'like', 'ft-smoke:%')->exists());
    }

    public function test_it_fails_when_a_page_does_not_answer_with_200(): void
    {
        Http::fake([
            'http://web-green/login' => Http::response('error', 500),
            'http://web-green/*' => Http::response('ok', 200),
        ]);

        $this->artisan('ft:smoke', ['--url' => 'http://web-green'])
            ->expectsOutput('FAIL login')
            ->assertFailed();
    }

    public function test_a_redirect_is_not_a_pass(): void
    {
        Http::fake([
            'http://web-green/' => Http::response('', 302, ['Location' => 'http://web-green/login']),
            'http://web-green/*' => Http::response('ok', 200),
        ]);

        $this->artisan('ft:smoke', ['--url' => 'http://web-green'])
            ->expectsOutput('FAIL home')
            ->assertFailed();
    }

    public function test_it_fails_when_the_web_server_is_unreachable(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        $this->artisan('ft:smoke', ['--url' => 'http://web-green'])
            ->expectsOutput('FAIL health-live')
            ->expectsOutput('ok   database-write-read')
            ->assertFailed();
    }
}
