### 2026-12-16, fejlesztő szál, ReceiptData: az ütközéses nap feloldása (K4)
- Készült: `ReceiptConflictResolver`, `ft:receipt-data:resolve-conflict`, a `conflicting_nav_receipt` üzenet a parancsra mutat (hu/en). Tesztek: `ReceiptSubmissionTest` öt új (lezárás azonosítóval és érvénytelen azonosító, újraegyeztetés: azonos adat, nincs a NAV-nál, továbbra is eltérő; nem ütköző nap).
- A K6 ágra épül (K1 -> K3 -> K6 -> K4).
- Felület: külön gomb nincs (üzemeltetői parancs, szándékosan); a magyarázó szöveg a blokkoló üzenetben van.
- Nincs kipróbálva helyben (a GitHub CI a döntő); valódi NAV-viselkedés nincs kipróbálva.
- QA-javítás: a kézi lezáráshoz a NAV-azonosító adószám- és dátumrésze egyeznie kell a bérlő beküldési adószámával és a lezárandó nappal (`id_mismatch` egyébként), a feloldás a `ReceiptDataGate::assertSystemCaller` kapun megy át (modul-jogosultság és feature flag nélkül elutasít, felhasználói jog nélkül, mert rendszer-út), és a parancs a nem létező dátumot (pl. `2026-02-30`) elutasítja. Az újraegyeztetés útja a NAV listaválaszát követi, ott az azonosító formai egyeztetése nincs.
