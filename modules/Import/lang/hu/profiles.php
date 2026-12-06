<?php

declare(strict_types=1);

return [
    'jutasoft_stock_list' => [
        'name' => 'JutaSoft: raktárkészlet lista (XLSX)',
        'description' => 'A „Raktárkészlet lista” export: előszó-sorok, fejlécsor, összesítő sorok a végén. Az egységár bruttó, a beszerzési ár nettó, a bizományi készlet nem kerül be.',
    ],
    'axelpro_product_export' => [
        'name' => 'Axel Pro: termék export (XLS/XLSX)',
        'description' => 'A nettó és bruttó eladási árat tartalmazó termék export. Az ÁFA-kulcs a bruttó/nettó hányadosból vezetődik le (27%, 18% vagy 5%, szigorú tűréssel); eltérés soronkénti hiba. Üres cikkszámnál a vonalkód az azonosító.',
    ],
    'options' => [
        'skip_placeholder_rows' => [
            'label' => 'Helyőrző sorok',
            'help' => 'Helyőrző az a sor, amelynek rövid, számjegyes vonalkódja megegyezik a cikkszámmal, és a készlet és minden ár nulla. Ezek kimaradnak, és az összegzésben számolva vannak.',
            'on' => 'Kihagyás',
            'off' => 'Importálás hagyományos sorként',
        ],
    ],
];
