import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import type { Plugin } from 'vite';

const VIRTUAL_LOADER_ID = 'virtual:ft-i18n';
const RESOLVED_LOADER_ID = '\0' + VIRTUAL_LOADER_ID;
const VIRTUAL_LOCALE_PREFIX = 'virtual:ft-i18n-locale/';
const RESOLVED_LOCALE_PREFIX = '\0' + VIRTUAL_LOCALE_PREFIX;

function flattenMessages(
    items: Record<string, unknown>,
    prefix = '',
): Record<string, string> {
    const result: Record<string, string> = {};

    for (const [key, value] of Object.entries(items)) {
        const fullKey = prefix === '' ? key : `${prefix}.${key}`;

        if (
            value !== null &&
            typeof value === 'object' &&
            !Array.isArray(value)
        ) {
            Object.assign(
                result,
                flattenMessages(value as Record<string, unknown>, fullKey),
            );
        } else if (
            typeof value === 'string' ||
            typeof value === 'number' ||
            typeof value === 'boolean'
        ) {
            result[fullKey] = String(value);
        }
    }

    return result;
}

function loadPhpFile(filePath: string): Record<string, unknown> {
    const output = execFileSync(
        'php',
        [
            '-r',
            'echo json_encode(require $argv[1], JSON_THROW_ON_ERROR);',
            filePath,
        ],
        { encoding: 'utf8' },
    );

    const parsed: unknown = JSON.parse(output);

    if (
        parsed !== null &&
        typeof parsed === 'object' &&
        !Array.isArray(parsed)
    ) {
        return parsed as Record<string, unknown>;
    }

    return {};
}

function walkPhpFiles(dir: string, baseDir = dir): string[] {
    if (!fs.existsSync(dir)) {
        return [];
    }

    const entries = fs.readdirSync(dir, { withFileTypes: true });
    const files: string[] = [];

    for (const entry of entries) {
        const fullPath = path.join(dir, entry.name);

        if (entry.isDirectory()) {
            files.push(...walkPhpFiles(fullPath, baseDir));
        } else if (entry.isFile() && entry.name.endsWith('.php')) {
            files.push(path.relative(baseDir, fullPath));
        }
    }

    return files.sort();
}

function discoverLocales(rootDir: string): string[] {
    const locales = new Set<string>();
    const langDir = path.join(rootDir, 'lang');

    if (fs.existsSync(langDir)) {
        for (const entry of fs.readdirSync(langDir, { withFileTypes: true })) {
            if (entry.isFile() && entry.name.endsWith('.json')) {
                locales.add(entry.name.slice(0, -5));
            } else if (entry.isDirectory()) {
                locales.add(entry.name);
            }
        }
    }

    const modulesDir = path.join(rootDir, 'modules');

    if (fs.existsSync(modulesDir)) {
        for (const mod of fs.readdirSync(modulesDir, { withFileTypes: true })) {
            if (!mod.isDirectory()) {
                continue;
            }

            const modLang = path.join(modulesDir, mod.name, 'lang');

            if (!fs.existsSync(modLang)) {
                continue;
            }

            for (const entry of fs.readdirSync(modLang, {
                withFileTypes: true,
            })) {
                if (entry.isFile() && entry.name.endsWith('.json')) {
                    locales.add(entry.name.slice(0, -5));
                } else if (entry.isDirectory()) {
                    locales.add(entry.name);
                }
            }
        }
    }

    return [...locales].sort();
}

function moduleNamespace(moduleDir: string, folderName: string): string {
    const manifestPath = path.join(moduleDir, 'module.json');

    if (fs.existsSync(manifestPath)) {
        try {
            const manifest = JSON.parse(
                fs.readFileSync(manifestPath, 'utf8'),
            ) as Record<string, unknown>;

            if (typeof manifest.name === 'string' && manifest.name !== '') {
                return manifest.name;
            }
        } catch {
            return folderName.toLowerCase();
        }
    }

    return folderName.toLowerCase();
}

function loadLocaleDictionary(
    rootDir: string,
    locale: string,
): Record<string, string> {
    const messages: Record<string, string> = {};
    const langDir = path.join(rootDir, 'lang');

    const rootJson = path.join(langDir, `${locale}.json`);

    if (fs.existsSync(rootJson)) {
        const parsed = JSON.parse(fs.readFileSync(rootJson, 'utf8')) as Record<
            string,
            unknown
        >;
        Object.assign(messages, flattenMessages(parsed));
    }

    const rootPhpDir = path.join(langDir, locale);

    for (const relative of walkPhpFiles(rootPhpDir)) {
        const prefix = relative
            .replaceAll('\\', '/')
            .replace(/\.php$/, '')
            .replaceAll('/', '.');
        const loaded = loadPhpFile(path.join(rootPhpDir, relative));
        Object.assign(messages, flattenMessages(loaded, prefix));
    }

    const modulesDir = path.join(rootDir, 'modules');

    if (fs.existsSync(modulesDir)) {
        const mods = fs
            .readdirSync(modulesDir, { withFileTypes: true })
            .filter((entry) => entry.isDirectory())
            .sort((a, b) => a.name.localeCompare(b.name));

        for (const mod of mods) {
            const modPath = path.join(modulesDir, mod.name);
            const namespace = moduleNamespace(modPath, mod.name);
            const modLangDir = path.join(modPath, 'lang');

            const modJson = path.join(modLangDir, `${locale}.json`);

            if (fs.existsSync(modJson)) {
                const parsed = JSON.parse(
                    fs.readFileSync(modJson, 'utf8'),
                ) as Record<string, unknown>;

                for (const [key, value] of Object.entries(
                    flattenMessages(parsed),
                )) {
                    messages[`${namespace}::${key}`] = value;
                }
            }

            const modPhpDir = path.join(modLangDir, locale);

            for (const relative of walkPhpFiles(modPhpDir)) {
                const prefix = relative
                    .replaceAll('\\', '/')
                    .replace(/\.php$/, '')
                    .replaceAll('/', '.');
                const loaded = loadPhpFile(path.join(modPhpDir, relative));

                for (const [key, value] of Object.entries(
                    flattenMessages(loaded, prefix),
                )) {
                    messages[`${namespace}::${key}`] = value;
                }
            }
        }
    }

    return messages;
}

export function fountainTradeI18n(): Plugin {
    let rootDir = process.cwd();

    return {
        name: 'fountaintrade-i18n',
        configResolved(config) {
            rootDir = config.root;
        },
        resolveId(id) {
            if (id === VIRTUAL_LOADER_ID) {
                return RESOLVED_LOADER_ID;
            }

            if (id.startsWith(VIRTUAL_LOCALE_PREFIX)) {
                return '\0' + id;
            }

            return null;
        },
        load(id) {
            if (id === RESOLVED_LOADER_ID) {
                const locales = discoverLocales(rootDir);
                const entries = locales
                    .map(
                        (locale) =>
                            `    ${JSON.stringify(locale)}: () => import(${JSON.stringify(VIRTUAL_LOCALE_PREFIX + locale)}),`,
                    )
                    .join('\n');

                return `export const localeLoaders = {\n${entries}\n};\n`;
            }

            if (id.startsWith(RESOLVED_LOCALE_PREFIX)) {
                const locale = id.slice(RESOLVED_LOCALE_PREFIX.length);
                const locales = discoverLocales(rootDir);

                if (!locales.includes(locale)) {
                    return 'export default {};\n';
                }

                const dictionary = loadLocaleDictionary(rootDir, locale);

                return `export default ${JSON.stringify(dictionary)};\n`;
            }

            return null;
        },
        handleHotUpdate({ file, server }) {
            const normalized = file.replaceAll('\\', '/');

            if (normalized.includes('/lang/')) {
                const loaderMod =
                    server.moduleGraph.getModuleById(RESOLVED_LOADER_ID);

                if (loaderMod) {
                    server.moduleGraph.invalidateModule(loaderMod);
                }

                for (const locale of discoverLocales(rootDir)) {
                    const mod = server.moduleGraph.getModuleById(
                        RESOLVED_LOCALE_PREFIX + locale,
                    );

                    if (mod) {
                        server.moduleGraph.invalidateModule(mod);
                    }
                }

                server.ws.send({ type: 'full-reload' });
            }
        },
    };
}
