# Cash – változásnapló

## 2.0.0 (fejlesztés alatt)

- Új Cash modul (`fountaintrade/module-cash` 2.0.0): pénztárak, kasszanyitás/zárás, pénzmozgások.
- `cash_registers`, `cash_sessions`, `cash_movements` táblák; `CashBook` szerződés és DTO-k.
- Telephelyenként egy pénztár, pénztáranként egy nyitott kassza; várt/megszámolt készpénz és eltérés záráskor.
- `CashRegisterCreated`, `CashSessionOpened`, `CashSessionClosed`, `CashMovementRecorded` események és audit.
- A készpénzes POS-eladás automatikus mozgást kap a nyitott kasszában (`SaleCompleted` listener).
- `/app/cash` oldal, en/hu felület és súgó; `cash.view` / `cash.manage` jogosultságok.
- Strukturált `warning` naplózás (`no_active_register` / `no_open_session`), ha a készpénzes eladás nem kerül kasszakönyvbe; a negatív `expected_cash` egyenleget okozó `out` mozgás elutasítása (`insufficient_cash`).
- `CashBook::recordRefund` (készpénzes visszatérítéshez, elégtelen kasszaegyenlegnél vagy zárt kasszánál `CashOperationRejected`), `CashBook::dailySummary` (`CashDailySummaryData`, `CashSessionSummaryData`) a napi záráshoz, valamint opcionális `reference` paraméter a `recordMovement()` híváson.
