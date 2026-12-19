### 2026-12-19, ChannelsFeeds, Feed: termékenkénti márka (F8)
- Készült: a Catalog új, visszafelé kompatibilis `ProductBrandCatalog` szerződése (`ProductBrandData`, Eloquent megvalósítás, bérlő-hatókörrel, archivált márkák nélkül); a feedek a termék saját márkáját írják (Google `g:brand`, Meta `brand` oszlop, Pepita `Brand`), a profil alapértelmezett márkája a tartalék; a Meta kizáró ok a termék márkáját is elfogadja; docs: márka-fejezet és a CSV formula-injekciós kockázat megjegyzése (a márkanév is felhasználói szöveg).
- Szerződés-érintés: Catalog `Contracts` (új interfész és DTO, a régiek változatlanok). Modulverzió nem változott.
- Tesztek: `ProductBrandCatalogTest` (Catalog), `BrandFeedTest` (Google, Meta, Pepita, tartalék).
- Kipróbálva helyben: PHP szintaxis, Pint. A PHPUnit, a Larastan és a phpat a CI-ban fut.
- Nincs benne (Catalog-séma kell hozzá): kategória-fa, akciós ár, több fotó, változatok ára és készlete, gyártó, MPN, garancia, méretek, attribútumok.
