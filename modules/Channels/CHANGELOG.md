# Channels – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Channels/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Channels`.

## 2.3.0

- Termékek csatornánként: új oldal (`/app/channels/products`), `ProductChannelStatusSource` és `ProductChannelStatus` szerződés, a boltok állapotforrása; a feed-forrás a ChannelsFeeds-ben.
- Szabály-alapú közzététel a boltban: kapcsolatonkénti kijelölés (minden / kijelölt, kategória-szabály, kivételek; `channels_publish_selections`), terméklista-oldal állapottal és „javítandó termékek" szűrővel, „Szinkron indítása" 100-as kötegekkel és folyamatjelzővel, lekapcsolás a bolti termék érintése nélkül, kapcsolatonként bekapcsolható automatikus közzététel (alapból ki).
- M1: `Contracts\RequiresFeature` és a `channels.allegro` flag (alapból ki): a csatlakozó saját flaghez köthető; a kapcsolat létrehozása és a `ConnectorSessions::open` a flaget is kéri (a `null` flag nem kér semmit, a meglévő csatlakozók változatlanok).

## 2.2.0

- M1 (magrész): általános tokenfrissítés: `Contracts\RefreshesCredentials` és `Services\CredentialRefresher`; a `ConnectorSessions::open` a lejárat előtti 5 percben, bérlő- és kapcsolat-explicit sorzár alatt, egy tranzakcióban cseréli a titkosított tokeneket; a meglévő csatlakozók változatlanok.

## 2.1.0

- Engedélyező hivatkozásos párosítás (B mód): `PairingLinks`, `AuthorizeLinkConnector`, kiadó és visszahívó végpont, egyszer használható, lejáró, kivonattal tárolt kód (C14d).
- Terheléses forgatókönyv a hamis bolttal: készletváltozás-vihar (20 000 termék) és 1 000 rendelés átvétele a CI tesztkészletében (C14b).
- A szinkron-monitor Vue oldala (hibasor-műveletek, egyeztetés indítása és megerősítése, számok), hivatkozás a kapcsolat oldaláról; Playwright-spec a monitor megnyitására.
- Rendelés-jóváhagyás (`OrderApprovals`): soronkénti `ChannelSale` készletmozgás a teljesítő telephelyen, műveleti kulcs, hiánylista, elutasítás indokkal, tömeges jóváhagyás (≤ 50), `ChannelOrderApproved` és `ChannelOrderRejected` esemény, `ChannelOrderReportSource`, JSON útvonalak, értesítés a jóváhagyás utáni bolti változásról.
- Vevő-összekötés és számlapiszkozat jóváhagyott rendelésből (`channels.order-documents`, `channels.orders.documents` jog, C13): `OrderDocuments`, `customer_id`, `invoice_id` és `buyer_email_hash` oszlopok, érintetti export e-mail-kivonat szerint, `ft:channels:rehash-buyer-emails`; a modul a `customers` és az `invoicing` modultól függ (csak `Contracts`).
- Rendelés-átvétel (`channels_orders`, `channels_order_lines`), verziózott feldolgozás webhookból és ütemezett lekérdezésből (`PollOrders`, `ft:channels:orders:poll`), a nyitott rendelések levonása a kiküldött készletből, `ChannelOrderDirectory`, megőrzési szabály és vevőadat-export/törlés.
- Kimenő készletszinkron: `channels_outbound_items`, jelölés a `StockChanged` eseményre, mennyiség-számítás (raktárhelyek, tartalék, nyitott rendelés kapcsolódási pont), `DispatchOutbound` (claim, köteg, újrapróbálás, holtlevél-sor, 429, szaggatott kör), árnyék és éles mód, beállítások és eltéréslista, `ft:channels:pause|resume|dispatch`.
- `Contracts\ChannelHealth` (platformszintű kapcsolat-állapot) és az `ft:preflight` `channels` szekciója: hibás hitelesítésű és 24 óránál régebben lassuló kapcsolatok figyelmeztetése (C14a).
- Ár-szinkron: `price` tételek a `ProductPriceChanged` eseményre, bruttó vagy nettó ár a bolt adóbeállítása szerint, pénznem-kapu, igazságforrás-beállítás, árnyék mód és ár az eltéréslistán.
- A közzététel a termék képét a Catalog rövid életű, aláírt címén adja át a boltnak létrehozáskor (`OutboundImage`, SZ8); a kép hiánya nem akadályozza a közzétételt (C12).
- Termék közzététele a boltban foglalással és bolti oldali kulccsal (`channels.product-publish`), mezőfrissítés a közzétett termékekre, `product_dirty_at` oszlop; kép nélkül.
- Napi egyeztetés (`Reconciler`, `ft:channels:reconcile`): eltűnt bolti termék, cikkszám-változás, a Vendolum-oldali mező eltérésének javítása, megállás 20% fölött megerősítéssel, a webhook-állapot ellenőrzése és javítása (`ChannelConnector::listWebhooks()`), nem párosított termékek számlálója a monitoron.
- Futtatókönyv az első valódi bolt árnyék-hetéhez (`docs/operations/channels-shadow-week.md`), csak dokumentáció (C14c).
- Szinkron-monitor és hibasor (`SyncMonitor`, `SyncFailures`, JSON útvonalak), kapcsolat-értesítések óránkénti korláttal (`ft:channels:alerts`), `ft:channels:prune --dry-run`.
- Webhook-fogadó (`POST /api/channels/v1/hooks/{webhookKey}`), `channels_inbound_events` napló törzs nélkül, `ProcessInboundEvent`, webhook-regisztráció aktiváláskor és eltávolítás visszavonáskor, kézi titokrotáció 24 órás átfedéssel, `ft:channels:doctor` és `ft:channels:webhooks:prune`. Korlátos törzs-olvasás, egységes elutasító válasz, megőrzési idő és újrasorba állítás (`ft:channels:inbound:maintain`).

## 2.0.1

- Javítás (Fable K3): a `ProcessLinkWizardPage` feladat `$tries = 0`, `$maxExceptions = 3` és `retryUntil()` (6 óra) beállítást kap, hogy a `TenantFairness` elhalasztása ne használja el a próbálkozásait.
- Új (Fable, Inventory 3. találat): a modul `LocationReferenceGuard`-ot (`TableLocationReferenceGuard`) címkéz a telephelyet hivatkozó oszlopaira; a hivatkozott telephely nem törölhető.

## 2.0.0

- WooCommerce tesztkörnyezet (`ops/woocommerce-sim`), mérési dokumentum és fixture-ök a csatlakozó előkészítéséhez (C2); alkalmazáskód nincs.
- Áttekintő és súgó oldal (C1c, `channels.connections` flag), 8 jogosultság, hu/en fordítás, oldalsáv-elem, `ft-channel-connector` skill, jogosultsági mátrix teszt.
- Új `channels` modul: modulváz, a `channels.*` feature flagek és a platformfüggetlen csatlakozó-felület (`ChannelConnector`, `ConnectorRegistry`, `ConnectorCapabilities`, `ConnectionAccess`, `PushResult`, `ConnectorFailure`, DTO-k); tábla, felület és csatlakozó még nincs.
- Termék-összerendelés és varázsló: `channels_product_links`, `channels_sync_runs`, `channels_sync_cursors` és ideiglenes `channels_link_candidates` tábla, lapozott és folytatható varázsló-futás (`ProcessLinkWizardPage`), cikkszám és vonalkód szerinti párosítás négy csoportban, jóváhagyás, kézi összerendelés és kizárás, hivatkozás-védelem, a Catalog archiválás és törlés eseményére `excluded` állapot (`channels.connections` flag mögött).
- Teszt-oldali hamis csatlakozó (`FakeConnector`, vezérelhető hibákkal) és a csatlakozó szerződéses tesztkészlete (`AbstractChannelConnectorContract`), amelyet egy motor-modul egyetlen gyártó metódus felülírásával örököl; alkalmazáskód nem változott.
- Kapcsolatok: létrehozás, kézi párosítás, ellenőrzés, megerősítés, szüneteltetés, visszavonás; titkosított titoktár, célcím-védelem (`SafeOutboundUrl`), kapcsolatszám-korlát, audit, purger, `ConnectionDirectory` szerződés és három oldal (`channels.connections` flag mögött).
