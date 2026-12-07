# Inventory modul – átadási napló

A modul átadási naplója, az `AGENTS.md`-ből kiszervezve, változatlan bejegyzésekkel. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/Inventory/AGENTS.md`](../../../modules/Inventory/AGENTS.md). A részletek: [`details.md`](details.md).

Újabb bejegyzés kerülj felülre.

> **Archívum.** Ez a fájl változatlan archívum, új bejegyzés nem kerül ide (a CI ellenőrzi). Az új bejegyzés külön fájl: `docs/modules/Inventory/handoff/<ÉÉÉÉ-HH-NN>-<téma>.md`; a szabály: [`docs/handoff/README.md`](../../handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --module Inventory`.

### 2026-12-07, Claude, alacsony készlet, átvezetés, leltár (`feat/catalog-inventory-completion`)
- Készült: `inventory_stock_thresholds`, `LowStockMonitor`, `LowStockReached` (küszöb-átlépéskor); `inventory_stock_transfers` + `StockTransfers` (azonnali, atomi, `TransferOut`/`TransferIn`); `inventory_stock_takes` + `StockTakes`; felületek (`LowStock`, `Transfers`, `StockTakes`, `StockTake`); a készletlista `findMany`-vel old fel. Döntések: `details.md` „Alacsony készlet, átvezetés, leltár (L1–L3)”.
- Szerződésváltozás: additív (új szerződések és események, `StockMovementReason::TransferOut|TransferIn`); a kézi mozgásűrlap csak a kézi okokat fogadja.
- Kipróbálva: Inventory PHPUnit (új: `LowStockTest`, `StockTransferTest`, `StockTakeTest`); PHPStan a modulra, Pint, `ft:i18n:check`, `vue-tsc`.
- Nincs kipróbálva: böngészős végigjátszás; párhuzamos átvezetés valódi két kapcsolattal; a teljes suite és a `compat` a `CI Gate`-en.
- Következő: lot/FEFO, „úton lévő” átvezetés, a készletlista keresése és lapozása, értesítő csatorna a `LowStockReached` eseményre.

### 2026-12-06, Claude, Inventory: induló készlet import, vonalkód és raktár-paraméter (Import I4 profilokhoz, `feat/import-i4-profiles-jutasoft-axelpro`)
- Készült (`StockImportTarget`, additív): új `barcode` mező (a cikkszám üres esetén a `ProductCatalog::findByBarcode` oldja fel a terméket, ismeretlen: `unknown_product` a `barcode` mezőn; a cikkszám erősebb), a `sku` már nem önmagában kötelező (a kettő közül az egyik kell), új természetes kulcs `(barcode, location)`, új `default_location` opció (a bérlő aktív telephelyei; a telephely nélküli sorokra érvényes figyelmeztetés nélkül, a sor saját cellája erősebb; inaktív vagy más bérlő telephelye hiba). Fordítás hu+en.
- Szerződésváltozás: nincs (a `ProductCatalog::findByBarcode` a Catalog #99-es szelete; a célpont mezői és opciói az Import motor felé additívak).
- Kipróbálva (Docker): `StockImportTargetTest` 29 teszt (vonalkód-keresés, cikkszám elsőbbsége, másik bérlő vonalkódja, választott telephely, inaktív/idegen telephely, a telephely-opció tartalma). Nincs kipróbálva: a teljes tesztkészlet helyben (a `CI Gate` futtatja).
- Következő: lásd az Import napló I4 bejegyzését.


### 2026-12-06, Claude, Import I6: induló készlet CSV célpont (`feat/import-opening-stock-csv`)
- Készült: `Import\StockImportTarget` (`stock`, `import.stock` flag, `import.run` + `inventory.stock.manage`), `QuantityParser`, `inventory::import.*` fordítások; `StockMovementInput`/`StockChanged` opcionális `importRunId` (audit: `import_run_id`). Termék: `ProductCatalog::findBySku` (új Catalog-szerződés nincs); telephely: kód, majd egyedi név, hiányában az egyetlen aktív telephely; írás: `StockLedger::record()`, `Adjustment`, megjegyzés `Opening stock import #<futás>`.
- Döntések (részletek a `details.md` „Import: induló készlet” szakaszában): (1) idempotencia állapot-alapú, de alapból csak az első indulásra ír (`existing_stock=keep`: meglévő készlettörténetnél a sor kimarad), mert egy régi vagy újra feltöltött fájl a tisztán célállapot-alapú módban visszaírná az eladott készletet; `reconcile` opcióval a különbözet könyvelhető; (2) nincs új `Opening` ok (D13); (3) a mennyiség `Text` mező és saját értelmező, mert az általános tizedes-értelmező az `1,500`-at 1500-nak olvasná; (4) vonalkód és beszerzési egységár nincs (a Catalog/készletmodell nem tárolja).
- Kipróbálva: `modules/Inventory/tests/Import` (QuantityParser, StockImportTarget) és `modules/Import` (ImportStockFlowTest és a meglévők) zöld; `ci lint` zöld. Nincs kipróbálva: teljes tesztkészlet, böngésző, nagy fájl, valódi exportfájlok, a két ügynök (két kapcsolat) valódi párhuzamos futása a telephelyzár alatt.
- Következő: vonalkód szerinti feloldás a Catalog vonalkód-szelete után; beszerzési ár; leltár (`stock_takes`) abszolút értékű helyesbítéssel.

### 2026-12-01, Claude, a main beolvasztása és az F2 lezárása
- Készült:
  - A #44 (Customers) mainbe olvadása (`6f98015`) után a #43 ág konfliktusának feloldása (`835be56`): `AGENTS.md`, `composer.json`, `composer.lock`, `docs/handoff-log.md`, `docs/permissions.md`, `AppSidebar.vue` – mindkét fél változása megmaradt, a main-oldali 39 fájl hiánytalanul bejött; force-push nem történt.
  - Az E2E spec (`e2e/specs/inventory.spec.ts`) átalakítása: a POST után nem küld újra, hanem reloaddal pollozza a szerver állapotát (20 × 3 s), és naplózza a poll sorszámát. Az újrapróbáló hurok korábban duplán alkalmazta a mozgást, ezért lett a várt 3 helyett 1.
- Kipróbálva:
  - Playwright E2E a helyi stacken (`http://localhost:23430`, demo manager), a mergelt kódon: **2/2 zöld – chromium 2,6 perc, firefox 1,8 perc**, a lépések a poll 1–2 alatt látszottak.
  - A teljes helyi CI és a GitHub `CI Gate` a központi napló bejegyzésében (1037 teszt, 7/7 zöld).
- Nincs kipróbálva: az E2E a CI runneren; éles séma; nagy adathalmaz.
- Utólag: a #43 PR a `835be56` headen beolvadt a mainbe (`ad377d8`); ez a naplóbejegyzés és az E2E-poll javítás külön követő PR-ban megy. Utána átvezetés (`stock_transfers`) és leltár (`stock_takes`).

### 2026-11-30, Claude, felhasználói súgó (F5) és Playwright E2E (F2)
- Készült:
  - **Súgóoldal:** `/app/inventory/help` (`HelpController::show`, Inertia `inventory/Help`), `en`/`hu` tartalommal: első lépések, telephelyek, készletmozgások, mennyiségi szabályok (három tizedes, vessző/pont, nincs negatív, felső határ), jogosultságok és tipikus elutasítások. A menü új „Súgó” pontja és a telephely- és készletoldal „Súgó” gombja nyitja; a hozzáférés a `inventory.locations.view` vagy `inventory.stock.view` valamelyikéhez kötött.
  - **Playwright E2E:** `e2e/playwright.config.ts` (chromium és firefox, `E2E_BASE_URL`, `E2E_EMAIL`, `E2E_PASSWORD`, `E2E_PRODUCT_SKU`), `e2e/specs/inventory.spec.ts` (bejelentkezés, telephely létrehozása, bevételezés, kiadás, elutasított kiadás, súgó megnyitása), `npm run e2e`, `@playwright/test` dev-függőség, `e2e/.results` a `.gitignore`-ban.
- Kipróbálva:
  - `docker compose run --rm test php artisan test modules/Inventory/tests --compact` – **64 teszt / 220 assertion** zöld (a három új súgóteszttel).
  - `docker compose run --rm ci` – lásd a központi napló bejegyzését (a súgóoldallal együtt).
  - Playwright E2E a helyi Docker stacken (`http://localhost:23430`, demo manager): a bejelentkezés, a telephely létrehozása és a bevételezés a szerveren végbement (a telephely- és mozgássorok létrejöttek), de a böngésző a POST utáni Inertia-követést megszakította (nginx `499`), ezért a készletoldal nem frissült a várt időn belül; a host CPU 100%-on futott (másik worktree stackje), a kéréslatencia 2–10 s. A futás nem zöld, a hiba a környezethez kötött.
- Nincs kipróbálva: az E2E zöld futása terheletlen gépen/CI runneren; böngészős kézi végigjátszás; éles séma; a GitHub `CI Gate`.
- Következő: az E2E futtatása terheletlen környezetben (F2 lezárása), utána átvezetés (`stock_transfers`) és leltár (`stock_takes`).

### 2026-11-30, Claude, QA második kör: esemény-, FK- és kód-verseny tesztek
- Készült:
  - `InventoryEventTest` `Event::fake()`-kel, tranzakció nélküli `DatabaseTruncation` teszttel bizonyítja: külső tranzakció alatt nincs esemény (`assertNotDispatched`), a legfelső commit után pontosan egy (`assertDispatchedTimes`); rollbackkor nincs esemény, mozgás/napló, audit sem marad. A meglévő, valódi listenerekkel futó tesztek továbbra is az audit sorokat ellenőrzik.
  - A telephely törlésének FK-ága közvetlenül tesztelt (csak készletszint-sor, mozgás nélkül): a `RESTRICT` miatt 409, az üzenet semleges készletadat-szöveg (`has_stock_data`, en/hu), nem csak mozgásra utal.
  - A telephely-kód versenyhelyzetes ütközése (`SQLSTATE 23…`) létrehozáskor és módosításkor 422-es `code` validációs hiba (`assertLocationCodeIsFree`); a `Rule::unique` mellett az adatbázis-index a második védvonal.
  - A receipt-teszt neve pontosan azt mondja, amit állít (`…movement and the level`); az auditot külön, commit után futó teszt fedi.
- Kipróbálva: fókuszált `modules/Inventory/tests` – **61 teszt / 209 assertion**; `docker compose run --rm ci` – **984 teszt / 5244 assertion**, Pint, i18n 780 kulcs, PHPStan + phpat 0 hiba, `vite build`, `vp check`, `vue-tsc`, shellcheck + 89 bats; `scripts/ci-compat.sh` – az előző kiadás (`e855228`) **915 teszt / 5010 assertion** az új sémán, nincs új contract-migráció.
- Nincs kipróbálva: F2 böngészős végigjátszás (nyitott), F5 súgó (a Core súgója előtt tartozás), éles séma, a GitHub `CI Gate`.
- Következő: a PR `CI Gate`-je és QA; utána átvezetés (`stock_transfers`) és leltár (`stock_takes`).

### 2026-11-30, Claude, QA-javítás, saját jogosultságok és tesztek (3.4)
- Kiindulás: a #43 PR `19aaa59` headje, független QA-findings; ugyanebben a worktree-ben.
- Készült:
  - **Párhuzamosság:** az `insertOrIgnore` + `lockForUpdate` helyett atomi, sorzáró `upsert` a készletszinten, három próbálkozásos tranzakció, egységes zárási sorrend (telephely → készletszint). A telephely törlése ugyanebben a sorrendben, `lockForUpdate`-dal ellenőriz, és a `RESTRICT` FK ütközését (SQLSTATE `23…`) 409-re fordítja, nem 500-ra.
  - **Események:** a `LocationCreated` / `LocationUpdated` / `LocationDeleted` is `afterCommit`-tel megy ki, mint a `StockChanged`; rollback esetén nincs esemény és audit.
  - **Inaktív telephely:** nem választható a készletoldalon, a kért inaktív helyett az első aktívra esik vissza, és mozgás csak aktív telephelyre megy (`InactiveLocation` → 422); új `no_active_locations` szöveg en/hu.
  - **Domain hibák:** `ProductNotInCatalog`, `StockQuantityOverflow` (a `decimal(12,3)` felső határa felett) és `InvalidStockMovement` a HTTP rétegben 422-es validációs hiba; a `getMessage()` nem kerül a HTTP rétegbe (SourceHygiene).
  - **Index/lekérdezés:** a mozgásindexek a tényleges lekérdezésekhez igazodnak (`…level_index`: tenant + telephely + termék + id; `…location_index`: tenant + telephely + id), a rendezés mindenhol `id DESC`.
  - **Vesszős mennyiség:** a `1,5` bevitelt a kérésnormalizálás `1.5`-re alakítja, a felület szövege mindkét nyelven jelzi.
  - **Jogosultságok:** saját `inventory.locations.view/manage` és `inventory.stock.view/manage` a `module.json`-ban, `docs/permissions.md` `## inventory` szakasz, HTTP-mátrix teszt; a Gate-ek és a menüpontok átálltak. A Pénztáros ebben a szeletben szándékosan nem kap Inventory-jogot, mert a Core jogosultság-alapvonala ma üres jogosultságot vár tőle; a kassza készletnézete a POS szelettel jön.
  - **Tesztek:** `InteractsWithInventoryTenants` segéd, helyszín-kezelés és bérlői izoláció (HTTP), készletmozgás (HTTP), szerződés (`StockLedger`, `LocationDirectory`), esemény/audit `DatabaseTruncation`-nel (rollback és commit), jogosultsági mátrix (4 × 4 cella).
- Kipróbálva:
  - Fókuszált: `docker compose run --rm test php artisan test modules/Inventory/tests --compact` – **54 teszt** zöld.
  - `docker compose run --rm ci`: zöld – Pint, `ft:i18n:check` 780 kulcs (en, hu), PHPStan + phpat 0 hiba, PHPUnit **977 teszt / 5219 assertion**, `vite build`, `vp check` (116 fájl formázva, 103 lint), `vue-tsc`, shellcheck + bats.
- Nincs kipróbálva: valódi, két kapcsolaton futó párhuzamossági teszt (a meglévő soros upsert-ág van tesztelve); böngészős végigjátszás; éles séma; a GitHub `CI Gate`; bérlő-purge (lásd a nyitott feladatot).
- Következő: a PR `CI Gate`-je és QA; utána átvezetés (`stock_transfers`) és leltár (`stock_takes`).

### 2026-11-30, Claude, telephelyek és készletmozgások (3.4)
- Készült: az Inventory modul váza (path-csomag, provider, útvonalak, fordítások, migrációk); `inventory_locations`, `inventory_stock_levels`, `inventory_stock_movements`; `Location`, `StockLevel`, `StockMovement` modellek; `LocationDirectory`, `StockLedger` szerződések és DTO-k; `StockMovementReason`; `Quantity` ezredrész-számítás; telephely- és készlet-események, `StockChanged` commit után; auditnaplózás; `/app/inventory/locations` és `/app/inventory/stock` oldalak; menüpontok; gyökér `composer.json` path-csomag és `autoload-dev`.
- Döntés: a készlet nem negatív; a mozgásnapló változhatatlan; a telephely mozgás mellett nem törölhető; nincs adatbázis-FK a Catalogra.
- Kipróbálva: `php artisan route:list --path=app/inventory` (6 útvonal), `wayfinder:generate` (a frontend importjai), `composer update fountaintrade/module-inventory`; a teljes tesztkészlet ebben a feladatban nem futott, tesztfájl nem készült.
- Nincs kipróbálva: a teljes tesztkészlet és a helyi CI, a böngészős működés (űrlapok, telephelyváltás), a MariaDB-s migráció lefutása éles sémán, a GitHub `CI Gate`.
- Következő: saját jogosultságok és mátrix teszt, majd átvezetés és leltár.
