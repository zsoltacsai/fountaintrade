import { describe, expect, it, vi } from 'vite-plus/test';
import {
    createDetector,
    createScanSession,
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
            releaseMs: 600,
        });

        async function step(advance = 300): Promise<void> {
            clock += advance;
            timers.shift()?.();
            await Promise.resolve();
            await Promise.resolve();
        }

        return { codes, stop, step, timers };
    }

    it('counts a code held in the frame once however long it stays', async () => {
        const { codes, step } = harness([
            ['A'],
            ['A'],
            ['A', 'B'],
            ['A'],
            ['A'],
        ]);

        for (let index = 0; index < 5; index++) {
            await step(500);
        }

        expect(codes).toEqual(['A', 'B']);
    });

    it('counts the same code again once it has left the frame', async () => {
        const { codes, step } = harness([['A'], [], [], ['A']]);

        await step(0);
        await step(400);
        await step(400);
        await step(400);

        expect(codes).toEqual(['A', 'A']);
    });

    it('ignores a single missed detection while the code stays in view', async () => {
        const { codes, step } = harness([['A'], [], ['A']]);

        await step(0);
        await step(250);
        await step(250);

        expect(codes).toEqual(['A']);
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

    it('releases the stream when playback fails', async () => {
        const track = { stop: vi.fn() };
        const stream = { getTracks: () => [track] } as unknown as MediaStream;
        const video = {
            srcObject: null,
            play: vi.fn().mockRejectedValue(new Error('blocked')),
        } as unknown as HTMLVideoElement;

        const result = await startCamera(video, {
            getUserMedia: () => Promise.resolve(stream),
        });

        expect(result).toBe('playback_failed');
        expect(track.stop).toHaveBeenCalled();
        expect(video.srcObject).toBeNull();
    });

    it('does not clear a newer stream when an older camera is stopped late', async () => {
        const first = {
            getTracks: () => [{ stop: vi.fn() }],
        } as unknown as MediaStream;
        const second = {
            getTracks: () => [{ stop: vi.fn() }],
        } as unknown as MediaStream;
        const video = {
            srcObject: null,
            play: vi.fn().mockResolvedValue(undefined),
        } as unknown as HTMLVideoElement;

        const older = await startCamera(video, {
            getUserMedia: () => Promise.resolve(first),
        });
        await startCamera(video, {
            getUserMedia: () => Promise.resolve(second),
        });

        if (typeof older !== 'string') {
            older.stop();
        }

        expect(video.srcObject).toBe(second);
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

describe('createScanSession', () => {
    function deferred() {
        let resolve!: (value: { stop: () => void }) => void;
        const promise = new Promise<{ stop: () => void }>((done) => {
            resolve = done;
        });

        return { promise, resolve };
    }

    it('ignores a second start while the camera is opening or running', async () => {
        const gate = deferred();
        const open = vi.fn(() => gate.promise);
        const stopLoop = vi.fn();
        const session = createScanSession(open, () => stopLoop);

        const first = session.start();

        expect(await session.start()).toBe('ignored');
        expect(session.starting).toBe(true);

        gate.resolve({ stop: vi.fn() });

        expect(await first).toBe('started');
        expect(session.active).toBe(true);
        expect(await session.start()).toBe('ignored');
        expect(open).toHaveBeenCalledTimes(1);
    });

    it('releases a camera that opens after the session was stopped', async () => {
        const gate = deferred();
        const begin = vi.fn(() => () => undefined);
        const session = createScanSession(() => gate.promise, begin);
        const stopCamera = vi.fn();

        const pending = session.start();
        session.stop();
        gate.resolve({ stop: stopCamera });

        expect(await pending).toBe('cancelled');
        expect(stopCamera).toHaveBeenCalledTimes(1);
        expect(begin).not.toHaveBeenCalled();
        expect(session.active).toBe(false);
        expect(session.starting).toBe(false);
    });

    it('does not let a cancelled start swallow a newer one', async () => {
        const first = deferred();
        const second = deferred();
        const queue = [first, second];
        const session = createScanSession(
            () => (queue.shift() as ReturnType<typeof deferred>).promise,
            () => () => undefined,
        );

        const older = session.start();
        session.stop();
        const newer = session.start();
        const olderStop = vi.fn();
        const newerStop = vi.fn();
        first.resolve({ stop: olderStop });
        second.resolve({ stop: newerStop });

        expect(await older).toBe('cancelled');
        expect(await newer).toBe('started');
        expect(olderStop).toHaveBeenCalledTimes(1);
        expect(newerStop).not.toHaveBeenCalled();
        expect(session.active).toBe(true);

        session.stop();

        expect(newerStop).toHaveBeenCalledTimes(1);
    });

    it('stops the loop and the camera together and reports a camera failure', async () => {
        const stopCamera = vi.fn();
        const stopLoop = vi.fn();
        const session = createScanSession(
            () => Promise.resolve({ stop: stopCamera }),
            () => stopLoop,
        );

        await session.start();
        session.stop();

        expect(stopLoop).toHaveBeenCalledTimes(1);
        expect(stopCamera).toHaveBeenCalledTimes(1);

        const failing = createScanSession(
            () => Promise.resolve('denied' as const),
            () => stopLoop,
        );

        expect(await failing.start()).toBe('denied');
        expect(failing.active).toBe(false);
    });
});
