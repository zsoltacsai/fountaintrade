export type TillProduct = {
    sku: string;
    name: string;
    unit: string | null;
    barcode: string | null;
    price: string | null;
    price_basis: 'net' | 'gross' | null;
    price_formatted: string | null;
    vat_rate_code: string | null;
    stock: string;
};

export type CartLine = {
    sku: string;
    name: string;
    unit: string | null;
    quantity: string;
    unit_price: string;
    price_basis: 'net' | 'gross';
    price_label: string | null;
    vat_rate_code: string;
    stock: string;
    price_known: boolean;
};

export type Cart = CartLine[];

export type SaleLinePayload = {
    product_sku: string;
    description: string;
    quantity: string;
    unit_price: string;
    vat_rate_code: string;
    price_basis: 'net' | 'gross';
};

export type CartIssue = {
    sku: string;
    code: 'invalid_quantity' | 'price_required';
};

const QUANTITY_PATTERN = /^\d{1,9}([.,]\d{1,3})?$/;
const PRICE_PATTERN = /^\d{1,9}([.,]\d{1,2})?$/;

export function quantityToMillis(raw: string): bigint | null {
    const trimmed = raw.trim();

    if (!QUANTITY_PATTERN.test(trimmed)) {
        return null;
    }

    const [whole, fraction = ''] = trimmed.replace(',', '.').split('.');
    const millis = BigInt(whole) * 1000n + BigInt(fraction.padEnd(3, '0'));

    return millis > 0n ? millis : null;
}

export function millisToQuantity(millis: bigint): string {
    const whole = millis / 1000n;
    const fraction = (millis % 1000n).toString().padStart(3, '0');
    const trimmedFraction = fraction.replace(/0+$/, '');

    return trimmedFraction === ''
        ? whole.toString()
        : `${whole.toString()}.${trimmedFraction}`;
}

export function normalizeQuantity(raw: string): string | null {
    const millis = quantityToMillis(raw);

    return millis === null ? null : millisToQuantity(millis);
}

export function isValidPrice(raw: string): boolean {
    return PRICE_PATTERN.test(raw.trim());
}

export function addProduct(
    cart: Cart,
    product: TillProduct,
    fallbackVatRateCode: string,
): Cart {
    const existing = cart.findIndex((line) => line.sku === product.sku);

    if (existing !== -1) {
        return changeQuantity(cart, product.sku, 1000n);
    }

    return [
        ...cart,
        {
            sku: product.sku,
            name: product.name,
            unit: product.unit,
            quantity: '1',
            unit_price: product.price ?? '',
            price_basis: product.price_basis ?? 'net',
            price_label: product.price_formatted,
            vat_rate_code: product.vat_rate_code ?? fallbackVatRateCode,
            stock: product.stock,
            price_known: product.price !== null,
        },
    ];
}

export function changeQuantity(
    cart: Cart,
    sku: string,
    deltaMillis: bigint,
): Cart {
    return cart.map((line) => {
        if (line.sku !== sku) {
            return line;
        }

        const current = quantityToMillis(line.quantity) ?? 0n;
        const next = current + deltaMillis;

        return next > 0n ? { ...line, quantity: millisToQuantity(next) } : line;
    });
}

export function setQuantity(cart: Cart, sku: string, raw: string): Cart {
    return cart.map((line) =>
        line.sku === sku ? { ...line, quantity: raw } : line,
    );
}

export function setUnitPrice(cart: Cart, sku: string, raw: string): Cart {
    return cart.map((line) =>
        line.sku === sku ? { ...line, unit_price: raw } : line,
    );
}

export function removeLine(cart: Cart, sku: string): Cart {
    return cart.filter((line) => line.sku !== sku);
}

export function cartIssues(cart: Cart): CartIssue[] {
    const issues: CartIssue[] = [];

    for (const line of cart) {
        if (quantityToMillis(line.quantity) === null) {
            issues.push({ sku: line.sku, code: 'invalid_quantity' });
        }

        if (!isValidPrice(line.unit_price)) {
            issues.push({ sku: line.sku, code: 'price_required' });
        }
    }

    return issues;
}

export function toSaleLines(cart: Cart): SaleLinePayload[] {
    return cart.flatMap((line) => {
        const quantity = normalizeQuantity(line.quantity);

        if (quantity === null || !isValidPrice(line.unit_price)) {
            return [];
        }

        return [
            {
                product_sku: line.sku,
                description: line.name,
                quantity,
                unit_price: line.unit_price.trim().replace(',', '.'),
                vat_rate_code: line.vat_rate_code,
                price_basis: line.price_basis,
            },
        ];
    });
}

export function newCartKey(): string {
    return globalThis.crypto.randomUUID();
}
