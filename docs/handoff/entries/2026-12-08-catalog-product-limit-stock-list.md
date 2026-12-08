### 2026-12-08, Claude, Catalog + Inventory: kézi termékkorlát és készletlista szűrés/lapozás (`feat/catalog-inventory-limit-stock-list`, 2. szelet)
- Készült: a `products` csomagkorlát a kézi termékűrlapon és az archivált termék visszaállításán is érvényes (`Services\ProductQuota`, `422` a `sku` mezőre; az archivált nem számít bele, a meglévő termék módosítását nem blokkolja); a készletlista (`GET stock`) keresése (terméknév/cikkszám), kategória- és állapotszűrője (`low`, `zero`), 50 soros lapozása és felületi szűrőűrlapja.
- Szerződésváltozás (additív): Catalog `Contracts\ProductIdLookup` és `Contracts\ProductCategoryCatalog` (+ `ProductCategoryData`), az Inventory ezeken át szűr, a Catalog táblájához nem nyúl.
- Kipróbálva (Docker): `ProductQuotaTest` (3), `StockListFiltersTest`, PHPStan a `modules/Catalog`, `modules/Inventory`, `modules/Core` alatt, Pint, `vp check`, `types:check`, `ft:i18n:check`, `check-agents-size.sh`; a teljes suite és a teljes PHPStan a GitHub CI-n fut.
- Nincs kipróbálva: böngészős végigjátszás.
- Következő: 3. szelet (lot/szavatossági idő, FEFO).
