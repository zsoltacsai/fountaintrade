# Inventory modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak az Inventory modulra vonatkozik.

## Felelős

- Ügynök: **Inventory és Purchasing** (a terv 20. pontja). Ág: `module/inventory/<feladat>`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A készlet és a telephelyek kezelése: telephelyek, készletszintek, készletmozgások, később átvezetés telephelyek között, leltár, alacsony készlet és előrejelzés (a terv 3. pontja). A termékek a Catalog modulban élnek; az Inventory csak a Catalog szerződésein keresztül látja őket.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- Telephelyek (3.4): `inventory_locations` tábla (`tenant_id`, bérlőn belüli egyedi `code`, `name`, cím, `active`), `Models\Location` a `BelongsToTenant` traittal; `/app/inventory/locations` alatt lista és űrlap (Inertia `inventory/Locations`), létrehozás, módosítás, törlés; JSON-válasz is (`Accept: application/json`).
- Készlet (3.4): `inventory_stock_levels` (telephely + termék szinten egy sor) és `inventory_stock_movements` (változhatatlan mozgásnapló); `/app/inventory/stock` oldal telephelyválasztóval, készletszint-listával, a telephely utolsó 20 mozgásával és mozgásrögzítő űrlappal (Inertia `inventory/Stock`).
- Mozgás okai: `Contracts\StockMovementReason` (`receipt`, `issue`, `adjustment`). A `quantity` mindig előjeles mennyiség: a bevételezés pozitív, a kiadás negatív, a korrekció bármelyik irányú. Az űrlapon a kiadás pozitív mennyiséget vár, a vezérlő negálja.
- Elfogadási feltételek (3.4): a bérlő csak a saját telephelyeit, készletszintjeit és mozgásait látja (HTTP és összetett adatbázis FK); a telephely kódja bérlőn belül egyedi, más bérlőnél ismételhető; a Tulajdonos és a Vezető kezelhet, a Pénztáros és a Könyvelő nem; a készlet nem mehet negatívba; minden telephely- és készletváltozás auditált.

## Nyilvános szerződések (`src/Contracts`)

- `Contracts\LocationDirectory`: `find(int|string $id): ?LocationData`, `all(): list<LocationData>`; mindig az aktuális bérlőre szűrve, bérlő-kontextus nélkül `MissingTenantContext`.
- `Contracts\LocationData`: `id`, `tenantId`, `code`, `name`, `addressLine1`, `addressLine2`, `city`, `postalCode`, `active`.
- `Contracts\StockLedger`: `level(locationId, productId): ?StockLevelData`, `levelsAt(locationId): list<StockLevelData>`, `history(locationId, productId, limit = 20): list<StockMovementData>`, `record(StockMovementInput): StockMovementData`; mindig az aktuális bérlőre szűrve, bérlő-kontextus nélkül `MissingTenantContext`.
- `Contracts\StockMovementInput`: `locationId`, `productId`, `quantity` (előjeles, legfeljebb 3 tizedes), `reason`, `note`, `actorId`.
- `Contracts\StockLevelData`: `tenantId`, `locationId`, `productId`, `quantity`, `updatedAt`.
- `Contracts\StockMovementData`: `id`, `tenantId`, `locationId`, `productId`, `quantity`, `reason`, `note`, `actorId`, `occurredAt`.
- `Contracts\StockMovementReason`: `Receipt`, `Issue`, `Adjustment`; `label()` a fordítási kulcsot oldja fel.
- Hibák: `InvalidStockMovement` (nulla mennyiség, rossz irány, rossz formátum), `InsufficientStock` (a készlet negatívba menne), `ProductNotInCatalog` (a termék nem látszik a bérlő katalógusában). Ismeretlen telephelyre `ModelNotFoundException` (404).

## Kiadott események

- `Events\LocationCreated`, `Events\LocationUpdated`, `Events\LocationDeleted` (`tenantId`, `locationId`, `code`, `name`, `active`, `actorId`, `occurredAt`, `toAuditContext()`): a telephely létrehozásakor, módosításakor és törlésekor.
- `Events\StockChanged` (`tenantId`, `locationId`, `productId`, `movementId`, `quantityBefore`, `quantityAfter`, `quantityDelta`, `reason`, `actorId`, `occurredAt`, `toAuditContext()`): minden készletmozgás után, a legfelső tranzakció sikeres commitja után (`afterCommit`); rollback esetén nem megy ki.

## Figyelt események

- A saját eseményeit a `RecordInventoryAudit` figyeli, és a `Contracts\Audit\AuditLog` szerződésen át a Core audit naplójába ír: `inventory.location.created` / `.updated` / `.deleted` (subject: `inventory_location`) és `inventory.stock.changed` (subject: `inventory_stock_movement`, a kontextusban a telephely, a termék és a mennyiségek). Más modul eseményét a modul egyelőre nem figyeli.

## Beállításkulcsok

- Nincs modul-szintű beállítás.

## Táblák

- Előtag: `inventory_`.
- `inventory_locations` (`id`, `tenant_id` FK → `tenants` cascade, `code`, `name`, `address_line1` nullable, `address_line2` nullable, `city` nullable, `postal_code` nullable, `active` alapból igaz, időbélyegek; egyedi: `tenant_id` + `code`, valamint `tenant_id` + `id` a kompozit idegen kulcsokhoz; index: `tenant_id` + `name`).
- `inventory_stock_levels` (`id`, `tenant_id` FK → `tenants` cascade, `location_id`, `product_id`, `quantity` `decimal(12,3)` alapból 0, időbélyegek; egyedi: `tenant_id` + `location_id` + `product_id`; index: `tenant_id` + `product_id`). A `(tenant_id, location_id)` kompozit FK a `inventory_locations` `(tenant_id, id)` kulcsára mutat, `RESTRICT` törléssel.
- `inventory_stock_movements` (`id`, `tenant_id` FK → `tenants` cascade, `location_id`, `product_id`, `quantity` `decimal(12,3)` előjeles, `reason` 32, `note` nullable, `actor_id` nullable, időbélyegek; index: `tenant_id` + `location_id` + `product_id` + `created_at` (`inventory_stock_movements_level_index`) és `tenant_id` + `created_at`). A `(tenant_id, location_id)` kompozit FK szintén `RESTRICT`.
- **Nincs adatbázis-szintű idegen kulcs a `catalog_products`-ra**: a modulhatár miatt a termék létezését a `Contracts\ProductCatalog` szerződés ellenőrzi íráskor; a törölt termék mozgásai megmaradnak, a listák a szerződésen oldják fel a terméknevet (hiányzó terméknél az azonosító látszik).

## Döntések

- A mennyiség `decimal(12,3)`, a szerződésben és a felületen szövegként; a számítás ezredrészben, egész számmal történik (`Services\Quantity`), így nincs lebegőpontos hiba.
- A készlet nem mehet negatívba; a negatívba menő mozgás `InsufficientStock` hibát ad (a vezérlő validációs hibává alakítja). Ez szándékos első döntés; ha a kassza később negatív készletet enged, a szerződés és a szabály egy helyen (`EloquentStockLedger`) módosul.
- A mozgásnapló változhatatlan: nincs módosító és törlő végpont. A telephely nem törölhető, ha van mozgása (a vezérlő 409/422-t ad, az adatbázis `RESTRICT`-je is véd); helyette inaktiválható.
- A készletszint-sor a mozgás rögzítésekor jön létre (`insertOrIgnore`, majd `lockForUpdate`), így párhuzamos mozgásoknál is egy soron szerializálódik.
- **Jogosultság (ideiglenes):** ebben a szeletben a modul nem deklarál saját jogosultságot, a végpontok a `catalog.products.view` / `catalog.products.manage` jogosultságot használják. Ennek oka, hogy a saját `inventory.*` jogosultságokhoz a `docs/permissions.md` sora és a modul HTTP-mátrix tesztje kötelező (a Core `PermissionMatrixTest` kikényszeríti), az pedig a következő szelet feladata. A saját jogosultságok bevezetésekor a Gate-ek és a menüpontok egy helyen váltanak.
- Nincs feature flag: a funkció a Tulajdonos/Vezető számára teljes, nem félkész (a Catalog döntésével egyezően).

## Nyitott feladatok

- Saját `inventory.*` jogosultságok, `docs/permissions.md` sorok és a modul HTTP-mátrix tesztje (Architekt/Inventory, következő szelet).
- Átvezetés telephelyek között (`stock_transfers`), leltár (`stock_takes`), alacsony készlet és előrejelzés (a terv 3. pontja).
- A készletlista lapozása és szűrése; most a telephely összes készletszintjét és az utolsó 20 mozgást tölti be, a termékneveket szerződésenként oldja fel (N+1 a szerződésen; nagy listához a Catalog olvasási szerződésének bővítése kell).
- Készletmozgás a termék neve/sku szerinti kereséssel a nyers cikkszám helyett; vonalkód-beolvasás a későbbi MobileCount szelettel.
- A készlethelyesbítés abszolút értékkel (leltári eredmény) a mostani előjeles korrekció helyett.

## Szerződés-igények

- **Catalog (Architekt):** a készletlistához lapozott, több terméket egy lekérdezéssel visszaadó olvasási szerződés (a mostani `ProductCatalog` csak egyedi `find`/`findBySku`), hogy a terméknevek feloldása ne N+1 legyen.
- **Architekt:** a `stock_transfers` és `stock_takes` szelethez a Core-ban nincs teendő; a Catalog termék-életciklusára viszont kell egy jelzés (esemény), ha a törölt termék készletét is kezelni kell.

## Átadási napló

Újabb bejegyzés kerülj felülre.

### 2026-11-30, Claude, telephelyek és készletmozgások (3.4)
- Készült: az Inventory modul váza (path-csomag, provider, útvonalak, fordítások, migrációk); `inventory_locations`, `inventory_stock_levels`, `inventory_stock_movements`; `Location`, `StockLevel`, `StockMovement` modellek; `LocationDirectory`, `StockLedger` szerződések és DTO-k; `StockMovementReason`; `Quantity` ezredrész-számítás; telephely- és készlet-események, `StockChanged` commit után; auditnaplózás; `/app/inventory/locations` és `/app/inventory/stock` oldalak; menüpontok; gyökér `composer.json` path-csomag és `autoload-dev`.
- Döntés: a készlet nem negatív; a mozgásnapló változhatatlan; a telephely mozgás mellett nem törölhető; nincs adatbázis-FK a Catalogra; ideiglenesen a `catalog.products.*` jogosultság érvényes (a saját `inventory.*` jogosultság és a mátrix teszt a következő szelet).
- Kipróbálva: `php artisan route:list --path=app/inventory` (6 útvonal), `wayfinder:generate` (a frontend importjai), `composer update fountaintrade/module-inventory`; a teljes tesztkészlet ebben a feladatban nem futott, tesztfájl nem készült.
- Nincs kipróbálva: a teljes tesztkészlet és a helyi CI, a böngészős működés (űrlapok, telephelyváltás), a MariaDB-s migráció lefutása éles sémán, a GitHub `CI Gate`.
- Következő: saját jogosultságok és mátrix teszt, majd átvezetés és leltár.
