# POS modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a POS modulra vonatkozik.

## Felelős

- Ügynök: **POS** (a terv 4. és 20. pontja).
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A kassza online eladása, nyomtatható nyugta QR-kóddal és titkos tokennel, részleges visszárú és teljes sztornó (készlet- és kassza-visszavezetéssel), valamint napi zárási riport ÁFA- és fizetési mód szerinti bontással. Offline: eszközök, szinkron-API (K3) és a kassza terminál PWA (`/pos-terminal`, K4) kész, `pos.offline` flag mögött; a kezelőfelület, a bonyolultabb kedvezmény és a fiskalizáció későbbi szeletek. Az online eladási oldal vonalkódos kassza-felülete (olvasó-mező, kereső, kosár, szerver által számolt összesítő) a `pos.barcode-sale` flag mögött van.

## Szerződés-igények

- **Architekt:** a későbbi Invoicing/Reports bővítéshez lapozott eladás- és visszárú-olvasó szerződés.
- Lezárva: bérlői időzóna (Core `TenantTimezone`, 2026-12-05/06; `details.md`).
- Core, nem szerződés (K2): a `permissions.labels` en/hu címkéi az új jogokhoz; minden új jog címkét kér a Core-ban.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Pos/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Pos/details.md): Jelenlegi állapot, Elfogadási feltételek, Nyilvános szerződések, Kiadott események, Figyelt események, Táblák, Jogosultságok, Nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/Pos/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
- [`offline.md`](../../docs/modules/Pos/offline.md): offline PWA szeletterv és szabályok (`ft-pos-offline`).
