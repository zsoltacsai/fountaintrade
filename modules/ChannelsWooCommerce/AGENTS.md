# ChannelsWooCommerce modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a ChannelsWooCommerce modulra vonatkozik.

## Felelős

- Ügynök: **Channels** (a terv: `docs/modules/Channels/design.md`, szeletek: `slices.md`). Ág: `module/channels-woocommerce/<feladat>`.
- A `Channels\Contracts`, a Core és a modulrendszer változtatása az **Architekt** feladata.

## Cél

A `channels` modul `ChannelConnector` felületének WooCommerce-megvalósítása (REST `wc/v3`). A motor **állapotmentes**: nincs táblája, nem ütemez, nem dönt újrapróbálásról; a hibákat `ConnectorFailure`-ként adja a magnak.

## Szabályok

- Csak a `Channels\Contracts` és a Core használható; a Catalog, az Inventory és a Customers hívása a mag dolga. Kimenő hívás csak a `ConnectionAccess::http()` útján megy (a Channels által validált és rögzített `OutboundTarget`: rögzített IP, átirányítás nélkül, időkorlátokkal); nyers URL-t a motor nem kap.
- A hitelesítő adat (`consumer_key`, `consumer_secret`) nem kerül naplóba, kivételbe, válaszba; a hiba üzenete és a bolt válaszának törzse nem kerül a kivételbe.
- A mért tények forrása: `docs/modules/Channels/woocommerce-measurements.md`; a fixture-ök a `tests/Fixtures/WooCommerceResponses` alatt. Ami nincs valódi boltra kipróbálva, arról nem állítjuk, hogy működik.

## Szerződés-igények

- Nincs.

## Részletek és napló

A hosszú részek a `docs/modules/ChannelsWooCommerce/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:** [`details.md`](../../docs/modules/ChannelsWooCommerce/details.md), a Channels tervét ([`design.md`](../../docs/modules/Channels/design.md)) és az utolsó [`handoff/`](../../docs/modules/ChannelsWooCommerce/handoff) bejegyzéseket; a munka végén új fájlt írj (szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md)).
