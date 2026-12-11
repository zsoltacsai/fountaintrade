# Purchasing modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/Purchasing/AGENTS.md`](../../../modules/Purchasing/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `purchasing_suppliers` / `purchasing_receipts` / `purchasing_receipt_lines` táblák; `Supplier`, `Receipt`, `ReceiptLine` a `BelongsToTenant` traittal.
- Beszállítói törzs: lista, létrehozás, módosítás, törlés; név, adószám, e-mail, telefon, ország, irányítószám, város, cím, megjegyzés, aktív jelző.
- Áruátvétel: telephely, opcionális beszállító, megjegyzés és egy vagy több katalógus-tétel (cikkszám, mennyiség, nettó egységköltség, ÁFA-kulcs). A beszállító neve pillanatképként a bizonylatra kerül.
- Az összegek a bérlő pénznemében, a Core `VatCalculator`-ral; a nettó/ÁFA/bruttó tétel- és bizonylatszinten számolódik.
- Minden áruátvételi tétel `receipt` okú készletmozgást ad az Inventory `StockLedger` szerződésén át; hiba esetén a teljes bizonylat visszagördül.
- `/app/purchasing` oldal és `/app/purchasing/help` súgó, en/hu; JSON-válasz is.
- `Purchasing\Events\SupplierCreated` / `SupplierUpdated` / `SupplierDeleted` / `PurchaseReceived` és `RecordPurchaseAudit`.
- A beszállítót az űrlap és az import is a `Services\SupplierWriter`-en át írja (`SupplierInputNormalizer`: trim, e-mail kisbetűs, országkód nagybetűs, a név ismétlődő szóközei összevonva; `SupplierRules`: a validációs szabályok, az űrlap és az import közös forrása). A `tax_number_key` (az adószám szóköz, nbsp és kötőjelek nélkül, nagybetűs alakja) minden íráskor töltődik; a megjelenített `tax_number` marad, ahogy a felhasználó megadta.
- **Import (I3):** `Import\SupplierImportTarget` (`suppliers`, modul `purchasing`, jog `purchasing.manage`, flag `import.suppliers`, a Core `ImportTarget` szerződés, `core.import.targets` tag). Kulcsok prioritási sorrendben: normalizált adószám (`tax_number_key`, egyenlőség az indexen), ennek híján a normalizált név (kis- és nagybetű, ismétlődő szóköz nem számít; ékezet-érzékeny). A név keresése az `(tenant_id, name)` indexen a `utf8mb4_unicode_ci` szerinti jelölteket hozza (az `Kovács` és `Kovacs` egyformának számít), a végső egyezést a célpont a normalizált, ékezet-érzékeny összehasonlítással dönti el; a jelölteket lapozva olvassa, csendes vágás nincs. Több találat `ambiguous_match` (a sor kimarad); kulcs nélküli sor nincs, mert a név kötelező (üres név `required_missing`). `on_existing=skip` kihagyja a meglévőt, a változatlan sor nem ír (nincs `updated_at`, esemény, audit). Az adószám-kulcsú egyezésnél a név frissülhet; a név-kulcsú egyezésnél a név nem íródik át (csak a kis-/nagybetűs eltérés miatt). Futásszintű opció nincs.
- A `purchasing.view`/`.manage` jogosultság a kapu; az import az `import.suppliers` flag (alapból ki) mögött van, és csak az Üzlet csomagtól elérhető (`Entitlements::hasModule('purchasing')`). A beszerzési rendelés a `purchasing.orders` flag mögött van (lásd „Feature flagek”).

## Beszerzési rendelés (PR1, `purchasing.orders` flag mögött)

- `Models\Order` / `Models\OrderLine` (`BelongsToTenant`), tábla: `purchasing_orders`, `purchasing_order_lines`, `purchasing_order_sequences`. A rendelés beszállítót (pillanatkép-névvel), szállítási telephelyet, várható érkezést (`expected_on`, dátum), megjegyzést és egy vagy több katalógus-tételt (cikkszám, mennyiség, nettó egységköltség, ÁFA-kulcs) tartalmaz; az összegek a bérlő pénznemében, a közös `Purchasing\PurchaseLinePreparer`-rel (ugyanaz a számítás, mint az áruátvételnél: tételenkénti `VatCalculator`) készülnek.
- **Állapotgép** (`Purchasing\OrderStatus`): `draft` → `ordered` | `cancelled`; `ordered` → `partially_received` | `received` | `cancelled`; `partially_received` → `received`; `received` és `cancelled` végállapot. Csak a piszkozat szerkeszthető. A `partially_received` és `received` átmenetet a rendeléshez kötött bevételezés (PR2) váltja ki; a rendelés lemondása részben vagy teljesen beérkezett rendelésre nem lehetséges (`invalid_order_transition`). A részben teljesült rendelés lezárása (a hiányzó rész lemondása) **nyitott tulajdonosi döntés** ([`owner-decisions.md`](../../operations/owner-decisions.md) D18, javaslattal); a viselkedés a döntésig változatlan.
- **Szolgáltatás:** `Purchasing\PurchaseOrders` (`create`, `update`, `place`, `cancel`); minden írás egy tranzakcióban fut, az állapotváltás a sor zárolásával (`lockForUpdate`). A megrendelés és a lemondás **idempotens**: az ismételt hívás a már elért állapotot adja vissza, új esemény, audit és időbélyeg nélkül. A létrehozás, a módosítás és a megrendelés a tranzakción belül ellenőrzi a beszállítót (létezik és aktív) és a telephelyet (aktív); a megrendelés ezen felül a tételek termékeit (egy `findMany` hívással, aktívak). A beszállító olvasása a `SupplierDirectory`-n át nem zárol, ezért a deaktiválással futó pontos verseny a megrendeléskor újra kiderül. Az esemény a commit után megy ki.
- **Sorszám:** bérlőnként 1-től növekvő `number` (`purchasing_order_sequences`, zárolt sorból, a rendelés tranzakciójában; egyedi `(tenant_id, number)`); két bérlő sorszáma független.
- **Végpontok** (`feature:purchasing.orders`, kikapcsolva 404; JSON és Inertia is): `GET /app/purchasing/orders` (`purchasing.view`; állapot-szűrő, 25-ös lapozás, a lap tételei egy eager-lekéréssel, a cikkszámok egy `findMany`-vel, így a lekérdezésszám a rendelések számától független), `POST /app/purchasing/orders`, `PUT /app/purchasing/orders/{order}`, `POST .../{order}/place`, `POST .../{order}/cancel` (`purchasing.manage`). Hibák 422-ként a `supplier_id`, `location_id`, `lines`, `expected_on` vagy `order` kulcson. Idegen bérlő rendelése 404.
- **Esemény és audit:** `Events\PurchaseOrderChanged` (`action`: `created`, `updated`, `placed`, `cancelled`; előző és új állapot, összegek); audit `purchasing.order.<action>`, subject `purchasing_order`.
- **Adatvédelem:** a rendelés szabad szöveges `note` és `supplier_name` mezője a beszállítói adatalanyi jog (export, törlés), a munkaterület exportja és törlése, valamint a számviteli idő lejártát követő anonimizálás (`created_at` szerint, a sorok leírása `[anonymized]`) hatókörébe tartozik. A rendelés nem számviteli bizonylat, ezért törléskor nem „retained”. Az import-visszavonás védője (`PurchaseReferenceGuard`) a rendelést is hivatkozásnak számítja.
- **UI:** `purchasing/Orders.vue` (lista, szűrő, lapozás, piszkozat-szerkesztés, megrendelés, lemondás, áru átvétele), a Beszerzés oldalról és a súgóból a flag bekapcsolt állapotában érhető el.

## Bevételezés rendeléshez kötve (PR2, `purchasing.orders` flag mögött)

- **Végpont:** `POST /app/purchasing/orders/{order}/receipts` (`feature:purchasing.orders`, `purchasing.manage`; JSON és Inertia). Törzs: `idempotency_key` (kötelező; vagy az `Idempotency-Key` fejléc; 8–64 karakter, `A-Za-z0-9_.:-`), opcionális `delivery_note_number` (≤ 64) és `note`, `lines[]`: `order_line_id` + `quantity` (pozitív, legfeljebb 3 tizedes, vessző is jó). Válasz: `receipt`, a frissített `order` (tételenként `received_quantity`, `remaining_quantity`; `can_receive`) és `replayed`; új átvétel 201, ismétlés 200.
- **Szolgáltatás:** `Purchasing\ReceiveOrder` (a közös `ReceiptStore`-ral; az önálló áruátvételt továbbra is a `ReceivePurchase` végzi, ugyanazzal a tárolóval). Egy tranzakcióban: a rendelés sorának zárolása (`lockForUpdate`), a tételek zárolása, ellenőrzés (az állapot `ordered` vagy `partially_received`, a telephely és a termékek aktívak, a tétel ehhez a rendeléshez tartozik, a mennyiség nem több a nyitottnál), bizonylat és sorok, `receipt` okú készletmozgás tételenként az Inventory `StockLedger` szerződésén át, a tételek `received_quantity` növelése, az állapot léptetése. Bármelyik lépés hibája a teljes bevételezést visszagörgeti (a készletet is).
- **Ár:** az átvétel a **rendelés** egységköltségével és ÁFA-kulcsával számol (a tétel nettója = egységköltség × az átvett mennyiség, a `PurchaseLinePreparer::price()`-szal, ugyanazzal a kerekítéssel, mint a rendelésnél); a beszállító neve a rendelés pillanatképe. A beszállítói számla és az átvétel közti eltérés kezelése a PR4 feladata.
- **Állapot:** az első részleges átvétel `ordered` → `partially_received`, ha minden tétel teljesen megérkezett: `received` (egy átvétellel `ordered` → `received` is lehet). A `partially_received` → `partially_received` nem állapotváltás: nincs `PurchaseOrderChanged` esemény; az átvétel `purchasing.receipt.received` auditja hordozza az `order_id`-t. Az állapotváltásról a `PurchaseOrderChanged` (`action` = `partially_received` / `received`) szól, a commit után, auditja `purchasing.order.partially_received` / `.received`.
- **Túlvétel:** a nyitottnál több mennyiség **elutasítva** (422 a `lines` mezőn, `over_receipt`); ez **feltevés** (a tulajdonos nem döntött a túlszállítás kezeléséről), egyszerűen oldható később (pl. jóváhagyással). Idegen vagy ismeretlen tételsor 422 (`unknown_order_line`), lezárt/piszkozat/lemondott rendelés 422 az `order` mezőn.
- **Ujjlenyomat:** kanonikus: az önálló átvételnél a tételek normalizáltak (tizedesvessző pontra, mennyiség 3, egységköltség 2 tizedesre, a cikkszám trimmelve) és rendezettek, így ugyanaz a tartalom más sorrendben vagy írásmóddal ugyanaz a kérés (nem `idempotency_conflict`); a rendeléses útnál a tételek `order_line_id` szerint rendezettek.
- **Idempotencia:** `(tenant_id, idempotency_key)` egyedi; a kérés ujjlenyomata (a rendelés, a tételek és a mennyiségek, a szállítólevélszám, a megjegyzés) a bizonylaton tárolt. Ugyanaz a kulcs és ugyanaz a kérés: az eredeti bizonylat és a rendelés mai állapota (200, `replayed: true`), új készletmozgás, esemény és audit nélkül; ugyanaz a kulcs más kéréssel: 422 az `idempotency_key` mezőn (`idempotency_conflict`). A párhuzamos azonos kulcsot a rendelés sorának zárolása és az egyedi index kezeli (az ütközés után az újraolvasás az eredetit adja). Kulcs bérlőnként független. Az önálló áruátvétel kulcsa **opcionális** (a régi kliensek változatlanul működnek; a felület küld egyet), a szállítólevélszám ott is megadható.
- **Megőrzési anonimizálás:** az `ExpiredReceiptAnonymizer` a lejárt bevételezés `delivery_note_number` mezőjét is üríti (a beszállító-hivatkozás, név, megjegyzés és készítő mellett); az `idempotency_key` és a hash marad (nem személyes adat, a visszajátszás védelme).
- **Szállítólevélszám egyedisége:** nincs szabály; **nyitott tulajdonosi döntés** ([`owner-decisions.md`](../../operations/owner-decisions.md) D19, javaslattal).
- **Zárolási sorrend (jegyzet az Architektnek, az Inventory-t ez a PR nem módosítja):** a bevételezés sorrendje `purchasing_orders` sor → `purchasing_order_lines` sorok (id szerint) → az `EloquentStockLedger::record()`: a `inventory_locations` sor, majd az `inventory_stock_levels` sor. Az Inventory-ban a telephely-zárolás minden mozgás előtt megtörténik, és a külső tranzakcióban a végéig megmarad, így az egy telephelyre érkező két egyidejű bevételezés a telephely során sorba áll (holtpont nincs: nincs olyan út, amely a telephelyet zárolva rendelést zárolna; az `EloquentStockTransfers` a két telephelyet `id` szerint zárolja). Következménye az áteresztőképesség: egy telephely minden készletmozgása sorosított. Teendő nincs; ha az Inventory zárolási modellje változik (pl. telephely-zárolás elhagyása a szintsor-zárolás javára), a Purchasing sorrendjét (rendelés → sorok → készlet) meg kell őrizni.
- **Párhuzamosság tesztelése:** két valódi DB-kapcsolatos, azonos kulcsú egyidejű teszt nincs: a `RefreshDatabase` egy tranzakcióban fut, a másik kapcsolat nem látná a commitálatlan sorokat, külön processzes (fork) teszt pedig nem olcsó. A védelem logikailag: az átvétel a rendelés sorát zárolja, az egyedi `(tenant_id, idempotency_key)` index és az ütközés utáni újraolvasás adja az eredetit. Nincs kipróbálva valódi párhuzamos terheléssel.
- **Szerződés (additív):** `PurchaseReceiptData` (`orderId`, `deliveryNoteNumber`), `PurchaseReceiptLineData` (`orderLineId`), `PurchaseReceived` (záró `orderId`), `PurchaseOrderChanged` (`PARTIALLY_RECEIVED`, `RECEIVED`), `InvalidPurchase` (`over_receipt`, `unknown_order_line`, `idempotency_conflict`). Régi hívók változtatás nélkül működnek.
- **UI:** `purchasing/Orders.vue` „Áru átvétele” panel (a nyitott mennyiséggel előtöltve, szállítólevélszám, megjegyzés); a kulcs a panel megnyitásakor generálódik, így az ismételt elküldés ugyanazt a kulcsot használja.

## Utolsó beszerzési ár (PR3, `purchasing.orders` flag mögött)

- **Végpont:** `GET /app/purchasing/orders/last-price?sku=<cikkszám>[&supplier_id=<id>]` (`purchasing.view`, `feature:purchasing.orders`, kikapcsolva 404; csak olvas). Válasz: `last_price` (`null`, ha nincs előzmény vagy ismeretlen a cikkszám) vagy `product_id`, `unit_cost` (főegység, a rendelés-űrlap formátumában), `unit_cost_net_formatted`, `vat_rate_bp`, `currency`, `receipt_id`, `supplier_id`, `supplier_name`, `received_at`, `same_supplier`.
- **Szabály:** a termék legutóbbi bevételezési sorának nettó egységköltsége (`received_at`, majd bizonylat-`id`, majd sor-`id` szerint a legutóbbi), a **bérlő pénznemében** (más pénznemű bizonylat kimarad). Ha `supplier_id` adott és attól a beszállítótól volt átvétel, annak a legutóbbi ára (`same_supplier: true`); ennek híján bármely beszállító legutóbbi ára (`false`). A rendeléshez kötött és az önálló bevételezés egyaránt számít; az anonimizált (beszállító nélküli) bizonylat is, `supplier_name: null`-lal.
- **Szolgáltatás:** `Purchasing\LastPurchasePrices::forProducts(list<int>, ?int): array<int, LastPurchasePrice>`, legfeljebb 100 termékre, **legfeljebb két lekérdezéssel** (ablakfüggvényes `ROW_NUMBER() OVER (PARTITION BY product_id ...)`, a bérlő azonosítója kifejezetten a feltételben; a második csak a beszállítónál hiányzó termékekre), így a lekérdezésszám a termékek számától független. Bérlő nélkül `unknown_tenant`.
- **Index:** bővítő migráció `2026_12_11_100000`: `purchasing_receipt_lines (tenant_id, product_id, id)`; új oszlop vagy tábla nincs.
- **UI:** `purchasing/Orders.vue` rendelés-űrlap: a cikkszám elhagyásakor (blur) lekéri a javaslatot, megjeleníti („Utolsó költség ettől a beszállítótól: … / Utolsó költség: …, <beszállító>”), és ha az egységköltség még üres vagy `0.00`, ki is tölti (az ÁFA-kulccsal együtt); egyébként az „Átvétel” gombbal vehető át. A kérés elveszett vagy késői válasza (közben megváltozott cikkszám) eldobódik.
- **Nincs** visszaírás a Catalogba és nincs egységköltség a készletmozgásban: ezek Architekt-igények (lásd a modul `AGENTS.md` Szerződés-igények szakaszát); a javaslat csak ajánlás, a rendelés ára a felhasználó által megadott érték.

## Adatalanyi jogok (7a. S7)

- `Privacy\SupplierPersonalDataSource` és `Privacy\SupplierPersonalDataEraser` (`supplier` tárgy, `priority()` 100): az export a beszállító rekordját és a bevételezései megjegyzéseit adja; a törlő anonimizálja (név `[anonymized #id]`, adószám, e-mail, telefon, cím, megjegyzés ürül, inaktív; a bevételezések `note` mezője is ürül), a bevételezések (`supplier_id`, `supplier_name` pillanatkép) számviteli bizonylatként maradnak (`retained`, `accounting_records`). A felvételhez külön gomb a beszállítói oldalon még nincs; a Core `POST /app/privacy/requests` `subject_type=supplier` értékkel működik.

- `Privacy\SupplierTenantData` (S8; `TenantPersonalDataSource` és `TenantDataEraser`, `priority()` 100): a munkaterület exportja a bérlő összes beszállítóját tartalmazza; a munkaterület törlésekor minden beszállító anonimizálódik, a bevételezések maradnak (`retained`).

- `Privacy\ExpiredReceiptAnonymizer` (`ExpiredRecordAnonymizer`, szabály `purchasing.receipts`): a számviteli idő lejárta után a bevételezés beszállító-hivatkozása és neve, megjegyzése és a készítő azonosítója ürül, a sorok leírása `[anonymized]` lesz (`received_at` szerint); az összegek maradnak. Az `ft:retention:anonymize-expired` hívja.

## Elfogadási feltételek

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | A és B bérlő, B-nek beszállítója és áruátvétele | A listáz | B adatai nem látszanak | Teszt |
| 2 | A felhasználója | B beszállítóját módosítja/törli | 404, B adata változatlan | Teszt |
| 3 | A felhasználója | B beszállítójával áruátvételt rögzít | 422 a `supplier_id` mezőn, nem keletkezik bizonylat | Teszt |
| 4 | A felhasználója | B telephelyére vételez | 422 a `location_id` mezőn, nem keletkezik bizonylat | Teszt |
| 5 | Vezető | érvényes beszállítót hoz létre | normalizált országkód/e-mail mentődik, audit készül | Teszt |
| 6 | Vezető | áruátvételt rögzít | a tételek mentődnek, a készlet a telephelyen nő, audit készül | Teszt |
| 7 | Vezető | többtételes, eltérő ÁFA-kulcsú áruátvételt rögzít | a nettó/ÁFA/bruttó összeg helyes, minden tétel a saját készletmozgását kapja | Teszt |
| 8 | Vezető | ismeretlen vagy inaktív cikkszámú, illetve inaktív telephelyű áruátvételt rögzít | 422, nem keletkezik bizonylat és készletmozgás | Teszt |
| 9 | Beszállító törlése egy áruátvétel után | a beszállítót törli | a bizonylat megmarad a beszállító nevének pillanatképével | Teszt |
| 10 | Pénztáros vagy Könyvelő | listázna vagy kezelne | 403 | Teszt (mátrix) |
| 11 | nincs bérlő-kontextus | a szerződést hívja | `MissingTenantContext` | Teszt |
| 12 | `purchasing.orders` flag kikapcsolva | a rendelés végpontjait hívja | 404 | Teszt |
| 13 | Vezető | érvényes rendelést ment | piszkozat jön létre bérlőnkénti sorszámmal, összegekkel és beszállító-névvel, készletmozgás nincs, audit készül | Teszt |
| 14 | Vezető | rendelést ment idegen beszállítóval vagy telephellyel, inaktív beszállítóval, telephellyel vagy termékkel, ismeretlen cikkszámmal, üres tétellistával, hibás dátummal | 422 a megfelelő mezőn, nem keletkezik rendelés | Teszt |
| 15 | piszkozat és megrendelt rendelés | a piszkozatot módosítja / a megrendeltet módosítja | az első kicseréli a tételeket és az összegeket, a második 422 (`order`), a tételek változatlanok | Teszt |
| 16 | piszkozat | kétszer megrendeli | az állapot `ordered`, az időbélyeg és az esemény egyszeri, az audit egy sor | Teszt |
| 17 | a beszállító vagy a termék inaktívvá vált a piszkozat óta | megrendeli | 422, a rendelés piszkozat marad, nincs audit | Teszt |
| 18 | rendelés | lemondja | piszkozatból és megrendeltből lehet, kétszer is (idempotens); részben vagy teljesen beérkezettnél 422 | Teszt |
| 19 | A és B bérlő | A hívja B rendelését módosításra, megrendelésre, lemondásra | 404, B rendelése változatlan; a listában csak a saját rendelések, a sorszámok bérlőnként függetlenek | Teszt |
| 20 | 3, illetve 27 rendelés | a lista betöltődik | a lekérdezésszám azonos, 25-ös lapok, érvénytelen állapot-szűrő 422 | Teszt |
| 21 | Pénztáros vagy Könyvelő | a rendelés lista-, létrehozás-, módosítás-, megrendelés- vagy lemondás-végpontját hívja | 403, az állapot és az audit változatlan; Tulajdonos és Vezető 200/201 | Teszt |
| 22 | Vezető | rendelést vagy áruátvételt tizedesvesszős egységköltséggel (`1000,50`) rögzít | elfogadja, a tétel `unit_cost_net` a kerekített érték | Teszt |
| 23 | Vezető | olyan rendelést, módosítást vagy áruátvételt rögzít, amelynek tétele, bruttója vagy összege a 32 bites határt meghaladja | 422 a `lines` mezőn, nem keletkezik bizonylat, tétel, készletmozgás, a piszkozat változatlan | Teszt |
| 24 | nincs bérlő-kontextus | a pénznemet kérik | `InvalidPurchase` `unknown_tenant`, nincs `HUF` tartalék | Teszt |
| 25 | megrendelt rendelés | részben veszik át | a készlet a rendelés egységköltségével számolt bizonylattal nő, az állapot `partially_received`, a tétel `received_quantity` nő | Teszt |
| 26 | részben átvett rendelés | a maradékot is átveszik | az állapot `received`, a készlet az összes átvett mennyiség, az állapotváltás eseménye és auditja egyszeri | Teszt |
| 27 | rendelés | a nyitottnál több mennyiséget, idegen vagy ismeretlen tételsort ad meg | 422 (`over_receipt`, `unknown_order_line`), nincs bizonylat, készletmozgás, a rendelés változatlan | Teszt |
| 28 | piszkozat, teljesen beérkezett vagy lemondott rendelés | átvételt kísérelnek meg | 422 az `order` mezőn, nincs bizonylat és készletmozgás | Teszt |
| 29 | egy tétel készlethiba miatt elutasított | a többtételes átvételt rögzítik | a teljes bevételezés visszagördül (bizonylat, sorok, készletmozgás, `received_quantity`, állapot) | Teszt |
| 30 | azonos kulccsal ismételt átvétel | kétszer küldik | az eredeti bizonylat (200, `replayed`), nincs új készletmozgás, esemény, audit; azonos kulcs más kéréssel 422 (`idempotency_key`); a kulcs bérlőnként független | Teszt |
| 31 | Pénztáros vagy Könyvelő; idegen bérlő; flag ki | átvételt kísérel meg | 403; 404; 404, az állapot és a készlet változatlan | Teszt |
| 32 | önálló áruátvétel kulccsal / kulcs nélkül | ismétlik | kulccsal egy bizonylat, kulcs nélkül (a régi viselkedés) két bizonylat | Teszt |
| 33 | egy termék több bevételezése | az utolsó árat kérik | a legutóbbi `received_at` (azonos időnél a nagyobb azonosító) egységköltsége; azonos beszállítótól előnyben, ennek híján bármely beszállítóé; más pénznemű, idegen bérlői bizonylat kimarad | Teszt |
| 34 | nincs előzmény vagy ismeretlen cikkszám | az utolsó árat kérik | 200, `last_price: null` | Teszt |
| 35 | 2, illetve 30 termék | az utolsó árakat kérik a szolgáltatással | a lekérdezésszám azonos | Teszt |
| 36 | Pénztáros vagy Könyvelő; flag ki; hiányzó vagy hibás paraméter | az utolsó ár végpontját hívja | 403; 404; 422 (`sku`, `supplier_id`) | Teszt |

## Import: visszavonás (I5)

- A `SupplierImportTarget::revert()` (I5): a létrehozott beszállítót a `SupplierDeletion`-nel törli (a vezérlő is ezt használja, az esemény commit után megy ki), ha nincs rá átvétel (`PurchaseReferenceGuard`); a módosítottnál a korábbi mezőket írja vissza. A `PurchaseReferenceGuard` a termékre is jelzi az átvételi sort. Részletek: Import `details.md`.

## Nyilvános szerződések

- `Contracts\SupplierDirectory`: `all(): list<SupplierData>`, `find(id): ?SupplierData`; bérlőre szűrve, kontextus nélkül `MissingTenantContext`.
- `Contracts\PurchaseReportSource` (2026-12-11, additív, a Reports riportjaihoz): `receiptsBetween(CarbonImmutable $from, CarbonImmutable $to): list<PurchaseReceiptSummary>` (`id`, `supplierName`, `receivedAt`, nettó/ÁFA/bruttó; `received_at` szerint rendezve, a `PurchaseReceiptDirectory::between` határaival), a tételsorok betöltése nélkül; bérlőre szűrve, kontextus nélkül `MissingTenantContext`. Teszt: `PurchaseReportSourceContractTest`.
- `Contracts\PurchaseReceiptDirectory`: `find(id): ?PurchaseReceiptData`, `recent(limit = 20): list<PurchaseReceiptData>`, `between(CarbonImmutable $from, CarbonImmutable $to): list<PurchaseReceiptData>` (zárt időszak, `received_at` szerint); bérlőre szűrve.
- `Contracts\SupplierData`, `PurchaseReceiptData`, `PurchaseReceiptLineData`.
- `Contracts\InvalidPurchase` (`reason`): `unknown_tenant`, `unknown_supplier`, `unknown_location`, `inactive_location`, `unknown_product`, `inactive_product`, `empty_lines`, `invalid_line`; a rendeléssel (additív) `inactive_supplier`, `order_not_editable`, `invalid_order_transition`; a QA-javítással `amount_too_large`; a bevételezéssel (additív) `over_receipt`, `unknown_order_line`, `idempotency_conflict`.
- `Contracts\PurchaseReceiptData` új, opcionális záró mezői: `orderId`, `deliveryNoteNumber`; `PurchaseReceiptLineData`: `orderLineId` (additív, alapértelmezett `null`).
- **Összeghatár (rendelés és áruátvétel):** a tétel egységköltsége, nettója, ÁFÁ-ja és bruttója, valamint a bizonylat nettó/ÁFA/bruttó összege legfeljebb 2 147 483 647 legkisebb egység (a 32 bites `INT` oszlopok határa; HUF-nál ~2,1 milliárd Ft, 2 tizedesjegyes devizánál ~21,4 millió); a túllépés 422 a `lines` mezőn (`amount_too_large`), a `PurchaseLinePreparer` ellenőrzi a szorzás előtt és után, így nincs adatbázis-hiba. Az egységköltség tizedesvesszővel is megadható (`1000,50`), a `PurchaseLinePreparer` ponttá alakítja; érvénytelen alak 422 (`invalid_line`).
- **Pénznem:** a bérlő pénznemét a `PurchaseLinePreparer::currencyCode()` adja; bérlő-kontextus nélkül `unknown_tenant` hiba (nincs csendes `HUF` tartalék a rendelés végpontjain).

## Kiadott események

- `SupplierCreated`, `SupplierUpdated`, `SupplierDeleted` (`tenantId`, `supplierId`, név, `actorId`, `occurredAt`, `toAuditContext()`). A `SupplierCreated` és a `SupplierUpdated` opcionális záró `?int $importRunId = null` paramétert kap; az audit kontextus csak nem null értéknél viszi az `import_run_id` kulcsot.
- `PurchaseReceived` (`tenantId`, `receiptId`, `supplierId`, `locationId`, `currencyCode`, net/vat/gross, `actorId`, `occurredAt`, opcionális záró `?int $orderId = null`, `toAuditContext()`: az `order_id` kulcs csak nem null értéknél szerepel), a legfelső tranzakció commitja után.

- `PurchaseOrderChanged` (`action` = `created` / `updated` / `placed` / `cancelled`, `tenantId`, `orderId`, `number`, `status`, `previousStatus`, `supplierId`, `locationId`, `currencyCode`, net/vat/gross, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után. A bevételezés (PR2) a `partially_received` és `received` állapotváltást ugyanezen az eseményen át jelzi (`PurchaseOrderChanged::PARTIALLY_RECEIVED` / `RECEIVED`); a `partially_received` → `partially_received` átvétel nem állapotváltás, esemény nélkül.

## Figyelt események

- A saját eseményeit a `RecordPurchaseAudit` naplózza (`purchasing.supplier.created` / `.updated` / `.deleted`, `purchasing.receipt.received`, `purchasing.order.created` / `.updated` / `.placed` / `.cancelled`; subject `purchasing_supplier` / `purchasing_receipt` / `purchasing_order`).

## Táblák

- `purchasing_suppliers` (`tenant_id`, `name`, `tax_number`, `tax_number_key` nullable string(32), `email`, `phone`, `country_code`, `postal_code`, `city`, `address_line`, `notes`, `active`, időbélyegek; index `(tenant_id, name)` és `(tenant_id, tax_number_key)`). A `tax_number_key` bővítő migrációval jött (`2026_12_06_120000`); a meglévő sorokat a `ft:purchasing:backfill-supplier-tax-number-key` (`Backfill` sorfeladat, a `deploy.expand_commands` része, a telepítés expand-lépése) tölti fel, a régi kiadás által kulcs nélkül írt sorokat a `SupplierTaxKeyRepair` az import első sora előtt bérlőnként pótolja. Az adószám csak szóközt/kötőjelet tartalmazó sora `''` kulcsot kap (a keresés ezt nem használja).
- `purchasing_receipts` (`tenant_id`, `supplier_id` nullable, `supplier_name` pillanatkép, `location_id`, `currency_code`, net/vat/gross, `note`, `actor_id`, `received_at`, időbélyegek; egyedi `(tenant_id, id)`, index `(tenant_id, received_at, id)`). A PR2 bővítő migrációja (`2026_12_10_100000`): `order_id` (nullable, FK nélkül, index `(tenant_id, order_id)`), `delivery_note_number` string(64), `idempotency_key` string(64), `idempotency_hash` char(64), egyedi `(tenant_id, idempotency_key)`.
- `purchasing_receipt_lines` (`tenant_id`, `receipt_id`, `product_id`, `description`, `quantity` `decimal(12,3)`, `unit_cost_net`, `vat_rate_basis_points`, net/vat/gross; kompozit FK a bizonylatra, cascade; a PR2-vel nullable `order_line_id`, index `(tenant_id, order_line_id)`).
- `purchasing_orders` (`tenant_id`, `number`, `status` string(20), `supplier_id` nullable FK `nullOnDelete`, `supplier_name` pillanatkép, `location_id`, `currency_code`, net/vat/gross, `expected_on` date nullable, `note`, `actor_id`, `placed_at`, `cancelled_at`, időbélyegek; egyedi `(tenant_id, id)` és `(tenant_id, number)`, index `(tenant_id, status, id)` és `(tenant_id, supplier_id)`). Bővítő (új tábla) migráció: `2026_12_09_100000`.
- `purchasing_order_lines` (a receipt-sor mezői `order_id`-val, kompozit FK a rendelésre, cascade; index `(tenant_id, order_id, id)` és `(tenant_id, product_id)`; a PR2-vel `received_quantity` `decimal(12,3)`, alapértelmezett 0: a tételre eddig átvett mennyiség).
- `purchasing_receipt_lines`: a PR3 bővítő migrációja (`2026_12_11_100000`) a `(tenant_id, product_id, id)` indexet adja az utolsó ár lekérdezéséhez.
- `purchasing_order_sequences` (`tenant_id` elsődleges kulcs, `next_number`): a bérlőnkénti sorszám számlálója, a rendelés tranzakciójában zárolva.

## Jogosultságok

| Művelet | Tulajdonos | Vezető | Pénztáros | Könyvelő |
|---|---|---|---|---|
| `purchasing.view` (lista, súgó) | szabad | szabad | tilos | tilos |
| `purchasing.manage` (beszállító, áruátvétel) | szabad | szabad | tilos | tilos |

A mátrix a `docs/permissions.md` `## purchasing` szakaszában; a Könyvelő olvasási joga a beszerzési riportok szeletével jön. A beszerzési rendelés ugyanezt a két jogosultságot használja (olvasás: `purchasing.view`, írás, megrendelés és lemondás: `purchasing.manage`), új jogosultság nincs.

## Feature flagek

| Flag | Cél | Bekapcsolás feltétele |
|---|---|---|
| `purchasing.orders` | beszerzési rendelés (piszkozat, megrendelés, lemondás, lista) és a rendeléshez kötött bevételezés (PR2) | a pilot bérlőn, `ft:flag:enable purchasing.orders --tenant=<id> --reason="pilot"`; platformszintű bekapcsolás előtt a D18 tulajdonosi döntés (részben teljesült rendelés lezárása) tisztázandó |

## Nyitott feladatok

- Beszerzési rendelés: **kész** a piszkozat–megrendelés–lemondás rész (PR1) és a rendeléshez kötött, részleges bevételezés idempotencia-kulccsal és szállítólevélszámmal (PR2). Hátra van: a rendelés lezárása a hiányzó rész lemondásával (**nyitott tulajdonosi döntés**, D18, javaslattal), a túlszállítás kezelése (most elutasítva, feltevés), az utolsó beszerzési ár javaslata **kész** (PR3, csak a Purchasing-on belül; a Catalog-visszaírás Architekt-igény), szállítói számla–átvétel egyeztetés (PR4, terv: [`supplier-invoice-reconciliation-plan.md`](supplier-invoice-reconciliation-plan.md)).
- Beszállítói elszámolás, tartozás és fizetési ütemezés; a Cash/Invoicing szeletekkel való összekötés.
- Devizás beszerzés és árfolyam; most a bérlő pénzneme.
- Készletértékelés (súlyozott átlag, FIFO) és annak követése az áruátvételkor; most csak mennyiség.
- Beszállító keresése/lapozása; most teljes lista. A tömeges beszállító-import (I3) kész, CSV-ből: [`import-module-design.md`](../../import-module-design.md), 6. pont. **Halasztva:** a beszerzési ár és a cikk–beszállító kapcsolat importja (nincs ilyen mező vagy modell a Purchasing/Catalog oldalon: az áruátvétel tételei készletmozgást adnak, nem törzsadatot; az I4/I6 szelet előfeltétele a Catalog árszelete); az XLSX/XLS (I2); a visszavonás (I5). A régi, kétszeres belső szóközt tartalmazó nevek (az írás előtti sorok) csak akkor egyeznek név alapján, ha a fájlbeli név ugyanígy tartalmazza a szóközt; az első mentés vagy import utáni név már összevont.
- A vevő/beszállító törzs közös címtárként való kezelése (jelenleg külön modell).
