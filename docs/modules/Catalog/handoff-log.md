# Catalog modul – átadási napló

A modul átadási naplója, az `AGENTS.md`-ből kiszervezve, változatlan bejegyzésekkel. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/Catalog/AGENTS.md`](../../../modules/Catalog/AGENTS.md). A részletek: [`details.md`](details.md).

Újabb bejegyzés kerüljön legfelülre.

> **Archívum.** Ez a fájl változatlan archívum, új bejegyzés nem kerül ide (a CI ellenőrzi). Az új bejegyzés külön fájl: `docs/modules/Catalog/handoff/<ÉÉÉÉ-HH-NN>-<téma>.md`; a szabály: [`docs/handoff/README.md`](../../handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --module Catalog`.

### 2026-12-07, Claude, márkák, ártörténet, keresés, vonalkód-generálás, címke (`feat/catalog-inventory-completion`)
- Készült: `catalog_brands` + `brand_id`, `catalog_price_history` + `ProductPriceChanged`, kereső/lapozott lista és `ProductCatalog::findMany`/`search`, `catalog_barcode_sequences` + belső EAN-13 generálás, `Labels.vue` (EAN-13/EAN-8/UPC-A SVG), import `brand` mező és `create_missing` opció. Döntések: `details.md` „Márkák, ártörténet, keresés, vonalkód-generálás, címke (C1–C7)”.
- Szerződésváltozás: additív (`ProductCatalog::findMany`, `search`, `ProductData::$brandId`, `ProductPriceHistory`, `PriceChangeData`, `PriceChangeSource`, `ProductPriceChanged`).
- Kipróbálva: Catalog PHPUnit (új: `ProductSearchTest`, `ProductBrandTest`, `ProductPriceHistoryTest`, `ProductBarcodeGenerationTest`, `LinearBarcodeTest`); PHPStan a modulra, Pint, `ft:i18n:check`, `vp check`, `vue-tsc`.
- Nincs kipróbálva: böngészős végigjátszás, a címke tényleges nyomtatása, kép, soft delete; a teljes suite és a `compat` a `CI Gate`-en.
- Következő: kép; a `products` csomagkorlát a kézi űrlapon; soft delete.

### 2026-12-06, Claude, kereskedelmi mezők: vonalkód, mértékegység, ár, ÁFA (`feat/catalog-barcode-price-vat-fields`)
- Készült: `catalog_product_barcodes` tábla és `Models\ProductBarcode`; `catalog_products` új nullable oszlopai (`unit`, `price_currency`, `sale_price_net/gross`, `purchase_price_net`, `vat_rate_code`, `OnlineSchema` INSTANT); `Services\BarcodeNormalizer`, `ProductPricing`, `ProductAttributeChecks`, `ProductIssue`, `PricingResult`, `ProductBarcodeConflict`; `Contracts\ProductUnit`; `ProductWriter`, `ProductRules`, `ProductInputNormalizer`, `ProductController`, `Products.vue` bővítve; `ProductCatalog::findByBarcode`, `ProductData` új záró mezői; `ProductImportTarget` új mezői, hibakódjai és `sku_from_barcode` opciója; hu+en `products.php`/`import.php`.
- Döntések: `details.md` K1–K8 (külön vonalkód-tábla GTIN-kulccsal, szabad szövegű, normalizált mértékegység, legkisebb pénzegységben tárolt ár, ÁFA-kód a Core kulcsaival, tűrés `max(1 főegység, 0,5%)`, hiányzó kulcs = változatlan, közös ellenőrzés, import).
- Kipróbálva: `ci lint`, `ci static` (PHPStan level 7 + phpat), `ci frontend`; Catalog és Import PHPUnit (új: `BarcodeNormalizerTest`, `ProductBarcodeAndPricingTest`, `ProductImportCommercialFieldsTest`, `ImportProductsCommercialFlowTest`; módosítva: `ProductImportTargetTest`, `ImportProductsFlowTest`). A pontos eredmény a központi naplóban és a PR-en.
- Nincs kipróbálva: lásd a központi napló.
- QA-javítások: `ProductCatalog` `scoped` kötés (és Inventory `StockLedger`), K5/K6 egyoldalas ár/ÁFA-szabály, float vonalkód hiba; részletek a központi naplóban és a `details.md` K5/K9 pontjában.
- Következő: lásd a központi napló.

### 2026-12-06, Claude, termék-CSV import célpont (`feat/import-products-csv`)
- Készült: `ProductWriter`, `ProductRules`, `ProductInputNormalizer` (az űrlap és az import közös szabálya és írási útja), `Import\ProductImportTarget`, `ProductCreated`/`ProductUpdated` `importRunId`, hu+en `import.php`, `import.products` flag az Importban. Döntések és indoklás: `details.md` (Import döntések P1-P4) és a központi napló.
- Kipróbálva: `ProductImportTargetTest` és az Import termék-folyam tesztjei; lásd a központi naplót a CI-lépésekkel.
- Nincs kipróbálva: lásd a központi napló.
- Következő: a Catalog új mezői (vonalkód, ár, ÁFA, márka, mértékegység) a célpont `fields()` listájába; a kézi űrlap `products` korlátja.

### 2026-11-30, Claude, termékváltozatok QA-utóellenőrzés (harmadik kör)
- Készült: a `Services\ProductDeletion` a termék- és változat-eseményeket `DB::afterCommit`-tel a legfelső tranzakció sikeres commitja után küldi ki; külső tranzakció rollbackje esetén sem esemény, sem audit nem keletkezik. Új `ProductDeletionEventTest` (`DatabaseTruncation`) a valódi commitot és a külső rollbacket is ellenőrzi; a korábbi sikeres esemény/audit teszt ide került, nem gyengült. A `DatabaseTruncation` osztály a `RefreshDatabase` tranzakciót elkerüli, a séma-baseline-t (permissions, plans) setUp/tearDown állítja helyre.
- Kipróbálva: fókuszált Catalog tesztek 84/350; teljes helyi CI 915/5010, Pint, PHPStan + phpat, i18n 719, frontend; a host compat és a PR `CI Gate` a központi naplóban.
- Nincs kipróbálva: böngészős végigjátszás, valódi kék-zöld telepítés; a GitHub `CI Gate` a push után.
- Következő: a PR `CI Gate`-je és a QA jóváhagyása, majd merge; utána Inventory és Import.

### 2026-11-30, Claude, termékváltozatok QA-javítás (második kör)
- Készült: a termék törlésének invariánsa a `Services\ProductDeletion` belépési pontba került; a termék- és a változatsorok `lockForUpdate`-dal zárolva, a változat-pillanatkép a tranzakción belül készül, a `ProductVariantDeleted` események a `ProductDeleted` előtt, csak a sikeres commit után mennek ki. Új regressziós teszt: hibára futó terméktörlés rollbackje nem küld eseményt, nem ír auditot, a termék és a változatai megmaradnak. A meglévő törlési teszt az események sorrendjét is ellenőrzi. A `ProductVariantCatalog` dokumentációja kiegészült a bérlő-kontextus nélküli `MissingTenantContext` viselkedéssel.
- Kipróbálva: fókuszált Catalog tesztek 83/343; teljes helyi CI 914/5003, Pint, PHPStan + phpat 0 hiba, i18n 719 kulcs, frontend; host compat a `11f7468` kiadáson 875/4845, nincs új contract-migráció.
- Nincs kipróbálva: böngészős végigjátszás, valódi kék-zöld telepítés; a GitHub `CI Gate` a push után.
- Következő: a PR `CI Gate`-je és a QA jóváhagyása, majd merge; utána Inventory és Import.

### 2026-11-30, Claude, termékváltozatok QA-javítás
- Készült: a termék törlése tranzakcióban fut, a `ProductDeleted` és minden változat `ProductVariantDeleted` eseménye csak sikeres commit után megy ki; a regressziós teszt az eseményeket és a változatonkénti auditot is ellenőrzi. Új tesztek: update-kori SKU-ütközés, idegen változat a saját termék útvonalán, bérlő-kontextus nélküli szerződés. Migrációs rollback-korlát dokumentálva.
- Kipróbálva: fókuszált Catalog tesztek 82/335, teljes CI 913/4995, Pint, PHPStan, i18n, frontend; a host compat és a PR `CI Gate` a központi naplóban.
- Következő: a PR `CI Gate`-je és QA-review, majd Inventory és Import.

### 2026-11-30, Claude, termékváltozatok (3.3)
- Készült: `catalog_product_variants` tábla és kompozit termék-FK, `ProductVariant` modell, `ProductVariantCatalog`/`ProductVariantData`, változat-események és audit, termékhez kapcsolt változatkezelő oldal, terméklista változatszámmal, en/hu szövegek.
- Döntés: a változat SKU-ja bérlőn belül egyedi, de a termék-SKU-tól külön névtér; a termék törlése a változatokat is törli; nincs új jogosultság és feature flag.
- Kipróbálva: fókuszált Catalog tesztek 79/322, teljes helyi CI 910/4982, Pint, PHPStan, i18n (719 kulcs), MariaDB migrációs kör, frontend build/check/types, host compat 819/4626; a PR `CI Gate` a központi naplóban.
- Következő: a PR `CI Gate`-je és QA-review, majd Inventory és Import.

### 2026-11-30, Codex, termékkategóriák (3.2)
- Készült: tenant-scoped kategória-törzs és termék-hozzárendelés; kategórialista, létrehozás, szerkesztés, törlés; kategóriaaudit; magyar és angol felület; izolációs és kezelési tesztek.
- Döntés: a kezdeti modellben egy termék egy kategóriába kerül; a kategóriák laposak. Törléskor a termék megmarad, kategória nélkül.
- Kipróbálva: a PR `CI Gate` a B16 Docker runneren zöld (run `46392744841`): minden 7 job sikeres; 875 PHPUnit teszt / 4845 assertion. Böngészős ellenőrzés nem történt.
- Következő: termékváltozatok, majd Inventory és Import.

### 2026-11-30, Claude, Catalog: termékváz (3.1)
- Készült: lásd „Jelenlegi állapot”, „Nyilvános szerződések”, „Kiadott események”, „Táblák”; migráció `2026_11_30_120000_create_catalog_products_table` (expand); a gyökér `composer.json` path-csomagja és `autoload-dev` névtere; `docs/permissions.md` `## catalog` szakasz; a menüpont.
- Kipróbálva: lásd a központi `docs/handoff-log.md` bejegyzését.
- Nincs kipróbálva: böngészős végigjátszás; termékváltozatok és árazás (még nincs); a terméklista nagy adathalmazon (nincs lapozás).
- Következő: termékváltozatok és kategóriák, majd az Inventory és az Import szeletei.
