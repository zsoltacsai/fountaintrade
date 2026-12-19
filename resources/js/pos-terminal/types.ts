import type { PaymentMethod, PriceBasis } from './money';

export type DeviceInfo = {
    id: number;
    number: number;
    name: string;
    location_id: number;
    receipt_prefix: string;
    last_receipt_serial: number;
    window_hours: number;
};

export type Credentials = {
    token: string;
    device: DeviceInfo;
};

export type CatalogProduct = {
    id: number;
    sku: string;
    name: string;
    unit: string | null;
    barcodes: string[];
    price: string | null;
    price_basis: PriceBasis | null;
    vat_rate_code: string | null;
    active: boolean;
    updated_at: string | null;
};

export type VatRate = {
    code: string;
    rate_basis_points: number;
    treatment: string;
    name_hu: string;
    name_en: string;
};

export type DocumentKind = 'slip' | 'receipt';

export type CatalogSettings = {
    currency: { code: string; fraction_digits: number };
    vat_rates: VatRate[];
    location: { id: number; code: string; name: string } | null;
    sale_sound: boolean;
    customer_display: boolean;
    receipt_email: boolean;
    mobile_count: boolean;
    document_kind?: DocumentKind;
};

export type CatalogCursor = {
    updated_after: string | null;
    after_id: number | null;
};

export type CatalogPage = {
    products: CatalogProduct[];
    next: CatalogCursor | null;
    resume?: CatalogCursor | null;
    complete: boolean;
    currency: { code: string; fraction_digits: number };
    vat_rates: VatRate[];
    location: { id: number; code: string; name: string } | null;
    settings: {
        sale_sound: boolean;
        customer_display?: boolean;
        receipt_email?: boolean;
        mobile_count?: boolean;
        document_kind?: DocumentKind;
    };
    server_time: string;
};

export type Counters = {
    serial: number;
    sequence: number;
};

export type DocumentStatus = 'pending' | 'synced' | 'conflict' | 'invalid';

export type SaleLineView = {
    line_no: number;
    sku: string;
    name: string;
    quantity: string;
    unit_price: string;
    price_basis: PriceBasis;
    vat_rate_code: string;
    vat_rate_basis_points: number;
    net: number;
    vat: number;
    gross: number;
};

export type SaleView = {
    currency: string;
    fraction_digits: number;
    lines: SaleLineView[];
    net: number;
    vat: number;
    gross: number;
    rounding: number;
    payable: number;
    paid: number;
    change: number;
    payment_method: PaymentMethod;
};

export type SalePayload = {
    client_uuid: string;
    device_sequence: number;
    receipt_number: string;
    receipt_token: string;
    device_completed_at: string;
    payment_method: PaymentMethod;
    cash_received: string | null;
    note: string | null;
    receipt_email?: string | null;
    lines: {
        product_sku: string;
        description: string;
        quantity: string;
        unit_price: string;
        vat_rate_code: string;
        price_basis: PriceBasis;
    }[];
};

export type ReturnType = 'partial' | 'storno';

export type ReturnPayload = {
    client_uuid: string;
    device_sequence: number;
    receipt_number: string;
    device_completed_at: string;
    sale_client_uuid: string;
    type: ReturnType;
    refund_method: PaymentMethod | null;
    reason: string | null;
    lines?: { line_no: number; quantity: string }[];
};

export type ReturnLineView = {
    line_no: number;
    name: string;
    quantity: string;
};

export type ServerResult = {
    status: string;
    http: number;
    id?: number;
    flags?: string[];
    conflict_reason?: string;
    errors?: Record<string, string[]>;
};

type DocumentBase = {
    client_uuid: string;
    device_sequence: number;
    receipt_number: string;
    created_at: string;
    status: DocumentStatus;
    result: ServerResult | null;
};

export type SaleDocument = DocumentBase & {
    kind: 'sale';
    payload: SalePayload;
    view: SaleView;
    receipt_token: string;
};

export type ReturnDocument = DocumentBase & {
    kind: 'return';
    payload: ReturnPayload;
    sale_client_uuid: string;
    lines: ReturnLineView[];
    type: ReturnType;
    currency: string;
};

export type TerminalDocument = SaleDocument | ReturnDocument;
