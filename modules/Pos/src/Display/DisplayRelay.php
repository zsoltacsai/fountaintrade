<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Display;

use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Offline\DeviceRegistry;
use Illuminate\Contracts\Cache\Repository;

final readonly class DisplayRelay
{
    public const int CODE_MINUTES = 10;

    public const int STATE_MINUTES = 10;

    public const int TOKEN_HOURS = 12;

    public function __construct(private Repository $cache) {}

    public function issueCode(Device $device): string
    {
        $code = DeviceRegistry::generateCode();

        $this->cache->put($this->codeKey($code), ['tenant' => $device->tenant_id, 'device' => $device->id], now()->addMinutes(self::CODE_MINUTES));

        return $code;
    }

    /**
     * @return array{token: string, tenant: int, device: int}|null
     */
    public function pair(string $code): ?array
    {
        $key = $this->codeKey($code);
        $session = $this->cache->pull($key);

        if (! is_array($session) || ! $this->deviceIsActive((int) $session['tenant'], (int) $session['device'])) {
            return null;
        }

        $token = bin2hex(random_bytes(32));
        $payload = ['tenant' => (int) $session['tenant'], 'device' => (int) $session['device']];

        $this->cache->put($this->tokenKey($token), $payload, now()->addHours(self::TOKEN_HOURS));

        return ['token' => $token, ...$payload];
    }

    /**
     * @return array{tenant: int, device: int}|null
     */
    public function authenticate(string $token): ?array
    {
        if (preg_match('/^[0-9a-f]{64}$/', $token) !== 1) {
            return null;
        }

        $session = $this->cache->get($this->tokenKey($token));

        if (! is_array($session) || ! $this->deviceIsActive((int) $session['tenant'], (int) $session['device'])) {
            return null;
        }

        return ['tenant' => (int) $session['tenant'], 'device' => (int) $session['device']];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public function publish(Device $device, array $state): int
    {
        $counter = $this->versionKey($device->tenant_id, $device->id);

        $this->cache->add($counter, (int) now()->getTimestampMs(), now()->addHours(self::TOKEN_HOURS));

        $version = (int) $this->cache->increment($counter);

        $this->cache->put(
            $this->stateKey($device->tenant_id, $device->id),
            ['version' => $version, 'state' => $state],
            now()->addMinutes(self::STATE_MINUTES),
        );

        return $version;
    }

    /**
     * @return array{tenant: int, device: int}|null
     */
    public function peek(string $code): ?array
    {
        $session = $this->cache->get($this->codeKey($code));

        return is_array($session) ? ['tenant' => (int) $session['tenant'], 'device' => (int) $session['device']] : null;
    }

    /**
     * @return array{version: int, state: array<string, mixed>}|null
     */
    public function read(int $tenantId, int $deviceId): ?array
    {
        $stored = $this->cache->get($this->stateKey($tenantId, $deviceId));

        return is_array($stored) ? ['version' => (int) $stored['version'], 'state' => $stored['state']] : null;
    }

    private function deviceIsActive(int $tenantId, int $deviceId): bool
    {
        $device = Device::withoutTenantScope()->whereKey($deviceId)->where('tenant_id', $tenantId)->first();

        return $device instanceof Device && $device->status() === 'paired';
    }

    private function codeKey(string $code): string
    {
        return 'pos:display:code:'.hash('sha256', strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code)));
    }

    private function tokenKey(string $token): string
    {
        return 'pos:display:token:'.hash('sha256', $token);
    }

    private function versionKey(int $tenantId, int $deviceId): string
    {
        return 'pos:display:version:'.$tenantId.':'.$deviceId;
    }

    private function stateKey(int $tenantId, int $deviceId): string
    {
        return 'pos:display:state:'.$tenantId.':'.$deviceId;
    }
}
