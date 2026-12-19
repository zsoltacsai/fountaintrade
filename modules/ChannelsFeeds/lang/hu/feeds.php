<?php

declare(strict_types=1);

return [
    'title' => 'Termékfeedek',
    'description' => 'Oszd meg a termékkatalógust árösszehasonlító oldalakkal és shopping csatornákkal egy titkos feed-címen keresztül.',
    'back' => 'Vissza a csatornákhoz',
    'empty' => 'Még nincs feed.',
    'limit' => 'Legfeljebb :limit feeded lehet.',
    'format' => [
        'google_merchant' => 'Google Merchant (RSS 2.0)',
    ],
    'columns' => [
        'name' => 'Név',
        'format' => 'Formátum',
        'language' => 'Nyelv',
        'currency' => 'Pénznem',
        'status' => 'Állapot',
        'actions' => 'Műveletek',
    ],
    'status' => [
        'enabled' => 'Aktív',
        'disabled' => 'Letiltva',
    ],
    'create' => [
        'title' => 'Új feed',
        'name' => 'Név',
        'locale' => 'Nyelv',
        'currency' => 'Pénznem (ISO-kód, például HUF)',
        'link_template' => 'Terméklap címe',
        'link_hint' => 'https://-sel kell kezdődnie és tartalmaznia kell a {sku} jelölőt, amelyet a termék cikkszáma helyettesít.',
        'image_template' => 'Termékkép címe',
        'image_hint' => 'https://-sel kell kezdődnie. A {sku} jelölővel termékenként más képre mutathatsz.',
        'only_in_stock' => 'Csak raktáron lévő termékek',
        'submit' => 'Feed létrehozása',
    ],
    'locales' => [
        'hu' => 'Magyar',
        'en' => 'Angol',
    ],
    'actions' => [
        'rotate' => 'Új cím',
        'enable' => 'Engedélyezés',
        'disable' => 'Letiltás',
        'delete' => 'Törlés',
        'confirm_delete' => 'Törlöd ezt a feedet? A címe megszűnik működni.',
        'confirm_rotate' => 'Új címet készítesz? A mostani azonnal megszűnik működni.',
    ],
    'revealed' => [
        'title' => 'A feed címe',
        'warning' => 'Másold ki most: csak egyszer látható. Aki ismeri ezt a címet, olvashatja a termékfeedet.',
        'copy' => 'Másolás a vágólapra',
        'copied' => 'Kimásolva',
        'dismiss' => 'Kimásoltam',
    ],
    'outcome' => [
        'created' => 'A feed létrejött.',
        'rotated' => 'A feed új címet kapott.',
        'enabled' => 'A feed engedélyezve.',
        'disabled' => 'A feed letiltva.',
        'deleted' => 'A feed törölve.',
    ],
    'errors' => [
        'generic' => 'A művelet nem hajtható végre.',
        'invalid_name' => 'Adj meg legfeljebb 120 karakteres nevet.',
        'invalid_locale' => 'Válassz magyar vagy angol nyelvet.',
        'invalid_currency' => 'Adj meg hárombetűs pénznemkódot.',
        'invalid_template' => 'A címeknek https://-sel kell kezdődniük, nem tartalmazhatnak szóközt, és a terméklap címének tartalmaznia kell a {sku} jelölőt.',
        'name_taken' => 'Már van ilyen nevű feed.',
        'profile_limit_reached' => 'Elérted a feedek számának korlátját; előbb törölj egyet.',
    ],
];
