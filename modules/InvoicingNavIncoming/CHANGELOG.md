# InvoicingNavIncoming – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/InvoicingNavIncoming/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog InvoicingNavIncoming`.

## 2.0.1

- A NAV-token hívás nem követ átirányítást.

## 2.0.0

- A NAV-token kérés a közös `invoicing.nav.software` konfigurációból olvassa a szoftveradatokat; a `config/invoicing-nav-incoming.php` csak a `sandbox_url`-t tartja (OI0b).

- HU-only beállítási oldal a NAV Online Számla technikai felhasználójához; a titkok titkosítva, az Invoicing szerződésén át tárolódnak, és nem jelennek meg a felületen.
- NAV sandbox `tokenExchange` kapcsolatpróba; a célként használt sandbox URL a konfigurációból jön, a felületen megjelenő alap URL ugyanebből származik.
- A kapcsolatpróba útvonala rate limit mögött van (`nav-sandbox`).
- Bejövő számla letöltése nincs megvalósítva; a NAV sandbox hívás nincs kipróbálva.
