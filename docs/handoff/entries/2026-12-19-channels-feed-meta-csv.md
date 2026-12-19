### 2026-12-19, ChannelsFeeds, Feed: Meta katalógus (CSV) formátum (F4)
- Készült: `format` választó a létrehozó űrlapon és az API-ban (`invalid_format`, `invalid_brand`), `default_brand` oszlop (expand migráció), `MetaCsvWriter`, a közös `FeedItemStream` (a Google író is ezt használja), `.csv` útvonal (`channels.feeds.show_csv`), kiterjesztés-ellenőrzés, `meta_needs_brand_or_gtin` kizáró ok a diagnózisban, hu/en fordítás.
- Tesztek: `MetaCsvFeedTest` (oszlopok, idézőjelezés, kiterjesztések, márka/GTIN szabály, hibalista, bérlő-elkülönítés, validáció, forgatás).
- Kipróbálva helyben: PHP szintaxis, Pint, `vue-tsc`, oxfmt. A PHPUnit és a `vp check` a CI-ban fut.
- Nincs kipróbálva: a feed valódi Meta Commerce Manager betöltésen; az oldal böngészőben.
- Nincs benne: Árgép (hivatalos spec hiányában nem épül), `google_product_category`, formátum utólagos váltása a meglévő profilon.
- Függ az F3 ágtól (`module/channels-feeds/problems`); PR csak az F3 beolvadása után.
