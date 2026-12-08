### 2026-12-08, Claude, Inventory: készletlista szűrés és lapozás (`feat/catalog-inventory-limit-stock-list`)
- `GET stock`: `q`, `category_id`, `status` (`low`, `zero`) szűrők, 50 soros lapozás; a keresést a Catalog `ProductIdLookup`/`ProductCategoryCatalog` szerződése adja. Teszt: `StockListFiltersTest`.
