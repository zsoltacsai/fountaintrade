import { describe, expect, it, vi } from 'vitest';
import {
    checkDownload,
    createExport,
    downloadUrl,
    isActive,
    listExports,
    typesFor,
    validateRange,
    withExpiry,
} from '@/lib/ownExports';
import type { OwnExport } from '@/lib/ownExports';

const row: OwnExport = {
    id: 5,
    type: 'pdf_bundle',
    status: 'queued',
    range_kind: 'date',
    from: '2026-01-01',
    to: '2026-01-31',
    document_count: null,
    failed_count: null,
    bytes: null,
    sha256: null,
    error_code: null,
    include_private_buyer_data: null,
    created_at: '2026-12-17T10:00:00Z',
    completed_at: null,
    expires_at: null,
    downloadable: false,
};

function respond(status: number, body: unknown = {}): typeof fetch {
    return vi.fn(async () => ({
        status,
        ok: status >= 200 && status < 300,
        json: async () => body,
    })) as unknown as typeof fetch;
}

describe('own export helpers', () => {
    it('builds the download url', () => {
        expect(downloadUrl(12)).toBe('/app/invoicing/own/exports/12/download');
    });

    it('treats only queued and running exports as active', () => {
        expect(isActive('queued')).toBe(true);
        expect(isActive('running')).toBe(true);
        expect(isActive('ready')).toBe(false);
        expect(isActive('failed')).toBe(false);
        expect(isActive('expired')).toBe(false);
    });

    it('limits the types by permission', () => {
        expect(typesFor({ audit: true, pdf: true })).toEqual([
            'tax_audit',
            'pdf_bundle',
        ]);
        expect(typesFor({ audit: false, pdf: true })).toEqual(['pdf_bundle']);
        expect(typesFor({ audit: true, pdf: false })).toEqual(['tax_audit']);
        expect(typesFor({ audit: false, pdf: false })).toEqual([]);
    });

    it('validates date ranges', () => {
        expect(validateRange('date', '2026-01-01', '2026-01-31')).toBeNull();
        expect(validateRange('date', '2026-01-31', '2026-01-31')).toBeNull();
        expect(validateRange('date', '', '2026-01-31')).toBe('incomplete');
        expect(validateRange('date', '2026-02-01', '2026-01-31')).toBe('order');
        expect(validateRange('date', '2026-1-1', '2026-01-31')).toBe('format');
        expect(validateRange('date', '2026-02-30', '2026-03-01')).toBe(
            'format',
        );
    });

    it('validates number ranges only for presence', () => {
        expect(validateRange('number', 'INV-1', 'INV-9')).toBeNull();
        expect(validateRange('number', 'INV-1', '  ')).toBe('incomplete');
    });
});

describe('listExports', () => {
    it('returns the rows', async () => {
        const result = await listExports(respond(200, { data: [row] }));

        expect(result).toEqual({
            kind: 'ok',
            exports: [row],
            includePrivateBuyerDataDefault: true,
        });
    });

    it('reads the default of the buyer data switch from the meta', async () => {
        const result = await listExports(
            respond(200, {
                data: [],
                meta: { include_private_buyer_data_default: false },
            }),
        );

        expect(result).toMatchObject({
            kind: 'ok',
            includePrivateBuyerDataDefault: false,
        });
    });

    it('reports unavailable for 403 and 404', async () => {
        expect(await listExports(respond(404))).toEqual({
            kind: 'unavailable',
        });
        expect(await listExports(respond(403))).toEqual({
            kind: 'unavailable',
        });
    });

    it('reports an error for other failures and network errors', async () => {
        expect(await listExports(respond(500))).toEqual({ kind: 'error' });
        const failing = vi.fn(async () => {
            throw new Error('offline');
        }) as unknown as typeof fetch;
        expect(await listExports(failing)).toEqual({ kind: 'error' });
    });
});

describe('createExport', () => {
    const payload = {
        type: 'pdf_bundle' as const,
        range_kind: 'date' as const,
        from: '2026-01-01',
        to: '2026-01-31',
    };

    it('posts JSON with the xsrf token', async () => {
        const impl = respond(202, { data: row });

        const result = await createExport(
            payload,
            'a=1; XSRF-TOKEN=tok%3D; b=2',
            impl,
        );

        expect(result).toEqual({ kind: 'ok', export: row });
        const call = (impl as unknown as ReturnType<typeof vi.fn>).mock
            .calls[0] as [string, RequestInit];
        expect(call[0]).toBe('/app/invoicing/own/exports');
        expect(call[1].method).toBe('POST');
        expect(
            (call[1].headers as Record<string, string>)['X-XSRF-TOKEN'],
        ).toBe('tok=');
        expect(JSON.parse(call[1].body as string)).toEqual(payload);
    });

    it('omits the token header when there is no cookie', async () => {
        const impl = respond(202, { data: row });

        await createExport(payload, '', impl);

        const call = (impl as unknown as ReturnType<typeof vi.fn>).mock
            .calls[0] as [string, RequestInit];
        expect(
            (call[1].headers as Record<string, string>)['X-XSRF-TOKEN'],
        ).toBeUndefined();
    });

    it('maps the server validation message', async () => {
        const result = await createExport(
            payload,
            '',
            respond(422, { errors: { export: ['Already running'] } }),
        );

        expect(result).toEqual({ kind: 'invalid', message: 'Already running' });
    });

    it('falls back to the first field error', async () => {
        const result = await createExport(
            payload,
            '',
            respond(422, { errors: { from: ['Bad'] } }),
        );

        expect(result).toEqual({ kind: 'invalid', message: 'Bad' });
    });

    it('maps throttling, refusal and failures', async () => {
        expect(await createExport(payload, '', respond(429))).toEqual({
            kind: 'throttled',
        });
        expect(await createExport(payload, '', respond(403))).toEqual({
            kind: 'forbidden',
        });
        expect(await createExport(payload, '', respond(404))).toEqual({
            kind: 'forbidden',
        });
        expect(await createExport(payload, '', respond(500))).toEqual({
            kind: 'error',
        });
    });
});

describe('withExpiry', () => {
    it('marks a ready export that can no longer be downloaded as expired', () => {
        expect(withExpiry({ ...row, status: 'ready' }).status).toBe('expired');
        expect(
            withExpiry({ ...row, status: 'ready', downloadable: true }).status,
        ).toBe('ready');
        expect(withExpiry({ ...row, status: 'failed' }).status).toBe('failed');
    });
});

describe('checkDownload', () => {
    const ready = { ...row, status: 'ready' as const, downloadable: true };

    it('allows a downloadable export', async () => {
        const impl = respond(200, { data: ready });

        expect(await checkDownload(5, impl)).toEqual({ kind: 'ok' });
        const call = (impl as unknown as ReturnType<typeof vi.fn>).mock
            .calls[0] as [string];
        expect(call[0]).toBe('/app/invoicing/own/exports/5');
    });

    it('reports an export that is no longer downloadable as expired', async () => {
        expect(
            await checkDownload(
                5,
                respond(200, { data: { ...ready, downloadable: false } }),
            ),
        ).toEqual({ kind: 'expired' });
    });

    it('reports an export that is still being prepared as not ready', async () => {
        expect(
            await checkDownload(
                5,
                respond(200, {
                    data: { ...row, status: 'running', downloadable: false },
                }),
            ),
        ).toEqual({ kind: 'not_ready' });
    });

    it('maps the statuses of the server', async () => {
        expect(await checkDownload(5, respond(410))).toEqual({
            kind: 'expired',
        });
        expect(await checkDownload(5, respond(409))).toEqual({
            kind: 'not_ready',
        });
        expect(await checkDownload(5, respond(404))).toEqual({
            kind: 'unavailable',
        });
        expect(await checkDownload(5, respond(403))).toEqual({
            kind: 'unavailable',
        });
        expect(await checkDownload(5, respond(500))).toEqual({
            kind: 'error',
        });
    });
});
