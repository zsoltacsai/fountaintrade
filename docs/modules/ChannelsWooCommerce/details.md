# ChannelsWooCommerce modul – részletek

A rövid, kötelező rész: [`modules/ChannelsWooCommerce/AGENTS.md`](../../../modules/ChannelsWooCommerce/AGENTS.md). A terv: [`../Channels/design.md`](../Channels/design.md), a mérések: [`../Channels/woocommerce-measurements.md`](../Channels/woocommerce-measurements.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- **C4 (készül):** `WooCommerceConnector` (kulcs: `woocommerce`), `WooCommerceClient` (Laravel HTTP-kliens, HTTP Basic a `consumer_key` és `consumer_secret` értékkel, `wc/v3`), a szolgáltató a `ConnectorRegistry`-be regisztrál. Megvalósítva: `capabilities()`, `verify()`, `listProducts()`. A többi művelet (`pushStock`, `pushPrices`, `upsertProducts`, webhookok, rendelések) `InvalidChannelOperation` (`operation_not_available`) hibát ad; a C6, C7, C8, C9 és C12 szelet tölti ki.
- **`verify()`:** `GET system_status` (verzió, bolti cím), `GET settings/general/woocommerce_currency`, `GET settings/tax/woocommerce_prices_include_tax`. A támogatott minimum **3.5** (TD28 javaslata, jóváhagyásra vár; a `WooCommerceConnector::MINIMUM_VERSION` állandó). Alatta `unsupported_version`. A `StoreProfile` neve a bolt címének hosztja (a név mérve nincs).
- **`listProducts()`:** `GET products?per_page&page&orderby=id`; a kurzor `<oldal>:<tizedeshely>`, a bolt árszámú tizedeshelyét (`woocommerce_price_num_decimals`) az első oldalon olvassa. A változatos termékhez a változatok (`products/{id}/variations`, legfeljebb 20 oldal) a szülő után jönnek `externalParentId`-vel, ezért egy oldal a kért `limit`-nél több elemet is adhat. Az ár a `regular_price`.
- **Hibaleképezés:** 401 `unauthorized`, 403 `forbidden`, 404 `not_found`, 429 `rate_limited` (a `Retry-After` másodpercben, legfeljebb 24 óra), 5xx `unavailable`, egyéb nem 2xx (átirányítás is), nem JSON vagy 8 MiB-nál nagyobb törzs `invalid_response`; cURL 28 `timeout`, TLS-hibakódok `tls_error`, egyéb átviteli hiba `unavailable`; a célcímet a Channels `Connections` szolgáltatás oldja fel és védi (`blocked_address`), a motor csak a rögzített `OutboundTarget`-en át hív. A bolt hibaüzenete és a kivétel előzménye nem kerül tovább.
- Képességek: köteg 100, készlet egész, az aláírás nem tartalmaz időbélyeget és nonce-ot, nincs revízió, a termék metaadata írható, de nem kereshető; az ár alapja a bolt beállítása (`StoreDeclared`).

## Tesztek

- `WooCommerceConnectorContractTest`: a `Channels\Contracts\Testing\AbstractChannelReadContract` olvasó szerződéses készlet (képességek, `verify`, az összes hibaok a két olvasó műveletre, lapozás), memóriabeli hamis WooCommerce-bolttal (`Illuminate\Http\Client\Factory::fake`). A teljes, író és webhook műveleteket is lefedő `AbstractChannelConnectorContract` a C6–C9 szelettel kerül ide.
- `WooCommerceConnectorTest`: a C2 mért válaszaival (verziók, 401, termék, beállítások), átirányítás, óriás törzs, `Retry-After`, szivárgásmentesség, blokkolt cím.
- Valódi boltra nincs kipróbálva; a párosítás a `ops/woocommerce-sim` boltjával kézzel még nem történt meg.
