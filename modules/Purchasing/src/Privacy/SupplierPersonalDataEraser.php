<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataEraser;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Models\ReceiptReversal;
use FountainTrade\Purchasing\Models\Supplier;

final readonly class SupplierPersonalDataEraser implements PersonalDataEraser
{
    public const string RETENTION_BASIS = 'accounting_records';

    public function supports(string $subjectType): bool
    {
        return $subjectType === SupplierPersonalDataSource::SUBJECT_TYPE;
    }

    public function priority(): int
    {
        return 100;
    }

    public function erase(PersonalDataSubject $subject): ErasureOutcome
    {
        $supplier = Supplier::query()->whereKey($subject->id)->lockForUpdate()->first();

        if ($supplier === null) {
            return new ErasureOutcome('purchasing_suppliers');
        }

        $receipts = Receipt::query()->where('supplier_id', $supplier->id);
        $retained = (clone $receipts)->count();
        $cleared = (clone $receipts)->where(static function ($query): void {
            $query->whereNotNull('note')->orWhereNotNull('delivery_note_override_reason');
        })->update(['note' => null, 'delivery_note_override_reason' => null])
            + ReceiptReversal::query()
                ->whereIn('receipt_id', Receipt::query()->where('supplier_id', $supplier->id)->select('id'))
                ->whereNotNull('reason')
                ->update(['reason' => null])
            + Order::query()->where('supplier_id', $supplier->id)->update(['note' => null, 'supplier_name' => null, 'close_reason' => null]);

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
        ])->save();

        return new ErasureOutcome(
            'purchasing_suppliers',
            anonymized: 1 + $cleared,
            retained: $retained,
            retentionBasis: $retained > 0 ? self::RETENTION_BASIS : null,
        );
    }
}
