### 2026-12-08, Claude, POS: e-mailes digitális nyugta (K7, `feat/pos-receipt-email`)
- Készült: `pos.receipt-email` flag; `ReceiptEmailer`, `ReceiptMail` (sorba állított, hu+en, `pos::mail.receipt.*`), `ReceiptEmailController`, `SendReceiptEmailRequest`; küldés az eladás oldaláról és az offline terminál opcionális címmezőjéből (a szinkron rögzítéskor); a cím törlése a kliensről szinkron után és az ütközésből feloldáskor.
- Szerződés: új útvonal és az offline eladás opcionális `receipt_email` mezője; Contracts nem változott.
- Kipróbálva: PHP `ReceiptEmailTest`, `OfflineSaleSyncTest`, `DeviceApiTest` (46 teszt); vitest 55; Pint, PHPStan, `ft:i18n:check`, `vp check`, `vue-tsc`. Valódi SMTP-küldés nem történt. Részletek: `details.md` „E-mailes digitális nyugta (K7)”, központi napló.
- Következő: K8.
