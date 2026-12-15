<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use Closure;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Pos\Models\Sale;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;

final readonly class SaleSubmissionLedger
{
    public const string TABLE = 'pos_sale_submissions';

    public const string HEADER = 'X-Sale-Key';

    private const int ATTEMPTS = 3;

    public function __construct(
        private DatabaseManager $database,
        private TenantContext $tenantContext,
    ) {}

    /**
     * @param  Closure(): int  $record
     * @return array{sale_id: int, replayed: bool}
     *
     * @throws SaleKeyConflict
     */
    public function run(string $key, string $requestHash, Closure $record, ?string $connection = null): array
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);

        if ($tenantId <= 0) {
            throw MissingTenantContext::forModel(Sale::class);
        }

        $key = strtolower($key);
        $link = $this->database->connection($connection);

        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            try {
                $saleId = $link->transaction(function () use ($link, $tenantId, $key, $requestHash, $record): int {
                    $id = $link->table(self::TABLE)->insertGetId([
                        'tenant_id' => $tenantId,
                        'idempotency_key' => $key,
                        'request_hash' => $requestHash,
                        'sale_id' => null,
                        'created_at' => now(),
                    ]);

                    $saleId = $record();

                    $link->table(self::TABLE)->where('id', $id)->where('tenant_id', $tenantId)->update(['sale_id' => $saleId]);

                    return $saleId;
                });

                return ['sale_id' => $saleId, 'replayed' => false];
            } catch (UniqueConstraintViolationException) {
                $existing = $this->existing($link, $tenantId, $key);

                if ($existing === null) {
                    continue;
                }

                if (! hash_equals($existing['request_hash'], $requestHash)) {
                    throw SaleKeyConflict::differentRequest();
                }

                return ['sale_id' => $existing['sale_id'], 'replayed' => true];
            }
        }

        throw SaleKeyConflict::differentRequest();
    }

    /**
     * @return array{request_hash: string, sale_id: int}|null
     */
    private function existing(ConnectionInterface $link, int $tenantId, string $key): ?array
    {
        $row = $link->table(self::TABLE)
            ->where('tenant_id', $tenantId)
            ->where('idempotency_key', $key)
            ->first(['request_hash', 'sale_id']);

        if ($row === null || $row->sale_id === null) {
            return null;
        }

        return ['request_hash' => (string) $row->request_hash, 'sale_id' => (int) $row->sale_id];
    }
}
