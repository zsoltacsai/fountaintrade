<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Models\ReceiptReversal;
use FountainTrade\Purchasing\Models\Supplier;

final readonly class SupplierTenantData implements TenantDataEraser, TenantPersonalDataSource
{
    public function priority(): int
    {
        return 100;
    }

    public function collectForTenant(int $tenantId): PersonalDataExport
    {
        $records = [];

        Supplier::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->each(function (Supplier $supplier) use (&$records): void {
                $records[] = [
                    'id' => $supplier->id,
                    'name' => $supplier->name,
                    'email' => $supplier->email,
                    'phone' => $supplier->phone,
                    'tax_number' => $supplier->tax_number,
                    'country_code' => $supplier->country_code,
                    'postal_code' => $supplier->postal_code,
                    'city' => $supplier->city,
                    'address_line' => $supplier->address_line,
                    'notes' => $supplier->notes,
                    'active' => $supplier->active,
                ];
            });

        Receipt::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('note')
            ->orderBy('id')
            ->each(function (Receipt $receipt) use (&$records): void {
                $records[] = [
                    'id' => $receipt->id,
                    'received_at' => $receipt->received_at->toIso8601String(),
                    'note' => $receipt->note,
                ];
            });

        Receipt::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('delivery_note_override_reason')
            ->orderBy('id')
            ->each(function (Receipt $receipt) use (&$records): void {
                $records[] = [
                    'record' => 'receipt_delivery_note_override_reason',
                    'id' => $receipt->id,
                    'received_at' => $receipt->received_at->toIso8601String(),
                    'reason' => $receipt->delivery_note_override_reason,
                ];
            });

        ReceiptReversal::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('reason')
            ->orderBy('id')
            ->each(function (ReceiptReversal $reversal) use (&$records): void {
                $records[] = [
                    'record' => 'receipt_reversal_reason',
                    'id' => $reversal->id,
                    'receipt_id' => $reversal->receipt_id,
                    'reversed_at' => $reversal->reversed_at->toIso8601String(),
                    'reason' => $reversal->reason,
                ];
            });

        Order::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('close_reason')
            ->orderBy('id')
            ->each(function (Order $order) use (&$records): void {
                $records[] = [
                    'record' => 'order_close_reason',
                    'id' => $order->id,
                    'closed_at' => $order->closed_at?->toIso8601String(),
                    'reason' => $order->close_reason,
                ];
            });

        Order::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('note')
            ->orderBy('id')
            ->each(function (Order $order) use (&$records): void {
                $records[] = [
                    'id' => $order->id,
                    'number' => $order->number,
                    'created_at' => $order->created_at->toIso8601String(),
                    'note' => $order->note,
                ];
            });

        return new PersonalDataExport('purchasing_suppliers', $records);
    }

    public function eraseTenant(int $tenantId): ErasureOutcome
    {
        $anonymized = 0;

        Supplier::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->each(function (Supplier $supplier) use (&$anonymized): void {
                $supplier->forceFill([
                    'name' => '[anonymized #'.$supplier->id.']',
                    'tax_number' => null,
                    'tax_number_key' => null,
                    'email' => null,
                    'phone' => null,
                    'country_code' => null,
                    'postal_code' => null,
                    'city' => null,
                    'address_line' => null,
                    'notes' => null,
                    'active' => false,
                ]);

                if ($supplier->isDirty()) {
                    $supplier->saveQuietly();
                    $anonymized++;
                }
            });

        $receipts = Receipt::query()->withoutGlobalScopes()->where('tenant_id', $tenantId);
        $retained = (clone $receipts)->count();
        $cleared = (clone $receipts)->where(static function ($query): void {
            $query->whereNotNull('note')->orWhereNotNull('delivery_note_override_reason');
        })->update(['note' => null, 'delivery_note_override_reason' => null])
            + ReceiptReversal::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->whereNotNull('reason')->update(['reason' => null])
            + Order::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->update(['note' => null, 'supplier_name' => null, 'close_reason' => null]);

        return new ErasureOutcome(
            'purchasing_suppliers',
            anonymized: $anonymized + $cleared,
            retained: $retained,
            retentionBasis: $retained > 0 ? SupplierPersonalDataEraser::RETENTION_BASIS : null,
        );
    }
}
