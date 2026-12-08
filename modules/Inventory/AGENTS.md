# Inventory modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak az Inventory modulra vonatkozik.

## Felelős

- Ügynök: **Inventory és Purchasing** (a terv 20. pontja). Ág: `module/inventory/<feladat>`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A készlet és a telephelyek kezelése: telephelyek, készletszintek, készletmozgások, átvezetés telephelyek között, leltár, alacsony készlet (küszöb, készletnapok), tétel (LOT), szavatossági idő és FEFO kiadás; később sorozatszám és bővebb előrejelzés (a terv 3. pontja). A termékek a Catalog modulban élnek; az Inventory csak a Catalog szerződésein keresztül látja őket.

## Szerződés-igények

- Nincs nyitott igény: a terméknevek feloldása a `ProductCatalog::findMany` szerződéssel megy (lapozott olvasási szerződés a termékkereséshez: `ProductCatalog::search`).
- Nincs további nyitott igény: a bérlő-purge törlési sorrendjét az `InventoryDataPurger` adja (`TenantDataPurger` címke), az archivált termékről a `ProductData::archived` szerződés mező tájékoztat.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Inventory/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Inventory/details.md): Jelenlegi állapot, Nyilvános szerződések, Kiadott események, Figyelt események, Beállításkulcsok, Táblák, Döntések, Nyitott feladatok.
- [`handoff/`](../../docs/modules/Inventory/handoff/): az átadási napló PR-onként külön fájlban (a régi `handoff-log.md` archívum); az utolsó bejegyzéseket olvasd el, a munka végén új fájlt írj (szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md)).
