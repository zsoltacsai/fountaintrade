# Cash – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Cash/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Cash`.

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
