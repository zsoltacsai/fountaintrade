### 2026-12-16, fejlesztő szál, ReceiptData: az ütközéses nap feloldása (K4)
- Készült: `ReceiptConflictResolver`, `ft:receipt-data:resolve-conflict`, a `conflicting_nav_receipt` üzenet a parancsra mutat (hu/en). Tesztek: `ReceiptSubmissionTest` öt új (lezárás azonosítóval és érvénytelen azonosító, újraegyeztetés: azonos adat, nincs a NAV-nál, továbbra is eltérő; nem ütköző nap).
- A K6 ágra épül (K1 -> K3 -> K6 -> K4).
- Felület: külön gomb nincs (üzemeltetői parancs, szándékosan); a magyarázó szöveg a blokkoló üzenetben van.
- Nincs kipróbálva helyben (a GitHub CI a döntő); valódi NAV-viselkedés nincs kipróbálva.
