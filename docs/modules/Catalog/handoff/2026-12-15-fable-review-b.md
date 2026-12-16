### 2026-12-15, Catalog szál, Catalog: Fable záró átvizsgálás javítása (B)
- Részletek: `docs/handoff/entries/2026-12-15-catalog-fable-review-b.md`.
- M1: a `ProductWriter::syncBarcodes` a vonalkód-készlet változásakor a termék `updated_at` értékét is mozgatja (közvetlen frissítés, nem `touch()`, mert az a `wasChanged()` jelzőt törölné, amit az ártörténet használ); áthelyezésnél mindkét érintett termék frissül.
- M2: `ProductPricing::parse` elutasítja a `^\d{1,3}[.,]\d{3}$` alakú értéket, ha a pénznemnek kevesebb mint 3 tizedese van. A dokumentált HalfUp-kerekítés a többi tizedesre változatlan (`1270.5` → 1271).
- K1: a route-csoport `entitlement:catalog`.
- K2: a Core közös `QuotaGate`-je (a `ProductQuota::guard`) már a `main`-ben van; ezt az ág nem módosítja, a saját bérlőzáras változatom kikerült az ütközés feloldásakor.
- M3 (POS oldal, lásd ott): a katalógus-lap `resume` kurzort ad.
- Nem javítva (PR C): K3 (import-visszavonás force-delete a `changedSince` számára láthatatlan), K4 (a számolt bruttó átléphet egy beviteli korlátot, P10i), A1, A2, A8.
- Elő-QA javítás: a `changedSince` (a POS terminál katalógus forrása) a bérlő `catalog` modulját is ellenőrzi (`Contracts\CatalogUnavailable`, additív szerződés-kivétel); a csomagmodell szerint minden csomag tartalmazza a `pos` és a `catalog` modult, de a modul bérlőnként kikapcsolható, ezért a `pos` jogosultság nem foglalja magában a `catalog`-ot.
