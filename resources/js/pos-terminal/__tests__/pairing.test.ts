import { describe, expect, it } from 'vite-plus/test';
import { applyPairing, normalizePairingCode } from '../pairing';
import type { DeviceInfo, SaleDocument } from '../types';
import { memoryStorage } from './memoryStorage';

function deviceInfo(id: number, lastSerial = 0): DeviceInfo {
    return {
        id,
        number: id,
        name: `Till ${id}`,
        location_id: 1,
        receipt_prefix: `FT-D0${id}`,
        last_receipt_serial: lastSerial,
        window_hours: 12,
    };
}

function pendingSale(sequence: number): SaleDocument {
    return {
        kind: 'sale',
        client_uuid: `00000000-0000-4000-8000-00000000000${sequence}`,
        device_sequence: sequence,
        receipt_number: `FT-D01-00000${sequence}`,
        receipt_token: 'a'.repeat(64),
        created_at: '2026-12-08T10:00:00.000Z',
        status: 'pending',
        result: null,
        payload: {
            client_uuid: `00000000-0000-4000-8000-00000000000${sequence}`,
            device_sequence: sequence,
            receipt_number: `FT-D01-00000${sequence}`,
            receipt_token: 'a'.repeat(64),
            device_completed_at: '2026-12-08T10:00:00.000Z',
            payment_method: 'card',
            cash_received: null,
            note: null,
            lines: [],
        },
        view: {
            currency: 'HUF',
            fraction_digits: 0,
            lines: [],
            net: 0,
            vat: 0,
            gross: 0,
            rounding: 0,
            payable: 0,
            paid: 0,
            change: 0,
            payment_method: 'card',
        },
    };
}

describe('pairing', () => {
    it('keeps the queue and the counters when the same device is paired again after a revoke', async () => {
        const storage = memoryStorage();

        await applyPairing(storage, 'old-token', deviceInfo(1, 4));
        await storage.setMeta('counters', { serial: 9, sequence: 9 });
        await storage.putDocument(pendingSale(7));

        const outcome = await applyPairing(
            storage,
            'new-token',
            deviceInfo(1, 4),
        );

        expect(outcome).toMatchObject({ kind: 'paired', reset: false });
        expect((await storage.getMeta('credentials'))?.token).toBe('new-token');
        expect(await storage.getMeta('counters')).toEqual({
            serial: 9,
            sequence: 9,
        });
        expect(await storage.allDocuments()).toHaveLength(1);
    });

    it('raises the serial to what the server already saw', async () => {
        const storage = memoryStorage();

        await applyPairing(storage, 'token', deviceInfo(1, 12));

        expect(await storage.getMeta('counters')).toEqual({
            serial: 12,
            sequence: 0,
        });
    });

    it('refuses another device while unsent sales are waiting', async () => {
        const storage = memoryStorage();

        await applyPairing(storage, 'old-token', deviceInfo(1));
        await storage.putDocument(pendingSale(1));

        const outcome = await applyPairing(storage, 'new-token', deviceInfo(2));

        expect(outcome).toEqual({ kind: 'other_device_pending' });
        expect((await storage.getMeta('credentials'))?.token).toBe('old-token');
        expect(await storage.allDocuments()).toHaveLength(1);
    });

    it('starts clean when another device is paired and nothing is waiting', async () => {
        const storage = memoryStorage();

        await applyPairing(storage, 'old-token', deviceInfo(1, 5));

        const outcome = await applyPairing(storage, 'new-token', deviceInfo(2));

        expect(outcome).toMatchObject({ kind: 'paired', reset: true });
        expect(await storage.getMeta('counters')).toEqual({
            serial: 0,
            sequence: 0,
        });
    });
});

describe('pairing code input', () => {
    it('cleans a pasted code before the length limit cuts it', () => {
        expect(normalizePairingCode(' abcd-2345 ')).toBe('ABCD2345');
        expect(normalizePairingCode('ab cd 23 45 67')).toBe('ABCD2345');
        expect(normalizePairingCode('')).toBe('');
    });
});
