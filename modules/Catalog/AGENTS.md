# Catalog modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Catalog modulra vonatkozik.

## Felelős

- Ügynök: **Catalog és Import** (a terv 20. pontja). Ág: `module/catalog/<feladat>`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A termékek és a hozzájuk tartozó törzsadatok kezelése: terméktípus (alapanyag, félkész, késztermék), termékváltozatok, kategóriák, később márkák, kép, leírás, ártörténet és ár-validáció, valamint a vonalkód és a címkenyomtatás (Labels almodul). Az import (CSV, XLS, XLSX, importprofilok) külön Import modul, amely erre épül.

## Szerződés-igények

- **Architekt:** az Import modul termék-létrehozásához és -frissítéséhez írási szerződés kell (a mostani `ProductCatalog` csak olvas). Amíg nincs, az import nem tud a Catalogon kívülről terméket létrehozni.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Catalog/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Catalog/details.md): Jelenlegi állapot, Nyilvános szerződések, Kiadott események, Figyelt események, Beállításkulcsok, Táblák, Nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/Catalog/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
