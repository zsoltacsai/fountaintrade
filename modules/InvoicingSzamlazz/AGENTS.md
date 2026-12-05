# InvoicingSzamlazz modul

## Cél és állapot

Külön adaptermodul a Számlázz.hu Agent XML API-hoz. A DTO- és mapper-szerződés lefedi a jelenlegi normál HU számlakérés mezőit, a tenant konfiguráció az Agent-kulcsot és a regisztrált számlaszám-előtagot tartalmazza, az adapter pedig helyi preflightot végez. A provider-választás és a kiállítási/módosítási/sztornó capability továbbra is ki van kapcsolva.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/InvoicingSzamlazz/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/InvoicingSzamlazz/details.md): Contract gap.
- [`handoff-log.md`](../../docs/modules/InvoicingSzamlazz/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
