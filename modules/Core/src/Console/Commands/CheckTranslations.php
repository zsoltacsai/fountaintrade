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
            if ($keys === []) {
                continue;
            }

            $this->error(sprintf('Missing %d translation key(s) in [%s]:', count($keys), $locale));

            foreach ($keys as $key) {
                $this->line('  - '.$key);
            }
        }

        return self::FAILURE;
    }
}
