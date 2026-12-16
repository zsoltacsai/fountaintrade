### 2026-12-16, fejlesztő szál, Core: `receipt-data` minden csomagban
- Részletek: [`docs/handoff/entries/2026-12-16-default-receipt-data-module.md`](../../../handoff/entries/2026-12-16-default-receipt-data-module.md).
- `PlanSeeder::START_MODULES` + idempotens adat-migráció a meglévő csomagokra; a `cash-management.sessions` flag platformszinten alapból be van (`features.platform_defaults`, tárolt érték felülírja), kézi lépés nincs.
