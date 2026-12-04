# InvoicingNavIncoming – változásnapló

## 2.0.0 (fejlesztés alatt)

- HU-only beállítási oldal a NAV Online Számla technikai felhasználójához; a titkok titkosítva, az Invoicing szerződésén át tárolódnak, és nem jelennek meg a felületen.
- NAV sandbox `tokenExchange` kapcsolatpróba; a célként használt sandbox URL a konfigurációból jön, a felületen megjelenő alap URL ugyanebből származik.
- A kapcsolatpróba útvonala rate limit mögött van (`nav-sandbox`).
- Bejövő számla letöltése nincs megvalósítva; a NAV sandbox hívás nincs kipróbálva.
