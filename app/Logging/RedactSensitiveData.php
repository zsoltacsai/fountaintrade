<?php

declare(strict_types=1);

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\Logger as Monolog;

final class RedactSensitiveData
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof Monolog) {
            $monolog->pushProcessor(new RedactSensitiveDataProcessor(self::redactor()));
        }
    }

    public static function redactor(): SensitiveDataRedactor
    {
        /** @var list<string> $keys */
        $keys = config('logging.redaction.keys', []);

        return new SensitiveDataRedactor($keys, self::secretValuesFromEnvironment());
    }

    /**
     * @return list<string>
     */
    public static function secretValuesFromEnvironment(): array
    {
        $namePattern = (string) config('logging.redaction.env_pattern');
        $excludePattern = (string) config('logging.redaction.env_exclude_pattern');
        $minimumLength = (int) config('logging.redaction.min_secret_length', 6);
        $ignoredValues = ['null', 'true', 'false', 'empty', '(null)'];

        $values = [];

        foreach ([getenv(), $_ENV, $_SERVER] as $variables) {
            foreach ($variables as $name => $value) {
                if (! is_string($name) || ! is_string($value)) {
                    continue;
                }

                if (preg_match($namePattern, $name) !== 1 || ($excludePattern !== '' && preg_match($excludePattern, $name) === 1)) {
                    continue;
                }

                if (strlen($value) < $minimumLength || in_array(strtolower($value), $ignoredValues, true)) {
                    continue;
                }

                $values[] = $value;
            }
        }

        return array_values(array_unique($values));
    }
}
