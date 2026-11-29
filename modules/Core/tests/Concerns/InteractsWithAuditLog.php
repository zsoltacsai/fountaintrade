<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Concerns;

use Illuminate\Support\Facades\DB;
use JsonException;

trait InteractsWithAuditLog
{
    /**
     * @return array<string, mixed>
     */
    protected function auditRow(string $action): array
    {
        $row = DB::table('core_audit_logs')->where('action', $action)->orderByDesc('id')->first();

        $this->assertNotNull($row, sprintf('No audit log entry was recorded for [%s].', $action));

        return (array) $row;
    }

    protected function assertNoAuditRow(string $action): void
    {
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', $action)->count());
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    protected function auditContext(array $row): array
    {
        $context = $row['context'] ?? null;

        $this->assertIsString($context);

        $decoded = json_decode($context, true, 64, JSON_THROW_ON_ERROR);

        $this->assertIsArray($decoded);

        return $decoded;
    }
}
