<?php

declare(strict_types=1);

return [
    'slip' => [
        'title' => 'Blokk #:id',
        'print' => 'Blokk nyomtatása',
        'qr_alt' => 'Blokk ellenőrző QR-kód',
        'print_action' => 'Blokk',
        'email_submit' => 'Blokk küldése',
        'email_sent' => 'A blokk e-mailben elküldve.',
        'mail' => [
            'subject' => ':merchant – :number számú blokk',
            'number' => ':number számú blokk',
            'link_intro' => 'A blokk ellenőrizhető és nyomtatható formában is elérhető:',
            'link' => 'Blokk megnyitása',
            'footer' => 'Ezt a levelet azért kaptad, mert a vásárláskor e-mail-címet adtál meg a digitális blokkhoz. Az e-mail-címet csak a blokk elküldéséhez használjuk.',
        ],
    ],
    'receipt' => [
        'title' => 'Nyugta #:id',
        'print' => 'Nyugta nyomtatása',
        'qr_alt' => 'Nyugta ellenőrző QR-kód',
        'print_action' => 'Nyugta',
        'email_submit' => 'Nyugta küldése',
        'email_sent' => 'A nyugta e-mailben elküldve.',
        'mail' => [
            'subject' => ':merchant – :number számú nyugta',
            'number' => ':number számú nyugta',
            'link_intro' => 'A nyugta ellenőrizhető és nyomtatható formában is elérhető:',
            'link' => 'Nyugta megnyitása',
            'footer' => 'Ezt a levelet azért kaptad, mert a vásárláskor e-mail-címet adtál meg a digitális nyugtához. Az e-mail-címet csak a nyugta elküldéséhez használjuk.',
        ],
    ],
];
