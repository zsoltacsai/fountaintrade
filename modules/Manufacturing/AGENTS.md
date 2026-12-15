# Manufacturing modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Manufacturing modulra vonatkozik.

## Felelős

- Ügynök: **Manufacturing** (a terv 20. pontja). Ág: `module/manufacturing/<feladat>`, saját worktree-ben. Egy szelet = egy PR (M0–M12, `docs/modules/Manufacturing/design.md` 20. pont).
- Az Inventory és a Core szerződéseit az **Architekt** változtatja; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

Gyártás és összeszerelés: anyagjegyzék (receptúra) verziókkal, gyártási rendelés állapotgéppel, készrejelentés (az összetevők készletének csökkentése és a késztermék bevételezése az Inventory `StockLedger` szerződésén át, egy tranzakcióban), önköltség, hiánylista. Minden funkció feature flag mögött, alapból kikapcsolva.

## Szabályok

- Más modul csak a `Contracts` és az `Events` névterén át érhető el; a készletet kizárólag a `StockLedger` írja, gyártási okokkal (`ProductionConsumption`, `ProductionOutput`, `ProductionReversal`), negatív készlet nélkül.
- Minden tábla `manufacturing_` előtagú, `tenant_id`-s; más modul táblájára nincs adatbázis-kulcs; migráció csak bővítő.
- Végpontok: `auth`, `verified`, `tenant`, `entitlement:manufacturing`, `feature:<flag>`, jogosultság; a jogosultsági mátrix a `docs/permissions.md` `## manufacturing` szakasza.
- A készrejelentés és gyermektáblái változhatatlanok; költség és önköltség csak a `manufacturing.costs.view` jogosultsággal látszik.

## Jogosultsági mátrix

A tulajdonos (`owner`) minden jogot megkap; a táblázat a `module.json` alapértelmezett szerepköreit mutatja (teszt: `PermissionMatrixTest`, a mátrix és a `module.json` egyezése is ellenőrzött).

| Jog | owner | manager | accountant | cashier |
|---|---|---|---|---|
| `manufacturing.boms.view` | igen | igen | nem | nem |
| `manufacturing.boms.manage` | igen | igen | nem | nem |
| `manufacturing.orders.view` | igen | igen | igen | nem |
| `manufacturing.orders.manage` | igen | igen | nem | nem |
| `manufacturing.orders.complete` | igen | igen | nem | nem |
| `manufacturing.costs.view` | igen | igen | igen | nem |
| `manufacturing.settings.manage` | igen | nem | nem | nem |

A jogot a szolgáltatások belépési pontján is ellenőrizzük (`Gate::authorize`), nem csak az útvonalon.

## Szerződés-igények

- **T3 (negatív készlet), Architekt:** az Inventory a gyártási okoknál elutasítja az `allowNegative: true` kérést (`EloquentStockLedger`, `InvalidStockMovement`); a bérlői beállítással engedélyezhető negatív komponenskészlethez az Inventory szerződés- és szabályváltozása kell (külön ágon, `negative_stock` jelöléssel és audittal a készrejelentésen). Amíg ez nincs, a gyártás nem vihet negatívba.
- A1, A2, A7 (csomag): kész (M0). Nyitott: A3 (készletértékelés), A4–A5 (Purchasing), A6 (POS), A8 (Reports); részletek: `docs/modules/Manufacturing/design.md` 13.3 pont.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Manufacturing/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Manufacturing/details.md): Jelenlegi állapot, Nyilvános szerződések, Kiadott események, Figyelt események, Beállításkulcsok, Táblák, Nyitott feladatok; a teljes terv: [`design.md`](../../docs/modules/Manufacturing/design.md).
- [`handoff/`](../../docs/modules/Manufacturing/handoff): az átadási napló bejegyzés-fájljai; az utolsó bejegyzéseket olvasd el, és a munka végén új fájlt írj (szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md)).
