export type PostalCodeBook = {
    codes: Record<string, string[]>;
};

type Loader = () => Promise<{ default: PostalCodeBook }>;

const loaders: Record<string, Loader> = {
    HU: () => import('@/data/postal-codes/HU.json'),
};

const patterns: Record<string, RegExp> = {
    HU: /^\d{4}$/,
};

const books = new Map<string, Promise<PostalCodeBook>>();

export function hasPostalCodes(country: string | null | undefined): boolean {
    return (
        typeof country === 'string' &&
        Object.hasOwn(loaders, country.toUpperCase())
    );
}

export function normalizePostalCode(
    country: string | null | undefined,
    value: string,
): string | null {
    if (!hasPostalCodes(country)) {
        return null;
    }

    const trimmed = value.trim();
    const pattern = patterns[(country as string).toUpperCase()];

    return pattern?.test(trimmed) === true ? trimmed : null;
}

export async function citiesForPostalCode(
    country: string | null | undefined,
    value: string,
): Promise<string[]> {
    const code = normalizePostalCode(country, value);

    if (code === null) {
        return [];
    }

    const key = (country as string).toUpperCase();
    let book = books.get(key);

    if (book === undefined) {
        book = loaders[key]().then((module) => module.default);
        books.set(key, book);
    }

    try {
        const loaded = await book;

        return loaded.codes[code] ?? [];
    } catch {
        books.delete(key);

        return [];
    }
}
