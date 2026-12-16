# Reports – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Reports/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Reports`.

## 2.1.0

- Az időszak és a napi bontás a bérlő időzónájának naptári napja szerint számol (DST-biztos, a nap az átállásoknál darabolt, állandó eltolású szakaszokra bontva); az alapértelmezett időszak a bérlő mai napja.
- A számla-összesítő csak a kiállított (`issued`) számlákat adja össze a kiállítás ideje szerint; a sztornó számlák külön, jelölt sorban szerepelnek. A kártya címe „Kiállított számlák”.
- A CSV-export üres escape-karakterrel ír (`fputcsv(..., ';', '"', '')`), így a `\"` karakterpár nem töri szét a cellát (képletbeszúrás ellen).
- Az útvonalak a `reports` modul entitlementjét, az export a `reports.csv-export` funkciót is megköveteli; a CSV-gombok csomag nélkül nem jelennek meg.
- A riport összegei csak a bérlő pénznemében lévő bizonylatokból állnak; a más pénznemű bizonylatok nem adódnak hozzá, a kártyákon „Más pénznemű bizonylatok” megjegyzés mutatja a darabszámukat (`other_currencies`). A CSV-export a más pénznemű sorokat nem tartalmazza.
- A sales és purchases CSV záró `OTHER_CURRENCY_NOT_INCLUDED;<pénznem>;<darab>` sorokban jelzi a kihagyott, más pénznemű bizonylatok számát.
- Az eladási riport a visszáru külön mutatja (a visszavétel helyi napján, a napi zárás mezőivel egyezően), és a nettó forgalmat is adja; a CSV `returns*` és `turnover*` oszlopokat kapott. A CSV a szám alakú cellát (pl. negatív készlet vagy nettó forgalom) számként hagyja, a képlet-védelem a többi szövegre marad. A `reports.view` jog pénzügyi betekintést ad a forrásmodulok jogai nélkül is; ez dokumentált (`docs/permissions.md`).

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
