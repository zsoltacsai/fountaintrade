<?php

declare(strict_types=1);

return [
    'target' => 'Induló készlet',
    'targets' => [
        'stock' => 'Induló készlet',
        'stock_thresholds' => 'Minimum készlet',
    ],
    'fields' => [
        'sku' => 'Cikkszám',
        'barcode' => 'Vonalkód',
        'location' => 'Raktár / telephely',
        'quantity' => 'Mennyiség',
        'min_quantity' => 'Minimum készlet',
    ],
    'options' => [
        'default_location' => 'Telephely a telephely nélküli sorokhoz',
        'default_location_help' => 'Nincs telephely oszlop a fájlban? Válaszd ki azt a telephelyet, amelyhez a mennyiségek tartoznak. A fájlban lévő telephely oszlop mindig erősebb. Üresen hagyva az egyetlen aktív telephely lesz használva; egynél több aktív telephelynél minden sorhoz kell telephely oszlop.',
        'existing_stock' => 'Olyan termék sora, amelynek már van készlete a telephelyen',
        'existing_stock_help' => 'Megtartás (alapértelmezett): a sor kimarad, így egy ismételt vagy régi fájl sem módosítja a már mozgó készletet. Egyeztetés: a fájl és a jelenlegi mennyiség különbsége korrekcióként könyvelődik; csak egy hibás induló import javítására használd. Az általános beállításoknál a „Sor kihagyása” mindig megtartja a jelenlegi készletet.',
        'values' => [
            'no_default_location' => 'Nincs alapértelmezés (a fájl vagy az egyetlen aktív telephely)',
            'keep' => 'A jelenlegi készlet megtartása',
            'reconcile' => 'A különbség könyvelése korrekcióként',
        ],
    ],
    'issues' => [
        'unknown_product' => 'Ilyen cikkszámú vagy vonalkódú termék nincs a katalógusban.',
        'unknown_location' => 'Nincs ilyen kódú vagy nevű telephely.',
        'ambiguous_location' => 'Több telephelynek is ez a neve. Használd a telephely kódját.',
        'location_required' => 'A sorban nincs telephely, és a munkaterületnek több aktív telephelye van. Rendelj hozzá telephely oszlopot.',
        'location_inactive' => 'A telephely inaktív, rá készlet nem könyvelhető.',
        'quantity_negative' => 'A mennyiség nem lehet negatív.',
        'quantity_precision' => 'A mennyiségnek legfeljebb három tizedesjegye lehet.',
        'quantity_too_large' => 'A mennyiség nagyobb, mint amennyit a készlet tárolni tud.',
        'quantity_separator_ambiguous' => 'Az egyetlen elválasztó után álló három számjegyet tizedesként értelmezzük (1,500 az 1,5). Ellenőrizd a mennyiséget.',
        'default_location_used' => 'A sorban nincs telephely; az egyetlen aktív telephely lett használva.',
        'product_inactive' => 'A termék inaktív.',
        'stock_already_present' => 'A terméknek már van készlettörténete ezen a telephelyen, ezért a sor kimaradt.',
        'threshold_already_set' => 'A terméknek már van minimum készlete ezen a telephelyen, ezért a sor kimaradt.',
        'stock_reconciled' => 'A meglévő készlet a fájlban szereplő mennyiségre lett javítva.',
    ],
];
