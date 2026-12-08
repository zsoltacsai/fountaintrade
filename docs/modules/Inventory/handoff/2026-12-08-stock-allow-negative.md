### 2026-12-08, Claude, Inventory: `StockMovementInput::$allowNegative` (a POS K3 igénye)
- Készült: additív, opcionális `allowNegative` (alapérték `false`) a `StockMovementInput`-on; az `EloquentStockLedger::record()` csak ilyenkor engedi a szintet nulla alá (`InsufficientStock` kimarad). A negatív szint a meglévő, előjeles mennyiségoszlopban (`decimal(12,3)`) ábrázolt. A szerződésváltozás a K3 PR-ban, a megbízás szerint.
- Kipróbálva: `StockLedgerContractTest` új esete (alapértelmezésben `InsufficientStock`, `allowNegative` mellett −2,000 szint) zöld; PHPStan a `modules/Inventory/src` alatt hibátlan.
- Nincs kipróbálva: a leltár és a riportok viselkedése negatív szinten (nyitott feladat).
- Következő: a hívók csak az offline POS szinkron (`negative_stock` jelöléssel).
