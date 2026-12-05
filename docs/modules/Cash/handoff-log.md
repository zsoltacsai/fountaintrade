# Cash modul – átadási napló

A modul átadási naplója, az `AGENTS.md`-ből kiszervezve, változatlan bejegyzésekkel. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/Cash/AGENTS.md`](../../../modules/Cash/AGENTS.md). A részletek: [`details.md`](details.md).

Újabb bejegyzés kerüljön felülre.

### 2026-12-01, POS visszatérítés és napi összegzés (`recordRefund`, `dailySummary`)
- Készült: `CashBook::recordRefund` (készpénzes visszatérítéshez `Out` mozgás, elégtelen kasszaegyenlegnél vagy zárt kasszánál `CashOperationRejected` kivétel a hívó tranzakció visszagördítéséhez), `CashBook::dailySummary` (`CashDailySummaryData`, `CashSessionSummaryData`), opcionális `reference` paraméter a `recordMovement()` híváson; `CashManagementTest` szerződéses teszt.
- Kipróbálva: teljes helyi CI (`docker compose run --rm ci` — **1257 teszt / 6466 assertion**), `scripts/ci-compat.sh` (`8cebef0` zöld az új sémán).
- Nincs kipróbálva: böngészős kézi kör.

### 2026-12-01, Day 3–7 QA-javítás (kimaradt eladás naplózása és negatív egyenleg tiltása)
- Készült: a `recordSale()` strukturált `warning` naplót (`cash.sale_movement_skipped`, `no_active_register` / `no_open_session`) ír aktív pénztár vagy nyitott kassza hiányában; a `recordMovement()` `CashOperationRejected::insufficientCash()` kivétellel tiltja a negatív `expected_cash` egyenleget (en/hu üzenettel); `CashManagementTest` regressziós tesztek.
- Kipróbálva: teljes tesztkészlet (1226 teszt / 6184 assertion), Pint, PHPStan + phpat, `ft:i18n:check` (1108 kulcs).
- Nincs kipróbálva: böngészős próba.

### 2026-12-01, Claude, Cash alap (Day 4)
- Készült: a modul, a három tábla, a `CashBook` szerződés, a négy esemény és audit, a `/app/cash` oldal és súgó, a jogosultságok és a tesztek; a POS készpénzes eladás mozgása.
- Kipróbálva: fókuszált tesztek, teljes készlet, frontend check/build, MariaDB migráció, böngészős folyamat (a központi naplóban).
- Nincs kipróbálva: nyugta/fiskalizáció/banki letét (nincs), angol böngészős kör, éles telepítés.
