# ChannelsWooCommerce – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/ChannelsWooCommerce/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog ChannelsWooCommerce`.

## 2.0.0

- WooCommerce csatlakozó (`woocommerce`): REST-kliens a célcím-védelmen át, `verify()` (név, pénznem, adóbeállítás, verzió; 3.5 alatt `unsupported_version`), `listProducts()` (lapozás, változatok, ár a bolt tizedeshelyeivel); az írás, a webhook és a rendelés a későbbi szeletekben.
