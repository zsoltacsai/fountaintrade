# ChannelsPrestaShop modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a ChannelsPrestaShop modulra vonatkozik.

## Felelős

- Ügynök: **Channels** (a terv: `docs/modules/Channels/design.md`, szeletek: `slices.md`). Ág: `module/channels-prestashop/<feladat>`.
- A `Channels\Contracts`, a Core és a modulrendszer változtatása az **Architekt** feladata.

## Cél

A `channels` modul `ChannelConnector` felületének PrestaShop-megvalósítása (Webservice, `/api/`). A motor **állapotmentes**: nincs táblája, nem ütemez, nem dönt újrapróbálásról; a hibákat `ConnectorFailure`-ként adja a magnak.

## Szabályok

- Csak a `Channels\Contracts` és a Core használható. Kimenő hívás csak a `ConnectionAccess::http()` útján megy (a Channels által validált és rögzített `OutboundTarget`: rögzített IP, átirányítás nélkül, időkorlátokkal); nyers URL-t a motor nem kap.
- A webservice kulcs (`api_key`) nem kerül naplóba, kivételbe, válaszba; a hiba üzenete és a bolt válaszának törzse nem kerül a kivételbe. Az XML-t csak hálózat- és entitás-betöltés nélkül olvassuk.
- Az új termék `active = 0` (vázlat). A nem-vázlat kérés `live_publish_not_allowed`, amíg a tulajdonosi jóváhagyáshoz kötött `live_publish` platformkapcsoló (`PRESTASHOP_LIVE_PUBLISH`, alapból `false`) nem engedi.
- **Ami nincs valódi boltra (fejlesztői bolt, sandbox) kipróbálva, arról nem állítjuk, hogy működik.** A Webservice-hívások a dokumentált API szerint készültek.

## Szerződés-igények

- Nincs.

## Részletek és napló

A hosszú részek a `docs/modules/ChannelsPrestaShop/` alatt vannak. **Munka előtt olvasd el:** [`details.md`](../../docs/modules/ChannelsPrestaShop/details.md), a Channels tervét ([`design.md`](../../docs/modules/Channels/design.md)) és az utolsó [`handoff/`](../../docs/modules/ChannelsPrestaShop/handoff) bejegyzéseket; a munka végén új fájlt írj (szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md)).
