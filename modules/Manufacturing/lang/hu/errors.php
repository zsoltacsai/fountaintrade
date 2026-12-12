<?php

declare(strict_types=1);

return [
    'unknown_product' => 'A lista egyik terméke nem létezik a katalógusban.',
    'inactive_product' => 'Archivált termék nem használható.',
    'invalid_quantity' => 'A mennyiség pozitív szám lehet, legfeljebb három tizedessel.',
    'amount_too_large' => 'A mennyiség túl nagy.',
    'invalid_line' => 'Egy sor hibás: ellenőrizd a mennyiségeket, a veszteséget és a helyettesítőket.',
    'duplicate_component' => 'Egy komponens csak egyszer szerepelhet az anyagjegyzékben.',
    'self_component' => 'A termék nem lehet a saját komponense.',
    'empty_bom' => 'Adj hozzá legalább egy komponenst.',
    'bom_not_editable' => 'Csak a piszkozat anyagjegyzék módosítható vagy törölhető. Hozz létre új verziót.',
    'bom_cycle' => 'A komponensek miatt a termék közvetlenül vagy más termékeken át önmagát tartalmazná.',
    'bom_too_deep' => 'Az anyagjegyzékek túl mélyen ágyazódnak egymásba (legfeljebb 10 szint).',
    'draft_exists' => 'Ennek a terméknek már van piszkozat verziója. Fejezd be vagy told el előbb.',
    'invalid_validity' => 'Az érvényességi dátumok hibásak.',
    'validity_overlap' => 'A kezdő dátumnak későbbinek kell lennie, mint a már aktív verzió kezdete.',
    'invalid_transition' => 'Ez a művelet a jelenlegi állapotban nem lehetséges.',
    'feature_disabled' => 'A gyártásnak ez a része ebben a munkaterületben nem érhető el.',
    'substitute_unit_mismatch' => ':substitute egysége eltér a(z) :component egységétől. Az egységeket nem váltjuk át, ezért azonos egységű helyettesítőt adj meg.',
    'bom_graph_too_large' => 'Az aktív anyagjegyzékek túl nagyok a körkörösség ellenőrzéséhez (legfeljebb 50000 komponens-kapcsolat).',
    'invalid_due_date' => 'A határidő érvénytelen.',
    'no_active_bom' => 'Ennek a terméknek ma nincs érvényes aktív anyagjegyzéke.',
    'unknown_location' => 'A telephely nem létezik.',
    'inactive_location' => 'A telephely nem aktív.',
    'order_not_editable' => 'Csak a tervezett rendelés módosítható.',
    'invalid_order_transition' => 'Ez a művelet a rendelés jelenlegi állapotában nem végezhető el.',
    'close_reason_required' => 'Adj meg indoklást.',
    'generic' => 'A kérést nem sikerült végrehajtani.',
];
