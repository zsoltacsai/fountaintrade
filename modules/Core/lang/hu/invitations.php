<?php

declare(strict_types=1);

return [
    'title' => 'Csapatmeghívók',
    'sent' => 'Meghívó elküldve.',
    'revoked' => 'Meghívó visszavonva.',
    'accepted' => 'Meghívó elfogadva.',
    'mail' => [
        'subject' => 'Meghívást kaptál a(z) :tenant fiókba',
        'greeting' => 'Üdvözlünk,',
        'body' => 'Meghívást kaptál a(z) :tenant munkaterületre (:role szerepkör).',
        'action' => 'Meghívó elfogadása',
        'expires' => 'A meghívó lejárati ideje: :date.',
        'fallback' => 'Ha a gomb nem működik, másold be az alábbi hivatkozást a böngészőbe:',
    ],
    'errors' => [
        'not_found' => 'Ez a meghívó hivatkozás érvénytelen.',
        'expired' => 'Ez a meghívó lejárt.',
        'already_accepted' => 'Ezt a meghívót már felhasználták.',
        'already_member' => 'Ez az e-mail-cím már tagja ennek a munkaterületnek.',
        'email_mismatch' => 'Ez a meghívó egy másik e-mail-címre szól.',
        'authentication_required' => 'A meghívó elfogadásához lépj be a meghívott e-mail-címmel.',
        'forbidden' => 'Nincs jogosultságod a munkaterület meghívóinak kezeléséhez.',
    ],
];
