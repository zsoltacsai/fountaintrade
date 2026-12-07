# Purchasing modul – átadási napló

A modul átadási naplója, az `AGENTS.md`-ből kiszervezve, változatlan bejegyzésekkel. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/Purchasing/AGENTS.md`](../../../modules/Purchasing/AGENTS.md). A részletek: [`details.md`](details.md).

Újabb bejegyzés kerüljön felülre.

> **Archívum.** Ez a fájl változatlan archívum, új bejegyzés nem kerül ide (a CI ellenőrzi). Az új bejegyzés külön fájl: `docs/modules/Purchasing/handoff/<ÉÉÉÉ-HH-NN>-<téma>.md`; a szabály: [`docs/handoff/README.md`](../../handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --module Purchasing`.

### 2026-12-06, Claude, I3: beszállító-CSV import célpont (`feat/import-suppliers-csv`)
- Kiindulás: `main` (`b03c88b`). A beszállítót eddig a vezérlő írta; most a `SupplierWriter` (közös az űrlappal és az importtal).
- Készült: lásd a `docs/handoff-log.md` I3 bejegyzését. Modulszinten: `Services\SupplierWriter|SupplierInputNormalizer|SupplierRules|SupplierTaxKeyRepair`, `Import\SupplierImportTarget|Resolution`, `Jobs\BackfillSupplierTaxNumberKey`, `Console\BackfillSupplierTaxNumberKeys`, migráció `2026_12_06_120000`, `lang/{en,hu}/import.php`, tesztek: `SupplierTaxNumberKeyTest` (kulcs-normalizálás, űrlap, esemény `importRunId`, backfill, lusta javítás).
- Viselkedésváltozás az űrlapon: a beszállító nevében az ismétlődő belső szóközök összevonódnak mentéskor.
- Nincs kipróbálva: lásd a központi naplót; a névegyeztetés régi, dupla szóközös nevekre.
### 2026-12-01, Claude, beszerzés mag (Day 6)
- Készült: a modul, a három tábla, a `SupplierDirectory`/`PurchaseReceiptDirectory` szerződések, a `ReceivePurchase` szolgáltatás, a beszállító- és áruátvétel-oldal, a súgó, a négy esemény és audit, a jogosultságok és a tesztek.
- Kipróbálva: fókuszált tesztek 41/159, teljes készlet 1180/5973, Pint, PHPStan + phpat, `ft:i18n:check`, frontend check/types/build, MariaDB migráció és rollback, böngészős folyamat (3 810 Ft bruttós áruátvétel).
- Nincs kipróbálva: beszerzési rendelés, devizás beszerzés, készletértékelés, angol böngészős kör, üres telepítés.
