# Import modul – ügynöki leírás

A terv: [`docs/import-module-design.md`](../../docs/import-module-design.md).

## Felelős

- Ügynök: **Import**. Ág: `module/import/<feladat>`. A `Contracts`, az események és a Core az **Architekt** feladata.

## Cél

Általános adatimport-motor (feltöltés, hozzárendelés, próbafuttatás, sorba állított import, visszavonás). A motor nem ismer entitást és nem ír célmodul-táblát: a célmodul a Core `Contracts\Import\ImportTarget` szerződést valósítja meg. Célpontok: `customers`, `suppliers`, `products`, `stock`, `stock_thresholds`. Olvasók, profilok, a szabályok kifejtése: [`details.md`](../../docs/modules/Import/details.md).

## Szabályok

- Az Import nem hivatkozhat más modul táblájára, modelljére vagy szolgáltatására; csak az `ImportTarget` szerződésen át ír.
- Cellaérték nem kerül naplóba, auditba vagy főkönyvbe (csak kód, mezőnév, számláló, sha256); a hibajelentés minden cellát semlegesít (`CsvCell`).
- A sorfeladat a bérlőt a payloadból veszi (`TenantAware`); minden lekérdezés bérlő-szűrt, más bérlő futása 404.
- Munkafüzetet csak a `Reading\SpreadsheetFile` olvas, az `ArchiveGuard`/`OleGuard` után; az olvasó csak `ImportRunException`-t dobhat.
- Profil = deklaratív JSON, szigorú betöltővel, nem mellékcsatorna; pénzügyi számítás lebegőpont nélkül.
- Visszavonás: csak a futás által létrehozott vagy módosított, azóta nem változott és nem hivatkozott rekordra, a célmodulon át; a kihagyott sor nem töröl és nem ír felül; készlet ellenmozgással, negatívba nem.
- Új célpont új feature flaget kap (`import.<cél>`, alapból ki); a célmodul a saját `import.target` és `import.issues.*` fordításait adja.

## Szerződés-igények

- **Architekt:** a `CsvCell` közös Core segédbe költöztetése (D16); a profil adminisztrációs feltöltése (D18).

## Részletek és napló

A hosszú részek a Codex 32 KiB-os korlátja miatt a `docs/modules/Import/` alatt vannak ([`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Import/details.md): a modul teljes leírása (cél, szabályok kifejtve, állapot, döntések, szerződések, táblák, jogosultságok, nyitott feladatok).
- [`handoff/`](../../docs/modules/Import/handoff/): az átadási napló PR-onként külön fájlban (a régi `handoff-log.md` archívum); az utolsókat olvasd el, a munka végén újat írj ([szabály](../../docs/handoff/README.md)).
