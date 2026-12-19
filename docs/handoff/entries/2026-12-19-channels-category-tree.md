### 2026-12-19, ChannelsFeeds, Kategória-fa és útvonal a feedekben (F8d)
- Készült: Catalog `catalog_categories.parent_id` (expand migráció, index), `ProductCategoryTree` (lánc, mélység, kör- és mélységellenőrzés, `parentRules`), szülő a kategória létrehozó és módosító kérésben (bérlőre szűrt, archivált szülő tiltva, legfeljebb 4 szint, a teljes részfa számít), kategóriák oldala szülőválasztóval és fa-sorrendű listával; `ProductCategoryPaths` gyökértől levélig. Feed: Google `g:product_type`, Pepita `Categories` a teljes útvonallal; hu/en fordítás.
- Szerződés-érintés: `ProductCategoryPaths` szignatúrája nem változott, csak az útvonal hossza nőtt (eddig 0–1 elem); új szerződés nincs.
- Tesztek: `ProductCategoryTreeTest` (útvonal, archivált szülő/levél, fa-sorrend, kör, mélységi korlát, részfa áthelyezés, szülő megőrzése, idegen bérlő/archivált szülő) és `CategoryTreeFeedTest` (Google, Pepita, kategória nélkül).
- Kipróbálva helyben: PHP szintaxis, Pint, `vue-tsc`, oxfmt, fordítókulcs-egyezés. A PHPUnit, a Larastan és a `vp check` a CI-ban fut.
- Nincs benne: kategória-áthelyezés húzással, import szülővel, `g:google_product_category`, Meta útvonal-oszlop.
