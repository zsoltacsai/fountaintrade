# Cash modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Cash modulra vonatkozik.

## Felelős

- Ügynök: **Cash** (a terv 4. pontja). Ág: `feature/pos-cash-management`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

Pénztárak, kasszanyitás és -zárás, pénzmozgások: a készpénz nyomon követése telephelyenként, a napi zárás várt és megszámolt készpénzének összevetése. A pénztárgép-fiskalizáció, a nyugta és a banki letét külön szeletek.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `cash_registers`, `cash_sessions`, `cash_movements` táblák; `CashRegister`, `CashSession`, `CashMovement` modellek a `BelongsToTenant` traittal.
- Telephelyenként egy pénztár; pénztáranként egyszerre egy nyitott kassza.
- `/app/cash` oldal: pénztár létrehozása, kassza nyitása nyitó összeggel, befizetés/kifizetés rögzítése, kassza zárása a megszámolt készpénzzel (várt, megszámolt, eltérés), legutóbbi kasszák és mozgások; JSON-válasz is.
- A készpénzes POS-eladás a `Pos\Events\SaleCompleted` eseményen át automatikusan mozgást kap a telephely nyitott kasszájához; kártyás eladás nem mozdít készpénzt.
- A pénznem a bérlő pénzneme; az összegek egész minor egységben, `Money`-val.
- Súgó: `/app/cash/help` (`cash/Help`), en/hu.
- Nincs feature flag: a Tulajdonos, a Vezető és a Pénztáros számára teljes szelet.

## Elfogadási feltételek

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | A és B bérlő | A listáz | csak A pénztárai/kasszái/mozgásai | Teszt |
| 2 | A felhasználója | B kasszáját zárja | 422, B kasszája változatlan | Teszt |
| 3 | Vezető | pénztárat hoz létre | létrejön, a pénznem a bérlőé, audit készül | Teszt |
| 4 | ugyanaz a telephely | második pénztár | 422 | Teszt |
| 5 | inaktív telephely | pénztár | 422 | Teszt |
| 6 | nyitott kassza | újabb nyitás | 422 | Teszt |
| 7 | nyitott kassza | befizetés/kifizetés | a várt készpénz változik, audit készül | Teszt |
| 8 | nyitott kassza | zárás eltérő megszámolt összeggel | a különbözet rögzítve, a kassza lezárva | Teszt |
| 9 | lezárt kassza | mozgás | 422, nincs mozgás | Teszt |
| 10 | nyitott kassza | készpénzes POS-eladás | mozgás a bruttó összeggel; kártyánál nincs | Teszt |
| 11 | Könyvelő | listázna vagy kezelne | 403 | Teszt (mátrix) |

## Nyilvános szerződések

- `Contracts\CashBook`: `registers`, `register`, `createRegister`, `current`, `sessions`, `session`, `movements`, `open`, `close`, `recordMovement` (opcionális `reference`), `recordSale`, `recordRefund`, `dailySummary`, `rangeSummary`; bérlőre szűrve, kontextus nélkül `MissingTenantContext`.
  - **Hiányzó pénztár vs. zárt kassza:** ha egy telephelyhez egyáltalán nincs aktív pénztár konfigurálva, a `recordSale` és a `recordRefund` szándékosan `warning` naplót ír (`cash.sale_movement_skipped` / `cash.refund_movement_skipped`, `reason: no_active_register`) és `null`-t ad vissza (így a kasszamodul nélküli telephelyen az eladás és a visszárú is működik). Ha viszont létezik aktív pénztár a telephelyen, de nincs nyitott kassza (`no_open_session`), a `recordRefund` `CashOperationRejected::noOpenSession()` kivételt dob, így a hívó visszárú-tranzakció teljes egészében visszagördül.
- `Contracts\CashRegisterData`, `CashSessionData`, `CashMovementData`, `CashDailySummaryData`, `CashSessionSummaryData`, `CashSessionStatus`, `CashMovementType`.
- `Contracts\CashOperationRejected` (ok-kulcsok a fordítási üzenethez, köztük `insufficient_cash`).

## Kiadott események

- `CashRegisterCreated`, `CashSessionOpened`, `CashSessionClosed`, `CashMovementRecorded` (`tenantId`, azonosítók, összegek, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.

## Figyelt események

- A saját eseményeit a `RecordCashAudit` naplózza (`cash.register.created`, `cash.session.opened`, `cash.session.closed`, `cash.movement.recorded`).
- `Pos\Events\SaleCompleted` → `RecordCashSale`: készpénzes eladásnál mozgás a nyitott kasszában; hiba esetén naplóz, az eladás megmarad.

## Táblák

- `cash_registers` (`tenant_id`, `location_id`, `name`, `currency_code`, `active`; egyedi `(tenant_id, location_id)`, valamint `(tenant_id, id)`).
- `cash_sessions` (`tenant_id`, `register_id`, `status`, `opening_float`, `expected_cash`, `counted_cash`, `difference`, `opened_by`, `opened_at`, `closed_by`, `closed_at`; kompozit FK a pénztárra, RESTRICT).
- `cash_movements` (`tenant_id`, `session_id`, `type`, `amount` előjeles, `reference`, `note`, `actor_id`, `occurred_at`; kompozit FK a kasszára, cascade).

## Jogosultságok

- `cash.view` és `cash.manage` (Tulajdonos, Vezető, Pénztáros); a mátrix a `docs/permissions.md` `## cash` szakaszában.

## Nyitott feladatok

- Napi zárás riport, ÁFA-bontás, pénztárgép-fiskalizáció, nyugta; banki letét és átadás.
- Több pénztár egy telephelyen (most egy), pénztár inaktiválása és a kassza átadása.
- A POS-eladás és a készpénzmozgás egy tranzakcióban; most a POS commitja után külön tranzakció (hiba esetén naplózott kihagyás).
- Készpénzes visszárú/utalvány mozgástípus; most sale/in/out van.
- Nagy adathalmaz: a kassza- és mozgáslista 20 sorig lapozatlan.

## Szerződés-igények

- **Architekt:** a zárás/riport szelethez hosszabb, lapozott olvasás és a napi zárás összesítő szerződése; a POS és Cash tranzakciós összekötése az esemény helyett közös egységgel (későbbi döntés).

## Átadási napló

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
