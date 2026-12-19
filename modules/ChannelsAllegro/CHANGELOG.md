# ChannelsAllegro – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/ChannelsAllegro/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog ChannelsAllegro`.

## 2.1.0

- M1: az Allegro csatlakozó (`allegro`): OAuth2 tokenfrissítés, `verify`, aktív ajánlatok listázása, készlet- és ár-parancsok (`FIXED`, `FIXED_PRICE`) tételenkénti eredménnyel, rendelés-lekérdezés (bruttó összeg, ismeretlen ÁFA-kulcs); csak az Allegro API-gazdára hív, kötelező `User-Agent`; termék-közzététel és webhook nincs; éles bekapcsolása tiltott (TD49–TD54).
- Ajánlat-vázlat közzététele (`AllegroOfferPublisher`, `upsertProducts`): `INACTIVE` ajánlat `POST /sale/product-offers`-szal, cikkszám szerinti idempotencia (`external.id`), a `Product` mezőcsoport csak a platform `ALLEGRO_OFFER_CREATION` kapcsolójával (alapból ki); élesítés nincs, hamis-válaszos teszt.
