# InvoicingSzamlazz modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/InvoicingSzamlazz/AGENTS.md`](../../../modules/InvoicingSzamlazz/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

## Contract gap

A tesztfiókban az `A` előtaggal kiállított bizonylat `A-2026-2` számmal visszakereshető volt, a válasz tesztmódot jelzett, és a PDF-lekérés működött. A nyitott blokk továbbra is a Számlázz Agent-fiók kibocsátó-adatainak és a Core seller snapshot egyezésének bizonyítása: az issue XML az Agent-fiók seller adataira támaszkodik, az `elado` szakasz csak bankszámlaadatot küld. A tesztben használt seller snapshot szándékosan helykitöltő volt, ezért az egyezést nem ellenőriztem. A kiállítás és a provider kiválasztása csak az eladói snapshot és a jogi számlatartalom ellenőrzése után nyitható meg.
