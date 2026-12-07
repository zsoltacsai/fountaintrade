# POS modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a POS modulra vonatkozik.

## Felelős

- Ügynök: **POS** (a terv 4. és 20. pontja). Ág: `feature/pos-receipts-returns-closing`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A kassza online eladása, nyomtatható nyugta QR-kóddal és titkos tokennel, részleges visszárú és teljes sztornó (készlet- és kassza-visszavezetéssel), valamint napi zárási riport ÁFA- és fizetési mód szerinti bontással. A bonyolultabb kedvezmény/utalvány számítás, az offline PWA és a fiskalizáció későbbi szeletek.

## Szerződés-igények

- **Architekt:** a későbbi Invoicing/Reports bővítéshez lapozott eladás- és visszárú-olvasó szerződés.
- Lezárva: a bérlő időzónáját a Core `TenantTimezone` szerződés adja (2026-12-05); a POS időpontjai és a napi zárás határai (félig nyitott, DST-helyes bérlői napi ablak, mentett ablakkal és átmeneti szabályokkal) ebben számolnak (2026-12-06; lásd `details.md`, „Napi zárás időzónája és átállás”).

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Pos/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Pos/details.md): Jelenlegi állapot, Elfogadási feltételek, Nyilvános szerződések, Kiadott események, Figyelt események, Táblák, Jogosultságok, Nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/Pos/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
- [`offline.md`](../../docs/modules/Pos/offline.md): a Kassza offline PWA szeletterve (K0–K9) és szabályai (eszköz, UUID, nyugtaszám, 12 óra, ütközés); a skill: `ft-pos-offline`.
