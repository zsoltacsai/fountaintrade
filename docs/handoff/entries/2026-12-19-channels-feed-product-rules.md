### 2026-12-19, ChannelsFeeds, Feed: termékkijelölés (F2)
- Készült: profilonkénti `scope` (`all` / `selected`) és kategória-szabály, a `channels_feed_selections` tábla (egy sor termékenként, `include` / `exclude`), `FeedSelectionRule` (a feed és a lista közös szabálya), `FeedSelections` szolgáltatás (lista, számláló, hozzáadás / kivétel / visszavonás kijelölésre és szűrésre, hatókör), `FeedSelectionController`, végpontok az `app/channels/feeds/{id}` alatt, a `channels/feeds/Products.vue` oldal és a hu/en fordítás; a `Index.vue`-n termék-link és hatókör-választó.
- Új, visszafelé kompatibilis Catalog-szerződés: `ProductListing` (`listing`, `countMatching`) és `ProductListFilter`; a `ProductCatalog` változatlan (teszt: `ProductListingContractTest`).
- QA-tételek a #379-ből: vágólapra másolás gomb a feed-címnél; „a piactereket" elütés javítva. A TD55 tételhez felkerült az eMAG termék-importálási leírás hivatkozása.
- Kipróbálva helyben: PHP szintaxis, Pint, `vue-tsc`, oxfmt. A PHPUnit-tesztek (`FeedSelectionTest`, `ProductListingContractTest`, a meglévők) és a `vp check` a CI-ban futnak.
- Nincs kipróbálva: az oldal böngészőben; nagy katalógus teljesítménye (a szűrésre alkalmazott műveletek 5000 termékig mennek).
- Nincs benne: az ár / GTIN / kép hiányának magyarázata (F3), előnézet (F4), termékszinkron (F5), további formátumok (F6).
