# Channels: WooCommerce mérések (C2)

Ez a fájl a [`design.md`](design.md) 17. pontjának 1–8. kérdésére ad **mért** választ, a C2 szelet környezetében. A mérés alkalmazáskódot nem érint; a környezet és a mérőszkriptek az [`ops/woocommerce-sim/`](../../../ops/woocommerce-sim/README.md) alatt vannak, a válaszokból készült fixture-ök a `modules/ChannelsWooCommerce/tests/Fixtures/WooCommerceResponses/` alatt (a C4 átveszi őket).

## A mérés környezete

| Elem | Érték |
|---|---|
| WordPress | 7.2, `wordpress:7.2-php8.4-apache` (digest a `compose.yaml`-ban) |
| PHP | 8.4.28 |
| WooCommerce | **11.3.2** (a WordPress.org szerinti aktuális kiadás a mérés napján, 2026-12-13); fejléce: `Requires at least: 7.0`, `Requires PHP: 7.4` |
| Adatbázis | MariaDB 12.3.3 (a projekt rögzített verziója) |
| Hitelesítés elé | Caddy 2, helyi tanúsítványkiadóval (`tls internal`), HTTPS a gazdagépen: `https://localhost:18443` |
| Bolt beállítása | pénznem HUF (0 tizedes), az árak tartalmazzák az adót, 27%-os ÁFA, készletkezelés bekapcsolva, időzóna `Europe/Budapest` |
| Mintaadat | 3 egyszerű termék (egy készletkezelés nélküli, egy akciós), 1 változatos termék 2 változattal, 1 vevő, 1 rendelés |

Minden érték a 2026-12-13-i futásból való; a szkriptek (`ops/woocommerce-sim/measure/`) tiszta környezetből újrafuttathatók (`run-all.sh`), a nyers kérések és válaszok a gitignorált `output/raw/` mappába kerülnek. A mérés **kitalált** adaton fut; a fixture-ökben nincs kulcs, titok, valódi név vagy e-mail-cím (a bolt címe `shop.example.test`, a vevő `buyer@example.invalid`).

## 1. REST API, hitelesítés, jogosultsági szintek

- **Alap:** `GET /wp-json/wc/v3` (névtér `wc/v3`; a `wc/v1`, `wc/v2` is elérhető, de nem használjuk). A rendszerinformáció: `GET /wp-json/wc/v3/system_status` (`environment.version` = a WooCommerce, `wp_version`, `php_version`): a verzióellenőrzés (TD28) ebből és a `wp-json/` gyökérből olvasható.
- **Hitelesítés HTTPS-en:** HTTP Basic, a felhasználónév a fogyasztói kulcs (`ck_…`), a jelszó a fogyasztói titok (`cs_…`). A kulcs lekérdezési paraméterként (`consumer_key`, `consumer_secret`) is működik HTTPS-en. **HTTP-n (nem HTTPS) a Basic hitelesítés 401-et ad**: a bolt TLS nélkül nem fogad kulcsot.
- **Hibaalak:** `{"code": "woocommerce_rest_authentication_error", "message": "...", "data": {"status": 401}}`. Hitelesítés nélkül a lista 401, `woocommerce_rest_cannot_view`.
- **A kulcs jogosultsága** (a kulcs maga `read`, `write` vagy `read_write`):

  | Kulcs | Olvasás (GET termék, rendelés, beállítás) | Írás (POST/PUT) |
  |---|---|---|
  | `read` | 200 | **401** (`The API key provided does not have write permissions.`) |
  | `write` | **401** (`... does not have read permissions.`) | 200 (a `products/batch` üres kérésre 200) |
  | `read_write` | 200 | 200 |

  **A legszűkebb használható szint a `read_write`:** a készlet- és ár-íráshoz `write`, a rendelés-olvasáshoz és a beállítások olvasásához `read` kell, és a `write` kulcs nem olvas. A webhook létrehozása is `write`, a listázása `read`. A `read` + `write` kulcspár két külön kapcsolat-hitelesítő adat lenne; a terv egy kulcsot használ.
- **Rendszerszintű olvasás is a kulccsal megy:** `GET /settings/*`, `GET /system_status`, `GET /taxes` a `read` kulccsal 200.

## 2. Engedélyező végpont (B párosítási mód)

Mért folyamat (a bolt `simadmin` fiókjával bejelentkezve):

1. `GET {bolt}/wc-auth/v1/authorize?app_name=…&scope=read_write&user_id=…&return_url=…&callback_url=…`: bejelentkezés nélkül **302** a bolt `wc-auth/v1/login/` oldalára (a paraméterek megmaradnak); bejelentkezett kezelővel **200**, a jóváhagyó oldal.
2. A jóváhagyó oldal „Approve” hivatkozása: `…/wc-auth/v1/access_granted/?…&wc_auth_nonce=…` (nonce-szal védett, a bejelentkezett munkamenetre).
3. Jóváhagyás után a **bolt szervere** `POST`-ol a `callback_url`-re, `Content-Type: application/json;charset=UTF-8`, törzs: `{"key_id": <szám>, "user_id": "<a mi user_id-nk>", "consumer_key": "ck_…", "consumer_secret": "cs_…", "key_permissions": "read_write"}`. A böngésző a `return_url`-re kerül (`?success=1&user_id=…`).
4. Követelmények, mérve: a **`callback_url` csak `https://`** lehet (`Error: The callback_url needs to be over SSL.`, 401-es hibaoldal); ismeretlen `scope` elutasítva (`Error: Invalid scope admin.`); a `scope` értékei `read`, `write`, `read_write`.
5. (A bolt forrásából:) a hívás a bolt szerveréről indul (`wp_safe_remote_post`): a visszahívás címe a boltból elérhető, nyilvános, érvényes tanúsítványú HTTPS cím kell legyen; privát cím vagy önaláírt tanúsítvány a boltban elbukhat. A mérésben ezt a környezet kikapcsolja (`setup/sim-mu.php`).
6. (A bolt forrásából, nem a mérésből:) a hívásnak 200-at kell adnia; más válaszkódnál a bolt hibaoldalt mutat és **törli a létrehozott kulcsot**.
7. **A visszahívás nincs aláírva**: a törzs az egyetlen forrás. A mi oldalunkon a `user_id` mezőnek a párosítási kísérlet egyszer használatos, kitalálhatatlan azonosítójának kell lennie, és a visszahívás csak ennek ismeretében fogadható el.

## 3. Kötegelt termékfrissítés

- Végpont: `POST /wc/v3/products/batch` (`create`, `update`, `delete` tömbök), változatok: `POST /wc/v3/products/{id}/variations/batch`.
- **Kérésenkénti korlát: 100 tétel** (a három tömb együtt). 101 tételnél a teljes kérés elutasítva: **413**, `woocommerce_rest_request_entity_too_large`, `Unable to accept more than 100 items for this request.`, semmi nem fut le. 100 tétel 200. (A korlát a boltban szűrővel módosítható, ezért a csatlakozó konfigurálható alapértéke 100, ne feltételezzük a nagyobbat.)
- **Részleges siker:** a válasz 200, és a tömbönként **tételenként** hordozza az eredményt: a sikeres elem a teljes termék, a hibás elem `{"id": <id>, "error": {"code": "...", "message": "...", "data": {"status": 400}}}`. A sikeres tételek akkor is lefutnak, ha egy másik hibás (nincs tranzakció). Hibás azonosító: `woocommerce_rest_product_invalid_id` (400); foglalt cikkszám: `product_invalid_sku` (400, `data.unique_sku` javaslattal); a változat-köteg hibás azonosítója 404 (`woocommerce_rest_product_variation_invalid_id`).
- **Változatok kötegelése:** a változat saját végponton megy, a szülő termék azonosítójával; a változat saját `stock_quantity`, `regular_price`, `sku` mezőt hordoz. A változatos szülő készletét a bolt a változatokból számolja.
- A teljes válaszok mérete: egy termék ~3 KB; a kötegválasz tehát a kérés tételszámával nő, a küldő a válaszból csak az `id`, `error`, `stock_quantity`, `regular_price`, `date_modified_gmt` mezőket olvassa.

## 4. Webhook

- **Fejlécek egy kézbesítésen** (a `webhook_delivery_order_updated` fixture-ben): `X-WC-Webhook-Source` (a bolt címe), `X-WC-Webhook-Topic` (`order.updated`), `X-WC-Webhook-Resource` (`order`), `X-WC-Webhook-Event` (`updated`), `X-WC-Webhook-Signature`, `X-WC-Webhook-ID` (a webhook azonosítója a boltban), `X-WC-Webhook-Delivery-ID` (32 hexa karakter, **minden kézbesítésnél új**), `User-Agent: WooCommerce/<verzió> Hookshot (WordPress/<verzió>)`, `Content-Type: application/json`. A törzs ugyanaz a rendelés-JSON, mint a REST `GET /orders/{id}`.
- **Aláírás:** `X-WC-Webhook-Signature` = `base64(HMAC-SHA256(nyers törzs, webhook titka))`; mérve, bájtra egyezik az újraszámolt értékkel. **Csak a törzset fedi**: a fejléceket (téma, azonosító, kézbesítés-azonosító) nem. **Nincs időbélyeg és nincs nonce**: sem külön fejléc, sem az aláírásban. A visszajátszás a belépőn nem ismerhető fel (design 7.7: a védelem korlátozott, és ez most igazolt); a kézbesítés-azonosító aláíratlan, ezért az egyediség a törzs kivonatát is tartalmazza.
- **Létrehozás REST-en:** `POST /wc/v3/webhooks` (`name`, `topic`, `delivery_url`, `secret`); az érvényes témák a `{erőforrás}.{esemény}` alakúak (`order.created`, `order.updated`, `order.deleted`, …); érvénytelen téma 400 (`woocommerce_rest_shop_webhook_invalid_topic`). A válasz **nem tartalmazza a titkot**, és utólag sem olvasható: a `secret` csak írható. `PUT /webhooks/{id}` `{"secret": "..."}` a titkot cseréli; a csere után az **új** titokkal aláírt kézbesítés érkezik (mérve), átfedés nincs (a régi titok azonnal érvénytelen), tehát az átfedéses rotációt a mi oldalunk végzi (mindkét titokkal ellenőriz).
- **Titok nélkül** létrehozott webhookot a bolt **saját, olvashatatlan titokkal** írja alá (a mért aláírás egyik általunk ismert titokkal sem egyezik): a csatlakozó mindig megad titkot.
- **Ping:** a létrehozáskor a bolt egy **aláíratlan, `application/x-www-form-urlencoded`** `POST`-ot küld a `delivery_url`-re, törzse `webhook_id=<szám>`, az `X-WC-Webhook-*` fejlécek nélkül. A belépőnek ezt 200-zal kell fogadnia és eldobnia (nem 401-gyel; a ping hibája önmagában nem számít a hibaszámlálóba).
- **Letiltás:** minden sikertelen (nem 2xx) kézbesítés eggyel növeli a `failure_count`-ot (a boltban, REST-en nem olvasható); a mérésben a 6. sikertelen kézbesítés után a webhook még `active` (`failure_count` = 6), a **következő eseménynél `disabled`** lesz, és onnantól nem kézbesít. A `PUT /webhooks/{id}` `{"status": "active"}` kéréssel REST-en visszakapcsolható (a válasz `status` mezője olvasható), de a **számláló nem nullázódik** (a mérésben a visszakapcsolás után egyetlen újabb sikertelen kézbesítés újra letiltotta); az ellenőrző futás ezért a visszakapcsolás után próbahívással győződik meg a kézbesítésről, és tartósan hibás végpontnál nem kapcsolja vissza ismételten. Az újrapróbálás **nincs**: a sikertelen kézbesítést a bolt nem ismétli.
- **Kézbesítési napló REST-en nincs** (`GET /webhooks/{id}/deliveries` 404); a bolt a naplót a saját naplófájljába írja. A kézbesítés **aszinkron** (Action Scheduler; a mérésben a sor kézi futtatására várt, a késés élő boltban a forgalomtól és a WP-Crontól függ), ezért a webhook késhet, és a lekérdezéses egyeztetés (design 7.6) nem opcionális.
- A bolt a kézbesítést `wp_safe_remote_request`-tel küldi: **privát vagy belső célcímre nem küld** (`A valid URL was not provided.`), csak nyilvános, feloldható hosztra, a 80, 443 és 8080 portok egyikén. A webhook címe ezért a Vendolum nyilvános címe kell legyen.

## 5. Rendelés

- **Állapotok** (`GET /wc/v3/orders/statuses`, `reports/orders/totals`): `pending`, `processing`, `on-hold`, `completed`, `cancelled`, `refunded`, `failed`, `checkout-draft`.
- **Mikor csökken a készlet** (mérve, készletkezelt termék, REST-en vezérelt rendelés):

  | Esemény | Készlet (kiindulás 10, 3 db a rendelésen) |
  |---|---|
  | rendelés létrehozva `pending` | 10 (nem változik) |
  | `pending` → `processing` | **7** |
  | `processing` → `cancelled` | **10** (visszaáll) |
  | `cancelled` → `on-hold` | **7** |
  | `on-hold` → `completed` | 7 |
  | részleges visszatérítés, `restock_items: true`, 1 db | **8** |
  | rendelés közvetlenül `processing` állapotban létrehozva, 2 db | −2 |

  A csökkentést a sor `_reduced_stock` metaadata jelzi (`meta_data`). A `pending` állapot nem foglal, a `processing` és az `on-hold` igen; a visszaállítás a `cancelled` és a visszatérítés `restock_items` jelzőjével történik.
- **„Módosítva azóta” szűrés:** `GET /orders?modified_after=<idő>&orderby=modified&order=asc`. **Szigorúan nagyobb**, mint a megadott idő (az azonos másodpercű rendelés nem jön vissza: a kurzor − átfedés elve, design 7.6, kötelező). A paramétert a bolt **GMT-ként értelmezi akkor is, ha a `dates_are_gmt` nincs megadva** (mérve `Europe/Budapest` időzónájú boltban: a helyi idő szerinti érték a jövőbe esik, a GMT érték találatot ad); mindig a `date_modified_gmt` értékét küldjük, `dates_are_gmt=true` mellett. Az időt zóna-jelölés nélküli alakban küldjük (a `Z` utótaggal nem mértem).
- **A módosítási idő pontossága:** másodperc (`2026-12-13T05:55:34`, nincs törtmásodperc, a `date_modified` a bolt helyi, a `date_modified_gmt` GMT idő, **zóna-jelölés nélkül**). Ha a rendelés tartalma nem változik, a módosítási idő sem lép.
- **Erőforrás-revízió nincs:** a válasz nem ad `ETag`-et vagy `Last-Modified`-et (`Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private`), a rendelés `version` mezője a **WooCommerce verziója** (nem a rendelésé). Az `external_revision` üres marad, a verziókulcs a `content_hash`-re épül (design 8.2).
- **Pénz:** az összegek **karakterláncok** a pénznem tizedeshelyeivel (HUF: `"7620"`), kivéve a sor `price` mezőjét, amely szám. A rendelés-fejléc `prices_include_tax` jelzi, hogy a termékárak bruttók; ilyenkor a sorok `subtotal`/`total` mezői **nettók** (2 × 1270 Ft bruttó, 27% ÁFA: `subtotal` `"2000"`, `subtotal_tax` `"540"`), az összeg a `total` (bruttó, `"7620"`) és a `total_tax` (`"1620"`).
- **Adó soronkénti bontása:** minden `line_items`, `shipping_lines`, `fee_lines` elem `taxes` tömbje adósoronként (`id` = az adósor azonosítója a boltban, `total`, `subtotal`); az `tax_lines` elem fejlécei: `rate_code`, `rate_id`, `label`, `tax_total`, `shipping_tax_total`, `rate_percent`.
- **Szállítás és díjak:** `shipping_lines` (`method_title`, `method_id`, `total`, `total_tax`), `fee_lines` (`name`, `total`, `total_tax`), kedvezmény: `discount_total`, `coupon_lines`. A szállítás és a díj is **nettó** az adóval együtt megadva.
- **Egyéb:** a sor `sku` mezője a rendelésen is szerepel (a termékazonosító mellett); a vevő megjegyzése `customer_note`; a vevői e-mail és cím a `billing` és `shipping` objektumban; a `meta_data` a bolt belső mezőit (pl. `_shipping_email`) is kiadja.

## 6. Bolti beállítások

- `GET /wc/v3/settings/general/woocommerce_currency` → `value` (`"HUF"`); `.../tax/woocommerce_prices_include_tax` → `"yes"`/`"no"`; `.../products/woocommerce_manage_stock` → `"yes"`/`"no"` (a globális készletkezelés); a termékszintű kapcsoló a termék `manage_stock` mezője (a készletet csak akkor tárolja a bolt, ha ez `true`).
- A `GET /settings/general` a pénznem tizedeshelyeit is adja (`woocommerce_price_num_decimals`), az adókulcsok a `GET /taxes` alatt vannak (`rate`: `"27.0000"`, `country`, `name`, `class`).

## 7. Készlet

- A `stock_quantity` **egész szám**: a tizedes érték (`1.5`) 400-at kap (`rest_invalid_param`); a számként küldött karakterlánc (`"4"`) elfogadott és egészre vált; **negatív érték elfogadott** (`-3`, a státusz `outofstock`); a `null` a mennyiséget 0-ra állítja.
- **Készletkezelés nélküli terméken** a `stock_quantity` írása **csendben figyelmen kívül marad** (200, a mennyiség `null`, a termék `manage_stock: false`): a küldőnek a `manage_stock` értékét ellenőriznie kell, és a hamis sikert hibaként kell kezelnie.
- **Atomi csökkentés a REST-en nincs**: a `stock_quantity` abszolút érték. A küldő ezért abszolút állapotot küld (a design 7.4 „kívánt állapot” elve), és a bolt saját rendeléseinek készletcsökkentésével versenyez; a futás közbeni rendelés az egyeztetésben (7.9) derül ki.

## 8. Kulcs törlése, akciós ár, metaadat, cikkszám

- **API-kulcs törlése REST-en nem lehetséges**: a `wc/v3` útvonalai között nincs kulcs-erőforrás, és az engedélyező végpontnak nincs visszavonó párja. A kulcsot a bolt kezelője törli a `WooCommerce → Beállítások → Speciális → REST API` oldalon. A visszavonáskor a Vendolum csak a saját oldali titkot törli, és az üzenetben kéri a kezelőt, hogy a boltban is törölje a kulcsot.
- **Normál ár frissítése futó akció mellett:** a `regular_price` módosítása az akciós árat (`sale_price`) **megtartja**; a `price` az akciós ár marad (mérve: akció 3810, normál ár 5080 → 5500: `price` 3810, `regular_price` 5500, `on_sale: true`). Az akciós ár külön írható; ütemezett akciónál (`date_on_sale_from`/`_to` a jövőben) a `price` a normál ár, `on_sale: false`. Az árküldő tehát a `regular_price`-t írja, az akciót nem bántja.
- **Saját metaadat a terméken:** írható a `meta_data` tömbbel (`{"key": "_ft_publish_key", "value": "…"}`), és a termék válaszában visszaolvasható (a `_` előtagú kulcs is kiadva). **Szűrni rá a REST API nem enged**: a `meta_key` / `meta_value` paraméterek ismeretlenek, a lista **szűrés nélkül az összes terméket adja** (mérve: ismeretlen értékre is az összes termék jött vissza). A `publish_key` szerinti keresés tehát nem a metaadaton megy: lásd a következő pontot.
- **Cikkszám:** a bolt **kikényszeríti az egyediséget** terméken és változaton is (`product_invalid_sku`, 400, `data.unique_sku` = javasolt szabad érték, `data.resource_id` = a foglaló termék azonosítója); kötegben tételenként hibázik. A `GET /products?sku=<cikkszám>` pontos egyezésre szűr (nincs találat: `[]`); a változatot ez nem találja, ahhoz a `/variations` vagy a szülő termék szükséges.
- **Következmény a közzétételre (design 7.3.1):** a bizonytalan kimenet utáni keresés a **cikkszámon** megy (egyedi, szűrhető), és a találat metaadatát vetjük össze a `publish_key`-jel; a duplikált létrehozást a bolt a cikkszám-egyediséggel is megfogja, ezért a közzétételhez **nem üres cikkszám kötelező** marad.

## 9. Ami nincs megmérve

- Az élő tárhelyek és a biztonsági bővítmények korlátai (kérdés 9): rövid időtúllépések, REST-tiltás, WAF, csökkentett kérésméret; ezek csak élő boltokon derülnek ki.
- A WooCommerce **régebbi verziói**: a környezet a 11.3.2-t méri; a `SIM_WOOCOMMERCE_VERSION` változóval más kiadás is telepíthető, de a hozzá illő WordPress- és PHP-image-et a kezelőnek kell megadnia. A támogatott minimum (javaslat: 3.5, TD28) a hivatalos dokumentációból származik, **nem mért**.
- Más pénznem (tizedes hellyel), több adókulcs, kupon, több raktár vagy készletkezelő bővítmény, többnyelvű (WPML) bolt, nem `/wp-json/` alatti REST-útvonal (nem szép permalink), a REST API ki- és bekapcsolása.
- Nagy katalógus teljesítménye és a kérésenkénti időtúllépések.
- A tényleges webhook-kézbesítési késés éles forgalom mellett; a mérésben a sor manuális futtatásra várt.
- Valódi tulajdonosi tesztbolt (TD2): nincs megadva; ha lesz, a mérés azon megismételhető a titokkezelő úton átadott hozzáféréssel.
