<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Árfolyam-nyilatkozat',
        'description' => 'Idegen pénznemű számlán az ÁFA forintösszegét az általad megnevezett árfolyamforrás szerint számoljuk (Áfa tv. 80/A. §). Itt rögzíted, melyik forrást alkalmazod.',
        'current' => 'Rögzített árfolyamforrás',
        'none' => 'Még nincs rögzített nyilatkozat; idegen pénznemű számla addig nem készíthető.',
        'declared_at' => 'Rögzítve: :date',
        'notified_on' => 'Bejelentés napja: :date',
        'locked' => 'Hivatalos árfolyamforrás esetén a nyilatkozat a bejelentést követő év végéig (:date) nem módosítható és nem vonható vissza.',
        'currencies' => 'Engedélyezett pénznemek: :currencies',
        'basis' => 'Árfolyamforrás',
        'basis_options' => [
            'mnb' => 'MNB hivatalos árfolyam',
            'ecb' => 'EKB-árfolyam (forintra átszámítva)',
            'manual' => 'Kézi árfolyam számlánként',
        ],
        'basis_hints' => [
            'mnb' => 'Az MNB hivatalos devizaárfolyamát a rendszer naponta tölti le; a számlán a teljesítés napját megelőző utolsó közzétett árfolyam szerepel.',
            'ecb' => 'Az Európai Központi Bank euró-referenciaárfolyamából számolt forintárfolyam; a számlán a teljesítés napját megelőző utolsó közzétett árfolyam szerepel.',
            'manual' => 'Minden számlán te adod meg az árfolyamot és a forrás megnevezését. Ez a forrás nem zárolja a nyilatkozatot.',
        ],
        'notified_on_label' => 'Az adóhatóságnak tett bejelentés napja',
        'declaration' => 'Kijelentem, hogy az árfolyamforrást az adóhatóságnak a jogszabály szerint bejelentettem, és a számlákon ezt alkalmazom.',
        'submit' => 'Nyilatkozat mentése',
        'revoke' => 'Nyilatkozat visszavonása',
        'locked_basis' => 'A zárolt nyilatkozat alatt csak ugyanaz az árfolyamforrás választható; a bejelentés napja frissíthető.',
        'back' => 'Vissza a számlákhoz',
    ],
    'declared' => 'Az árfolyam-nyilatkozatot rögzítettük.',
    'revoked' => 'Az árfolyam-nyilatkozatot visszavontuk.',
    'errors' => [
        'notification_required' => 'Hivatalos árfolyamforráshoz add meg a bejelentés mai napnál nem későbbi napját.',
        'basis_locked' => 'A hivatalos árfolyamforrást a bejelentést követő év végéig nem lehet módosítani vagy visszavonni.',
        'not_declared' => 'Nincs visszavonható nyilatkozat.',
    ],
];
