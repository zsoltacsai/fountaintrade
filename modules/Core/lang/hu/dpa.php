<?php

declare(strict_types=1);

return [
    'title' => 'Adatfeldolgozói szerződés',
    'description' => 'A szerződés, amely szerint a platform a munkaterületed személyes adatait a te megbízásodból kezeli.',
    'draft_notice' => 'Tervezet: ez a szöveg sablon, jogi jóváhagyásig nem kötelező érvényű.',
    'header' => [
        'effective' => 'Hatályos',
        'draft' => 'Tervezet kelte',
    ],
    'untranslated_notice' => 'Ez a szöveg az eredeti nyelvén jelenik meg.',
    'owner_only' => 'Az adatfeldolgozói szerződést csak a munkaterület tulajdonosa fogadhatja el.',
    'accepted' => 'Az adatfeldolgozói szerződést elfogadta.',
    'status' => [
        'accepted' => 'Elfogadva: :version verzió, :date',
        'pending' => 'A(z) :version verziót még nem fogadták el.',
    ],
    'actions' => [
        'accept' => 'A szerződés elfogadása',
        'download' => 'Példány letöltése',
        'owner_hint' => 'A szerződést csak a tulajdonos fogadhatja el.',
    ],
    'history' => [
        'title' => 'Elfogadási előzmények',
        'row' => ':version verzió, elfogadva: :date (:annex melléklet)',
    ],
    'banner' => [
        'message' => 'Az adatfeldolgozói szerződés (:version verzió) elfogadásra vár.',
        'action' => 'Áttekintés és elfogadás',
    ],
    'download' => [
        'accepted' => 'Elfogadva: :version verzió, :date, a szöveg lenyomata (SHA-256): :hash',
    ],
];
