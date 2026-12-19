# ChannelsPrestaShop – részletek

A `channels-prestashop` modul a PrestaShop csatlakozója a `channels` motor `ChannelConnector` felületére. Kulcs: `prestashop`. **Alapból kikapcsolt** (`channels.prestashop` flag, a Channels `module.json`-ban). A PrestaShop Webservice (`/api/`) dokumentációja szerint készült; **valódi bolt (fejlesztői bolt, sandbox) ellen nem futott**, a tesztek hamis válaszokkal dolgoznak. A sandbox-validációhoz fejlesztői bolt és webservice kulcs kell (a Tulajdonos adja át, titokként).

## Hitelesítés és célcím

- A bolt Webservice kulcsa (`api_key`) a kapcsolat egyetlen titka; HTTP Basic (a kulcs a felhasználónév, a jelszó üres). A kulcs jogosultságai a bolt adminjában állíthatók: olvasás a `configurations`, `currencies`, `products`, `stock_availables` erőforráson; írás a `products` és `stock_availables` erőforráson.
- A kapcsolat alap-URL-je a bolt címe; a kimenő hívás a Channels célcím-védelmén (`ConnectionAccess::http()`: rögzített IP, átirányítás nélkül) megy. Olvasás JSON-ban (`output_format=JSON`), írás XML-ben (a Webservice így fogadja biztosan).
- Az XML-t a csatlakozó hálózat- és entitás-betöltés nélkül olvassa (`LIBXML_NONET`).
- Támogatott verzió: 1.7 vagy újabb (a `PSWS-Version` válaszfejléc alapján; régebbi: `unsupported_version`).

## Mit tud

| Művelet | Webservice | Megjegyzés |
|---|---|---|
| `verify` | `configurations` (`PS_SHOP_NAME`, `PS_CURRENCY_DEFAULT`, `PS_LANG_DEFAULT`, `PS_HOME_CATEGORY`) + `currencies/{id}` | az árak **nettó** alapúak (`pricesIncludeTax = false`, `PriceBasis::Net`) |
| `listProducts` | `products` (`display`, `limit=offset,count`) + `stock_availables` | termékenként egy tétel (a kombinációk nincsenek benne); `externalId` = termék-azonosító, `sku` = `reference`, a `publishKey` a `supplier_reference`; a lapozó a számszerű eltolás |
| `pushStock` | `stock_availables` keresés + a sor teljes XML-je `quantity`-vel PUT | tételenként `invalid_external_id`, `invalid_quantity`, `remote_missing`, a bolt hibája `ps_error_<kód>` |
| `pushPrices` | a termék XML-je `price`-szal PUT | csak nettó (`Net`) alap fogadható, bruttó `invalid_price`; a csak-olvasható mezők (`manufacturer_name`, `quantity`, …) kimaradnak |
| `upsertProducts` | `products?filter[reference]` + `products?schema=blank` + POST/PUT | lásd lent |
| webhook, rendelés | – | a PrestaShopnak nincs saját webhookja; `fetchOrder` → `null`, `listOrdersModifiedSince` → üres lap (a TD15 kapuig és a következő szeletig) |

## Termék-közzététel (vázlat)

- **Csak vázlat, alapból:** az új termék `active = 0` (nem látszik a boltban). Az `OutboundProduct::draft = false` kérés `live_publish_not_allowed` hibasor, hívás nélkül (mint az Allegro- és Shopify-csatlakozónál), amíg a platform külön, tulajdonosi jóváhagyáshoz kötött kapcsolója (`config/channels-prestashop.php` `live_publish`, `PRESTASHOP_LIVE_PUBLISH`, alapból `false`) nem engedi; bekapcsolva a kérés `active = 1` terméket hoz létre.
- **Idempotencia:** a közzétételi kulcs a termék `supplier_reference` mezője (legfeljebb 64 karakter; a Channels UUID-ja belefér). Létrehozás előtt `reference` (cikkszám) szerinti pontos keresés: nincs találat → POST a `schema=blank` sablonból (név, `link_rewrite`, leírás a bolt alapnyelvén, ár, `reference`, `supplier_reference`, `active`, `state`, alapkategória és kategória-kapcsolat, kezdő készlet); egy találat **a mi kulcsunkkal** → helyben frissítés (név, leírás, ár, készlet; az `active` állapothoz nem nyúl), nem kettőződik; egy találat más kulccsal vagy kulcs nélkül → `sku_taken`; több → `sku_ambiguous`.
- Az alapkategória a bolt `PS_HOME_CATEGORY` beállítása, vagy a kapcsolat opcionális `category_id` titka. A cikkszám nem tartalmazhat `[ ] | , % ; < > = { } #` karaktert (a Webservice szűrője és a mezőellenőrzés miatt): `invalid_product`.
- **Nincs benne:** kép-feltöltés (`images/products` multipart), kombinációk (változatok), gyártó, kategória-leképezés, adócsoport (`id_tax_rules_group` alapértéken marad), több nyelv (minden nyelvi bejegyzés ugyanazt a szöveget kapja), és a `supplier_reference` ütközése a kereskedő saját használatával.

## Hibák

HTTP: 401 `unauthorized`, 403/405 `forbidden`, 404 `not_found`, 429 `rate_limited` (a `Retry-After` alapján), 5xx `unavailable`; olvasásnál egyéb 4xx `invalid_response`. Írásnál a 4xx válasz tételenkénti hibasor (`ps_error_<kód>`, a bolt XML-hibakódjából). A kulcs és a bolt válaszának törzse nem kerül a kivételbe.

## Nyitott pontok (sandbox-validáció előtt)

- A `schema=blank` sablon kötelező mezői, a csak-olvasható mezők listája, a `link_rewrite` és a kategória-kapcsolat elfogadása, a többnyelvű mezők kezelése és a `stock_availables` PUT teljes alakja verziónként eltérhet, fejlesztői boltban (1.7 és 8.x) igazolandó.
- A Webservice nem támogat tételes (köteg) írást: a nagy kötegek hívásszáma tételszámmal nő.
- Rendelések (TD15) és a kombinációk külön szeletek.
