<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Privacy;

use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSource;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Purchasing\Models\Order;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Models\Supplier;

final readonly class SupplierPersonalDataSource implements PersonalDataSource
{
    public const string SUBJECT_TYPE = 'supplier';

    public function supports(string $subjectType): bool
    {
        return $subjectType === self::SUBJECT_TYPE;
    }

    public function exists(PersonalDataSubject $subject): bool
    {
        return Supplier::query()->whereKey($subject->id)->exists();
    }

    public function collect(PersonalDataSubject $subject): PersonalDataExport
    {
        $supplier = Supplier::query()->whereKey($subject->id)->first();

        if ($supplier === null) {
            return new PersonalDataExport('purchasing_suppliers', []);
        }

        $records = [[
            'record' => 'supplier',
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
        ]];

        Receipt::query()
            ->where('supplier_id', $supplier->id)
            ->whereNotNull('note')
            ->orderBy('id')
            ->each(function (Receipt $receipt) use (&$records): void {
                $records[] = [
                    'record' => 'receipt_note',
                    'id' => $receipt->id,
                    'received_at' => $receipt->received_at->toIso8601String(),
                    'note' => $receipt->note,
                ];
            });

        Order::query()
            ->where('supplier_id', $supplier->id)
            ->whereNotNull('note')
            ->orderBy('id')
            ->each(function (Order $order) use (&$records): void {
                $records[] = [
                    'record' => 'order_note',
                    'id' => $order->id,
                    'created_at' => $order->created_at->toIso8601String(),
                    'note' => $order->note,
                ];
            });

        return new PersonalDataExport('purchasing_suppliers', $records);
    }
}
