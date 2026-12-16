<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Concerns;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Offline\DeviceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

trait InteractsWithOfflineDevices
{
    /**
     * @return array{0: Device, 1: string}
     */
    protected function pairedDevice(int $tenantId, int $locationId, string $name = 'Till'): array
    {
        $this->actAsTenant($tenantId);
        $registry = $this->app->make(DeviceRegistry::class);

        [$device, $code] = $registry->register($name, $locationId, $this->addTenantMember($tenantId, SystemRole::Manager)->id);
        $paired = $registry->pair($code);
        $this->assertNotNull($paired);

        return [$paired[0], $paired[1]];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return TestResponse<JsonResponse>
     */
    protected function apiPost(string $routeName, string $token, array $payload): TestResponse
    {
        return $this->postJson(route($routeName), $payload, ['Authorization' => 'Bearer '.$token]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function offlineSale(int $sequence, array $overrides = [], int $deviceNumber = 1): array
    {
        return array_replace([
            'client_uuid' => (string) Str::uuid(),
            'device_sequence' => $sequence,
            'receipt_number' => sprintf('FT-D%02d-%06d', $deviceNumber, $sequence),
            'receipt_token' => bin2hex(random_bytes(32)),
            'device_completed_at' => now()->subMinutes(5)->toIso8601String(),
            'payment_method' => 'card',
            'lines' => [[
                'product_sku' => null,
                'description' => 'Offline item',
                'quantity' => '1',
                'unit_price' => '1000',
                'vat_rate_code' => 'standard',
            ]],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function offlineReturn(int $sequence, string $saleUuid, array $overrides = [], int $deviceNumber = 1): array
    {
        return array_replace([
            'client_uuid' => (string) Str::uuid(),
            'device_sequence' => $sequence,
            'receipt_number' => sprintf('FT-D%02d-%06d', $deviceNumber, $sequence),
            'device_completed_at' => now()->subMinutes(2)->toIso8601String(),
            'sale_client_uuid' => $saleUuid,
            'type' => 'storno',
            'refund_method' => 'card',
            'reason' => 'Changed mind',
        ], $overrides);
    }
}
