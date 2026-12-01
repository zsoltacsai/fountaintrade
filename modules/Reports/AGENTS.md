# Reports modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Reports modulra vonatkozik.

## Felelős

- Ügynök: **Reports** (a terv 8. pontja: riportok és CSV-export). Ág: `feature/reports-foundation`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata. Ez a szelet három modul szerződését bővíti (`SaleDirectory::between`, `InvoiceDirectory::between`, `PurchaseReceiptDirectory::between`); a P15 szerinti szerződésváltozás a PR-ban felsorolva.

## Cél

Csak olvasható riportok a bérlő adatain: időszakos eladási, beszerzési és piszkozat-számla-összesítők, napi bontás, legjobban fogyó termékek, aktuális készlet, valamint CSV-export. A modulnak nincs saját táblája: kizárólag a Core, Catalog, Inventory, POS, Purchasing és Invoicing `Contracts` felületeit hívja.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `/app/reports` oldal időszakválasztóval (alapból az aktuális hónap), összesítő kártyákkal, napi eladási táblával, top termékekkel, áruátvétel- és piszkozat-számla-összesítővel, valamint készlettáblával; JSON-válasz is.
- `/app/reports/help` súgó en/hu.
- CSV-export: `/app/reports/export/sales|purchases|stock` (pontosvesszős elválasztó, UTF-8 BOM, `text/csv`).
- Az időszak zárt (`from`–`to`, naptári napok), legfeljebb 366 nap; érvénytelen időszak 422.
- Az összegek a bérlő pénznemében, egész minor egységben számolva, a Core `Money`-val formázva.
- Nincs feature flag: a Tulajdonos, a Vezető és a Könyvelő számára teljes szelet.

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

## Nyilvános szerződések

- Nincs saját `Contracts` felület; a modul fogyasztó. A felhasznált szerződések: `SaleDirectory::between`, `PurchaseReceiptDirectory::between`, `InvoiceDirectory::between`, `LocationDirectory::all`, `StockLedger::levelsAt`, `ProductCatalog::find`.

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
- Összesítés nagy adathalmazon: most a szerződések teljes időszakos listáját tölti be; lapozás/aggregált lekérdezés később.
- Ütemezett riport és e-mail; PDF-export.
- Előrejelzés, beszerzési javaslat (a terv 8. pontjának későbbi tétele).

## Szerződés-igények

- **Architekt:** hosszú távon aggregált, lapozott riport-szerződések (pl. `SaleReportSource`) a teljes lista helyett; a mostani `between` módszerek ezt helyettesítik.

## Átadási napló

Újabb bejegyzés kerüljön felülre.

### 2026-12-01, Day 3–7 QA-javítás (CSV formula injection és pénznem-átadás)
- Készült: `ReportController::sanitizeCsvCell()` minden CSV-cellára (CWE-1236) és a `$currency` átadása a `salesCsv()`/`purchasesCsv()`/`major()` láncnak; `ReportExportTest` regressziós teszt (`=cmd()`, `+1+1`, `@SUM(...)`, `\t-1+1`).
- Kipróbálva: teljes tesztkészlet (1226 teszt / 6184 assertion), `ReportExportTest` (8/26), Pint, PHPStan + phpat, `ft:i18n:check`.
- Nincs kipróbálva: böngészős letöltés újra.

### 2026-12-01, Claude, riportok és CSV-export (Day 7)
- Készült: a modul, a `ReportPeriod`/`ReportService` és a DTO-k, a `/app/reports` oldal és súgó, a CSV-export, a jogosultságok és a tesztek; a POS, Invoicing és Purchasing directory `between` bővítése.
- Kipróbálva: fókuszált tesztek 30/154, teljes készlet 1215/6143, Pint, PHPStan + phpat, `ft:i18n:check` 1107 kulcs, frontend check/types/build, böngészős folyamat (3 áruátvétel, 19.000 készlet, három CSV).
- Nincs kipróbálva: devizabontás, készletérték, kassza-riport, nagy adathalmaz, ütemezett riport.
