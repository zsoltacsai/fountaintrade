### 2026-12-16, fejlesztő szál, ReceiptData: bérlőtörlés és éles hitelesítő visszavonása (M2)
- Készült: `ReceiptDataTenantData` (eraser), `ReceiptDataDataPurger`, `ft:receipt-data:revoke-production-credentials`, `ReceiptDataCredentials::revokeProduction()` (audit); a tesztek a `ReceiptDataTenantDataTest`-ben: törlés bérlőre szűrve, a beküldések megmaradnak, minden `receipt_data_*` tábla döntést követel, a végső purge után a bérlősor törölhető, a parancs auditál.
- Szerződésváltozás: nincs (a Core `TenantDataEraser` és `TenantDataPurger` szerződését használja).
- Nincs kipróbálva helyben semmi (tulajdonosi szabály: a GitHub CI a döntő); `php -l` lefutott.
- Következő: M1 (napi hash-összevetés, `needs_correction`, értesítés, audit; a POS napi zárás utáni ClosedDayGuard-hez igazítva), majd K1, K3, K5, K4, K6 és a Reports #4, #6, #7.
- Éles NAV-beküldés: továbbra is TILOS bekapcsolni, amíg az M1, K1, K3, K5 (és ajánlottan K4, K6) nincs kész.
