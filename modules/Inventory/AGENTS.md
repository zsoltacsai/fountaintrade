# Inventory modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak az Inventory modulra vonatkozik.

## Felelős

- Ügynök: **Inventory és Purchasing** (a terv 20. pontja). Ág: `module/inventory/<feladat>`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A készlet és a telephelyek kezelése: telephelyek, készletszintek, készletmozgások, később átvezetés telephelyek között, leltár, alacsony készlet és előrejelzés (a terv 3. pontja). A termékek a Catalog modulban élnek; az Inventory csak a Catalog szerződésein keresztül látja őket.

## Szerződés-igények

- **Catalog (Architekt):** a készletlistához lapozott, több terméket egy lekérdezéssel visszaadó olvasási szerződés (a mostani `ProductCatalog` csak egyedi `find`/`findBySku`), hogy a terméknevek feloldása ne N+1 legyen.
- **Architekt:** bérlő-purge esetén a készlet- és mozgássorok törlési sorrendje (lásd „Nyitott feladatok”); a `stock_transfers` és `stock_takes` szelethez a Core-ban nincs más teendő, de a Catalog termék-életciklusára kell egy jelzés (esemény), ha a törölt termék készletét is kezelni kell.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Inventory/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Inventory/details.md): Jelenlegi állapot, Nyilvános szerződések, Kiadott események, Figyelt események, Beállításkulcsok, Táblák, Döntések, Nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/Inventory/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
