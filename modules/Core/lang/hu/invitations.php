<?php

declare(strict_types=1);

return [
    'title' => 'Csapatmeghívók',
    'nav' => 'Meghívók',
    'description' => 'Csapattagok meghívása ebbe a munkaterületbe',
    'sent' => 'Meghívó elküldve.',
    'revoked' => 'Meghívó visszavonva.',
    'accepted' => 'Meghívó elfogadva.',
    'status' => [
        'pending' => 'Függőben',
        'expired' => 'Lejárt',
        'accepted' => 'Elfogadva',
    ],
    'dates' => [
        'pending' => 'Lejár: :date',
        'expired' => 'Lejárt: :date',
        'accepted' => 'Elfogadva: :date',
    ],
    'empty' => [
        'title' => 'Még nincs meghívó',
        'description' => 'Az elküldött meghívók itt jelennek meg az állapotukkal együtt.',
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
        'description' => 'Csatlakozz a munkaterülethez az alábbi meghívóval',
        'invited_email' => 'Meghívott e-mail-cím:',
        'role' => 'Szerepkör:',
        'existing_account' => 'Ehhez az e-mail-címhez már tartozik fiók. A meghívó elfogadásához jelentkezz be.',
        'login' => 'Bejelentkezés és elfogadás',
        'submit' => 'Meghívó elfogadása',
        'name' => 'Név',
        'name_placeholder' => 'Teljes név',
        'password' => 'Jelszó',
        'confirm_password' => 'Jelszó megerősítése',
        'register' => 'Fiók létrehozása és csatlakozás',
        'plan_note' => 'A(z) :tenant meglévő csomagja alatt csatlakozol. Nem kell csomagot választanod, és saját munkaterület sem jön létre.',
        'terms_accepted' => 'Elfogadom az Általános Szerződési Feltételeket (:version verzió)',
        'privacy_accepted' => 'Tudomásul veszem az Adatkezelési tájékoztatót (:version verzió)',
    ],
    'mail' => [
        'subject' => 'Meghívást kaptál a(z) :tenant munkaterületre',
        'greeting' => 'Szia!',
        'body' => 'Meghívást kaptál a(z) :tenant munkaterületre, :role szerepkörrel.',
        'action' => 'Meghívó elfogadása',
        'expires' => 'A meghívó lejárati ideje: :date.',
        'fallback' => 'Ha a gomb nem működik, másold az alábbi hivatkozást a böngésződbe:',
    ],
    'errors' => [
        'not_found' => 'Ez a meghívó hivatkozás érvénytelen.',
        'expired' => 'Ez a meghívó lejárt.',
        'already_accepted' => 'Ezt a meghívót már felhasználták.',
        'already_member' => 'Ez az e-mail-cím már tagja ennek a munkaterületnek.',
        'email_mismatch' => 'Ez a meghívó egy másik e-mail-címre szól.',
        'authentication_required' => 'A meghívó elfogadásához jelentkezz be a meghívott e-mail-címmel.',
        'role_unavailable' => 'A meghívóban szereplő szerepkör már nem létezik. Kérj új meghívót.',
        'user_limit_reached' => 'A jelenlegi csomag felhasználói korlátját elérted. Válts csomagot, vagy távolíts el egy tagot vagy meghívót.',
        'inviter_no_longer_allowed' => 'Ez a meghívó már nem érvényes, mert a küldője már nem adhatja ezt a szerepkört. Kérj új meghívót.',
    ],
];
