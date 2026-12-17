<?php

declare(strict_types=1);

return [
    'errors' => [
        'audit_not_supported' => 'Ehhez az országprofilhoz nincs adóhatósági ellenőrzési adatszolgáltatás.',
        'export_in_progress' => 'Ilyen típusú export már készül; várja meg a végét.',
        'number_not_found' => 'A megadott sorszámú bizonylat nem található.',
        'series_mismatch' => 'A kezdő és a záró sorszám nem ugyanabból a számlatömbből való.',
        'invalid_range' => 'A tartomány érvénytelen: a kezdő érték nem lehet a záró után, a dátum formátuma ÉÉÉÉ-HH-NN.',
    ],
    'ui' => [
        'title' => 'Adatexport és felhasználói útmutató',
        'intro' => 'Ellenőrzési adatexport és tömeges PDF-letöltés a saját számlázó bizonylataiból. A kész csomag 7 napig tölthető le.',
        'guide' => 'Felhasználói útmutató letöltése',
        'form' => [
            'type' => 'Az export típusa',
            'range' => 'A tartomány megadása',
            'range_date' => 'Kiállítási dátum szerint',
            'range_number' => 'Sorszám szerint',
            'from_date' => 'Kezdő dátum',
            'to_date' => 'Záró dátum',
            'from_number' => 'Kezdő sorszám',
            'to_number' => 'Záró sorszám',
            'submit' => 'Export indítása',
            'private_data' => 'Magánszemély vevők nevét és címét is tartalmazza',
        ],
        'type' => [
            'tax_audit' => 'Adóhatósági ellenőrzési adatexport',
            'pdf_bundle' => 'Tömeges PDF-export',
        ],
        'problem' => [
            'incomplete' => 'Add meg a tartomány mindkét végét.',
            'order' => 'A kezdő dátum nem lehet a záró dátum után.',
            'format' => 'A dátum formátuma ÉÉÉÉ-HH-NN legyen, valós napot adj meg.',
        ],
        'confirm' => [
            'title' => 'Biztosan elindítod az exportot?',
            'body' => ':type, tartomány: :from – :to.',
            'privacy_audit_with' => 'A csomag a vevők adatait, a magánszemély vevők nevét és címét is tartalmazza. Csak arra használd, akinek jogosan átadhatod; a letöltési hivatkozás 7 napig él.',
            'privacy_audit_without' => 'A csomag a vevők adatait tartalmazza, a magánszemély vevők neve és címe nélkül. Csak arra használd, akinek jogosan átadhatod; a letöltési hivatkozás 7 napig él.',
            'privacy_pdf' => 'A PDF-ek a vevők adatait (név, cím, adószám) tartalmazzák. Csak arra használd, akinek jogosan átadhatod; a letöltési hivatkozás 7 napig él.',
            'cancel' => 'Mégse',
            'accept' => 'Export indítása',
        ],
        'notice' => [
            'created' => 'Az export elindult. Elkészültekor itt töltheted le.',
        ],
        'list' => [
            'empty' => 'Még nincs export.',
            'range' => 'Tartomány: :from – :to',
            'documents' => 'Bizonylatok száma: :count',
            'failed' => 'Nem előállítható bizonylatok: :count',
            'created' => 'Indítva: :at',
            'expires' => 'Letölthető eddig: :at',
            'download' => 'Csomag letöltése',
        ],
        'status' => [
            'queued' => 'Sorban áll',
            'running' => 'Készül',
            'ready' => 'Kész',
            'failed' => 'Sikertelen',
            'expired' => 'Lejárt',
        ],
        'download' => [
            'expired' => 'Ez az export közben lejárt, már nem tölthető le. Indíts újat.',
            'not_ready' => 'Az export még nem kész; próbáld újra, ha kész lett.',
            'failed' => 'A letöltés most nem indítható; próbáld újra később.',
        ],
        'error' => [
            'too_many_documents' => 'A tartományban túl sok bizonylat van; szűkítsd a tartományt.',
            'generation_failed' => 'Az export előállítása nem sikerült; próbáld újra.',
            'generic' => 'Az export nem indítható; próbáld újra később.',
            'throttled' => 'Túl sok kérés; várj egy percet, majd próbáld újra.',
            'forbidden' => 'Ehhez az exporthoz nincs jogosultságod, vagy a funkció nem érhető el.',
            'load' => 'Az exportok listája most nem tölthető be.',
        ],
    ],
];
