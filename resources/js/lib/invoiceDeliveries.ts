import { readXsrfToken } from '@/lib/posTill';

export type DeliveryStatus =
    | 'queued'
    | 'sending'
    | 'sent'
    | 'delayed'
    | 'delivered'
    | 'failed'
    | 'suppressed'
    | 'bounced'
    | 'complained';

export type InvoiceDelivery = {
    id: number;
    invoice_id: number;
    attempt_of_delivery_id: number | null;
    status: DeliveryStatus;
    status_label: string;
    tracking: string | null;
    recipient: string | null;
    recipient_cleared: boolean;
    subject: string | null;
    failure_code: string | null;
    queued_at: string;
    sent_at: string | null;
    delivered_at: string | null;
    failed_at: string | null;
};

export type DeliveryRequest = {
    recipients: string[];
    message: string | null;
};

export type DeliveryListResult =
    | { kind: 'ok'; deliveries: InvoiceDelivery[] }
    | { kind: 'unavailable' }
    | { kind: 'error' };

export type DeliverySendResult =
    | {
          kind: 'ok';
          message: string;
          overQuota: boolean;
          quotaWarning: string | null;
          deliveries: InvoiceDelivery[];
      }
    | { kind: 'invalid'; errors: Record<string, string> }
    | { kind: 'throttled'; message: string | null }
    | { kind: 'forbidden' }
    | { kind: 'error' };

export type DeliveryTone =
    | 'success'
    | 'warning'
    | 'danger'
    | 'info'
    | 'neutral';

export type RecipientProblem = 'none' | 'too_many' | 'invalid';

export const maxRecipients = 3;
export const maxMessageCharacters = 1000;

const addressPattern = /^[^\s@,;]+@[^\s@,;]+\.[^\s@,;]+$/;

type FetchLike = typeof fetch;

export function deliveriesUrl(invoiceId: number): string {
    return `/app/invoicing/${invoiceId}/deliveries`;
}

export function resendUrl(invoiceId: number, deliveryId: number): string {
    return `${deliveriesUrl(invoiceId)}/${deliveryId}/resend`;
}

export function splitRecipients(text: string): string[] {
    const seen = new Set<string>();
    const addresses: string[] = [];

    for (const part of text.split(/[\s,;]+/)) {
        const address = part.trim();
        const key = address.toLowerCase();

        if (address === '' || seen.has(key)) {
            continue;
        }

        seen.add(key);
        addresses.push(address);
    }

    return addresses;
}

export function recipientProblem(addresses: string[]): RecipientProblem {
    if (addresses.length > maxRecipients) {
        return 'too_many';
    }

    return addresses.every((address) => addressPattern.test(address))
        ? 'none'
        : 'invalid';
}

export function isWaiting(status: DeliveryStatus): boolean {
    return (
        status === 'queued' ||
        status === 'sending' ||
        status === 'sent' ||
        status === 'delayed'
    );
}

export function canResend(delivery: InvoiceDelivery): boolean {
    return delivery.status !== 'queued' && delivery.status !== 'sending';
}

export function statusTone(status: DeliveryStatus): DeliveryTone {
    switch (status) {
        case 'delivered':
            return 'success';
        case 'delayed':
            return 'warning';
        case 'failed':
        case 'suppressed':
        case 'bounced':
        case 'complained':
            return 'danger';
        case 'sent':
            return 'info';
        default:
            return 'neutral';
    }
}

export function mergeDeliveries(
    current: InvoiceDelivery[],
    incoming: InvoiceDelivery[],
): InvoiceDelivery[] {
    const known = new Map(current.map((item) => [item.id, item]));

    for (const item of incoming) {
        known.set(item.id, item);
    }

    return [...known.values()].sort((a, b) => b.id - a.id);
}

function jsonHeaders(extra: Record<string, string> = {}): HeadersInit {
    return {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...extra,
    };
}

function postHeaders(cookies: string): HeadersInit {
    const token = readXsrfToken(cookies);

    return jsonHeaders({
        'Content-Type': 'application/json',
        ...(token === null ? {} : { 'X-XSRF-TOKEN': token }),
    });
}

export async function listDeliveries(
    invoiceId: number,
    fetchImpl: FetchLike = fetch,
): Promise<DeliveryListResult> {
    try {
        const response = await fetchImpl(deliveriesUrl(invoiceId), {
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
            deliveries: InvoiceDelivery[];
        };

        return { kind: 'ok', deliveries: body.deliveries };
    } catch {
        return { kind: 'error' };
    }
}

async function interpret(response: Response): Promise<DeliverySendResult> {
    if (response.status === 202) {
        const body = (await response.json()) as {
            message: string;
            over_quota: boolean;
            quota_warning: string | null;
            deliveries: InvoiceDelivery[];
        };

        return {
            kind: 'ok',
            message: body.message,
            overQuota: body.over_quota,
            quotaWarning: body.quota_warning,
            deliveries: body.deliveries,
        };
    }

    if (response.status === 422) {
        const body = (await response.json()) as {
            errors?: Record<string, string[]>;
        };
        const errors: Record<string, string> = {};

        for (const [field, messages] of Object.entries(body.errors ?? {})) {
            if (messages[0] !== undefined) {
                errors[field] = messages[0];
            }
        }

        return { kind: 'invalid', errors };
    }

    if (response.status === 429) {
        const body = (await response.json().catch(() => ({}))) as {
            message?: string;
        };

        return { kind: 'throttled', message: body.message ?? null };
    }

    if (response.status === 403 || response.status === 404) {
        return { kind: 'forbidden' };
    }

    return { kind: 'error' };
}

export async function sendDelivery(
    invoiceId: number,
    payload: DeliveryRequest,
    cookies: string,
    fetchImpl: FetchLike = fetch,
): Promise<DeliverySendResult> {
    try {
        return await interpret(
            await fetchImpl(deliveriesUrl(invoiceId), {
                method: 'POST',
                headers: postHeaders(cookies),
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            }),
        );
    } catch {
        return { kind: 'error' };
    }
}

export async function resendDelivery(
    invoiceId: number,
    deliveryId: number,
    cookies: string,
    fetchImpl: FetchLike = fetch,
): Promise<DeliverySendResult> {
    try {
        return await interpret(
            await fetchImpl(resendUrl(invoiceId, deliveryId), {
                method: 'POST',
                headers: postHeaders(cookies),
                credentials: 'same-origin',
                body: '{}',
            }),
        );
    } catch {
        return { kind: 'error' };
    }
}
