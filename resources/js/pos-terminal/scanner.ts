export type DetectedCode = { rawValue: string };

export type DetectorLike = {
    detect(source: CanvasImageSource): Promise<DetectedCode[]>;
};

type DetectorConstructor = new (options?: {
    formats?: string[];
}) => DetectorLike;

const FORMATS = [
    'ean_13',
    'ean_8',
    'upc_a',
    'upc_e',
    'code_128',
    'code_39',
    'qr_code',
];

export function scannerSupported(
    env: {
        BarcodeDetector?: unknown;
        navigator?: { mediaDevices?: { getUserMedia?: unknown } };
    } = globalThis as never,
): boolean {
    return (
        typeof env.BarcodeDetector === 'function' &&
        typeof env.navigator?.mediaDevices?.getUserMedia === 'function'
    );
}

export function createDetector(
    constructor: unknown = (globalThis as { BarcodeDetector?: unknown })
        .BarcodeDetector,
): DetectorLike | null {
    if (typeof constructor !== 'function') {
        return null;
    }

    try {
        return new (constructor as DetectorConstructor)({ formats: FORMATS });
    } catch {
        return null;
    }
}

export type ScanLoop = {
    video: CanvasImageSource;
    detector: DetectorLike;
    onCode: (code: string) => void;
    now?: () => number;
    schedule?: (callback: () => void, delay: number) => unknown;
    cancel?: (handle: unknown) => void;
    intervalMs?: number;
    cooldownMs?: number;
};

export function startScanLoop(options: ScanLoop): () => void {
    const now = options.now ?? (() => Date.now());
    const schedule =
        options.schedule ?? ((callback, delay) => setTimeout(callback, delay));
    const cancel =
        options.cancel ??
        ((handle) => clearTimeout(handle as ReturnType<typeof setTimeout>));
    const interval = options.intervalMs ?? 250;
    const cooldown = options.cooldownMs ?? 1500;
    const lastSeen = new Map<string, number>();
    let stopped = false;
    let handle: unknown = null;

    const tick = async (): Promise<void> => {
        try {
            const found = await options.detector.detect(options.video);

            for (const code of found) {
                const value = code.rawValue.trim();
                const previous = lastSeen.get(value);

                if (
                    value !== '' &&
                    (previous === undefined || now() - previous >= cooldown)
                ) {
                    lastSeen.set(value, now());
                    options.onCode(value);
                }
            }
        } catch {
            return;
        } finally {
            if (!stopped) {
                handle = schedule(() => void tick(), interval);
            }
        }
    };

    handle = schedule(() => void tick(), 0);

    return () => {
        stopped = true;

        if (handle !== null) {
            cancel(handle);
        }
    };
}

export type CameraFailure = 'denied' | 'unavailable';

export async function startCamera(
    video: HTMLVideoElement,
    media: Pick<MediaDevices, 'getUserMedia'> = navigator.mediaDevices,
): Promise<{ stop: () => void } | CameraFailure> {
    try {
        const stream = await media.getUserMedia({
            video: { facingMode: 'environment' },
            audio: false,
        });

        video.srcObject = stream;
        await video.play();

        return {
            stop: () => {
                stream.getTracks().forEach((track) => track.stop());
                video.srcObject = null;
            },
        };
    } catch (error) {
        return error instanceof DOMException &&
            (error.name === 'NotAllowedError' || error.name === 'SecurityError')
            ? 'denied'
            : 'unavailable';
    }
}
