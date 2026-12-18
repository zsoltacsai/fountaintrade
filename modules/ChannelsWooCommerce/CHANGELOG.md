# ChannelsWooCommerce – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/ChannelsWooCommerce/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog ChannelsWooCommerce`.

## 2.1.0

- A csatlakozó az engedélyező végpont (`wc-auth/v1/authorize`) címét képzi és a visszahívás törzsét ellenőrzi (C14d).
- `listWebhooks()`: a bolt webhookjainak listája (azonosító, téma, állapot, címzett cím) az egyeztetés webhook-ellenőrzéséhez.
- `fetchOrder()` és `listOrdersModifiedSince()`: a WooCommerce rendelések leképezése (összegek a pénznem tizedesei szerint, ÁFA-kulcs a `tax_lines`-ból, minimalizált vevőadat).
- A termék létrehozása `images` mezővel küldi a kép rövid életű címét; a bolt képhibája `image_rejected` (C12).
- `pushPrices()`: a `regular_price` kötegelt írása (termék és változat), az akciós ár érintetlen; tételenkénti eredmény.
- `pushStock()`: kötegelt írás a `products/batch` és a `products/{id}/variations/batch` végponton; egész mennyiség, tételenkénti eredmény, `manage_stock: false` esetén `stock_not_managed`.
- Termék létrehozása és frissítése a WooCommerce csatlakozóban (`upsertProducts`), cikkszám-ütközések jelzésével.
- `registerWebhooks()`, `removeWebhooks()` és `verifyWebhook()` (HMAC-SHA256 a nyers törzsön, több titokkal).

## 2.0.0

- WooCommerce csatlakozó (`woocommerce`): REST-kliens a célcím-védelmen át, `verify()` (név, pénznem, adóbeállítás, verzió; 3.5 alatt `unsupported_version`), `listProducts()` (lapozás, változatok, ár a bolt tizedeshelyeivel); az írás, a webhook és a rendelés a későbbi szeletekben.
