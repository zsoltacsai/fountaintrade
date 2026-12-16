<?php

declare(strict_types=1);

return [
    'title' => 'Munkaterület beállításai',
    'nav' => 'Munkaterület',
    'description' => 'A munkaterület nevének, nyelvének és vállalkozási profiljának kezelése.',
    'saved' => 'A munkaterület beállításai elmentve.',
    'profile_saved' => 'A vállalkozási profil elmentve.',
    'read_only' => 'Ezeket a beállításokat megtekintheted, de módosítani csak a tulajdonosok tudják őket.',
    'general' => [
        'title' => 'Általános',
        'description' => 'A munkaterület neve és alapértelmezett nyelve.',
        'name' => 'A munkaterület neve',
        'locale' => 'Alapértelmezett nyelv',
        'locale_inherit' => 'Az ország alapértelmezését követi',
        'country' => 'Ország',
        'currency' => 'Pénznem',
        'country_help' => 'Az országot és a pénznemet a regisztráció állítja be, itt nem módosítható.',
        'default_country' => 'Címek alapértelmezett országa',
        'default_country_inherit' => 'A cég országát követi',
        'default_country_help' => 'Az új vevők, szállítók és telephelyek ezzel az országgal indulnak. Az egyes rekordokon továbbra is átírhatod.',
        'save' => 'Mentés',
    ],
    'profile' => [
        'title' => 'Vállalkozási profil',
        'description' => 'Kapcsolattartási adatok, számlázási alapértékek és a munkaterület időzónája.',
        'legal_name' => 'Hivatalos cégnév',
        'legal_name_help' => 'A hivatalos név, az adószám és a cím a számlázási adatok része, ezeket itt nem lehet szerkeszteni.',
        'short_name' => 'Rövid név',
        'contact_name' => 'Kapcsolattartó',
        'contact_email' => 'Kapcsolattartó e-mail-címe',
        'contact_phone' => 'Kapcsolattartó telefonszáma',
        'invoice_notification_email' => 'Számlaértesítő e-mail-cím',
        'payment_method' => 'Alapértelmezett fizetési mód',
        'payment_terms' => 'Fizetési határidő (nap)',
        'timezone' => 'Időzóna',
        'timezone_help' => 'Az időpontok ebben az időzónában jelennek meg, például a blokkokon. A napi zárást ez nem érinti.',
        'save' => 'Profil mentése',
        'missing' => [
            'title' => 'Nincs vállalkozási profil',
            'description' => 'Ehhez a munkaterülethez még nincs vállalkozási profil, ezért itt nincs mit szerkeszteni.',
        ],
    ],
    'payment_methods' => [
        'transfer' => 'Átutalás',
        'cash' => 'Készpénz',
        'card' => 'Kártya',
    ],
];
