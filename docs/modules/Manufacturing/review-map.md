# Manufacturing: átvizsgálási térkép

Az utolsó (M12) szelet mellékleteként készült, a külső átvizsgálás (Fable 5.2) kiindulópontja. Nem helyettesíti a `design.md`-t és a `details.md`-t, csak megmutatja, hol érdemes nézni. Minden állítás a kódra és a tesztekre mutat; ami nincs kipróbálva, külön szerepel.

## 1. Modulhatárok

- A modul csak a Core (`Contracts\Import`, `Privacy`, `Tenancy`, `Authorization`), a Catalog (`ProductCatalog`) és az Inventory (`StockLedger`, `StockMovementInput`, `StockLotQuantity`) szerződéseit használja; a phpat szabályok (`tests/Architecture/ModuleBoundaries.php`) ezt kikényszerítik.
- Kifelé a `Contracts` névtér az interfész: `BomDirectory`, `ProductionOrderDirectory`, `ManufacturingReportSource`, `MaterialRequirements`, `SaleComponentResolver`, `AssemblableQuantity`; események: `BomChanged`, `ProductionOrderChanged`, `ProductionCompleted`, `ProductionReversed`, `MaterialShortageDetected`. Az események tranzakció után (`afterCommit`) mennek ki.
- A Core-ba csak adat kerül (audit-címkék: `modules/Core/lang/*/audit.php`), és az Import `module.json`-jába az `import.boms` flag (a modul-leíró szabálya miatt).

## 2. Kritikus invariánsok (itt kell a legtöbb figyelem)

| Invariáns | Hol | Teszt |
|---|---|---|
| Egy készrejelentés = egy adatbázis-tranzakció: anyagfogyás + bevételezés + költség; hiba esetén semmi nem könyvelődik | `Orders\CompletionWriter` | `CompletionTest`, `MainFlowTest` |
| Idempotencia: `operation_key` (8–64 karakter, bérlőnként egyedi); azonos kulcs újra ugyanazt adja, más rendelésen újrahasznált kulcs 422 | `CompletionWriter`, `ReversalWriter`, `QualityCheckWriter` | `CompletionTest`, `ReversalTest`, `RoutingTest` |
| A készrejelentés, a visszavonás és a minőségellenőrzés változtathatatlan (`updating`/`deleting` tiltva) | `Models\Completion*`, `QualityCheck` | `ReversalTest` |
| Készlet nem megy negatívba gyártáskor (T3: az első kiadásban tilos); hiánynál 422 `components`, `MaterialShortageDetected` esemény | `CompletionWriter` | `CompletionTest`, `ShortageTest` |
| Mennyiség ezred (`decimal(12,3)` és egész ezred a számításban), a bruttó igény BCMath-tal, felfelé kerekítve | `Support\Quantity`, `Support\Requirement` | `Unit` tesztek |
| Pénz bigint (legkisebb egység), a költségszabály verziózott (`cost_rule_version`), a hiányos költség jelölt (`cost_incomplete`) | `Costing\*` | `CostingTest` |
| Anyagjegyzék: egy terméknek legfeljebb egy piszkozata; aktiváláskor körkörösség- és mélység-ellenőrzés; csak piszkozat szerkeszthető | `Services\BomWriter` | `Boms` tesztek |
| A műveletek a kiadáskor pillanatképbe másolódnak, az anyagjegyzék későbbi módosítása nem érinti | `Routing\RoutingWriter` | `RoutingTest` |
| Flag és jog a szolgáltatás belépési pontján is (nem csak az útvonalon): `ModuleGate::assert`, `Gate::authorize` | minden `*Writer` | `Authorization` tesztek, `RoutingTest` |
| Bérlő-elkülönítés: `BelongsToTenant` globális szűrő, összetett bérlő-idegenkulcsok; a join-ok helyett modell-lekérdezés | minden modell | tesztek bérlőváltással |

## 3. Pénz- és készletutak

1. **Anyagfogyás/bevételezés:** `CompletionWriter` → `StockLedger::record` (`ProductionConsumption`, `ProductionOutput`; visszavonásnál `ProductionReversal`). A tételek FEFO szerint fogynak; a lejárt tétel nem.
2. **Költség:** készrejelentésenként (`manufacturing_completions.*_cost`), rendelés-szinten összesítve; a visszavonás ellentétes előjellel, a költséget a készrejelentés pillanatában rögzíti, nem számolja újra.
3. **Hiánylista és igény:** `Shortages\EloquentMaterialRequirements` (szabad készlet = készlet − lejárt − más rendelések puha lekötése), nyitott rendelésekre; többszintű bontás opcióra.
4. **Eladáskori fogyasztás (M9):** csak a Manufacturing oldal (`Sales\*`); a POS-bekötés (A6) nincs kész.

## 4. Adatvédelem és megőrzés

- Személyes adat: a készrejelentés rögzítője és szabad szöveges oka, a minőségellenőrzés megjegyzése és rögzítője, a művelet rögzítője. Export és törlés: `Privacy\ManufacturingTenantData`; lejárat utáni anonimizálás: `Privacy\ExpiredCompletionAnonymizer`; szabályok: `Privacy\ManufacturingRetentionRules` (a számviteli kivétel `enforcedBy = null`, a Core teszt ezt kéri).
- Bérlőtörlés: `Services\ManufacturingDataPurger` (a függőségi sorrend a `TABLES` listában).

## 5. Ismert kompromisszumok és nyitott pontok

- Eladáskori resolver egyszintű, a kerekítés eladásonként (nem halmozott); a POS-bekötés előtt tisztázandó (`details.md`, M9).
- T16 (újramunka, lezárt rendelés újranyitása) nincs megépítve; a befejezetlen művelet nem akadályozza a készrejelentést; a tényleges percek nem költségelemek.
- Az M10 csak API, Vue felület nélkül; az M11 import menete HTTP-szinten tesztelt (`modules/Import/tests/Import/ImportBomsFlowTest.php`), böngészőben nem.
- A negatív készlet szelete (T3), a vetített lekötés és a teljesítménymérés nem készült el: a pilot visszajelzése nélkül nincs mire építeni (lásd a kiadási jegyzetet a `details.md` M12 szakaszában).
- A böngészős (Playwright) fő folyamat nem készült el; helyette az API-szintű `MainFlowTest` fut egy menetben (lásd lent).

## 6. Hol kezdd

`Orders\CompletionWriter` → `Orders\ReversalWriter` → `Costing\` → `Shortages\` → `Http\Controllers\OrderController` → `Privacy\` → `Import\BomImportTarget`; tesztek: `tests/Orders/MainFlowTest.php` (egy menetben az egész folyamat), majd a szeletenkénti tesztek.
