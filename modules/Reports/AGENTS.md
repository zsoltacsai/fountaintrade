# Reports modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Reports modulra vonatkozik.

## Felelős

- Ügynök: **Reports** (a terv 8. pontja: riportok és CSV-export). Ág: `feature/reports-foundation`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata. Ez a szelet három modul szerződését bővíti (`SaleDirectory::between`, `InvoiceDirectory::between`, `PurchaseReceiptDirectory::between`); a P15 szerinti szerződésváltozás a PR-ban felsorolva.

## Cél

Csak olvasható riportok a bérlő adatain: időszakos eladási, beszerzési és piszkozat-számla-összesítők, napi bontás, legjobban fogyó termékek, aktuális készlet, valamint CSV-export. A modulnak nincs saját táblája: kizárólag a Core, Catalog, Inventory, POS, Purchasing és Invoicing `Contracts` felületeit hívja.

## Szerződés-igények

- **Architekt:** hosszú távon aggregált, lapozott riport-szerződések (pl. `SaleReportSource`) a teljes lista helyett; a mostani `between` módszerek ezt helyettesítik.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Reports/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Reports/details.md): Jelenlegi állapot, Elfogadási feltételek, Nyilvános szerződések, Kiadott események, Táblák, Jogosultságok, Nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/Reports/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
