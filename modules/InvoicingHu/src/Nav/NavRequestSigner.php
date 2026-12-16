<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use DateTimeImmutable;
use DateTimeZone;
use SensitiveParameter;

final class NavRequestSigner
{
    public static function passwordHash(#[SensitiveParameter] string $password): string
    {
        return strtoupper(hash('sha512', $password));
    }

    /**
     * @param  list<array{operation: string, content: string}>  $invoices
     */
    public static function requestSignature(
        string $requestId,
        DateTimeImmutable $timestamp,
        #[SensitiveParameter] string $signingKey,
        array $invoices = [],
    ): string {
        $source = $requestId.self::utc($timestamp)->format('YmdHis').$signingKey;

        foreach ($invoices as $invoice) {
            $source .= strtoupper(hash('sha3-512', $invoice['operation'].$invoice['content']));
        }

        return strtoupper(hash('sha3-512', $source));
    }

    public static function headerTimestamp(DateTimeImmutable $timestamp): string
    {
        return self::utc($timestamp)->format('Y-m-d\TH:i:s.v\Z');
    }

    public static function requestId(): string
    {
        return 'VND'.strtoupper(bin2hex(random_bytes(12)));
    }

    private static function utc(DateTimeImmutable $timestamp): DateTimeImmutable
    {
        return $timestamp->setTimezone(new DateTimeZone('UTC'));
    }
}
