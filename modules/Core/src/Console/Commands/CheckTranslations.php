<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Contracts\I18n\TranslationCatalog;
use Illuminate\Console\Command;

final class CheckTranslations extends Command
{
    protected $signature = 'ft:i18n:check {--locale=* : Check only the given locale codes}';

    protected $description = 'Verify that all configured locales have matching translation keys across backend and frontend.';

    public function handle(TranslationCatalog $catalog): int
    {
        /** @var list<string> $requested */
        $requested = array_values(array_filter(
            (array) $this->option('locale'),
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        ));

        $result = $catalog->audit($requested);

        if ($result->isValid()) {
            $this->info(sprintf(
                'All %d translation keys are present across [%s].',
                $result->totalKeys,
                implode(', ', $result->locales),
            ));

            return self::SUCCESS;
        }

        foreach ($result->missingByLocale as $locale => $keys) {
            $this->reportKeys(sprintf('Missing %d translation key(s) in [%s]:', count($keys), $locale), $keys);
        }

        foreach ($result->emptyByLocale as $locale => $keys) {
            $this->reportKeys(sprintf('Empty %d translation(s) in [%s]:', count($keys), $locale), $keys);
        }

        if ($result->placeholderMismatches !== []) {
            $this->error(sprintf('Placeholders differ between locales in %d key(s):', count($result->placeholderMismatches)));

            foreach ($result->placeholderMismatches as $key => $byLocale) {
                $this->line('  - '.$key.' '.implode(' ', array_map(
                    static fn (string $locale, array $names): string => sprintf('[%s: %s]', $locale, implode(', ', $names)),
                    array_keys($byLocale),
                    $byLocale,
                )));
            }
        }

        $this->reportKeys(sprintf('Unused %d translation key(s):', count($result->unusedKeys)), $result->unusedKeys);

        foreach ($result->formalAddressByLocale as $locale => $keys) {
            $this->reportKeys(sprintf('Formal address in %d translation(s) in [%s]; use the informal form:', count($keys), $locale), $keys);
        }

        return self::FAILURE;
    }

    /**
     * @param  list<string>  $keys
     */
    private function reportKeys(string $heading, array $keys): void
    {
        if ($keys === []) {
            return;
        }

        $this->error($heading);

        foreach ($keys as $key) {
            $this->line('  - '.$key);
        }
    }
}
