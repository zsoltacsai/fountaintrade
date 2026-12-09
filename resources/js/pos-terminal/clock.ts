export const WINDOW_MS = 12 * 60 * 60 * 1000;
export function windowMs(hours: number | null | undefined): number {
    return typeof hours === 'number' && Number.isFinite(hours) && hours > 0
        ? hours * 60 * 60 * 1000
        : WINDOW_MS;
}

export const CLOCK_BACK_TOLERANCE_MS = 60 * 1000;
export const WARNING_MS = 60 * 60 * 1000;

export type Contact = {
    serverMs: number;
    deviceMs: number;
};

export type LockState =
    | { kind: 'never' }
    | { kind: 'open'; remainingMs: number; warning: boolean }
    | { kind: 'expired' }
    | { kind: 'clock_back' };

export function lockState(
    contact: Contact | null,
    nowMs: number,
    windowLengthMs: number = WINDOW_MS,
): LockState {
    if (contact === null) {
        return { kind: 'never' };
    }

    if (nowMs < contact.deviceMs - CLOCK_BACK_TOLERANCE_MS) {
        return { kind: 'clock_back' };
    }

    const remainingMs = windowLengthMs - (nowMs - contact.deviceMs);

    if (remainingMs <= 0) {
        return { kind: 'expired' };
    }

    return { kind: 'open', remainingMs, warning: remainingMs <= WARNING_MS };
}

export function canSell(state: LockState): boolean {
    return state.kind === 'open';
}

export function formatRemaining(remainingMs: number): string {
    const totalMinutes = Math.max(0, Math.floor(remainingMs / 60000));
    const hours = Math.floor(totalMinutes / 60);
    const minutes = totalMinutes % 60;

    return `${hours}:${String(minutes).padStart(2, '0')}`;
}
