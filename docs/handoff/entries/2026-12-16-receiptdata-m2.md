### 2026-12-16, fejlesztő szál, ReceiptData: M2, bérlőtörlés és éles hitelesítő visszavonása
- Készült: a ReceiptData `TenantDataEraser` és `TenantDataPurger` (lásd `docs/modules/ReceiptData/handoff/2026-12-16-receiptdata-m2.md`), auditált visszavonó parancs, és a minden `receipt_data_*` táblára döntést követelő teszt.
- Nincs kipróbálva helyben: a tesztek, a Pint, a static (a GitHub CI a döntő).
- Éles NAV-beküldés: TILOS, amíg az M1, K1, K3, K5 nincs kész.
