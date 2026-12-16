<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Testing;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\LegalText;
use FountainTrade\Invoicing\Contracts\Country\ProfileViolation;
use FountainTrade\Invoicing\Contracts\Country\ReadinessIssue;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcome;
use FountainTrade\Invoicing\Contracts\Country\TaxReportReceipt;
use PHPUnit\Framework\TestCase;

abstract class AbstractCountryProfileContract extends TestCase
{
    abstract protected function profile(): InvoiceCountryProfile;

    abstract protected function validDraft(): DocumentDraft;

    abstract protected function invalidDraft(): DocumentDraft;

    abstract protected function sampleDocumentNumber(): string;

    public function test_the_profile_identifies_its_country_version_currencies_and_languages(): void
    {
        $profile = $this->profile();

        $this->assertMatchesRegularExpression('/^[A-Z]{2}$/', $profile->countryCode());
        $this->assertNotSame('', $profile->version());
        $this->assertNotSame([], $profile->currencies());

        foreach ($profile->currencies() as $currency) {
            $this->assertMatchesRegularExpression('/^[A-Z]{3}$/', $currency);
        }

        $this->assertNotSame([], $profile->languages());

        foreach ($profile->languages() as $language) {
            $this->assertMatchesRegularExpression('/^[a-z]{2}$/', $language);
        }

        $taxCurrency = $profile->taxCurrency();
        $this->assertTrue($taxCurrency === null || in_array($taxCurrency, $profile->currencies(), true));
        $this->assertNotSame([], $profile->vatCodes());
    }

    public function test_a_reporter_exists_exactly_when_the_assurance_is_tax_authority_reporting(): void
    {
        $profile = $this->profile();

        $this->assertSame(
            $profile->assurance() === CountryAssurance::TaxAuthorityReporting,
            $profile->reporter() !== null,
        );
    }

    public function test_the_disclosure_states_what_the_system_does_and_what_it_does_not_do(): void
    {
        $disclosure = $this->profile()->disclosure();

        $this->assertNotSame([], $disclosure->performs);
        $this->assertNotSame([], $disclosure->doesNotPerform);

        foreach ([...$disclosure->performs, ...$disclosure->doesNotPerform] as $key) {
            $this->assertNotSame('', $key);
        }
    }

    public function test_the_numbering_rules_accept_a_sample_number_and_reject_blank_and_overlong_ones(): void
    {
        $rules = $this->profile()->numbering();

        $this->assertTrue($rules->accepts($this->sampleDocumentNumber()));
        $this->assertFalse($rules->accepts(''));
        $this->assertFalse($rules->accepts(str_repeat('A', $rules->maxLength + 1)));
        $this->assertFalse($rules->accepts(' '.$this->sampleDocumentNumber()));
    }

    public function test_a_valid_draft_has_no_violations_and_an_invalid_one_names_the_field_and_code(): void
    {
        $profile = $this->profile();

        $this->assertSame([], $profile->validate($this->validDraft()));

        $violations = $profile->validate($this->invalidDraft());

        $this->assertNotSame([], $violations);

        foreach ($violations as $violation) {
            $this->assertInstanceOf(ProfileViolation::class, $violation);
            $this->assertNotSame('', $violation->field);
            $this->assertNotSame('', $violation->code);
        }
    }

    public function test_legal_texts_the_template_and_readiness_have_the_contracted_shape(): void
    {
        $profile = $this->profile();

        foreach ($profile->legalTexts($this->validDraft()) as $text) {
            $this->assertInstanceOf(LegalText::class, $text);
            $this->assertNotSame('', $text->translationKey);
        }

        $template = $profile->template();
        $this->assertNotSame([], $template->labelKeys);

        foreach ($profile->readiness(7) as $issue) {
            $this->assertInstanceOf(ReadinessIssue::class, $issue);
            $this->assertNotSame('', $issue->code);
        }
    }

    public function test_the_reporter_submits_checks_and_recovers_with_the_contracted_types(): void
    {
        $reporter = $this->profile()->reporter();

        if ($reporter === null) {
            $this->assertSame(CountryAssurance::DocumentOnly, $this->profile()->assurance());

            return;
        }

        $document = new IssuedDocumentData(
            document: $this->validDraft(),
            documentNumber: $this->sampleDocumentNumber(),
            issuedAt: CarbonImmutable::parse('2026-12-13 10:00:00'),
            profileVersion: $this->profile()->version(),
            payloadSha256: hash('sha256', 'payload'),
        );

        $receipt = $reporter->submit($document);
        $this->assertInstanceOf(TaxReportReceipt::class, $receipt);
        $this->assertNotSame('', $receipt->reference);
        $this->assertInstanceOf(TaxReportOutcome::class, $reporter->check($receipt));

        $recovered = $reporter->recover($document, $receipt->sentAt);

        if ($recovered !== null) {
            $this->assertNotSame('', $recovered->reference);
        }
    }
}
