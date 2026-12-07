# Import modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak az Import modulra vonatkozik. A terv: [`docs/import-module-design.md`](../../docs/import-module-design.md).

## Felelős

- Ügynök: **Import**. Ág: `module/import/<feladat>`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; az Import az igényét a „Szerződés-igények” alatt jelzi.

## Cél

Általános adatimport-motor: feltöltés, oszlop-hozzárendelés, előnézet, próbafuttatás, sorba állított import, hibajelentés. A motor nem ismer entitást és nem ír célmodul-táblát: a célmodul a Core `Contracts\Import\ImportTarget` szerződést valósítja meg, és `core.import.targets` taggel regisztrálja. Célpontok: `customers` (I1), `suppliers` (I3), `products` (I4), `stock` (I6) (a célmodulban élnek). Az I5 a futás visszavonását adja (`import.undo`, célpontonkénti `revert()`, ellenmozgás készletnél), az I6 mentett hozzárendelés-sablonokat. Az I2 az XLSX/XLS olvasót adja (`phpoffice/phpspreadsheet`, csak olvasás, egy lap, képlet nem fut le). Az I4 profil-motorja (`profiles/*.json`, `src/Profiles/`) a JutaSoft és az Axel Pro exportot a termék- és készlet-célpontra képezi le.

## Szabályok

- Az Import nem hivatkozhat más modul táblájára, modelljére vagy szolgáltatására; csak a `ImportTarget` szerződésen át ír.
- Cellaérték nem kerül naplóba, auditba vagy főkönyvbe (csak kód, mezőnév, számláló, sha256); a hibajelentés minden cellát semlegesít (`CsvCell`).
- A sorfeladat a bérlőt a payloadból veszi (`TenantAware`); minden lekérdezés bérlő-szűrt, más bérlő futása 404.
- Munkafüzetet csak a `Reading\SpreadsheetFile` olvas, az `ArchiveGuard`/`OleGuard` után; az olvasó csak `ImportRunException`-t dobhat.
- Profil = deklaratív JSON (`profiles/`), szigorú betöltővel; a profil nem mellékcsatorna (a célpont ugyanazokat az ellenőrzéseket futtatja), pénzügyi számítás lebegőpont nélkül; új profil: JSON + `ProfileLabels` + hu/en fordítás + teszt.
- Visszavonás: csak a futás által létrehozott vagy módosított, azóta nem változott (ujjlenyomat) és nem hivatkozott rekordra, a célmodul szolgáltatásán át; a kihagyott sor nem töröl és nem ír felül; a készlet ellenmozgással megy vissza, negatívba nem.
- Új célpont új feature flaget kap (`import.<cél>`, alapból ki), és a célmodul a saját `import.target` és `import.issues.*` fordításait adja.

## Szerződés-igények

- **Architekt:** a CSV-cella semlegesítő (`CsvCell`) közös Core segédbe költöztetése, hogy a Reports CSV-exportja is használja (D16); a profil adminisztrációs feltöltése (D18). Az I5 szerződésbővítése (`revert()`, `ImportChange`, `ImportRevertGuard`) megtörtént, részletek a `details.md`-ben.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Import/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Import/details.md): Jelenlegi állapot, Döntések, Elfogadási feltételek, Nyilvános szerződések, Kiadott események, Beállításkulcsok, Táblák, Jogosultsági mátrix, Nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/Import/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
