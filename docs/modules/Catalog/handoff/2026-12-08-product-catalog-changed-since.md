### 2026-12-08, Claude, Catalog: `ProductCatalog::changedSince` (a POS K4 igénye)
- Készült: `ProductCatalog::changedSince(?CarbonImmutable $since, ?int $afterId = null, int $limit = 500)` és `ProductData::$updatedAt` (additív); `EloquentProductCatalog` kulcslapozás `(updated_at, id)` szerint, különbségnél az archiváltakkal.
- Kipróbálva: `ProductCatalogContractTest` +3 teszt (kulcslapozás, archivált csak különbségben, bérlő-elkülönítés), a teljes `modules/Catalog/tests`.
