import { describe, expect, it } from 'vitest';

const pages = import.meta.glob<string>('./**/*.vue', {
    query: '?raw',
    import: 'default',
    eager: true,
});
const shared = [
    'PageSection',
    'PageContainer',
    'NativeSelect',
    'FormGrid',
    'ActionLinkBar',
    'ActionLink',
];

describe('shared layout components on pages', () => {
    it('finds the page sources', () => {
        expect(Object.keys(pages).length).toBeGreaterThan(50);
    });

    it.each(shared)('every page using <%s> imports it', (name) => {
        const importPattern = new RegExp(
            `import ${name} from '@/components/${name}\\.vue'`,
        );
        const missing = Object.entries(pages)
            .filter(
                ([, source]) =>
                    source.includes(`<${name}`) && !importPattern.test(source),
            )
            .map(([file]) => file);

        expect(missing).toEqual([]);
    });
});
