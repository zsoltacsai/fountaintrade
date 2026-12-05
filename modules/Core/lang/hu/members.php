<?php

declare(strict_types=1);

return [
    'title' => 'Csapattagok',
    'nav' => 'Csapat',
    'description' => 'Nézd meg, kinek van hozzáférése ehhez a munkaterülethez, és mit tehet.',
    'role_updated' => 'A szerepkör módosítva.',
    'removed' => 'A tag eltávolítva.',
    'ownership_transferred' => 'A tulajdonjog átadva.',
    'you' => 'Te',
    'joined' => 'Csatlakozott: :date',
    'status' => [
        'active' => 'Aktív',
        'suspended' => 'Felfüggesztve',
    ],
    'empty' => [
        'title' => 'Még nincs tag',
        'description' => 'A munkaterülethez csatlakozók itt jelennek meg a szerepkörükkel.',
    ],
    'read_only' => 'A tagokat megtekintheted, de módosítani csak a vezetők és a tulajdonosok tudják őket.',
    'invitations_hint' => 'Új tag hozzáadásához küldj meghívót.',
    'actions' => [
        'change_role' => 'Szerepkör módosítása',
        'role' => 'Szerepkör',
        'save' => 'Mentés',
        'cancel' => 'Mégse',
        'remove' => 'Eltávolítás',
        'remove_confirm' => 'Eltávolítod a(z) :name tagot ebből a munkaterületből? A hozzáférését azonnal elveszíti.',
        'transfer' => 'Tulajdonjog átadása',
    ],
    'transfer' => [
        'title' => 'Tulajdonjog átadása: :name',
        'description' => 'Az új tulajdonos minden jogosultságot megkap, a többi tulajdonos kezelését is. Erősítsd meg a jelszavaddal.',
        'password' => 'A jelszavad',
        'actor_role' => 'A szerepköröd az átadás után',
        'keep_owner' => 'Én is tulajdonos maradok',
        'submit' => 'Tulajdonjog átadása',
        'password_invalid' => 'A jelszó hibás.',
        'failed' => 'A tulajdonjogot nem sikerült átadni. Próbáld újra.',
    ],
];
