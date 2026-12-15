### 2026-12-15, Core szál, Inventory: a telephely-kvóta csomag nélkül is kapun át fut (3. szelet)
- Készült: a `LocationQuota::guard` a `hasPlan()` megkerülés nélkül, mindig a `QuotaGate`-en át fut; csomag nélkül a `locations` limit 0. Részletek: [`docs/handoff/entries/2026-12-15-core-no-plan-semantics.md`](../../../handoff/entries/2026-12-15-core-no-plan-semantics.md).
