import { readXsrfToken } from '@/lib/posTill';

export type ExportType = 'tax_audit' | 'pdf_bundle';
export type RangeKind = 'date' | 'number';
export type ExportStatus =
    | 'queued'
    | 'running'
    | 'ready'
    | 'failed'
    | 'expired';

export type OwnExport = {
    id: number;
    type: ExportType;
    status: ExportStatus;
    range_kind: RangeKind;
    from: string;
    to: string;
    document_count: number | null;
    failed_count: number | null;
    bytes: number | null;
    sha256: string | null;
    error_code: string | null;
    include_private_buyer_data: boolean | null;
    created_at: string | null;
    completed_at: string | null;
    expires_at: string | null;
    downloadable: boolean;
};

export type ExportRequest = {
    type: ExportType;
    range_kind: RangeKind;
    from: string;
    to: string;
    include_private_buyer_data?: boolean;
};

export type ExportListResult =
    | {
          kind: 'ok';
          exports: OwnExport[];
          includePrivateBuyerDataDefault: boolean;
      }
    | { kind: 'unavailable' }
    | { kind: 'error' };

export type ExportCreateResult =
    | { kind: 'ok'; export: OwnExport }
    | { kind: 'invalid'; message: string | null }
    | { kind: 'throttled' }
    | { kind: 'forbidden' }
    | { kind: 'error' };

export type DownloadCheck =
    | { kind: 'ok' }
    | { kind: 'expired' }
    | { kind: 'not_ready' }
    | { kind: 'unavailable' }
    | { kind: 'error' };

export type RangeProblem = 'incomplete' | 'order' | 'format';

export const exportsUrl = '/app/invoicing/own/exports';
export const guideUrl = '/app/invoicing/own/guide';

export function downloadUrl(id: number): string {
    return `${exportsUrl}/${id}/download`;
}

export function isActive(status: ExportStatus): boolean {
    return status === 'queued' || status === 'running';
}

const datePattern = /^\d{4}-\d{2}-\d{2}$/;

function isRealDate(value: string): boolean {
    if (!datePattern.test(value)) {
        return false;
    }

    const parsed = new Date(`${value}T00:00:00Z`);

    return (
        !Number.isNaN(parsed.getTime()) &&
        parsed.toISOString().slice(0, 10) === value
    );
}

export function validateRange(
    kind: RangeKind,
    from: string,
    to: string,
): RangeProblem | null {
    const start = from.trim();
    const end = to.trim();

    if (start === '' || end === '') {
        return 'incomplete';
    }

    if (kind === 'date') {
        if (!isRealDate(start) || !isRealDate(end)) {
            return 'format';
        }

        return start > end ? 'order' : null;
    }

    return null;
}

export function withExpiry(item: OwnExport): OwnExport {
    return item.status === 'ready' && !item.downloadable
        ? { ...item, status: 'expired' }
        : item;
}

export function typesFor(permissions: {
    audit: boolean;
    pdf: boolean;
}): ExportType[] {
    const types: ExportType[] = [];

    if (permissions.audit) {
        types.push('tax_audit');
    }

    if (permissions.pdf) {
        types.push('pdf_bundle');
    }

    return types;
}

type FetchLike = typeof fetch;

function jsonHeaders(extra: Record<string, string> = {}): HeadersInit {
    return {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...extra,
    };
}

export async function listExports(
    fetchImpl: FetchLike = fetch,
): Promise<ExportListResult> {
    try {
        const response = await fetchImpl(exportsUrl, {
            headers: jsonHeaders(),
            credentials: 'same-origin',
        });

        if (response.status === 403 || response.status === 404) {
            return { kind: 'unavailable' };
        }

        if (!response.ok) {
            return { kind: 'error' };
        }

        const body = (await response.json()) as {
            data: OwnExport[];
            meta?: { include_private_buyer_data_default?: boolean };
        };

        return {
            kind: 'ok',
            exports: body.data,
            includePrivateBuyerDataDefault:
                body.meta?.include_private_buyer_data_default ?? true,
        };
    } catch {
        return { kind: 'error' };
    }
}

export async function createExport(
    payload: ExportRequest,
    cookies: string,
    fetchImpl: FetchLike = fetch,
): Promise<ExportCreateResult> {
    const token = readXsrfToken(cookies);

    try {
        const response = await fetchImpl(exportsUrl, {
            method: 'POST',
            headers: jsonHeaders({
                'Content-Type': 'application/json',
                ...(token === null ? {} : { 'X-XSRF-TOKEN': token }),
            }),
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        if (response.status === 202 || response.status === 201) {
            const body = (await response.json()) as { data: OwnExport };

            return { kind: 'ok', export: body.data };
        }

        if (response.status === 422) {
            const body = (await response.json()) as {
                errors?: Record<string, string[]>;
            };

            return {
                kind: 'invalid',
                message: firstError(body.errors),
            };
        }

        if (response.status === 429) {
            return { kind: 'throttled' };
        }

        if (response.status === 403 || response.status === 404) {
            return { kind: 'forbidden' };
        }

        return { kind: 'error' };
    } catch {
        return { kind: 'error' };
    }
}

function firstError(
    errors: Record<string, string[]> | undefined,
): string | null {
    if (errors === undefined) {
        return null;
    }

    const preferred = errors.export ?? Object.values(errors)[0];

    return preferred?.[0] ?? null;
}

export async function checkDownload(
    id: number,
    fetchImpl: FetchLike = fetch,
): Promise<DownloadCheck> {
    try {
        const response = await fetchImpl(`${exportsUrl}/${id}`, {
            headers: jsonHeaders(),
            credentials: 'same-origin',
        });

        if (response.status === 410) {
            return { kind: 'expired' };
        }

        if (response.status === 409) {
            return { kind: 'not_ready' };
        }

        if (response.status === 403 || response.status === 404) {
            return { kind: 'unavailable' };
        }

        if (!response.ok) {
            return { kind: 'error' };
        }

        const body = (await response.json()) as { data: OwnExport };

        if (body.data.downloadable) {
            return { kind: 'ok' };
        }

        return body.data.status === 'ready' || body.data.status === 'expired'
            ? { kind: 'expired' }
            : { kind: 'not_ready' };
    } catch {
        return { kind: 'error' };
    }
}

export function startDownload(id: number): void {
    const link = document.createElement('a');
    link.href = downloadUrl(id);
    link.download = '';
    link.style.display = 'none';
    document.body.appendChild(link);
    link.click();
    link.remove();
}
