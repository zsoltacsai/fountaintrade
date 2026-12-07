# Reports – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Reports/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Reports`.

## 2.0.0 (fejlesztés alatt)

- Új Reports modul (`fountaintrade/module-reports` 2.0.0): csak olvasható időszakos eladási, beszerzési, piszkozat-számla- és készletriport.
- `ReportPeriod`, `ReportService` és DTO-k; saját tábla és migráció nélkül, a Core/Catalog/Inventory/POS/Purchasing/Invoicing szerződésein.
- `/app/reports` oldal és súgó en/hu; napi eladások, top termékek, áruátvételek, piszkozat-számlák, készlet.
- CSV-export (`sales`, `purchases`, `stock`), pontosvesszős elválasztóval és UTF-8 BOM-mal.
- `reports.view` / `reports.export` (Tulajdonos, Vezető, Könyvelő).
- A POS `SaleDirectory`, az Invoicing `InvoiceDirectory` és a Purchasing `PurchaseReceiptDirectory` `between(from, to)` módszerrel bővült.
- CSV-export CWE-1236 formula injection védelem (`sanitizeCsvCell`) és a bérlői pénznem egyszeri lekérése exportonként.
