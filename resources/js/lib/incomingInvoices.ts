import type { MoneyValue } from '@/types/i18n';

export type IncomingInvoiceSummary = {
    id: number;
    invoice_number: string;
    supplier_tax_number: string;
    supplier_name: string | null;
    issue_date: string;
    payment_date: string | null;
    currency_code: string;
    fraction_digits: number;
    category: 'normal' | 'modify' | 'storno';
    original_invoice_number: string | null;
    net_minor: number | null;
    vat_minor: number | null;
    gross_minor: number | null;
    has_details: boolean;
};

export type IncomingInvoiceLine = {
    line_number: number;
    description: string;
    quantity: string | null;
    unit: string | null;
    vat_rate_bp: number | null;
    vat_label: string | null;
    net_minor: number;
    vat_minor: number;
    gross_minor: number;
};

export type IncomingVatSummaryRow = {
    vat_rate_bp: number | null;
    vat_label: string | null;
    net_minor: number;
    vat_minor: number;
    gross_minor: number;
};

export type IncomingInvoiceDetail = IncomingInvoiceSummary & {
    supplier_address: string | null;
    customer_tax_number: string | null;
    customer_name: string | null;
    delivery_date: string | null;
    payment_method: string | null;
    modification_index: number | null;
    nav_operation: string;
    nav_transaction_id: string | null;
    nav_inserted_at: string | null;
    fetched_at: string;
    details_fetched_at: string | null;
    unreadable_reason: string | null;
    lines: IncomingInvoiceLine[];
    vat_summary: IncomingVatSummaryRow[];
};

export type IncomingSyncRun = {
    run_id: string;
    window_from: string;
    window_to: string;
    status: 'running' | 'ok' | 'failed' | 'superseded';
    stored: number;
    updated: number;
    failed_invoices: number;
    error_code: string | null;
    error_message: string | null;
};

export type IncomingSyncStatus = {
    environment: 'test' | 'production';
    invoices: number;
    pending_details: number;
    unreadable: number;
    next_start: string;
    last_ok_at: string | null;
    runs: IncomingSyncRun[];
};

export type IncomingSetupIssue =
    | 'credentials_missing'
    | 'environment_unavailable'
    | null;

export type IncomingSyncState =
    | 'credentials_missing'
    | 'environment_unavailable'
    | 'running'
    | 'missing_right'
    | 'failed'
    | 'never'
    | 'ok';

export const MISSING_RIGHT_CODE = 'INVALID_USER_RELATION';

export function incomingSyncState(
    status: IncomingSyncStatus,
    setupIssue: IncomingSetupIssue,
): IncomingSyncState {
    if (setupIssue !== null) {
        return setupIssue;
    }

    const latest = status.runs[0];

    if (latest !== undefined) {
        const sameRun = status.runs.filter(
            (run) => run.run_id === latest.run_id,
        );

        if (sameRun.some((run) => run.status === 'running')) {
            return 'running';
        }

        const failed = sameRun.find((run) => run.status === 'failed');

        if (failed !== undefined) {
            return failed.error_code === MISSING_RIGHT_CODE
                ? 'missing_right'
                : 'failed';
        }
    }

    return status.last_ok_at === null ? 'never' : 'ok';
}

export function failedRunMessage(status: IncomingSyncStatus): string | null {
    const latest = status.runs[0];

    if (latest === undefined) {
        return null;
    }

    return (
        status.runs.find(
            (run) => run.run_id === latest.run_id && run.status === 'failed',
        )?.error_message ?? null
    );
}

export function toMoney(
    minor: number | null,
    currency: string,
    fractionDigits: number,
): MoneyValue | null {
    return minor === null ? null : { amount: minor, currency, fractionDigits };
}

export function vatRatePercent(basisPoints: number): string {
    const percent = basisPoints / 100;

    return `${Number.isInteger(percent) ? percent : percent.toFixed(2).replace(/0+$/, '')}%`;
}

export const categoryLabelKeys = {
    normal: 'invoicing-hu::incoming.category.normal',
    modify: 'invoicing-hu::incoming.category.modify',
    storno: 'invoicing-hu::incoming.category.storno',
} as const;

export const paymentMethodLabelKeys: Record<string, string> = {
    TRANSFER: 'invoicing-hu::incoming.payment.TRANSFER',
    CASH: 'invoicing-hu::incoming.payment.CASH',
    CARD: 'invoicing-hu::incoming.payment.CARD',
    VOUCHER: 'invoicing-hu::incoming.payment.VOUCHER',
    COUPON: 'invoicing-hu::incoming.payment.COUPON',
    OTHER: 'invoicing-hu::incoming.payment.OTHER',
};

export const vatLabelKeys: Record<string, string> = {
    exemption: 'invoicing-hu::incoming.vat_label.exemption',
    out_of_scope: 'invoicing-hu::incoming.vat_label.out_of_scope',
    reverse_charge: 'invoicing-hu::incoming.vat_label.reverse_charge',
    margin_scheme: 'invoicing-hu::incoming.vat_label.margin_scheme',
    no_charge: 'invoicing-hu::incoming.vat_label.no_charge',
    content: 'invoicing-hu::incoming.vat_label.content',
    amount_mismatch: 'invoicing-hu::incoming.vat_label.amount_mismatch',
};

export const operationLabelKeys: Record<string, string> = {
    CREATE: 'invoicing-hu::incoming.operation.CREATE',
    MODIFY: 'invoicing-hu::incoming.operation.MODIFY',
    STORNO: 'invoicing-hu::incoming.operation.STORNO',
};

export const runStatusLabelKeys = {
    ok: 'invoicing-hu::incoming.page.run_status.ok',
    failed: 'invoicing-hu::incoming.page.run_status.failed',
    running: 'invoicing-hu::incoming.page.run_status.running',
    superseded: 'invoicing-hu::incoming.page.run_status.superseded',
} as const;
