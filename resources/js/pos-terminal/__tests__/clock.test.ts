import { describe, expect, it } from 'vite-plus/test';
import {
    canSell,
    formatRemaining,
    lockState,
    WINDOW_MS,
    windowMs,
} from '../clock';

const contact = { serverMs: 1_000_000, deviceMs: 1_000_000 };

describe('twelve hour lock', () => {
    it('is closed before the first contact', () => {
        expect(lockState(null, 5)).toEqual({ kind: 'never' });
        expect(canSell(lockState(null, 5))).toBe(false);
    });

    it('is open inside the window and counts down', () => {
        const state = lockState(contact, contact.deviceMs + 3600_000);

        expect(state).toEqual({
            kind: 'open',
            remainingMs: WINDOW_MS - 3600_000,
            warning: false,
        });
        expect(canSell(state)).toBe(true);
    });

    it('warns in the last hour', () => {
        const state = lockState(
            contact,
            contact.deviceMs + WINDOW_MS - 1800_000,
        );

        expect(state).toEqual({
            kind: 'open',
            remainingMs: 1800_000,
            warning: true,
        });
    });

    it('locks at and after twelve hours', () => {
        expect(lockState(contact, contact.deviceMs + WINDOW_MS)).toEqual({
            kind: 'expired',
        });
        expect(
            canSell(lockState(contact, contact.deviceMs + WINDOW_MS + 1)),
        ).toBe(false);
    });

    it('locks when the clock jumped back before the last contact', () => {
        expect(lockState(contact, contact.deviceMs - 10 * 60_000)).toEqual({
            kind: 'clock_back',
        });
    });

    it('tolerates a small backwards adjustment', () => {
        expect(lockState(contact, contact.deviceMs - 30_000).kind).toBe('open');
    });

    it('formats the remaining time as hours and minutes', () => {
        expect(formatRemaining(WINDOW_MS)).toBe('12:00');
        expect(formatRemaining(61 * 60_000)).toBe('1:01');
        expect(formatRemaining(-5)).toBe('0:00');
    });

    it('uses the window the server reports for the device', () => {
        const sixHours = windowMs(6);

        expect(sixHours).toBe(6 * 3600_000);
        expect(
            lockState(contact, contact.deviceMs + 5 * 3600_000, sixHours),
        ).toMatchObject({ kind: 'open', remainingMs: 3600_000 });
        expect(
            lockState(contact, contact.deviceMs + 6 * 3600_000, sixHours),
        ).toEqual({ kind: 'expired' });
    });

    it('falls back to twelve hours without a usable server value', () => {
        expect(windowMs(undefined)).toBe(WINDOW_MS);
        expect(windowMs(0)).toBe(WINDOW_MS);
        expect(windowMs(Number.NaN)).toBe(WINDOW_MS);
    });
});
