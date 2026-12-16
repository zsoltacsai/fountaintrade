### 2026-12-16, fejlesztő szál, Inventory: `allowNegativeProduction` és `resulted_negative`
- Részletek: [`docs/handoff/entries/2026-12-16-manufacturing-negative-stock.md`](../../../handoff/entries/2026-12-16-manufacturing-negative-stock.md); a `details.md` „`allowNegativeProduction`” pontja.
- Új, alapból kikapcsolt jelző a `StockMovementInput`-on (csak `ProductionConsumption` és `ProductionReversal`), új `resulted_negative` jelölés a mozgáson; a meglévő hívók változatlanok.
