import fs from 'node:fs';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

const pagesDir = path.resolve(import.meta.dirname);
const shared = ['PageSection', 'PageContainer', 'NativeSelect', 'FormGrid'];

function vueFiles(dir: string): string[] {
    return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
        const full = path.join(dir, entry.name);

        if (entry.isDirectory()) {
            return vueFiles(full);
        }

        return entry.name.endsWith('.vue') ? [full] : [];
    });
}

describe('shared layout components on pages', () => {
    const files = vueFiles(pagesDir);

    it.each(shared)('every page using <%s> imports it', (name) => {
        const missing = files.filter((file) => {
            const source = fs.readFileSync(file, 'utf8');

            return (
                source.includes(`<${name}`) &&
                !new RegExp(
                    `import ${name} from '@/components/${name}\\.vue'`,
                ).test(source)
            );
        });

        expect(missing.map((file) => path.relative(pagesDir, file))).toEqual(
            [],
        );
    });
});
