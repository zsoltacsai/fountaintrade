# Catalog modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Catalog modulra vonatkozik.

## Felelős

- Ügynök: **Catalog és Import** (a terv 20. pontja). Ág: `module/catalog/<feladat>`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A termékek és a hozzájuk tartozó törzsadatok kezelése: terméktípus (alapanyag, félkész, késztermék), termékváltozatok, kategóriák, később márkák, kép, leírás, ártörténet és ár-validáció, valamint a vonalkód és a címkenyomtatás (Labels almodul). Az import (CSV, XLS, XLSX, importprofilok) külön Import modul, amely erre épül.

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
- A termék írási felülete az Import modul számára (szerződés-igény az Architektnél), amikor az import indul.
- Döntés a `catalog.products` feature flagről: ebben a szeletben nincs flag, mert a funkció a Tulajdonos/Vezető számára teljes, nem félkész; ha a tulajdonos fokozatos bevezetést kér, a flag és a globális flaglistát ellenőrző Core-teszt frissítése külön, az Architekt ágán megy.

## Szerződés-igények

- **Architekt:** az Import modul termék-létrehozásához és -frissítéséhez írási szerződés kell (a mostani `ProductCatalog` csak olvas). Amíg nincs, az import nem tud a Catalogon kívülről terméket létrehozni.

## Átadási napló

Újabb bejegyzés kerüljön legfelülre.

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
