<?php

declare(strict_types=1);

return [
    'target' => 'Anyagjegyzékek',
    'fields' => [
        'output_sku' => 'Kimenő termék cikkszáma',
        'output_quantity' => 'Tételméret (kimenő mennyiség)',
        'component_sku' => 'Komponens cikkszáma',
        'quantity' => 'Komponens mennyisége',
        'loss_percent' => 'Veszteség (%)',
    ],
    'options' => [
        'fulfilment' => 'Az importált anyagjegyzékek teljesítési módja',
        'fulfilment_help' => 'Készletre gyártás: a terméket gyártási rendelés állítja elő. Eladáskori összeszerelés: a komponensek az eladáskor fogynak a készletből. Az importált piszkozatokat az import soha nem aktiválja automatikusan.',
        'values' => [
            'make_to_stock' => 'Készletre gyártás',
            'assemble_on_sale' => 'Eladáskori összeszerelés',
        ],
    ],
    'issues' => [
        'unknown_product' => 'Nincs ilyen cikkszámú termék a katalógusban.',
        'product_archived' => 'A termék archivált, nem szerepelhet anyagjegyzékben.',
        'self_component' => 'Egy termék nem lehet önmaga komponense.',
        'quantity_not_positive' => 'A mennyiségnek nullánál nagyobbnak kell lennie.',
        'quantity_precision' => 'A mennyiségnek legfeljebb három, a veszteségnek legfeljebb két tizedesjegye lehet.',
        'quantity_too_large' => 'A mennyiség túl nagy.',
        'loss_out_of_range' => 'A veszteségnek 100 százalék alatt kell lennie.',
        'draft_exists' => 'A terméknek már van piszkozat-verziója, amelyet nem ez az import hozott létre. Fejezd be vagy told előbb.',
        'output_quantity_mismatch' => 'A tételméret eltér az ugyanahhoz a termékhez tartozó korábbi sorokban megadottól.',
        'component_already_listed' => 'A komponens már szerepel az import által létrehozott piszkozatban, ezért a sor kimaradt.',
        'new_version_of_active' => 'A terméknek van aktív anyagjegyzéke; az import új piszkozat-verziót hoz létre, amelyet neked kell aktiválnod.',
        'import_unavailable' => 'Az anyagjegyzék-import nem érhető el ennél a munkaterületnél (a funkció ki van kapcsolva, vagy a modul nincs a csomagban).',
        'import_not_permitted' => 'Az importot indító felhasználónak már nincs joga az anyagjegyzékek kezeléséhez.',
    ],
];
