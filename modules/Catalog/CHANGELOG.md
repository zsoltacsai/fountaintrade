# Catalog – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Catalog/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Catalog`.

## 2.3.0

- Új, visszafelé kompatibilis `ProductBrandCatalog` szerződés (`ProductBrandData`, `EloquentProductBrandCatalog`): a bérlő márkáinak listája.
- Kategória-fa: a kategóriának nem kötelező szülője van (`parent_category_id`, expand migráció, legfeljebb 4 szint, kör és túl mély fa tiltva); a `ProductCategoryPaths` útvonala mostantól gyökértől a levélig tart (szignatúra változatlan, visszafelé kompatibilis); a kategóriák oldalán szülőválasztó és fa-sorrendű lista.
- Új, visszafelé kompatibilis szerződés: `Contracts\ProductListing` (`listing()` azonosító szerinti kurzorral, `countMatching()`) és `ProductListFilter` (keresés, kategóriák, csak aktív); a `ProductCatalog` változatlan. A Channels feed termék-kijelölő listája használja (a kategória-szűrés az adatbázisban fut, nem lapok szerint).

## 2.2.0

- Új `Contracts\ProductImageSource` (`temporaryUrl`, `open`), `ProductImageSize`, `ProductImageUrl`, `ProductImageFile`: a termékkép kiadása a csatornának méret szerint, rövid életű, aláírt, az S3 kulcsot nem felfedő címen vagy bájtfolyamként (Channels SZ8). Új, aláírt `GET /catalog/channel-images/{bérlő}/{termék}/{verzió}/{méret}` végpont; a lejárat a `catalog.images.channel_url_seconds` beállítással állítható.
- Új `Contracts\ProductCategoryPaths` (`forProduct`, `forProducts`): a termék kategória-útvonala, tömegesen állandó lekérdezésszámmal.

## 2.1.0

- Javítva (Fable záró átvizsgálás, közepes/alacsony tételek): a törölt (véglegesen eltávolított, pl. import-visszavonással) termék tombstone-ként (`catalog_product_tombstones`) megjelenik a `changedSince` deltában `archived`, nem aktív állapottal, így a terminál nem tartja meg.
- Javítva: a számolt bruttó (nettó + ÁFA) is a 12 számjegyes ár-határon belül marad; különben `invalid_price`.
- Javítva: nem szöveges ár (tömb, logikai) `invalid_price`, nem néma törlés.
- Javítva: a nettó ár törlése ÁFA-kulccsal a teljes eladási árat törli (a bruttóból nem számolódik vissza).
- Javítva: a termék-, márka-, kategória- és változat-kérések a validáció előtt ellenőriznek jogosultságot (403 az érvénytelen adatra adott 422 helyett).
- Javítva (Fable záró átvizsgálás): a vonalkód-változás (hozzáadás, törlés, másik termékre áthelyezés) érinti a termék `updated_at` mezőjét, így a `changedSince` is látja.
- Javítva: a kétértelmű ár (`12.990`, `12,990`, ezres tagolású vagy ezred-egységű érték a 3 tizedesnél kevesebb pénznemben) `invalid_price` hibát ad, nem lesz csendben ezredrésszé.
- Javítva: a modul kikapcsolása a HTTP felületen is hat (`entitlement:catalog` a route-csoporton).
- Javítva (elő-QA): a `ProductCatalog::changedSince` `CatalogUnavailable` kivételt ad, ha a bérlőnek nincs `catalog` modulja; a POS eszköz-API ezt 403 `catalog_not_entitled` válaszra fordítja.
- A termékek oldalán az ár melletti mértékegység fordított címkével jelenik meg (hu: „db”); az adat változatlan.

## 2.0.1

- Javítás (Fable K7): a termék létrehozása és visszaállítása a Core `QuotaGate`-jén át fut, így párhuzamos kérések sem lépik túl a `products` limitet; a csomag nélküli bérlő (0 limit) továbbra sem hozhat létre terméket.

## 2.0.0

- Termék, kategória és márka archiválása és visszaállítása (soft delete); az archivált cikkszám és vonalkód foglalt marad; `ProductData::archived`; `ProductArchived` és `ProductRestored` esemény; import `product_archived` hiba; `CatalogDataPurger` a bérlő-purge-hoz.
- A `products` korlát a kézi termékűrlapon és az archivált termék visszaállításán is érvényes (`ProductQuota`); additív szerződések: `ProductIdLookup`, `ProductCategoryCatalog`.
- Termékkép: feltöltés, csere, törlés és kiszolgálás (WebP, három méret, bérlői tárolás); `ProductData::$hasImage`.
- `ProductCatalog::changedSince` és `ProductData::$updatedAt` (additív): kulcslapozott különbség a POS offline terminál katalógus-szinkronjához.
- A képek lemeze az `APP_FILES_DISK` környezeti változóból jön (`catalog.images.disk`, alapérték a `FILESYSTEM_DISK` értéke (éles telepítésben a compose `s3`-ra állítja)); a lemez átbillentése env-csere, a tárolt útvonalak változatlanok ([`docs/operations/app-storage-runbook.md`](../../../docs/operations/app-storage-runbook.md)).

- Katalógus-kiegészítés (`feat/catalog-inventory-completion`): márkák (`catalog_brands`, `catalog_products.brand_id`, kompozit FK, CRUD, audit), ártörténet (`catalog_price_history`, forrásjelölés kézi/import, `ProductPriceChanged` esemény, `GET products/{product}/price-history`), kereső és lapozott terméklista (szűrés márka, kategória, típus, aktív szerint), belső EAN-13 vonalkód-generálás (`catalog_barcode_sequences`, `200` előtag, bérlőnként számláló) és címkenyomtatás (`catalog/Labels`, EAN-13/EAN-8/UPC-A SVG).
- Szerződés (additív): `ProductCatalog::findMany`, `ProductCatalog::search`, `ProductData::$brandId` (záró, alapértékes), `ProductPriceHistory`, `PriceChangeData`, `PriceChangeSource`, `Events\ProductPriceChanged`.
- Termék-CSV import: `brand` mező, `create_missing` opció (hiányzó kategória és márka létrehozása), `unknown_brand` sorhiba; a visszavonás állapota a márkát is tartalmazza.
- Kereskedelmi mezők (additív, nullable): több vonalkód termékenként (`catalog_product_barcodes`, elsődleges + másodlagos, bérlőn belül egyedi GTIN-normalizált kulcs, ellenőrző számjegy figyelmeztetésként), mértékegység (`ProductUnit` alapértékek), nettó és bruttó eladási ár, beszerzési ár (a pénznem legkisebb egységében), ÁFA-kulcs (`vat_rate_code`, a Core `VatRateResolver` kulcsai); nettó–bruttó konzisztencia-ellenőrzés tűréssel.
- Szerződés (additív): `ProductCatalog::findByBarcode`, a `ProductData` új, alapértékes záró mezői (`unit`, `primaryBarcode`, `secondaryBarcodes`, `salePriceNet`, `salePriceGross`, `purchasePriceNet`, `vatRateCode`, `vatRateBasisPoints`, `vatTreatment`).
- Termékűrlap és JSON API: új mezők, hiányzó kulcs = változatlan; hu+en szövegek.
- Termék-CSV import: új mezők (`barcode`, `secondary_barcodes`, `unit`, `sale_price_net`, `sale_price_gross`, `purchase_price_net`, `vat_rate`), sorhibák (`invalid_barcode`, `duplicate_barcode`, `duplicate_barcode_in_file`, `negative_price`, `invalid_price`, `unknown_vat_rate`, `price_vat_mismatch`), `barcode_checksum` figyelmeztetés, `sku_from_barcode` opció.
- Termék-CSV import célpont (`ProductImportTarget`, `import.products` flag, `catalog.products.manage` jogosultság): cikkszám szerinti upsert, kategória név szerint, terméktípus-opció, `products` csomagkorlát, próbafuttatás.
- `Services\ProductWriter`, `ProductRules`, `ProductInputNormalizer`: a termékűrlap és az import közös írási útja és szabálya; az események a commit után mennek ki.
- `ProductCreated` és `ProductUpdated` opcionális `importRunId` paramétert kap (audit: `import_run_id`).
- A termék törlése központi `Services\ProductDeletion` belépési ponton át, sorzárolással és commit utáni, változat-először eseményküldéssel; rollback esetén nincs esemény és audit.
- A termék- és változat-események `afterCommit`-tel a legfelső tranzakció sikeres commitja után mennek ki; külső tranzakció rollbackje esetén nincs esemény vagy audit.
- Tenant-scoped termékváltozatok: termékhez kapcsolt, bérlőn belül egyedi SKU-val rendelkező változatok (méret, szín, aktív), CRUD felület, szerződés, események és audit; a termék törlésekor a változatok eseménye és auditja is elkészül.
- Tenant-scoped kategóriák, termékhez rendelés és kategóriakezelő felület auditnaplózással.
- Termékváz (3.1): `catalog_products` tábla bérlői elkülönítéssel, `Product` modell és `ProductType` (`raw_material`, `semi_finished`, `finished_good`).
- Termékkezelés: `/app/catalog/products` lista és űrlap, létrehozás, módosítás, törlés; `catalog.products.view` és `catalog.products.manage` jogosultság.
- Nyilvános szerződés: `Contracts\Catalog\ProductCatalog`, `ProductData`, `ProductType`.
- Események: `ProductCreated`, `ProductUpdated`, `ProductDeleted`; a modul audit naplóba írja őket.
- `en`/`hu` fordítások.
