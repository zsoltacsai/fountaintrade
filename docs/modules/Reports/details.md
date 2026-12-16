# Reports modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/Reports/AGENTS.md`](../../../modules/Reports/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `/app/reports` oldal időszakválasztóval (alapból az aktuális hónap), összesítő kártyákkal, napi eladási táblával, top termékekkel, áruátvétel- és kiállított számla-összesítővel (a sztornó számlák külön, jelölt sorban), valamint készlettáblával; JSON-válasz is.
- `/app/reports/help` súgó en/hu.
- CSV-export: `/app/reports/export/sales|purchases|stock` (pontosvesszős elválasztó, UTF-8 BOM, `text/csv`; `fputcsv` üres escape-karakterrel, a képletvédelem ezzel nem kerülhető meg `\"` karakterpárral).
- Az időszak zárt (`from`–`to`), legfeljebb 366 nap; érvénytelen időszak 422. A napok a **bérlő időzónájának naptári napjai** (`TenantTimezone`), az alapértelmezett időszak a bérlő mai hónapja. A három forrás-szerződés félnyitott `[from, to)` pillanat-határokat kap (a `ClosingWindow::ofDays` szemantikája), a napi bontás a helyi napot az átállásoknál (DST) állandó eltolású szakaszokra darabolva képezi (`ReportPeriod::segments()`, a POS `dailyTotals` `$utcOffsetSeconds` paramétere), így a havi és napi összeg egyezik a zárásokéval.
- Az összegek a bérlő pénznemében, egész minor egységben számolva, a Core `Money`-val formázva. Más pénznemű bizonylat nem adódik hozzá (a források pénznemenként csoportosítanak, a Reports a bérlő pénznemét veszi); a darabszámukat a kártyák „Más pénznemű bizonylatok” megjegyzése mutatja, a CSV nem tartalmazza őket.
- Nincs feature flag: a Tulajdonos, a Vezető és a Könyvelő számára teljes szelet. Csomag-kapu: minden útvonal `entitlement:reports`, az export `entitlement:reports.csv-export` mögött van (csomag nélküli bérlő 403-at kap); a CSV-gombok csomag nélkül nem jelennek meg.
- Az összesítés adatbázis-szintű (2026-12-11): az eladási és számla-összesítő `SUM`/`COUNT`/`GROUP BY` lekérdezés a `SaleReportSource` és az `InvoiceReportSource` szerződésen át, az áruátvétel-lista tételsorok nélkül, a készlettábla termékei egyetlen kötegelt kereséssel (`ProductCatalog::findMany`). A top termékek a termékleírásonként összevont sorokból, folyamatosan metszett jelöltlistával készülnek, így a memóriahasználat nem függ az eladások és tételek számától.

## Elfogadási feltételek

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | A és B bérlő, B-nek eladása, beszerzése és készlete | A riportot nyit | B adatai nem jelennek meg | Teszt |
| 2 | időszakon kívüli eladás/beszerzés/számla | a riport fut | nem számolódik bele | Teszt |
| 3 | két eladás ugyanazzal a termékleírással | a riport fut | a top termék összevont mennyiséggel és bruttóval szerepel | Teszt |
| 4 | napi eladások | a riport fut | naponta egy sor, a nettó/ÁFA/bruttó összegekkel | Teszt |
| 5 | áruátvétel és piszkozat-számla az időszakban | a riport fut | darabszám és nettó/ÁFA/bruttó összeg helyes | Teszt |
| 6 | készlet két telephelyen | a riport fut | telephelyenként a termék neve/cikkszáma és mennyisége | Teszt |
| 7 | kezdő > záró dátum, 366 napnál hosszabb időszak, rossz formátum | a riport vagy az export fut | 422, nem készül fájl | Teszt |
| 8 | Vezető vagy Könyvelő | CSV-t tölt le | a fájl tartalma és a `text/csv` fejléc helyes | Teszt |
| 9 | Pénztáros | riportot nyitna vagy exportálna | 403 | Teszt (mátrix) |
| 10 | más bérlő adatai | export | az export nem tartalmazza | Teszt |
| 11 | véletlenszerű eladások (kis- és nagybetűs, ékezetes, záró szóközös leírások, azonos bruttók, időszakhatár-szélek) | az új és a régi (teljes betöltéses) számítás fut | a két `SalesReport` JSON-ja bájtra azonos | Teszt (`ReportAggregationParityTest`) |
| 12 | véletlenszerű áruátvételek és számlák, több bérlővel | az új és a régi számítás fut | a `PurchaseReport` és az `InvoiceReport` bájtra azonos | Teszt (`ReportAggregationParityTest`) |
| 13 | több helyszín, több termék készletsora | az új (kötegelt) és a régi (termékenkénti keresés) készletriport fut | a sorok és a sorrend azonos | Teszt (`ReportAggregationParityTest`) |
| 14 | 50 000 eladás, 150 000 tétel egy bérlőnél, egy hónapon | az eladási riport fut | a memórianövekedés 24 MB alatt marad, az összegek és a legjobb termék egyezik a közvetlen SQL-összeggel | Teszt (`ReportMemoryTest`) |
| 15 | egy bérlő már fut egy riportot (a zár foglalt) | második riport- vagy exportkérés ugyanattól a bérlőtől | `429` `Retry-After`-rel; másik bérlő és a súgó nem érintett; a zár a kérés után szabad | Teszt (`ReportHeavyLimitTest`) |
| 16 | eladás, áruátvétel és számla helyi (budapesti) éjfél után 30 perccel, UTC szerint még az előző napon | a napi és a havi riport fut | mindhárom a helyi napon és hónapban szerepel; az alapértelmezett időszak a bérlő mai napja | Teszt (`ReportCorrectnessTest`) |
| 17 | időszak az őszi vagy tavaszi óraátállás körül | a napi bontás fut | a nap a helyi naptári nap, az átállás napja egy sorba összegződik | Teszt (`ReportCorrectnessTest`, `SaleReportSourceContractTest`) |
| 18 | piszkozat, bizonytalan és kiállított számla, valamint kiállított sztornó | a riport fut | az összesítő csak a kiállítottat adja, a sztornó külön (`storno_*`) | Teszt (`ReportCorrectnessTest`, `InvoiceReportSourceContractTest`) |
| 19 | `\"` karakterpárt tartalmazó beszállítónév | CSV-export | szabványos olvasóval egy cella marad | Teszt (`ReportCorrectnessTest`) |
| 20 | csomag nélküli bérlő | riportot vagy exportot kér | 403 | Teszt (`ReportCorrectnessTest`) |
| 21 | HUF és EUR bizonylat ugyanabban az időszakban | a riport fut | az összeg csak a bérlő pénznemét adja, a másik pénznem darabszámként külön jelenik meg | Teszt (`ReportCorrectnessTest`, a három `*ReportSourceContractTest`) |

## Nyilvános szerződések

- Nincs saját `Contracts` felület; a modul fogyasztó. A felhasznált szerződések: `SaleReportSource::dailyTotals(from, to, utcOffsetSeconds)` és `productTotals` (Pos; félnyitott `[from, to)` pillanatok), `PurchaseReportSource::receiptsBetween` (Purchasing), `InvoiceReportSource::totalsBetween` (Invoicing), `LocationDirectory::all`, `StockLedger::levelsAt`, `ProductCatalog::findMany`. A három `*ReportSource` szerződés 2026-12-11-én került be (additív; a `SaleDirectory`, `PurchaseReceiptDirectory`, `InvoiceDirectory` `between` módszerei változatlanok, a Reports már nem használja őket).

## Kiadott események

- Nincs; a riportok csak olvasnak, nem írnak adatot és nem készítenek auditot.

## Táblák

- Nincs saját tábla és migráció.

## Jogosultságok

| Művelet | Tulajdonos | Vezető | Pénztáros | Könyvelő |
|---|---|---|---|---|
| `reports.view` (riport, súgó) | szabad | szabad | tilos | szabad |
| `reports.export` (CSV) | szabad | szabad | tilos | szabad |

A mátrix a `docs/permissions.md` `## reports` szakaszában. A Könyvelő csak olvasó (`view`/`export`), ami a szerepkör-szabálynak megfelel.

## Nyitott feladatok

- Devizánkénti bontás és árfolyam (most minden összeg a bérlő alapdevizájában).
- Készletérték-riport (a `StockLedger` egységköltség-bővítése után), kassza- és zárási riport, ÁFA-bontás.
- Lapozás: az áruátvétel-lista (időszakonként egy sor/átvétel) és a készlettábla (egy sor/telephely és termék) nem lapozott, a JSON, az oldal és a CSV a teljes listát adja; az eladási és számla-összesítő már nem függ a tételszámtól.
- A `reports.index` és a `reports.export` útvonal a `heavy` middleware mögött van (bérlőnként 1, gépenként 6 egyidejű kérés, felette `429` és `Retry-After`); a súgó nem. Két gyors egymás utáni lapfrissítés ezért néhány másodpercre `429`-et kaphat; a kliensnek a `Retry-After` szerint kell újrapróbálnia.
- Visszáru (2026-12-16): az eladási riport a `ReturnDirectory::between` alapján a visszavétel helyi napján külön mutatja a visszárut (darab, nettó, ÁFA, bruttó), és a nettó forgalmat (eladás mínusz visszáru), a napi zárás mezőivel egyezően; csak a bérlő pénzneme számít bele, a más pénznemű visszáru a `other_currencies` jelzésben szerepel. A CSV az `date;sales;net;vat;gross` oszlopok után `returns;returns_net;returns_vat;returns_gross;turnover_net;turnover_vat;turnover_gross` oszlopokat kapott. A top termékek és a darabszám továbbra is a visszáru levonása előtti eladásra vonatkoznak.
- Ütemezett riport és e-mail; PDF-export.
- Előrejelzés, beszerzési javaslat (a terv 8. pontjának későbbi tétele).

## Lefedettségi tábla: adatbázis-szintű összesítés (2026-12-11)

| Riport / végpont | Forrás (szerződés) | Megvalósítás | Régi és új egyezés | Nagy adat |
|---|---|---|---|---|
| Eladási összesítő és napi bontás (`sales`, JSON, CSV `sales`) | `SaleReportSource::dailyTotals` | `COUNT`/`SUM` `GROUP BY DATE(completed_at)` a Pos modulban, nincs betöltött eladás | `ReportAggregationParityTest` (5 véletlen mag, időszakhatárok, üres időszak, másik bérlő) | `ReportMemoryTest` (50 000 eladás) |
| Top termékek (`sales.top_products`) | `SaleReportSource::productTotals` | `GROUP BY BINARY description` (bájt szerinti azonosság, mint a régi PHP-tömbkulcs), a Reports rendezi és metszi 10-re (jelöltlista 500 sor fölött metsz) | egyezik 1300 jelölttel és azonos bruttókkal (rendezés `[bruttó, leírás]`), kis-/nagybetű, ékezet, záró szóköz külön termék | `ReportMemoryTest` |
| Áruátvétel-lista és -összesítő (`purchases`, CSV `purchases`) | `PurchaseReportSource::receiptsBetween` | átvételenként egy sor, tételsorok nélkül (nincs `with('lines')`) | `ReportAggregationParityTest` | a sorok száma az átvételek száma (nem lapozott; nyitott) |
| Piszkozat-számla összesítő (`invoices`) | `InvoiceReportSource::totalsBetween` | `COUNT`/`SUM`, nincs betöltött számla | `ReportAggregationParityTest` | konstans memória |
| Készlettábla (`stock`, CSV `stock`) | `StockLedger::levelsAt`, `ProductCatalog::findMany` | a termékenkénti `find` (N+1) egy kötegelt keresésre cserélve | `ReportAggregationParityTest` | a sorok száma a készletsorok száma (nem lapozott; nyitott) |
| Végpontok (`reports.index`, `reports.export`) | `heavy` middleware | az útvonalakra kötve (`modules/Reports/routes/web.php`) | nem értelmezhető | `ReportHeavyLimitTest` |
| ÁFA-bontás, kerekítési különbözet | nincs a riportban | nem része a jelenlegi riportoknak; az összegek az eladás mentett értékei | nem értelmezhető | nincs |
| Visszáru | `ReturnDirectory::between` | a visszavétel helyi napjára csoportosítva, a bérlő pénznemére szűrve | `ReportCorrectnessTest` | a visszáru-dokumentumok száma (tételsorokkal, szerződés szerint) |

Mért (Docker, Windows, MariaDB 12.3, 50 000 eladás, 150 000 tétel, 1500 termékleírás, egy hónap; `ReportService::sales`): a régi, teljes betöltéses számítás 49,2 s és 865 MB csúcsmemória-növekedés (a 512 MB-os PHPUnit-plafonon el is szállt), az új 2,6 s és 0,5 MB. Az egyező eredmény bájtra azonos JSON-nal ellenőrzött.

Nem kipróbált: a `heavy` korlát Redis-en (a tesztek `array` tárolón futnak), a böngészős riportoldal új adatokkal, valódi (a tesztadatnál nagyobb, 58 000 eladásos) VPS-es bérlő, SQLite-on a `BINARY` nélküli ág (csak MariaDB-n futott).

