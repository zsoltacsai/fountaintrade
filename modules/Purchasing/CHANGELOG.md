# Purchasing – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Purchasing/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Purchasing`.

## 2.1.0

- A rendelés tételét lezáró részátvétel a korábbi részátvételek összegeit levonja a tétel összegéből, így a bevételezések összege egyezik a rendelés összegével (kerekítés).
- A Purchasing kéréseinek jogosultság-ellenőrzése a `FormRequest::authorize()`-ban van: jogosulatlan szerepkör hibás törzzsel is 403-at kap.
- Az önálló bevételezés elutasítja az inaktív (így az anonimizált) beszállítót; a 0 egységköltségű sor nem lesz az utolsó beszerzési ár.
- Csomag-kapu: az összes Purchasing útvonal `entitlement:purchasing` mögött van, a rendelések útvonalai emellett `entitlement:purchasing,purchasing.orders` mögött is (csomag nélküli vagy Start csomagú bérlőnek 403, az Üzlet csomagtól elérhető).
- Az önálló és a rendeléshez kötött bevételezés, valamint a rendelés létrehozása egyidejű írásnál (`1020 Record has changed since last read`, holtpont) legfeljebb háromszor próbálkozik újra, szerverhiba helyett.
- A bevételezés készletmozgásai `source_type = purchasing.receipt` és `source_id = <bizonylat>` hivatkozást kapnak.
- Bevételezés-sztornó: `POST /app/purchasing/receipts/{receipt}/reverse` a `purchasing.receipts.reverse` jogosultsággal (Tulajdonos, Vezető) és kötelező indokkal; ellenbizonylat a `purchasing_receipt_reversals` táblában (bővítő migráció `2026_12_15_100000`), a készletet negatív `adjustment` mozgás veszi vissza (`source_type = purchasing.receipt_reversal`), a rendelés átvett mennyisége és állapota újraszámolódik, új `PurchaseReceiptReversed` esemény és `purchasing.receipt.reversed` audit; a sztornózott bizonylat nem számít a riportban, az utolsó árban és a szállítólevélszám-ellenőrzésben. A `PurchaseReceiptData` új, opcionális `reversedAt` mezőt kap (additív).
- A beszállító törlése 409-et ad (`supplier_has_open_orders`), ha van piszkozat, megrendelt vagy részben beérkezett rendelése.
- Adatvédelem: a hiánnyal lezárás indoka (`close_reason`), a szállítólevél-felülbírálás indoka és a sztornó indoka bekerül a beszállítói és a munkaterület-exportba, a törlők üresítik, a megőrzési anonimizáló a sztornó indokát és szerzőjét is üríti.
- A rendelés létrehozása, módosítása és megrendelése, valamint a beszállító törlése előbb a beszállító sorát zárolja, az ellenőrzés a zár után fut; a módosítás és a megrendelés is háromszor próbálkozik.
- `PurchaseReportSource::receiptsBetween`: a határok félnyitott `[from, to)` pillanatok (korábban a nap kezdete és vége UTC-ben).
- `PurchaseReceiptSummary` új, kötelező mezője: `currencyCode`.

## 2.0.1

- Új `Contracts\OpenPurchaseOrders` (`count()`) a vezérlőpult nyitott beszerzés kártyájához.
- Új (Fable, Inventory 3. találat): a modul `LocationReferenceGuard`-ot (`TableLocationReferenceGuard`) címkéz a telephelyet hivatkozó oszlopaira; a hivatkozott telephely nem törölhető.

## 2.0.0

- Hiánnyal lezárás (D18 B) a `purchasing.orders` feature flag mögött: `POST /app/purchasing/orders/{order}/close-short` a részben beérkezett rendelést új végállapotba (`closed_short`) viszi kötelező indokkal; az átvett mennyiség marad, a művelet a `purchasing.orders.close` joghoz kötött, auditált. A `PurchaseOrderChanged` új `CLOSED_SHORT` művelettel és opcionális `reason` mezővel bővült.
- Szállítólevélszám-figyelmeztetés (D19 B): ugyanannál a beszállítónál már rögzített szám esetén a bevételezés 422 `delivery_note_conflict`-ot ad az ütköző bevételezés megjelölésével; `delivery_note_override_reason` indokkal tudatosan felülbírálható, a bizonylaton és az auditban (`PurchaseReceived`, opcionális `deliveryNoteOverrideReason`). Más beszállítónál azonos szám nem ütközés.
- Új bővítő migráció (`2026_12_12_100000`): `purchasing_orders.closed_at`/`closed_by`/`close_reason`, `purchasing_receipts.delivery_note_override_reason` és egy nem egyedi index; a megőrzési anonimizálás üríti az új szabad szöveges mezőket; új en/hu fordítási kulcsok.
- Új, additív `Contracts\PurchaseReportSource` (`receiptsBetween`) és `PurchaseReceiptSummary`: áruátvétel-sorok tételsorok nélkül a Reports modul riportjához (`Purchasing\EloquentPurchaseReportSource`); a `PurchaseReceiptDirectory` változatlan.
- Beszerzési rendelés a `purchasing.orders` feature flag mögött (alapból kikapcsolva): piszkozat, szerkesztés, megrendelés és lemondás, bérlőnkénti sorszámmal, tételenkénti ÁFA-számítással, állapotgéppel (`draft`, `ordered`, `partially_received`, `received`, `cancelled`), idempotens megrendeléssel és lemondással, `PurchaseOrderChanged` eseménnyel és audittal.
- Új táblák (bővítő migráció): `purchasing_orders`, `purchasing_order_lines`, `purchasing_order_sequences`.
- Új végpontok: `GET|POST /app/purchasing/orders`, `PUT /app/purchasing/orders/{order}`, `POST /app/purchasing/orders/{order}/place` és `/cancel`; új Vue oldal (`purchasing/Orders`), en/hu fordítások és súgószöveg.
- Additív: az `InvalidPurchase` három új oka (`inactive_supplier`, `order_not_editable`, `invalid_order_transition`); az import-visszavonás védője és az adatalanyi jogok, a munkaterület-export/törlés és a számviteli idő utáni anonimizálás a rendelést is kezeli.
- Belső: az áruátvétel és a rendelés közös tételfeldolgozója (`PurchaseLinePreparer`) és közös kérés-normalizálója (`NormalizesPurchaseLines`); az áruátvétel viselkedése változatlan.
- Az áruátvétel és a rendelés tételfeldolgozása: a tizedesvesszős egységköltség (`1000,50`) elfogadott; a 32 bites `INT` oszlopokat meghaladó tétel- és bizonylat-összeg 422 (`amount_too_large`), nem adatbázis-hiba; a rendelés végpontjai bérlő nélkül nem esnek vissza `HUF`-ra.
- Bevételezés beszerzési rendeléshez kötve a `purchasing.orders` feature flag mögött: `POST /app/purchasing/orders/{order}/receipts`, részleges és teljes átvétel a rendelés egységköltségével, tételenkénti `received_quantity`, a rendelés állapota `partially_received` / `received` (`PurchaseOrderChanged` esemény és audit), a nyitottnál több mennyiség elutasítva (`over_receipt`), az egész bevételezés egy tranzakcióban (hiba esetén a készlet is visszagördül).
- Idempotencia-kulcs (`idempotency_key` vagy `Idempotency-Key` fejléc, bérlőnként egyedi): az ismétlés az eredeti bizonylatot adja (200, `replayed`), a más kéréssel használt kulcs 422 (`idempotency_conflict`). Az önálló áruátvételnél a kulcs opcionális (a régi kliensek változatlanul működnek), a felület küld egyet.
- Szállítólevélszám (`delivery_note_number`) a bevételezésen; az áruátvétel `order_id` hivatkozást is hordozhat.
- Új, bővítő migráció (`2026_12_10_100000`): `purchasing_order_lines.received_quantity`, `purchasing_receipts.order_id` / `delivery_note_number` / `idempotency_key` / `idempotency_hash`, `purchasing_receipt_lines.order_line_id`.
- Additív szerződésváltozás: `PurchaseReceiptData` (`orderId`, `deliveryNoteNumber`), `PurchaseReceiptLineData` (`orderLineId`), `PurchaseReceived` (`orderId`), `PurchaseOrderChanged` (`PARTIALLY_RECEIVED`, `RECEIVED`), `InvalidPurchase` (`over_receipt`, `unknown_order_line`, `idempotency_conflict`).
- Új UI: „Áru átvétele” panel a `purchasing/Orders.vue` oldalon; en/hu fordítások.
- Belső: közös `ReceiptStore` (az önálló és a rendeléshez kötött bevételezés), `OrderAnnouncer`, `Quantity`, `ReceiptPresenter`.
- A megőrzési anonimizálás a bevételezés szállítólevélszámát is üríti; a `PurchaseReceived` audit-kontextusa az `order_id` kulcsot csak rendeléshez kötött átvételnél hordozza; az önálló átvétel idempotencia-ujjlenyomata a tételek sorrendjétől és írásmódjától független.
- Utolsó beszerzési ár javaslata a rendelés-űrlapon a `purchasing.orders` feature flag mögött: `GET /app/purchasing/orders/last-price` (a termék legutóbbi bevételezési egységköltsége a bérlő pénznemében, azonos beszállítótól előnyben), az űrlap a cikkszám megadásakor megjeleníti és az üres egységköltséget kitölti; a lekérdezésszám a termékek számától független.
- Új bővítő migráció (`2026_12_11_100000`): index a `purchasing_receipt_lines (tenant_id, product_id, id)` oszlopaira; új en/hu fordítási kulcsok.
- Adatvédelmi alapok S8: `Privacy\SupplierTenantData` (bérlői export és a munkaterület törlésekor az összes beszállító anonimizálása, a bevételezések maradnak); a szolgáltató címkézi a Core szerződésekhez.
- Adatvédelmi alapok S8 QA: a munkaterület törlésekor a beszállítók anonimizálása csak a módosult sort számolja.
- Adatvédelmi alapok S7 (7a., D4): `Privacy\SupplierPersonalDataSource` és `SupplierPersonalDataEraser` (beszállító export és anonimizálás; a bevételezések maradnak).
- Adatvédelmi alapok S7 QA: a beszállító törlésekor a bevételezések szabad szövegű megjegyzése is ürül, az export tartalmazza a megjegyzéseket (`SupplierPersonalDataEraser`, `SupplierPersonalDataSource`).
- Adatvédelmi alapok: `Privacy\ExpiredReceiptAnonymizer` (`ExpiredRecordAnonymizer`): a számviteli idő lejárta után a bevételezések beszállító-hivatkozása és neve, megjegyzése és a készítő azonosítója ürül; az összegek maradnak.
- Adatvédelmi alapok QA: az `ExpiredReceiptAnonymizer` a bevételezés-sorok leírását is anonimizálja.

- Import (I3): `SupplierImportTarget` (`suppliers` célpont, kulcsok: adószám, majd név), a beszállítót az űrlap és az import is a `Services\SupplierWriter`-en át írja (`SupplierInputNormalizer`, `SupplierRules`); új, bővítő migráció: `purchasing_suppliers.tax_number_key` (nullable) és `(tenant_id, tax_number_key)` index, `ft:purchasing:backfill-supplier-tax-number-key` (a telepítés expand-lépése), lusta bérlőnkénti javítás. `SupplierCreated` / `SupplierUpdated` új, opcionális záró `importRunId` paramétert kap. A beszállító neve az írásnál összevonja az ismétlődő szóközöket.

- Új Purchasing modul (`fountaintrade/module-purchasing` 2.0.0): bérlői beszállítói törzs és áruátvételek.
- `purchasing_suppliers` / `purchasing_receipts` / `purchasing_receipt_lines` táblák; `SupplierDirectory`, `SupplierData`, `PurchaseReceiptDirectory`, `PurchaseReceiptData`, `PurchaseReceiptLineData` szerződések.
- Beszállító CRUD és áruátvétel (`/app/purchasing`), en/hu felület és súgó; nettó/ÁFA/bruttó a Core `VatCalculator`-ral, bérlői pénznemben.
- Az áruátvétel az Inventory `StockLedger`-en `receipt` készletmozgást ad; hiba esetén teljes visszagördülés.
- `SupplierCreated`, `SupplierUpdated`, `SupplierDeleted`, `PurchaseReceived` események és audit; `purchasing.view` / `.manage` jogosultságok.
- `PurchaseReceiptDirectory::between(from, to)` a riportokhoz (zárt időszak, `received_at` szerint).
- Beszerzési rendelés, devizás beszerzés és készletértékelés nélkül (későbbi szeletek).
