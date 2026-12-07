<?php

declare(strict_types=1);

namespace FountainTrade\Core\Legal;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Legal\DataProcessingAgreement;
use FountainTrade\Core\Contracts\Legal\DpaAcceptance;
use FountainTrade\Core\Contracts\Legal\DpaAcceptances;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Request;
use LogicException;
use stdClass;

final readonly class DatabaseDpaAcceptances implements DpaAcceptances
{
    private const string TABLE = 'core_dpa_acceptances';

    public function __construct(
        private DatabaseManager $database,
        private DataProcessingAgreement $agreement,
        private PrivacyRegimes $regimes,
        private ConfigRepository $config,
        private AuditLog $audit,
    ) {}

    public function currentVersion(): string
    {
        $version = $this->config->get('legal.documents.dpa.version');

        return is_string($version) && $version !== '' ? $version : (string) $this->config->get('legal.version', '');
    }

    public function accept(int $tenantId, ?int $userId, string $locale, string $source): DpaAcceptance
    {
        $existing = $this->forVersion($tenantId, $this->currentVersion());

        if ($existing !== null) {
            return $existing;
        }

        $document = $this->agreement->forTenant($tenantId, $locale)
            ?? throw new LogicException('The data processing agreement text is not available.');

        $now = CarbonImmutable::now();
        $regime = $this->regimes->forTenant($tenantId);

        $inserted = $this->database->connection()->table(self::TABLE)->insertOrIgnore([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'version' => $document->version,
            'regime' => $regime->key->value,
            'annex' => $regime->dpaAnnex,
            'locale' => $locale,
            'document_hash' => $document->hash,
            'source' => $source,
            'ip_hash' => $this->ipHash(),
            'user_agent' => $this->userAgent(),
            'accepted_at' => $now->format('Y-m-d H:i:s'),
        ]);

        $acceptance = $this->forVersion($tenantId, $document->version)
            ?? throw new LogicException('The data processing agreement acceptance was not stored.');

        if ($inserted > 0) {
            $this->audit->record(new AuditEntry(
                action: 'tenant.dpa.accepted',
                tenantId: $tenantId,
                actorId: $userId,
                actorType: $userId === null ? 'system' : 'user',
                subjectType: 'dpa_acceptance',
                subjectId: $acceptance->id,
                context: ['version' => $acceptance->version, 'regime' => $acceptance->regime, 'annex' => $acceptance->annex, 'source' => $source],
                occurredAt: $now,
            ));
        }

        return $acceptance;
    }

    public function current(int $tenantId): ?DpaAcceptance
    {
        return $this->forVersion($tenantId, $this->currentVersion());
    }

    public function isCurrent(int $tenantId): bool
    {
        return $this->current($tenantId) !== null;
    }

    public function history(int $tenantId): array
    {
        return $this->database->connection()->table(self::TABLE)
            ->where('tenant_id', $tenantId)
            ->orderByDesc('accepted_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (stdClass $row): DpaAcceptance => $this->hydrate($row))
            ->values()
            ->all();
    }

    private function forVersion(int $tenantId, string $version): ?DpaAcceptance
    {
        $row = $this->database->connection()->table(self::TABLE)
            ->where('tenant_id', $tenantId)
            ->where('version', $version)
            ->first();

        return $row instanceof stdClass ? $this->hydrate($row) : null;
    }

    private function hydrate(stdClass $row): DpaAcceptance
    {
        return new DpaAcceptance(
            id: (int) $row->id,
            tenantId: (int) $row->tenant_id,
            userId: $row->user_id === null ? null : (int) $row->user_id,
            version: (string) $row->version,
            regime: (string) $row->regime,
            annex: (string) $row->annex,
            locale: (string) $row->locale,
            documentHash: (string) $row->document_hash,
            source: (string) $row->source,
            acceptedAt: CarbonImmutable::parse((string) $row->accepted_at),
        );
    }

    private function ipHash(): ?string
    {
        $ip = $this->request()?->ip();

        return $ip === null || $ip === '' ? null : hash_hmac('sha256', $ip, (string) $this->config->get('app.key'));
    }

    private function userAgent(): ?string
    {
        $userAgent = $this->request()?->userAgent();

        return $userAgent === null || $userAgent === '' ? null : mb_substr($userAgent, 0, 255);
    }

    private function request(): ?Request
    {
        return app()->bound('request') ? request() : null;
    }
}
