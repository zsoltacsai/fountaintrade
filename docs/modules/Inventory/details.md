# Inventory modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/Inventory/AGENTS.md`](../../../modules/Inventory/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- Telephelyek (3.4): `inventory_locations` tábla (`tenant_id`, bérlőn belüli egyedi `code`, `name`, cím, `active`), `Models\Location` a `BelongsToTenant` traittal; `/app/inventory/locations` alatt lista és űrlap (Inertia `inventory/Locations`), létrehozás, módosítás, törlés; JSON-válasz is (`Accept: application/json`).
- Készlet (3.4): `inventory_stock_levels` (telephely + termék szinten egy sor) és `inventory_stock_movements` (változhatatlan mozgásnapló); `/app/inventory/stock` oldal telephelyválasztóval, készletszint-listával, a telephely utolsó 20 mozgásával és mozgásrögzítő űrlappal (Inertia `inventory/Stock`).
- Mozgás okai: `Contracts\StockMovementReason` (`receipt`, `issue`, `adjustment`). A `quantity` mindig előjeles mennyiség: a bevételezés pozitív, a kiadás negatív, a korrekció bármelyik irányú. Az űrlapon a kiadás pozitív mennyiséget vár, a vezérlő negálja. A mennyiségbevitel vesszős (`1,5`) és pontos (`1.5`) tizedesjelet is elfogad, a vezérlő pontosra normalizálja.
- Súgó (F5): `/app/inventory/help` oldal (Inertia `inventory/Help`, `HelpController::show`) a telephelyek, a készletmozgások, a mennyiségi szabályok, a jogosultságok és a tipikus elutasítások leírásával, `en` és `hu` nyelven; elérhető a menüből és a telephely- és készletoldal „Súgó” gombjáról. A Core központi súgója még nincs, ezért a modul saját oldalt ad; amikor a Core súgó elkészül, ez az oldal oda költözhet. Új jogosultság nincs hozzá: a `inventory.locations.view` vagy `inventory.stock.view` valamelyike elég.
- Csak aktív telephely választható a készletoldalon, és csak aktív telephelyre rögzíthető mozgás (`InactiveLocation` → 422). A készletoldal a kért inaktív telephely helyett az első aktívra esik vissza; ha nincs aktív telephely, erre külön szöveg figyelmeztet.
- Elfogadási feltételek (3.4): a bérlő csak a saját telephelyeit, készletszintjeit és mozgásait látja (HTTP és összetett adatbázis FK); a telephely kódja bérlőn belül egyedi, más bérlőnél ismételhető; a Tulajdonos és a Vezető kezelhet, a Pénztáros és a Könyvelő nem; a készlet nem mehet negatívba és nem lépheti túl a `decimal(12,3)` tartományát; minden telephely- és készletváltozás auditált.
- Jogosultság: `inventory.locations.view` / `.manage` és `inventory.stock.view` / `.manage`; a mátrix a `docs/permissions.md` `## inventory` szakaszában, a HTTP-cellákat a modul `tests/Authorization/PermissionMatrixTest` ellenőrzi. A Pénztárosnak ebben a szeletben nincs Inventory-jogosultsága (a Core jogosultság-alapvonala ma azt várja, hogy a Pénztárosnak ne legyen bérlői jogosultsága); a kassza készletnézete a POS szelettel, a Core-alapvonal frissítésével együtt jön.

## Import: induló készlet (`stock` célpont, I6)

- **Megvalósítás:** `Import\StockImportTarget` (`core.import.targets` tag), csak CSV; `import.stock` feature flag (alapból ki), jogosultság: `import.run` + `inventory.stock.manage`, modul: `inventory`. Mezők: `sku`, `barcode` (legalább az egyik kötelező; a cikkszám az erősebb), `location`, `quantity` (kötelező). Kulcs: telephely + termék (`naturalKeys`: `sku` + `location`, `barcode` + `location`); ugyanaz a pár kétszer a fájlban: az első érvényes, a többi `duplicate_key_in_file`.
- **Termék:** a cikkszámot a `Catalog\Contracts\ProductCatalog::findBySku` oldja fel (nincs új Catalog-szerződés; az egyezés ugyanaz a `(tenant_id, sku)` azonosság, mint az adatbázis egyedisége, kis- és nagybetűtől függetlenül). Ha a cikkszám üres, a `Catalog\Contracts\ProductCatalog::findByBarcode` oldja fel a vonalkódot (ismeretlen: `unknown_product` a `barcode` mezőn); a cikkszám és a vonalkód egyszerre mindig a cikkszám szerint egyezik. Ismeretlen cikkszám: `unknown_product`; inaktív termék: figyelmeztetés (`product_inactive`).
- **Telephely:** a `location` oszlop a telephely kódja, ennek hiányában a neve (egyező név esetén `ambiguous_location`, nincs találat: `unknown_location`, inaktív: `location_inactive`). A `default_location` opció (a bérlő aktív telephelyei közül választható; az I4 profilokhoz készült, mert a forrásfájlban nincs raktár oszlop) a telephely nélküli sorokra érvényes, figyelmeztetés nélkül; a sor saját `location` cellája erősebb, az inaktív vagy más bérlő telephelye `location_inactive` / `unknown_location`. Opció nélkül, ha a sorban (vagy a fájlban) nincs telephely, és a bérlőnek **pontosan egy aktív** telephelye van, azt használja `default_location_used` figyelmeztetéssel; több aktív telephelynél `location_required`.
- **Mennyiség (szabályok):** csak nemnegatív, legfeljebb 3 tizedes, legfeljebb `999 999 999.999`. A negatív érték `quantity_negative`, a 3-nál több tizedes (kivéve záró nullák) `quantity_precision`, a túl nagy `quantity_too_large`, minden más hibás alak `invalid_value`; **kerekítés nincs**. Szóköz és nemtörő szóköz csoportosítás; vessző és pont is tizedesjel; ha mindkettő szerepel, az utolsó a tizedes, a másik csak hármas csoportosítás lehet (`1.234,5`, `1,234.5`). Az egyetlen elválasztó mindig tizedesjel (mint a kézi űrlapon: `1,500` = 1,5); ha utána pontosan 3 számjegy áll, az egész rész 1–3 jegyű és nem `0`-val kezdődik (`0,125` egyértelműen tizedes), a `quantity_separator_ambiguous` figyelmeztetés jelzi a kétértelműséget. `skip_invalid` hibakezelésnél ez csak figyelmeztetés (az érték tizedesként íródik); `require_clean` hibakezelésnél blokkolja az indítást (`blocking_warnings_present`, 422), amíg a fájl nincs javítva. A mennyiséget a célpont maga értelmezi (`Import\QuantityParser`, a mező típusa `Text`), mert a motor általános tizedes-értelmezője az egyetlen elválasztó + 3 számjegy esetet ezres csoportosításnak veszi, ami készletnél 1000-szeres hibát adna. Mértékegység nincs a készletmodellben, a tizedes mennyiség minden termékre megengedett.
- **Beszerzési egységár: nincs.** Sem a készletmodell, sem a Catalog nem tárol beszerzési árat, ezért a célpontnak nincs ilyen mezője (a Catalog/Purchasing árszelete után bővíthető).
- **Írás:** kizárólag a `StockLedger::record()` szerződésen át, `Adjustment` okkal és `Opening stock import #<futás>` megjegyzéssel (új `Opening` ok nincs: a D13 szerint csak akkor kell, ha a riportok külön kérik; a megjegyzés és az audit `import_run_id` mezője a követhetőség). A `StockMovementInput` és a `StockChanged` új, opcionális záró `importRunId` paramétert kapott (bővítő, alapértéke `null`; az audit kontextus csak nem null értéknél viszi `import_run_id` néven).
- **Idempotencia (döntés: állapot-alapú, de alapból csak az első indulásra ír).** A sor a kívánt mennyiséget kapja. Ha az aktuális mennyiség egyenlő vele: `Unchanged` (nincs mozgás, esemény, audit). Ha a (telephely, termék) párnak még nincs készletszint-sora és mozgása: `Create`, a teljes mennyiség egy pozitív korrekció. Ha már van készlettörténete és a mennyiség eltér: alapból **`Skip`** `stock_already_present` figyelmeztetéssel (opció `existing_stock=keep`). Indok: a tisztán célállapot-alapú mód biztonsági hibája, hogy egy régi vagy véletlenül újra feltöltött fájl a már eladott vagy átvett készletet visszaírná a fájl értékére; a `keep` ezt kizárja bármilyen közbeeső mozgás után is. A hibás induló import javítására az `existing_stock=reconcile` opció a **különbözetet** könyveli korrekcióként (`stock_reconciled` figyelmeztetéssel); a motor általános „Sor kihagyása” (`on_existing=skip`) beállítása mindig a `keep` viselkedést adja. A negatív készletet tiltó szabály érvényes (a cél nemnegatív, így a különbözet sem vihet negatívba; a `StockLedger` hibái soronkénti hibává fordulnak).
- **Párhuzamosság:** az `apply()` tranzakcióban lezárja a telephelysort (`lockForUpdate`, a `StockLedger` zárási sorrendjével: telephely → készletszint), mielőtt a készletszintet olvassa, így a különbözet nem elavult állapotból számolódik.
- **Próbafuttatás:** az `apply()` visszagörgetett tranzakcióban fut; esemény és audit nincs. **Hibajelentés, audit, értesítés:** a motoré; a soronkénti audit a `StockChanged`-ből jön (`inventory.stock.changed`, `import_run_id`).
- **Fordítás:** `inventory::import.*` (en és hu): célpont neve, mezők, opciók, hibakódok.

## Alacsony készlet, átvezetés, leltár (L1–L3)

- **Alacsony készlet (L1):** `inventory_stock_thresholds` (telephely × termék, `min_quantity`), `LowStockMonitor` (`threshold`, `setThreshold`, `lowStock`), `GET low-stock` és `PUT low-stock` (`inventory.stock.manage`). A `LowStockItem` a készletet, a küszöböt, az elmúlt 30 nap kiadásából számolt napi átlagot és a készletnapokat (`daysOfCover`, `null` ha nem volt kiadás) adja; ez az egyetlen előrejelzés. A `LowStockReached` esemény **csak akkor** megy ki, ha egy mozgás a készletet a küszöb fölül alá viszi (nem minden mozgásnál); nincs értesítő csatorna, az esemény figyelhető. A küszöb módosítása `StockThresholdChanged` + audit.
- **Átvezetés (L2):** `inventory_stock_transfers` (+ sorok), `StockTransfers::transfer`: azonnali, egy tranzakció; a sorok termékazonosító szerint rendezve mennek (holtpont ellen), minden sor egy `TransferOut` és egy `TransferIn` mozgás a telephelyeken. Nincs „úton lévő” állapot. Azonos vagy inaktív telephely, ismeretlen termék, elégtelen készlet: az egész átvezetés visszagörgetődik. `TransferOut`/`TransferIn` csak az átvezetéssel keletkezhet: a kézi mozgásűrlap (`StockMovementReason::manual()`) nem fogadja. `StockTransferred` esemény és audit.
- **Leltár (L3):** `inventory_stock_takes` (+ sorok; `open` → `completed`/`cancelled`), `StockTakes::open/count/complete/cancel`. A számláló a számolás pillanatában rögzíti a várt készletet; a különbség = számolt − a számoláskori várt készlet, tehát a számolás után érkező mozgások megmaradnak (nem „abszolút értékre állítás”). A lezárás a különbségeket `Adjustment` mozgásként írja a főkönyvbe (`StockLedger`), a nem számolt termék változatlan. Telephelyenként egyszerre egy nyitott leltár. `StockTakeStatusChanged` esemény és audit (`inventory.stocktake.open|completed|cancelled`).
- A termékneveket az új oldalak a `ProductCatalog::findMany` szerződésen oldják fel; a készletlista is ezt használja (nincs N+1).
- **Készletlista (S1):** `GET stock` szűrői: `q` (terméknév vagy cikkszám a `ProductCategoryCatalog`/`ProductIdLookup` szerződésen át), `category_id`, `status` (`low`: a küszöb alatt, `zero`: nulla készlet); lapozás 50 soronként (`pagination`), a kategórialista a Catalog szerződésből. A szűrés az Inventory saját készletszint-lekérdezésén fut, a Catalog táblájához nem nyúl.
- Nem készült (indokkal, lásd a lefedettségi táblát): sorozatszám, „úton lévő” átvezetés.

## Archivált termék és bérlő-purge (A1)

- Az archivált (soft delete) termék (`ProductData::archived`) készlete megmarad és olvasható; a `StockLedger::record` rajta **csak csökkentő** mozgást enged (a maradék leírható), növelőt (bevételezés, pozitív korrekció, átvezetés bejövő oldala) `ProductNotInCatalog`-gal utasít el, amely a HTTP rétegben 422.
- **Bérlő-purge:** `Services\InventoryDataPurger` (`Core\Contracts\Tenancy\TenantDataPurger`, címke `core.tenancy.data-purgers`) a mozgásokat, készletszinteket, küszöbértékeket, átvezetés- és leltársorokat, majd az átvezetéseket, leltárakat és végül a telephelyeket törli (a `RESTRICT` kompozit FK-k miatt ebben a sorrendben); a Core `TenantDataPurge` az Inventoryt a Catalog előtt futtatja. A számviteli megőrzési szabály (`inventory.movements`) a purge **előtt** érvényes: a purge-ot a bérlő-életciklus (Core S8) csak a megőrzési idő letelte után hívhatja.

## Tétel (LOT) és szavatossági idő, FEFO (T1)

- **Modell:** `inventory_stock_lots` (telephely × termék × `lot_number`, `expires_on` nullable, `quantity`; egyedi `(tenant_id, location_id, product_id, lot_number)`, a `lot_number` egyezése az adatbázis kis- és nagybetű-érzéketlen egyenlőségén megy) és `inventory_stock_movement_lots` (mozgásonkénti, előjeles tételfelosztás). A tétel a készletszint **részhalmaza**: a `StockLevel` marad a mérvadó összeg, a tételek összege legfeljebb ennyi; a különbség a „tétel nélküli” készlet. Tétel nélküli mozgás ugyanúgy működik, mint eddig.
- **Bevételezés (pozitív mozgás):** a `StockMovementInput::$lots` (`StockLotQuantity`: `lotNumber`, `expiresOn` `Y-m-d`, `quantity` pozitív nagyság) tételt hoz létre vagy tölt fel. A tételek összege nem haladhatja meg a mozgás mennyiségét (a maradék tétel nélküli). Létező tétel szavatossági ideje nem változik (`InvalidStockLot::expiryMismatch`); ha addig nem volt, megadható. A tételszám 1–64 nyomtatható karakter, a dátum érvényes `Y-m-d`.
- **Kiadás (negatív mozgás):** a megadott tételekből pontosan annyi fogy; a hiányzó rész **FEFO** szerint (legkorábbi lejárat, a lejárat nélküli tétel utoljára, azonos lejáratnál a régebbi tétel), majd a tétel nélküli készletből. Elégtelen tételkészlet vagy ismeretlen tétel: `InsufficientLotStock`.
- **Lejárt tétel:** `Issue` és `TransferOut` **soha nem** vesz lejárt tételből (sem FEFO-val, sem név szerint: `InvalidStockLot::expired`); a lejárt tétel készlete ilyenkor nem elérhető (`InsufficientStock`, az `available` a lejárt tételek nélküli készlet). `Adjustment` (pl. leltár, selejtezés) bármely tételből vehet, a lejárt fogy elsőként. A lejárati nap még érvényes (`expires_on >= ma`).
- **Átvezetés:** a kimenő oldal FEFO-felosztását a bejövő oldal változatlanul felveszi (azonos tételszám és szavatossági idő a célon); leltár: a különbség `Adjustment`, a negatív rész FEFO-val fogy.
- **Atomicitás:** az egész felosztás a főkönyvi tranzakcióban fut, a készletszint sorának zárolása alatt; hiba esetén semmi nem íródik. A `StockChanged` esemény nem változott (a tételfelosztás a `StockMovementData::$lots` mezőben és az új táblában él).
- **Szerződés (additív):** `Contracts\StockLots` (`forProduct(locationId, productId)`: pozitív tételek FEFO-sorrendben, `expiring(onOrBefore, locationId = null, limit = 500)`: a megadott napig lejáró vagy lejárt, pozitív készletű tételek lejárat szerint), `StockLotData`, `StockLotQuantity`, `StockMovementInput::$lots`, `StockMovementData::$lots` (előjeles), hibák: `InvalidStockLot`, `InsufficientLotStock`.
- **Felület és jelzés:** a mozgásűrlap opcionális tételszám- és szavatossági mezője; `GET lots` (`inventory.lots.index`, `inventory.stock.view`): FEFO-sorrendű tétellista telephelyre, `status` (`expiring`, `expired`, `all`) és `days` (1–365, alapból 30) szűrővel, lapozva, lejárt és közelgő darabszámmal; a készletlista tetején figyelmeztetés, ha 30 napon belül lejáró vagy lejárt tétel van. Értesítési csatorna még nincs (mint az alacsony készletnél): a jelzés a lista és a `StockLots::expiring()`, esemény-alapú értesítés a Customers/értesítő csatorna szelettel jöhet.
- **Nem készült (indokkal):** sorozatszám (egyedi darabkövetés) – a kiadási mintája (darab-azonosító a POS-soron) a POS/Purchasing szeletre vár, a tábla- és szerződésváltozás nem előfeltétele; tétel a készletimportban (`stock` célpont) – az import-v1 formátum véglegesítése után; a POS és a Purchasing bekötése (tételválasztás a soron) – az ő szeletük, a szerződés (`StockMovementInput::$lots`) kész rá; nincs adatbázis-FK a `lot_id` és a katalógus között (modulhatár), a `movement_lots` FK-ja a mozgásra és a tételre mutat, a purge ebben a sorrendben töröl.

## Import: visszavonás (I5)

- A `StockImportTarget::revert()` (I5): a bevételezést **ellenmozgással** (`Adjustment`, jegyzet és `importRunId`) állítja vissza, a készlet nem mehet negatívba (`insufficient_stock`), inaktív telephelyen `location_inactive`. A `StockReferenceGuard` jelzi, hogy a terméknek van készletszintje vagy mozgása (a Catalog termék törlése ilyenkor kimarad). Részletek: Import `details.md`.

## Nyilvános szerződések (`src/Contracts`)

- `Contracts\LocationDirectory`: `find(int|string $id): ?LocationData`, `all(): list<LocationData>`; mindig az aktuális bérlőre szűrve, bérlő-kontextus nélkül `MissingTenantContext`.
- `Contracts\LocationData`: `id`, `tenantId`, `code`, `name`, `addressLine1`, `addressLine2`, `city`, `postalCode`, `active`.
- `Contracts\StockLedger`: `level(locationId, productId): ?StockLevelData`, `levelsAt(locationId): list<StockLevelData>`, `history(locationId, productId, limit = 20): list<StockMovementData>`, `record(StockMovementInput): StockMovementData`; mindig az aktuális bérlőre szűrve, bérlő-kontextus nélkül `MissingTenantContext`.
- `Contracts\StockLots`, `StockLotData`, `StockLotQuantity`, `InvalidStockLot`, `InsufficientLotStock`: a tétel (LOT) és szavatossági idő szerződése, lásd T1.
- `Contracts\StockMovementInput`: `locationId`, `productId`, `quantity` (előjeles, legfeljebb 3 tizedes), `reason`, `note`, `actorId`, `importRunId` (opcionális, alapból `null`).
- `Contracts\StockLevelData`: `tenantId`, `locationId`, `productId`, `quantity`, `updatedAt`.
- `Contracts\StockMovementData`: `id`, `tenantId`, `locationId`, `productId`, `quantity`, `reason`, `note`, `actorId`, `occurredAt`.
- `Contracts\StockMovementReason`: `Receipt`, `Issue`, `Adjustment`; `label()` a fordítási kulcsot oldja fel.
- Hibák: `InvalidStockMovement` (nulla mennyiség, rossz irány, rossz formátum), `InsufficientStock` (a készlet negatívba menne), `StockQuantityOverflow` (a készlet túllépné a `decimal(12,3)` tartományát), `InactiveLocation` (inaktív telephelyre nem megy mozgás), `ProductNotInCatalog` (a termék nem látszik a bérlő katalógusában). Ismeretlen telephelyre `ModelNotFoundException` (404).

## Kiadott események

- `Events\LocationCreated`, `Events\LocationUpdated`, `Events\LocationDeleted` (`tenantId`, `locationId`, `code`, `name`, `active`, `actorId`, `occurredAt`, `toAuditContext()`): a telephely létrehozásakor, módosításakor és törlésekor, a legfelső tranzakció sikeres commitja után (`afterCommit`); rollback esetén nem mennek ki.
- `Events\StockChanged` (`tenantId`, `locationId`, `productId`, `movementId`, `quantityBefore`, `quantityAfter`, `quantityDelta`, `reason`, `actorId`, `occurredAt`, `importRunId` (opcionális), `toAuditContext()`): minden készletmozgás után, szintén a legfelső tranzakció sikeres commitja után; rollback esetén nem megy ki.

## Figyelt események

- A saját eseményeit a `RecordInventoryAudit` figyeli, és a `Contracts\Audit\AuditLog` szerződésen át a Core audit naplójába ír: `inventory.location.created` / `.updated` / `.deleted` (subject: `inventory_location`) és `inventory.stock.changed` (subject: `inventory_stock_movement`, a kontextusban a telephely, a termék és a mennyiségek). Más modul eseményét a modul egyelőre nem figyeli.

## Beállításkulcsok

- Nincs modul-szintű beállítás.

## Táblák

- Előtag: `inventory_`.
- `inventory_locations` (`id`, `tenant_id` FK → `tenants` cascade, `code`, `name`, `address_line1` nullable, `address_line2` nullable, `city` nullable, `postal_code` nullable, `active` alapból igaz, időbélyegek; egyedi: `tenant_id` + `code`, valamint `tenant_id` + `id` a kompozit idegen kulcsokhoz; index: `tenant_id` + `name`).
- `inventory_stock_levels` (`id`, `tenant_id` FK → `tenants` cascade, `location_id`, `product_id`, `quantity` `decimal(12,3)` alapból 0, időbélyegek; egyedi: `tenant_id` + `location_id` + `product_id`; index: `tenant_id` + `product_id`). A `(tenant_id, location_id)` kompozit FK a `inventory_locations` `(tenant_id, id)` kulcsára mutat, `RESTRICT` törléssel.
- `inventory_stock_movements` (`id`, `tenant_id` FK → `tenants` cascade, `location_id`, `product_id`, `quantity` `decimal(12,3)` előjeles, `reason` 32, `note` nullable, `actor_id` nullable, időbélyegek). Indexek a tényleges lekérdezésekhez igazítva: `inventory_stock_movements_level_index` (`tenant_id`, `location_id`, `product_id`, `id`) a termék-történethez és `inventory_stock_movements_location_index` (`tenant_id`, `location_id`, `id`) a telephely utolsó mozgásaihoz; mindkét lekérdezés `ORDER BY id DESC`, így az index és a rendezés egyezik. A `(tenant_id, location_id)` kompozit FK szintén `RESTRICT`.
- `inventory_stock_thresholds`, `inventory_stock_transfers` (+ `_lines`), `inventory_stock_takes` (+ `_lines`) (2026_12_07, bővítő migrációk, kompozit bérlői FK-k a telephelyre).
- `inventory_stock_lots` és `inventory_stock_movement_lots` (2026_12_08, új táblák, lásd T1): a tétel kompozit FK-val a telephelyre, a mozgás-tétel FK-val a mozgásra és a tételre (`RESTRICT`); a purge előbb a mozgás-tételeket, a mozgásokat és a tételeket törli.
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

- Induló készlet import, JutaSoft „Raktárkészlet lista” profil (I4, az orchestrátor jelzése 2026-12-06): a fájlban nincs raktár-oszlop, a telephelyet a feltöltéskor kell megadni (futásszintű paraméter), a termék a `Kód` (cikkszám) vagy a `Vonalkód` alapján oldódik fel, a mennyiség a `Készlet` oszlop. A mostani célpont ezt nem zárja ki: a `location` oszlop opcionális (egyetlen aktív telephelynél az automatikus választás), a futásszintű telephely-paraméter a motor opció-szerződésének bővítése (dinamikus értéklista) után adható hozzá, a vonalkód a Catalog vonalkód-szeletével.
- Induló készlet import: vonalkód szerinti termékfeloldás a Catalog vonalkód-szelete után; beszerzési egységár mező, ha a készletmodell vagy a Catalog tárolni kezdi; a hibás induló import javítása ma csak a `reconcile` opcióval megy (nincs visszavonás, I5).
- Sorozatszám, „úton lévő” átvezetés, az előrejelzés a készletnapokon túl (a terv 3. pontja).
- Készletmozgás a termék neve/sku szerinti kereséssel a nyers cikkszám helyett; vonalkód-beolvasás a későbbi MobileCount szelettel.
- Valódi párhuzamossági teszt (két kapcsolat, versenyző mozgás) a készletszint upsert és a telephely törlése közé.
- **F2 (böngészős végigjátszás): lezárva.** A Playwright E2E (`e2e/playwright.config.ts`, `e2e/specs/inventory.spec.ts`, `npm run e2e`) a `main` beolvasztása után chromiumon és firefoxon zöld a helyi stacken; a parancs, a környezet és a poll-számok a központi naplóban vannak. A korábbi megszakadás a teszt várakozásából eredt (4 s rövidebb volt a terhelt gépen mért válaszidőnél), nem alkalmazáshiba: a POST a szerveren végbement, csak a böngésző kérése szakadt meg. A spec ezért nem küld újra, hanem reloaddal pollozza a szerver állapotát.

## Lefedettségi tábla (a terv 3. és 5. pontja, 2026-12-08)

| Tétel | Állapot | PR |
|---|---|---|
| Telephelyek | kész | #43 |
| Készletszint, változhatatlan mozgásnapló, főkönyv | kész | #43, #45 |
| Induló készlet import (`stock` célpont) | kész | #96 |
| Alacsony készlet küszöb, `LowStockReached` esemény, készletnapok | kész | #110 |
| Átvezetés telephelyek között (azonnali) | kész | #110 |
| Leltár | kész | #110 |
| Készletlista: kereső, szűrők, lapozás | kész | #143 |
| Archivált termék kezelése, bérlő-purge | kész | #138 |
| LOT és szavatossági idő, FEFO kiadás, lejáró tételek listája | kész | #149 |
| Előrejelzés (napi átlag és készletnap) | kész | #110; a beszerzési javaslat a Purchasing szelet |
| Sorozatszám (darabkövetés) | halasztva | – a kiadási mintája a POS-soron lévő darab-azonosító; a tábla- és szerződésváltozás a POS/Purchasing szeletre vár (T1) |
| „Úton lévő” átvezetés | halasztva | – a szállítási állapotgép és a fogadó oldali átvétel külön termékdöntés; az azonnali átvezetés a terv minimumát teljesíti |
| Tétel kiválasztása a POS-kiadáson és a Purchasing átvételén | halasztva | – a másik modul szeletével jön; az Inventory oldala kész (`StockMovementInput::$lots`) |
| Tétel (LOT) az induló készlet importban | halasztva | – az import-profilok (I4) a forrásfájl oszlopait várják; a JutaSoft fájlban nincs tétel oszlop |
| Lejárati értesítés (e-mail/push) | halasztva | – nincs még értesítési csatorna a Core-ban; addig lista és `StockLots::expiring` szerződés |
| Beszerzési egységár a készletnél | halasztva | – a készletmodell nem tárol árat; a Purchasing átvételi sora lesz a forrás |
| Valódi párhuzamossági teszt (két kapcsolat) | halasztva | – a tesztkörnyezet egy kapcsolatot használ; a zárolási sorrend dokumentált és tesztelt egy szálon |
