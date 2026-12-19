# ChannelsAllegro – részletek

A `channels-allegro` modul az Allegro piactér csatlakozója a `channels` motor `ChannelConnector` felületére (M1). Kulcs: `allegro`. **Alapból kikapcsolt, éles bekapcsolása tiltott** a [`owner-decisions.md`](../Channels/owner-decisions.md) „C) Allegro éles-bekapcsolási kapuk” pontjának (TD49–TD54) lezárásáig. Az Allegro-hívások a hivatalos dokumentáció és az OpenAPI-leírás szerint készültek; **valódi hívás nem futott**, a fixture-ök a dokumentált alakból készültek.

## Flag

A `channels.allegro` flag (alapból KI, a Channels `module.json`-ban) a csatlakozó kapuja: kapcsolat létrehozása és minden munkamenet-megnyitás (`ConnectorSessions::open`) csak bekapcsolt flaggel megy, tehát a platform vészkapcsolója az Allegro-forgalmat bérlői beállítás nélkül is leállítja. A mechanizmus általános (`Channels\Contracts\RequiresFeature`), a többi csatlakozó nem érintett. A szinkron-szeletek flagjei (`channels.stock-sync`, `channels.price-sync`, `channels.orders`) ettől függetlenül szükségesek.

## Mit tud

| Művelet | Allegro | Megjegyzés |
|---|---|---|
| `verify` | `GET /me` | a bejelentkezési név, az alap-piactér (`allegro-pl`, `allegro-cz`, `allegro-sk`, `allegro-hu`) és az ebből származó pénznem (PLN, CZK, EUR, HUF); a `allegro-hu` az OpenAPI-leírás támogatott értéke, de sandboxban nincs kipróbálva |
| `listProducts` | `GET /sale/offers?publication.status=ACTIVE` | csak aktív ajánlatok; a `limit` legfeljebb 100, lapozás `offset`-tel; `external.id` az SKU |
| `pushStock` | `PUT /sale/offer-quantity-change-commands/{uuid}`, majd `GET …/{uuid}/tasks` | egy parancs egy értéket ír több ajánlatra, ezért az azonos mennyiségű tételek egy parancsba kerülnek (legfeljebb 100 ajánlat); a feladatok állapota (`SUCCESS`, `FAIL`, `NEW`) tételenkénti eredmény |
| `pushPrices` | `PUT /sale/offer-price-change-commands/{uuid}`, majd `GET …/tasks` | `FIXED_PRICE`, bruttó ár; az azonos árú tételek egy parancsba kerülnek; nettó alapú ár `invalid_price` |
| `fetchOrder` | `GET /order/checkout-forms/{id}` | a `revision` mező átkerül; 404 → nincs ilyen rendelés |
| `listOrdersModifiedSince` | `GET /order/checkout-forms?updatedAt.gte=…` | lapozás `offset`-tel (legfeljebb 10 000); az Allegro nem kínál rendelés-webhookot, ezért az `OrderPoller` kérdezi le. Az `/order/events` végpontot nem használjuk: a módosítási idő szerinti lista ugyanazt az inkrementális beolvasást adja teljes rendelésekkel, az események csak 60 napot őriznek és rendelésenként külön lekérdezést kérnének |
| termék közzététele, webhook | – | nincs (a `FieldGroup::Product` nincs a képességek között; `upsertProducts` minden tételt `product_publish_unsupported` kóddal visszautasít) |

## Hitelesítés és tokenfrissítés

- A hozzáférési token 12 órás, a frissítő token egyszer használatos, és minden frissítés újat ad ([Allegro: hitelesítés](https://developer.allegro.pl/tutorials/uwierzytelnianie-i-autoryzacja-zlq9e75GdIR)). A csatlakozó `RefreshesCredentials` felületet valósít meg; a `ConnectorSessions::open` a lejárat előtti 5 percben frissít (`channels` mag, [`details.md`](../Channels/details.md) „Általános tokenfrissítés”).
- A kapcsolat hitelesítő adata: `access_token`, `refresh_token`, `access_expires_at` (Unix-idő). Az alkalmazás Client ID-ja és titka **platformszintű** (`config/channels-allegro.php`, `ALLEGRO_CLIENT_ID`, `ALLEGRO_CLIENT_SECRET`), bérlőnként csak a tokenek tárolódnak, titkosítva.
- A frissítő hívás a magban rögzített időkereten belül marad (3 másodperc kapcsolódás, 10 másodperc összesen: `RefreshesCredentials`), mert a mag sorzár alatt hívja.
- A token-végpont az `allegro.pl` (sandbox: `allegro.pl.allegrosandbox.pl`), nem az API-gazda; Basic kliens-hitelesítés. A csatlakozó nem tárol bejelentkezési adatot (3.4 b).
- **A kezdeti tokenek megszerzése (OAuth-átirányítás, a 10 másodperces egyszeri kód cseréje) ebben a szeletben nincs megvalósítva**: következő szelet (M2). Addig a csatlakozó csak a fixture-ökkel tesztelt; a kapcsolat nem párosítható.
- Az API-hívás **csak** a konfigurált Allegro API-gazdára megy (`api.allegro.pl`, sandbox: `api.allegro.pl.allegrosandbox.pl`); minden más gazdánál `blocked_address`, kérés nélkül: a felhasználó által megadott alap-cím nem küldheti rá a tokent idegen szerverre. A `User-Agent` kötelező és a regisztrált alkalmazásnévvel egyezik (`ALLEGRO_USER_AGENT`); hiányában a hívás kérés nélkül `unavailable`.

## Rendelések

Az Allegro rendelése csak **bruttó** összeget ad, ÁFA-kulcsot nem. A leképezés a bruttó összeget nettónak veszi, az adót 0-nak, az ÁFA-kulcsot ismeretlennek (`null`): a motor minden Allegro-rendelésre `unknown_vat_rate` figyelmeztetést tesz, így jóváhagyni egyet sem lehet (TD54). A vevő adatai (`billing_*`, `shipping_*`) a WooCommerce-csatlakozó kulcsait követik. A `channels.orders` éles bekapcsolása a TD15 miatt úgyis tilos.

## Korlátok és ismert hiányok

- Nulla készlet nem küldhető (az Allegro `FIXED` értéke > 0): `zero_stock_unsupported` hibasor (TD53).
- Csak az aktív ajánlatok listázódnak (az `ENDED` ajánlat nem módosítható).
- A parancs aszinkron: ha a feladat az olvasáskor még `NEW`, a tétel `command_pending` kóddal újrapróbálható; az azonos érték újraküldése hatástalan.
- Kapacitás: a dokumentáció szerint 9000 kérés/perc Client ID-nként és felhasználónként tételkorlátok (250 000 mennyiségi és 150 000 ár-módosítás óránként); a korlát felett 429, a motor `Retry-After` szerint vár.
- Nem kipróbált: valódi Allegro-hívás (sandbox sem), a `allegro-hu` piactér, a mennyiség- és ár-parancs valódi válaszalakja (a fixture-ök a dokumentált alakból), a `GET /me` jogosultság-igénye, a feladat-lista lapozása 100 felett.

## Források (hivatalos, 2026-12-18-án olvasva)

- Alapok, gazdák, fejlécek, korlát: <https://developer.allegro.pl/about>
- Hitelesítés: <https://developer.allegro.pl/tutorials/uwierzytelnianie-i-autoryzacja-zlq9e75GdIR>
- Parancs-minta: <https://developer.allegro.pl/tutorials/wzorzec-command-RdoYnMve6FD>
- Rendelések: <https://developer.allegro.pl/tutorials/jak-obslugiwac-zamowienia-GRaj0qyvwtR>
- OpenAPI-leírás: <https://developer.allegro.pl/swagger.yaml> (a végpontok és a séma-alakok innen)
- Feltételek: <https://developer.allegro.pl/rules> (3.2, 3.3, 3.4, 3.9–3.11, 4.1, 4.2)

## Ajánlat-vázlat közzététele (F10)

- **Állapot:** `AllegroOfferPublisher` a `ChannelConnector::upsertProducts` Allegro-megvalósítása. **Alapból kikapcsolt**: a `config/channels-allegro.php` `offer_creation` kulcsa (`ALLEGRO_OFFER_CREATION`, alapból `false`) a platform kapcsolója; kikapcsolva a csatlakozó nem hirdeti a `Product` mezőcsoportot, és minden tétel `product_publish_unsupported` lesz. Bekapcsolva is csak a `channels.allegro` és a Channels közzétételi flagje mellett fut.
- **Csak vázlat:** minden ajánlat `publication.status = INACTIVE` állapotban jön létre; az élesítésre (`offer-publication-commands`) nincs kód. Az `OutboundProduct::draft = false` kérés `live_publish_not_allowed` hibasor, hívás nélkül. **Az éles közzététel tulajdonosi döntés (TD50, TD52 jogi jóváhagyása után).**
- **Azonosítás és idempotencia:** az ajánlat `external.id` mezője a termék cikkszáma (egyezik a készlet- és ár-szinkron összerendelésével). Létrehozás előtt `GET /sale/offers?external.id=<cikkszám>`: nincs találat → `POST /sale/product-offers`; egy `INACTIVE` találat (az elveszett válaszú létrehozás újrapróbálása is ide jut) → helyben frissítés `PATCH /sale/product-offers/{id}`, nem kettőződik; nem vázlat-állapotú találat → `sku_taken` (élő ajánlathoz nem nyúlunk); több találat → `sku_ambiguous`.
- **Amit az Allegro kötelezően kér, de a FountainTrade nem tárol:** kategória, szállítási díjszabás, hely, opcionálisan visszaküldési, jótállási és szavatossági szabály. Ez a kapcsolat opcionális `offer_template` titkából (JSON: `category_id`, `shipping_rates_id`, `location{country_code, city, post_code, province?}`, `return_policy_id?`, `implied_warranty_id?`, `warranty_id?`) jön; hiányában vagy hibás alakja esetén a tétel `offer_template_missing`, hívás nélkül. A `credentialFields` lista nem változott; a sablon beállításának felülete (és az OAuth-bekötés, M2) a következő szelet.
- **Leképezés:** cím (legfeljebb 75 karakter), `sellingMode` `BUY_NOW` bruttó ár, `stock.available` egész, leírás egy szövegszakaszban (HTML-tisztítva), kép (ha a kiadott URL érvényes), `external.id`, `productSet[].product` név, kategória és kép.
- **Nincs kipróbálva:** valódi Allegro-hívás (sem sandbox) nem futott; a kérés alakja a dokumentáció alapján készült, a `productSet` (katalógus-termék párosítás GTIN-nel, kötelező kategória-paraméterek) sandboxon igazolandó. Hamis-válaszos tesztek: `AllegroOfferPublishTest`.
- **Jogi korlát:** az ajánlat létrehozása a TD52 szerinti jogi jóváhagyáshoz kötött (a korábbi „ajánlatot nem hozunk létre” szabály helyébe a „csak vázlat, kikapcsolva, jóváhagyásig éles nem” lépett); az éles bekapcsolás tilalma (TD49–TD54) változatlan.
