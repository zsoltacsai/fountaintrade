# Channels modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Channels modulra vonatkozik. A `channels-woocommerce` és az `ai` modul saját `AGENTS.md`-t kap, amikor létrejön.

## Felelős

- Ügynök: **Channels** (a terv: `docs/modules/Channels/design.md`). Ág: `module/channels/<feladat>`. Egy szelet = egy PR (C0–C15, `docs/modules/Channels/slices.md`); egyszerre egy PR lehet a CI-ban.
- A Core, az Inventory és más modulok szerződéseit az **Architekt** változtatja; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

Általános csatorna-motor: kapcsolat és párosítás, termék-összerendelés, kívánt állapotú kimenő szinkron (készlet, ár), webhook és lekérdezés a rendelésekhez, rendelés-tár emberi jóváhagyással. A közös mag **nem platformspecifikus**: a platformot a `Contracts\ChannelConnector` megvalósítása illeszti (motor-modul), így további piactér- és webshop-csatlakozók is ugyanerre épülhetnek. Minden funkció feature flag mögött, alapból kikapcsolva.

## Szabályok

- Más modul csak a `Contracts` és az `Events` névterén át érhető el; a készletet kizárólag a `StockLedger` írja. A mag nem tartalmaz platformspecifikus mezőnevet vagy végpontot; a motor-modul csak a `Channels\Contracts`-ot és a Core-t használja.
- A `ConnectionAccess` nem sorosítható, a titok nem kerül naplóba, auditba, válaszba, sorosított feladatba.
- Minden tábla `channels_` előtagú, `tenant_id`-s; más modul táblájára nincs adatbázis-kulcs; migráció csak bővítő.
- Végpontok: `auth`, `verified`, `tenant`, `entitlement:channels`, `feature:<flag>` **és ugyanezek a kapuk a szolgáltatások és feladatok belépési pontjain is**, jogosultság; a mátrix a `docs/permissions.md` `## channels` szakasza (C1c).
- Tulajdonosi döntésre váró kérdésre (`docs/modules/Channels/owner-decisions.md`) nem építünk.

## Szerződés-igények

- Kész: SZ1 (csomag; a kapcsolatszám-korlát kulcsa a C3-ban), SZ2 (Inventory `ChannelSale`/`ChannelReturn`), SZ3 (`StockLevelReader`) – C0.
- Nyitott, a szelet előtt Architekt-feladat: SZ4 (foglalás: puha, a Channels tábláiból; állásfoglalás), SZ5 (Customers író szerződés, C13), SZ6 (Invoicing piszkozat-szerződés, C13, TD12), SZ7 (Reports megjelenítés, C10 után), SZ8 (Catalog képkiadás, C12), SZ9 (közös token-kód, állásfoglalás, C23), SZ10 (kimenő célcím-védelem közös helye, C3-tól belső osztály), SZ13 (Manufacturing `AssemblableQuantity`, M9 után). SZ11, SZ12, SZ14 az `ai` modulé. Részletek: `docs/modules/Channels/design.md` 4.5 pont.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a hosszú részek a `docs/modules/Channels/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Channels/details.md), a teljes terv: [`design.md`](../../docs/modules/Channels/design.md), a szeletek: [`slices.md`](../../docs/modules/Channels/slices.md), a döntések: [`owner-decisions.md`](../../docs/modules/Channels/owner-decisions.md).
- [`handoff/`](../../docs/modules/Channels/handoff): az átadási napló bejegyzés-fájljai; az utolsókat olvasd el, és a munka végén új fájlt írj (szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md)).
