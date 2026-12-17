<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Privacy;

use FountainTrade\Channels\Models\Order;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use Illuminate\Support\Facades\DB;

final readonly class ChannelsTenantData implements TenantDataEraser, TenantPersonalDataSource
{
    public function priority(): int
    {
        return 120;
    }

    public function collectForTenant(int $tenantId): PersonalDataExport
    {
        $records = [];

        Order::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where(static fn ($query) => $query->whereNotNull('buyer')->orWhereNotNull('buyer_note')->orWhereNotNull('reject_reason'))
            ->orderBy('id')
            ->each(function (Order $order) use (&$records): void {
                $records[] = [
                    'id' => $order->id,
                    'connection_id' => $order->connection_id,
                    'number' => $order->number,
                    'buyer' => $order->buyer === null ? null : json_encode($order->buyer, JSON_THROW_ON_ERROR),
                    'buyer_note' => $order->buyer_note,
                    'reject_reason' => $order->reject_reason,
                ];
            });

        return new PersonalDataExport('channels_orders', $records);
    }

    public function eraseTenant(int $tenantId): ErasureOutcome
    {
        $cleared = DB::table('channels_orders')->where('tenant_id', $tenantId)->update(['buyer' => null, 'buyer_note' => null, 'reject_reason' => null, 'approved_by' => null, 'rejected_by' => null, 'buyer_email_hash' => null, 'customer_id' => null]);

        return new ErasureOutcome('channels_orders', anonymized: $cleared);
    }
}
