# Reports modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/Reports/AGENTS.md`](../../../modules/Reports/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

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
