# ChannelsShopify – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/ChannelsShopify/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog ChannelsShopify`.

## 2.1.0

- Shopify csatlakozó (`shopify`): Admin GraphQL kliens a célcím-védelmen át, `verify()`, terméklista (változatonként), készlet- és ár-írás tételenkénti eredménnyel, termék-vázlat (`DRAFT`) létrehozása és frissítése `upsertProducts`-szal; alapból kikapcsolt (`channels.shopify`), hamis-válaszos teszt, valódi bolt nélkül.
