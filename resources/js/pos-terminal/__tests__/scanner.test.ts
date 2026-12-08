import { describe, expect, it, vi } from 'vite-plus/test';
import {
    createDetector,
    scannerSupported,
    startCamera,
    startScanLoop,
} from '../scanner';
import type { DetectorLike } from '../scanner';

describe('scannerSupported', () => {
    it('needs both a barcode detector and camera access', () => {
        expect(scannerSupported({})).toBe(false);
        expect(scannerSupported({ BarcodeDetector: class {} })).toBe(false);
        expect(
            scannerSupported({
                BarcodeDetector: class {},
                navigator: { mediaDevices: { getUserMedia: () => undefined } },
            }),
        ).toBe(true);
    });
});

describe('createDetector', () => {
    it('returns null without a constructor or when it throws', () => {
        expect(createDetector(undefined)).toBeNull();
        expect(
            createDetector(function broken() {
                throw new Error('unsupported');
            }),
        ).toBeNull();
        expect(createDetector(class {})).not.toBeNull();
    });
});

describe('startScanLoop', () => {
    function harness(detections: string[][]) {
        const timers: (() => void)[] = [];
        let clock = 0;
        let call = 0;
        const detector: DetectorLike = {
            detect: () =>
                Promise.resolve(
                    (detections[call++] ?? []).map((rawValue) => ({
                        rawValue,
                    })),
                ),
        };
        const codes: string[] = [];
        const stop = startScanLoop({
            video: {} as CanvasImageSource,
            detector,
            onCode: (code) => codes.push(code),
            now: () => clock,
            schedule: (callback) => {
                timers.push(callback);

                return timers.length;
            },
            cancel: () => undefined,
            cooldownMs: 1000,
        });

        async function step(advance = 300): Promise<void> {
            clock += advance;
            timers.shift()?.();
            await Promise.resolve();
            await Promise.resolve();
        }

        return { codes, stop, step, timers };
    }

    it('reports a code once during the cooldown and again after it', async () => {
        const { codes, step } = harness([['A'], ['A'], ['A', 'B'], ['A']]);

        await step(0);
        await step(300);
        await step(300);
        await step(1000);

        expect(codes).toEqual(['A', 'B', 'A']);
    });

    it('stops scheduling after stop and survives detector errors', async () => {
        const { codes, step, stop, timers } = harness([['A']]);

        await step(0);
        stop();
        const pending = timers.length;
        await step(300);

        expect(codes).toEqual(['A']);
        expect(timers.length).toBeLessThanOrEqual(pending);
    });

    it('ignores a failing detector', async () => {
        const onCode = vi.fn();
        const timers: (() => void)[] = [];

        startScanLoop({
            video: {} as CanvasImageSource,
            detector: { detect: () => Promise.reject(new Error('boom')) },
            onCode,
            schedule: (callback) => timers.push(callback),
            cancel: () => undefined,
        });

        timers.shift()?.();
        await Promise.resolve();
        await Promise.resolve();

        expect(onCode).not.toHaveBeenCalled();
        expect(timers.length).toBe(1);
    });
});

describe('startCamera', () => {
    it('attaches the stream and releases it on stop', async () => {
        const track = { stop: vi.fn() };
        const stream = { getTracks: () => [track] } as unknown as MediaStream;
        const video = {
            srcObject: null,
            play: vi.fn().mockResolvedValue(undefined),
        } as unknown as HTMLVideoElement;

        const camera = await startCamera(video, {
            getUserMedia: () => Promise.resolve(stream),
        });

        expect(video.srcObject).toBe(stream);
        expect(camera).toHaveProperty('stop');

        if (typeof camera !== 'string') {
            camera.stop();
        }

        expect(track.stop).toHaveBeenCalled();
        expect(video.srcObject).toBeNull();
    });

    it('tells a denied permission from an unavailable camera', async () => {
        const video = {} as HTMLVideoElement;

        expect(
            await startCamera(video, {
                getUserMedia: () =>
                    Promise.reject(new DOMException('no', 'NotAllowedError')),
            }),
        ).toBe('denied');
        expect(
            await startCamera(video, {
                getUserMedia: () => Promise.reject(new Error('none')),
            }),
        ).toBe('unavailable');
    });
});
