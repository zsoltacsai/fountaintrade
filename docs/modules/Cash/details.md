# Cash modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/Cash/AGENTS.md`](../../../modules/Cash/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `cash_registers`, `cash_sessions`, `cash_movements` táblák; `CashRegister`, `CashSession`, `CashMovement` modellek a `BelongsToTenant` traittal.
- Telephelyenként egy pénztár; pénztáranként egyszerre egy nyitott kassza.
- `/app/cash` oldal: pénztár létrehozása, kassza nyitása nyitó összeggel, befizetés/kifizetés rögzítése, kassza zárása a megszámolt készpénzzel (várt, megszámolt, eltérés), legutóbbi kasszák és mozgások; JSON-válasz is.
- A készpénzes POS-eladás a `Pos\Events\SaleCompleted` eseményen át automatikusan mozgást kap a telephely nyitott kasszájához (a kerekített fizetendő összeggel, `grossTotal + roundingTotal`, magyar forintnál 5/0 Ft szabály); kártyás eladás nem mozdít készpénzt.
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

- `Contracts\CashBook`: `registers`, `register`, `createRegister`, `current`, `sessions`, `session`, `movements`, `open`, `close`, `recordMovement` (opcionális `reference`), `recordSale`, `recordRefund`, `dailySummary`, `rangeSummary`, `windowSummary` (félig nyitott `[startsAt, endsAt)` időablak, a határ saját időzónájával; a POS napi zárása a bérlői napi ablakkal hívja); bérlőre szűrve, kontextus nélkül `MissingTenantContext`.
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
