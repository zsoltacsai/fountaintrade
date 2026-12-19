# POS – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Pos/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Pos`.

## 2.3.0

- Beállítás-varázsló lépés (`core.onboarding` mögött): „Blokk vagy nyugta” a `Onboarding\ReceiptTypeStep`-pel, ugyanazzal a beállítással és audittal, mint a POS beállítások oldal; a settings-audit közös `Settings\PosSettingsAudit` szolgáltatásba került.
- Beállítás-varázsló: ha a blokk/nyugta választás nem változtat a beállításon, `pos.settings.reviewed` audit készül (`PosSettingsAudit::recordUnchanged()`), `pos.settings.updated` helyett.
- Nyugta/blokk felirat az offline kasszán: a terminál-katalógus `settings.document_kind` mezője (`slip` vagy `receipt`) a bérlő `use_receipt_name` beállítását viszi az eszközre; a bizonylat-nézet, az e-mail mező, a legutóbbi bizonylatok és a visszárú címe követi. A vevőkijelző QR-felirata semleges („Digitális bizonylat”).
- Nyugta/blokk felirat: a Beállításokban bérlőnként kapcsolható `use_receipt_name` (alapból kikapcsolt = „blokk”); bekapcsolva a bizonylat oldal (belső és nyilvános), az eladás oldalak gombjai és az e-mail „nyugta” feliratot kapnak. Csak megnevezés, a tartalom, a sorszám és a NAV-adatszolgáltatás változatlan.

## 2.2.0

- Vevőkereső az eladási oldalon (`pos.customer-search` flag, platformszinten alapból be): `GET /app/pos/customers/search` (név, e-mail, telefon, adószám; legfeljebb 8 találat) és billentyűzettel kezelhető, késleltetett keresőmező; kikapcsolt flagnél a korábbi `customer_q` keresés marad.
- Javítva (Fable záró átvizsgálás, közepes/alacsony tételek): a bizonylatsorszám-foglalás előbb zároló olvasást végez, így a párhuzamos eladások nem akadnak holtpontra.
- Javítva: az egységár, a mennyiség és az átvett készpénz tizedesvesszővel is érvényes (nem 500).
- Új: `Sales\AmountLimit`: az eladás tételei, végösszegei, a fizetett és a visszajáró összeg nem haladhatják meg a 32 bites tárolási határt (`amount_out_of_range`, 422); a napi zárás sem tud meghaladni (`closing_amount_out_of_range`). Az oszlopok szélesítése külön, nyitott feladat.
- Javítva: az eszköz-API-n érkező kézi tétel jogosultság (és a beállított jóváhagyási kötelezettség) nélkül `invalid_sale` / `manual_line_forbidden` ütközés lesz, nem eladás.
- Új: az online visszáru és sztornó idempotens az `X-Return-Key` fejléccel (`pos_return_submissions`); azonos kulcs és azonos kérés 200 `Idempotent-Replayed`, eltérő kérés 422. A felület (`Show.vue`) kulcsot küld.
- Javítva: a `/api/v1/pos` sebességkorlát címenként is számol, az ismeretlen tokenek váltogatása nem nullázza.
- Javítva: a napi zárás előnézetének időszaka legfeljebb 93 nap; a POS webes útvonalai `entitlement:pos` mögött vannak.
- Új: a `SaleTenantData` bérlői személyes adat forrás is (`TenantPersonalDataSource`), és a törléskor a visszáru-okot, valamint az ütközések személyes adatait (`receipt_email`, `note`, `customer_id`, `resolution_note`) is törli.
- Javítva (Fable záró átvizsgálás): a napi zárás csak befejezett napra készíthető (`day_not_finished`), a lezárt ablakra az online eladás és visszáru 422, az offline `closed_day` elfogadás a következő nyitott pillanatra rögzít.
- Javítva: a készpénzes online eladás nyitott kasszaműszak nélkül 422 (`cash_session_required`), ha a telephelyen van aktív pénztár.
- Javítva: az offline eladás és visszáru elutasított készletmozgása ütközés-sorba kerül (202), nem 500.
- Javítva: az eszköz-API ellenőrzi a bérlő felfüggesztését, a csak olvasható módot (írásnál), a POS modul jogosultságát és a párosító felhasználó tagságát.
- Javítva (elő-QA): a napi zárás és az eladás/visszáru versenyhelyzete közös bérlősor-zárral kizárt; a zártság az eladás tranzakcióján belül zároló olvasással újraellenőrzött.
- `SaleReportSource`: a határok félnyitott `[from, to)` pillanatok; a `dailyTotals` harmadik paramétere a helyi nap UTC-eltolása másodpercben (`$utcOffsetSeconds`), a napi bontás ezzel képzi a helyi dátumot.
- `SaleDailyTotals` és `SaleProductTotals` új, kötelező utolsó mezője: `currencyCode`; a `dailyTotals` és a `productTotals` pénznemenként csoportosít (a különböző pénznemű eladások nem adódnak össze).
- Új: `Contracts\SubmittedDayLookup` (`isSubmitted(locationId, at)`): az adóhatóságnak beküldött nap zártnak számít az online eladásnál és visszárunál, az offline szinkronnál és a `ClosedDayGuard::firstOpenInstant`-nál; alapértelmezés: soha nem beküldött (`NeverSubmittedDays`).
- Javítva (Fable záró átvizsgálás): a terminál katalógus-lekérés az utolsó oldalon `resume` kurzort ad, így az azonos másodpercben módosított termék nem marad ki a következő szinkronból.
- Javítva (elő-QA): a terminál katalógus-lekérés 403 `catalog_not_entitled` választ ad `catalog` modul nélküli bérlőnél.
- A kosárban a mértékegység fordított címkéje látszik (hu: „db”), a mennyiségek záró nullák nélkül jelennek meg (a blokkon, a blokk e-mailben, a listákon és a terminálon), a magyar szövegekben a „nyugta” helyett „blokk” szerepel. A tárolt és az API-ban kiadott értékek változatlanok.

## 2.1.0

- Vonalkódos kassza az eladási oldalon a `pos.barcode-sale` flag mögött: vonalkód-olvasó mező, termékkereső (`GET /app/pos/products/search`), vonalkód-feloldó (`GET /app/pos/products/barcode`), kosár és szerver által számolt összesítő (`POST /app/pos/quote`); a `POST /app/pos` az `X-Sale-Key` fejléccel tartós idempotenciát kap (`pos_sale_submissions`, az eladással egy tranzakcióban). Bekapcsolt flagnél az online eladás a katalógus árát és ÁFA-kulcsát használja (`LinePricing`); a `Checkout` additív paraméterekkel bővült, az offline szinkron nem érintett. A kereső és az összesítő szolgáltatás maga is ellenőrzi a flaget, az entitlementet és a jogot (`TillGate`).
- Új `Contracts\SaleReportSource::windowTotals()`, `SaleWindow` és `SaleWindowTotals` a vezérlőpulthoz: ablakonkénti és pénznemenkénti összegzés egy lekérdezéssel, a hívó által számolt időzóna-helyes határokkal.
- Új (Fable, Inventory 3. találat): a modul `LocationReferenceGuard`-ot (`TableLocationReferenceGuard`) címkéz a telephelyet hivatkozó oszlopaira; a hivatkozott telephely nem törölhető.

## 2.0.0

- Új, additív `Contracts\SaleReportSource` (`dailyTotals`, `productTotals`) és DTO-i (`SaleDailyTotals`, `SaleProductTotals`): adatbázis-szintű napi és termékenkénti eladási összesítés a Reports modul riportjaihoz (`Sales\EloquentSaleReportSource`); a `SaleDirectory` változatlan.
- Kassza beállítások (`pos_settings`, bérlőnként kulcs-érték) és kézi tétel: a cikkszám nélküli sor kézi tétel (`is_manual` az eladás- és visszárú-tételen, expand `INSTANT`), felvétele `pos.sales.manual-line` jogot kér, és ha a beállítás be van kapcsolva, `pos.sales.approve-manual-line` jogot; `pos.settings.manage` jog és `/app/pos/settings` oldal, a változás auditált; bruttó egységár (`price_basis`) a sorokon; a napi zárás külön Kézi tételek csoportja (`DailyClosingData::manualLines`, `pos_daily_closings.manual_summary`, nullable); `SaleCompleted::manualLineCount`/`manualGrossTotal`; az eladás utáni hangjelzés a `pos.sale-sound` flag mögött (alapból kikapcsolva).
- E-mailes digitális nyugta (`pos.receipt-email` flag): küldés az eladás oldaláról (`POST pos/sales/{sale}/receipt-email`) és az offline terminál opcionális `receipt_email` mezőjéből; a cím nem kerül tárolásra (a kliensről és az ütközésből a feldolgozás után törlődik), az audit maszkolt címet rögzít.
- E-mailes nyugta, QA-javítások: a használhatatlan offline cím nem invalidálja az eladást, a cím nem szerepel az ütközés-listában, a függőben maradt ütközés címe 14 nap után (és visszavonáskor) törlődik (`ft:pos:scrub-conflict-emails`), a levél véglegesítés után kerül a sorba, az audit szereplője az elfogadó, a tárgy egy soros, az offline levél a bérlő alapnyelvén megy.
- Végleges lefedettségi tábla az offline témához (`docs/modules/Pos/offline.md`); a ReceiptData a POS `roundingTotal` mezőjét olvassa.
- Kassza terminál PWA (`/pos-terminal`, `pos.offline` flag): `GET /api/v1/pos/catalog` (lapozott különbség), manifest, service worker, IndexedDB-sor, offline eladás és visszárú, nyugta QR-ral, 12 órás kliens-zár, csilingelés.
- Eszközök és offline szinkron-API (`pos.offline` flag, alapból kikapcsolva): `pos_devices` (párosítókód 15 perc/egyszeri, eszköz-token hash, bérlőnként `device_number`), `/api/v1/pos` (`pair`, `ping`, `sales`, `returns`), UUID-idempotens szinkron, eszközönkénti nyugtaszám (`FT-D01-000017`), 12 órás korlát munkamenet-horgonnyal (alsó korláttal: `clock_in_past`), bérlői időzóna szerinti ÁFA-nap, a `pair` is a flag mögött, ütközés-sor (`pos_offline_conflicts`) és elfogadás/elvetés (`pos.devices.manage`), megőrzési jelölések (`negative_stock`, `product_unknown`, `sequence_gap`, `cash_not_recorded`); `Checkout` és `ProcessReturn` opcionális offline bemenettel.
- Eszköz- és ütközéskezelő felület (`/app/pos/devices`, `/app/pos/conflicts`, `pos.offline` flag és `pos.devices.manage` jog): eszköz felvétele, új párosítókód, visszavonás; az offline ütközések elfogadása és elutasítása. A JSON-felület változatlan, additív mezőkkel (`location_name`, `device_name`).
- Mobil leltár kamerával (`pos.mobile-count` flag): az offline terminál a telephely nyitott leltárába számol (`GET /api/v1/pos/stock-take`, `PUT /api/v1/pos/stock-take/counts`), vonalkódot a kamerával olvas; a `/pos-terminal` útvonalakon a kamera engedélyezett (`camera=(self)`).
- Vevőkijelző (`pos.customer-display` flag): a kassza-terminál második képernyője (`/pos-terminal/display`, `BroadcastChannel`) és párosítható tablet a szerveren át (`POST pos/display/pairing-code`, `PUT pos/display`, `POST pos/display/pair`, `GET pos/display/state`); a katalógus `settings.customer_display` mezője.
- Adatvédelmi alapok S8: `Privacy\SaleTenantData` (a munkaterület törlésekor az eladások megjegyzése ürül, az eladások maradnak); a szolgáltató címkézi a Core `TenantDataEraser` szerződéshez.
- Adatvédelmi alapok S7 (7a., D4): `Privacy\SalePersonalDataSource` és `SalePersonalDataEraser` (a vevőhöz kötött eladások exportja; törléskor az eladás marad, a megjegyzés ürül).
- Adatvédelmi alapok: `Privacy\ExpiredSaleAnonymizer` (`ExpiredRecordAnonymizer`): a számviteli idő lejárta után az eladások vevő-hivatkozása, megjegyzése és a pénztáros azonosítója ürül; az összegek maradnak.
- Adatvédelmi alapok QA: az `ExpiredSaleAnonymizer` az eladás- és visszáru-sorok leírását, a visszáru okát és készítőjét, a napi zárás megjegyzését és készítőjét is anonimizálja.

- Készpénz 5/0 Ft kerekítés (magyar forint, csak készpénz): a fizetendő összeg 0, 1, 2 -> 0; 3-7 -> 5; 8, 9 -> 10, bankkártyánál nincs kerekítés. Új `pos_sales.rounding_total` és `pos_returns.rounding_total` (expand migráció, `INSTANT`, alapérték 0); a `SaleData` és a `SaleReturnData` új `roundingTotal` mezőt kap (fizetett - bruttó, előjeles), a `SaleCompleted` és a `SaleReturned` esemény is. A visszajáró a kerekített összegből számol, a kasszába a kerekített összeg kerül (`RecordCashSale`, `recordRefund`), a nyugta külön kerekítés- és fizetendő sort ír, a napi zárás fizetési mód szerinti bontása külön mutatja a kerekítést (`PaymentBreakdownRow::salesRounding`, `returnsRounding`; a régi zárások 0-val olvasódnak). A bruttó, a nettó és az ÁFA változatlan (a kerekítés nem ÁFA-alap).
- A napi zárás napi határa és a „mai nap” a bérlő időzónájában számol (Core `TenantTimezone`), félig nyitott ablakkal, így a DST-átállási nap 23/25 órás; a zárás elmenti a tényleges ablakát (`timezone`, `window_starts_at`, `window_ends_at`, új nullable oszlopok, expand migráció), a lezárt nap reprodukálható és az ismételt zárás továbbra is 422. A régi (NULL ablakú) zárások UTC-határa megmarad (`legacy_utc_boundary`), az átállás utáni első zárás a régi zárás végétől indul; az ütköző ablak 422 (`window_overlaps_existing`). `DailyClosingData` additív mezőkkel bővült (`timezone`, `windowStartsAt`, `windowEndsAt`, `legacyBoundary`); az előnézet és a zárás JSON-ja `window` blokkot kap; a zárás-oldalak mutatják az ablakot. Az ütköző ablakú egynapos előnézet üres ablakot és figyelmeztetést ad; a mentés tenant+scope zár alatt fut (`closing_in_progress`); a régi határ explicit UTC.
- Az eladás-, visszárú- és zárásidők, valamint a nyilvános nyugta időpontja a bérlő Core-szerződésből (`TenantTimezone`) kapott időzónájában jelenik meg (hiányzó vagy érvénytelen érték: `Europe/Budapest`); a tárolás UTC.
- A magyar és angol validációs üzenetek a tételmezők nevét fordítva mutatják (`lines.*.unit_price` → „egységár” / „unit price”); a `lang/{hu,en}/validation.php` `attributes` kulcsai (a közös fájlban, a POS és a ReceiptData mezőivel).
- Az eladás-, visszárú- és zárás-oldalak időpontjai az aktív nyelven formázottak (`*_formatted`, `IntlFormatter`), a nyers ISO UTC érték helyett (a bérlői időzónában formázva, lásd fent).

- A kassza az ország Core ÁFA-törzséből választ ÁFA-kódot; az eladás és a visszárú rögzíti a kódot és a canonical ÁFA-kezelést. A korábbi tételek mezői nullable-k maradnak, mert a százalékból nem biztonságos visszakövetkeztetni a kezelést.
- Tenantonkénti, tranzakciós eladási és módosító bizonylatsorszám-sorozat készült; a nyugta és a POS felület a `receipt_number` értéket használja. A régi sorok sorszámát nem állítja elő utólag.
- Magyar bérlőnél az eladás ÁFA-kulcsa a Budapest szerinti naptári napra oldódik fel; az eladás- és visszárú-lista `between` az időszak határait az alkalmazás időzónájára váltja.
- Új POS modul (`fountaintrade/module-pos` 2.0.0): online eladás telephelyen, katalógus- és kézi tételekkel.
- `pos_sales` / `pos_sale_lines` táblák, `SaleData`/`SaleLineData`/`PaymentMethod` szerződés, `SaleDirectory` olvasási felület.
- Készletkiadás a `StockLedger` szerződésen át; elégtelen készletnél az eladás nem jön létre.
- Készpénz/kártya fizetés, visszajáró; ÁFA a Core `VatCalculator`-ral, bérlői pénznemben.
- `SaleCompleted` esemény és `pos.sale.completed` audit; a Cash modul a készpénzes eladást mozgásként rögzíti.
- `/app/pos` oldal, en/hu felület és súgó; `pos.sales.view` / `pos.sales.sell` jogosultságok.
- `SaleDirectory::between(from, to)` a riportokhoz (zárt időszak, `completed_at` szerint).
- A `StoreSaleRequest` a tenant országához tartozó aktív Core rate code-ot fogadja; a szerver számítja a Core törzs szerinti kulccsal és kezeli a `VatTreatment` besorolást.
- Nyugta és kriptográfiailag véletlen `receipt_token` (`pos_sales.receipt_token`, `GET /app/pos/sales/{sale}/receipt`, nyilvános `GET /receipt/{token}`, QR-kód és `@media print` nézet); a token nem szerepel a lista- és részletválaszokban.
- Részleges visszárú és teljes sztornó (`pos_returns`, `pos_return_lines`, `ReturnDirectory`, `SaleReturned` és `pos.sale.returned` audit): arányos pénzszámítás `Money`-val és `VatCalculator`-ral, készlet-visszavételezés a `StockLedger`-en, készpénzes visszatérítés a `CashBook`-on teljes visszagördüléssel elégtelen kasszaegyenleg esetén.
- Napi zárás (`pos_daily_closings`, `DailyClosingDirectory`, `DailyClosingCreated` és `pos.closing.created` audit): eladások és visszárúk ÁFA-kulcs és fizetési mód szerinti bontása, összekapcsolva a `CashBook::dailySummary` napi kasszaállapotával; `pos.returns.manage`, `pos.closings.view`, `pos.closings.manage` jogosultságok.
