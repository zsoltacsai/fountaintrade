<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;

final readonly class FeedServer
{
    public function __construct(
        private ManagesTenantContext $tenants,
        private FeedGate $gate,
        private GoogleMerchantWriter $writer,
        private MetaCsvWriter $metaCsv,
        private PepitaXmlWriter $pepita,
    ) {}

    public function open(string $token): ?FeedProfile
    {
        if (preg_match('/^[a-f0-9]{'.(FeedProfiles::TOKEN_BYTES * 2).'}$/', $token) !== 1) {
            return null;
        }

        $profile = FeedProfile::query()
            ->withoutGlobalScopes()
            ->where('token_hash', hash('sha256', $token))
            ->where('enabled', true)
            ->first();

        if ($profile === null) {
            return null;
        }

        return $this->tenants->runAs($profile->tenant_id, fn (): ?FeedProfile => $this->gate->open() ? $profile : null);
    }

    public function streamStock(FeedProfile $profile): void
    {
        $this->tenants->runAs($profile->tenant_id, function () use ($profile): void {
            if ($this->gate->open()) {
                $this->pepita->writeStock($profile);
            }
        });
    }

    public function stream(FeedProfile $profile): void
    {
        $this->tenants->runAs($profile->tenant_id, function () use ($profile): void {
            if ($this->gate->open()) {
                if ($profile->format === FeedProfiles::FORMAT_META_CSV) {
                    $this->metaCsv->write($profile);
                } elseif ($profile->format === FeedProfiles::FORMAT_PEPITA_XML) {
                    $this->pepita->writeFull($profile);
                } else {
                    $this->writer->write($profile);
                }
            }
        });
    }
}
