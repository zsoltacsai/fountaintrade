<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\I18n;

final readonly class LocaleData
{
    public function __construct(
        public string $code,
        public string $name,
        public string $nativeName,
        public string $intlLocale,
        public string $direction,
        public string $dateFormat,
        public string $decimalSeparator,
        public string $thousandsSeparator,
    ) {}

    /**
     * @return array{
     *     code: string,
     *     name: string,
     *     nativeName: string,
     *     intlLocale: string,
     *     direction: string,
     *     dateFormat: string,
     *     decimalSeparator: string,
     *     thousandsSeparator: string,
     * }
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'nativeName' => $this->nativeName,
            'intlLocale' => $this->intlLocale,
            'direction' => $this->direction,
            'dateFormat' => $this->dateFormat,
            'decimalSeparator' => $this->decimalSeparator,
            'thousandsSeparator' => $this->thousandsSeparator,
        ];
    }
}
