<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

interface PersonalDataExportRenderer
{
    /**
     * @param  list<PersonalDataExport>  $exports
     */
    public function json(array $exports): string;

    /**
     * @param  list<PersonalDataExport>  $exports
     */
    public function csv(array $exports): string;
}
