<?php

declare(strict_types=1);

namespace App\Preflight\Sections;

use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\PreflightSection;
use Illuminate\Contracts\Config\Repository;

final readonly class LegalSection implements PreflightSection
{
    private const array PROVIDER_PREFIXES = ['provider.', 'email.', 'payment.', 'invoicing.', 'hosting.'];

    private const int LISTED_KEYS = 8;

    public function __construct(private Repository $config) {}

    public function name(): string
    {
        return 'legal';
    }

    public function results(): array
    {
        $placeholders = $this->placeholders();
        $count = count($placeholders);

        return [
            CheckResult::when(
                $this->config->get('legal.reviewed') === true,
                'legal-reviewed',
                'The legal documents are marked as reviewed.',
                'legal.reviewed is false: the public legal documents carry the draft banner.',
                CheckStatus::Warn,
            ),
            CheckResult::when(
                $count === 0,
                'legal-placeholders',
                'The provider data in config/legal.php is filled in.',
                "{$count} provider placeholder(s) in config/legal.php are unfilled: ".implode(', ', array_slice($placeholders, 0, self::LISTED_KEYS)).($count > self::LISTED_KEYS ? ', ...' : '').'.',
                CheckStatus::Warn,
            ),
        ];
    }

    /**
     * @return list<string>
     */
    private function placeholders(): array
    {
        $found = $this->unfilled($this->config->get('legal.variables'), '');

        $byLocale = $this->config->get('legal.variables_by_locale');

        foreach (is_array($byLocale) ? $byLocale : [] as $locale => $variables) {
            array_push($found, ...$this->unfilled($variables, is_string($locale) ? $locale.':' : ''));
        }

        return $found;
    }

    /**
     * @return list<string>
     */
    private function unfilled(mixed $variables, string $label): array
    {
        $found = [];

        foreach (is_array($variables) ? $variables : [] as $key => $value) {
            if (! is_string($key) || ! is_string($value) || ! preg_match('/^\[.*\]$/', trim($value))) {
                continue;
            }

            foreach (self::PROVIDER_PREFIXES as $prefix) {
                if (str_starts_with($key, $prefix)) {
                    $found[] = $label.$key;

                    break;
                }
            }
        }

        return $found;
    }
}
