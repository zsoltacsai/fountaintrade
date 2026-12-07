<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Throwable;

final readonly class AuditPersonalDataAccessLog implements PersonalDataAccessLog
{
    public function __construct(
        private AuditLog $audit,
        private AuthFactory $auth,
        private Cache $cache,
        private ConfigRepository $config,
        private TenantContext $tenant,
    ) {}

    public function record(PersonalDataAccess $access): void
    {
        $actorId = $access->actorId ?? $this->actorId();

        if ($this->isRepeat($access, $actorId)) {
            return;
        }

        $this->audit->record(new AuditEntry(
            action: self::ACTION_PREFIX.$access->kind->value,
            tenantId: $access->tenantId,
            actorId: $actorId,
            actorType: $actorId === null ? 'system' : 'user',
            subjectType: $access->subjectType,
            subjectId: $access->subjectId,
            context: [
                'purpose' => $access->purpose,
                'count' => max(0, $access->count),
                'fields' => $access->fields,
                'filtered' => $access->filtered,
            ],
        ));
    }

    private function actorId(): ?int
    {
        $id = $this->auth->guard()->id();

        return is_numeric($id) ? (int) $id : null;
    }

    private function isRepeat(PersonalDataAccess $access, ?int $actorId): bool
    {
        $window = $this->config->get('core_audit.access_dedupe_seconds');
        $seconds = is_numeric($window) ? (int) $window : 0;

        if ($seconds <= 0) {
            return false;
        }

        $key = 'core:privacy-access:'.sha1(implode('|', [
            $actorId ?? 'system',
            $access->tenantId ?? $this->tenant->currentTenantId() ?? 'none',
            $access->kind->value,
            $access->subjectType,
            $access->subjectId ?? '-',
            $access->purpose,
            $access->filtered ? '1' : '0',
        ]));

        try {
            return ! $this->cache->add($key, 1, $seconds);
        } catch (Throwable) {
            return false;
        }
    }
}
