<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Display;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Tests\Concerns\InteractsWithOfflineDevices;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DisplayApiTest extends TestCase
{
    use InteractsWithOfflineDevices;
    use InteractsWithPosTenants;
    use RefreshDatabase;

    private int $tenantId;

    private int $locationId;

    private Device $device;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->locationId = $this->createLocation($this->tenantId);
        $this->enableFeature('pos.offline');
        [$this->device, $this->token] = $this->pairedDevice($this->tenantId, $this->locationId);
    }

    public function test_every_display_endpoint_is_not_found_while_the_flag_is_off(): void
    {
        $this->apiPost('pos.api.display.pairing-code', $this->token, [])->assertNotFound();
        $this->putJson(route('pos.api.display.publish'), $this->state(), $this->bearer($this->token))->assertNotFound();

        $this->enableFeature('pos.customer-display');
        $code = (string) $this->apiPost('pos.api.display.pairing-code', $this->token, [])->assertOk()->json('code');
        $this->disableFeature('pos.customer-display');

        $this->postJson(route('pos.api.display.pair'), ['code' => $code])->assertNotFound();
    }

    public function test_a_tablet_pairs_with_the_one_time_code_and_follows_the_published_state(): void
    {
        $this->enableFeature('pos.customer-display');

        $code = (string) $this->apiPost('pos.api.display.pairing-code', $this->token, [])
            ->assertOk()
            ->assertJsonPath('expires_in_minutes', 10)
            ->json('code');
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $code);

        $displayToken = (string) $this->postJson(route('pos.api.display.pair'), ['code' => strtolower($code)])
            ->assertCreated()
            ->json('token');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $displayToken);

        $this->postJson(route('pos.api.display.pair'), ['code' => $code])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_code');

        $this->getJson(route('pos.api.display.state'), $this->bearer($displayToken))->assertNoContent();

        $first = (int) $this->putJson(route('pos.api.display.publish'), $this->state(), $this->bearer($this->token))
            ->assertOk()
            ->json('version');

        $this->getJson(route('pos.api.display.state'), $this->bearer($displayToken))
            ->assertOk()
            ->assertJsonPath('version', $first)
            ->assertJsonPath('state.status', 'cart')
            ->assertJsonPath('state.lines.0.name', 'Coffee')
            ->assertJsonPath('state.totals.payable', '1 000 Ft');

        $this->getJson(route('pos.api.display.state', ['version' => $first]), $this->bearer($displayToken))->assertNoContent();

        $second = (int) $this->putJson(route('pos.api.display.publish'), $this->state(['status' => 'idle', 'lines' => []]), $this->bearer($this->token))
            ->assertOk()
            ->json('version');

        $this->assertGreaterThan($first, $second);
        $this->getJson(route('pos.api.display.state', ['version' => $first]), $this->bearer($displayToken))
            ->assertOk()
            ->assertJsonPath('state.status', 'idle');
    }

    public function test_a_display_needs_a_valid_token_and_a_revoked_device_stops_it(): void
    {
        $this->enableFeature('pos.customer-display');

        $this->getJson(route('pos.api.display.state'))->assertUnauthorized();
        $this->getJson(route('pos.api.display.state'), $this->bearer(str_repeat('a', 64)))->assertUnauthorized();
        $this->getJson(route('pos.api.display.state'), $this->bearer($this->token))->assertUnauthorized();

        $code = (string) $this->apiPost('pos.api.display.pairing-code', $this->token, [])->json('code');
        $displayToken = (string) $this->postJson(route('pos.api.display.pair'), ['code' => $code])->json('token');
        $this->getJson(route('pos.api.display.state'), $this->bearer($displayToken))->assertNoContent();

        $this->device->forceFill(['revoked_at' => now()])->save();

        $this->getJson(route('pos.api.display.state'), $this->bearer($displayToken))->assertUnauthorized();
    }

    public function test_a_display_only_sees_the_state_of_its_own_device_and_tenant(): void
    {
        $this->enableFeature('pos.customer-display');
        [$otherTenant] = $this->tenantWithMember(SystemRole::Manager);
        $otherLocation = $this->createLocation($otherTenant);
        [, $otherToken] = $this->pairedDevice($otherTenant, $otherLocation, 'Other till');

        $code = (string) $this->apiPost('pos.api.display.pairing-code', $this->token, [])->json('code');
        $displayToken = (string) $this->postJson(route('pos.api.display.pair'), ['code' => $code])->json('token');

        $this->putJson(route('pos.api.display.publish'), $this->state(['lines' => [['name' => 'Foreign', 'quantity' => '1', 'total' => '5 Ft']]]), $this->bearer($otherToken))->assertOk();

        $this->getJson(route('pos.api.display.state'), $this->bearer($displayToken))->assertNoContent();

        $this->putJson(route('pos.api.display.publish'), $this->state(), $this->bearer($this->token))->assertOk();
        $this->getJson(route('pos.api.display.state'), $this->bearer($displayToken))
            ->assertOk()
            ->assertJsonPath('state.lines.0.name', 'Coffee');
    }

    public function test_versions_published_in_the_same_millisecond_still_increase(): void
    {
        $this->enableFeature('pos.customer-display');
        $this->freezeTime();

        $versions = [];

        for ($index = 0; $index < 4; $index++) {
            $versions[] = (int) $this->putJson(route('pos.api.display.publish'), $this->state(), $this->bearer($this->token))
                ->assertOk()
                ->json('version');
        }

        $this->assertSame($versions, array_values(array_unique($versions)));
        $sorted = $versions;
        sort($sorted);
        $this->assertSame($sorted, $versions);
    }

    public function test_a_display_code_is_not_consumed_while_the_flag_is_off(): void
    {
        $this->enableFeature('pos.customer-display');
        $code = (string) $this->apiPost('pos.api.display.pairing-code', $this->token, [])->assertOk()->json('code');
        $this->disableFeature('pos.customer-display');

        $this->postJson(route('pos.api.display.pair'), ['code' => $code])->assertNotFound();
        $this->postJson(route('pos.api.display.pair'), ['code' => $code])->assertNotFound();

        $this->enableFeature('pos.customer-display');
        $this->postJson(route('pos.api.display.pair'), ['code' => $code])->assertCreated();
    }

    public function test_the_published_locale_defaults_to_hungarian(): void
    {
        $this->enableFeature('pos.customer-display');
        $displayCode = (string) $this->apiPost('pos.api.display.pairing-code', $this->token, [])->json('code');
        $displayToken = (string) $this->postJson(route('pos.api.display.pair'), ['code' => $displayCode])->json('token');

        $payload = $this->state();
        unset($payload['locale']);
        $this->putJson(route('pos.api.display.publish'), $payload, $this->bearer($this->token))->assertOk();

        $this->getJson(route('pos.api.display.state'), $this->bearer($displayToken))->assertJsonPath('state.locale', 'hu');
        $this->putJson(route('pos.api.display.publish'), $this->state(['locale' => 'de']), $this->bearer($this->token))->assertStatus(422);
    }

    public function test_the_published_state_is_validated(): void
    {
        $this->enableFeature('pos.customer-display');

        $this->putJson(route('pos.api.display.publish'), $this->state(['status' => 'bogus']), $this->bearer($this->token))->assertStatus(422);
        $this->putJson(route('pos.api.display.publish'), $this->state(['receipt_url' => 'javascript:alert(1)']), $this->bearer($this->token))->assertStatus(422);
        $this->putJson(route('pos.api.display.publish'), $this->state(['lines' => array_fill(0, 51, ['name' => 'x', 'quantity' => '1', 'total' => '1'])]), $this->bearer($this->token))->assertStatus(422);
        $this->putJson(route('pos.api.display.publish'), $this->state(['receipt_url' => 'https://example.test/receipt/abc']), $this->bearer($this->token))->assertOk();
        $this->putJson(route('pos.api.display.publish'), $this->state(), [])->assertUnauthorized();
    }

    public function test_the_catalog_tells_the_terminal_whether_the_display_is_enabled(): void
    {
        $this->getJson(route('pos.api.catalog'), $this->bearer($this->token))->assertOk()->assertJsonPath('settings.customer_display', false);

        $this->enableFeature('pos.customer-display');
        $this->getJson(route('pos.api.catalog'), $this->bearer($this->token))->assertOk()->assertJsonPath('settings.customer_display', true);
    }

    public function test_the_display_page_is_served_by_the_terminal_shell(): void
    {
        $this->get('/pos-terminal/display')->assertOk()->assertSee('pos-terminal', false);
    }

    /**
     * @return array{Authorization: string}
     */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function state(array $overrides = []): array
    {
        return array_replace([
            'status' => 'cart',
            'locale' => 'hu',
            'lines' => [['name' => 'Coffee', 'quantity' => '1', 'total' => '1 000 Ft']],
            'totals' => ['payable' => '1 000 Ft', 'rounding' => null, 'received' => null, 'change' => null],
            'receipt_url' => null,
        ], $overrides);
    }
}
