# Catalog modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/Catalog/AGENTS.md`](../../../modules/Catalog/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- Termékváz (3.1): `catalog_products` tábla (`tenant_id` idegen kulcs, bérlőn belüli egyedi `sku`, `name`, `type`, `description`, `active`), `Models\Product` a `BelongsToTenant` traittal.
- Terméktípus: `Contracts\ProductType` (`raw_material`, `semi_finished`, `finished_good`), a modul `lang/{en,hu}/products.php` felirataival.
- Termékkezelés: `/app/catalog/products` alatt lista és űrlap (Inertia `catalog/Products`), létrehozás, módosítás, törlés; JSON-válasz is (`Accept: application/json`).
- Kategóriák: `/app/catalog/categories` alatt tenant-scoped lista, létrehozás, módosítás és törlés; egy termék egy kategóriához tartozhat, törléskor kategória nélkül marad.
- Termékváltozatok: `/app/catalog/products/{product}/variants` alatt a termék változatainak listája, létrehozása, módosítása és törlése; a változat a termékhez tartozik, bérlőn belül egyedi `sku`-val, opcionális mérettel és színnel. A termék típusát és alapadatait nem duplikálja.
- Elfogadási feltételek (3.2): a bérlő csak a saját kategóriáit látja és kezeli (HTTP és összetett adatbázis FK); az azonos nevű kategória másik bérlőnél megengedett, azonos bérlőnél tiltott; a Tulajdonos és Vezető kezelheti, a Pénztáros és Könyvelő nem; a termékhez rendelés listában és szerződésben visszaolvasható; törlés után a termék kategória nélkül marad; minden kategória-módosítás auditált.
- Elfogadási feltételek (3.3): a bérlő csak a saját termékeinek változatait látja és kezeli (HTTP és összetett adatbázis FK); a változat SKU-ja bérlőn belül egyedi, más bérlőnél ismételhető; a Tulajdonos és Vezető kezelheti, a Pénztáros és Könyvelő nem; a változat szerződésből és listából visszaolvasható; minden változat-módosítás auditált; a termék törlésekor minden változat `ProductVariantDeleted` eseménye és auditbejegyzése is elkészül.
- Jogosultság: `catalog.products.view` és `catalog.products.manage` (Tulajdonos, Vezető), a termékekre, változatokra és kategóriákra együtt. A Pénztáros és a Könyvelő termékhozzáférése a POS, illetve a riportok szeletével jön.
- Jogosultsági mátrix: mindkét jogosultsággal a Tulajdonos és a Vezető listázhat és kezelhet; a Pénztáros és a Könyvelő egyik műveletet sem végezheti. A HTTP-mátrix teszt a kategóriavégpontokon is ellenőrzi a szerepköröket.
- Audit: a termékek létrehozása, módosítása és törlése `catalog.product.created` / `.updated` / `.deleted`, a változatoké `catalog.product_variant.created` / `.updated` / `.deleted` bejegyzést ír a Core audit naplójába (`RecordProductAudit`). A termék törlése a `Services\ProductDeletion` belépési ponton át, tranzakcióban fut: a termék- és a változatsorok zárolva, a változat-pillanatkép a tranzakción belül készül, és a termék- és változat-események a `ProductDeleted`-del együtt csak a legfelső tranzakció sikeres commitja után mennek ki; külső tranzakció rollbackje esetén sem esemény, sem audit nem keletkezik.

## Nyilvános szerződések (`src/Contracts`)

- `Contracts\ProductCatalog`: `find(int|string $id): ?ProductData`, `findBySku(string $sku): ?ProductData`; mindig az aktuális bérlőre szűrve, bérlő-kontextus nélkül `MissingTenantContext`.
- `Contracts\ProductData`: `id`, `tenantId`, `sku`, `name`, `type`, `description`, `active`, `categoryId`.
- `Contracts\ProductVariantCatalog`: `find(int|string $id): ?ProductVariantData`, `findBySku(string $sku): ?ProductVariantData`, `forProduct(int|string $productId): list<ProductVariantData>`; mindig az aktuális bérlőre szűrve, bérlő-kontextus nélkül `MissingTenantContext`. A termék- és a változat-SKU külön névtérben él, a termék `findBySku` nem keres változatot.
- `Contracts\ProductVariantData`: `id`, `tenantId`, `productId`, `sku`, `name`, `size`, `color`, `active`.
- `Contracts\ProductType`: `RawMaterial`, `SemiFinished`, `FinishedGood`; `label()` a fordítási kulcsot oldja fel.

## Kiadott események

- `Events\ProductCreated`, `Events\ProductUpdated`, `Events\ProductDeleted` (`tenantId`, `productId`, `sku`, `name`, `type`, `actorId`, `occurredAt`, `toAuditContext()`): a termék létrehozásakor, módosításakor és törlésekor.
- `Events\ProductVariantCreated`, `Events\ProductVariantUpdated`, `Events\ProductVariantDeleted` (`tenantId`, `productId`, `variantId`, `sku`, `name`, `size`, `color`, `active`, `actorId`, `occurredAt`, `toAuditContext()`): a változat létrehozásakor, módosításakor és törlésekor.

## Figyelt események

- A saját termékeseményeket a `RecordProductAudit` figyeli, és a `Contracts\Audit\AuditLog` szerződésen át a Core audit naplójába ír. Más modul eseményét a modul egyelőre nem figyeli.

## Beállításkulcsok

- Nincs modul-szintű beállítás.

## Táblák

- Előtag: `catalog_`.
- `catalog_products` (`id`, `tenant_id` FK → `tenants` cascade, `sku`, `name`, `type`, `description` nullable, `active` alapból igaz, időbélyegek; egyedi: `tenant_id` + `sku`; index: `tenant_id` + `name`).
- `catalog_categories` (`id`, `tenant_id` FK → `tenants` cascade, `name`; egyedi: `tenant_id` + `name`, valamint `tenant_id` + `id` a kompozit idegen kulcshoz; index: `tenant_id` + `created_at`). A `catalog_products` `(tenant_id, category_id)` nullable kompozit FK-val kapcsolódik, így adatbázis-szinten is csak azonos bérlő kategóriája rendelhető hozzá.
- `catalog_product_variants` (`id`, `tenant_id` FK → `tenants` cascade, `product_id`, `sku`, `name`, `size` nullable, `color` nullable, `active` alapból igaz, időbélyegek; egyedi: `tenant_id` + `sku`; index: `tenant_id` + `product_id`). A `(tenant_id, product_id)` kompozit FK a `catalog_products` `(tenant_id, id)` egyedi kulcsára mutat, így adatbázis-szinten is csak azonos bérlő termékéhez tartozhat; a termék törléskor a változatai is törlődnek (cascade).
- Migrációs sorrend: a `2026_11_30_140000` egyedi kulcsa a `2026_11_30_140100` kompozit FK előfeltétele. A migrációk csak a normál fordított sorrendben (140100 → 140000) göngyölhetők vissza; a 140000 önálló rollbackje a függő FK miatt nem támogatott használat.

## Nyitott feladatok

- Márkák, kép, ártörténet és ár-validáció (a terv 3. és 5. pontja).
- Vonalkód (EAN-13) és címkenyomtatás (Labels almodul).
- Keresés és lapozás a terméklistán; a mostani lista a bérlő összes termékét egyszerre tölti be.
- Törölt termék megőrzése (soft delete) és a hivatkozó modulok (készlet, eladás) viselkedése; most a törlés végleges.
- A termék írási felülete az Import modul számára (szerződés-igény az Architektnél), amikor az import indul. Terv: [`import-module-design.md`](../../import-module-design.md), 6. pont (`ProductWriter` kivonása, `ProductImportTarget`, kategória név szerint, `products` korlát létrehozáskor; az I4 szelet).
- Döntés a `catalog.products` feature flagről: ebben a szeletben nincs flag, mert a funkció a Tulajdonos/Vezető számára teljes, nem félkész; ha a tulajdonos fokozatos bevezetést kér, a flag és a globális flaglistát ellenőrző Core-teszt frissítése külön, az Architekt ágán megy.
