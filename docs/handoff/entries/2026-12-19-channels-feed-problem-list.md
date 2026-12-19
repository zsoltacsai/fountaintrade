### 2026-12-19, ChannelsFeeds, Feed: hibalista és javítandó termékek (F3)
- Készült: `FeedItemFactory::diagnose()` (kizáró okok és figyelmeztetés, a `make()` is ezt használja), `FeedDiagnosis`, `FeedStockLookup` (a készletnézet a writerből kiemelve), a terméklista soronkénti oka és figyelmeztetése, `?problems=1` szűrő, pontos számláló (`problems`, `warnings`; 20 000 termékig), a `Products.vue` bővítése (állapot oszlop, „javítandó termékek" gomb), hu/en fordítás.
- Tesztek: `FeedSelectionTest` bővítve (okok soronként, számláló, szűrő, lapozás, készlet).
- Kipróbálva helyben: PHP szintaxis, Pint, `vue-tsc`, oxfmt. A PHPUnit és a `vp check` a CI-ban fut.
- Nincs kipróbálva: az oldal böngészőben; nagy katalógus teljesítménye (a számláló 20 000 termékig mind átnézi).
- Nincs benne: képhiány termékenként (a képcím sablonból jön); előnézet (F4); termékszinkron (F5).
