# ChannelsFeeds modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a ChannelsFeeds modulra vonatkozik.

## Felelős

- Ügynök: **Channels** (a terv: `docs/modules/Channels/design.md`, tételek: `docs/modules/Channels/owner-decisions.md` D pont). Ág: `module/channels-feeds/<feladat>`.
- A `Channels\Contracts`, a Core és a modulrendszer változtatása az **Architekt** feladata.

## Cél

Kimenő termékfeed árösszehasonlító és shopping felületeknek a bérlő katalógusából. Nem csatlakozó: nem küld adatot, a feedet a külső fél húzza le egy titkos URL-ről. Formátum ma: `google_merchant` (RSS 2.0, `g:` névtér).

## Szabályok

- Csak a Core, a Catalog és az Inventory `Contracts` felülete használható; a `channels` motor szolgáltatásai nem (a flag és a jogosultságok kapuja a modul `FeedGate`-je).
- A feed-URL titkos token: csak a hash tárolódik, a nyers érték egyszer jelenik meg (létrehozáskor és forgatáskor), naplóba és hibába nem kerül. Minden hiba (ismeretlen, letiltott, kikapcsolt flag, csomag nélküli bérlő) azonos 404.
- Kezelés: `Gate::authorize` (`channels.connections.view|manage`) + `channels.feeds` flag + `channels` entitlement a service belépőpontokon; minden azonosító alapú betöltés explicit `tenant_id` feltétellel.
- Az árak minor egységben, BCMath-jellegű egész számítással (`brick/math`); a feed bruttó árat ad az EU-s szabály szerint. A kép- és termék-hivatkozás a bérlő megadta sablonból készül (`https://…{sku}…`), a modul nem tölt le semmit.
- Minden szöveg a feedbe a `FeedText::clean`-en át kerül (érvénytelen XML-karakterek és HTML-címkék nélkül), a csatorna-cím is.
- Az Árukereső saját formátuma a TD57 lezárásáig nem épül.

## Szerződés-igények

- Nincs.

## Részletek és napló

[`docs/modules/ChannelsFeeds/details.md`](../../docs/modules/ChannelsFeeds/details.md) és a [`handoff/`](../../docs/modules/ChannelsFeeds/handoff) bejegyzései; a munka végén új fájlt írj (szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md)).
