### 2026-12-08, Claude, ReceiptData: a POS kerekítésének használata (K9, `feat/pos-receipt-data-rounding`)
- Készült: az előnézet a POS `roundingTotal` mezőjét használja; a `CashRounding` megszűnt; a `ReceiptSerialRange` befogadja az `FT-D01-…` eszközsorozatot (napon belül egy sorozat).
- Kipróbálva: teljes ReceiptData tesztkészlet (125 teszt), Pint, PHPStan. NAV-hívás nem történt. Részletek: `details.md` „Készpénz-kerekítés”, „POS-szerződés”.
- Nyitott: több sorszámtartományos napi beküldés.
