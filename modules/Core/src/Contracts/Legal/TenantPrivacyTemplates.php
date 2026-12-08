<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Legal;

use FountainTrade\Core\Contracts\Privacy\PrivacyRequestData;

interface TenantPrivacyTemplates
{
    public const string CUSTOMER_PRIVACY_NOTICE = 'customer_privacy_notice';

    public const string PROCESSING_RECORD = 'processing_record';

    public const string REQUEST_RESPONSES = 'request_responses';

    public const array KEYS = [
        self::CUSTOMER_PRIVACY_NOTICE,
        self::PROCESSING_RECORD,
        self::REQUEST_RESPONSES,
    ];

    /**
     * @return list<string>
     */
    public function keys(): array;

    public function forTenant(int $tenantId, string $key, string $locale, ?PrivacyRequestData $request = null): ?LegalDocument;
}
