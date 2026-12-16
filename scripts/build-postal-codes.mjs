import { readFileSync, writeFileSync } from 'node:fs';

const [, , input, country, output] = process.argv;

if (!input || !country || !output) {
    console.error(
        'usage: node scripts/build-postal-codes.mjs <geonames.txt> <ISO-2> <out.json>',
    );
    process.exit(1);
}

const codes = {};

for (const line of readFileSync(input, 'utf8').split('\n')) {
    const columns = line.replace(/\r$/, '').split('\t');

    if (columns.length < 3 || columns[0] !== country) {
        continue;
    }

    const code = columns[1].trim();
    const place = columns[2].trim();

    if (code === '' || place === '') {
        continue;
    }

    const list = (codes[code] ??= []);

    if (!list.includes(place)) {
        list.push(place);
    }
}

const sorted = Object.fromEntries(
    Object.keys(codes)
        .sort()
        .map((code) => [
            code,
            codes[code].sort((a, b) => a.localeCompare(b, 'hu')),
        ]),
);

writeFileSync(
    output,
    `${JSON.stringify(
        {
            source: 'GeoNames postal codes (download.geonames.org/export/zip)',
            license: 'CC BY 4.0',
            country,
            codes: sorted,
        },
        null,
        0,
    )}\n`,
);
