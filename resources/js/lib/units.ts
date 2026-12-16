export const PRODUCT_UNIT_CODES = [
    'pcs',
    'pair',
    'pack',
    'box',
    'set',
    'm',
    'm2',
    'kg',
    'g',
    'l',
    'ml',
] as const;

export type ProductUnitCode = (typeof PRODUCT_UNIT_CODES)[number];

export function isProductUnitCode(value: string): value is ProductUnitCode {
    return (PRODUCT_UNIT_CODES as readonly string[]).includes(value);
}
