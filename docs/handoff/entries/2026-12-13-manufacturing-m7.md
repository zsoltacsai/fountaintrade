### 2026-12-13, Claude, Manufacturing M7: hiánylista
- Készült: `Contracts\MaterialRequirements` és `MaterialShortageLine`, `EloquentMaterialRequirements` (összegzés telephely × termék szerint, szabad készlet lejárt tételek nélkül, többszintű bontás), `MaterialShortageDetected` esemény kiadáskor, `GET shortages` és CSV export, `Shortages.vue`, en és hu fordítás, hivatkozás az áttekintő oldalról.
- Döntések: (1) a hiány a nyitott rendelések összegéből számolódik, nem rendelésenként; (2) az alapanyagig bontás az aktív anyagjegyzékkel történik, a szabad félkész készlet előbb fogy; (3) a CSV cellái képlet ellen védettek; (4) a beszerzési rendelés piszkozat (A4) a hiányzó Purchasing szerződés miatt kimaradt, ezt külön, Architekt által adott szerződés után lehet megépíteni.
- Kipróbálva: `modules/Manufacturing` tesztek (4 új `ShortageTest`: összegzés és határidő, félkész és alapanyag szint, esemény, CSV, jogosultság és flag), `ci lint`, `ci static`, `ci frontend`.
- Nincs kipróbálva: a Vue oldal böngészőben; teljesítmény nagy bérlőn (a számítás lekérdezéskor fut); a teljes `ci tests` és `ci compat`.
- Következő: M8 (riportok, CSV, tételkövetés); az A4 szerződés az Architekt feladata.
