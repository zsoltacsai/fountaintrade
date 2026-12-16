import { describe, expect, it } from 'vitest';
import {
    importStepByStatus,
    mappingPayload,
    missingRequiredFields,
    wizardStep,
    wizardStepNumber,
} from '@/lib/importWizard';
import type { WizardStep } from '@/lib/importWizard';

const languageFiles = import.meta.glob<string>(
    '../../../modules/Import/lang/en/import.php',
    { query: '?raw', import: 'default', eager: true },
);

const byName = (a: string, b: string): number => a.localeCompare(b);

const cases: [string, WizardStep, number][] = [
    ['uploaded', 'columns', 2],
    ['mapped', 'check', 3],
    ['validating', 'check', 3],
    ['validation_failed', 'check', 3],
    ['validated', 'start', 4],
    ['dry_running', 'start', 4],
    ['dry_run_done', 'start', 4],
    ['queued', 'progress', 5],
    ['running', 'progress', 5],
    ['reverting', 'progress', 5],
    ['completed', 'result', 5],
    ['completed_with_errors', 'result', 5],
    ['failed', 'result', 5],
    ['cancelled', 'result', 5],
    ['reverted', 'result', 5],
    ['partially_reverted', 'result', 5],
    ['expired', 'expired', 0],
];

describe('wizardStep', () => {
    it.each(cases)('maps %s to the %s step (%d)', (status, step, number) => {
        expect(wizardStep(status)).toBe(step);
        expect(wizardStepNumber(step)).toBe(number);
    });

    it('covers every import status the module translates', () => {
        const source = Object.values(languageFiles)[0] ?? '';
        const block = source.match(/'status' => \[([\s\S]*?)\n {4}\],/);
        const translated = [...(block?.[1] ?? '').matchAll(/'(\w+)' =>/g)].map(
            (match) => match[1],
        );

        expect(translated.length).toBeGreaterThan(10);
        expect([...translated].sort(byName)).toEqual(
            Object.keys(importStepByStatus).sort(byName),
        );
    });

    it('returns to the columns step while the columns are edited', () => {
        expect(wizardStep('validated', true)).toBe('columns');
        expect(wizardStep('mapped', true)).toBe('columns');
    });

    it('never treats a running or reverting import as finished', () => {
        for (const status of ['queued', 'running', 'reverting']) {
            expect(wizardStep(status)).toBe('progress');
        }
    });

    it('falls back to the result step for an unknown status', () => {
        expect(wizardStep('something_new')).toBe('result');
    });
});

describe('mapping helpers', () => {
    const fields = [
        { key: 'sku', required: true },
        { key: 'name', required: true },
        { key: 'note', required: false },
    ];

    it('sends the chosen column index or null for every field', () => {
        expect(
            mappingPayload(fields, { sku: '0', name: '2', note: '' }),
        ).toEqual({ sku: 0, name: 2, note: null });
        expect(mappingPayload(fields, {})).toEqual({
            sku: null,
            name: null,
            note: null,
        });
    });

    it('lists the required fields without a column', () => {
        expect(
            missingRequiredFields(fields, { sku: '1', name: '', note: '' }),
        ).toEqual([{ key: 'name', required: true }]);
        expect(missingRequiredFields(fields, { sku: '0', name: '1' })).toEqual(
            [],
        );
    });
});
