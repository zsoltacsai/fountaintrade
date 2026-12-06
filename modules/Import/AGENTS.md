# Import modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak az Import modulra vonatkozik. A terv: [`docs/import-module-design.md`](../../docs/import-module-design.md).

## Felelős

- Ügynök: **Import**. Ág: `module/import/<feladat>`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; az Import az igényét a „Szerződés-igények” alatt jelzi.

## Cél

Általános adatimport-motor: feltöltés, oszlop-hozzárendelés, előnézet, próbafuttatás, sorba állított import, hibajelentés. A motor nem ismer entitást és nem ír célmodul-táblát: a célmodul a Core `Contracts\Import\ImportTarget` szerződést valósítja meg, és `core.import.targets` taggel regisztrálja. Célpontok: vevő-CSV (I1, `Customers\Import\CustomerImportTarget`), beszállító-CSV (I3, `Purchasing\Import\SupplierImportTarget`) és induló készlet (I6, `Inventory\Import\StockImportTarget`). Az I2 az XLSX/XLS olvasót adja hozzá (`phpoffice/phpspreadsheet`, csak olvasás, egy lap, képlet nem fut le).

## Szabályok

- Az Import nem hivatkozhat más modul táblájára, modelljére vagy szolgáltatására; csak a `ImportTarget` szerződésen át ír.
- Cellaérték nem kerül naplóba, auditba vagy főkönyvbe (csak kód, mezőnév, számláló, sha256); a hibajelentés minden cellát semlegesít (`CsvCell`).
- A sorfeladat a bérlőt a payloadból veszi (`TenantAware`); minden lekérdezés bérlő-szűrt, más bérlő futása 404.
- Munkafüzetet csak a `Reading\SpreadsheetFile` olvas, mindig az `ArchiveGuard`/`OleGuard` után; új olvasói kivétel `ImportRunException` legyen, a könyvtár hibája ne szivárogjon ki.
- Új célpont új feature flaget kap (`import.<cél>`, alapból ki), és a célmodul a saját `import.target` és `import.issues.*` fordításait adja.

## Szerződés-igények

- **Architekt:** a CSV-cella semlegesítő (`CsvCell`) közös Core segédbe költöztetése, hogy a Reports CSV-exportja is használja (D16); a visszavonás (`revert()`, I5) és a sablon/profil (I3) szerződésbővítése.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Import/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Import/details.md): Jelenlegi állapot, Döntések, Elfogadási feltételek, Nyilvános szerződések, Kiadott események, Beállításkulcsok, Táblák, Jogosultsági mátrix, Nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/Import/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
