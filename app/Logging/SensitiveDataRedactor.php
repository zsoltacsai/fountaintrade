<?php

declare(strict_types=1);

namespace App\Logging;

use Throwable;

final class SensitiveDataRedactor
{
    public const string MASK = '[REDACTED]';

    public const string UNPROCESSABLE = '[REDACTED:unprocessable]';

    public const int MAX_STRING_BYTES = 65536;

    private const int MAX_PREVIOUS_EXCEPTIONS = 5;

    private const int MAX_DEPTH = 32;

    private const int MAX_ITEMS_PER_ARRAY = 1000;

    private const int MAX_TOTAL_ITEMS = 10000;

    private const int MAX_TOTAL_STRING_BYTES = 1048576;

    private const string SEPARATORS = " \t\r\n\f\v\"',;&}]";

    private const int MAX_KEY_BYTES = 256;

    private const int UTF8_MARGIN = 4;

    private readonly string $sensitiveKeyPattern;

    /** @var list<string> */
    private readonly array $secretValues;

    /**
     * @param  list<string>  $sensitiveKeys
     * @param  list<string>  $secretValues
     */
    public function __construct(array $sensitiveKeys, array $secretValues)
    {
        $alternatives = implode('|', array_map(
            static fn (string $key): string => preg_quote(self::normalizeKey($key), '/'),
            $sensitiveKeys,
        ));

        $this->sensitiveKeyPattern = '/(^|_)('.$alternatives.')(_|$)/';

        $values = array_values(array_unique(array_filter($secretValues, static fn (string $value): bool => $value !== '')));
        usort($values, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $this->secretValues = $values;
    }

    public function isSensitiveKey(int|string $key): bool
    {
        if (is_int($key)) {
            return false;
        }

        return preg_match($this->sensitiveKeyPattern, self::normalizeKey(substr($key, -self::MAX_KEY_BYTES))) === 1;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function redactArray(array $data, int $depth = 0): array
    {
        $budget = ['items' => self::MAX_TOTAL_ITEMS, 'bytes' => self::MAX_TOTAL_STRING_BYTES];

        return $this->redactArrayWithin($data, $depth, $budget);
    }

    public function redactValue(mixed $value, int $depth = 0): mixed
    {
        $budget = ['items' => self::MAX_TOTAL_ITEMS, 'bytes' => self::MAX_TOTAL_STRING_BYTES];

        return $this->redactValueWithin($value, $depth, $budget);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  array{items: int, bytes: int}  $budget
     * @return array<array-key, mixed>
     */
    private function redactArrayWithin(array $data, int $depth, array &$budget): array
    {
        if ($depth >= self::MAX_DEPTH) {
            return ['_truncated' => self::MASK];
        }

        $redacted = [];
        $handled = 0;

        foreach ($data as $key => $value) {
            if ($handled >= self::MAX_ITEMS_PER_ARRAY || $budget['items'] <= 0) {
                $redacted['_truncated'] = '[TRUNCATED '.(count($data) - $handled).' items]';

                break;
            }

            $handled++;
            $budget['items']--;

            $redacted[$key] = $this->isSensitiveKey($key) && $value !== null && $value !== ''
                ? self::MASK
                : $this->redactValueWithin($value, $depth + 1, $budget);
        }

        return $redacted;
    }

    /**
     * @param  array{items: int, bytes: int}  $budget
     */
    private function redactValueWithin(mixed $value, int $depth, array &$budget): mixed
    {
        if (is_string($value)) {
            if ($budget['bytes'] <= 0) {
                return '[TRUNCATED]';
            }

            $budget['bytes'] -= min(strlen($value), self::MAX_STRING_BYTES);

            return $this->redactString($value);
        }

        return match (true) {
            is_array($value) => $this->redactArrayWithin($value, $depth, $budget),
            $value instanceof Throwable => $this->redactThrowable($value),
            default => $value,
        };
    }

    public function redactString(string $text): string
    {
        if ($text === '') {
            return $text;
        }

        [$text, $truncatedBytes] = $this->bounded($text);

        $steps = [
            ['/\b(Bearer|Basic|Token)\s++[A-Za-z0-9\-._~+\/]++=*+/i', '$1 '.self::MASK],
            ['/\beyJ[A-Za-z0-9_-]{5,}+\.[A-Za-z0-9_-]{5,}+\.[A-Za-z0-9_-]*+/', self::MASK],
            ['/\$(2[abxy]|argon2id|argon2i)\$[^\s\'",)]++/', self::MASK],
            ['/\b([a-z][a-z0-9+.-]*+:\/\/[^\s:\/@]++:)[^\s@\/]++@/i', '$1'.self::MASK.'@'],
        ];

        foreach ($steps as [$pattern, $replacement]) {
            $replaced = preg_replace($pattern, $replacement, $text);

            if ($replaced === null) {
                return self::UNPROCESSABLE;
            }

            $text = $replaced;
        }

        $replaced = preg_replace_callback(
            '/(["\']?+)([A-Za-z][A-Za-z0-9_\-]{0,63}+)\1(\s*+(?:=>|[:=])\s*+)(["\']?+)([^\s"\'&,;}\]]++)/',
            fn (array $match): string => $this->isSensitiveKey($match[2])
                && $match[5] !== self::MASK
                && preg_match('/^(Bearer|Basic|Token)$/i', $match[5]) !== 1
                ? $match[1].$match[2].$match[1].$match[3].$match[4].self::MASK
                : $match[0],
            $text,
        );

        if ($replaced === null) {
            return self::UNPROCESSABLE;
        }

        return $truncatedBytes > 0 ? $replaced.' [TRUNCATED '.$truncatedBytes.' bytes]' : $replaced;
    }

    /**
     * @return array{string, int}
     */
    private function bounded(string $text): array
    {
        $length = strlen($text);

        if ($length <= self::MAX_STRING_BYTES && $this->secretValues === []) {
            return [$text, 0];
        }

        $longestSecret = $this->secretValues === [] ? 0 : strlen($this->secretValues[0]);
        $window = self::MAX_STRING_BYTES + $longestSecret + self::UTF8_MARGIN;

        if ($length > $window) {
            $text = mb_strcut($text, 0, $window, 'UTF-8');
        }

        if ($this->secretValues !== []) {
            $text = str_replace($this->secretValues, self::MASK, $text);
        }

        if (strlen($text) <= self::MAX_STRING_BYTES && $length <= $window) {
            return [$text, 0];
        }

        $kept = mb_strcut($text, 0, self::MAX_STRING_BYTES, 'UTF-8');
        $kept = $this->withoutOpenToken($kept, substr($text, strlen($kept), 1));

        return [$kept, max(1, $length - strlen($kept))];
    }

    private function withoutOpenToken(string $kept, string $next): string
    {
        if ($next === '' || str_contains(self::SEPARATORS, $next)) {
            return $kept;
        }

        $end = strlen($kept);

        while ($end > 0 && ! str_contains(self::SEPARATORS, $kept[$end - 1])) {
            $end--;
        }

        return substr($kept, 0, $end);
    }

    /**
     * @return array<string, mixed>
     */
    public function redactThrowable(Throwable $exception, int $depth = 0): array
    {
        $redacted = [
            'class' => $exception::class,
            'message' => $this->redactString($exception->getMessage()),
            'code' => $exception->getCode(),
            'file' => $exception->getFile().':'.$exception->getLine(),
            'trace' => $this->redactString($exception->getTraceAsString()),
        ];

        $previous = $exception->getPrevious();

        if ($previous !== null && $depth < self::MAX_PREVIOUS_EXCEPTIONS) {
            $redacted['previous'] = $this->redactThrowable($previous, $depth + 1);
        }

        return $redacted;
    }

    private static function normalizeKey(string $key): string
    {
        return strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '_', $key));
    }
}
