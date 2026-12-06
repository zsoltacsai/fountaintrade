# Import modul – átadási napló

A modul átadási naplója. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/Import/AGENTS.md`](../../../modules/Import/AGENTS.md). A részletek és a döntések: [`details.md`](details.md).

Újabb bejegyzés kerüljön legfelülre.

### 2026-12-06, Claude, I3: beszállító célpont (`feat/import-suppliers-csv`)
- A motor változatlan; új: `import.suppliers` flag, az `import.available` middleware (termék-PR) és a menü `feature` listája a három flaggel. A `suppliers` célpontot a Purchasing valósítja meg (`purchasing.manage`, az Üzlet csomagtól).
- Tesztek: `ImportSuppliersFlowTest` (13), `PermissionMatrixTest` bővítve (egyetlen flag, csomag és jogosultság a beszállító-célpontra); a segéd (`InteractsWithImports`) a célpontot paraméterként kapja.
- Döntések: D22, D23 (`details.md`). Következő: I2, I4, I5.
### 2026-12-06, Claude, I6: induló készlet célpont és bármely-célpont kapuzás (`feat/import-opening-stock-csv`)
- Készült: `import.stock` feature flag a `module.json`-ban; a menüpont `feature` listája az `import.stock` flaggel bővült (a bármely-célpont kapuzást az `import.available` middleware adja, a main-ből). A célpont az Inventoryban él (`Inventory\Import\StockImportTarget`), a motor nem változott. `ImportStockFlowTest` (10 teszt) az Import tesztjei között.
- Döntés: a célpont a saját flagjén és jogosultságán át kapuzott (`TargetAccess`); a motor-szintű 404 csak akkor jön, ha egyetlen célpont flagje sem aktív.
- Kipróbálva/Nincs kipróbálva: lásd a központi napló bejegyzését.
- Következő: I2 (XLSX/XLS), I3 (sablonok), I4 (termék-célpont), I5 (visszavonás).

### 2026-12-06, Claude, termék-célpont a motorra (`feat/import-products-csv`)
- Készült: `import.available` útvonal-middleware (a célpont-flagek függetlenek), `import.products` flag, menü több flaggel; a Catalog oldalán `ProductWriter`, `ProductRules`, `ProductInputNormalizer` (az űrlap és az import közös szabálya és írási útja), `Import\ProductImportTarget`, `ProductCreated`/`ProductUpdated` `importRunId`, hu+en `import.php`, `import.products` flag az Importban. Döntések és indoklás: `details.md` (Import döntések P1-P4) és a központi napló.
- Kipróbálva: `ProductImportTargetTest` és az Import termék-folyam tesztjei; lásd a központi naplót a CI-lépésekkel.
- Nincs kipróbálva: lásd a központi napló.
- Következő: a Catalog új mezői (vonalkód, ár, ÁFA, márka, mértékegység) a célpont `fields()` listájába; a kézi űrlap `products` korlátja.

### 2026-12-05, Claude, I1: ügyfél-CSV import (`feat/import-i1-customers-csv`)
- Kiindulás: `main` (`0b0a74c`), a [`import-module-design.md`](../../import-module-design.md) szerint. Előfeltétel a terv D20 pontja (normalizált, indexelt adószámkulcs).
- Készült:
  - Core: `Contracts\Import` névtér (`ImportTarget` és értékobjektumok, tag-regisztráció), szerződéses teszt.
  - Customers: `tax_number_key` bővítő migráció + `BackfillCustomerTaxNumberKey` + `ft:customers:backfill-tax-number-key` (telepítési expand-lépés) + lusta `CustomerTaxKeyRepair`; `CustomerWriter`, `CustomerInputNormalizer`, `CustomerRules` (az űrlap és az import ugyanazt használja); `CustomerImportTarget`; az események `importRunId`-t kaptak.
  - Import: új modul (`import_runs`, `import_run_rows`; feltöltés, kódolás- és elválasztófelismerés, hozzárendelés, előnézet, ellenőrzés, próbafuttatás, szakaszos futás, megszakítás, folytatás, hibajelentés, prune, értesítés, audit), `/app/import` felület (`import/Index`, `import/Run`), oldalsáv-menüpont, `import.view`/`import.run`, `import.customers` flag, `import-upload|start|process|download` limiterek, napi `ft:import:prune`.
  - Gyökér: `composer.json`/`composer.lock` (a lock-ot kézzel bővítettem a meglévő formázásban, a `content-hash` a Composer által számolt érték), `docs/permissions.md`, modul-összesítő.
- Döntések: lásd a `details.md` „Döntések” táblázatát (D1–D21, plusz: `import-process` limiter, szigorú `Entitlements::hasModule` a modulra és a célmodulra; az `IMPORT_*` környezeti változók nincsenek, a `config/import.php` rögzített értékeket tartalmaz, mert az `env()` hívás csak a gyökér `config/` alatt engedélyezett).
- Kipróbálva (Docker, helyben):
  - Szűrt PHPUnit futás (`Customer|Import|PermissionMatrix|RateLimit|ModuleManager|ModuleSystem|SourceHygiene|Architecture|Permissions|FeatureCatalog|Plan`): 372 teszt zöld (1489 állítás), benne az Import (folyamat, bérlő-elkülönítés, feltöltési korlátok, jogosultsági mátrix, értékfeldolgozás, CSV-olvasás, forrás-higiénia), a Core `ImportContractTest` és a Customers tesztek.
  - `ci lint` (Pint, composer validate, AGENTS-méret 30 087 / 32 768 bájt, i18n-ellenőrzés) zöld; `ci static` (PHPStan + phpat) zöld; `vite build`, `vp check`, `vue-tsc` zöld.
  - Hibák, amiket a futtatás talált és javítottam: `ImportUploader::displayName` hibás escape-je (ParseError), a `ValueParser` tizedesvessző-kezelése (`1 234,50` → `123450`), az `ImportFinishedNotification::$locale` ütközése a Laravel `Notification` ősosztállyal, `env()` a modul configjában, a Run.vue `router.delete` hibás hívása.
- Nincs kipróbálva: a GitHub `CI Gate` (a push után); a teljes teszt-készlet helyben (hosszú futás, a CI futtatja); `compat` (előző kiadás az új sémán); böngészős végigjátszás (a felület csak buildelve és típusellenőrizve van); valódi RustFS/S3 feletti feltöltés kézzel; 100 000 soros terheléses futás; valódi magyar exportfájlok (Windows-1250 / ISO-8859-2 megkülönböztetés); az e-mail-egyezés kis- és nagybetű-érzéketlensége MariaDB-n külön tesztelve; XLSX/XLS (I2).
- QA-javítások (független QA a `b53c35a` fején, nincs blokkoló): (1) `RunWorkflow::resume()` is a bérlő/célpont zár alatt futtatja a „foglalt” ellenőrzést, mint a `start()` (közös `withExclusiveTarget`); (2) az ügyfél címalapú tartalék-egyeztetés lapozva keresi a találatokat (nincs csendes 50-es vágás); (3) `docs/audit.md`: `import.*` műveletek; (6) Windows-1250/ISO-8859-2 ágon szigorú konverzió, érvénytelen bájt `encoding_unreadable`; (7) `docs/module-overview.md` elírás. Új tesztek: resume elutasítás aktív futás mellett, 51 azonos nevű vevő, érvénytelen bájt.
- Elfogadva/halasztva (QA 4., 5., 8., 9. pont, az orchestrátor jelölése szerint): nincs kipróbálva és nincs javítva ebben a PR-ben; a felvett döntések a `docs/modules/Import/details.md`-ben.
- Következő: `CI Gate` zöldre; az Architekt döntése a `CsvCell` Core-ba költöztetéséről (D16); I2 (XLSX), I3 (sablonok), I4 (termék), I5 (visszavonás, beszállító).
