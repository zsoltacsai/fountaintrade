# Pos modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/Pos/AGENTS.md`](../../../modules/Pos/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `pos_sales` (kriptográfiailag véletlen `receipt_token`), `pos_sale_lines`, `pos_returns`, `pos_return_lines`, `pos_daily_closings` táblák; modellek a `BelongsToTenant` traittal.
- `/app/pos` oldal: telephely- és vevőválasztás, dinamikus tételek, ország szerinti Core ÁFA-törzsválasztó, készletkiadás (`StockLedger`), készpénz/kártya fizetés, visszajáró, eladáslista; a `receipt_token` **soha** nem kerül a lista- (`index`) és részlet- (`show`) válaszba.
- Nyugta: `/app/pos/sales/{sale}/receipt` (jogosultsághoz kötött nyomtatási nézet) és nyilvános `/receipt/{token}` (`throttle:receipt`, érvénytelen tokenre 404); `pos/Receipt` Vue oldal `@media print` stílussal és `BaconQrCode` alapú SVG QR-kóddal (`data:image/svg+xml;base64,...`).
- Részleges visszárú és teljes sztornó: `/app/pos/sales/{sale}` (`Show`), `POST /app/pos/sales/{sale}/returns` és `POST /app/pos/sales/{sale}/storno`; `lockForUpdate()` az eladáson és a tételeken, egész számú `Money` + `VatCalculator` arányos számítás (`net + vat === gross`), készlet-visszavételezés a `StockLedger`-en, készpénzes visszatérítés a `CashBook::recordRefund`-on át (elégtelen kasszaegyenlegnél / zárt kasszánál teljes visszagördülés lefordított hibával).
- Napi zárás: `/app/pos/closings` (`Closings`), `POST /app/pos/closings`, `/app/pos/closings/{closing}` (`ClosingShow`); időszaki/napi előnézet és mentett zárás ÁFA-kulcsonkénti és fizetési módonkénti bontással, valamint a `CashBook::dailySummary` napi kasszaállapotával összekapcsolva.
- Új eladás és visszáru egy tenanton belüli tranzakciós bizonylatsorozatból kap `FT-000001` alakú `receipt_number` értéket. A visszáru külön módosító-bizonylat számot kap, és a `sale_id` az eredeti eladáshoz köti. Korábbi sorok sorszáma null marad; nem következtetünk belső adatbázis-azonosítóból. A prefix jelenleg alapértelmezett `FT-`, beállítási felület még nincs.
- Időzóna: a megjelenített időpontok (`completed_at_formatted`, `returned_at_formatted`, `closed_at_formatted`, a nyilvános nyugtán is) a Core `TenantTimezone` szerinti bérlői időzónában készülnek (hiányzó profil vagy érvénytelen érték: `Europe/Budapest`); a nyers `*_at` ISO érték és a tárolás UTC. **Nem változott** (alkalmazás-időzóna, alapból UTC): a napi zárás és az eladás-/visszárú-lista `between` napi határa (`startOfDay`/`endOfDay`), a `closing_date`, a zárás dátum-alapértéke és az `index` „mai nap” értéke, valamint a `SaleController` ÁFA-opciólistájának napja; magyar bérlőnél a `Checkout` ÁFA-kulcsának napja Budapest szerinti. Következmény: egy 00:30-kor (Budapest) rögzített eladás a nyugtán a Budapest szerinti napon látszik, a napi zárásban viszont az UTC nap alá esik; a záráslistán és a záráson ezért a `closing_date` (UTC-nap) és a `closed_at_formatted` (bérlői zóna) eltérhet (a 00:30-kor lezárt nap `closing_date`-je az előző nap, a `closed_at_formatted` a Budapest szerinti új nap); a határ átállítása a zárások és a `CashBook::dailySummary` közös döntése (lásd „Nyitott feladatok”).
- Súgó: `/app/pos/help` (`pos/Help`), en/hu.
- Nincs feature flag: a Tulajdonos, a Vezető és a Pénztáros számára teljes szelet; a Könyvelő a napi zárásokat olvashatja (`pos.closings.view`).

## Elfogadási feltételek

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | A és B bérlő, B-nek eladása/visszárúja/zárása | A listáz vagy lekér | B adatai nem látszanak, közvetlen lekérésre 404 | Teszt |
| 2 | A felhasználója | B telephelyére/vevőjére hivatkozik | 422, nem keletkezik eladás | Teszt |
| 3 | Vezető vagy Pénztáros | készpénzes eladást rögzít | a nettó/ÁFA/bruttó helyes, a visszajáró számol, 64 hex karakteres `receipt_token` készül | Teszt |
| 4 | eladás készült | az eladáslistát vagy részletet (`index`/`show`) lekéri | a `receipt_token` nem szerepel a válaszban | Teszt |
| 5 | érvényes `receipt_token` | vendég lekéri a `GET /receipt/{token}` végpontot | 200, nyugta és QR; hibás tokenre 404 | Teszt |
| 6 | katalógus-tételes eladás | részleges visszárút vagy sztornót rögzít | a készlet nő, a nyitott kassza csökken, túlmennyiség és dupla sztornó 422 | Teszt |
| 7 | készpénzes eladás, kevés pénz a kasszában | készpénzes visszatérítést küld | 422 lefordított hibával, a visszárú és a készlet is visszagördül | Teszt |
| 8 | eladások vegyes ÁFA-val és visszárúval | napi zárást készít | az ÁFA-kulcs, fizetési mód és kasszaösszesítő pontos; duplikált zárás 422 | Teszt |
| 9 | Könyvelő | eladna, visszavételezne vagy zárna | 403; a napi zárást (`pos.closings.view`) viszont látja | Teszt (mátrix) |
| 10 | sikeres eladás / visszárú / zárás | lefut | `pos.sale.completed` / `pos.sale.returned` / `pos.closing.created` audit | Teszt |

## Nyilvános szerződések

- `Contracts\SaleDirectory`: `find(id): ?SaleData`, `recent(limit = 20): list<SaleData>`, `between(CarbonImmutable $from, CarbonImmutable $to): list<SaleData>`; bérlőre szűrve, kontextus nélkül `MissingTenantContext`.
- `Contracts\ReturnDirectory`: `find(id): ?SaleReturnData`, `forSale(saleId): list<SaleReturnData>`, `between(CarbonImmutable $from, CarbonImmutable $to): list<SaleReturnData>`.
- `Contracts\DailyClosingDirectory`: `find(id): ?DailyClosingData`, `recent(limit = 30): list<DailyClosingData>`, `between(CarbonImmutable $from, CarbonImmutable $to): list<DailyClosingData>`.
- `Contracts\SaleData`, `SaleLineData`, `PaymentMethod` (`cash`, `card`), `ReturnType` (`partial`, `storno`), `SaleReturnData`, `SaleReturnLineData`, `DailyClosingData`, `VatBreakdownRow`, `PaymentBreakdownRow`, `ClosingCashSummary`, `ClosingCashSessionSummary`.

## Kiadott események

- `Events\SaleCompleted` (`tenantId`, `saleId`, `locationId`, `customerId`, `currencyCode`, `paymentMethod`, net/vat/gross, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.
- `Events\SaleReturned` (`tenantId`, `returnId`, `saleId`, `locationId`, `type`, `refundMethod`, `currencyCode`, net/vat/gross, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.
- `Events\DailyClosingCreated` (`tenantId`, `closingId`, `closingDate`, `locationId`, `currencyCode`, `salesCount`, `returnsCount`, net/vat/gross, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.

## Figyelt események

- A saját `SaleCompleted`, `SaleReturned` és `DailyClosingCreated` eseményeit a `RecordPosAudit` naplózza (`pos.sale.completed`, `pos.sale.returned`, `pos.closing.created`). A Cash modul a `SaleCompleted`-et figyeli a készpénzes eladás mozgásához.

## Táblák

- `pos_sales` (`tenant_id`, `location_id`, `customer_id` nullable, `currency_code`, `payment_method`, net/vat/gross/paid/change, `note`, `receipt_number` nullable, `receipt_token` nullable unique, `actor_id`, `completed_at`).
- `pos_sale_lines` (`tenant_id`, `sale_id`, `product_id` nullable, `description`, `quantity`, `unit_price_net`, `vat_rate_basis_points`, nullable legacy mezők `vat_rate_code` és `vat_treatment`, net/vat/gross; egyedi `(tenant_id, id)`).
- `pos_returns` (`tenant_id`, `sale_id`, `location_id`, `receipt_number` nullable, `type`, `refund_method`, `currency_code`, net/vat/gross, `reason`, `actor_id`, `returned_at`).
- `pos_return_lines` (`tenant_id`, `return_id`, `sale_line_id`, `product_id` nullable, `description`, `quantity`, `unit_price_net`, `vat_rate_basis_points`, nullable legacy mezők `vat_rate_code` és `vat_treatment`, net/vat/gross).
- `pos_daily_closings` (`tenant_id`, `closing_date`, `location_id` nullable, `scope_key`, `currency_code`, sales/returns/net totals, `vat_breakdown` json, `payment_breakdown` json, `cash_summary` json, `note`, `actor_id`, `closed_at`).
- `pos_document_sequences` (`tenant_id`, `prefix`, `next_number`), egy tenanton belüli sorozat az eladási és módosító bizonylatokhoz.

## Jogosultságok

- `pos.sales.view`, `pos.sales.sell`, `pos.returns.manage`, `pos.closings.manage` (Tulajdonos, Vezető, Pénztáros) és `pos.closings.view` (Tulajdonos, Vezető, Pénztáros, Könyvelő); a mátrix a `docs/permissions.md` `## pos` szakaszában.

## Nyitott feladatok

- A napi zárás napi határának és a „mai nap” meghatározásának átállítása a bérlői időzónára (`TenantTimezone`): a már mentett zárások (`closing_date`, UTC határral számolt összegek), a duplikált-zárás ellenőrzés, a `CashBook::dailySummary` és a ReceiptData napi előnézete együtt érintett; külön döntés és adatátvezetési terv kell, addig a viselkedés változatlan.
- E-mailes nyugta, részleges/több fizetési mód egy eladáson belül.
- Árazás (Pricing) és akciók; most a nettó egységár kézi.
- Vevő keresése/lapozása nagy adathalmazon; a mostani keresés a Customers szerződés 20 találatáig megy.
- Offline PWA és eszköz-párosítás; a jelenlegi oldal online.
- Eladás és készpénzmozgás egy tranzakcióban (a visszárú már közös tranzakcióban fut a `CashBook::recordRefund`-on át).
