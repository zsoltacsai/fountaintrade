# ChannelsPrestaShop – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/ChannelsPrestaShop/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog ChannelsPrestaShop`.

## 2.1.0

- PrestaShop csatlakozó (`prestashop`): Webservice kliens a célcím-védelmen át (Basic hitelesítés a webservice kulccsal), `verify()`, terméklista, készlet- és ár-írás tételenkénti eredménnyel, termék-vázlat (`active = 0`) létrehozása és frissítése `upsertProducts`-szal; alapból kikapcsolt (`channels.prestashop`), élő közzététel tiltva külön kapcsolóig, hamis-válaszos teszt, valódi bolt nélkül.
