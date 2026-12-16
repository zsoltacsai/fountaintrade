# Manufacturing – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Manufacturing/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Manufacturing`.

## 2.2.0

- Bérlői `allow_negative_stock` beállítás (alapból ki): a készrejelentés és a visszavonás negatívba vihet; négy új párhuzamos-folyamat teszt; az S1 első fele (öt párhuzamos teszt).
- Valódi párhuzamos-folyamat tesztek: azonos kulcs, készletkonfliktus, túlteljesítés, kettős visszavonás és körkört záró aktiválás külön PHP-folyamatokkal (`innodb_snapshot_isolation=ON`); éles kód nem változott.
- Playwright fő folyamat (`e2e/specs/manufacturing.spec.ts`, kézi futtatás, nem része a CI-nek); még nem futott le.
- Vezetett foglalás: `manufacturing_order_reservations` tábla, amelyet a rendelés életciklusa és a készrejelentés/visszavonás tranzakción belül frissít; az elérhetőség ebből számol.
- A „ma” és a riport napi határai a bérlő időzónájában számolódnak; a készletlekérdezések termékenként futnak, a hiánylista JSON-nézete 1000 sorra korlátozott, új index a `manufacturing_completions` táblán.

## 2.1.0

- Javítás (Fable K2): a `MaterialRequirements` és a `ManufacturingReportSource` `scoped` kötésű (nem singleton), mert bérlői környezetet használnak.
- Új (Fable, Inventory 3. találat): a modul `LocationReferenceGuard`-ot (`TableLocationReferenceGuard`) címkéz a telephelyet hivatkozó oszlopaira; a hivatkozott telephely nem törölhető.

## 2.0.0

- Hiánylista (M7, `manufacturing.purchase-suggestions` flag): `MaterialRequirements` szerződés, egy- és többszintű hiánylista, CSV export, `MaterialShortageDetected` esemény; a beszerzési rendelés piszkozat az A4 szerződés után.
- Új Manufacturing modul váza (`fountaintrade/module-manufacturing` 2.0.0): `module.json`, jogosultságok és feature flagek, áttekintő, beállítások (mód, alapértelmezett telephely, túlgyártási tűrés) és súgó oldal a `manufacturing.boms` flag mögött, `manufacturing_settings` tábla, `ManufacturingSettingsChanged` esemény és audit.
- Eladáskori komponens-fogyasztás (Manufacturing oldal): `SaleComponentResolver` és `AssemblableQuantity` szerződés a `manufacturing.sale-consumption` flag mögött; a POS-bekötés külön szelet.
- Műveletek és minőségellenőrzés (M10, `manufacturing.routing` flag): anyagjegyzék-műveletek, a kiadáskor készülő rendelés-pillanatkép, művelet indítása és befejezése, változtathatatlan és idempotens minőségellenőrzés; API-first, felület és újramunka (T16) nélkül.
- Átvizsgálási javítások: melléktermék-felülírás korlátja, hiánylista-bontás nyitó félkész rendelésekkel, 422 a becslés és hiánylista hibáira, kulcs-visszajátszás típus és tartalom szerint, indok a személyes adat exportban, cikkszám a hiányhibákban, jog-ellenőrzés a szolgáltatásokban, aktiválási zár, beállítások upsert, jogosultsági mátrix teszt.
- Visszavonás (M5, `manufacturing.orders` flag): `reversal` típusú készrejelentés `ProductionReversal` mozgásokkal, BOM-melléktermékek (`manufacturing_bom_outputs`), helyettesítő választása és melléktermék a készrejelentéskor, `ProductionReversed` esemény és audit.
- Riportok: gyártási napló, kihozatal és selejt, komponens-fogyás, nyitott rendelések, önköltség (költségjoggal) és tételkövetés, CSV-exporttal; `ManufacturingReportSource` szerződés.
- Megőrzési szabályok a készrejelentésekre, rendelésekre és anyagjegyzékekre; a lejárt készrejelentések rögzítője és szabad szöveges oka anonimizálódik.
- Pilot-keményítés (M12): fő folyamat teszt egy menetben, a selejtarány-riport kerekít (korábban csonkolt), flagek élesítési terve és átvizsgálási térkép.
- Gyártási rendelés (M3, `manufacturing.orders` flag): `manufacturing_orders`, `_order_components`, `_order_sequences` táblák, tervezett → kiadott → visszavont állapotgép idempotens átmenetekkel, anyagjegyzék-pillanatkép és bcmath-os bruttó szükséglet kiadáskor, készlet-, lejárt- és foglalásszámítás a részletezőben, `ProductionOrderDirectory` szerződés, `ProductionOrderChanged` esemény és audit, lista és szerkesztő nézet, bérlő-purge, adatvédelmi export és törlés, import-visszavonási védelem.

- Az `OrderAvailability` is érvényesíti a `manufacturing.orders` flaget és a modul-jogosultságot; teszt a helyettesítős szükségletre és a kiadás sorzárára.
- Önköltség, 1. lépcső (M6, `manufacturing.costing` flag): költség-pillanatkép a készrejelentésen és a visszavonáson, bérlői óradíjak, BOM munka- és rezsimezők, tervezett költség, a `ComponentCostSource` felület.
- Önköltség-javítások (átvizsgálás): az óradíj pillanatképe a rendelés kiadásakor (nincs negatív munkadíj), a költség-flag menet közbeni bekapcsolása csak a költséggel könyvelt darabokat számolja, a hiányos félkész költség a szülőt is hiányossá teszi, nulla és negatív forrás-egységköltség érvénytelen.
- Készrejelentés (M4, `manufacturing.orders` flag): változhatatlan `manufacturing_completions`, `_completion_lines`, `_completion_line_lots` táblák, egy tranzakcióban könyvelt fogyás és bevételezés `ProductionConsumption` és `ProductionOutput` mozgásokkal, halmozott arányos fogyás, tételek (FEFO) és kimeneti tétel, részleges gyártás, selejt, túlgyártási tűrés, `operation_key` idempotencia, indítás és lezárás hiánnyal, egyszerű összeszerelés, `ProductionCompleted` esemény és audit.
- Anyagjegyzék (M2, `manufacturing.boms` flag): `manufacturing_boms`, `_bom_lines`, `_bom_line_substitutes` táblák, verziózás (piszkozat, aktív, archivált), érvényesség, körkörösség- és mélységellenőrzés, helyettesítők, `BomDirectory` szerződés, `BomChanged` esemény és audit, lista, szerkesztő és „hol használt” nézet, bérlő-purge, adatvédelmi export és anonimizálás, import-visszavonási védelem.
- Anyagjegyzék-import (M11, `import.boms` flag): a `boms` import-célpont piszkozat-verziókat épít soronként (egy sor egy komponens), soha nem aktivál; a futás visszavonható.
