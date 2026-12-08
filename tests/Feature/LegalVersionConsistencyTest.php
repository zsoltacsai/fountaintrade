<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class LegalVersionConsistencyTest extends TestCase
{
    public function test_the_accepted_versions_match_the_published_documents(): void
    {
        $published = config('legal.version');

        $this->assertIsString($published);
        $this->assertSame($published, config('core_tenancy.legal.terms_version'));
        $this->assertSame($published, config('core_tenancy.legal.privacy_version'));
    }

    public function test_the_cookie_notice_version_matches_the_consent_policy_version(): void
    {
        $this->assertSame(config('core_privacy.policy_version'), config('legal.documents.cookies.version'));
    }
}
