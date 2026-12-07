# Pos modul – átadási napló

A modul átadási naplója, az `AGENTS.md`-ből kiszervezve, változatlan bejegyzésekkel. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/Pos/AGENTS.md`](../../../modules/Pos/AGENTS.md). A részletek: [`details.md`](details.md).

Újabb bejegyzés kerüljön felülre.

> **Archívum.** Ez a fájl változatlan archívum, új bejegyzés nem kerül ide (a CI ellenőrzi). Az új bejegyzés külön fájl: `docs/modules/Pos/handoff/<ÉÉÉÉ-HH-NN>-<téma>.md`; a szabály: [`docs/handoff/README.md`](../../handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --module Pos`.

### 2026-12-07, Claude, POS: készpénz 5/0 Ft kerekítés (K1, `feat/pos-cash-rounding`)
- Kiindulás: `main` (#111, #114 után); a szeletterv: [`modules/Pos/offline.md`](offline.md). A ReceiptData éles bekapcsolásának kötelező előfeltétele (`details.md`, „POS-szerződés”).
- Készült: `Pos\Sales\CashRounding` (HUF készpénz: 0, 1, 2 -> 0; 3-7 -> 5; 8, 9 -> 10; kártya és más pénznem nem); `pos_sales.rounding_total` és `pos_returns.rounding_total` (expand, `INSTANT`, alapérték 0); a `Checkout` a fizetendő összegből számol visszajárót (`cash_short` a kerekített összegre), a `ProcessReturn` a visszatérítés módja szerint kerekít; a Cash a kerekített összeget rögzíti (`RecordCashSale`, `recordRefund`); nyugta- és visszárú-JSON, nyugta- és eladásoldal külön kerekítés/fizetendő sor; a napi zárás fizetési mód szerinti bontása `salesRounding`/`returnsRounding`, új oszlopok a két záráslapon; en/hu fordítás.
- Szerződésváltozás (additív): `SaleData::roundingTotal`, `SaleReturnData::roundingTotal` (fizetendő - bruttó, előjeles; a visszáru bruttójával azonos előjel-konvencióban), `SaleCompleted::roundingTotal`, `SaleReturned::roundingTotal` (és az audit kontextusban `rounding_total`), `PaymentBreakdownRow::salesRounding`/`returnsRounding` (alapérték 0). A bruttó, nettó és ÁFA nem változik (a kerekítés nem ÁFA-alap). Throttle, jogosultság nem változott.
- Döntés: a részleges visszárúk külön-külön kerekednek (visszárúnként legfeljebb ±2 Ft eltérés az eredeti fizetettől); teljes készpénzes sztornó pontosan nulláz. A kerekítés csak HUF-ra él (a terv magyar készpénz-szabálya); más pénznem a K-szeleteken kívüli országmodul feladata.
- Kipróbálva (Docker): `CashRoundingTest` (minden utolsó számjegy, ±2 felső korlát, negatív, kártya, nem HUF) és `CashRoundingSaleTest` (kerekítés fel és le, rövid készpénz 422, kártya, nyugta, készpénzes sztornó nulláz, kártyás visszatérítés, részleges készpénzes visszárúk külön-külön kerekítése, kártyás eladás készpénzes visszavétele, zárás bontás): a két új teszt (részleges visszárú, kártyás eladás készpénzes visszavétele) célzottan lefutott, 2 teszt zöld; a K1 többi tesztje, a Pos (143 teszt), a Cash (23 teszt) és a PHPStan/Pint/`vp check` a K1 első push-át megelőzően futott zölden (lásd a PR-leírást); a ReceiptData helyi futása a K1 idején nem fejeződött be (a CI teljes suite-ja futtatta).
- Nincs kipróbálva: böngészős végigjátszás; a ReceiptData átállása a POS `roundingTotal`-jára (K9); a teljes suite és PHPStan (GitHub CI).
- Következő: K2 (beállítások, kézi tétel), K3 (eszközök, szinkron-API).
### 2026-12-07, Claude, Kassza és offline PWA: szeletterv és offline szabályok (K0, `feat/pos-offline-pwa`)
- Megbízás: a Kassza (POS, Cash) és az offline PWA teljes megvalósítása a terv 16. pontjának 4. és 6. szakasza és a 19. pont „Kassza és bolt” táblája szerint, szeletenként egy PR-ben. Kiindulás: `main` (`1e5aba5`, #110 után).
- Felmérés (a repó állapota): kész az online kassza (`Checkout`), nyugta + QR + nyilvános token, részleges visszárú és sztornó, napi zárás bérlői időzónával, a Cash modul (pénztár, kassza, mozgás), tranzakciós `FT-000001` sorszám. Hiányzik: készpénz 5/0 Ft kerekítés (`roundingTotal`), kézi tétel jogosultsága/jelölése/riport-csoportja, kassza beállítások (nincs modulbeállítás-tár), az offline PWA, eszköz-párosítás, eszközönkénti nyugtaszám, 12 órás korlát, ütközés-szabályok, vevőkijelző, e-mailes nyugta, mobil leltár. A részletes tábla: [`modules/Pos/offline.md`](offline.md).
- Döntés: a terv által hivatkozott `docs/ARCHITEKTURA.md` **nem létezik** a tárban, ezért az offline szabályokat (eszköz-token, kliens-UUID idempotencia, `FT-D01-000017` eszközönkénti nyugtaszám, a 12 óra az utolsó szerver-érintkezéstől számít, ütközés-sor ahelyett, hogy bármi elveszne, FIFO sor, negatív készlet megengedett jelöléssel, a vevő által fizetett ár nyer, lezárt nap nem módosul) a `docs/modules/Pos/offline.md` rögzíti; ez innentől a mérvadó. Új `ft-pos-offline` skill.
- Szeletek (K0–K9, egy PR/szelet): K0 szeletterv; K1 készpénz-kerekítés (`roundingTotal`, a ReceiptData éles előfeltétele); K2 kassza beállítások és kézi tétel; K3 eszközök és szinkron-API; K4 PWA és offline eladás; K5 ütközés- és eszközkezelő felület; K6 vevőkijelző; K7 e-mailes nyugta; K8 mobil leltár; K9 ReceiptData átáll a POS-kerekítésre + lefedettségi tábla.
- Nem része: éles NAV-hívás, bankkártya-terminál, e-pénztárgép/fiskalizáció, Loyalty/Discounts/ExchangeRates (külön modulok), a ReceiptData éles flagjének élesre állítása.
- Szerződésváltozás: nincs (csak dokumentáció és skill).
- Kipróbálva: `scripts/check-agents-size.sh`. Kód nem változott, csak dokumentáció és egy skill.
- Nincs kipróbálva: a teljes CI (a GitHub `CI Gate` futtatja).
- Következő: K1 (kerekítés) és K2 (beállítások, kézi tétel) párhuzamosan, K3 a K1 beolvadása után.

### 2026-12-06, Claude, a napi zárás határa a bérlői időzónában (`feat/pos-daily-closing-tenant-timezone`)
- Kiindulás: `main` (#90 után), a Core `TenantTimezone` szerződésre (#86) építve. Eddig a zárás határa szándékosan UTC volt.
- Készült:
  - `ClosingWindow` / `ClosingWindowResolver`: a zárás napja a bérlő helyi naptári napja, az ablak `[nap 00:00, következő nap 00:00)` helyi időben, UTC-re váltva, félig nyitva kérdezve (DST-nap 23/25 óra). A „mai nap” (záráslista és zárás dátum-alapértéke) a bérlői időzóna szerinti. A bérlőt a `TenantContext` adja (`forTenant`), így kérésen és sorfeladaton kívül is ugyanaz.
  - A `DailyClosingService` az eladást (`completed_at`), a visszárút (`returned_at`) és a kasszát az ablakkal kérdezi; a Cash új `CashBook::windowSummary(startsAt, endsAt, locationId)` szerződést kapott (additív), a `rangeSummary` ezt hívja és a hívó időzónájában értelmezi a napot (UTC hívónál változatlan).
  - Expand migráció: `pos_daily_closings.timezone`, `window_starts_at`, `window_ends_at` (nullable, `OnlineSchema` `INSTANT`). Az új zárás elmenti a tényleges ablakát; a régi zárásoknál a NULL a „régi UTC határ” jelentés (olvasáskor számolt ablak, `legacy_utc_boundary`), adatmásolás nincs, contract nincs. Átmeneti szabályok (a `details.md` „Napi zárás időzónája és átállás”): a legutóbbi régi zárás napjáig visszamenőleges zárás a régi UTC-határt kapja; az átállás utáni első zárás a régi zárás végén indul (nincs átfedés/hézag); ütköző ablak 422 (`window_overlaps_existing`); időzóna-váltásnál ugyanígy vágva.
  - Ismételhetőség: az ismételt zárás továbbra is 422 (`already_closed`); lezárt napra az előnézet a mentett ablakot használja, ezért az időzóna későbbi váltása nem módosítja a lezárt nap eredményét.
  - `DailyClosingData` additív mezői: `timezone`, `windowStartsAt`, `windowEndsAt`, `legacyBoundary`; a zárás és az előnézet JSON-ja `window` blokkot kap; a két zárás-oldal kiírja az ablakot (hu/en).
  - Kasszával és ReceiptData-val: a zárás kasszaösszesítője ugyanazt az ablakot használja; a ReceiptData napi előnézete Budapest-naphoz kötött (NAV-szemantika) és változatlan, magyar bérlőnél alapértelmezett időzónával a napja egyezik a zárásével (teszt). NAV-hívás nem történt.
- QA-javítások (#94 független QA): (1) az egynapos előnézet ütköző ablaknál üres ablakot és `warning`-ot ad, nem a vágatlan ablakot; (2) az előnézet `legacy_utc_boundary` jelölője a régi UTC-szabályú napokra igaz; (3) a mentés `Cache::lock('pos:closing:{tenant}:{scope}')` zár alatt fut, a zár foglaltsága 422 (`closing_in_progress`); (4) `ClosingWindow::legacyDay` explicit `UTC`; (5) évhatár és szökőnap tesztek Budapest/Bucharest zónában; (6) a bevezetés flag nélkül, minden bérlőre egyszerre (tulajdonosi döntés; a POS kiadatlan, az átmeneti szabályok nem destruktívak).
- Szerződésváltozás: Pos `DailyClosingData` (additív mezők), `InvalidDailyClosing` (új ok: `window_overlaps_existing`), zárás JSON (`window` blokk, additív), `StoreDailyClosingRequest` (a `date` elhagyható, alapértéke a bérlői mai nap); Cash `CashBook::windowSummary` (új, additív) és a `rangeSummary` időzóna-értelmezése (UTC hívónál változatlan). Throttle, jogosultság, tábla-egyediség nem változott.
- Kipróbálva: `DailyClosingTimezoneTest` (20 teszt a `DailyClosing*` szűrőben együtt): hu és ro zóna, nyári és téli éjfél, DST 25 és 23 órás nap, éjfél körüli eladás (23:30 UTC = 00:30 Budapest), visszárú és kasszamozgás az ablakon, tenant-izoláció két zónával, kérésen kívüli szolgáltatás-hívás tenant-kontextusból, a „mai nap” bérlőnként, ismételt zárás és az időzóna-váltás utáni mentett ablak, régi zárás utáni első zárás, visszamenőleges zárás régi határral, időzóna-váltás átfedésvágása, teljesen fedett ablak 422, a zárás és az eladás-lista egyező napja; a POS + Cash + ReceiptData PHPUnit körök (151 teszt, 1354 assertion) zöldek a `mariadb-test` szolgáltatáson; Pint a `modules/Pos` és `modules/Cash` alatt; Larastan + phpat az első futás egyetlen típushibájával (a teszt `actingAs` paramétere), javítva.
- Nincs kipróbálva: böngésző; élő adat átállása; a Cash saját UI-ja (a „mai nap” ott még UTC); a ReceiptData átállítása nem része a munkának.
- Következő: Cash UI „mai nap” a bérlői időzónára; opcionális `Backfill` a régi zárások ablakához; a ReceiptData/NAV nap és a bérlői időzóna viszonya külön döntés.

### 2026-12-05, Claude, bérlői időzóna a POS időpontokon (`feat/tenant-timezone-contract`)
- Készült: a `SaleController`, a `ReceiptController` és a `DailyClosingController` az `IntlFormatter::formatDateTime` hívásához a Core `TenantTimezone` időzónáját adja át (a nyilvános nyugta `forTenant($sale->tenantId)`-val, mert a bérlő-kontextus a `ReceiptService::byToken` után már nincs beállítva). Az „időzóna” Szerződés-igény lezárva.
- Viselkedésváltozás: bérlői profil nélküli bérlőnél (a POS tesztek bérlői) az alkalmazás-időzóna (UTC) helyett `Europe/Budapest` látszik; a `PosDisplayTest` várt ideje ennek megfelelően 16:30.
- Üzleti logika szándékosan nem változott: a napi zárás és a listák `between` napi határa, a `closing_date`, a zárás dátum-alapértéke, az `index` „mai nap” és az ÁFA-opciólista napja az alkalmazás időzónájában (UTC) számol; az eltérést a `details.md` írja le.
- Kipróbálva: `TenantTimezoneDisplayTest` (más időzóna + UTC tárolás, profil nélkül Budapest, két bérlő két időzónával, nyilvános nyugta munkamenet nélkül, zárásidő), a POS, ReceiptData és Core Tenancy tesztkészlet.
- Nincs kipróbálva: böngésző; a napi zárás határának átállítása (szándékosan nincs).
- Következő: a napi zárás határa és a „mai nap” a bérlői időzónában (Cash, ReceiptData és a mentett zárások egyeztetésével). Addig a megjelenített idő és a zárás napi határa eltérhet: a záráslistán a `closing_date` UTC-nap, a `closed_at_formatted` bérlői zóna (00:30 Budapest körül a két nap különbözik).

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
