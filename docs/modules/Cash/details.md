# Cash modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/Cash/AGENTS.md`](../../../modules/Cash/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `cash_registers`, `cash_sessions`, `cash_movements` táblák; `CashRegister`, `CashSession`, `CashMovement` modellek a `BelongsToTenant` traittal.
- Telephelyenként egy pénztár; pénztáranként egyszerre egy nyitott kassza.
- `/app/cash` oldal: pénztár létrehozása, kassza nyitása nyitó összeggel, befizetés/kifizetés és kihagyott eladás pótlása (sale típus, hivatkozással) rögzítése, kassza zárása a megszámolt készpénzzel (várt, megszámolt, eltérés), legutóbbi kasszák és mozgások; JSON-válasz is.
- A készpénzes POS-eladás a `Pos\Events\SaleCompleted` eseményen át automatikusan mozgást kap a telephely nyitott kasszájához (a kerekített fizetendő összeggel, `grossTotal + roundingTotal`, magyar forintnál 5/0 Ft szabály), az esemény `occurredAt` idejével; kártyás eladás nem mozdít készpénzt. Ha a mozgás nem rögzíthető, a hiba nem néma: `cash.sale_movement_failed` hibanapló és `cash.sale_movement.missed` auditsor készül, a kihagyott eladás kézzel pótolható.
- A pénznem a bérlő pénzneme; az összegek egész minor egységben, `Money`-val.
- Súgó: `/app/cash/help` (`cash/Help`), en/hu.
- **Modulkapu** (`Support\CashGate`): a modul kulcsa `cash-management` (egyezik a csomagok `cash-management` moduljával; a jogosultságok `cash-management.view` és `cash-management.manage`). Minden útvonalon és a `CashBook` belépési pontjain három feltétel együtt kell: a `cash-management.sessions` feature flag (alapból kikapcsolva, platform-szinten kapcsolható), a bérlő csomagja tartalmazza a `cash-management` modult és a `cash-management.sessions` funkciót (Üzlet csomagtól), és a felhasználónak jogosultsága van. A POS felé néző belépési pontok (`recordSale`, `recordRefund`, `windowSummary`) a `pos.cash-management` funkciót is kérik.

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
| 10 | nyitott kassza | készpénzes POS-eladás | mozgás a bruttó összeggel, az eladás idejével; kártyánál nincs | Teszt |
| 11 | Könyvelő | listázna vagy kezelne | 403 | Teszt (mátrix) |
| 12 | két napon átnyúló kassza | napi összesítő mindkét napra | ablak eleji egyenleg = nyitó + az ablak előtti mozgások, várt = ehhez az ablak mozgásai; megszámolt és eltérés csak a záró napon | Teszt |
| 13 | kikapcsolt flag vagy Start csomag | útvonal / szolgáltatás | 404 / 403; írás `module_unavailable`, olvasás üres, `recordSale` null | Teszt |
| 14 | aktív pénztár, nincs nyitott kassza | `SaleCompleted` | hibanapló és `cash.sale_movement.missed` audit, nincs néma kihagyás | Teszt |
| 15 | kihagyott POS-eladás | kézi sale mozgás hivatkozással | rögzül egyszer; ugyanaz a hivatkozás másodszor 422 | Teszt |
| 16 | pénztárral és kasszával rendelkező bérlő | véglegesítés (purger) | a mozgások, kasszák és pénztárak törlődnek, a bérlősor törölhető | Teszt |
| 17 | Pénztáros | pénztárat hozna létre | 403 (útvonal és szolgáltatás is); Tulajdonos és Vezető létrehozhat | Teszt |
| 18 | Pénztáros | zárás eltéréssel, indoklás nélkül | 422 a `note` mezőn, a kassza nyitva marad; indoklással lezárul, a `closing_note` rögzül; Vezető indoklás nélkül is zárhat | Teszt |
| 19 | két bérlő | azonos eladás-hivatkozás (`#5`) | mindkettő a saját mozgását kapja, a másik bérlőé nem ütközik | Teszt |
| 20 | ugyanaz a hivatkozás másodszor (POS) | `recordSale` és `recordRefund` | a meglévő mozgás tér vissza, nincs második mozgás; egyidejű ütközésnél (másik kapcsolat) is | Teszt (valódi második kapcsolat) |
| 21 | aktív pénztár nélküli telephely, a modul engedélyezett | készpénzes `SaleCompleted` | `cash.sale_movement.missed` audit `no_active_register` okkal; modul nélküli bérlőnél néma | Teszt |
| 22 | két kapcsolat, azonos hely | egyidejű pénztár-létrehozás | 422 `register_exists`, nincs 500 | Teszt (valódi második kapcsolat) |
| 23 | 20 kasszánál több, a legutóbbiak között nem szereplő nyitott kassza | oldal megnyitása | a nyitott kassza a mozgásűrlap választójában szerepel | Teszt |
| 24 | a határt meghaladó összeg (nyitó, megszámolt, mozgás vagy a várt összeg) | rögzítés | 422 `amount_too_large`, nincs 500 és nincs elveszett POS-mozgás hallgatólagosan | Teszt |
| 25 | kétszer beküldött azonos mozgás (azonos `operation_key`) | rögzítés | egy mozgás, azonos válasz (a kassza lezárása után is); eltérő adattal (összeg, típus, kassza, hivatkozás, megjegyzés) 422 | Teszt |
| 26 | tizedesvesszős vagy a pénznem pontosságát meghaladó összeg | rögzítés | a vessző elfogadott; a túl pontos összeg 422, nincs néma kerekítés | Teszt |
| 27 | inaktív telephely | kassza nyitása | 422, nincs kassza | Teszt |

## Nyilvános szerződések

- `Contracts\CashBook`: `registers`, `register`, `createRegister`, `current`, `sessions`, `session`, `movements`, `open`, `close`, `recordMovement` (opcionális `reference`, `occurredAt` és `operationKey`), `recordSale` (opcionális `occurredAt`), `recordRefund`, `dailySummary`, `rangeSummary`, `windowSummary` (félig nyitott `[startsAt, endsAt)` időablak, a határ saját időzónájával; a POS napi zárása a bérlői napi ablakkal hívja); bérlőre szűrve, kontextus nélkül `MissingTenantContext`.
  - **Ablak-alapú összesítő:** minden ablakra az egyenleg az ablak elejéről indul (a pénztár első érintett kasszájának nyitó összege plusz az ablak előtti mozgások), a várt összeg az utolsó érintett kassza ablak végi egyenlege (nyitó + az ablak előtti és az ablakbeli mozgások). Megszámolt összeg és eltérés csak abba az ablakba kerül, amelyikbe a kassza `closed_at` ideje esik; a lezárt és nyitott kasszák darabszáma ugyanezt követi. Egy pénztáron egy ablakban több kassza esetén az összeg pénztáronként az első nyitóra és az utolsó várt összegre épül (ismert korlát, lásd Nyitott feladatok).
  - **Felső korlát (P10i):** minden összeg (nyitó, megszámolt, mozgás) és a kassza számított várt összege legfeljebb `CashLimits::MAX_MINOR_AMOUNT` (2 000 000 000) a pénznem legkisebb egységében; a kérés 9 egész számjegyet enged, a szolgáltatás pénznemenként is ellenőriz, túllépésnél `CashOperationRejected::amountTooLarge()` (422, a POS-eladásnál a listener naplózza és auditálja).
  - **Összegek beolvasása:** a tizedesvessző és a pont is elfogadott (`1500,50` = `1500.50`); a pénznem tizedesjegyeinél pontosabb összeg (például forintnál `100.5`) elutasított (`invalid_amount`, 422), nem kerekítjük némán. A kassza nyitása csak aktív telephelyű pénztáron lehetséges, a pénztár-létrehozás egyidejű duplikátuma `register_exists`.
  - **Idempotencia:** a kézi mozgás űrlaponként generált `operation_key` kulcsot küld (bérlőnként egyedi); azonos kulcs és azonos adat (kassza, típus, összeg, hivatkozás, megjegyzés) a meglévő mozgást adja vissza, a kassza állapotának ellenőrzése előtt (lezárt kasszánál is), azonos kulcs eltérő adattal `duplicate_operation` (422). A `reference` bérlőnként egyedi (egyedi index): a `recordSale` és a `recordRefund` ugyanarra a hivatkozásra a meglévő mozgást adja, a kézi mozgás `duplicate_reference` hibát kap.
  - **Mozgás ideje:** az `occurredAt` a kassza nyitási idejére és az aktuális időre szorított; hiánya esetén a rögzítés ideje.
  - **Hiányzó pénztár vs. zárt kassza:** ha egy telephelyhez nincs aktív pénztár, a `recordSale` és a `recordRefund` `warning` naplót ír (`cash.sale_movement_skipped` / `cash.refund_movement_skipped`, `reason: no_active_register`) és `null`-t ad vissza. Ha van aktív pénztár, de nincs nyitott kassza, mindkettő `CashOperationRejected::noOpenSession()` kivételt dob (a visszárú hívója visszagördül; a `RecordCashSale` listener naplózza és auditálja). A `recordSale` ugyanarra a hivatkozásra idempotens: a második hívás a meglévő mozgást adja.
  - **Modulkapu:** kapu nélküli bérlőnél (flag ki vagy csomag nélkül) az olvasók (`registers`, `current`, `sessions`, `movements`, `windowSummary`) üres eredményt adnak, a `recordSale` és a `recordRefund` `null`-t, az írók (`createRegister`, `open`, `close`, `recordMovement`) `CashOperationRejected::moduleUnavailable()` kivételt dobnak. A felhasználó által hívott belépési pontok (`createRegister`, `open`, `close`, `recordMovement`: `cash-management.manage`; `sessions`, `session`, `movements`: `cash-management.view`) a szolgáltatásban is ellenőriznek; a POS felé néző belépési pontok (`registers`, `current`, `recordSale`, `recordRefund`, `windowSummary`) a hívó POS-jogosultságára támaszkodnak.
- `Contracts\CashRegisterData`, `CashSessionData`, `CashMovementData`, `CashDailySummaryData`, `CashSessionSummaryData`, `CashSessionStatus`, `CashMovementType`.
- `Contracts\CashOperationRejected` (ok-kulcsok a fordítási üzenethez, köztük `insufficient_cash`, `module_unavailable`, `duplicate_reference`, `reference_required`).

## Kiadott események

- `CashRegisterCreated`, `CashSessionOpened`, `CashSessionClosed`, `CashMovementRecorded` (`tenantId`, azonosítók, összegek, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.

## Figyelt események

- A saját eseményeit a `RecordCashAudit` naplózza (`cash.register.created`, `cash.session.opened`, `cash.session.closed`, `cash.movement.recorded`).
- `Pos\Events\SaleCompleted` → `RecordCashSale`: készpénzes eladásnál mozgás a nyitott kasszában az eladás idejével; hiba esetén `cash.sale_movement_failed` hibanapló és `cash.sale_movement.missed` auditsor (ok, hivatkozás, összeg), az eladás megmarad, a listener nem dob. Ha az eladás helyén nincs aktív pénztár, de a modul az adott bérlőnek engedélyezett, ugyanígy `no_active_register` okkal naplóz és auditál; modul nélküli bérlőnél a listener néma.

## Táblák

- `cash_registers` (`tenant_id`, `location_id`, `name`, `currency_code`, `active`; egyedi `(tenant_id, location_id)`, valamint `(tenant_id, id)`).
- `cash_sessions` (`tenant_id`, `register_id`, `status`, `opening_float`, `expected_cash`, `counted_cash`, `difference`, `opened_by`, `opened_at`, `closed_by`, `closed_at`; kompozit FK a pénztárra, RESTRICT).
- `cash_movements` (`tenant_id`, `session_id`, `type`, `amount` előjeles, `reference` (egyedi bérlőnként és típusonként), `operation_key` (egyedi bérlőnként, nullable), `note`, `actor_id`, `occurred_at`; kompozit FK a kasszára, cascade; listázó indexek `(tenant_id, occurred_at, id)` és `(tenant_id, session_id, occurred_at)`).

## Jogosultságok

- `cash-management.view` és `cash-management.manage` (Tulajdonos, Vezető, Pénztáros); `cash-management.registers.manage` és `cash-management.close.approve-difference` (Tulajdonos, Vezető); a mátrix a `docs/permissions.md` `## cash-management` szakaszában. A korábbi `cash.view` és `cash.manage` sorok a visszagörgetési ablak végéig a helyükön maradnak; a Core `2026_12_27_100000_grant_cash_management_permissions_to_existing_holders` adatmigrációja az új nevekre másolja a meglévő egyedi szerepkör- és közvetlen jogosultság-kiosztásokat.

## Adat életciklusa (P10j)

- Törlő: `Services\CashDataPurger` (`TenantDataPurger::TAG`): mozgások, kasszák, pénztárak sorrendben (a kompozit RESTRICT/cascade kulcsok miatt), a bérlő végleges törlése előtt.
- Export és törlési kérés: `Privacy\CashTenantData` (`TenantPersonalDataSource` és `TenantDataEraser`): a mozgások megjegyzése és kezelő-azonosítója, a kasszák nyitó/záró kezelője az exportba kerül; a törlési kérés nullázza őket, az összegek és időpontok (számviteli adat) megmaradnak.
- Megőrzés: a `cash.records` szabály (`modules/Core/config/retention.php`) számviteli, automatikusan nem törlődik.

## Nyitott feladatok

- Napi zárás riport, ÁFA-bontás, pénztárgép-fiskalizáció, nyugta; banki letét és átadás.
- Több pénztár egy telephelyen (most egy), pénztár inaktiválása és a kassza átadása.
- A POS-eladás és a készpénzmozgás egy tranzakcióban; most a POS commitja után külön tranzakció (hiba esetén naplózott és auditált kihagyás, kézi pótlással).
- Készpénzes visszárú/utalvány mozgástípus; most sale/in/out van.
- Nagy adathalmaz: a kassza- és mozgáslista 20 sorig lapozatlan.
- Egy pénztáron egy ablakban több kassza: az összesítő az első nyitó és az utolsó várt összeg alapján számol, a köztes kasszák átvitele nincs modellezve.
