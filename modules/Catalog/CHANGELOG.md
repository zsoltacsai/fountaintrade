# Catalog – változásnapló

## 2.0.0 (fejlesztés alatt)

- Tenant-scoped kategóriák, termékhez rendelés és kategóriakezelő felület auditnaplózással.
- Termékváz (3.1): `catalog_products` tábla bérlői elkülönítéssel, `Product` modell és `ProductType` (`raw_material`, `semi_finished`, `finished_good`).
- Termékkezelés: `/app/catalog/products` lista és űrlap, létrehozás, módosítás, törlés; `catalog.products.view` és `catalog.products.manage` jogosultság.
- Nyilvános szerződés: `Contracts\Catalog\ProductCatalog`, `ProductData`, `ProductType`.
- Események: `ProductCreated`, `ProductUpdated`, `ProductDeleted`; a modul audit naplóba írja őket.
- `en`/`hu` fordítások.
