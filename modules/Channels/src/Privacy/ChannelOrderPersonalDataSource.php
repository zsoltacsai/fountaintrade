<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Privacy;

use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Services\BuyerEmailHash;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSource;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Customers\Contracts\CustomerDirectory;

final readonly class ChannelOrderPersonalDataSource implements PersonalDataSource
{
    public const string SUBJECT_TYPE = 'customer';

    public function __construct(private CustomerDirectory $customers, private BuyerEmailHash $emailHash) {}

    public function supports(string $subjectType): bool
    {
        return $subjectType === self::SUBJECT_TYPE;
    }

    public function exists(PersonalDataSubject $subject): bool
    {
        return false;
    }

    public function collect(PersonalDataSubject $subject): PersonalDataExport
    {
        $hash = $this->emailHash->for($subject->tenantId, $this->customers->find($subject->id)?->email);

        $orders = Order::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $subject->tenantId)
            ->where(static function ($query) use ($subject, $hash): void {
                $query->where('customer_id', $subject->id);

                if ($hash !== null) {
                    $query->orWhere('buyer_email_hash', $hash);
                }
            })
            ->orderBy('id')
            ->get();

        $records = [];

        foreach ($orders as $order) {
            $records[] = [
                'id' => $order->id,
                'connection_id' => $order->connection_id,
                'number' => $order->number,
                'status' => $order->status,
                'buyer' => $order->buyer === null ? null : json_encode($order->buyer, JSON_THROW_ON_ERROR),
                'buyer_note' => $order->buyer_note,
                'gross_total' => $order->gross_total,
                'currency_code' => $order->currency_code,
                'placed_at' => $order->placed_at->toIso8601String(),
            ];
        }

        return new PersonalDataExport('channels_orders', $records, 'matched_by_customer_or_email');
    }
}
