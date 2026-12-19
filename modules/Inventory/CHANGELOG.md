# Inventory – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Inventory/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Inventory`.

## 2.4.0

- Import: `stock_thresholds` célpont (minimum készlet; `Import\StockThresholdImportTarget`, `import.stock-thresholds` flag, alapból ki): cikkszám/vonalkód + telephely + minimum, a `LowStockMonitor::setThreshold()`-on át, visszavonható; a telephely-feloldás és a `default_location` opció közös osztályba (`Import\ImportLocations`) került, a `stock` célpont viselkedése változatlan; `inventory::import.targets.*` célpontnevek, hu/en.
- Beállítás-varázsló: az első telephely lépés meglévő telephelynél nem hoz létre újat (422 a `code` mezőn).
- Beállítás-varázsló lépés (`core.onboarding` mögött): az első telephely felvétele (`Onboarding\FirstLocationStep`); a telephely-létrehozás közös `Services\LocationCreator` szolgáltatásba került (a `LocationController::store` viselkedése változatlan).

## 2.3.0

- Leltár: a számlálás cikkszám helyett vonalkóddal is rögzíthető; ha egy kód az egyik termék cikkszáma és másik termék vonalkódja, a számlálás érthető hibával elutasítva.

## 2.2.0

- `StockMovementInput::allowNegativeProduction` (csak gyártási fogyasztás és visszavonás) és `resulted_negative` jelölés a mozgáson.
- A telephely-kvóta csomag nélküli bérlőnél is a `QuotaGate`-en át fut (a `locations` limit 0), a `hasPlan()` megkerülés kikerült.

## 2.1.0

- Új `Contracts\LowStockMonitor::mostUrgent()` és `LowStockSummary` a vezérlőpulthoz: a legsürgősebb tételek adatbázis-oldali rendezéssel és korláttal, az összes alacsony készletű tétel számával.
- Javítás (Fable): a tételes bevételezés negatív szinten csak a bevételezés utáni pozitív szintig követ tételt, és a termék további kiadása nem blokkolódik.
- Javítás (Fable): a leltár lezárása a nem könyvelhető sort 422-ben megnevezi (nem 500), a nyitott leltárból sor törölhető (`StockTakes::removeLine`), archivált termék nem számolható a készlete fölé.
- Új (Fable): a kézi mozgás és az átvezetés `operation_key` mezővel idempotens (`inventory_operations` tábla, bővítő migráció); `OperationKeyReused`.
- Javítás (Fable): a telephely-kvóta a Core `QuotaGate`-jén át, a bérlő sorának zárolásával fut.
- Javítás (Fable): a `StockReferenceGuard` a küszöböt és a leltársort is hivatkozásnak számítja.
- Új (Fable): `Privacy\InventoryTenantData` a bérlői személyesadat-exporthoz.
- Új (Fable, 3. találat): `Contracts\LocationReferenceGuard` és `TableLocationReferenceGuard`; a telephely törlése 409, ha bármely modul hivatkozik rá (`Services\LocationReferences`); a séma-vizsgáló teszt őrzi, hogy új `location_id` oszlopot guard deklaráljon.
- Változás: telephelyet törölni csak inaktív állapotban lehet (409 `must_be_inactive`); a felület a törlés gombot aktív telephelynél letiltja.

## 2.0.0

- A készletlista keresése, kategória- és állapotszűrője (`low`, `zero`) és 50 soros lapozása.
- `StockMovementInput::$allowNegative` (opcionális, alapérték `false`): igaz értéknél a kiadás a készletszintet nulla alá is viheti (`InsufficientStock` nélkül); az offline POS szinkron használja, a többi hívó viselkedése nem változik.
- Gyártási készletmozgás-okok (`ProductionConsumption`, `ProductionOutput`, `ProductionReversal`), a kézi űrlap nem fogadja őket; opcionális forráshivatkozás (`sourceType`, `sourceId`) a `StockMovementInput` és a `StockMovementData` szerződésen, additív oszlopokkal.
- Tétel (LOT) és szavatossági idő: tételes bevételezés és kiadás, FEFO szerinti fogyás (lejárt tételből nem adunk ki), tételek az átvezetésben, lejárat szerinti tétellista és figyelmeztetés; additív `StockLots` szerződés.
- A telephely létrehozása érvényesíti a csomag `locations` korlátját (`LocationQuota`); csomag nélküli bérlőre nem érvényes.
- Csatorna készletmozgás-okok (`ChannelSale` csak negatív, a kiadás szabályaival; `ChannelReturn` csak pozitív), a kézi űrlap nem fogadja őket; `StockLevelReader::levelsFor()` több termék készletszintjére egy lekérdezéssel.
- Archivált terméken csak csökkentő készletmozgás; `InventoryDataPurger` a bérlő-purge-hoz.

- Készlet-kiegészítés (`feat/catalog-inventory-completion`): alacsony készlet küszöbök (`inventory_stock_thresholds`, `LowStockMonitor`, `LowStockReached` esemény a küszöb átlépésekor, napi átlag-kiadás alapú készletnapok), telephelyek közötti átvezetés (`inventory_stock_transfers`, `StockTransfers`, azonnali, atomi, `TransferOut`/`TransferIn` mozgások) és leltár (`inventory_stock_takes`, `StockTakes`; a különbség a számolás pillanatában várt készlethez képest keletkezik, a lezáráskor `Adjustment` mozgásként).
- Szerződés (additív): `LowStockMonitor`, `LowStockItem`, `StockTransfers` (+ input/data/hiba), `StockTakes` (+ data/status/hiba), `StockMovementReason::TransferOut|TransferIn`, események: `LowStockReached`, `StockThresholdChanged`, `StockTransferred`, `StockTakeStatusChanged`; a kézi mozgásűrlap csak a kézi okokat fogadja.
- Felület: alacsony készlet, átvezetések, leltárak és leltárlap; az új oldalak terméknevei a `ProductCatalog::findMany` szerződésen oldódnak fel.
- I4 profilok: az induló készlet célpont `barcode` mezőt kapott (a cikkszám nélküli sor a `ProductCatalog::findByBarcode` szerződéssel oldja fel a terméket; természetes kulcs `barcode` + `location`), a `sku` már nem önmagában kötelező, és új `default_location` opció (a bérlő aktív telephelyei) a telephely nélküli sorokra. Bővítő, szerződés- és migrációváltozás nélkül.
- A `StockLedger` kötése `scoped` (a `ProductCatalog` bérlőfüggő kontextusát nem fogja be singletonban).
- Telephelyek (3.4): tenant-scoped `inventory_locations` törzs, lista és űrlap, létrehozás, módosítás, törlés; audit és események, a legfelső tranzakció commitja után.
- Készlet (3.4): telephelyenkénti készletszint és változhatatlan készletmozgás-napló, `StockLedger`/`LocationDirectory` szerződések, `StockChanged` esemény commit után, negatív készlet és túlcsordulás tiltása.
- Párhuzamos mozgások: atomi, sorzáró `upsert` a készletszinten, három próbálkozásos tranzakció és egységes zárási sorrend (telephely → készletszint); a telephely törlése ugyanazzal a zárással és FK-ütközés-kezeléssel megy.
- A telephely-kód versenyhelyzetes ütközése (`SQLSTATE 23…`) létrehozáskor és módosításkor 422-es `code` validációs hiba; a törlés elutasítása semleges készletadat-üzenetet ad (készletszint-sor is blokkolhat).
- Inaktív telephely nem választható a készletoldalon és nem fogad mozgást (`InactiveLocation` → 422); a `ProductNotInCatalog` és a `StockQuantityOverflow` szintén validációs hibaként jelenik meg.
- Készletoldal telephelyválasztóval, készletszint-listával, utolsó mozgásokkal és mozgásrögzítő űrlappal; a mennyiségbevitel vesszős és pontos tizedesjelet is elfogad.
- Saját jogosultságok: `inventory.locations.view/manage`, `inventory.stock.view/manage`, szerepmátrixszal és HTTP-mátrix teszttel.
- Felhasználói súgó (F5): `/app/inventory/help` oldal en/hu tartalommal, menüpont és „Súgó” hivatkozás a telephely- és készletoldalon.
- Playwright E2E (`e2e/`, `npm run e2e`) a fő készletfolyamatra: bejelentkezés, telephely, bevételezés, kiadás, elutasított kiadás, súgó; a `main` beolvasztása után chromiumon és firefoxon zöld.
- Import (I6): `stock` célpont (`Import\StockImportTarget`), induló készlet CSV-ből `Adjustment` mozgásként a `StockLedger`-en át; állapot-alapú és alapból csak az első indulásra író idempotencia (`existing_stock=keep|reconcile`); szigorú mennyiség-értelmezés (`QuantityParser`); `import.stock` flag.
- `StockMovementInput` és `StockChanged`: opcionális `importRunId`, az audit kontextusban `import_run_id` (bővítő).
- `en`/`hu` fordítások.
