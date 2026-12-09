<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Offline;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Pos\Models\Device;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;

final readonly class DeviceRegistry
{
    public const int PAIRING_MINUTES = 15;

    public const int SESSION_GAP_SECONDS = 300;

    private const string CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const int CODE_LENGTH = 8;

    private const int NUMBER_ATTEMPTS = 5;

    public function __construct(
        private AuditLog $audit,
        private ConflictEmailScrubber $emails,
    ) {}

    /**
     * @return array{0: Device, 1: string}
     */
    public function register(string $name, int $locationId, ?int $actorId): array
    {
        $code = self::generateCode();

        for ($attempt = 1; ; $attempt++) {
            try {
                $device = DB::connection()->transaction(fn (): Device => Device::query()->create([
                    'location_id' => $locationId,
                    'device_number' => (int) Device::query()->max('device_number') + 1,
                    'name' => $name,
                    'pairing_code_hash' => self::hashCode($code),
                    'pairing_expires_at' => now()->addMinutes(self::PAIRING_MINUTES),
                    'paired_by' => $actorId,
                    'created_by' => $actorId,
                ]));

                break;
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= self::NUMBER_ATTEMPTS) {
                    throw $exception;
                }
            }
        }

        $this->log('pos.device.created', $device, $actorId, ['device_number' => $device->device_number, 'location_id' => $locationId]);

        return [$device, $code];
    }

    public function newPairingCode(Device $device, ?int $actorId): string
    {
        $code = self::generateCode();

        $device->update([
            'pairing_code_hash' => self::hashCode($code),
            'pairing_expires_at' => now()->addMinutes(self::PAIRING_MINUTES),
            'paired_by' => $actorId,
            'revoked_at' => null,
        ]);

        $this->log('pos.device.pairing_code_issued', $device, $actorId, ['device_number' => $device->device_number]);

        return $code;
    }

    public function revoke(Device $device, ?int $actorId): void
    {
        $device->update([
            'token_hash' => null,
            'pairing_code_hash' => null,
            'pairing_expires_at' => null,
            'revoked_at' => now(),
        ]);

        $this->emails->forDevice($device->id);

        $this->log('pos.device.revoked', $device, $actorId, ['device_number' => $device->device_number]);
    }

    public function findByCode(string $code): ?Device
    {
        return Device::withoutTenantScope()
            ->where('pairing_code_hash', self::hashCode($code))
            ->where('pairing_expires_at', '>', now())
            ->first();
    }

    /**
     * @return array{0: Device, 1: string}|null
     */
    public function pair(string $code): ?array
    {
        $hash = self::hashCode($code);

        return DB::connection()->transaction(function () use ($hash): ?array {
            $device = Device::withoutTenantScope()
                ->where('pairing_code_hash', $hash)
                ->where('pairing_expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (! $device instanceof Device) {
                return null;
            }

            $token = bin2hex(random_bytes(32));
            $now = now();

            $device->update([
                'token_hash' => hash('sha256', $token),
                'pairing_code_hash' => null,
                'pairing_expires_at' => null,
                'paired_at' => $now,
                'revoked_at' => null,
                'last_contact_at' => $now,
                'session_started_at' => $now,
                'session_anchor_at' => $now,
            ]);

            $this->log('pos.device.paired', $device, $device->paired_by, ['device_number' => $device->device_number]);

            return [$device, $token];
        });
    }

    public function authenticate(string $token): ?Device
    {
        if (preg_match('/^[0-9a-f]{64}$/', $token) !== 1) {
            return null;
        }

        $device = Device::withoutTenantScope()
            ->where('token_hash', hash('sha256', $token))
            ->first();

        return $device instanceof Device && $device->revoked_at === null ? $device : null;
    }

    public function touch(Device $device): void
    {
        $now = CarbonImmutable::now();
        $last = $device->last_contact_at;

        if ($last === null) {
            $device->forceFill([
                'last_contact_at' => $now,
                'session_started_at' => $now,
                'session_anchor_at' => $now,
            ])->save();

            return;
        }

        if ($last->diffInSeconds($now, false) > self::SESSION_GAP_SECONDS) {
            $device->forceFill([
                'session_anchor_at' => $last,
                'session_started_at' => $now,
            ]);
        }

        $device->forceFill(['last_contact_at' => $now])->save();
    }

    public static function generateCode(): string
    {
        $alphabet = self::CODE_ALPHABET;
        $max = strlen($alphabet) - 1;
        $code = '';

        for ($index = 0; $index < self::CODE_LENGTH; $index++) {
            $code .= $alphabet[random_int(0, $max)];
        }

        return $code;
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $code));
    }

    public static function hashCode(string $code): string
    {
        $key = (string) config('app.key');

        if ($key === '') {
            throw new LogicException('The application key is required to hash pairing codes.');
        }

        return hash_hmac('sha256', self::normalizeCode($code), $key);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(string $action, Device $device, ?int $actorId, array $context): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $device->tenant_id,
            actorId: $actorId,
            subjectType: 'pos_device',
            subjectId: $device->id,
            context: $context,
            occurredAt: now()->toImmutable(),
        ));
    }
}
