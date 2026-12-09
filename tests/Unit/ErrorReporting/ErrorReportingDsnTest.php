<?php

declare(strict_types=1);

namespace Tests\Unit\ErrorReporting;

use App\ErrorReporting\ErrorReportingDsn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ErrorReportingDsnTest extends TestCase
{
    public function test_a_https_dsn_becomes_the_envelope_endpoint_and_the_public_key(): void
    {
        $dsn = ErrorReportingDsn::parse('https://abc123@errors.example.test/7');

        $this->assertNotNull($dsn);
        $this->assertSame('abc123', $dsn->publicKey);
        $this->assertSame('https://errors.example.test/api/7/envelope/', $dsn->envelopeUrl);
    }

    public function test_a_port_and_a_path_prefix_are_kept(): void
    {
        $dsn = ErrorReportingDsn::parse('https://key@errors.example.test:8443/glitch/12');

        $this->assertSame('https://errors.example.test:8443/glitch/api/12/envelope/', $dsn?->envelopeUrl);
    }

    public function test_plain_http_is_only_accepted_for_internal_hosts(): void
    {
        $this->assertNotNull(ErrorReportingDsn::parse('http://key@glitchtip/3'));
        $this->assertNotNull(ErrorReportingDsn::parse('http://key@localhost:8000/3'));
        $this->assertNotNull(ErrorReportingDsn::parse('http://key@10.0.0.5/3'));
        $this->assertNull(ErrorReportingDsn::parse('http://key@errors.example.test/3'));
        $this->assertNull(ErrorReportingDsn::parse('http://key@203.0.113.9/3'));
    }

    /**
     * @return iterable<string, array{0: string|null}>
     */
    public static function invalidDsns(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'no key' => ['https://errors.example.test/7'];
        yield 'secret in the dsn' => ['https://key:secret@errors.example.test/7'];
        yield 'no project' => ['https://key@errors.example.test'];
        yield 'non numeric project' => ['https://key@errors.example.test/abc'];
        yield 'query' => ['https://key@errors.example.test/7?x=1'];
        yield 'fragment' => ['https://key@errors.example.test/7#x'];
        yield 'other scheme' => ['ftp://key@errors.example.test/7'];
        yield 'key with symbols' => ['https://k%20ey@errors.example.test/7'];
        yield 'garbage' => ['not a dsn'];
    }

    #[DataProvider('invalidDsns')]
    public function test_an_invalid_dsn_is_off(?string $value): void
    {
        $this->assertNull(ErrorReportingDsn::parse($value));
    }
}
