declare module 'virtual:ft-i18n' {
    export const localeLoaders: Record<
        string,
        () => Promise<{ default: Record<string, string> }>
    >;
}
