# Customers modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Customers modulra vonatkozik.

## Felelős

- Ügynök: **Customers** (a terv 4. és 20. pontja). Ág: `feature/customers-<feladat>`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A vevőtörzs kezelése a számlázáshoz és az eladáshoz: vevő neve, típusa, számlázási alapadatai, elérhetőségei és címe. A vevő azonosítója és adatai más modulok (POS, Invoicing, Loyalty, Import) számára a `Contracts\CustomerDirectory` olvasási felületén érhetők el. A modul szándékosan nem tartalmaz adószám-lekérdezést, pontrendszert vagy POS-integrációt; az adatalanyi export és anonimizálás (S7, S8) a Core adatvédelmi szerződésein át működik.

## Szerződés-igények

- **Import (megoldva, I1):** az írási felület a Core `Contracts\Import\ImportTarget` szerződés `Customers\Import\CustomerImportTarget` megvalósítása; a `CustomerDirectory` olvasó marad. A vevőt csak a `Services\CustomerWriter` írja (űrlap és import egyaránt).
- **Invoicing:** a vevő `CustomerType` → NAV `customerVatStatus` megfeleltetést a számlázási szeletben kell rögzíteni; ehhez nem kell új szerződés, a `CustomerData` tartalmazza a típust.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Customers/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Customers/details.md): Jelenlegi állapot, Modulterv, Elfogadási feltételek, Nyilvános szerződések, Kiadott események, Figyelt események, Beállításkulcsok, Táblák, Jogosultsági mátrix, Nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/Customers/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
