<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

final class LinearBarcode
{
    private const array LEFT_ODD = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];

    private const array LEFT_EVEN = ['0100111', '0110011', '0011011', '0100001', '0011101', '0111001', '0000101', '0010001', '0001001', '0010111'];

    private const array RIGHT = ['1110010', '1100110', '1101100', '1000010', '1011100', '1001110', '1010000', '1000100', '1001000', '1110100'];

    private const array PARITY = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'];

    private const int QUIET_ZONE = 9;

    public static function checkDigit(string $payload): int
    {
        $length = strlen($payload);
        $sum = 0;

        for ($index = 0; $index < $length; $index++) {
            $weight = (($length - $index) % 2 === 1) ? 3 : 1;
            $sum += (int) $payload[$index] * $weight;
        }

        return (10 - ($sum % 10)) % 10;
    }

    public static function ean13(string $payload12): string
    {
        return $payload12.self::checkDigit($payload12);
    }

    public static function supports(string $code): bool
    {
        return preg_match('/^\d+$/', $code) === 1 && in_array(strlen($code), [8, 12, 13], true) && BarcodeNormalizer::checksumValid($code) === true;
    }

    public static function modules(string $code): ?string
    {
        if (! self::supports($code)) {
            return null;
        }

        if (strlen($code) === 8) {
            $left = '';
            $right = '';

            for ($index = 0; $index < 4; $index++) {
                $left .= self::LEFT_ODD[(int) $code[$index]];
                $right .= self::RIGHT[(int) $code[$index + 4]];
            }

            return '101'.$left.'01010'.$right.'101';
        }

        $ean = strlen($code) === 12 ? '0'.$code : $code;
        $parity = self::PARITY[(int) $ean[0]];
        $left = '';
        $right = '';

        for ($index = 0; $index < 6; $index++) {
            $left .= $parity[$index] === 'L' ? self::LEFT_ODD[(int) $ean[$index + 1]] : self::LEFT_EVEN[(int) $ean[$index + 1]];
            $right .= self::RIGHT[(int) $ean[$index + 7]];
        }

        return '101'.$left.'01010'.$right.'101';
    }

    public static function svg(string $code, int $moduleWidth = 2, int $height = 60): ?string
    {
        $modules = self::modules($code);

        if ($modules === null) {
            return null;
        }

        $width = (strlen($modules) + 2 * self::QUIET_ZONE) * $moduleWidth;
        $bars = '';
        $length = strlen($modules);
        $index = 0;

        while ($index < $length) {
            if ($modules[$index] !== '1') {
                $index++;

                continue;
            }

            $start = $index;

            while ($index < $length && $modules[$index] === '1') {
                $index++;
            }

            $bars .= sprintf('<rect x="%d" y="0" width="%d" height="%d"/>', ($start + self::QUIET_ZONE) * $moduleWidth, ($index - $start) * $moduleWidth, $height);
        }

        $textY = $height + 14;

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %2$d" width="%1$d" height="%2$d" role="img" aria-label="%3$s"><g fill="#000">%4$s</g><text x="%5$d" y="%6$d" text-anchor="middle" font-family="monospace" font-size="12">%3$s</text></svg>',
            $width,
            $height + 18,
            $code,
            $bars,
            intdiv($width, 2),
            $textY,
        );
    }
}
