# Cash – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Cash/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Cash`.

## 2.1.0

- A modul kulcsa `cash-management` (egyezik a csomagokkal), a jogosultságok `cash-management.view` és `cash-management.manage`; új `cash-management.sessions` feature flag (alapból kikapcsolva). Az útvonalak és a `CashBook` belépési pontjai flaget, csomag-jogosultságot és jogosultságot is ellenőriznek (`Support\CashGate`).
- A napi összesítő ablak-alapú: ablak eleji egyenleg (nyitó + az ablak előtti mozgások), ablak végi várt összeg, megszámolt összeg és eltérés csak a záró ablakban; a több napon átnyúló kassza már nem torzít.
- `CashBook::recordSale` és `recordMovement` új, opcionális `occurredAt` paramétert kap (az eladás ideje, a kassza nyitására és az aktuális időre szorítva); a `recordSale` ugyanarra a hivatkozásra idempotens, és nyitott kassza nélkül (aktív pénztárnál) `CashOperationRejected`-et dob. A `RecordCashSale` a hibát naplózza és `cash.sale_movement.missed` auditsorral rögzíti.
- Kihagyott eladás kézi pótlása: `sale` típusú mozgás hivatkozással (egyszer rögzíthető).
- `CashDataPurger` (mozgás, kassza, pénztár sorrend) és `CashTenantData` (export és törlési kérés): a bérlő végleges törlése már nem bukik FK-hibával.
- Pénztárat csak a Tulajdonos és a Vezető hozhat létre (`cash-management.registers.manage`); eltérő számolt összeggel a Pénztáros csak kötelező indoklással zárhat (`closing_note`, bővítő migráció), az indoklás nélküli zárást a `cash-management.close.approve-difference` engedi (Tulajdonos, Vezető).
- A POS-hivatkozás (eladás és visszárú) bérlőnként egyedi (`(tenant_id, type, reference)` egyedi index, bővítő migráció): az ismételt vagy egyidejű rögzítés a meglévő mozgást adja vissza; az egyidejű pénztár-létrehozás 422 `register_exists`. Aktív pénztár nélkül is készül `cash.sale_movement.missed` audit (ha a modul engedélyezett).
- A hivatkozás-egyediségi migráció az index felvétele előtt determinisztikusan átnevezi a meglévő duplikátumokat (a legkisebb azonosító marad, a többi `<hivatkozás>#dup<azonosító>` alakú, adat nem törlődik), és `cash.movement_duplicate_references_renamed` figyelmeztetésben naplózza a darabszámot.
- Az összegek dokumentált felső korlátja (`CashLimits::MAX_MINOR_AMOUNT`, 2 000 000 000 a legkisebb egységben) a nyitóra, a megszámolt összegre, a mozgásra és a számított várt összegre is érvényes; túllépésnél 422 `amount_too_large` a 32 bites túlcsordulás (500) helyett.
- A mozgásűrlap nyitott kasszái a pénztárak aktuális kasszáiból épülnek, így 20-nál több újabb kassza mellett sem tűnik el a nyitott kassza.
- Idempotencia: új `operation_key` oszlop (bővítő migráció); a kézi mozgás űrlapja kulcsot küld, a `recordSale` és a `recordRefund` ugyanarra a hivatkozásra a meglévő mozgást adja.
- A `operation_key` visszajátszása az összes műveleti adatot (kassza, típus, összeg, hivatkozás, megjegyzés) összeveti, és a kassza állapotának ellenőrzése előtt fut, így a lezárt kasszánál is az eredeti mozgást adja.
- Az összegek tizedesvesszővel is megadhatók; a pénznem pontosságát meghaladó összeg (például forintnál `100.5`) elutasított a néma kerekítés helyett.
- Kassza csak aktív telephelyű pénztáron nyitható.
- Az audit-írás hibájának naplója tartalmazza az akciót, a bérlőt és az esemény kontextusát, így a kimaradt auditsor pótolható.
- Listázó indexek a `cash_movements` táblán (bővítő migráció).

## 2.0.1

- Új (Fable, Inventory 3. találat): a modul `LocationReferenceGuard`-ot (`TableLocationReferenceGuard`) címkéz a telephelyet hivatkozó oszlopaira; a hivatkozott telephely nem törölhető.

## 2.0.0

- A `RecordCashSale` a készpénzes eladás kerekített összegét (`grossTotal + roundingTotal`) rögzíti mozgásként; a POS visszárú a kerekített készpénzt adja vissza (`recordRefund`). A `CashBook` szerződés nem változott.
- `CashBook::windowSummary(startsAt, endsAt, locationId)`: a napi/időszaki összesítő félig nyitott `[startsAt, endsAt)` időablakra (a határok saját időzónájukat őrzik, tárolás előtt az alkalmazás időzónájára váltva); a `rangeSummary` ezt hívja, és a napot a hívó `CarbonImmutable` időzónájában értelmezi (UTC hívónál változatlan). A POS napi zárása a bérlői időzóna szerinti ablakkal hívja.
- Új Cash modul (`fountaintrade/module-cash` 2.0.0): pénztárak, kasszanyitás/zárás, pénzmozgások.
- `cash_registers`, `cash_sessions`, `cash_movements` táblák; `CashBook` szerződés és DTO-k.
- Telephelyenként egy pénztár, pénztáranként egy nyitott kassza; várt/megszámolt készpénz és eltérés záráskor.
- `CashRegisterCreated`, `CashSessionOpened`, `CashSessionClosed`, `CashMovementRecorded` események és audit.
- A készpénzes POS-eladás automatikus mozgást kap a nyitott kasszában (`SaleCompleted` listener).
- `/app/cash` oldal, en/hu felület és súgó; `cash.view` / `cash.manage` jogosultságok.
- Strukturált `warning` naplózás (`no_active_register` / `no_open_session`), ha a készpénzes eladás nem kerül kasszakönyvbe; a negatív `expected_cash` egyenleget okozó `out` mozgás elutasítása (`insufficient_cash`).
- `CashBook::recordRefund` (készpénzes visszatérítéshez, elégtelen kasszaegyenlegnél vagy zárt kasszánál `CashOperationRejected`), `CashBook::dailySummary` (`CashDailySummaryData`, `CashSessionSummaryData`) a napi záráshoz, valamint opcionális `reference` paraméter a `recordMovement()` híváson.
