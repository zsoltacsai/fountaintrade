# ChannelsShopify – részletek

A `channels-shopify` modul a Shopify csatlakozója a `channels` motor `ChannelConnector` felületére. Kulcs: `shopify`. **Alapból kikapcsolt** (`channels.shopify` flag, a Channels `module.json`-ban). Az Admin GraphQL API dokumentációja szerint készült; **valódi bolt (fejlesztői bolt, sandbox) ellen nem futott**, a tesztek hamis válaszokkal dolgoznak. A sandbox-validációhoz fejlesztői bolt és egyedi alkalmazás hozzáférési tokenje kell (a Tulajdonos adja át, titokként).

## Hitelesítés és célcím

- Egyedi alkalmazás (a bolt adminjában létrehozva) **Admin API hozzáférési tokenje** (`shpat_…`), a kapcsolat egyetlen titka: `access_token`; a fejléc `X-Shopify-Access-Token`. Az OAuth-os (nyilvános alkalmazás) belépés nincs benne.
- A kapcsolat alap-URL-je `https://<bolt>.myshopify.com`. A kliens **csak `*.myshopify.com` gazdára** küld (`^[a-z0-9][a-z0-9-]{0,60}\.myshopify\.com$`), minden más `blocked_address`, kérés nélkül; a token így idegen gazdára nem mehet ki. A kimenő hívás a Channels célcím-védelmén (`ConnectionAccess::http()`) megy.
- API-verzió: `config/channels-shopify.php` `api_version` (`SHOPIFY_API_VERSION`, alapból `2025-10`); a Shopify negyedéves verziói közül csak `ÉÉÉÉ-01|04|07|10` fogadható el. **A támogatott verziót élesítés előtt ellenőrizni kell** (a Shopify a verziókat kb. egy évig támogatja).

## Mit tud

| Művelet | GraphQL | Megjegyzés |
|---|---|---|
| `verify` | `shop { name url currencyCode taxesIncluded }` | `pricesIncludeTax` a `taxesIncluded`; a `platformVersion` az API-verzió |
| `listProducts` | `productVariants(first, after)` | **változatonként egy tétel** (`externalId` = változat-GID, `externalParentId` = termék-GID), ár a bolt pénznemében minor egységre, `inventoryQuantity` csak követett készletnél, `barcode`, a termék `fountaintrade.publish_key` metamezője a `publishKey`; a lapozó a Shopify kurzora |
| `pushStock` | `nodes(ids)` + `inventorySetQuantities` (`available`, `correction`, `ignoreCompareQuantity`) | tételenként: `invalid_external_id`, `invalid_quantity`, `remote_missing`, `stock_not_tracked`, a bolt `userErrors` kódja (index szerint); a hely a kapcsolat opcionális `location_id` titka, különben a bolt első aktív helye |
| `pushPrices` | `nodes(ids)` + `productVariantsBulkUpdate` (termékenként csoportosítva) | tételenként `invalid_external_id`, `invalid_price`, `remote_missing`, `userErrors` kód; az ár alapja `StoreDeclared` (a bolt `taxesIncluded` beállítása) |
| `upsertProducts` | cikkszám-keresés (`productVariants(query: sku)`) + `productSet` / `productUpdate` + `productVariantsBulkUpdate` + készlet | lásd lent |
| webhook, rendelés | – | `supportsWebhooks = false`; `fetchOrder` → `null`, `listOrdersModifiedSince` → üres lap (a rendelések a TD15 kapuig és a következő szeletig nincsenek) |

## Termék-közzététel (vázlat)

- **Csak vázlat, alapból:** az új termék `status = DRAFT`. Az `OutboundProduct::draft = false` kérés `live_publish_not_allowed` hibasor, hívás nélkül (mint az Allegro-csatlakozónál), amíg a platform külön, tulajdonosi jóváhagyáshoz kötött kapcsolója (`config/channels-shopify.php` `live_publish`, `SHOPIFY_LIVE_PUBLISH`, alapból `false`) nem engedi; bekapcsolva a kérés `ACTIVE` terméket hoz létre.
- **Idempotencia:** a közzétételi kulcs a termék `fountaintrade.publish_key` metamezője (`single_line_text_field`). Létrehozás előtt cikkszám-keresés (pontos egyezésre szűrve): nincs találat → `productSet` (egy termék, egy `Default Title` változat, követett készlet, kezdő mennyiség a helyen, kép ha érvényes); egy találat **a mi kulcsunkkal** → helyben frissítés (`productUpdate` cím és leírás, `productVariantsBulkUpdate` ár, készlet; a státuszhoz nem nyúl), nem kettőződik, az elveszett válaszú létrehozás újrapróbálása is ide jut; egy találat más kulccsal vagy kulcs nélkül → `sku_taken`; több → `sku_ambiguous`.
- A bolt `userErrors` kódja a tétel hibakódja (kisbetűsítve), a tétel `Rejected`.
- **Nincs benne:** több változat és opció (a termék egy változatos), kategória-/gyűjtemény-besorolás, címkék, gyártó, SEO, kép-feltöltés utáni állapot-ellenőrzés, az `externalId` alapú átnevezés (a cikkszám a kulcs), Shopify Markets árak, bulk-műveletek (`bulkOperationRunMutation`) nagy kötegekhez.

## Hibák

HTTP: 401 `unauthorized`, 402/403 `forbidden`, 404 `not_found`, 423 `unavailable`, 429 `rate_limited` (a `Retry-After` alapján), 5xx `unavailable`. GraphQL `errors`: `THROTTLED` → `rate_limited` (2 s), `ACCESS_DENIED` → `forbidden`, `SHOP_INACTIVE` / `INTERNAL_SERVER_ERROR` → `unavailable`, egyéb → `invalid_response`. A token és a bolt válaszának törzse nem kerül a kivételbe.

## Nyitott pontok (sandbox-validáció előtt)

- A `productSet` változat- és opció-alakja, a `ProductVariantsBulkInput` mezői és a `inventorySetQuantities` bemenete a dokumentáció szerint készült, a választott API-verzión fejlesztői boltban igazolandó.
- A Shopify GraphQL költség-korlátja (`extensions.cost`) még nincs figyelembe véve: a `THROTTLED` hiba újrapróbálásra viszi a tételt.
- Rendelések (TD15), webhookok (`orders/updated`, HMAC-SHA256) és az OAuth-os belépés külön szelet; a PrestaShop-csatlakozó külön szelet.
