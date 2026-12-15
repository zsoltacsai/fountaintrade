import type { MoneyValue } from '@/types/i18n';

export type DashboardWidgets = {
    revenue: boolean;
    low_stock: boolean;
    recent_sales: boolean;
    open_purchasing: boolean;
};

export type SalesSummary = {
    today: {
        gross: MoneyValue;
        count: number;
        gross_change: number | null;
        count_change: number | null;
    };
    week: {
        gross: MoneyValue;
        gross_change: number | null;
    };
    sparkline: { date: string; gross: number }[];
    other_currencies: string[];
    generated_at: string;
};

export type SeriesGranularity = 'day' | 'week' | 'month';

export type SeriesBucket = { start: string; gross: number; count: number };

export type SalesSeries = {
    granularity: SeriesGranularity;
    currency: { code: string; fraction_digits: number };
    current: SeriesBucket[];
    previous: SeriesBucket[];
    other_currencies: string[];
};

export type LowStockItem = {
    product_id: number;
    name: string | null;
    sku: string | null;
    unit: string | null;
    location: string | null;
    quantity: string;
    min_quantity: string;
    out_of_stock: boolean;
};

export type LowStockPayload = {
    total: number;
    items: LowStockItem[];
};

export type RecentSale = {
    id: number;
    receipt_number: string | null;
    completed_at: string;
    payment_method: 'cash' | 'card';
    gross: MoneyValue;
    line_count: number;
    first_line: string | null;
    url: string;
    [key: string]: unknown;
};

export type RecentSalesPayload = {
    items: RecentSale[];
};

export type OpenPurchasingPayload = {
    count: number;
};
