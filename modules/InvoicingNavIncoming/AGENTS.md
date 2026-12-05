# InvoicingNavIncoming modul – ügynöki leírás

## Felelős

- Ügynök: **Invoicing** (a NAV Online Számla bejövő oldalának előkészítése). A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

A NAV Online Számla technikai felhasználójának beállítása magyar (`countryCode=HU`) bérlőknek és a NAV sandbox kapcsolat ellenőrzése `tokenExchange` kéréssel. A modul számlát nem olvas és nem küld; bejövő számla letöltése nincs megvalósítva.

## Szerződés-igények

- Nincs.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/InvoicingNavIncoming/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/InvoicingNavIncoming/details.md): Jelenlegi állapot, Nyilvános szerződések, Kiadott és figyelt események, Nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/InvoicingNavIncoming/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
