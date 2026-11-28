<?php

declare(strict_types=1);

namespace LoadTest\Data;

final class Catalog
{
    public const int LOCATION_ID = 1;

    public const int OPENING_STOCK = 1000000;

    public const int MOVEMENT_OPENING = 0;

    public const int MOVEMENT_RECEIPT = 1;

    public const int MOVEMENT_SALE = 2;

    /**
     * @var list<string>
     */
    public const array NOUNS = [
        'Apple', 'Bread', 'Butter', 'Candle', 'Cheese', 'Coffee', 'Cookie', 'Cream', 'Dish', 'Eraser',
        'Flour', 'Glove', 'Honey', 'Ink', 'Jam', 'Juice', 'Kettle', 'Lamp', 'Lemon', 'Milk',
        'Mug', 'Napkin', 'Notebook', 'Oil', 'Pasta', 'Pencil', 'Pepper', 'Plate', 'Rice', 'Salt',
        'Soap', 'Sock', 'Sugar', 'Tea', 'Towel', 'Umbrella', 'Vase', 'Water', 'Yogurt', 'Zipper',
    ];

    /**
     * @var list<string>
     */
    public const array ADJECTIVES = [
        'Basic', 'Blue', 'Classic', 'Dark', 'Eco', 'Fresh', 'Golden', 'Green', 'Home', 'Large',
        'Light', 'Mini', 'Natural', 'Organic', 'Premium', 'Red', 'Royal', 'Silver', 'Small', 'Soft',
        'Strong', 'Sweet', 'Tiny', 'Warm', 'White',
    ];

    /**
     * @var list<int>
     */
    public const array VAT_RATES = [2700, 2700, 1800, 500];

    public static function barcode(int $tenantId, int $sequence): string
    {
        return '2'.str_pad((string) $tenantId, 5, '0', STR_PAD_LEFT).str_pad((string) $sequence, 7, '0', STR_PAD_LEFT);
    }

    public static function name(int $sequence): string
    {
        return self::NOUNS[$sequence % count(self::NOUNS)]
            .' '.self::ADJECTIVES[intdiv($sequence, count(self::NOUNS)) % count(self::ADJECTIVES)]
            .' '.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
    }
}
