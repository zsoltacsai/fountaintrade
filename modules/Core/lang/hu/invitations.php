<?php

declare(strict_types=1);

return [
    'title' => 'Csapatmeghívók',
    'nav' => 'Meghívók',
    'description' => 'Csapattagok meghívása ebbe a munkaterületbe',
    'sent' => 'Meghívó elküldve.',
    'revoked' => 'Meghívó visszavonva.',
    'accepted' => 'Meghívó elfogadva.',
    'roles' => [
        'manager' => 'Vezető',
        'cashier' => 'Pénztáros',
        'accountant' => 'Könyvelő',
    ],
    'form' => [
        'email' => 'E-mail-cím',
        'email_placeholder' => 'kollega@example.com',
        'role' => 'Szerepkör',
        'submit' => 'Meghívó küldése',
        'revoke' => 'Visszavonás',
    ],
    'accept' => [
        'title' => 'Meghívó elfogadása',
        'description' => 'Csatlakozzon a munkaterülethez az alábbi meghívóval',
        'invited_email' => 'Meghívott e-mail-cím:',
        'role' => 'Szerepkör:',
        'existing_account' => 'Ehhez az e-mail-címhez már tartozik fiók. A meghívó elfogadásához jelentkezzen be.',
        'login' => 'Bejelentkezés és elfogadás',
        'submit' => 'Meghívó elfogadása',
        'name' => 'Név',
        'name_placeholder' => 'Teljes név',
        'password' => 'Jelszó',
        'confirm_password' => 'Jelszó megerősítése',
        'register' => 'Fiók létrehozása és csatlakozás',
    ],
    'mail' => [
        'subject' => 'Meghívást kapott a(z) :tenant munkaterületre',
        'greeting' => 'Üdvözöljük!',
        'body' => 'Meghívást kapott a(z) :tenant munkaterületre, :role szerepkörrel.',
        'action' => 'Meghívó elfogadása',
        'expires' => 'A meghívó lejárati ideje: :date.',
        'fallback' => 'Ha a gomb nem működik, másolja az alábbi hivatkozást a böngészőjébe:',
    ],
    'errors' => [
        'not_found' => 'Ez a meghívó hivatkozás érvénytelen.',
        'expired' => 'Ez a meghívó lejárt.',
        'already_accepted' => 'Ezt a meghívót már felhasználták.',
        'already_member' => 'Ez az e-mail-cím már tagja ennek a munkaterületnek.',
        'email_mismatch' => 'Ez a meghívó egy másik e-mail-címre szól.',
        'authentication_required' => 'A meghívó elfogadásához jelentkezzen be a meghívott e-mail-címmel.',
    ],
];
