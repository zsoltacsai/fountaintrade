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
    releaseMs?: number;
};

export function startScanLoop(options: ScanLoop): () => void {
    const now = options.now ?? (() => Date.now());
    const schedule =
        options.schedule ?? ((callback, delay) => setTimeout(callback, delay));
    const cancel =
        options.cancel ??
        ((handle) => clearTimeout(handle as ReturnType<typeof setTimeout>));
    const interval = options.intervalMs ?? 250;
    const release = options.releaseMs ?? 600;
    const lastSeen = new Map<string, number>();
    let stopped = false;
    let handle: unknown = null;

    const tick = async (): Promise<void> => {
        try {
            const found = await options.detector.detect(options.video);

            if (stopped) {
                return;
            }

            const at = now();
            const visible = new Set<string>();

            for (const code of found) {
                const value = code.rawValue.trim();

                if (value === '') {
                    continue;
                }

                visible.add(value);

                if (!lastSeen.has(value)) {
                    options.onCode(value);
                }

                lastSeen.set(value, at);
            }

            for (const [value, seenAt] of lastSeen) {
                if (!visible.has(value) && at - seenAt >= release) {
                    lastSeen.delete(value);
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

export type CameraFailure = 'denied' | 'unavailable' | 'playback_failed';

export async function startCamera(
    video: HTMLVideoElement,
    media: Pick<MediaDevices, 'getUserMedia'> = navigator.mediaDevices,
): Promise<{ stop: () => void } | CameraFailure> {
    let stream: MediaStream;

    try {
        stream = await media.getUserMedia({
            video: { facingMode: 'environment' },
            audio: false,
        });
    } catch (error) {
        return error instanceof DOMException &&
            (error.name === 'NotAllowedError' || error.name === 'SecurityError')
            ? 'denied'
            : 'unavailable';
    }

    const release = (): void => {
        stream.getTracks().forEach((track) => track.stop());

        if (video.srcObject === stream) {
            video.srcObject = null;
        }
    };

    try {
        video.srcObject = stream;
        await video.play();
    } catch {
        release();

        return 'playback_failed';
    }

    return { stop: release };
}

export type ScanStart = 'started' | 'ignored' | 'cancelled' | CameraFailure;

export type ScanSession = {
    readonly starting: boolean;
    readonly active: boolean;
    start(): Promise<ScanStart>;
    stop(): void;
};

export function createScanSession(
    open: () => Promise<{ stop: () => void } | CameraFailure>,
    begin: () => () => void,
): ScanSession {
    let token = 0;
    let starting = false;
    let camera: { stop: () => void } | null = null;
    let loop: (() => void) | null = null;

    return {
        get starting() {
            return starting;
        },
        get active() {
            return camera !== null;
        },
        async start() {
            if (starting || camera !== null) {
                return 'ignored';
            }

            starting = true;
            const mine = ++token;
            const opened = await open();

            if (mine !== token) {
                if (typeof opened !== 'string') {
                    opened.stop();
                }

                return 'cancelled';
            }

            starting = false;

            if (typeof opened === 'string') {
                return opened;
            }

            camera = opened;
            loop = begin();

            return 'started';
        },
        stop() {
            token++;
            starting = false;
            loop?.();
            camera?.stop();
            loop = null;
            camera = null;
        },
    };
}
