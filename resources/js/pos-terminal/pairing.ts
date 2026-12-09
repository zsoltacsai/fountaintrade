import type { TerminalStorage } from './storage';
import type { Credentials, DeviceInfo } from './types';

export type PairingOutcome =
    | { kind: 'paired'; credentials: Credentials; reset: boolean }
    | { kind: 'other_device_pending' };

export async function applyPairing(
    storage: TerminalStorage,
    token: string,
    device: DeviceInfo,
): Promise<PairingOutcome> {
    const previous = await storage.getMeta('credentials');
    let reset = false;

    if (previous !== undefined && previous.device.id !== device.id) {
        const hasPending = (await storage.allDocuments()).some(
            (document) => document.status === 'pending',
        );

        if (hasPending) {
            return { kind: 'other_device_pending' };
        }

        await storage.clearAll();
        reset = true;
    }

    const counters = await storage.getMeta('counters');

    await storage.setMeta('counters', {
        serial: Math.max(counters?.serial ?? 0, device.last_receipt_serial),
        sequence: counters?.sequence ?? 0,
    });

    const credentials = { token, device };

    await storage.setMeta('credentials', credentials);

    return { kind: 'paired', credentials, reset };
}

export function normalizePairingCode(raw: string): string {
    return raw
        .replace(/[^A-Za-z0-9]/g, '')
        .toUpperCase()
        .slice(0, 8);
}
