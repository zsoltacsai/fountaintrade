<?php

declare(strict_types=1);

return [
    'mail' => [
        'subject' => ':issuer – :number számla',
        'heading' => ':issuer számlát küldött',
        'intro' => 'A számla PDF formátumban a levél mellékletében található.',
        'number' => 'Számlaszám',
        'amount' => 'Fizetendő összeg',
        'due_date' => 'Fizetési határidő',
        'attachment' => 'A számlát a mellékletben találod.',
        'footer' => 'Ezt a levelet a számla kiállítója kérésére küldtük. Kérdéseddel a kiállítót keresheted: erre a levélre válaszolva hozzá érkezik a leveled.',
    ],
    'sent' => 'A számla küldése elindult.',
    'quota_warning' => 'Ebben a hónapban túllépted a csomagod számlalevél-keretét. A levél elment, de érdemes csomagot váltanod.',
    'statuses' => [
        'queued' => 'Várakozik',
        'sending' => 'Küldés alatt',
        'sent' => 'Elküldve',
        'delayed' => 'Késik',
        'delivered' => 'Kézbesítve',
        'failed' => 'Nem sikerült',
        'suppressed' => 'Letiltott cím',
        'bounced' => 'Visszapattant',
        'complained' => 'Spamnek jelölte',
    ],
    'errors' => [
        'invoice_not_sendable' => 'Csak kiállított számlát lehet elküldeni.',
        'pdf_missing' => 'A számla PDF-je nem érhető el, ezért nem küldhető el.',
        'pdf_too_large' => 'A számla PDF-je meghaladja a 10 MB-os mellékletkorlátot.',
        'no_recipients' => 'Adj meg legalább egy e-mail-címet.',
        'too_many_recipients' => 'Legfeljebb három címzettnek küldhetsz egyszerre.',
        'invalid_recipient' => 'Az egyik e-mail-cím érvénytelen.',
        'message_too_long' => 'Az üzenet túl hosszú.',
        'message_invalid' => 'Az üzenet csak sima szöveg lehet: hivatkozás, e-mail-cím és HTML nem szerepelhet benne.',
        'recipient_blocked' => 'Erre a címre korábban nem sikerült kézbesíteni, vagy a címzett spamnek jelölte a levelet. Javítsd ki a címet, vagy adj meg másikat.',
        'recipient_suppressed' => 'Erre a címre a rendszer nem küld levelet.',
        'rate_limited' => 'Túl sok levelet indítottál rövid idő alatt. Próbáld újra később.',
        'delivery_in_progress' => 'Ez a küldés még folyamatban van.',
        'recipient_cleared' => 'A cím a megőrzési idő lejárta miatt törlődött, ezért az újraküldés nem lehetséges. Add meg újra a címet.',
    ],
];
