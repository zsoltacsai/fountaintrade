<?php

declare(strict_types=1);

return [
    'names' => [
        'owner' => 'Tulajdonos',
        'manager' => 'Vezető',
        'cashier' => 'Pénztáros',
        'accountant' => 'Könyvelő',
    ],
    'two_factor_required' => 'Tulajdonosként a folytatás előtt be kell kapcsolnod a kétlépcsős azonosítást.',
    'errors' => [
        'not_a_member' => 'Ez a felhasználó nem tagja ennek a munkaterületnek.',
        'unknown_role' => 'Ez a szerepkör nem létezik ebben a munkaterületben.',
        'role_not_assignable' => 'Csak olyan szerepkört adhatsz, amelynek minden jogosultsága a tiéd is.',
        'member_not_manageable' => 'Nem kezelhetsz olyan tagot, akinek több jogosultsága van, mint neked.',
        'owner_requires_transfer' => 'A tulajdonosi szerepkört csak tulajdonosátadással lehet megadni.',
        'owner_only' => 'Ezt csak tulajdonos teheti meg.',
        'last_owner' => 'Az utolsó tulajdonos nem távolítható el, és nem fokozható le. Előbb add át a tulajdonjogot.',
        'self_change' => 'A tulajdonjogot magadnak nem adhatod át.',
        'already_owner' => 'Ez a tag már tulajdonos.',
        'reserved_name' => 'Ez a név egy beépített szerepkörnek van fenntartva.',
        'name_taken' => 'Ilyen nevű szerepkör már létezik.',
        'unknown_permission' => 'Az egyik jogosultság nem létezik.',
        'role_in_use' => 'Ezt a szerepkört még tagok használják. Előbb adj nekik másik szerepkört.',
    ],
];
