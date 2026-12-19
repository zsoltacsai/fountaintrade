# ChannelsAllegro modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a ChannelsAllegro modulra vonatkozik.

## Felelős

- Ügynök: **Channels** (a terv: `docs/modules/Channels/design.md`, kapuk: `docs/modules/Channels/owner-decisions.md` C pont). Ág: `module/channels-allegro/<feladat>`.
- A `Channels\Contracts`, a Core és a modulrendszer változtatása az **Architekt** feladata.

## Cél

A `channels` modul `ChannelConnector` és `RefreshesCredentials` felületének Allegro-megvalósítása (REST, OAuth2). A motor **állapotmentes**: nincs táblája, nem ütemez, nem dönt újrapróbálásról; a hibákat `ConnectorFailure`-ként adja a magnak.

## Szabályok

- Csak a `Channels\Contracts` és a Core használható. Kimenő hívás csak a konfigurált Allegro API-gazdára mehet (a token idegen gazdára nem mehet ki), a `User-Agent` kötelező és a regisztrált névvel egyezik.
- A token, a frissítő token és a kliens titka nem kerül naplóba, kivételbe, válaszba; a hiba üzenete és az Allegro válaszának törzse nem kerül a kivételbe.
- Ajánlatadatot nem importálunk a Catalogba és nem tárolunk az összerendelésen túl (Allegro feltételek 4.1). Ajánlatot csak `INACTIVE` vázlatként hozunk létre (`AllegroOfferPublisher`), alapból kikapcsolva (`ALLEGRO_OFFER_CREATION`); élesítés (aktív ajánlat) nincs, az tulajdonosi döntés (TD50, TD52 jogi jóváhagyás).
- **Éles bekapcsolás tiltott** a TD49–TD54 lezárásáig. Ami nincs valódi Allegro-hívásra kipróbálva, arról nem állítjuk, hogy működik.

## Szerződés-igények

- Nincs.

## Részletek és napló

A hosszú részek a `docs/modules/ChannelsAllegro/` alatt vannak. **Munka előtt olvasd el:** [`details.md`](../../docs/modules/ChannelsAllegro/details.md), a Channels tervét ([`design.md`](../../docs/modules/Channels/design.md)) és az utolsó [`handoff/`](../../docs/modules/ChannelsAllegro/handoff) bejegyzéseket; a munka végén új fájlt írj (szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md)).
