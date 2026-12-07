<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\ConsentCategory;
use FountainTrade\Core\Contracts\Privacy\ConsentChoice;
use FountainTrade\Core\Contracts\Privacy\ConsentLog;
use FountainTrade\Core\Contracts\Privacy\ConsentRecord;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use JsonException;

final readonly class DatabaseConsentLog implements ConsentLog
{
    public function __construct(
        private DatabaseManager $database,
        private TenantContext $tenants,
        private AuthFactory $auth,
    ) {}

    /**
     * @throws JsonException
     */
    public function record(ConsentChoice $choice): void
    {
        $this->database->connection()->table('core_consent_logs')->insert([
            'tenant_id' => $this->tenantId(),
            'user_id' => $this->userId(),
            'visitor_id' => $choice->visitorId,
            'categories' => json_encode($this->normalize($choice->categories), JSON_THROW_ON_ERROR),
            'policy_version' => $choice->policyVersion,
            'source' => $choice->source,
            'gpc' => $choice->globalPrivacyControl,
            'ip_hash' => $this->ipHash(),
            'user_agent' => $this->userAgent(),
            'created_at' => now(),
        ]);
    }

    /**
     * @return list<ConsentRecord>
     */
    public function history(?string $visitorId, ?int $userId, int $limit = 50): array
    {
        if ($visitorId === null && $userId === null) {
            return [];
        }

        $rows = $this->database->connection()->table('core_consent_logs')
            ->where(static function (Builder $query) use ($visitorId, $userId): void {
                if ($visitorId !== null) {
                    $query->orWhere('visitor_id', $visitorId);
                }

                if ($userId !== null) {
                    $query->orWhere('user_id', $userId);
                }
            })
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 200)))
            ->get();

        $records = [];

        foreach ($rows as $row) {
            $categories = json_decode((string) $row->categories, true);

            $records[] = new ConsentRecord(
                id: (int) $row->id,
                categories: $this->normalize(is_array($categories) ? $categories : []),
                policyVersion: (string) $row->policy_version,
                source: (string) $row->source,
                globalPrivacyControl: (bool) $row->gpc,
                recordedAt: CarbonImmutable::parse((string) $row->created_at),
            );
        }

        return $records;
    }

    /**
     * @param  array<string, bool>  $categories
     * @return array<string, bool>
     */
    private function normalize(array $categories): array
    {
        $normalized = [];

        foreach (ConsentCategory::cases() as $category) {
            $normalized[$category->value] = $category === ConsentCategory::Necessary
                || (bool) ($categories[$category->value] ?? false);
        }

        return $normalized;
    }

    private function tenantId(): ?int
    {
        $tenantId = $this->tenants->currentTenantId();

        return $tenantId !== null && ctype_digit($tenantId) ? (int) $tenantId : null;
    }

    private function userId(): ?int
    {
        $id = $this->auth->guard()->id();

        return is_numeric($id) ? (int) $id : null;
    }

    private function ipHash(): ?string
    {
        $request = $this->request();
        $ip = $request?->ip();

        if ($ip === null || $ip === '') {
            return null;
        }

        return hash_hmac('sha256', $ip, (string) config('app.key'));
    }

    private function userAgent(): ?string
    {
        $userAgent = $this->request()?->userAgent();

        return $userAgent === null || $userAgent === '' ? null : mb_substr($userAgent, 0, 255);
    }

    private function request(): ?Request
    {
        if (! app()->bound('request')) {
            return null;
        }

        return request();
    }
}
