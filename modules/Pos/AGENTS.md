# POS modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a POS modulra vonatkozik.

## Felelős

- Ügynök: **POS** (a terv 4. és 20. pontja). Ág: `feature/pos-cash-management`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A kassza online eladásának alapja: eladás rögzítése telephelyen, katalógus- és kézi tételekkel, készletkiadással, készpénz- vagy kártyás fizetéssel. A nyugta, a visszárú, a készpénz-visszajáró számítás bonyolultabb esetei, az offline PWA és a fiskalizáció későbbi szeletek.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `pos_sales` és `pos_sale_lines` táblák, `Models\Sale` / `SaleLine` a `BelongsToTenant` traittal.
- `/app/pos` oldal: telephely- és vevőválasztás, dinamikus tételek (katalógus-cikkszám vagy kézi leírás, mennyiség, nettó egységár, ÁFA-kulcs), készpénz/kártya fizetés, megjegyzés, legutóbbi eladások listája; JSON-válasz is.
- A katalógus-cikkszámmal megadott tétel a `Contracts\StockLedger` szerződésen keresztül kiadja a készletet a telephelyről; elégtelen készletnél az eladás nem jön létre.
- A vevő a `Contracts\CustomerDirectory` szerződésen ellenőrzött, opcionális hivatkozás; az eladás a vevő azonosítóját tárolja, nem másolja az adatait.
- Az eladás a `Contracts\TenantDirectory`-ből kapott bérlői pénznemben számol; az ÁFA a Core `Contracts\Vat\VatCalculator`-ával, a megadott bázispontos kulccsal.
- Súgó: `/app/pos/help` (`pos/Help`), en/hu.
- Nincs feature flag: a Tulajdonos, a Vezető és a Pénztáros számára teljes szelet.

## Elfogadási feltételek

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | A és B bérlő, B-nek eladása | A listáz | B eladása nem látszik | Teszt |
| 2 | A felhasználója | B telephelyére/vevőjére hivatkozik | 422, nem keletkezik eladás | Teszt |
| 3 | Vezető vagy Pénztáros | készpénzes eladást rögzít | a nettó/ÁFA/bruttó helyes, a visszajáró a kapott összegből számol | Teszt |
| 4 | Vezető | kártyás eladást rögzít katalógus-tétellel | a készlet a telephelyen csökken, a mozgás `issue` | Teszt |
| 5 | nincs elég készlet | katalógus-tételt ad el | 422, nincs eladás, a készlet változatlan | Teszt |
| 6 | inaktív telephely | eladna | 422, nincs eladás | Teszt |
| 7 | kevés készpénz | készpénzes eladást küld | 422, nincs eladás | Teszt |
| 8 | Könyvelő | listázna vagy eladna | 403 | Teszt (mátrix) |
| 9 | sikeres eladás | lefut | `pos.sale.completed` audit a bérlővel, aktorral, összegekkel | Teszt |
| 10 | nincs bérlő-kontextus | a szerződést hívja | `MissingTenantContext` | Teszt |
| 11 | nyitott kassza a telephelyen | készpénzes eladás | a Cash modul mozgást rögzít; kártyánál nem | Teszt |

## Nyilvános szerződések

- `Contracts\SaleDirectory`: `find(id): ?SaleData`, `recent(limit = 20): list<SaleData>`, `between(CarbonImmutable $from, CarbonImmutable $to): list<SaleData>` (zárt időszak, `completed_at` szerint); bérlőre szűrve, kontextus nélkül `MissingTenantContext`.
- `Contracts\SaleData`, `SaleLineData`, `PaymentMethod` (`cash`, `card`).

## Kiadott események

- `Events\SaleCompleted` (`tenantId`, `saleId`, `locationId`, `customerId`, `currencyCode`, `paymentMethod`, net/vat/gross, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.

## Figyelt események

- A saját `SaleCompleted` eseményét a `RecordPosAudit` naplózza (`pos.sale.completed`, subject `pos_sale`). A Cash modul ugyanezt figyeli a készpénzes mozgáshoz.

## Táblák

- `pos_sales` (`tenant_id`, `location_id`, `customer_id` nullable, `currency_code`, `payment_method`, net/vat/gross/paid/change egész minor egységben, `note`, `actor_id`, `completed_at`; egyedi `(tenant_id, id)`, indexek).
- `pos_sale_lines` (`tenant_id`, `sale_id`, `product_id` nullable, `description`, `quantity` `decimal(12,3)`, `unit_price_net`, `vat_rate_basis_points`, net/vat/gross; kompozit FK a `pos_sales` `(tenant_id, id)` kulcsára, cascade).

## Jogosultságok

- `pos.sales.view` és `pos.sales.sell` (Tulajdonos, Vezető, Pénztáros); a mátrix a `docs/permissions.md` `## pos` szakaszában.

## Nyitott feladatok

- Nyugta, nyomtatás, QR-token, e-mailes nyugta; visszárú és sztornó; részleges fizetés és több fizetési mód.
- Árazás (Pricing) és akciók; most a nettó egységár kézi, az ÁFA-kulcs a felületről jön (27/18/5/0), nem a Core ÁFA-törzsből.
- Vevő keresése/lapozása nagy adathalmazon; a mostani keresés a Customers szerződés 20 találatáig megy.
- Készlet negatívba engedése (ha a kassza így dönt) az Inventory szerződésében; most tiltott.
- Offline PWA és eszköz-párosítás; a jelenlegi oldal online.
- Az eladás és a készpénzmozgás egy tranzakcióban: most a POS commitja után a Cash listener külön tranzakcióban rögzít; hiba esetén az eladás megmarad, a mozgás kimarad (naplózva).

## Szerződés-igények

- **Architekt:** a későbbi Invoicingnak/Sale-riportnak stabil, lapozott eladás-olvasó szerződés (a mostani `find`/`recent` szűk); a nyugta és a visszárú szelethez a `SaleData` bővítése.

## Átadási napló

Újabb bejegyzés kerüljön felülre.

### 2026-12-01, Day 3–7 QA-javítás (ÁFA-kulcs korlátozása)
- Készült: a `StoreSaleRequest` `lines.*.vat_rate_bp` szabálya `Rule::in([0, 500, 1800, 2700])`-ra szűkítve; `SaleManagementTest` 422-es regressziós tesztek.
- Kipróbálva: teljes tesztkészlet (1226 teszt / 6184 assertion), Pint, PHPStan + phpat, `ft:i18n:check`.
- Nincs kipróbálva: az országos ÁFA-törzs bekötése (későbbi szelet).

### 2026-12-01, Claude, POS alap (Day 4)
- Készült: a modul, a táblák, a szerződés és esemény, a `Checkout` szolgáltatás, a `/app/pos` oldal és súgó, a jogosultságok és a tesztek; a Cash integráció a `SaleCompleted` eseményen át.
- Kipróbálva: fókuszált tesztek, teljes készlet, frontend check/build, MariaDB migráció, böngészős folyamat (a központi naplóban).
- Nincs kipróbálva: nyugta/visszárú/offline (nincs), angol böngészős kör, éles telepítés.
