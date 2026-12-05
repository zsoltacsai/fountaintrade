# POS modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a POS modulra vonatkozik.

## Felelős

- Ügynök: **POS** (a terv 4. és 20. pontja). Ág: `feature/pos-receipts-returns-closing`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A kassza online eladása, nyomtatható nyugta QR-kóddal és titkos tokennel, részleges visszárú és teljes sztornó (készlet- és kassza-visszavezetéssel), valamint napi zárási riport ÁFA- és fizetési mód szerinti bontással. A bonyolultabb kedvezmény/utalvány számítás, az offline PWA és a fiskalizáció későbbi szeletek.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `pos_sales` (kriptográfiailag véletlen `receipt_token`), `pos_sale_lines`, `pos_returns`, `pos_return_lines`, `pos_daily_closings` táblák; modellek a `BelongsToTenant` traittal.
- `/app/pos` oldal: telephely- és vevőválasztás, dinamikus tételek, ország szerinti Core ÁFA-törzsválasztó, készletkiadás (`StockLedger`), készpénz/kártya fizetés, visszajáró, eladáslista; a `receipt_token` **soha** nem kerül a lista- (`index`) és részlet- (`show`) válaszba.
- Nyugta: `/app/pos/sales/{sale}/receipt` (jogosultsághoz kötött nyomtatási nézet) és nyilvános `/receipt/{token}` (`throttle:receipt`, érvénytelen tokenre 404); `pos/Receipt` Vue oldal `@media print` stílussal és `BaconQrCode` alapú SVG QR-kóddal (`data:image/svg+xml;base64,...`).
- Részleges visszárú és teljes sztornó: `/app/pos/sales/{sale}` (`Show`), `POST /app/pos/sales/{sale}/returns` és `POST /app/pos/sales/{sale}/storno`; `lockForUpdate()` az eladáson és a tételeken, egész számú `Money` + `VatCalculator` arányos számítás (`net + vat === gross`), készlet-visszavételezés a `StockLedger`-en, készpénzes visszatérítés a `CashBook::recordRefund`-on át (elégtelen kasszaegyenlegnél / zárt kasszánál teljes visszagördülés lefordított hibával).
- Napi zárás: `/app/pos/closings` (`Closings`), `POST /app/pos/closings`, `/app/pos/closings/{closing}` (`ClosingShow`); időszaki/napi előnézet és mentett zárás ÁFA-kulcsonkénti és fizetési módonkénti bontással, valamint a `CashBook::dailySummary` napi kasszaállapotával összekapcsolva.
- Új eladás és visszáru egy tenanton belüli tranzakciós bizonylatsorozatból kap `FT-000001` alakú `receipt_number` értéket. A visszáru külön módosító-bizonylat számot kap, és a `sale_id` az eredeti eladáshoz köti. Korábbi sorok sorszáma null marad; nem következtetünk belső adatbázis-azonosítóból. A prefix jelenleg alapértelmezett `FT-`, beállítási felület még nincs.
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

- E-mailes nyugta, részleges/több fizetési mód egy eladáson belül.
- Árazás (Pricing) és akciók; most a nettó egységár kézi.
- Vevő keresése/lapozása nagy adathalmazon; a mostani keresés a Customers szerződés 20 találatáig megy.
- Offline PWA és eszköz-párosítás; a jelenlegi oldal online.
- Eladás és készpénzmozgás egy tranzakcióban (a visszárú már közös tranzakcióban fut a `CashBook::recordRefund`-on át).

## Szerződés-igények

- **Architekt:** a későbbi Invoicing/Reports bővítéshez lapozott eladás- és visszárú-olvasó szerződés.
- **Architekt:** a bérlő időzónáját adó Core szerződés (a Core profil `timezone` mezője ma nem érhető el szerződésen át). Addig a POS időpontjai az alkalmazás időzónájában (alapból UTC) jelennek meg.

## Átadási napló

Újabb bejegyzés kerüljön felülre.

### 2026-12-05, Claude, magyar felület javítások (`fix/error-pages-and-ui-polish`)
- Készült: a validációs üzenetek mezőnevei fordítottak (`lang/{hu,en}/validation.php` `attributes`, köztük a `lines.*.unit_price`-szerű csillagos kulcsok); az eladás-, visszárú- és zárás-oldalak időpontjai az `IntlFormatter`-rel formázottak (`completed_at_formatted`, `returned_at_formatted`, `closed_at_formatted`, a nyers ISO érték megmarad az adatok mellett).
- Korlát: az időpontok az alkalmazás időzónájában jelennek meg (a Core nem ad bérlői időzónát); lásd a Szerződés-igényt.
- Kipróbálva: `PosDisplayTest` (hu/en mezőnevek, hu/en dátumformátum); a teljes helyi CI eredménye a `docs/handoff-log.md` bejegyzésben.
- Következő: a bérlői időzóna szerződés (Architekt).

### 2026-12-04, Claude, Budapest napi határ a kasszában (QA javítás, #74)
- Készült: a `Checkout` HU bérlőnél a Budapest szerinti naptári napra oldja fel az ÁFA-kulcsot (az alkalmazás időzónájú napi dátumként); az `EloquentSaleDirectory::between` és `EloquentReturnDirectory::between` a határokat az alkalmazás időzónájára váltja a lekérdezés előtt, így nem UTC időzónájú hívó (ReceiptData) is a tárolt időpontokhoz igazodó időszakot kap. UTC hívóknál a viselkedés nem változik. A bizonylatsorszám és a #76 számozás változatlan.
- Nincs kezelve: a `SaleController` ÁFA-opciólistája ma (alkalmazás időzónája szerint) szűr, így Budapest 00:00–01:00 körül az új napon induló kulcs még nem jelenik meg az űrlapon.
- Következő: az opciólista és a tenant időzóna (Core profil `timezone`) egységesítése külön döntéssel.

### 2026-12-04, Claude, PR #74 összeolvasztás a #76 bizonylatsorszámmal
- Készült: a POS sorok ÁFA-azonosítója (`vat_rate_code`, `vat_treatment`) és a #76 `receipt_number` / `pos_document_sequences` együtt él; a `Checkout` és a `ProcessReturn` a Core `VatRateResolver`-t és a `ReceiptNumberSequence`-t is használja. Új `ReceiptIdentifiersTest`: eladás, részleges visszáru és sztornó sorszáma `FT-000001..4`, az ÁFA-azonosítók a soron és a DTO-n, az eredeti eladáshoz kötés, tenantonkénti független sorozat.
- Kipróbálva: teljes helyi CI zöld (1387 teszt) és a host-oldali compat zöld; részletek a központi naplóbejegyzésben (`docs/handoff-log.md`).
- Következő: a ReceiptData napi összesítő használja a sorszámokat NAV beküldés nélkül.

### 2026-12-04, Codex, POS bizonylatsorszám-sorozat
- Készült: külön POS ágon az új eladás és módosító/visszáru bizonylat tranzakciósan, tenantonkénti sorozatból kap `FT-000001` formátumú bizonylatsorszámot. A sorszám a nyugtán, eladáslistán, részletnézeten és visszáru-válaszon megjelenik. Korábbi sorok nullable maradnak; belső ID-ból nem gyártunk visszamenőleges azonosítót. A NAV eNyugta beküldése nincs engedélyezve.
- Kipróbálva: Pint az érintett PHP-fájlokon, `php -l` 11 PHP-fájlon, `vp check` 3 Vue-fájlon és `git diff --check` sikeres. PHPUnit és teljes CI nem futott.
- Következő: külön POS PR CI-ja; sikeres CI után a következő mérföldkő a bizonylat-azonosító és módosítási lánc használata a ReceiptData napi összesítőben, NAV beküldés nélkül.

### 2026-12-03, Core ÁFA-kód mentése POS eladásnál
- Készült: a POS ÁFA-választó a tenant országához tartozó aktív Core ÁFA-törzset használja; a szerver a Core `VatRateResolver` eredményéből számít, így a kliens nem adhat meg saját százalékot vagy NAV-besorolást. Az eladási és visszárú sorok a Core kódot és canonical kezelést is rögzítik; a régi sorok nullable mezőkkel maradnak meg, találgató visszatöltés nélkül.
- Kipróbálva: célzott POS eladási, visszárú és zárási tesztek futtatása még hátravan.
- Következő: a ReceiptData tenant mapping ezt a rögzített kód+kezelés adatot használja NAV kategória kiválasztásához; régi sorok mapping nélkül maradnak, amíg kézi egyeztetés nem történik.

### 2026-12-01, Nyugta QR-tokennel, részleges visszárú/sztornó és napi zárás
- Készült: `pos_sales.receipt_token` + `ReceiptService` + `ReceiptController` (`/app/pos/sales/{sale}/receipt`, nyilvános `/receipt/{token}` `throttle:receipt` limiterrel), `pos/Receipt.vue` `@media print` + SVG QR-kóddal; `pos_returns` / `pos_return_lines` + `ProcessReturn` (`lockForUpdate()`, `Money`, `VatCalculator`, `StockLedger`, `CashBook::recordRefund` teljes visszagördüléssel) + `pos/Show.vue`; `pos_daily_closings` + `DailyClosingService` (ÁFA- és fizetési mód bontás + `CashBook::dailySummary`) + `pos/Closings.vue` / `ClosingShow.vue`; új `pos.returns.manage`, `pos.closings.view`, `pos.closings.manage` jogosultságok és 20 cellás HTTP mátrixteszt.
- Kipróbálva: teljes helyi CI (`docker compose run --rm ci` — **1257 teszt / 6466 assertion**, Pint 768 fájl, `ft:i18n:check` 1213 kulcs, Larastan + phpat 0 hiba, `vite build`, `vp check`, `vue-tsc`, shellcheck + 89 bats); `scripts/ci-compat.sh` (`8cebef0` **1215 teszt / 6143 assertion** zöld az új sémán); MariaDB `migrate:fresh` + `migrate:rollback --step=5` + `migrate` hibátlan.
- Nincs kipróbálva: böngészős kézi nyomtatási/QR-teszt, éles kék-zöld telepítés, GitHub `CI Gate` a push után.

### 2026-12-01, Day 3–7 QA-javítás (ÁFA-kulcs korlátozása)
- Készült: a `StoreSaleRequest` `lines.*.vat_rate_bp` szabálya `Rule::in([0, 500, 1800, 2700])`-ra szűkítve; `SaleManagementTest` 422-es regressziós tesztek.
- Kipróbálva: teljes tesztkészlet (1226 teszt / 6184 assertion), Pint, PHPStan + phpat, `ft:i18n:check`.
- Nincs kipróbálva: az országos ÁFA-törzs bekötése (későbbi szelet).

### 2026-12-01, Claude, POS alap (Day 4)
- Készült: a modul, a táblák, a szerződés és esemény, a `Checkout` szolgáltatás, a `/app/pos` oldal és súgó, a jogosultságok és a tesztek; a Cash integráció a `SaleCompleted` eseményen át.
- Kipróbálva: fókuszált tesztek, teljes készlet, frontend check/build, MariaDB migráció, böngészős folyamat (a központi naplóban).
- Nincs kipróbálva: nyugta/visszárú/offline (nincs), angol böngészős kör, éles telepítés.
