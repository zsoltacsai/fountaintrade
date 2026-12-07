<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

final readonly class PrivacyRegime
{
    /**
     * @param  list<string>  $laws
     */
    public function __construct(
        public PrivacyRegimeKey $key,
        public string $countryCode,
        public ?string $usState,
        public array $laws,
        public ?string $stateLaw,
        public string $authorityName,
        public string $authorityUrl,
        public int $requestDeadlineDays,
        public int $requestExtensionDays,
        public ?int $breachNoticeHours,
        public ConsentModel $consentModel,
        public bool $honorsGlobalPrivacyControl,
        public bool $requiresSaleOptOut,
        public TransferMechanism $transferMechanism,
        public int $accountingRetentionYears,
        public bool $accountingRetentionVerified,
        public string $dpaAnnex,
        public bool $stateLawVerified = true,
    ) {}
}
