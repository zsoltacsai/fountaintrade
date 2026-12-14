# Reports – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Reports/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Reports`.

## 2.0.0

- Adatbázis-szintű összesítés: az eladási és a számla-összesítő SQL-aggregációval készül (a `SaleReportSource` és az `InvoiceReportSource` szerződésen át), az áruátvétel-lista tételsorok nélkül, a készlettábla termékkeresése egy kötegelt `ProductCatalog::findMany` hívás. A riport eredménye bájtra azonos a korábbival; 50 000 eladásnál a memóriahasználat 865 MB-ról 0,5 MB-ra, a futásidő 49 s-ról 2,6 s-ra csökkent.
- A `reports.index` és a `reports.export` útvonal a `heavy` middleware mögé került (bérlőnként 1 egyidejű nehéz kérés, felette `429` `Retry-After`-rel).

- Új Reports modul (`fountaintrade/module-reports` 2.0.0): csak olvasható időszakos eladási, beszerzési, piszkozat-számla- és készletriport.
- `ReportPeriod`, `ReportService` és DTO-k; saját tábla és migráció nélkül, a Core/Catalog/Inventory/POS/Purchasing/Invoicing szerződésein.
- `/app/reports` oldal és súgó en/hu; napi eladások, top termékek, áruátvételek, piszkozat-számlák, készlet.
- CSV-export (`sales`, `purchases`, `stock`), pontosvesszős elválasztóval és UTF-8 BOM-mal.
- `reports.view` / `reports.export` (Tulajdonos, Vezető, Könyvelő).
- A POS `SaleDirectory`, az Invoicing `InvoiceDirectory` és a Purchasing `PurchaseReceiptDirectory` `between(from, to)` módszerrel bővült.
- CSV-export CWE-1236 formula injection védelem (`sanitizeCsvCell`) és a bérlői pénznem egyszeri lekérése exportonként.
