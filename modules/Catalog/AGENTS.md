# Catalog modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Catalog modulra vonatkozik.

## Felelős

- Ügynök: **Catalog és Import** (a terv 20. pontja). Ág: `module/catalog/<feladat>`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A termékek és a hozzájuk tartozó törzsadatok kezelése: terméktípus (alapanyag, félkész, késztermék), később változatok, kategóriák, márkák, kép, leírás, ártörténet és ár-validáció, valamint a vonalkód és a címkenyomtatás (Labels almodul). Az import (CSV, XLS, XLSX, importprofilok) külön Import modul, amely erre épül.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- Termékváz (3.1): `catalog_products` tábla (`tenant_id` idegen kulcs, bérlőn belüli egyedi `sku`, `name`, `type`, `description`, `active`), `Models\Product` a `BelongsToTenant` traittal.
- Terméktípus: `Contracts\ProductType` (`raw_material`, `semi_finished`, `finished_good`), a modul `lang/{en,hu}/products.php` felirataival.
- Termékkezelés: `/app/catalog/products` alatt lista és űrlap (Inertia `catalog/Products`), létrehozás, módosítás, törlés; JSON-válasz is (`Accept: application/json`).
- Jogosultság: `catalog.products.view` és `catalog.products.manage` (Tulajdonos, Vezető). A Pénztáros és a Könyvelő termékhozzáférése a POS, illetve a riportok szeletével jön.
- Audit: a létrehozás, módosítás és törlés `catalog.product.created` / `.updated` / `.deleted` bejegyzést ír a Core audit naplójába (`RecordProductAudit`).

## Nyilvános szerződések (`src/Contracts`)

- `Contracts\ProductCatalog`: `find(int|string $id): ?ProductData`, `findBySku(string $sku): ?ProductData`; mindig az aktuális bérlőre szűrve, bérlő-kontextus nélkül `MissingTenantContext`.
- `Contracts\ProductData`: `id`, `tenantId`, `sku`, `name`, `type`, `description`, `active`.
- `Contracts\ProductType`: `RawMaterial`, `SemiFinished`, `FinishedGood`; `label()` a fordítási kulcsot oldja fel.

## Kiadott események

- `Events\ProductCreated`, `Events\ProductUpdated`, `Events\ProductDeleted` (`tenantId`, `productId`, `sku`, `name`, `type`, `actorId`, `occurredAt`, `toAuditContext()`): a termék létrehozásakor, módosításakor és törlésekor.

## Figyelt események

- A saját termékeseményeket a `RecordProductAudit` figyeli, és a `Contracts\Audit\AuditLog` szerződésen át a Core audit naplójába ír. Más modul eseményét a modul egyelőre nem figyeli.

## Beállításkulcsok

- Nincs modul-szintű beállítás.

## Táblák

- Előtag: `catalog_`.
- `catalog_products` (`id`, `tenant_id` FK → `tenants` cascade, `sku`, `name`, `type`, `description` nullable, `active` alapból igaz, időbélyegek; egyedi: `tenant_id` + `sku`; index: `tenant_id` + `name`).

## Nyitott feladatok

- Termékváltozatok, kategóriák, márkák, kép, ártörténet és ár-validáció (a terv 3. és 5. pontja).
- Vonalkód (EAN-13) és címkenyomtatás (Labels almodul).
- Keresés és lapozás a terméklistán; a mostani lista a bérlő összes termékét egyszerre tölti be.
- Törölt termék megőrzése (soft delete) és a hivatkozó modulok (készlet, eladás) viselkedése; most a törlés végleges.
- A termék írási felülete az Import modul számára (szerződés-igény az Architektnél), amikor az import indul.
- Döntés a `catalog.products` feature flagről: ebben a szeletben nincs flag, mert a funkció a Tulajdonos/Vezető számára teljes, nem félkész; ha a tulajdonos fokozatos bevezetést kér, a flag és a globális flaglistát ellenőrző Core-teszt frissítése külön, az Architekt ágán megy.

## Szerződés-igények

- **Architekt:** az Import modul termék-létrehozásához és -frissítéséhez írási szerződés kell (a mostani `ProductCatalog` csak olvas). Amíg nincs, az import nem tud a Catalogon kívülről terméket létrehozni.

## Átadási napló

Újabb bejegyzés kerüljön legfelülre.

### 2026-11-30, Claude, Catalog: termékváz (3.1)
- Készült: lásd „Jelenlegi állapot”, „Nyilvános szerződések”, „Kiadott események”, „Táblák”; migráció `2026_11_30_120000_create_catalog_products_table` (expand); a gyökér `composer.json` path-csomagja és `autoload-dev` névtere; `docs/permissions.md` `## catalog` szakasz; a menüpont.
- Kipróbálva: lásd a központi `docs/handoff-log.md` bejegyzését.
- Nincs kipróbálva: böngészős végigjátszás; termékváltozatok és árazás (még nincs); a terméklista nagy adathalmazon (nincs lapozás).
- Következő: termékváltozatok és kategóriák, majd az Inventory és az Import szeletei.
