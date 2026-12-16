# Manufacturing: átvizsgálási térkép

Az utolsó (M12) szelet mellékleteként készült, a külső átvizsgálás (Fable 5.2) kiindulópontja. Nem helyettesíti a `design.md`-t és a `details.md`-t, csak megmutatja, hol érdemes nézni. Minden állítás a kódra és a tesztekre mutat; ami nincs kipróbálva, külön szerepel.

## 1. Modulhatárok

- A modul csak a Core (`Contracts\Import`, `Privacy`, `Tenancy`, `Authorization`), a Catalog (`ProductCatalog`) és az Inventory (`StockLedger`, `StockMovementInput`, `StockLotQuantity`) szerződéseit használja; a phpat szabályok (`tests/Architecture/ModuleBoundaries.php`) ezt kikényszerítik.
- Kifelé a `Contracts` névtér az interfész: `BomDirectory`, `ProductionOrderDirectory`, `ManufacturingReportSource`, `MaterialRequirements`, `SaleComponentResolver`, `AssemblableQuantity`; események: `BomChanged`, `ProductionOrderChanged`, `ProductionCompleted`, `ProductionReversed`, `MaterialShortageDetected`. Az események tranzakció után (`afterCommit`) mennek ki.
- A Core-ba csak adat kerül (audit-címkék: `modules/Core/lang/*/audit.php`), és az Import `module.json`-jába az `import.boms` flag (a modul-leíró szabálya miatt).

## 2. Kritikus invariánsok (itt kell a legtöbb figyelem)

| Invariáns | Hol | Teszt |
|---|---|---|
| Egy készrejelentés = egy adatbázis-tranzakció: anyagfogyás + bevételezés + költség; hiba esetén semmi nem könyvelődik | `Orders\CompletionWriter` | `CompletionTest::test_an_insufficient_stock_rolls_everything_back_and_lists_the_components`, `…expired_lot_is_not_consumed_and_nothing_is_written`, `ReversalTest::test_a_reversal_with_missing_output_stock_rolls_back…`; a hiányos készrejelentés mozgásmentessége a `MainFlowTest`-ben is |
| Idempotencia: `operation_key` (8–64 karakter, bérlőnként egyedi); azonos kulcs és azonos tartalom újra ugyanazt adja, más rendelésen, más típusra (készrejelentés/visszavonás) vagy más tartalommal újrahasznált kulcs 422 `operation_key` (az `AssemblyService` is) | `CompletionWriter`, `ReversalWriter`, `QualityCheckWriter` | `CompletionTest::test_a_repeated_operation_key_returns_the_first_result_without_booking_twice`, `…test_a_reused_operation_key_with_other_content_or_type_is_rejected`, `ReversalTest::test_a_reversal_replays_by_operation_key_and_rejects_a_reused_key`, `RoutingTest`; újrapróbálás mozgásmentessége a `MainFlowTest`-ben is |
| A készrejelentés, a visszavonás és a minőségellenőrzés változtathatatlan (`updating`/`deleting` tiltva) | `Models\Completion*`, `QualityCheck` | `CompletionTest::test_completions_are_immutable_and_covered_by_the_purge`; a `QualityCheck` változtathatatlansága: **nincs közvetlen bizonyíték** |
| Készlet nem megy negatívba gyártáskor, hacsak a bérlő `allow_negative_stock` beállítása be nem van kapcsolva (T3; csak fogyasztás és visszavonás, a bevételezés soha); hiánynál 422 `components`, `MaterialShortageDetected` esemény | `CompletionWriter`, `ReversalWriter`, Inventory `EloquentStockLedger` | `CompletionTest`, `ShortageTest`, `NegativeStockTest`, `ParallelProcessTest`, Inventory `NegativeProductionStockTest` |
| Mennyiség ezred (`decimal(12,3)` és egész ezred a számításban), a bruttó igény BCMath-tal, felfelé kerekítve | `Support\Quantity`, `Support\Requirement` | `Unit\QuantityTest`, `Unit\RequirementTest`; a halmozott (arányos, felfelé kerekített) fogyasztás négy részjelentésen, ezredre pontosan: `MainFlowTest` |
| Pénz bigint (legkisebb egység), a költségszabály verziózott (`cost_rule_version`), a hiányos költség jelölt (`cost_incomplete`) | `Costing\*` | `CostingTest` (köztük a halmozott kerekítés: `…round_cumulatively_across_partial_completions`) |
| Anyagjegyzék: egy terméknek legfeljebb egy piszkozata; aktiváláskor körkörösség- és mélység-ellenőrzés; csak piszkozat szerkeszthető | `Services\BomWriter` | `Boms` tesztek |
| A műveletek a kiadáskor pillanatképbe másolódnak, az anyagjegyzék későbbi módosítása nem érinti | `Routing\RoutingWriter` | `RoutingTest` |
| Flag és jog a szolgáltatás belépési pontján is (nem csak az útvonalon): `ModuleGate::assert`, `Gate::authorize` a `BomWriter`, `ProductionOrderWriter`, `CompletionWriter`, `ReversalWriter`, `AssemblyService`, `SettingsStore::update`, `QualityCheckWriter`, `RoutingWriter` belépési pontjain; a BOM-import a várakozó feladatban az import indítójaként fut (`BomImportTarget::asActor`) | minden `*Writer` | `PermissionMatrixTest` (teljes jogosultsági mátrix a kaputól és HTTP-n át, a mátrix és a `module.json` egyezése, a szolgáltatások elutasítják a jog nélküli és a vendég hívót), `RoutingTest`, `ImportBomsFlowTest` |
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
- **Legnagyobb kockázat (QA): a készrejelentés – visszavonás – Inventory főkönyv egyezés több részjelentés, hiba és újrapróbálás mellett.** Bizonyíték: `MainFlowTest::test_the_main_flow_keeps_the_ledger_exact_…` négy részjelentésen (selejttel, ezredre pontos kerekítéssel), egy hiányos (visszagörgetett) kísérleten, egy azonos kulcsú újrapróbálkozáson és egy középső készrejelentés visszavonásán (és annak újrapróbáján) minden lépés után pontosan, tűrés nélkül egyezteti a főkönyvi mozgások összegét, a készletszintet és a riportot. **Párhuzamos folyamatok (S1):** `ParallelProcessTest` külön PHP-folyamatokkal és tranzakción kívüli kapcsolatokkal (`innodb_snapshot_isolation=ON` ellenőrzötten, kapuval indított egyidejű futás): azonos kulcs három folyamatból egyszer könyvel; két készrejelentés nem fogyaszt kétszer ugyanabból a készletből; két részjelentés együtt nem léphet túl a tervezett mennyiségen; két visszavonás egyszer hat; két körkört záró aktiválás közül egy marad aktív. Az egyidejű zárak elhagyása a teszteket megbuktatja (ellenőrizve). **Nincs bizonyíték:** a minőségellenőrzés és a műveletindítás párhuzamos futása; több mint két folyamat a hiánylistán; (a szimulált egyedi-kulcs ütközés külön tesztelt: `CompletionTest::test_a_unique_key_violation_from_a_concurrent_request…`, `ReversalTest::test_a_unique_key_violation_on_a_reversal…`); a rendelés-sor zárolási sorrendje holtpont ellen; több tételes (FEFO) fogyasztás visszavonás utáni újrafogyasztása a főkönyvi összegekkel.
- A vetített lekötés és a teljesítménymérés nem készült el: a pilot visszajelzése nélkül nincs mire építeni (lásd a kiadási jegyzetet a `details.md` M12 szakaszában).
- A böngészős (Playwright) fő folyamat nem készült el; helyette az API-szintű `MainFlowTest` fut egy menetben (lásd lent).

## 6. Hol kezdd

`Orders\CompletionWriter` → `Orders\ReversalWriter` → `Costing\` → `Shortages\` → `Http\Controllers\OrderController` → `Privacy\` → `Import\BomImportTarget`; tesztek: `tests/Orders/MainFlowTest.php` (egy menetben az egész folyamat), majd a szeletenkénti tesztek.
