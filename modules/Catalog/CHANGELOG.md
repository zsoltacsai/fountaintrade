# Catalog – változásnapló

## 2.0.0 (fejlesztés alatt)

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
