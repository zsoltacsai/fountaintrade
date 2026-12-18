# InvoicingUs – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/InvoicingUs/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog InvoicingUs`.

## 2.0.0

- OI17 (QA): az állam (57 kód) és az irányítószám (ZIP, ZIP+4) ellenőrzése az eladónál és az amerikai vevőnél, a vevő állama (`buyer.state`), a TD23 figyelmeztetés a közlésben (`notices`).
- Az amerikai országprofil (OI17, `invoicing-us.profile` flag és `INVOICING_US_PROFILE_ENABLED` platformkapcsoló, alapból ki): `UnitedStatesInvoiceProfile` (`DocumentOnly`, `USD`, `en`, adóhatósági beküldés nélkül), bérlő által megadott adónév és -mérték (`TenantSuppliedTaxRates`), mezőszintű `validate()`, `us.invoice` sablon 1.0.0 ÁFA- és NAV-szöveg nélkül, a közlés szövegei (hu és en), szerződéses tesztkészlet.
