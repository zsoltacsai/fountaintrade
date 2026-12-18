# InvoicingUk – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/InvoicingUk/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog InvoicingUk`.

## 2.0.0

- A brit országprofil (OI17b, `invoicing-uk.profile` flag és `INVOICING_UK_PROFILE_ENABLED` platformkapcsoló, alapból ki): `UnitedKingdomInvoiceProfile` (`DocumentOnly`, `GBP`, `en`, adóhatósági beküldés nélkül), bérlő által megadott ÁFA-név és -mérték (`TenantSuppliedTaxRates`), az ÁFA-szám formai ellenőrzése, ÁFA-szám nélkül ÁFA nem számlázható; `uk.invoice` sablon (VAT-szóhasználat, magyar adóhatósági kifejezés nélkül); a közlés hu és en nyelven. Éles kiállítás a TD46 megerősítése előtt nincs.
