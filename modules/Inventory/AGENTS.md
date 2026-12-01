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
- Mozgás okai: `Contracts\StockMovementReason` (`receipt`, `issue`, `adjustment`). A `quantity` mindig előjeles mennyiség: a bevételezés pozitív, a kiadás negatív, a korrekció bármelyik irányú. Az űrlapon a kiadás pozitív mennyiséget vár, a vezérlő negálja. A mennyiségbevitel vesszős (`1,5`) és pontos (`1.5`) tizedesjelet is elfogad, a vezérlő pontosra normalizálja.
- Súgó (F5): `/app/inventory/help` oldal (Inertia `inventory/Help`, `HelpController::show`) a telephelyek, a készletmozgások, a mennyiségi szabályok, a jogosultságok és a tipikus elutasítások leírásával, `en` és `hu` nyelven; elérhető a menüből és a telephely- és készletoldal „Súgó” gombjáról. A Core központi súgója még nincs, ezért a modul saját oldalt ad; amikor a Core súgó elkészül, ez az oldal oda költözhet. Új jogosultság nincs hozzá: a `inventory.locations.view` vagy `inventory.stock.view` valamelyike elég.
- Csak aktív telephely választható a készletoldalon, és csak aktív telephelyre rögzíthető mozgás (`InactiveLocation` → 422). A készletoldal a kért inaktív telephely helyett az első aktívra esik vissza; ha nincs aktív telephely, erre külön szöveg figyelmeztet.
- Elfogadási feltételek (3.4): a bérlő csak a saját telephelyeit, készletszintjeit és mozgásait látja (HTTP és összetett adatbázis FK); a telephely kódja bérlőn belül egyedi, más bérlőnél ismételhető; a Tulajdonos és a Vezető kezelhet, a Pénztáros és a Könyvelő nem; a készlet nem mehet negatívba és nem lépheti túl a `decimal(12,3)` tartományát; minden telephely- és készletváltozás auditált.
- Jogosultság: `inventory.locations.view` / `.manage` és `inventory.stock.view` / `.manage`; a mátrix a `docs/permissions.md` `## inventory` szakaszában, a HTTP-cellákat a modul `tests/Authorization/PermissionMatrixTest` ellenőrzi. A Pénztárosnak ebben a szeletben nincs Inventory-jogosultsága (a Core jogosultság-alapvonala ma azt várja, hogy a Pénztárosnak ne legyen bérlői jogosultsága); a kassza készletnézete a POS szelettel, a Core-alapvonal frissítésével együtt jön.

## Nyilvános szerződések (`src/Contracts`)

- `Contracts\LocationDirectory`: `find(int|string $id): ?LocationData`, `all(): list<LocationData>`; mindig az aktuális bérlőre szűrve, bérlő-kontextus nélkül `MissingTenantContext`.
- `Contracts\LocationData`: `id`, `tenantId`, `code`, `name`, `addressLine1`, `addressLine2`, `city`, `postalCode`, `active`.
- `Contracts\StockLedger`: `level(locationId, productId): ?StockLevelData`, `levelsAt(locationId): list<StockLevelData>`, `history(locationId, productId, limit = 20): list<StockMovementData>`, `record(StockMovementInput): StockMovementData`; mindig az aktuális bérlőre szűrve, bérlő-kontextus nélkül `MissingTenantContext`.
- `Contracts\StockMovementInput`: `locationId`, `productId`, `quantity` (előjeles, legfeljebb 3 tizedes), `reason`, `note`, `actorId`.
- `Contracts\StockLevelData`: `tenantId`, `locationId`, `productId`, `quantity`, `updatedAt`.
- `Contracts\StockMovementData`: `id`, `tenantId`, `locationId`, `productId`, `quantity`, `reason`, `note`, `actorId`, `occurredAt`.
- `Contracts\StockMovementReason`: `Receipt`, `Issue`, `Adjustment`; `label()` a fordítási kulcsot oldja fel.
- Hibák: `InvalidStockMovement` (nulla mennyiség, rossz irány, rossz formátum), `InsufficientStock` (a készlet negatívba menne), `StockQuantityOverflow` (a készlet túllépné a `decimal(12,3)` tartományát), `InactiveLocation` (inaktív telephelyre nem megy mozgás), `ProductNotInCatalog` (a termék nem látszik a bérlő katalógusában). Ismeretlen telephelyre `ModelNotFoundException` (404).

## Kiadott események

- `Events\LocationCreated`, `Events\LocationUpdated`, `Events\LocationDeleted` (`tenantId`, `locationId`, `code`, `name`, `active`, `actorId`, `occurredAt`, `toAuditContext()`): a telephely létrehozásakor, módosításakor és törlésekor, a legfelső tranzakció sikeres commitja után (`afterCommit`); rollback esetén nem mennek ki.
- `Events\StockChanged` (`tenantId`, `locationId`, `productId`, `movementId`, `quantityBefore`, `quantityAfter`, `quantityDelta`, `reason`, `actorId`, `occurredAt`, `toAuditContext()`): minden készletmozgás után, szintén a legfelső tranzakció sikeres commitja után; rollback esetén nem megy ki.

## Figyelt események

- A saját eseményeit a `RecordInventoryAudit` figyeli, és a `Contracts\Audit\AuditLog` szerződésen át a Core audit naplójába ír: `inventory.location.created` / `.updated` / `.deleted` (subject: `inventory_location`) és `inventory.stock.changed` (subject: `inventory_stock_movement`, a kontextusban a telephely, a termék és a mennyiségek). Más modul eseményét a modul egyelőre nem figyeli.

## Beállításkulcsok

- Nincs modul-szintű beállítás.

## Táblák

- Előtag: `inventory_`.
- `inventory_locations` (`id`, `tenant_id` FK → `tenants` cascade, `code`, `name`, `address_line1` nullable, `address_line2` nullable, `city` nullable, `postal_code` nullable, `active` alapból igaz, időbélyegek; egyedi: `tenant_id` + `code`, valamint `tenant_id` + `id` a kompozit idegen kulcsokhoz; index: `tenant_id` + `name`).
- `inventory_stock_levels` (`id`, `tenant_id` FK → `tenants` cascade, `location_id`, `product_id`, `quantity` `decimal(12,3)` alapból 0, időbélyegek; egyedi: `tenant_id` + `location_id` + `product_id`; index: `tenant_id` + `product_id`). A `(tenant_id, location_id)` kompozit FK a `inventory_locations` `(tenant_id, id)` kulcsára mutat, `RESTRICT` törléssel.
- `inventory_stock_movements` (`id`, `tenant_id` FK → `tenants` cascade, `location_id`, `product_id`, `quantity` `decimal(12,3)` előjeles, `reason` 32, `note` nullable, `actor_id` nullable, időbélyegek). Indexek a tényleges lekérdezésekhez igazítva: `inventory_stock_movements_level_index` (`tenant_id`, `location_id`, `product_id`, `id`) a termék-történethez és `inventory_stock_movements_location_index` (`tenant_id`, `location_id`, `id`) a telephely utolsó mozgásaihoz; mindkét lekérdezés `ORDER BY id DESC`, így az index és a rendezés egyezik. A `(tenant_id, location_id)` kompozit FK szintén `RESTRICT`.
- **Nincs adatbázis-szintű idegen kulcs a `catalog_products`-ra**: a modulhatár miatt a termék létezését a `Contracts\ProductCatalog` szerződés ellenőrzi íráskor; a törölt termék mozgásai megmaradnak, a listák a szerződésen oldják fel a terméknevet (hiányzó terméknél az azonosító látszik).

## Döntések

- A mennyiség `decimal(12,3)`, a szerződésben és a felületen szövegként; a számítás ezredrészben, egész számmal történik (`Services\Quantity`), így nincs lebegőpontos hiba. A tartomány felső határa `999 999 999.999`; az ezt túllépő mozgás `StockQuantityOverflow`, nem SQL-hiba.
- A készlet nem mehet negatívba; a negatívba menő mozgás `InsufficientStock` hibát ad (a vezérlő validációs hibává alakítja). Ez szándékos első döntés; ha a kassza később negatív készletet enged, a szerződés és a szabály egy helyen (`EloquentStockLedger`) módosul.
- **Párhuzamos mozgások:** a készletszint sorát egyetlen atomi `upsert` hozza létre vagy zárja (MariaDB `INSERT … ON DUPLICATE KEY UPDATE`), majd `lockForUpdate` olvassa; a tranzakció három próbálkozást kap (`transaction($callback, 3)`). A zárási sorrend mindenhol **telephely → készletszint**, így a mozgás és a telephely törlése nem keresztezheti egymást. A tesztek a meglévő soros (upsert-update) ágat fedik; valódi, két kapcsolaton futó párhuzamossági teszt nincs.
- A telephely törlése tranzakcióban, a telephely sorának `lockForUpdate` zárása mellett ellenőrzi a mozgásokat, és a `RESTRICT` FK ütközését is 409-re fordítja; mozgás mellett a telephely nem törölhető, helyette inaktiválható. A készletszint-sor is blokkolja a törlést (az FK miatt), ezért az üzenet semleges készletadat-szöveg (`has_stock_data`), nem csak mozgásra utal.
- A telephely-kód egyedisége a kérésvalidáción túl az adatbázis egyedi indexén is nyugszik; versenyhelyzetben (`SQLSTATE 23…`) a vezérlő létrehozáskor és módosításkor 422-es `code` validációs hibát ad, nem 500-at.
- A mozgásnapló változhatatlan: nincs módosító és törlő végpont.
- A termék- és telephely-hibák (`ProductNotInCatalog`, `InactiveLocation`, `StockQuantityOverflow`, `InvalidStockMovement`, `InsufficientStock`) a HTTP rétegben 422-es validációs hibák; a szerződés szintjén domain kivételek.
- Nincs feature flag: a funkció a Tulajdonos/Vezető számára teljes, nem félkész (a Catalog döntésével egyezően).

## Nyitott feladatok

- **Bérlő törlése/purge:** a `tenants` törlése kaszkádol a telephelyekre, de az `inventory_stock_levels` / `inventory_stock_movements` `RESTRICT` FK-ja megakadályozza a telephely kaszkád törlését, ha még van készlet vagy mozgás. A Core-ban ma nincs bérlő-purge parancs (a bérlő soft delete), ezért ez még nem él; ha purge készül, annak előbb a készlet- és mozgássorokat kell törölnie (vagy a két FK-t cascade-re kell váltani, tudatos adatvesztéssel). Ezt a Core/Architekt purge szeletében kell rendezni.
- Átvezetés telephelyek között (`stock_transfers`), leltár (`stock_takes`), alacsony készlet és előrejelzés (a terv 3. pontja).
- A készletlista lapozása és szűrése; most a telephely összes készletszintjét és az utolsó 20 mozgást tölti be, a termékneveket szerződésenként oldja fel (N+1 a szerződésen; nagy listához a Catalog olvasási szerződésének bővítése kell).
- Készletmozgás a termék neve/sku szerinti kereséssel a nyers cikkszám helyett; vonalkód-beolvasás a későbbi MobileCount szelettel.
- A készlethelyesbítés abszolút értékkel (leltári eredmény) a mostani előjeles korrekció helyett.
- Valódi párhuzamossági teszt (két kapcsolat, versenyző mozgás) a készletszint upsert és a telephely törlése közé.
- **F2 (böngészős végigjátszás): lezárva.** A Playwright E2E (`e2e/playwright.config.ts`, `e2e/specs/inventory.spec.ts`, `npm run e2e`) a `main` beolvasztása után chromiumon és firefoxon zöld a helyi stacken; a parancs, a környezet és a poll-számok a központi naplóban vannak. A korábbi megszakadás a teszt várakozásából eredt (4 s rövidebb volt a terhelt gépen mért válaszidőnél), nem alkalmazáshiba: a POST a szerveren végbement, csak a böngésző kérése szakadt meg. A spec ezért nem küld újra, hanem reloaddal pollozza a szerver állapotát.

## Szerződés-igények

- **Catalog (Architekt):** a készletlistához lapozott, több terméket egy lekérdezéssel visszaadó olvasási szerződés (a mostani `ProductCatalog` csak egyedi `find`/`findBySku`), hogy a terméknevek feloldása ne N+1 legyen.
- **Architekt:** bérlő-purge esetén a készlet- és mozgássorok törlési sorrendje (lásd „Nyitott feladatok”); a `stock_transfers` és `stock_takes` szelethez a Core-ban nincs más teendő, de a Catalog termék-életciklusára kell egy jelzés (esemény), ha a törölt termék készletét is kezelni kell.

## Átadási napló

Újabb bejegyzés kerülj felülre.

### 2026-12-01, Claude, a main beolvasztása és az F2 lezárása
- Készült:
  - A #44 (Customers) mainbe olvadása (`6f98015`) után a #43 ág konfliktusának feloldása (`835be56`): `AGENTS.md`, `composer.json`, `composer.lock`, `docs/handoff-log.md`, `docs/permissions.md`, `AppSidebar.vue` – mindkét fél változása megmaradt, a main-oldali 39 fájl hiánytalanul bejött; force-push nem történt.
  - Az E2E spec (`e2e/specs/inventory.spec.ts`) átalakítása: a POST után nem küld újra, hanem reloaddal pollozza a szerver állapotát (20 × 3 s), és naplózza a poll sorszámát. Az újrapróbáló hurok korábban duplán alkalmazta a mozgást, ezért lett a várt 3 helyett 1.
- Kipróbálva:
  - Playwright E2E a helyi stacken (`http://localhost:23430`, demo manager), a mergelt kódon: **2/2 zöld – chromium 2,6 perc, firefox 1,8 perc**, a lépések a poll 1–2 alatt látszottak.
  - A teljes helyi CI és a GitHub `CI Gate` a központi napló bejegyzésében (1037 teszt, 7/7 zöld).
- Nincs kipróbálva: az E2E a CI runneren; éles séma; nagy adathalmaz.
- Utólag: a #43 PR a `835be56` headen beolvadt a mainbe (`ad377d8`); ez a naplóbejegyzés és az E2E-poll javítás külön követő PR-ban megy. Utána átvezetés (`stock_transfers`) és leltár (`stock_takes`).

### 2026-11-30, Claude, felhasználói súgó (F5) és Playwright E2E (F2)
- Készült:
  - **Súgóoldal:** `/app/inventory/help` (`HelpController::show`, Inertia `inventory/Help`), `en`/`hu` tartalommal: első lépések, telephelyek, készletmozgások, mennyiségi szabályok (három tizedes, vessző/pont, nincs negatív, felső határ), jogosultságok és tipikus elutasítások. A menü új „Súgó” pontja és a telephely- és készletoldal „Súgó” gombja nyitja; a hozzáférés a `inventory.locations.view` vagy `inventory.stock.view` valamelyikéhez kötött.
  - **Playwright E2E:** `e2e/playwright.config.ts` (chromium és firefox, `E2E_BASE_URL`, `E2E_EMAIL`, `E2E_PASSWORD`, `E2E_PRODUCT_SKU`), `e2e/specs/inventory.spec.ts` (bejelentkezés, telephely létrehozása, bevételezés, kiadás, elutasított kiadás, súgó megnyitása), `npm run e2e`, `@playwright/test` dev-függőség, `e2e/.results` a `.gitignore`-ban.
- Kipróbálva:
  - `docker compose run --rm test php artisan test modules/Inventory/tests --compact` – **64 teszt / 220 assertion** zöld (a három új súgóteszttel).
  - `docker compose run --rm ci` – lásd a központi napló bejegyzését (a súgóoldallal együtt).
  - Playwright E2E a helyi Docker stacken (`http://localhost:23430`, demo manager): a bejelentkezés, a telephely létrehozása és a bevételezés a szerveren végbement (a telephely- és mozgássorok létrejöttek), de a böngésző a POST utáni Inertia-követést megszakította (nginx `499`), ezért a készletoldal nem frissült a várt időn belül; a host CPU 100%-on futott (másik worktree stackje), a kéréslatencia 2–10 s. A futás nem zöld, a hiba a környezethez kötött.
- Nincs kipróbálva: az E2E zöld futása terheletlen gépen/CI runneren; böngészős kézi végigjátszás; éles séma; a GitHub `CI Gate`.
- Következő: az E2E futtatása terheletlen környezetben (F2 lezárása), utána átvezetés (`stock_transfers`) és leltár (`stock_takes`).

### 2026-11-30, Claude, QA második kör: esemény-, FK- és kód-verseny tesztek
- Készült:
  - `InventoryEventTest` `Event::fake()`-kel, tranzakció nélküli `DatabaseTruncation` teszttel bizonyítja: külső tranzakció alatt nincs esemény (`assertNotDispatched`), a legfelső commit után pontosan egy (`assertDispatchedTimes`); rollbackkor nincs esemény, mozgás/napló, audit sem marad. A meglévő, valódi listenerekkel futó tesztek továbbra is az audit sorokat ellenőrzik.
  - A telephely törlésének FK-ága közvetlenül tesztelt (csak készletszint-sor, mozgás nélkül): a `RESTRICT` miatt 409, az üzenet semleges készletadat-szöveg (`has_stock_data`, en/hu), nem csak mozgásra utal.
  - A telephely-kód versenyhelyzetes ütközése (`SQLSTATE 23…`) létrehozáskor és módosításkor 422-es `code` validációs hiba (`assertLocationCodeIsFree`); a `Rule::unique` mellett az adatbázis-index a második védvonal.
  - A receipt-teszt neve pontosan azt mondja, amit állít (`…movement and the level`); az auditot külön, commit után futó teszt fedi.
- Kipróbálva: fókuszált `modules/Inventory/tests` – **61 teszt / 209 assertion**; `docker compose run --rm ci` – **984 teszt / 5244 assertion**, Pint, i18n 780 kulcs, PHPStan + phpat 0 hiba, `vite build`, `vp check`, `vue-tsc`, shellcheck + 89 bats; `scripts/ci-compat.sh` – az előző kiadás (`e855228`) **915 teszt / 5010 assertion** az új sémán, nincs új contract-migráció.
- Nincs kipróbálva: F2 böngészős végigjátszás (nyitott), F5 súgó (a Core súgója előtt tartozás), éles séma, a GitHub `CI Gate`.
- Következő: a PR `CI Gate`-je és QA; utána átvezetés (`stock_transfers`) és leltár (`stock_takes`).

### 2026-11-30, Claude, QA-javítás, saját jogosultságok és tesztek (3.4)
- Kiindulás: a #43 PR `19aaa59` headje, független QA-findings; ugyanebben a worktree-ben.
- Készült:
  - **Párhuzamosság:** az `insertOrIgnore` + `lockForUpdate` helyett atomi, sorzáró `upsert` a készletszinten, három próbálkozásos tranzakció, egységes zárási sorrend (telephely → készletszint). A telephely törlése ugyanebben a sorrendben, `lockForUpdate`-dal ellenőriz, és a `RESTRICT` FK ütközését (SQLSTATE `23…`) 409-re fordítja, nem 500-ra.
  - **Események:** a `LocationCreated` / `LocationUpdated` / `LocationDeleted` is `afterCommit`-tel megy ki, mint a `StockChanged`; rollback esetén nincs esemény és audit.
  - **Inaktív telephely:** nem választható a készletoldalon, a kért inaktív helyett az első aktívra esik vissza, és mozgás csak aktív telephelyre megy (`InactiveLocation` → 422); új `no_active_locations` szöveg en/hu.
  - **Domain hibák:** `ProductNotInCatalog`, `StockQuantityOverflow` (a `decimal(12,3)` felső határa felett) és `InvalidStockMovement` a HTTP rétegben 422-es validációs hiba; a `getMessage()` nem kerül a HTTP rétegbe (SourceHygiene).
  - **Index/lekérdezés:** a mozgásindexek a tényleges lekérdezésekhez igazodnak (`…level_index`: tenant + telephely + termék + id; `…location_index`: tenant + telephely + id), a rendezés mindenhol `id DESC`.
  - **Vesszős mennyiség:** a `1,5` bevitelt a kérésnormalizálás `1.5`-re alakítja, a felület szövege mindkét nyelven jelzi.
  - **Jogosultságok:** saját `inventory.locations.view/manage` és `inventory.stock.view/manage` a `module.json`-ban, `docs/permissions.md` `## inventory` szakasz, HTTP-mátrix teszt; a Gate-ek és a menüpontok átálltak. A Pénztáros ebben a szeletben szándékosan nem kap Inventory-jogot, mert a Core jogosultság-alapvonala ma üres jogosultságot vár tőle; a kassza készletnézete a POS szelettel jön.
  - **Tesztek:** `InteractsWithInventoryTenants` segéd, helyszín-kezelés és bérlői izoláció (HTTP), készletmozgás (HTTP), szerződés (`StockLedger`, `LocationDirectory`), esemény/audit `DatabaseTruncation`-nel (rollback és commit), jogosultsági mátrix (4 × 4 cella).
- Kipróbálva:
  - Fókuszált: `docker compose run --rm test php artisan test modules/Inventory/tests --compact` – **54 teszt** zöld.
  - `docker compose run --rm ci`: zöld – Pint, `ft:i18n:check` 780 kulcs (en, hu), PHPStan + phpat 0 hiba, PHPUnit **977 teszt / 5219 assertion**, `vite build`, `vp check` (116 fájl formázva, 103 lint), `vue-tsc`, shellcheck + bats.
- Nincs kipróbálva: valódi, két kapcsolaton futó párhuzamossági teszt (a meglévő soros upsert-ág van tesztelve); böngészős végigjátszás; éles séma; a GitHub `CI Gate`; bérlő-purge (lásd a nyitott feladatot).
- Következő: a PR `CI Gate`-je és QA; utána átvezetés (`stock_transfers`) és leltár (`stock_takes`).

### 2026-11-30, Claude, telephelyek és készletmozgások (3.4)
- Készült: az Inventory modul váza (path-csomag, provider, útvonalak, fordítások, migrációk); `inventory_locations`, `inventory_stock_levels`, `inventory_stock_movements`; `Location`, `StockLevel`, `StockMovement` modellek; `LocationDirectory`, `StockLedger` szerződések és DTO-k; `StockMovementReason`; `Quantity` ezredrész-számítás; telephely- és készlet-események, `StockChanged` commit után; auditnaplózás; `/app/inventory/locations` és `/app/inventory/stock` oldalak; menüpontok; gyökér `composer.json` path-csomag és `autoload-dev`.
- Döntés: a készlet nem negatív; a mozgásnapló változhatatlan; a telephely mozgás mellett nem törölhető; nincs adatbázis-FK a Catalogra.
- Kipróbálva: `php artisan route:list --path=app/inventory` (6 útvonal), `wayfinder:generate` (a frontend importjai), `composer update fountaintrade/module-inventory`; a teljes tesztkészlet ebben a feladatban nem futott, tesztfájl nem készült.
- Nincs kipróbálva: a teljes tesztkészlet és a helyi CI, a böngészős működés (űrlapok, telephelyváltás), a MariaDB-s migráció lefutása éles sémán, a GitHub `CI Gate`.
- Következő: saját jogosultságok és mátrix teszt, majd átvezetés és leltár.
