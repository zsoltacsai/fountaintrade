# InvoicingOwn modul – ügynöki leírás

## Felelős

- Ügynök: **Invoicing** (a saját számlázó). A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

A saját számlázó (`own` provider) bérlői bekapcsolása és az `OwnInvoiceProvider` váza. Az OI2 óta a normál számla kiállítása (hézagmentes sorszám, változtathatatlan bizonylat) működik; módosító, sztornó és PDF még nincs: azok `InvoiceProviderRejected`-et dobnak. A kiállítás a `invoicing-own.provider` flag és az `INVOICING_OWN_ISSUANCE_ENABLED` kapcsoló mögött van, alapból KI.

## Szabályok

- Aktiválni és kikapcsolni csak az `invoicing.own.manage` jogosultsággal (csak a Tulajdonos), megerősített jelszóval lehet; az aktiválás nyilatkozatai és verziójuk auditnaplóba kerülnek.
- A havi kvótaellenőrzés és az írás ugyanazon a bérlői zár alatt fut (`OwnInvoiceQuota::admit`).
- A számozási minta (TD9) a sorozat adata, nem kód; a bizonylat nem módosítható és nem törölhető (adatbázis-trigger, `RESTRICT` idegen kulcsok); élesben a sorozat-nyitás és a kiállítás a TD9 könyvelői megerősítésig (`INVOICING_OWN_NUMBERING_CONFIRMED`) tiltott.
- A bérlőtörlés a saját bizonylat export- és megőrzési döntéséig nem engedélyezhető (a bizonylat idegen kulcsai `RESTRICT`-ek, a `down()` migráció sem töröl bizonylatot).
- Új bérlői adat purgert, exportot és megőrzési szabályt kap; titkot ez a modul nem tárol.

## Szerződés-igények

- Nincs.

## Részletek és napló

A hosszú részek a `docs/modules/InvoicingOwn/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/InvoicingOwn/details.md): Jelenlegi állapot, Nyitott feladatok.
- A terv: [`docs/modules/Invoicing/own-invoicer/`](../../docs/modules/Invoicing/own-invoicer/design.md) és a `docs/modules/InvoicingOwn/handoff/` bejegyzései.
