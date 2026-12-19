### 2026-12-19, ChannelsFeeds, Feed: további képek és a márka-kizáróok javítása (F8b)
- Készült: profil-szintű további kép-minta és darabszám (expand migráció, `invalid_additional_images` validáció, űrlapmezők hu/en), Google `g:additional_image_link`, Pepita további `Photo` elemek; `FeedBrandNames` (feloldott márkanév, tartalékkal), a Meta kizáró ok erre épül (archivált vagy üres nevű márka nem számít).
- Eltérés a tervtől: a Catalog nem tárol képlistát (egy kép, ideiglenes címmel), ezért a több fotó a profilon beállított minta alapján készül; a termékenkénti képlista (feltöltés, tárolás) külön döntés.
- Tesztek: `AdditionalImagesTest` (Google és Pepita kimenet és sorrend, validáció), `BrandFeedTest` (archivált és üres márka a Meta szabálynál).
- Kipróbálva helyben: PHP szintaxis, Pint, `vue-tsc`, oxfmt, fordítókulcs-egyezés. A PHPUnit, a Larastan és a `vp check` a CI-ban fut.
- Nincs benne: Meta `additional_image_link` oszlop, képlista a Catalogban, a képek meglétének ellenőrzése.
