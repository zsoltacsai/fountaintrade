<?php

declare(strict_types=1);

namespace App\Preflight\Sections;

use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\PreflightSection;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use Illuminate\Contracts\Config\Repository;

final readonly class IntegrationSection implements PreflightSection
{
    private const string NAV_TEST_MARKER = 'api-test';

    private const string NAV_PRODUCTION_FLAG = 'receipt-data.enyugta-production';

    public function __construct(private Repository $config, private FeatureFlags $flags) {}

    public function name(): string
    {
        return 'integrations';
    }

    public function results(): array
    {
        $enabled = $this->flags->enabled(FeatureContext::platform());
        $navProduction = $this->flags->defined(self::NAV_PRODUCTION_FLAG) && $this->flags->active(self::NAV_PRODUCTION_FLAG, FeatureContext::platform());

        return [
            CheckResult::ok('platform-flags', $enabled === [] ? 'No feature flag is on at platform scope.' : 'Flags on at platform scope: '.implode(', ', $enabled).'.'),
            CheckResult::when(
                str_contains((string) $this->config->get('services.nav.base_url'), self::NAV_TEST_MARKER),
                'nav-invoice-endpoint',
                'The platform NAV Online Invoice endpoint is the NAV test system.',
                'NAV_BASE_URL does not point to the NAV test system: the pilot runs sandbox only.',
                CheckStatus::Warn,
            ),
            CheckResult::when(
                $this->config->get('receipt-data.production_enabled') !== true && ! $navProduction,
                'nav-receipt-production',
                'The NAV eNyugta production submission is closed.',
                'The NAV eNyugta production switch or platform flag is on: the pilot runs sandbox only; this needs the owner decision.',
                CheckStatus::Warn,
            ),
        ];
    }
}
