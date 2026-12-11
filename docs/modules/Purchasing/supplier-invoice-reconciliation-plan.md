# Purchasing: beszállítói számla–átvétel egyeztetés (PR4 terv)

Állapot: **terv, kód nélkül** (2026-12-11). A tulajdonosi és a könyvelői döntések előtt nem implementálható: a nyitott pontok a végén. A kapcsolódó állapot: [`details.md`](details.md).

## Cél

A beszállító számláját (a számlán szereplő tételek és összegek) összevetni a ténylegesen átvett áruval, és az eltéréseket láthatóvá tenni, hogy a kezelő a fizetés előtt dönthessen (elfogad, reklamál). **Nem könyvel, nem fizet, nem hivatalos számlakezelés**; a NAV-beküldésben nem vesz részt.

## Hatókör és szeletek

| Szelet | Tartalom | Előfeltétel |
|---|---|---|
| PR4a | Beszállítói számla manuális rögzítése (szám, beszállító, kelt, teljesítés, fizetési határidő, pénznem, nettó/ÁFA/bruttó, opcionális tételek) és hozzárendelése átvételekhez (egy számla több átvételt fedhet, egy átvétel több számlán osztozhat) | számlaszám-egyediség tisztázása (a D19 a szállítólevélre döntött), feature flag `purchasing.invoice_matching` |
| PR4b | Egyeztetés számítása: átvett és számlázott összeg/mennyiség/egységár/ÁFA-kulcs eltérése, állapot (`unmatched`, `matched`, `discrepancy`), eltérés-jelentés | D6 (ÁFA-kerekítés), a tűréshatár |
| PR4c | Jóváhagyás/elutasítás indokkal, audit, adatvédelem (export, törlés, anonimizálás), jogosultság | PR4a-b |

## Modell (javaslat)

- `purchasing_supplier_invoices` (`tenant_id`, `supplier_id` nullable + `supplier_name` pillanatkép, `invoice_number`, `issued_on`, `delivered_on`, `due_on`, `currency_code`, nettó/ÁFA/bruttó legkisebb egységben, `status`, `note`, időbélyegek; egyedi `(tenant_id, supplier_id, invoice_number)`, a számlaszám-egyediség tisztázása után) és `purchasing_supplier_invoice_lines` (termék vagy szabad szöveg, mennyiség, egységár, ÁFA-kulcs, összegek).
- `purchasing_invoice_receipt_links` (`tenant_id`, `invoice_id`, `receipt_id`, a hozzárendelt összeg): az átvétel és a számla kapcsolata; a bevételezés bizonylata **változatlan marad** (csak olvassuk).
- Az összegek 32 bites egész legkisebb egységben (a meglévő 2 147 483 647 határ és `amount_too_large` hiba), a `VatCalculator` és a `PurchaseLinePreparer::price()` kerekítése az átvételi oldalon; **a számla oldalán a beszállító értékei adottak**, nem számoljuk újra, csak összevetjük.
- Eltérés-típusok: mennyiség (több/kevesebb a számlán, mint átvett), egységár (vs. a rendelés/bevételezés ára), ÁFA-kulcs, ÁFA- és végösszeg-kerekítési különbség (a tűréshatáron belül/kívül), átvétel nélküli számlasor, számla nélküli átvétel.
- Állapotgép: `draft` → `matched` | `discrepancy` → `approved` | `rejected`; idempotens átmenetek, `lockForUpdate`, esemény + audit (`purchasing.invoice.*`), az `OrderStatus`/PR2 mintájára.

## Szabályok

- Kötelező: bérlő-szűrés és izolációs teszt minden új modellre; expand-only migráció; feature flag alapból ki; hu/en kulcsegyezés; N+1 nélküli lista; idempotens írások (kulcs a rögzítésre); jogosultság `purchasing.view`/`purchasing.manage` (új jogosultság csak a jóváhagyásra mérlegelendő); adatalanyi jogok (a beszállító adatai, megjegyzés), megőrzési anonimizálás (a számla számviteli bizonylat: a személyes mezők törlése, az összegek maradnak).
- Nem vezetünk be semmit a D6 előtt, ami a módosító okirat napját vagy az ÁFA-kerekítés módját feltételezi; a kerekítési különbséget csak **jelezzük**, nem könyveljük.

## Szerződés-igények (Architekt)

- A bejövő NAV-számlák (`InvoicingNavIncoming`) és a Purchasing közti kapcsolat (a számla automatikus felvétele) csak a másik modul `Contracts`/`Events` felületén át lehet; igény: olvasó szerződés a bejövő számlákra. A PR4a-ban a rögzítés kézi.
- Riportok (Reports): a beszerzési eltérések riportja a `PurchaseReportSource` additív bővítése lenne (külön igény).

## Nyitott döntések

- **D6 (könyvelő):** (1) a módosító okirat (helyesbítő/jóváíró számla) napja, (2) az ÁFA-kerekítés módja (tételenkénti vs. számlaszintű összesítés), (3) a kerekítési különbség kezelése. Az egyeztetés és a tűréshatár ezekre épül.
- **D18 (döntve, B):** a hiánnyal lezárt rendelés (`closed_short`) hiánya a rendelés és az átvett mennyiség különbsége; a számla az átvett mennyiségre szól, a hiány nem „hiányzó számla”.
- **D19 (döntve, B):** a szállítólevélszám beszállítónként figyelmeztetéssel egyedi (felülbírálható). A **számlaszám** egyediségét ez nem döntötte el: külön tisztázandó (javaslat: beszállítónként, itt kemény egyediség a `purchasing_supplier_invoices (tenant_id, supplier_id, invoice_number)` indexen), a PR4a előtt.
- **Új (tulajdonos):** a tűréshatár (abszolút összeg vagy százalék), amelyen belül az eltérés még `matched`; devizás számla kezelése (most a bérlő pénzneme).
- **Új (tulajdonos):** szükséges-e a számla fájlmellékletként való tárolása (objektumtár, adatvédelem).

## Tesztterv

Állapotgép (átmenetek táblázata, idempotencia), eltérés-típusok tételenként, kerekítési tűréshatár határesetei, több számla–több átvétel kapcsolat, bérlő-elkülönítés, jogosultsági mátrix, flag ki → 404, állandó lekérdezésszám a listára, 32 bites határok, adatalanyi jogok és anonimizálás, szerződéses teszt az új felületekre.
