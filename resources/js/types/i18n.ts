export type LocaleOption = {
    code: string;
    name: string;
    nativeName: string;
    intlLocale: string;
    direction: string;
    dateFormat: string;
    decimalSeparator: string;
    thousandsSeparator: string;
};

export type I18nSharedProps = {
    locale: string;
    fallbackLocale: string;
    intlLocale: string;
    locales: LocaleOption[];
};
