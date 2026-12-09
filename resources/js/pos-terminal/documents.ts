import {
    cartTotals,
    lineAmounts,
    normalizeQuantity,
    parseQuantityMilli,
    toMajorString,
} from './money';
import type { PaymentMethod, PriceBasis } from './money';
import type {
    CatalogProduct,
    CatalogSettings,
    Counters,
    DeviceInfo,
    ReturnDocument,
    ReturnLineView,
    ReturnType,
    SaleDocument,
    SaleLineView,
    VatRate,
} from './types';

export type CartLine = {
    key: string;
    productId: number;
    sku: string;
    name: string;
    unit: string | null;
    priceMinor: number;
    basis: PriceBasis;
    vatRateCode: string;
    quantity: string;
};

export function vatRateFor(
    rates: VatRate[],
    code: string | null,
): VatRate | null {
    if (code !== null) {
        return rates.find((rate) => rate.code === code) ?? null;
    }

    return rates.find((rate) => rate.code === 'standard') ?? rates[0] ?? null;
}

export function lineFromProduct(
    product: CatalogProduct,
    settings: CatalogSettings,
    key: string,
    priceMinor: number | null,
    basis: PriceBasis,
): CartLine | null {
    const rate = vatRateFor(settings.vat_rates, product.vat_rate_code);

    if (rate === null || priceMinor === null) {
        return null;
    }

    return {
        key,
        productId: product.id,
        sku: product.sku,
        name: product.name,
        unit: product.unit,
        priceMinor,
        basis,
        vatRateCode: rate.code,
        quantity: '1',
    };
}

export type SaleInput = {
    uuid: string;
    token: string;
    at: Date;
    counters: Counters;
    device: DeviceInfo;
    settings: CatalogSettings;
    cart: CartLine[];
    method: PaymentMethod;
    cashReceivedMinor: number | null;
    note: string | null;
    receiptEmail?: string | null;
};

export function receiptNumber(device: DeviceInfo, serial: number): string {
    return `${device.receipt_prefix}${String(serial).padStart(6, '0')}`;
}

export function buildSale(input: SaleInput): SaleDocument {
    const { settings, cart, method } = input;
    const digits = settings.currency.fraction_digits;
    const priced = cart.map((line) => ({
        line,
        rate: vatRateFor(settings.vat_rates, line.vatRateCode),
    }));
    const totals = cartTotals(
        priced.map(({ line, rate }) => ({
            unitMinor: line.priceMinor,
            quantity: line.quantity,
            basis: line.basis,
            rateBasisPoints: rate?.rate_basis_points ?? 0,
        })),
        settings.currency.code,
        method,
    );
    const paid =
        method === 'cash' ? (input.cashReceivedMinor ?? 0) : totals.gross;
    const lines: SaleLineView[] = priced.map(({ line, rate }, index) => {
        const basisPoints = rate?.rate_basis_points ?? 0;
        const amounts = lineAmounts({
            unitMinor: line.priceMinor,
            quantity: line.quantity,
            basis: line.basis,
            rateBasisPoints: basisPoints,
        });

        return {
            line_no: index + 1,
            sku: line.sku,
            name: line.name,
            quantity: normalizeQuantity(line.quantity) ?? line.quantity,
            unit_price: toMajorString(line.priceMinor, digits),
            price_basis: line.basis,
            vat_rate_code: line.vatRateCode,
            vat_rate_basis_points: basisPoints,
            ...amounts,
        };
    });
    const number = receiptNumber(input.device, input.counters.serial);
    const completedAt = input.at.toISOString();

    return {
        kind: 'sale',
        client_uuid: input.uuid,
        device_sequence: input.counters.sequence,
        receipt_number: number,
        receipt_token: input.token,
        created_at: completedAt,
        status: 'pending',
        result: null,
        payload: {
            client_uuid: input.uuid,
            device_sequence: input.counters.sequence,
            receipt_number: number,
            receipt_token: input.token,
            device_completed_at: completedAt,
            payment_method: method,
            cash_received:
                method === 'cash' ? toMajorString(paid, digits) : null,
            note: input.note,
            ...(input.receiptEmail
                ? { receipt_email: input.receiptEmail }
                : {}),
            lines: lines.map((line) => ({
                product_sku: line.sku,
                description: line.name,
                quantity: line.quantity,
                unit_price: line.unit_price,
                vat_rate_code: line.vat_rate_code,
                price_basis: line.price_basis,
            })),
        },
        view: {
            currency: settings.currency.code,
            fraction_digits: digits,
            lines,
            net: totals.net,
            vat: totals.vat,
            gross: totals.gross,
            rounding: totals.rounding,
            payable: totals.payable,
            paid,
            change: paid - totals.payable,
            payment_method: method,
        },
    };
}

export function returnedMilli(
    sale: SaleDocument,
    returns: ReturnDocument[],
): Map<number, bigint> {
    const returned = new Map<number, bigint>();

    returns
        .filter(
            (item) =>
                item.sale_client_uuid === sale.client_uuid &&
                item.status !== 'invalid' &&
                !(
                    item.status === 'conflict' &&
                    item.result?.conflict_reason === 'invalid_return'
                ),
        )
        .forEach((item) => {
            if (item.type === 'storno') {
                sale.view.lines.forEach((line) => {
                    returned.set(
                        line.line_no,
                        parseQuantityMilli(line.quantity) ?? 0n,
                    );
                });

                return;
            }

            item.lines.forEach((line) => {
                returned.set(
                    line.line_no,
                    (returned.get(line.line_no) ?? 0n) +
                        (parseQuantityMilli(line.quantity) ?? 0n),
                );
            });
        });

    return returned;
}

export function returnableMilli(
    sale: SaleDocument,
    returns: ReturnDocument[],
): Map<number, bigint> {
    const returned = returnedMilli(sale, returns);
    const remaining = new Map<number, bigint>();

    sale.view.lines.forEach((line) => {
        const left =
            (parseQuantityMilli(line.quantity) ?? 0n) -
            (returned.get(line.line_no) ?? 0n);

        remaining.set(line.line_no, left > 0n ? left : 0n);
    });

    return remaining;
}

export function hasReturnable(
    sale: SaleDocument,
    returns: ReturnDocument[],
): boolean {
    return [...returnableMilli(sale, returns).values()].some(
        (value) => value > 0n,
    );
}

export function formatMilli(milli: bigint): string {
    return (
        normalizeQuantity(
            `${milli / 1000n}.${(milli % 1000n).toString().padStart(3, '0')}`,
        ) ?? '0'
    );
}

export type ReturnInput = {
    uuid: string;
    at: Date;
    counters: Counters;
    device: DeviceInfo;
    sale: SaleDocument;
    type: ReturnType;
    quantities: Map<number, string>;
    refundMethod: PaymentMethod;
    reason: string | null;
    remaining: Map<number, bigint>;
};

export function buildReturn(input: ReturnInput): ReturnDocument {
    const number = receiptNumber(input.device, input.counters.serial);
    const selected: ReturnLineView[] =
        input.type === 'storno'
            ? input.sale.view.lines
                  .filter(
                      (line) => (input.remaining.get(line.line_no) ?? 0n) > 0n,
                  )
                  .map((line) => ({
                      line_no: line.line_no,
                      name: line.name,
                      quantity: formatMilli(
                          input.remaining.get(line.line_no) ?? 0n,
                      ),
                  }))
            : input.sale.view.lines
                  .filter((line) => input.quantities.has(line.line_no))
                  .map((line) => ({
                      line_no: line.line_no,
                      name: line.name,
                      quantity:
                          normalizeQuantity(
                              input.quantities.get(line.line_no) ?? '',
                          ) ?? '0',
                  }));
    const createdAt = input.at.toISOString();

    return {
        kind: 'return',
        client_uuid: input.uuid,
        device_sequence: input.counters.sequence,
        receipt_number: number,
        created_at: createdAt,
        status: 'pending',
        result: null,
        sale_client_uuid: input.sale.client_uuid,
        lines: selected,
        type: input.type,
        currency: input.sale.view.currency,
        payload: {
            client_uuid: input.uuid,
            device_sequence: input.counters.sequence,
            receipt_number: number,
            device_completed_at: createdAt,
            sale_client_uuid: input.sale.client_uuid,
            type: input.type,
            refund_method: input.refundMethod,
            reason: input.reason,
            ...(input.type === 'partial'
                ? {
                      lines: selected.map((line) => ({
                          line_no: line.line_no,
                          quantity: line.quantity,
                      })),
                  }
                : {}),
        },
    };
}

export function returnProblem(
    sale: SaleDocument,
    quantities: Map<number, string>,
    remaining: Map<number, bigint>,
): 'empty' | 'invalid' | 'too_much' | null {
    if (quantities.size === 0) {
        return 'empty';
    }

    for (const [lineNo, quantity] of quantities) {
        const milli = parseQuantityMilli(quantity);

        if (
            milli === null ||
            !sale.view.lines.some((line) => line.line_no === lineNo)
        ) {
            return 'invalid';
        }

        if (milli > (remaining.get(lineNo) ?? 0n)) {
            return 'too_much';
        }
    }

    return null;
}
