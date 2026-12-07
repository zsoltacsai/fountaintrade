# POS – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Pos/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Pos`.

## 2.0.0 (fejlesztés alatt)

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
