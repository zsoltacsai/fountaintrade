# ChannelsShopify modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a ChannelsShopify modulra vonatkozik.

## Felelős

- Ügynök: **Channels** (a terv: `docs/modules/Channels/design.md`, szeletek: `slices.md`). Ág: `module/channels-shopify/<feladat>`.
- A `Channels\Contracts`, a Core és a modulrendszer változtatása az **Architekt** feladata.

## Cél

A `channels` modul `ChannelConnector` felületének Shopify-megvalósítása (Admin GraphQL API, egyedi alkalmazás hozzáférési tokenjével). A motor **állapotmentes**: nincs táblája, nem ütemez, nem dönt újrapróbálásról; a hibákat `ConnectorFailure`-ként adja a magnak.

## Szabályok

- Csak a `Channels\Contracts` és a Core használható. Kimenő hívás csak a `ConnectionAccess::http()` útján és csak `*.myshopify.com` gazdára megy; a token idegen gazdára nem mehet ki.
- A hozzáférési token (`access_token`) nem kerül naplóba, kivételbe, válaszba; a hiba üzenete és a Shopify válaszának törzse nem kerül a kivételbe.
- Az új termék `DRAFT` státuszú. A nem-vázlat kérés `live_publish_not_allowed`, amíg a tulajdonosi jóváhagyáshoz kötött `live_publish` platformkapcsoló (`SHOPIFY_LIVE_PUBLISH`, alapból `false`) nem engedi.
- **Ami nincs valódi boltra (fejlesztői bolt, sandbox) kipróbálva, arról nem állítjuk, hogy működik.** A GraphQL-műveletek a dokumentált Admin API szerint készültek.

## Szerződés-igények

- Nincs.

## Részletek és napló

A hosszú részek a `docs/modules/ChannelsShopify/` alatt vannak. **Munka előtt olvasd el:** [`details.md`](../../docs/modules/ChannelsShopify/details.md), a Channels tervét ([`design.md`](../../docs/modules/Channels/design.md)) és az utolsó [`handoff/`](../../docs/modules/ChannelsShopify/handoff) bejegyzéseket; a munka végén új fájlt írj (szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md)).
