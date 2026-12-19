# ChannelsFeeds – részletek

A `channels-feeds` modul a bérlő katalógusából kimenő termékfeedet állít elő. **Alapból kikapcsolt** (`channels.feeds`, a Channels `module.json`-ban); új jogosultsága nincs, a `channels.connections.view` (megtekintés) és `channels.connections.manage` (létrehozás, forgatás, tiltás, törlés) jogosultságot használja.

## Formátum és forrás

- Ma egy formátum van: `google_merchant`, RSS 2.0, `xmlns:g="http://base.google.com/ns/1.0"`, `channel/item`. A forrás a Google Merchant Center hivatalos feed-leírása ([RSS 2.0](https://support.google.com/merchants/answer/160589), [termékadat-specifikáció](https://support.google.com/merchants/answer/7052112)); a termékadat-specifikációnak csak az eleje volt szó szerint olvasható, a `shipping` és a későbbi attribútumok részben összefoglalóból valók, ezért ezek nincsenek a feedben.
- Az **Árukereső** saját formátuma nincs benne: a hivatalos specifikáció automatizált lekéréskor 403-at ad (TD57). A keresési részletekből ismert kötelező mezők (`Identifier`, `Product Number`, `delivery_time`) nem szolgálnak fixture-ként.
- Elemenként: `g:id` (SKU, legfeljebb 50 karakter), `title` (150), `description` (5000, HTML nélkül; hiányában a név), `link`, `g:image_link`, `g:availability` (`in_stock` / `out_of_stock` a raktárkészlet összegéből), `g:condition` = `new`, `g:price` (`1270.00 HUF` alakban, bruttó), `g:gtin` (8, 12, 13 vagy 14 számjegyű vonalkód) vagy `g:identifier_exists` = `no`.

## Profil és URL

- Egy profil (`channels_feed_profiles`, bérlőnként legfeljebb 10): név, formátum, nyelv (`hu`/`en`: a csatorna címkéi), pénznem (csak ilyen pénznemű ár kerül be), termék-hivatkozás sablon (`https://…{sku}…`, kötelező a `{sku}`), kép-hivatkozás sablon, „csak raktáron lévők", engedélyezett-e.
- URL: `GET /feeds/channels/{token}.xml` (Meta CSV profilnál `.csv`, lásd lent), a token 24 véletlen bájt (48 hex). **Csak a hash tárolódik**; az URL egyszer látható (létrehozás, forgatás). Forgatáskor a régi URL azonnal 404.
- Minden hiba azonos 404 JSON: ismeretlen vagy hibás alakú token, letiltott profil, kikapcsolt flag, a `channels` modul nélküli bérlő. Sebességkorlát: IP-nként 120/perc, tokenenként 30/perc.
- A kiszolgálás a profil bérlőjének környezetében fut; az idegen bérlő termékei nem kerülhetnek a feedbe (negatív teszt).

## Kezelőfelület

- `GET /app/channels/feeds` (lista és létrehozás; `channels/feeds/Index`), `POST /app/channels/feeds`, `POST /app/channels/feeds/{id}/rotate|enable|disable`, `DELETE /app/channels/feeds/{id}`; Inertia és JSON. Kapu: `channels.feeds` flag, `auth`, `verified`, `tenant`, `channels` entitlement; a létrehozás, a forgatás és a törlés jelszó-megerősítéshez kötött. A feed-cím a válaszban (JSON) vagy egyszeri Inertia flash-ben (oldal) jelenik meg, listában soha.
- Hibák: ismeretlen profil és kikapcsolt flag 404, csomag nélkül 403, érvénytelen bemenet 422 `reason`-nel (`invalid_name`, `invalid_locale`, `invalid_currency`, `invalid_template`, `name_taken`, `profile_limit_reached`).
- A csatorna-cím (a profil neve) és minden termékszöveg megtisztul az érvénytelen XML-karakterektől és a HTML-címkéktől.

## Kizárt termékek

Nem aktív vagy archivált; üres vagy 50 karakternél hosszabb SKU; nincs bruttó ár (és nettó + ÁFA-kulcs sem) vagy 0; más pénznemű; üres név; „csak raktáron lévők" profilnál a készlet nélküli. A kizárásról a feed nem ad jelzést (későbbi szelet: számláló a kezelőfelületen).

## Korlátok és kockázat

- A feed oldalanként 500 termékkel, legfeljebb 200 oldalnyi (100 000 termék) adatot streamel; ennél nagyobb katalógus csonkul.
- `ETag`/`Last-Modified` és gyorsítótár nincs; minden lekérés a katalógusból épít.
- A GTIN ellenőrzőösszegét nem ellenőrizzük; a Google a rossz kódot elutasíthatja.
- Ütemezés és gyorsítótár nincs.
- Ami nincs kipróbálva: a feed valódi Google Merchant Center vagy Árukereső betöltésen.

## Termékkijelölés (F2)

- A profilnak `scope`-ja van: `all` (alapértelmezett, a meglévő profilok is ilyenek; minden aktív termék, opcionálisan a `category_ids` kategóriáira korlátozva, a kivételek kivételével) vagy `selected` (csak a kifejezetten hozzáadott termékek). A kivételek és a hozzáadások a `channels_feed_selections` táblában vannak (egy sor termékenként: `include` vagy `exclude`); a „visszavonás" (`reset`) törli a sort, vagyis visszaáll az alapszabály. A `FeedSelectionRule` ugyanezt a szabályt a `GoogleMerchantWriter` is használja, tehát amit a lista mutat, azt szolgálja ki a feed.
- Végpontok (`channels.connections.view` az olvasáshoz, `channels.connections.manage` az íráshoz, jelszó-megerősítés nélkül; Inertia és JSON): `GET /app/channels/feeds/{id}/products?term=&category=&after=` (50 soros lap, `next_cursor`, `summary` = `in_feed` / `left_out` / `total`), `POST .../selection` (`action` = `add|remove|reset`, legfeljebb 500 `product_ids`), `POST .../selection/filter` (ugyanez a szűrésnek megfelelő összes termékre, legfeljebb 5000), `POST .../scope` (`scope`, `category_ids`).
- A lista a Catalog új, additív `ProductListing` szerződésén át szűr és lapoz (adatbázisban, nem lapok szerint).
- Korlátok: profilonként legfeljebb 20 000 kijelölési sor (`selection_limit_reached`); a számláló az aktív termékeket számolja, az ár / GTIN / kép hiányából adódó kizárást (F3) még nem veszi figyelembe; a kategória-szűrés pontos azonosító, alkategória-bontás nincs (a kategóriamodell lapos).

## Hibalista és „javítandó termékek" (F3)

- A `FeedItemFactory::diagnose()` kódokat ad vissza: **kizáró** okok (a termék nem kerül a feedbe): `inactive`, `sku_missing`, `sku_too_long`, `no_price`, `wrong_currency`, `bad_price`, `out_of_stock` (csak „készleten lévők" profilnál), `no_name`; **figyelmeztetés**: `no_gtin` (a termék bekerül, `identifier_exists no`-val). A `make()` ugyanezt használja, tehát a magyarázat és a feed nem térhet el. A kijelöléssel ki nem zárt terméknél a `not_selected` ok is megjelenik.
- A terméklista soronként mutatja az okokat és a figyelmeztetést (hu/en, javítási tanáccsal). A `?problems=1` szűrő csak a kijelölt, de kizárt vagy figyelmeztetéses termékeket listázza (kurzoros lapozással, kérésenként legfeljebb 2000 termék átnézésével).
- A számláló pontos (`in_feed`, `left_out`, `problems`, `warnings`), ha az aktív termékek száma legfeljebb 20 000; efölött a korábbi becslés marad, és a `problems` / `warnings` `null` (a felület nem mutatja).
- A képhiány nincs termékenként ellenőrizve: a képcím a profil sablonjából jön (`{sku}`), tehát minden termék kap képcímet; hogy a kép létezik-e, nem ismert.

## Meta katalógus (CSV) formátum (F4)

- A profilnak `format`-ja van: `google_merchant` (alapértelmezett, `.xml`) vagy `meta_csv` (`.csv`). A cím a formátumnak megfelelő kiterjesztéssel jön létre és forgatáskor is megmarad; a cím csak a saját kiterjesztésével érvényes (a másikkal 404). Útvonalak: `GET /feeds/channels/{token}.xml` (`channels.feeds.show`) és `GET /feeds/channels/{token}.csv` (`channels.feeds.show_csv`), azonos sebességkorlát.
- A `MetaCsvWriter` UTF-8 (BOM-mal), CRLF sorvégű, minden mezőt idézőjelezett CSV-t streamel: `id, title, description, availability` (`in stock` / `out of stock`), `condition` (`new`), `price` (`összeg PÉNZNEM`), `link`, `image_link`, `brand`, `gtin`. A kijelölési szabály, a lapozás és a készlet ugyanaz, mint az XML-nél (`FeedItemStream`).
- Márka: a profil `default_brand` mezője (legfeljebb 100 karakter) minden sorba bekerül; a Catalog szerződés nem ad márkanevet. Ha nincs alapértelmezett márka, a GTIN nélküli termék a `meta_needs_brand_or_gtin` kizáró okkal kimarad (a hibalista ezt magyarázza).
- Forrás: a Meta nyilvános katalógus-referenciája (kötelező: id, title, description, availability, condition, price, link, image_link, és márka vagy GTIN/MPN). A feed Metánál való elfogadása nincs kipróbálva; a termékkategória (`google_product_category`) nincs a feedben, bizonyos kategóriákhoz a Meta kéri.
- Az Árgép formátum a hivatalos specifikáció hiányában nem épült (várakozó tétel).
- **Biztonsági megjegyzés (CSV):** a CSV-t táblázatkezelőben (Excel, Google Táblázatok) megnyitni formula-injekciós kockázat: a terméknév vagy -leírás `=`, `+`, `-` vagy `@` jellel kezdődő szövege képletként értelmeződhet. A feed a Metának készül, és a Meta olvassa be, nem táblázatkezelő; a feedet kézzel megnyitni, szerkeszteni és újra feltölteni nem ajánlott. Az író a mezőket nem módosítja (nincs idézőjel-előtag), hogy az adat a katalógusban változatlan maradjon.

## Pepita XML formátum (F6)

**Állapot: az elemsorrend egy működő, élő Pepita-bekötésű plugin kimenetével egyezik, de a mi kimenetünk élő Pepitán nem validált.** Referencia: `docs/assets/pepita-sample-live-plugin.xml` (az owner pluginjának élő kimenete, nem a Pepita hivatalos mintája; a `PepitaFeedTest` a szerkezetet ehhez és a készletfeed-mintához hasonlítja). A szerkezet a Tulajdonos saját, működő WooCommerce-bővítményének leírásából (`zsoltacsai/woocommerce-pepita`, `PEPITA-FEED-MAPPING.md`) készült; a kódot nem másoltuk (a bővítmény GPL-2.0-or-later), csak a leírt tényeket valósítottuk meg. Az eredeti Pepita-minták és a hivatalos leírás még hiányoznak (TD56): a felület és a dokumentáció addig jelzi, hogy a feedet a Pepitával ellenőriztetni kell.

- **Egy profil, egy token, két cím.** Teljes feed: `/feeds/channels/{token}.xml`, készletfeed: `/feeds/channels/{token}/stock.xml` (`channels.feeds.stock`). Mindkettő a létrehozáskor és a forgatáskor jelenik meg egyszer; a készletcím csak `pepita_xml` profilnál él, másnál 404.
- **Gyökér:** `<Catalog xmlns="https://pepita.hu/feed/1.0">`, a `Product` elemek gyerekei névtér nélküliek. Teljes feed sorrendje: `Id, LastMod, StructuredId?, ProductNumber, Descriptions{Name, Description}, Prices{Currency, Price, VatPercent}, Categories{Category{Id, Name}}, Photos{Photo{Url, IsPrimary}}, ProductUrl, Availability{Available, Quantity, ShippingDelay?}`. Készletfeed: `Id, Availability, Prices{Currency, Price}`.
- **Azonosító:** `vd-{termék-azonosító}`, nem az SKU-ból (az SKU változhat); nincs külön tárolás.
- **Ár és áfa:** bruttó ár a meglévő árfeloldással, a felesleges tizedesnullák nélkül (`1270`, `999.5`); `VatPercent` = az áfakulcs alappontból egész számtannal, legfeljebb két tizedessel (`27`, `5.5`, `18.25`).
- **Kép és hivatkozás:** a profil `image_template` és `link_template` mintájából (`{sku}`), egy elsődleges fotó; a kiírás előtt a címekből kikerülnek a vezérlő- és szóközkarakterek, az SKU kódolva kerül be; a kép meglétét termékenként nem ellenőrizzük.
- **Készlet:** `Available` = az összes raktár összege pozitív; `Quantity` = lefelé kerekített, nem negatív összeg; `ShippingDelay` = a profil `shipping_delay_days` mezője (0–365 nap, csak Pepita-profilnál, `invalid_delay`).
- **Készletfeed időpont-szűrése:** csak azok a termékek szerepelnek benne, amelyek a profil legutóbbi sikeres teljes letöltése előtt léteztek (`full_max_product_id`, a teljes feed streamelése közben látott legnagyobb termékazonosító, `full_fetched_at` időponttal). Így a Pepita nem kap a készletfeedben olyan azonosítót, amit a teljes feedből még nem ismer. Ha még nem volt teljes letöltés, a készletfeed a teljes termékkört adja; a token forgatása nullázza a jelölőt. Szélső eset: ha egy régi termék csak később kerül a szabály alá, a készletfeedben előbb szerepelhet, mint a teljesben.
- **Hibalista:** a Pepita-specifikus kizáró okok: `pepita_missing_description`, `pepita_missing_category` (a hibalista és a feed ugyanazt nézi: ha a termék kategóriája már nem létezik, nincs kategória-út, és a termék kimarad), `pepita_missing_vat` (hiányzó vagy 0–100 % közötti sávon kívüli áfa); Pepita-profilnál nincs `no_gtin` figyelmeztetés (a vonalkód nem kötelező). A közös okok (`inactive`, `sku_missing`, `no_price`, …) változatlanok.
- **Hiányok (későbbi szeletek):** változatok (a Catalog `ProductVariantData` csak méretet és színt ad, ár és készlet nélkül: szerződés-bővítés kell), `Brand`/`Manufacturer`/MPN (a terméken csak `brandId` van), `Warranty`, méret és súly, `Attributes`, akciós ár (`DiscountedPrice`), beszerzési ár, szállítási díj, `RestockDate`, `VideoLinks`, többszintű kategória-út (a kategóriák laposak), több fotó.
- **Rendelés-fogadás** (a Pepita a mi végpontunkra küld, `apikey`-jel, a Pepita rendelésazonosítóján idempotensen) külön szelet a `channels.orders` kapu és a TD15 mögött; ebben a szeletben nincs.

## Csatorna-áttekintő forrás (F7)

A `FeedChannelStatusSource` a Channels `ProductChannelStatusSource` szerződését valósítja meg: minden feed-profilra megadja, hogy egy termék bent van-e (`in`), nincs kijelölve vagy a profil ki van kapcsolva (`out`), vagy hibaok miatt kimarad (`problem`, a `FeedSelections::rowsFor` okaival). A forrás csak akkor ad adatot, ha a `channels.feeds` flag és a `channels` modul-jogosultság él, és a felhasználó láthatja a csatornákat. Részletek: [`../Channels/details.md`](../Channels/details.md), „Termékek csatornánként (F7)".

## Márka a feedekben (F8)

- A termék saját márkája (`catalog_brands`, a Catalog új `ProductBrandCatalog` szerződésén át) bekerül mindhárom formátumba: Google `g:brand`, Meta `brand` oszlop, Pepita `Descriptions/Brand` (a `Description` után). Ha a terméknek nincs márkája, a profil `default_brand` mezője az alapértelmezés; ha az sincs, a Google és a Pepita feedben nincs márkaelem, a Meta sorban az oszlop üres.
- A Meta kizáró ok (`meta_needs_brand_or_gtin`) mostantól csak akkor lép életbe, ha nincs sem saját márka, sem alapértelmezett márka, sem érvényes vonalkód. Szélső eset: ha a terméken lévő márka időközben archiválódott, a diagnózis még márkásnak tekinti, a feedsor márkája viszont üres.
- A márkanév felhasználói szöveg, a CSV-ben ugyanaz a formula-injekciós kockázat érvényes, mint a terméknévnél és a leírásnál: a CSV-t táblázatkezelőben (Excel, Google Táblázatok) megnyitni nem biztonságos, a Meta a fájlt programból olvassa be. A feed nem módosítja a mezőket (egy bevezető aposztróf megváltoztatná az adatot); a kockázatot a felhasználói tájékoztatás és a fent leírt megjegyzés kezeli.
- **Továbbra is hiányzik** (a Catalognak séma-bővítés kell hozzá, nem csak szerződés): többszintű kategória-fa (a kategóriák laposak), akciós ár, több fotó, változatok ára és készlete, gyártó, MPN, garancia, méretek, attribútumok. Ezek külön szeletek, a Catalog oldali döntéssel.

## További képek (F8b)

- A Catalog termékenként egyetlen képet tárol (belső, ideiglenes címmel kiszolgálva), ezért a több fotó a feed-profilon állítható: `additional_image_template` (https-cím, `{sku}` és `{n}` helyettesítéssel, például `https://cdn.example.com/i/{sku}-{n}.jpg`) és `additional_image_count` (1–9). A kettőt együtt kell megadni vagy üresen hagyni (`invalid_additional_images`); Meta-profilnál nem használható (a CSV-oszlopkészlet változatlan).
- Kimenet: Google `g:additional_image_link` ismételve az `image_link` után; Pepita `Photos/Photo` további elemei `IsPrimary=false` jelöléssel az elsődleges fotó után. A címek ugyanazon a karaktertisztításon mennek át, mint a többi feed-cím (`FeedText::url`), az SKU kódolva kerül be.
- **Kockázat:** a feed nem ellenőrzi, hogy a további képek léteznek-e; csak akkor állítsd be, ha minden termékhez ott vannak a megadott címen. Termékenkénti képlista (a Catalogban feltöltés és tárolás) külön döntés és szelet.
- **Márka-kizáróok (a F8 nit javítása):** a Meta `meta_needs_brand_or_gtin` mostantól a feloldott márkanévre épül (`FeedBrandNames::effective`): archivált márka vagy a tisztítás után üres név nem számít márkának, így a termék vonalkód nélkül kimarad a Meta feedből.

## Akciós ár (F8c)

- **Hol tárolódik:** a ChannelsFeeds saját táblájában (`channels_feed_promotions`: termékenként egy sor bérlőnként; akciós bruttó ár alap-egységben, pénznem, nem kötelező kezdet és vég). A Catalog nem változott: a rendes ár továbbra is a terméké, az akció a csatornák (feedek) ajánlata, és minden feed-profilra érvényes.
- **Beállítás:** a feed termékoldalán soronként (`Akciós ár` oszlop): ár, nem kötelező kezdet és vég; `POST /app/channels/feeds/promotions/{termék}` (`channels.feeds.promotions.store`), `DELETE` ugyanezen (`…destroy`); jogosultság: `channels.connections.manage`. Szabály: az akciós ár nagyobb nullánál és kisebb a termék rendes bruttó áránál (a termék pénznemében), a vég a kezdet után van (`invalid_promotion`, ismeretlen termék: `invalid_promotion_product`).
- **Kiírás (a feed lekérésekor számolva):** csak az éppen érvényes akció kerül ki (kezdet nincs vagy múlt, vég nincs vagy jövő), és csak ha még mindig a rendes ár alatt van (ha a rendes ár időközben lecsökkent, az akció kimarad). Google: `g:sale_price`, és ha mindkét határ megvan, `g:sale_price_effective_date` (`ÉÉÉÉ-HH-NNTÓÓ:PP±ZZ:ZZ/…`); Meta CSV: új `sale_price` és `sale_price_effective_date` oszlop a végén; Pepita: `Prices/DiscountedPrice` a `VatPercent` után a teljes feedben, és a `Price` után a készletfeedben.
- **Nincs benne:** akció-előzmény, termékenkénti csoportos akció, feedenkénti eltérő akció, az akciós ár a Catalogban és az eladási felületeken (külön döntés), automatikus lejárat-értesítés.

## Kategória-fa a feedekben (F8d)

- **Forrás:** a Catalog kategóriái fát alkotnak (`parent_category_id`, legfeljebb 4 szint); a `ProductCategoryPaths` a termék kategóriájának teljes útvonalát adja gyökértől a levélig. A feed csak ezt olvassa, a szerződés szignatúrája nem változott.
- **Google:** `g:product_type` = `Gyökér > Ág > Levél` (a nevek tisztítva); kategória nélküli terméknél az elem elmarad. A `g:google_product_category` (Google saját taxonómiája) külön döntés, nincs benne.
- **Pepita:** a `Categories` egy blokkban, gyökértől a levélig sorolja a `Category` elemeket (az éles bővítmény mintájához hasonlóan több elem); a `pepita_missing_category` kizáró változatlan: kategória nélküli vagy archivált kategóriájú termék kimarad.
- **Meta CSV:** nem változott (nincs útvonal-oszlop).
- **Archivált szülő:** az útvonalban megmarad (a név érvényes); archivált levél-kategóriájú termék útvonala üres.

## Változatok a feedekben (F9, parkolva)

- **Állapot:** nincs megvalósítva. A Catalogban van változat-modell (`catalog_product_variants`: cikkszám, név, méret, szín, aktív; `ProductVariantCatalog`), de a változatnak nincs ára, vonalkódja és képe, az Inventory készlete pedig csak termék-szintű (Channels `design.md` 10. nyitott pont).
- **Előfeltételek (nem a ChannelsFeeds hatásköre):** (1) Catalog: változat-ár és -vonalkód, visszafelé kompatibilis új szerződéssel; (2) Inventory: változat-szintű készlet; (3) Pepita: hivatalos spec a változatokra (az éles bővítmény mintájában nincs `Variations` blokk).
- **Vázlat, ha az előfeltételek megvannak:** Google: a változat külön `item`, `g:item_group_id` = a szülő termék cikkszáma, `g:size` és `g:color` a változat méretéből és színéből; Meta CSV: külön sor `item_group_id` oszloppal; Pepita: külön `Product` változatonként `StructuredId`-val, amíg a spec mást nem mond. A szülő termék a változatos termékeknél nem kerül ki önálló tételként.
