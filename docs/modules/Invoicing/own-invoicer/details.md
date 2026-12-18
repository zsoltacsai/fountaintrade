# Saját számlázó és országmodulok – részletek

Állapot: **jóváhagyott irány, 2026-12-13; kód nem készült.** Ez a fájl a tervezett modulok (`invoicing-own`, `invoicing-hu`, `invoicing-us`) dokumentációjának váza és a tervezési munka összefoglalója. Amikor egy modul mappája létrejön (OI1, OI6, OI17), a rá vonatkozó szakaszok a modul saját `docs/modules/<Modul>/details.md` fájljába költöznek ([`docs/module-docs.md`](../../../module-docs.md) szerint), és itt hivatkozás marad.

- Terv: [`design.md`](design.md)
- Szeletek: [`slices.md`](slices.md)
- Tulajdonosi döntések: [`owner-decisions.md`](owner-decisions.md)
- A meglévő mag leírása: [`../details.md`](../details.md)

## Jelenlegi állapot

| Rész | Állapot |
|---|---|
| Terv, szeletek, döntési lista | kész; a Tulajdonos 2026-12-13-án a TD1, TD2, TD3, TD8, TD24 pontot elfogadta, a TD10 és a TD12 részben döntött, a többi nyitott; az OI0a elkészült (PR #232), az OI0b Invoicing-specifikus része elkészült és átnézésre vár; a korlátkulcsokat a D29 (#238, #239) vette fel, a modulok csomagba sorolása az OI1 és az OI6 szeletével jön |
| Szerződések (`Invoicing\Contracts\Country`, `InvoicePdfStore`) | kész (OI0a, 2026-12-13): országprofil-szerződések, nyilvántartás, szerződéses tesztkészlet, `VatTreatmentCatalog`, `InvoicePdfStore`, additív számlamezők; a mag még nem hívja őket |
| `invoicing-own` modul | nincs; OI1–OI5, OI9 |
| `invoicing-hu` modul | nincs; OI6–OI8, OI10–OI13, OI16, OI18 |
| `invoicing-us` modul | nincs; OI17 |
| E-mail-kézbesítés a magban | nincs; OI14–OI15 |
| NAV tesztkörnyezeti mérés | nincs; OI11 (blokkolt: a TD10 szerinti tesztkörnyezeti regisztráció még nincs meg) |
| Éles NAV | **tiltva**; csak tulajdonosi jóváhagyással (TD31) |

## Tervezett modulok és felelős

| Modul | Csomag | Felelős ügynök | Ág |
|---|---|---|---|
| `invoicing-own` | `fountaintrade/module-invoicing-own` | InvoicingOwn | `module/invoicing-own/<feladat>` |
| `invoicing-hu` | `fountaintrade/module-invoicing-hu` | InvoicingHu | `module/invoicing-hu/<feladat>` |
| `invoicing-us` | `fountaintrade/module-invoicing-us` | InvoicingUs | `module/invoicing-us/<feladat>` |

A [`docs/module-overview.md`](../../../module-overview.md) sorai a modulmappák létrejöttekor kerülnek be, nem most.

## Tervezett szerződések (az Invoicing magban; Architekt)

- `Contracts\Country\InvoiceCountryProfile`, `InvoiceCountryProfileRegistry`, `CountryAssurance`, `NumberingRules`, `ProfileViolation`, `LegalText`, `PdfTemplate`, `ReadinessIssue`, `CountryDisclosure`
- `Contracts\Country\TaxAuthorityReporter`, `TaxReportReceipt`, `TaxReportOutcome`, `TaxReportingStatus`, `TaxReportingStatusDirectory`
- `Contracts\Country\DocumentDraft`, `IssuedDocumentData`
- `Contracts\InvoicePdfStore`
- az `InvoiceData` additív mezői (design 4.6, SZ2)

Részletek: [`design.md`](design.md) 4.4 és 4.6 pont.

## Tervezett táblák

| Modul | Tábla |
|---|---|
| `invoicing-own` | `invoicing_own_settings`, `invoicing_own_series`, `invoicing_own_documents`, `invoicing_own_document_files`, `invoicing_own_tax_reports` |
| `invoicing-hu` | `invoicing_hu_nav_transactions`, `invoicing_hu_nav_transaction_items` |
| `invoicing` (mag) | `invoicingmail_deliveries`, `invoicingmail_events`; bővítő oszlopok az `invoicing_invoices` táblán (SZ2) és a NAV-kulcsok tábláján (SZ5) |

Részletek: [`design.md`](design.md) 5.1, 7.5 és 8.4 pont.

## Tervezett jogosultságok és flagek

- Jogosultságok: `invoicing.invoices.issue`, `invoicing.invoices.send`, `invoicing.tax-reporting.view`, `invoicing.own.manage` (design 9.1).
- Flagek (mind alapból KI): `invoicing-own.provider`, `invoicing-hu.profile`, `invoicing-hu.nav-reporting`, `invoicing-hu.nav-production`, `invoicing-hu.foreign-currency`, `invoicing-us.profile`, `invoicing.delivery-email`, `invoicing.delivery-link`; platformszintű kapcsolók: `INVOICING_OWN_ISSUANCE_ENABLED`, `INVOICING_HU_NAV_PRODUCTION_ENABLED` (design 9.3).

## Elfogadási feltételek

A szeletenkénti feltételek a [`slices.md`](slices.md)-ben vannak. A funkció egészére vonatkozó, a kiadás előtt igazolandó feltételek:

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | bérlő, akinek az országához nincs országprofil | a saját számlázót választaná | 422, a szolgáltató-választó nem kínálja | Teszt (OI1) |
| 2 | aktivált saját számlázó, két egyidejű kiállítás | mindkettő lefut | két egymást követő sorszám, lyuk és ismétlés nélkül | Teszt (OI2) |
| 3 | kiállított bizonylat | bármely kódút módosítaná vagy törölné | kivétel; a lenyomat változatlan | Teszt (OI2) |
| 4 | megszakadt kiállítás a sorszám kiosztása után | egyeztetés fut | a létező bizonylat átvéve, új sorszám nélkül | Teszt (OI2, OI4) |
| 5 | magyar bérlő, kiállított számla | a kiállítás véglegesül | a beküldés emberi lépés nélkül elindul, és `DONE`-ig követett | Teszt (OI9, OI10), mérés (OI11) |
| 6 | magánszemély vevő | beküldés | az XML nem tartalmaz nevet és címet, a PDF igen | Teszt (OI8), mérés (OI11) |
| 7 | elveszett NAV-válasz | 5 perc eltelik | listázás és párosítás; kettős beküldés nincs | Teszt (OI10), mérés (OI11) |
| 8 | hibás NAV-kulcs | beküldés | a bérlő sorai megállnak, a Tulajdonos értesítést kap, a kulcs javítása után a sorok kimennek | Teszt (OI10, OI18) |
| 9 | éles NAV-kapcsoló kikapcsolva | bármely kód az éles hosztot hívná | kivétel, hálózati kérés nélkül | Teszt (OI7) |
| 10 | amerikai bérlő | számlát állít ki | PDF készül, adatszolgáltatási sor nem; a PDF és a felület nem utal adóhatósági beküldésre | Teszt (OI17) |
| 11 | kiállított számla PDF-fel | a Vezető e-mailben elküldi | kézbesítési sor, audit, az állapot a webhookból frissül | Teszt (OI15) |
| 12 | visszapattant cím | újraküldés ugyanarra a címre | 422 a cím javításáig | Teszt (OI15) |
| 13 | A és B bérlő | A lekéri B bizonylatát, PDF-jét, beküldését vagy kézbesítését | 404 | Teszt (minden szelet) |
| 14 | minden flag kikapcsolva | bármely új útvonal | 404; a meglévő számlázás változatlan | Teszt (minden szelet) |

## Megállapítások a felderítésből (2026-12-12, a tár fájljaiban és hivatalos forrásban ellenőrizve)

1. A saját számlázó a meglévő `InvoiceProvider` szerződés módosítása nélkül megvalósítható: a kiállítás helyi tranzakció, az `uncertain` foglalás és az egyeztetés a megszakadt kiállítást kezeli.
2. A terv 2026-12-01-i döntése (a NAV nem lehet `invoice-provider`) az új igénnyel úgy fér össze, hogy a kibocsátó a saját számlázó, a NAV-adatszolgáltatás az országmodul része; ezt a Tulajdonos elfogadta (TD1, 2026-12-13), a terv szövege átvezetve.
3. A számlázó programmal kiállított számla adatait **azonnal** kell beküldeni; a 4 és 1 naptári napos határidő a nyomtatványon kiállított számlára vonatkozik. 2021. január 4. óta a magánszemélynek és a külföldi vevőnek kiállított számla is az adatszolgáltatás körébe tartozik (a magánszemély neve és címe nélkül). A megvalósítói jegyzet két ezzel ellentétes pontja nem érvényes.
4. A `softwareId` 18 karakter, mintája `[0-9A-Z\-]{18}`; a szoftver előzetes NAV-regisztrációját az olvasott specifikáció nem írja elő; a számlázó programra a 23/2014. NGM rendelet dokumentációs, nyilvántartási, sorszámozási és export-követelményei vonatkoznak.
5. Az MNB-árfolyam csak az adóhatóságnak tett előzetes bejelentés után alkalmazható; a rendszer nem állíthatja be magától.
6. A NAV technikai felhasználó ma bérlőnként egy készletben tárolódik; a teszt- és az éles regisztráció külön érvényes, ezért környezetenkénti tárolás kell (SZ5).
7. PDF-könyvtár, árfolyamforrás, levél-kézbesítési állapot és webhook-fogadó nincs a tárban.
8. A tárban lévő árjegyzék (`PlanSeeder`) a [D29](../../../operations/owner-decisions.md) elfogadott árait adja (nettó/hó: Kezdő 5 990 Ft, Üzlet 12 990 Ft, Prémium 24 990 Ft; a korábbi 7 990 és 14 990 Ft elavult); a saját számlázó a TD24 szerint minden csomagban jár, csomagonként havi kerettel (TD39, SZ7).
9. Az Áfa tv. 10. számú mellékletének szövegét nem sikerült beolvasni (a jogszabálytár oldala a mellékletek előtt levágódott); a NAV-szeletek első lépése az elolvasása (design 13., M0).

## Nyitott feladatok

- A tulajdonosi döntések ([`owner-decisions.md`](owner-decisions.md)): az OI0 előtti TD1, TD2, TD24 megvan (2026-12-13); nyitott: a TD12 konkrét `softwareId` értéke és a `contact@vendolum.com` postafiók megerősítése (OI7 előtt), a TD24 keretszámai (üzleti döntés), a TD35 (support rendszer kiválasztása, külön kutatás).
- A jogi és könyvelői megerősítések (D5, D6) az éles próba előtt; addig minden flag KI.
- A NAV tesztkörnyezeti regisztráció (TD10: az irány elfogadva, a regisztráció hiányzik) az OI11 előtt.
