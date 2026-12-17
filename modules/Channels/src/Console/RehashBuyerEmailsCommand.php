<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Console;

use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Services\BuyerEmailHash;
use Illuminate\Console\Command;

final class RehashBuyerEmailsCommand extends Command
{
    public const string NAME = 'ft:channels:rehash-buyer-emails';

    protected $signature = self::NAME;

    protected $description = 'Recompute the buyer e-mail lookup hash of every stored order (after an APP_KEY rotation, or to fill orders received earlier).';

    public function handle(BuyerEmailHash $hasher): int
    {
        $updated = 0;

        Order::query()
            ->withoutGlobalScopes()
            ->whereNotNull('buyer')
            ->chunkById(500, function ($orders) use ($hasher, &$updated): void {
                foreach ($orders as $order) {
                    $hash = $hasher->for($order->tenant_id, $hasher->emailOf($order->buyer));

                    if ($hash !== $order->buyer_email_hash) {
                        Order::query()->withoutGlobalScopes()->whereKey($order->id)->update(['buyer_email_hash' => $hash]);
                        $updated++;
                    }
                }
            });

        $this->info('Updated '.$updated.' order(s).');

        return self::SUCCESS;
    }
}
