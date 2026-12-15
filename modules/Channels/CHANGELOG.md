# Channels – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Channels/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Channels`.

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
