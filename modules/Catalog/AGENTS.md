# Catalog modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Catalog modulra vonatkozik.

## Felelős

- Ügynök: **Catalog és Import** (a terv 20. pontja). Ág: `module/catalog/<feladat>`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A termékek és a hozzájuk tartozó törzsadatok kezelése: terméktípus (alapanyag, félkész, késztermék), termékváltozatok, kategóriák, vonalkódok (belső EAN-13 generálás), mértékegység, eladási és beszerzési ár, ÁFA-kulcs, márkák, ártörténet, kereső terméklista és címkenyomtatás; később kép. Az import (CSV, XLS, XLSX, importprofilok) külön Import modul, amely erre épül.

## Szerződés-igények

- Nincs nyitott igény. A csatornának kiadó szerződések (`ProductImageSource`, `ProductCategoryPaths`) megvannak (Channels SZ8); a Channels ezekre épít. Az import a Core `ImportTarget` szerződésén át ír (`Import\ProductImportTarget`); a `ProductCatalog` olvasási szerződés marad.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Catalog/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Catalog/details.md): Jelenlegi állapot, Nyilvános szerződések, Kiadott események, Figyelt események, Beállításkulcsok, Táblák, Nyitott feladatok.
- [`handoff/`](../../docs/modules/Catalog/handoff/): az átadási napló PR-onként külön fájlban (a régi `handoff-log.md` archívum); az utolsó bejegyzéseket olvasd el, a munka végén új fájlt írj (szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md)).
