<?php

declare(strict_types=1);

namespace App\Logging;

use Throwable;

final class SensitiveDataRedactor
{
    public const string MASK = '[REDACTED]';

    private const int MAX_PREVIOUS_EXCEPTIONS = 5;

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

        return preg_match($this->sensitiveKeyPattern, self::normalizeKey($key)) === 1;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function redactArray(array $data): array
    {
        $redacted = [];

        foreach ($data as $key => $value) {
            $redacted[$key] = $this->isSensitiveKey($key) && $value !== null && $value !== ''
                ? self::MASK
                : $this->redactValue($value);
        }

        return $redacted;
    }

    public function redactValue(mixed $value): mixed
    {
        return match (true) {
            is_string($value) => $this->redactString($value),
            is_array($value) => $this->redactArray($value),
            $value instanceof Throwable => $this->redactThrowable($value),
            default => $value,
        };
    }

    public function redactString(string $text): string
    {
        if ($text === '') {
            return $text;
        }

        if ($this->secretValues !== []) {
            $text = str_replace($this->secretValues, self::MASK, $text);
        }

        $text = (string) preg_replace('/\b(Bearer|Basic|Token)\s+[A-Za-z0-9\-._~+\/]+=*/i', '$1 '.self::MASK, $text);
        $text = (string) preg_replace('/\beyJ[A-Za-z0-9_-]{5,}\.[A-Za-z0-9_-]{5,}\.[A-Za-z0-9_-]*/', self::MASK, $text);
        $text = (string) preg_replace('/\$(2[abxy]|argon2id|argon2i)\$[^\s\'",)]+/', self::MASK, $text);
        $text = (string) preg_replace('/\b([a-z][a-z0-9+.-]*:\/\/[^\s:\/@]+:)[^\s@\/]+@/i', '$1'.self::MASK.'@', $text);

        return (string) preg_replace_callback(
            '/(["\']?)([A-Za-z][A-Za-z0-9_\-]*)\1(\s*(?:=>|[:=])\s*)(["\']?)([^\s"\'&,;}\]]+)/',
            fn (array $match): string => $this->isSensitiveKey($match[2])
                && $match[5] !== self::MASK
                && preg_match('/^(Bearer|Basic|Token)$/i', $match[5]) !== 1
                ? $match[1].$match[2].$match[1].$match[3].$match[4].self::MASK
                : $match[0],
            $text,
        );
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
