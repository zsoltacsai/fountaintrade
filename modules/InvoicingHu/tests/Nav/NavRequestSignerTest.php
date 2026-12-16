<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Nav;

use DateTimeImmutable;
use FountainTrade\InvoicingHu\Nav\NavRequestSigner;
use PHPUnit\Framework\TestCase;

final class NavRequestSignerTest extends TestCase
{
    private const string SIGNING_KEY = 'ce-8f5e-215119fa7dd621DLMRHRLH2S';

    public function test_the_published_example_of_the_specification_is_reproduced(): void
    {
        $signature = NavRequestSigner::requestSignature(
            'TSTKFT1222564',
            new DateTimeImmutable('2017-12-30T18:25:45.000Z'),
            self::SIGNING_KEY,
            [
                ['operation' => 'CREATE', 'content' => 'QWJjZDEyMzQ='],
                ['operation' => 'MODIFY', 'content' => 'RGNiYTQzMjE='],
            ],
        );

        $this->assertSame(
            '60BC80609EE3B8F42FE904200A49A1921A1DADA08D55319ACD40C59F626514B74EEA49011D372600A10DBCF8199D590DA9C2841D987308F2D83DAE17C2470C42',
            $signature,
        );
    }

    public function test_the_partial_signature_hashes_the_request_id_timestamp_and_key(): void
    {
        $signature = NavRequestSigner::requestSignature('TSTKFT1222564', new DateTimeImmutable('2017-12-30T18:25:45.000Z'), self::SIGNING_KEY);

        $this->assertSame(strtoupper(hash('sha3-512', 'TSTKFT122256420171230182545'.self::SIGNING_KEY)), $signature);
    }

    public function test_the_timestamp_is_converted_to_utc_before_signing(): void
    {
        $utc = NavRequestSigner::requestSignature('REQ1', new DateTimeImmutable('2026-12-16T10:00:00.000Z'), self::SIGNING_KEY);
        $local = NavRequestSigner::requestSignature('REQ1', new DateTimeImmutable('2026-12-16T11:00:00.000+01:00'), self::SIGNING_KEY);

        $this->assertSame($utc, $local);
        $this->assertSame('2026-12-16T10:00:00.000Z', NavRequestSigner::headerTimestamp(new DateTimeImmutable('2026-12-16T11:00:00.000+01:00')));
    }

    public function test_the_password_hash_is_the_uppercase_sha512_of_the_password(): void
    {
        $this->assertSame(strtoupper(hash('sha512', 'Secret-1')), NavRequestSigner::passwordHash('Secret-1'));
        $this->assertSame(128, strlen(NavRequestSigner::passwordHash('x')));
    }

    public function test_request_ids_are_unique_and_fit_the_nav_pattern(): void
    {
        $first = NavRequestSigner::requestId();

        $this->assertMatchesRegularExpression('/^[+a-zA-Z0-9_]{1,30}$/D', $first);
        $this->assertNotSame($first, NavRequestSigner::requestId());
    }
}
