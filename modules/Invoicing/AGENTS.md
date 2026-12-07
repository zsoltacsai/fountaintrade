# Invoicing modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak az Invoicing modulra vonatkozik.

## Felelős

- Ügynök: **Invoicing** (a terv 8. pontja). Ág: `feature/invoicing-mvp`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

A számlázás magja: vevő-pillanatképpel rendelkező piszkozat- és kiállított számlák, tenant-szintű számozás, módosító/sztornó dokumentumok és provider-szerződés. A külső számlázó-modulok, NAV-adatszolgáltatás és PDF-renderer külön szeletek.

## Szerződés-igények

- **Architekt:** provider-váltáskor az előző credentials megőrzése most biztosítja a régi számlák olvasását; törlési/rotációs UX és adatmegőrzési idő még tisztázandó.

## Privát API

A rejtett, tokenes számlázó-API (`invoicing.private-api` flag, `/api/private/v1`) a modul `src/PrivateApi` és `Contracts/PrivateApi` részében él; a részletek a `details.md` „Privát (rejtett) számlázó-API” szakaszában vannak. Az API-t módosító PR frissíti a belső útmutatót (`docs/internal/private-invoicing-api-integration.md`, verzió és változásnapló); az `ft-private-invoicing-api` skill és a `PrivateApiGuideTest` ezt tartja karban. Az API létezésére nem utalunk nyilvános szövegben, fordításban vagy a frontend forrásaiban (higiéniai teszt).

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Invoicing/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Invoicing/details.md): Jelenlegi állapot, Elfogadási feltételek, Nyilvános szerződések, Kiadott események, Figyelt események, Táblák, Jogosultságok, Architekt-döntések, Architekt-döntések, Nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/Invoicing/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
