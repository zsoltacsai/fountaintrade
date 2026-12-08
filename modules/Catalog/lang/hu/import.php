<?php

declare(strict_types=1);

return [
    'target' => 'Termékek',
    'fields' => [
        'sku' => 'Cikkszám',
        'name' => 'Név',
        'type' => 'Terméktípus',
        'category' => 'Kategória',
        'brand' => 'Márka',
        'description' => 'Leírás',
        'active' => 'Aktív',
        'barcode' => 'Vonalkód (elsődleges)',
        'secondary_barcodes' => 'További vonalkódok',
        'unit' => 'Mértékegység',
        'sale_price_net' => 'Eladási ár (nettó)',
        'sale_price_gross' => 'Eladási ár (bruttó)',
        'purchase_price_net' => 'Beszerzési ár (nettó)',
        'vat_rate' => 'ÁFA-kulcs vagy -státusz',
    ],
    'options' => [
        'default_type' => 'Terméktípus, ha a fájlban nincs',
        'default_type_help' => 'Csak az új termékekre vonatkozik; a meglévő termék megtartja a típusát, ha a fájlban nincs típus oszlop.',
        'create_missing' => 'Hiányzó kategória és márka létrehozása',
        'create_missing_help' => 'Ha be van kapcsolva, az ismeretlen kategória- és márkanevet a futás létrehozza (naplózva); egyébként a sor hibás. A visszavonás a létrehozott kategóriát és márkát nem törli.',
        'sku_from_barcode' => 'Üres cikkszámnál a vonalkód használata',
        'sku_from_barcode_help' => 'A cikkszám nélküli sort a vonalkódja alapján egyeztetjük; az új termék cikkszáma a vonalkód lesz.',
        'off' => 'Ki',
        'on' => 'Be',
    ],
    'issues' => [
        'unknown_category' => 'A kategória nem létezik. Hozd létre előbb, vagy javítsd a nevet.',
        'unknown_brand' => 'A márka nem létezik. Hozd létre előbb, vagy javítsd a nevet.',
        'limit_exceeded' => 'A jelenlegi csomag termékkorlátját túllépné.',
        'product_archived' => 'A termék archivált. Állítsd vissza, mielőtt újra importálod.',
        'invalid_barcode' => 'A vonalkód csak számjegyekből állhat (4–32 számjegy).',
        'duplicate_barcode' => 'A vonalkód már egy másik termékhez tartozik.',
        'duplicate_barcode_in_file' => 'Ugyanez a vonalkód korábban már szerepel a fájlban egy másik terméknél.',
        'barcode_checksum' => 'A vonalkód ellenőrző számjegye nem egyezik; a vonalkód változtatás nélkül került be.',
        'category_restored' => 'A kategória archivált; az import alkalmazása visszaállítja.',
        'brand_restored' => 'A márka archivált; az import alkalmazása visszaállítja.',
        'negative_price' => 'Az ár nem lehet negatív.',
        'invalid_price' => 'Az ár nem érvényes összeg.',
        'unknown_vat_rate' => 'Az ÁFA-kulcs vagy -státusz ismeretlen (27%, 18%, 5%, 0%, AAM vagy TAM használható).',
        'price_vat_mismatch' => 'A nettó és a bruttó ár ellentmond az ÁFA-kulcsnak.',
    ],
];
