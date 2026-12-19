### 2026-12-19, ChannelsFeeds, Feed: akciós ár és érvényesség (F8c)
- Készült: `channels_feed_promotions` tábla (expand migráció), `FeedPromotions` szolgáltatás (beállítás, törlés, validáció a rendes bruttó árhoz képest), végpontok és soronkénti szerkesztő a feed termékoldalán (`FeedPromotionCell`), az éppen érvényes akció kimenete: Google `g:sale_price` és `g:sale_price_effective_date`, Meta `sale_price` és `sale_price_effective_date` oszlop, Pepita `DiscountedPrice` (teljes és készletfeed); hu/en fordítás.
- Döntés: az akció a ChannelsFeeds saját táblájában van, nem a Catalogban (a Catalog ár-, előzmény- és import-folyamatát nem bolygatja; a termék rendes ára marad a forrás). Ha az akció a Catalog része lesz, az külön szelet.
- Tesztek: `PromotionFeedTest` (ablakos és ablak nélküli akció, lejárt és jövőbeli, a rendes ár alá nem eső akció kimarad, Meta oszlopok, Pepita elemsorrend, validáció, bérlő, törlés, jogosultság); `MetaCsvFeedTest` fejléc frissítve.
- Kipróbálva helyben: PHP szintaxis, Pint, `vue-tsc`, oxfmt, fordítókulcs-egyezés. A PHPUnit, a Larastan és a `vp check` a CI-ban fut.
- Nincs benne: akció-előzmény, csoportos akció, feedenkénti akció, akciós ár a Catalogban.
