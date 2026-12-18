import { describe, expect, it } from 'vitest';
import {
    categoryLabelKeys,
    failedRunMessage,
    incomingSyncState,
    toMoney,
    vatLabelKeys,
    vatRatePercent,
} from '@/lib/incomingInvoices';
import type {
    IncomingSyncRun,
    IncomingSyncStatus,
} from '@/lib/incomingInvoices';

function run(overrides: Partial<IncomingSyncRun> = {}): IncomingSyncRun {
    return {
        run_id: 'R1',
        window_from: '2026-12-01',
        window_to: '2026-12-18',
        status: 'ok',
        stored: 1,
        updated: 0,
        failed_invoices: 0,
        error_code: null,
        error_message: null,
        ...overrides,
    };
}

function status(
    runs: IncomingSyncRun[],
    lastOkAt: string | null = '2026-12-18T10:00:00Z',
): IncomingSyncStatus {
    return {
        environment: 'test',
        invoices: 1,
        pending_details: 0,
        unreadable: 0,
        next_start: '2026-12-16',
        last_ok_at: lastOkAt,
        runs,
    };
}

describe('incomingSyncState', () => {
    it('reports a setup issue before anything else', () => {
        expect(incomingSyncState(status([run()]), 'credentials_missing')).toBe(
            'credentials_missing',
        );
        expect(
            incomingSyncState(status([run()]), 'environment_unavailable'),
        ).toBe('environment_unavailable');
    });

    it('is never before the first run', () => {
        expect(incomingSyncState(status([], null), null)).toBe('never');
    });

    it('is ok after a successful run', () => {
        expect(incomingSyncState(status([run()]), null)).toBe('ok');
    });

    it('is running while any window of the latest run runs', () => {
        expect(
            incomingSyncState(
                status([
                    run({ status: 'running' }),
                    run({ status: 'ok', window_from: '2026-11-01' }),
                ]),
                null,
            ),
        ).toBe('running');
    });

    it('recognises the missing query right', () => {
        expect(
            incomingSyncState(
                status([
                    run({
                        status: 'failed',
                        error_code: 'INVALID_USER_RELATION',
                    }),
                ]),
                null,
            ),
        ).toBe('missing_right');
    });

    it('reports any other failure with its message', () => {
        const failed = status([
            run({
                status: 'failed',
                error_code: 'NAV_OUTAGE',
                error_message: 'NAV is down',
            }),
        ]);

        expect(incomingSyncState(failed, null)).toBe('failed');
        expect(failedRunMessage(failed)).toBe('NAV is down');
    });

    it('ignores failures of an older run once a newer run succeeded', () => {
        expect(
            incomingSyncState(
                status([
                    run({ run_id: 'R2' }),
                    run({ run_id: 'R1', status: 'failed', error_code: 'X' }),
                ]),
                null,
            ),
        ).toBe('ok');
    });
});

describe('formatting helpers', () => {
    it('builds a money value only for an amount', () => {
        expect(toMoney(null, 'HUF', 0)).toBeNull();
        expect(toMoney(1270, 'EUR', 2)).toEqual({
            amount: 1270,
            currency: 'EUR',
            fractionDigits: 2,
        });
    });

    it('prints VAT rates from basis points', () => {
        expect(vatRatePercent(2700)).toBe('27%');
        expect(vatRatePercent(500)).toBe('5%');
        expect(vatRatePercent(1850)).toBe('18.5%');
    });

    it('maps every stored VAT label and category to a translation key', () => {
        expect(Object.keys(vatLabelKeys).sort()).toEqual(
            [
                'amount_mismatch',
                'content',
                'exemption',
                'margin_scheme',
                'no_charge',
                'out_of_scope',
                'reverse_charge',
            ].sort(),
        );
        expect(Object.keys(categoryLabelKeys).sort()).toEqual([
            'modify',
            'normal',
            'storno',
        ]);
    });
});
