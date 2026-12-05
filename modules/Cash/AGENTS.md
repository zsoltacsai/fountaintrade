# Cash modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Cash modulra vonatkozik.

## Felelős

- Ügynök: **Cash** (a terv 4. pontja). Ág: `feature/pos-cash-management`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

Pénztárak, kasszanyitás és -zárás, pénzmozgások: a készpénz nyomon követése telephelyenként, a napi zárás várt és megszámolt készpénzének összevetése. A pénztárgép-fiskalizáció, a nyugta és a banki letét külön szeletek.

## Szerződés-igények

- **Architekt:** a zárás/riport szelethez hosszabb, lapozott olvasás és a napi zárás összesítő szerződése; a POS és Cash tranzakciós összekötése az esemény helyett közös egységgel (későbbi döntés).

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Cash/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Cash/details.md): Jelenlegi állapot, Elfogadási feltételek, Nyilvános szerződések, Kiadott események, Figyelt események, Táblák, Jogosultságok, Nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/Cash/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
