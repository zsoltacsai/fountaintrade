<?php

declare(strict_types=1);

return [
    'title' => 'Csapattagok',
    'nav' => 'Csapat',
    'description' => 'Nézd meg, kinek van hozzáférése ehhez a munkaterülethez, és mit tehet.',
    'role_updated' => 'A szerepkör módosítva.',
    'removed' => 'A tag eltávolítva.',
    'ownership_transferred' => 'A tulajdonjog átadva.',
    'two_factor_reset' => 'A kétlépcsős azonosítás visszaállítva. A tag a következő belépéskor újra beállítja.',
    'two_factor' => [
        'enabled' => 'Kétlépcsős: be',
        'disabled' => 'Kétlépcsős: ki',
        'reset' => 'Kétlépcsős visszaállítása',
        'reset_title' => ':name kétlépcsős azonosításának visszaállítása',
        'reset_description' => 'Akkor használd, ha :name elvesztette a hitelesítőjét és a helyreállító kódokat is. A titka és a helyreállító kódjai törlődnek; a következő belépéshez új beállítás kell. Erősítsd meg a jelszavaddal.',
        'reset_submit' => 'Kétlépcsős visszaállítása',
        'failed' => 'A kétlépcsős azonosítást nem sikerült visszaállítani. Próbáld újra.',
    ],
    'two_factor_mail' => [
        'subject' => 'A kétlépcsős azonosításod vissza lett állítva',
        'greeting' => 'Üdvözlünk!',
        'body' => 'A(z) :tenant munkaterület tulajdonosa vagy egyik vezetője visszaállította a fiókod kétlépcsős azonosítását. A következő belépéskor újra be kell állítanod.',
        'warning' => 'Ha ez nem várt, azonnal változtass jelszót, és fordulj a munkaterület tulajdonosához vagy az ügyfélszolgálathoz.',
    ],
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
