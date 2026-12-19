<?php

declare(strict_types=1);

return [
    'receipt' => [
        'title' => 'Blokk vagy nyugta',
        'description' => 'Mi szerepeljen a vásárlás utáni, megjelenített és nyomtatott bizonylaton. Ez csak a megnevezést érinti, a tartalmat és a sorszámozást nem, és a NAV felé semmit nem kapcsol be. A POS beállításaiban később átállíthatod.',
        'legend' => 'Mi legyen a bizonylat neve?',
        'kinds' => [
            'slip' => [
                'label' => 'Blokk',
                'help' => 'A mostani működés: a vásárlás után „blokk” szerepel a bizonylaton.',
            ],
            'receipt' => [
                'label' => 'Nyugta',
                'help' => 'A bizonylaton „nyugta” szerepel.',
            ],
        ],
        'note' => 'A „nyugta” megnevezéshez a jogszabály tartalmi elemeket kér. Egyeztess a könyvelőddel, mielőtt ezt választod.',
    ],
];
