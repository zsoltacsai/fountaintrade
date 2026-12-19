# Channels modulcsalád – részletek

A modulok (`channels`, `channels-woocommerce`, `ai`) még nem léteznek; ez a fájl a többi modul `details.md` szerkezetét követi, és a megvalósítás szeleteivel töltődik fel. A teljes terv: [`design.md`](design.md); a szeletek: [`slices.md`](slices.md); a tulajdonosi döntések: [`owner-decisions.md`](owner-decisions.md). A napló: [`handoff/`](handoff/) (PR-onként külön fájl, szabály: [`docs/handoff/README.md`](../../handoff/README.md)). A modulok `AGENTS.md`-je a modulvázzal (C1a, C4, C21) készül; az `ai` modul váza után annak részletei a `docs/modules/Ai/details.md`-be kerülnek.

## Jelenlegi állapot (terv, 2026-12-12)

- **Csak terv; kód, migráció, modulmappa nincs.** A forrás a terv ([`fountaintrade-plan.md`](../../fountaintrade-plan.md)) 12. pontja, a 16. pont „9. Channels mag, Webshop réteg, WooCommerce, AI” sora és a „Vendolum Store Connector Pairing Design” szál (2026-12-06/07) eredménye.
- A tervezett tartalom: WooCommerce webshop-csatorna (párosítás, termék-összerendelés, készlet és ár kiküldése kívánt állapot alapján, rendelések átvétele újraolvasással és jóváhagyással, szinkron-monitor) és AI-csatorna (eszköz-réteg, MCP-belépő, beépített asszisztens, jóváhagyásos műveletek, költségkeret). Részletek: [`design.md`](design.md) 4–10. pont.
- **C7 (készül):** ár-szinkron: `price` tételek a `channels_outbound_items` táblában, `MarkPriceForOutbound`, `OutboundPriceCalculator`, kapcsolatonkénti `price_sync` és `price_source` beállítás, pénznem-kapu (`currency_mismatch`), WooCommerce `pushPrices()`. Részletek: a C7 átadási bejegyzés.
- **C8 (készül):** webhook-fogadó (`POST /api/channels/v1/hooks/{webhookKey}`, állapotmentes, 1 MB, korlátozók IP-re és kulcsra), `channels_inbound_events` napló (törzs nélkül, egyedi: kapcsolat + kézbesítés-azonosító + törzs-kivonat), `ProcessInboundEvent` (naplóz, `ignored`-re zár, rendelésenként 10 másodpercenként legfeljebb egy újraolvasás-jelzés: `reread_at`; a tényleges újraolvasás a C9), webhook-regisztráció az aktiváláskor és eltávolítás visszavonáskor, kézi titokrotáció 24 órás átfedéssel (új kulcs és új titok, a régi kulcs és titok 24 óráig él, óránként takarít a `ft:channels:webhooks:prune`), `ft:channels:doctor`. A rotáció a kulcsot is cseréli, mert az URL a kulcsból épül és csak a kivonata tárolt. Az időablak és a nonce-védelem a közös magban van (`ConnectorCapabilities::signatureHasTimestamp|Nonce`, `InboundNotice::signedAt|nonce`); a WooCommerce egyiket sem adja (C2).
- **C9 (készül):** rendelés-átvétel: `channels_orders` és `channels_order_lines`, `OrderIngest` (újraolvasás, állapotszűrés, verziózás a design 8.2 szerint, figyelmet kérő okok), `PollOrders` (kapcsolatonként `poll_minutes`, alapból 5 perc, 5 perces átfedés, a kurzor a `channels_sync_cursors` `orders` sorában, csak teljes lap után lép), átvételi plafon (`channels.orders_per_hour`, alapból 2000), `OrderDeductions` a `received` rendelések mennyiségével, `ChannelOrderDirectory` (lista és részletező), `channels.orders` megőrzési szabály (a TD15 nyitott), vevőadat-export és -törlés. A lista és részletező felülete (Vue) a C11-gyel érkezik.
- **C6 (készül):** `channels_outbound_items`, a `StockChanged` jelölő figyelő, `OutboundQuantity`, `OutboundDispatcher` és a `DispatchOutbound` feladat, `OutboundControl` (beállítások, élesítés, eltéréslista), `ft:channels:dispatch|pause|resume`, WooCommerce `pushStock()`. A nyitott rendelések levonásának kapcsolódási pontja az `OpenOrderDeductions` (a C9 köti be). Részletek és döntések: a C6 átadási bejegyzés.
- **C5 (készül):** `channels_product_links` (a C12 közzétételi oszlopaival együtt), `channels_sync_runs`, `channels_sync_cursors`, az ideiglenes `channels_link_candidates`; a varázsló oldalanként egy `channels` sori feladat, a kurzor a futáson van; a találatok a jóváhagyásig élnek. Részletek és döntések: a C5 átadási bejegyzés.
- **C4 (készül):** az `AbstractChannelConnectorContract` és a `StoreScenario` a `modules/Channels/src/Contracts/Testing` alá költözött (a phpat szabály miatt: a motor-modul a másik modul teszt-névterét nem használhatja, a `Contracts` alatti kód igen), és kettévált: `AbstractChannelReadContract` (képességek, `verify`, hibaokok, lapozás) és az erre épülő teljes készlet (írás, webhook, rendelés). A WooCommerce-motor az olvasó készletet örökli; a teljes készletre a C6–C9 szelettel tér át. A `Contracts\OutboundTarget(s)` a C3 QA-javításából való (a célcím-védelem felülete, SZ10); a motor csak a `ConnectionAccess::http()`-t használja. A fixture-ök a `modules/ChannelsWooCommerce/tests/Fixtures/WooCommerceResponses` alá költöztek.
- **C1b (készül):** tesztoldali `FakeConnector` és az absztrakt `AbstractChannelConnectorContract` (`modules/Channels/tests/Support`, a `*Test.php` nevet kerüli, hogy a PHPUnit ne gyűjtse be absztraktként); egy motor-modul tesztje örökli, az egyetlen kötelező pont a `makeConnector(StoreScenario)`. Alkalmazáskód nem változott.
- **C1a (készül):** `modules/Channels` váz: `module.json` (`requires` core, catalog, inventory; a hét `channels.*` flag), `Contracts` (`ChannelConnector`, `ConnectorRegistry`, `ConnectorCapabilities`, `ConnectionAccess`, `PushResult`, `ConnectorFailure`, a DTO-k), `InMemoryConnectorRegistry`. Jogosultság, útvonal, tábla, fordítás még nincs. A `ConnectorFailureReason` a tervezett kilenc oka mellé tizediknek `unsupported_version`-t kapott (a bolt platformverziója a támogatott minimum alatt van; a TD28 döntés szerint a felület frissítést javasol).
- **C3 (készül):** kapcsolat-tábla és -modell, `Connections` szolgáltatás (állapotgép), kézi párosítás a csatlakozó `credentialFields` mezőivel, titkosított tárolás, `SafeOutboundUrl`, kapcsolatszám-korlát (`channels` kulcs), audit, purger, `ConnectionDirectory`, három oldal. A `channels_pairings` tábla létrejött, de használaton kívül (C14). Az éles mód és a plusz csatorna kiegészítő nem része.
- **C0 (kész, #219):** Inventory `ChannelSale`/`ChannelReturn` ok és `StockLevelReader`, Core csomag-felvétel (`channels`: Üzlet, Prémium, Barát). A kapcsolatszám-korlát kulcsa a C3-ban készül (a TD5 a Billing D29 szerint elfogadva).
- A megvalósítás szeletei: C0, C1a–C1c, C2…C15 (webshop) és C20…C28 (AI), [`slices.md`](slices.md). A C0, C1a–C1c és a C2 (mérés) kész; a többi nem indult el.
- Ami a tárban már létezik és a terv épít rá (ellenőrzött, [`design.md`](design.md) 3. pont): a `channels-woocommerce` modulnév és a `channels-woocommerce.sync` csomag-funkció a Core `PlanSeeder`-ben, az `ai` kiegészítő és az `ai_monthly_budget_cents` korlát, a `channels` és az `ai` sor (`QueueName`, `TenantFairness`).

## Elfogadási feltételek

Minta tizennégy feltétellel: [`design.md`](design.md) 12.4 pont. A szeletenkénti feltételek: [`slices.md`](slices.md). A teljes tábla szeletenként ide kerül (Adott / Amikor / Akkor, [`definition-of-done.md`](../../definition-of-done.md) 4. pont).

## Nyilvános szerződések (tervezett)

`Channels\Contracts`: `ConnectorRegistry`, `ChannelConnector`, `ConnectorCapabilities`, `ConnectionAccess`, `PushResult`, `ConnectorFailure`, a közös DTO-k (`OutboundStock`, `OutboundPrice`, `OutboundProduct`, `RemoteProduct`, `RemoteOrder`, `StoreProfile`, `InboundNotice`), `ConnectionDirectory`, `ChannelOrderDirectory`, `ChannelOrderReportSource`, `InvalidChannelOperation`: [`design.md`](design.md) 4.3 és 11. pont. Egyik sem létezik még.

## Szerződés-igények (tervezett, Architekt)

SZ1–SZ14 ([`design.md`](design.md) 4.5 pont): a `channels` modul a csomagokban; az Inventory `ChannelSale` és `ChannelReturn` mozgás-oka és több termék készletszintjét adó olvasó szerződése; a Customers író szerződése; az Invoicing piszkozat-szerződése; a Reports megjelenítése; a Catalog képkiadása; közös token-kód és kimenő célcím-védelem; az audit eredet-jelölése; az AI eszközeinek hiányzó szerződései; a Manufacturing `AssemblableQuantity`; az al-adatfeldolgozók listája. A modulok `AGENTS.md`-jébe a modulvázzal kerülnek át.

## Kiadott események (tervezett)

`ConnectionChanged`, `ProductLinkChanged`, `ChannelOrderReceived`, `ChannelOrderApproved`, `ChannelOrderRejected`, `ChannelOrderCancelled`, `SyncItemFailed`: [`design.md`](design.md) 4.4 pont.

## Figyelt események (tervezett)

`Inventory\Events\StockChanged`; `Catalog\Events\ProductPriceChanged`, `ProductUpdated`, `ProductArchived`, `ProductRestored`, `ProductDeleted`. A figyelők csak megjelölik a kimenő tételt, hívást nem indítanak ([`design.md`](design.md) 4.4, 7.2, 7.3 pont). A saját eseményeit a `RecordChannelsAudit` naplózza (9.4 pont).

## Beállításkulcsok (tervezett)

Kapcsolatonként a `channels_connections.settings` mezőben: forrás-telephelyek és teljesítő telephely, biztonsági tartalék (darab vagy százalék), összevonási késleltetés, kapcsolatonkénti sebességkorlát, mezőnkénti igazságforrás, importálandó bolti állapotok, lekérdezési időköz ([`design.md`](design.md) 5., 7. pont; az alapértékek: [`owner-decisions.md`](owner-decisions.md) TD9–TD11). Bérlőszintű beállítás nincs tervezve.

## Feature flagek (tervezett, mind alapból kikapcsolva)

| Flag | Cél | Szelet |
|---|---|---|
| `channels.connections` | kapcsolat, párosítás, összerendelés, monitor | C3–C5 |
| `channels.stock-sync` | készlet kiküldése | C6 |
| `channels.price-sync` | ár kiküldése | C7 |
| `channels.orders` | webhook, lekérdezés, rendelés-tár, jóváhagyás | C8–C10 |
| `channels.product-publish` | termék közzététele a boltban | C12 |
| `channels.order-documents` | vevő-összekötés és számlapiszkozat (megvalósítva, C13) | C13 |
| `channels.plugin-pairing` | saját csatlakozó-bővítmény párosítása | C15 |
| `channels.prestashop` | a PrestaShop csatlakozó (`channels-prestashop`): kapcsolat létrehozása és minden munkamenet ehhez a flaghez is kötött (`Contracts\RequiresFeature`) | F11b |
| `channels.shopify` | a Shopify csatlakozó (`channels-shopify`): kapcsolat létrehozása és minden munkamenet ehhez a flaghez is kötött (`Contracts\RequiresFeature`) | F11 |
| `channels.feeds` | a `channels-feeds` kimenő termékfeedje (titkos URL-en kiszolgálva, profilkezelés) | Feed |
| `channels.allegro` | az Allegro csatlakozó (`channels-allegro`): kapcsolat létrehozása és minden munkamenet ehhez a flaghez is kötött (`Contracts\RequiresFeature`; a platform vészkapcsolója) | M1 |
| `ai.tools` | eszköz-réteg | C21 |
| `ai.mcp-server` | MCP-belépő és tokenek | C23 |
| `ai.actions` | műveletjavaslat és jóváhagyás | C24 |
| `ai.assistant` | beépített asszisztens | C25–C28 |

## Táblák (tervezett)

Előtag: `channels_`. `channels_connections`, `_connection_locations`, `_pairings`, `_product_links`, `_outbound_items`, `_sync_runs`, `_sync_cursors`, `_inbound_events`, `_orders`, `_order_lines`; oszlopok, kulcsok és indexek: [`design.md`](design.md) 5. pont. A `channels-woocommerce` modulnak nincs táblája. Az `ai` modul táblái (`ai_access_tokens`, `ai_tool_calls`, `ai_action_proposals`, `ai_conversations`, `ai_messages`, `ai_usage_entries`, `ai_budget_reservations`): [`design.md`](design.md) 10.8 pont.

Titkosított (`APP_KEY`-függő) mezők, amelyeket a megvalósításkor a [`app-key-rotation.md`](../../app-key-rotation.md) táblájába fel kell venni: `channels_connections.credentials`, `.webhook_secrets`; `channels_orders.buyer`, `.buyer_note`; `ai_action_proposals.arguments`; `ai_messages` tartalma (ha tároljuk).

## Jogosultságok (javaslat)

`channels.connections.view` / `.manage`, `channels.settings.manage`, `channels.links.manage`, `channels.sync.view` / `.manage`, `channels.orders.view` / `.approve`; `ai.assistant.use`, `ai.tokens.manage`, `ai.actions.approve`, `ai.usage.view`, `ai.settings.manage`. A szerepkör-mátrix: [`design.md`](design.md) 9.1 és 10.9 pont. A [`permissions.md`](../../permissions.md) `## channels` és `## ai` szakasza a modulvázzal készül, mert az a fájl a jogosultsági teszt forrása.

## Döntések

- A terv 12. pontjának döntései érvényesek (motoronként külön modul, közös Webshop réteg; mezőnkénti igazságforrás; készlet eseményből, abszolút értékkel és biztonsági tartalékkal; rendelések jóváhagyással, idempotensen; webshop az Üzlet csomagtól). A terv 25. pontja szerint az AI modul a 2.1-be tartozik.
- **Nyitott tulajdonosi döntések: TD1–TD28**, javaslattal és indoklással: [`owner-decisions.md`](owner-decisions.md). Ügynök nem dönti el őket; a pénzügyi, jogi és adatvédelmi kérdésekben a terv csak a műszaki oldalt írja le.

## Nyitott feladatok

- A [`design.md`](design.md) 17. pontjának ellenőrizendő tételei (WooCommerce: a C2 mérése; a tár: a megvalósító szeletek; AI: a C23 és a C28 első lépése).
- A flagek törlésének tervezett kiadása akkor kerül ide, amikor egy funkció minden bérlőn él (`ft-feature-flags`).

## Vevő-összekötés és számlapiszkozat (C13)

- `Services\OrderDocuments` (`channels.order-documents` flag, `channels.orders.documents` jog, a `channels` csomag-jogosultság és a `channels.orders` flag a `ChannelsGate`-en át): `linkCustomer(orderId)` és `createInvoiceDraft(orderId)`; csak **jóváhagyott** rendelésre (`order_not_documentable`), a rendelés sorának zárolásával, tenant- és kapcsolat-szűréssel (idegen rendelés `order_not_found`). A csatorna nem állít ki számlát: a piszkozat kiállítása a meglévő Invoicing kapukon megy.
- **Vevő:** a számlázási adatokból (`billing_*`) a `Customers\Contracts\CustomerResolver` (SZ5) keres vagy hoz létre vevőt `channels` forrásjelöléssel (`source_reference = order:<id>`); a találat a rendelés `customer_id` oszlopára kerül, ismételt hívás ugyanazt adja; azonos e-mail-címmel másik rendelés ugyanahhoz a vevőhöz köt. Hiányzó név vagy ország `buyer_incomplete`, a vevőtörzs elutasítása `customer_rejected`.
- **Számlapiszkozat:** az `Invoicing\Contracts\ExternalDraftInvoices` (SZ6) `channels` forrással és `order-<id>` hivatkozással; előbb `find`, így a rendelés elvesztett mutatója esetén a meglévő piszkozatot veszi át, második nem készül; a rendelés `invoice_id` oszlopa a mutató. Sorok: a rendelés termék- és díjsorai (a nullás mennyiségűek kimaradnak), az egységár a sor nettójának pontos hányadosa, különben mennyiség 1 és a mennyiség a megnevezésben; a szállítás külön sor (a rendelés nettó és ÁFA összegéből képzett kulccsal). Az elvárt összegek (`net`, `vat`, `gross`) a rendelés összegei: eltérésnél `draft_totals_mismatch`, piszkozat nélkül. Ismeretlen vagy nulla ÁFA-kulcs, 2-nél több tizedesjegyű pénznem vagy érvénytelen bemenet `draft_rejected`; az Invoicing flagje vagy csomagja hiányában `invoicing_unavailable`. A nulla kulcsú sorok (ÁFA-kód kell) még nem támogatottak.
- **HTTP:** `POST /app/channels/orders/{order}/customer` és `.../invoice-draft` (`feature:channels.order-documents`), JSON-t adnak (`order_id`, `customer_id`, `invoice_id`, `created`); a rendelés részletezője a két azonosítót mutatja. Vue-felület nincs (a rendelés-oldalak egyelőre JSON-ok).
- **E-mail-kivonat:** `channels_orders.buyer_email_hash` (HMAC-SHA256, kulcsa az `APP_KEY`-ből és a bérlő azonosítójából képzett, kisbetűsített, vágott `billing_email`/`shipping_email`); az érintetti export (`ChannelOrderPersonalDataSource`, `customer` alany) a vevő azonosítója vagy a vevő e-mail-címének kivonata szerint találja a rendeléseket. Az `APP_KEY` forgatása után a kivonatot újra kell számolni: `ft:channels:rehash-buyer-emails` (a C13 előtt átvett rendelések kitöltésére is). A lejárati anonimizálás és a bérlői törlés a kivonatot és a `customer_id`-t is nullázza; az `invoice_id` marad (a számla megőrzött bizonylat).
- Bővítő migráció: `2027_01_01_130000_add_channels_order_document_columns` (`buyer_email_hash`, `customer_id`, `invoice_id`, indexek; üres `down()`).

## Preflight és platformszintű állapot (C14a)

- `Contracts\ChannelHealth::report(): ChannelHealthReport`: a teljes platform (minden bérlő) visszavont kapcsolatok nélküli állapota: darabszám állapot szerint, `live` és `shadow` mód szerint, és hány kapcsolat `degraded` hosszabb ideje, mint a `channels.degraded_alert_after_hours` (alapból 24). Titkot és bérlői adatot nem ad; a megvalósítás (`Services\EloquentChannelHealth`) a bérlő-szűrő nélkül, csak összesít.
- `App\Preflight\Sections\ChannelsSection` (az `ft:preflight` része): `channels-connections` (tájékoztató, `OK`: kapcsolatok száma, éles és árnyék mód), `channels-auth` (`WARN`, ha van `auth_failed` kapcsolat), `channels-degraded` (`WARN`, ha van 24 óránál régebben `degraded` kapcsolat). `--strict` mellett a figyelmeztetés hibának számít. Üres platformon minden `OK`.
- A C14 többi része (terhelési teszt a hamis bolttal, B párosítási mód, admin csatorna-állapot, `docs/pilot/onboarding.md`, az árnyék-hét előkészítése) külön szeletekben jön.

## Termékkép a közzétételkor (C12, SZ8)

- A `ProductPublisher` a **létrehozáskor** (üres `external_id`) és csak ha a `ProductData::$hasImage` igaz, a Catalog `ProductImageSource::temporaryUrl(termék, Original)` címét kéri, és `Contracts\OutboundImage`-ként (cím, lejárat, verzió, MIME) az `OutboundProduct::$image` mezőbe teszi. A cím a futás idejére készül, **nem tárolódik** (sem a kapcsolaton, sem sorosított feladatban, sem eseményben); az `OutboundImage::__debugInfo` kitakarja. Újrapróbálásnál új cím készül.
- **Későbbi frissítésnél kép nem megy ki** (a kép igazságforrása alapból a bolt, design 7.3); a képcsere nem jelöli meg a terméket.
- **A kép hibája soha nem akasztja meg a közzétételt:** a hiányzó kép, a hiányzó fájl és **bármilyen kivétel** (`Throwable`: `CatalogUnavailable`, a szolgáltatás feloldásának hibája, futásidejű vagy típushiba) a termék kép nélküli létrehozásához vezet. A `ProductImageSource`-t a kiadó csak a kéréskor, lustán oldja fel (a konténerből), így a Catalog hiánya a kiadó példányosítását sem töri. A kihagyás `channels.publish.image_skipped` figyelmeztetést ír (kapcsolat, termék, a kivétel osztálya), a kivétel üzenete és a cím **nem** kerül a naplóba.
- **Nincs kimenő Vendolum-hívás a képért:** a boltnak csak a cím megy, a képet a bolt tölti le (SSRF-felület a Vendolum oldalán nincs); a letöltés méret- és időtúllépés-korlátja a bolt dolga, a Vendolum csak a lejáratot (alapból 300 s) és a bolt hibakódját (`image_rejected`) ismeri, ezért ennek külön ága és tesztje nincs.
- **Elveszett válasz után nincs második kép:** a WooCommerce-csatlakozó létrehozás előtt cikkszám szerint keres; ha a mi kulcsunkkal jelölt termék már megvan, átveszi, és létrehozó kérés (így kép) nem megy ki újra.
- WooCommerce (`channels-woocommerce`): a létrehozó sorba `images: [{src: <cím>}]` kerül, ha a cím még nem járt le; a bolt maga tölti le a képet, ezért az `APP_URL`-nek nyilvánosan elérhetőnek kell lennie. A bolt képletöltési hibája (`…image…` hibakód) tételenként `rejected` / `image_rejected` (a közzététel `conflict` állapotba kerül, a cím és a válasz törzse nélkül); a `ProductPublisher` ezt a konfliktuskódok közé veszi.
- A feltöltéses (`open`) út nincs használatban, a kategória-útvonal (`ProductCategoryPaths`) bekötése külön szelet.

## Engedélyező hivatkozás: B párosítási mód (C14d)

A C2 mérése ([`woocommerce-measurements.md`](woocommerce-measurements.md) 2. pont) szerint a WooCommerce beépített engedélyező végpontja (`/wc-auth/v1/authorize`) használható: a bolt szervere aláíratlan JSON `POST`-ot küld a `callback_url`-re (csak `https://`), a törzs a `user_id`-t (a mi kódunk), a `consumer_key`-t, a `consumer_secret`-et és a `key_permissions`-t adja; a hívásnak 200-at kell adnia, különben a bolt törli a kulcsot. Ezért megvalósítható, a következő módon:

- **Kiadás:** `POST /app/channels/connections/{id}/pairing-link` (`channels.connections` flag, `channels.connections.manage`, jelszó-megerősítés, `Cache-Control: no-store`). A `Services\PairingLinks::issue` 32 bájtos, base64url kódot készít (43 karakter), a `channels_pairings` táblába csak a HMAC-SHA256 kivonata kerül (`APP_KEY`-hez kötve, `method = authorize`), 10 perces lejárattal; az újabb kiadás a korábbi élő kódot érvényteleníti. A válasz az `authorize_url` (a bolt `…/wc-auth/v1/authorize?app_name=Vendolum&scope=read_write&user_id=<kód>&return_url=…&callback_url=…`) és a lejárat; a nyers kód csak ebben a címben létezik. A `callback_url` az `APP_URL` alapján készül, és csak `https://` lehet (`callback_not_https`, 422); a bolt címe a `SafeOutboundUrl` ellenőrzésén megy át.
- **Visszahívás:** `POST /api/channels/v1/pairing/authorize-callback` (állapotmentes, nincs `web` csoport, IP-nként 5 kérés percenként, legfeljebb 4 KiB törzs). A `PairingLinks::redeem` a kód kivonata alapján megtalálja a sort, a bérlői kontextust a sorból állítja be, ellenőrzi a flaget és a `channels` jogosultságot (felhasználó nélküli, rendszer-kontextus: nincs jogosultság-ellenőrzés), a csatlakozó (`AuthorizeLinkConnector`) ellenőrzi a törzset (WooCommerce: `ck_`/`cs_` előtag, `read_write`), majd egyetlen feltételes `UPDATE … WHERE consumed_at IS NULL AND expires_at > now AND failed_attempts < 5` igényli a kódot **és ugyanabban a tranzakcióban** eltárolja a kulcsot (`Connections::pairFromAuthorization`, a `pair` közös részével). Hibás törzs nem használja el a kódot, de a hibaszámlálót növeli (5 után a kód halott).
- **Egyforma válasz:** ismeretlen, hibás formájú, lejárt, felhasznált, más bérlőé vagy kikapcsolt flagű kód: ugyanaz a 404 és törzs (a bolt a nem-200 válaszra törli a létrehozott kulcsot). A válasz sikernél sem ismétli a titkokat.
- **A párosítás után** a kapcsolat `paired` állapotú (`last_verified_at` üres); az `active` állapothoz továbbra is a sikeres ellenőrzés és a tulajdonosi megerősítés kell (6.3). A bolt a böngészőt a `return_url`-re viszi `?success=1&user_id=<kód>` paraméterrel: a kód ekkor már felhasznált.
- **Nincs benne:** kezelőfelület (gomb a kapcsolat oldalán); az API kész, a felület külön szelet. A párhuzamos beváltás bizonyítéka a feltételes `UPDATE` (egy érintett sor); a tesztkörnyezet egyetlen adatbázis-kapcsolaton fut, így valódi egyidejűséget nem bizonyít (mint a C13-nál).

## Általános tokenfrissítés (M1, magrész)

- **Szerződés:** `Contracts\RefreshesCredentials` (`credentialsExpireAt`, `refreshCredentials`), amelyet az OAuth-alapú csatlakozó a `ChannelConnector` mellett valósít meg; a WooCommerce és a `FakeConnector`-os eddigi csatlakozók változatlanok (lejárat nélküli kulcsok soha nem frissülnek).
- **Belépési pont:** `ConnectorSessions::open` hívja a `CredentialRefresher::refreshIfDue`-t; a lejárat előtti 300 másodperces ablakban (`MARGIN_SECONDS`) a frissítés a munkamenet megnyitása előtt megtörténik, tehát minden meglévő hívó (kiküldés, lekérdezés, egyeztetés, közzététel, varázsló) változtatás nélkül kapja a friss tokent.
- **Zár és mentés:** a kapcsolat sora `lockForUpdate`-tel zárolódik (explicit `tenant_id` + kapcsolat-azonosító), a zár alatt a lejárat újraellenőrződik (ha közben másik folyamat már frissített, a frissítés kimarad), a kapcsolat HTTP-hívása és az új tokenek titkosított mentése **egy tranzakcióban** történik. A `credentials_recorded_at` és az ujjlenyomat nem változik (a frissítés nem „új párosítás”).
- **Hibák:** a frissítés `ConnectorFailure`-t dob, a hívók a meglévő módon kezelik (`Unauthorized` → a kiküldő `auth_failed`-ba vált). Az elvesztett válasz (időtúllépés) nem módosít semmit; a következő kísérlet ugyanazzal a (a szolgáltatónál rövid türelmi ideig még érvényes) refresh tokennel újra próbálkozik. Üres vagy hiányos válasz `invalid_response`, nem kerül mentésre.
- **Kapuk:** tenant-kontextus kötelező (`MissingTenantContext`), a `channels.connections` flag és a `channels` csomag csak akkor kérdeződik, ha tényleg frissíteni kell; jogosultság nincs (rendszer-kontextus, nincs felhasználó). Naplóbejegyzés: `channels.credentials.refreshed` (csak a kapcsolat azonosítója).
- **Külső tranzakció:** ha a hívó már tranzakcióban van (`DB::transactionLevel() > 0`), az előzetes olvasás is `lockForUpdate`, hogy `innodb_snapshot_isolation` mellett se nyisson pillanatképet a zárolt újraolvasás előtt (teszt: minden `channels_connections` olvasás `for update`, és két hívásra egy frissítés).
- **Időkorlátok (kompromisszum):** a szolgáltatói hívás a sorzár alatt fut, mert a frissítő token egyszer használatos, és az új token mentése atomi kell legyen; ezért a zár tartása korlátos: a szerződés előírja a 3 másodperces kapcsolódási és 10 másodperces teljes időkorlátot (`RefreshesCredentials::CONNECT_TIMEOUT_SECONDS`, `TIMEOUT_SECONDS`; a csatlakozó köteles betartani), a zárolt olvasás MariaDB-n legfeljebb 5 másodpercet vár (`innodb_lock_wait_timeout` munkamenet-szinten, utána visszaállítva), és a zárvárakozás vagy időtúllépés `ConnectorFailure` (`timeout`), semmi nem mentődik. A kód nem szakítja meg a csatlakozó hívását: ha az mégis a keret fölé fut (`TIMEOUT_SECONDS` + 2 másodperc), az új tokeneket elmenti (különben elveszne a forgatott token) és `channels.credentials.refresh_slow` figyelmeztetést naplóz. A zárvárakozás időkorlátja valódi párhuzamos kapcsolat nélkül nincs kipróbálva.
- **Korlát:** az egykapcsolatos tesztadatbázis valódi párhuzamosságot nem bizonyít; a zárat a „közben már frissítették” teszt a lejárat-újraellenőrzéssel igazolja, a sorzár viselkedése valódi párhuzamos kérésekkel nincs kipróbálva.

## Szabály-alapú közzététel (F5)

- A kapcsolaton `publish_scope` (`selected` alapértelmezett | `all`), `publish_category_ids` és `publish_auto` (alapból **ki**) mező; a `channels_publish_selections` tábla kapcsolatonként és termékenként egy `include` / `exclude` sort tart. A szabály ugyanaz, mint a feedé: `selected` → csak az `include` sorok; `all` → minden aktív termék (opcionálisan a kategóriákra szűkítve), az `exclude` sorok kivételével.
- Oldal: `GET /app/channels/connections/{id}/publish/rules` (Inertia és JSON; flag `channels.product-publish`; olvasás `channels.connections.view`, írás `channels.links.manage`, jelszó-megerősítés nélkül): lista állapottal (`none`, `publishing`, `on_shop`, `matched`, `conflict`, `broken`, `excluded`, `sku_missing`), „javítandó termékek" szűrő (`?problems=1`), számlálók (kijelölve, új, frissül, folyamatban, javítandó, már összekötve, összes). Írás: `POST …/publish/selection`, `…/selection/filter` (legfeljebb 5000), `…/scope`, `…/auto`.
- **Szinkron indítása** (`POST …/publish/start`, `after` kurzorral): kérésenként legfeljebb 100 terméket ad át a meglévő `ProductPublisher::request`-nek (ugyanaz a foglalás, `publish_key`, ütközéskezelés és újrapróbálás), a válasz `next_cursor`-ja szerint a felület addig hívja, amíg `null`; a folyamatjelző a becsült darabszámból (új + frissül + folyamatban) számol. A feltöltést mindig a felhasználó indítja; a bolt terhelése miatt nincs „magától induló első szinkron".
- **Kivétel = lekapcsolás, nem törlés:** ha egy Vendolum által közzétett (`publish_key`-es) termék kikerül a szabályból, az összerendelése `excluded` lesz (a bolti azonosító megmarad), a bolti termék érintetlen; a visszavétel `linked` állapotba (azonosító nélkül `publishing`-ba) hozza vissza. A boltból törlés vagy vázlatba tétel külön szelet, owner-döntés után. A cikkszám-egyezéssel összekötött (`publish_key` nélküli) termékhez a szabály nem nyúl.
- **Automatikus közzététel** (`publish_auto`, kapcsolatonként, alapból ki): a `ProductCreated` / `ProductUpdated` eseményre az aktív kapcsolaton, a flag mögött, ha a szabály engedi és a termékhez még nincs összerendelés, a `ProductPublisher::requestAutomatic` foglal (a felhasználói jogosultság-ellenőrzés nélkül, de a flag és a bérlő ellenőrzésével). Meglévő összerendelésnél a `MarkProductForPublish` frissít.
- Korlátok: kapcsolatonként legfeljebb 20 000 egyenként kijelölt termék; a számlálók 20 000 aktív termékig pontosak (efölött a `summary.exact` hamis, és a darabszámok az átnézett részre vonatkoznak); a „javítandó" szűrő kérésenként legfeljebb 2000 terméket néz át.
- **Technikai adósság:** a szabálymodell két példányban él (`Channels\Services\PublishSelectionRule` és `ChannelsFeeds\Services\FeedSelectionRule`), mert a modulhatár miatt a Channels nem használhatja a ChannelsFeeds osztályait. Közös szerződésre emelés külön Architekt-szelet.

## Termékek csatornánként (F7)

Egy oldal (`GET /app/channels/products`, `channels.products.index`, flag: `channels.connections`, jogosultság: `channels.connections.view`), ahol minden termék sorában látszik, melyik csatornán van fent, és ha nincs, miért. A terméklista-kezelés belépési pontja: a csatorna nevére kattintva a megfelelő kezelőoldal nyílik a termék cikkszámára szűrve (feed: `/app/channels/feeds/{id}/products?term=`, bolt: `/app/channels/connections/{id}/publish/rules?term=`).

- **Szerződés:** `Contracts\ProductChannelStatusSource` (`statusesFor(list<ProductData>)` → termékenként `list<ProductChannelStatus>`), `ProductChannelStatus` (`channel`, `kind` = `feed`|`store`, `name`, `state`, `reasons`, `manageUrl`). A forrásokat a `channels.product-status-sources` címkén át gyűjti a `ChannelProducts`; új csatornatípus (Shopify, PrestaShop, Árukereső…) egy forrás regisztrálásával kerül az oldalra. Mivel a Channels nem hivatkozhat a ChannelsFeeds osztályaira, a feed-forrás (`FeedChannelStatusSource`) a ChannelsFeeds-ben él, és a `module.json` `requires` listájában mostantól szerepel a `channels`.
- **Állapotok:** `in` (fent van), `pending` (kijelölve, küldésre vár vagy küldés alatt), `out` (nincs fent: nincs kijelölve, kivéve, a feed ki van kapcsolva), `problem` (javítandó: a feed hibaokai, ütközés, megszakadt kapcsolat, hiányzó cikkszám).
- **Boltok:** csak az aktív, elakadt (`degraded`) és szüneteltetett kapcsolatok szerepelnek; a függő, párosított és visszavont kapcsolatok nem. A közzététel flag (`channels.product-publish`) nélkül a kijelöletlen termék „nincs bolti termékhez kapcsolva" állapotú.
- **Feedek:** minden profil megjelenik (a kikapcsoltak is, `feed_disabled` okkal), a hibaokok ugyanazok, mint a feed termékoldalán (`FeedSelections::rowsFor`).
- **Javítandó szűrő:** a `?problems=1` csak azokat a termékeket listázza, amelyeknél legalább egy csatornán `problem` az állapot; a lapozás kulcskészletes (`after`), a vizsgálat költségkerete 2000 termék (mint az F3-nál).
- **Hibatűrés:** ha egy forrás kivételt dob, az oldal nem esik le: az érintett sorokon „nem elérhető” állapot jelenik meg (`unavailable`, ok: `source_unavailable`), a többi forrás eredménye megmarad; a napló csak a forrás és a kivétel osztályát rögzíti, az üzenetet nem.
- **Lekérdezésszám:** a bolt-forrás kapcsolatonként kérdez le (a kapcsolat-azonosítóra és a lapra szűrve, a `Connection` bérlő-hatókörével), így a lekérdezésszám a kapcsolatok számával nő; kevés kapcsolatnál ez elhanyagolható.
- **Nincs benne:** csoportos művelet az oldalon (a kezelés a csatorna oldalán történik), összesítő számlálók, a többszintű kategória-fa.
