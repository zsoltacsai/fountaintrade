# Saját számlázó és országmodulok – megvalósítási szeletek

Állapot: **jóváhagyott irány, 2026-12-13; az OI0a elkészült (PR #232), az OI0b Invoicing-specifikus része (jogosultságok, NAV-környezetek, szoftverkonfiguráció) elkészült és átnézésre vár; a korlátkulcsokat (`own_invoices_per_month`, `invoice_emails_per_month`) és a `starter` sort a D29 (#238, #239) vette fel, a modulok csomagba sorolása (SZ7) az OI1, OI6 és az amerikai modul szeletével jön** (a TD1, TD2, TD3, TD8, TD24 elfogadva; a fejlesztés a pilot alatt, kikapcsolt flag mögött folyik). A terv: [`design.md`](design.md); a tulajdonosi döntések: [`owner-decisions.md`](owner-decisions.md). Az OI1 elkészült és beolvadt (PR #247); az OI2 (számlatömb, hézagmentes sorszám, változtathatatlan bizonylat) a TD9 **műszaki javaslatával** készült, a számozási minta könyvelői megerősítésére vár (élesben addig a sorozat-nyitás és a kiállítás tiltott: `INVOICING_OWN_NUMBERING_CONFIRMED`). Az OI3 (PDF-motor mérés) elkészült: a mérési táblázat és a javaslat a [`docs/modules/InvoicingOwn/details.md`](../../InvoicingOwn/details.md) „PDF-motor” szakaszában van, függőség felvétele nélkül; a javaslatot (dompdf) elfogadták, a függőséget az OI4 veszi fel. Az OI4 (PDF-renderelés, sablonváz, tárolás, előnézet, arculat) elkészült, a PR a kiadási PR beolvadása után nyílik; az OI5 (módosító és sztornó bizonylat) elkészült és beolvadt (PR #318); az OI6 (`invoicing-hu` váz és magyar profil) elkészült és beolvadt (PR #320); az OI7 (NAV-kliens alapja, kulcskezelés, hamis NAV) elkészült, valódi NAV-hívás nélkül, a PR nyitva; az OI8-tól egyik szelet sem indult el; az SZ7 csomagbeosztás Tulajdonosi döntésre vár (D29, TD24). Blokkolt marad: az OI11 (NAV tesztkörnyezeti regisztráció: TD10). A szeleteket egy fejlesztő szál (Sonnet 5.5, közepes gondolkodási szint) valósítja meg, ezért minden szelet önállóan érthető, szűk hatókörű, és megmondja, mit **nem** tartalmaz.

## Hogyan kell olvasni

- **Egy szelet = egy PR = egy ág.** Ágnév: `module/invoicing-own/<feladat>`, `module/invoicing-hu/<feladat>`, `module/invoicing-us/<feladat>`, `module/invoicing/<feladat>`; az Architekt szeleteinél (OI0a, OI0b, OI14) külön Architekt-ág. A sorrend a számozás, kivéve ahol a „Függ” oszlop mást enged. Az „OI0” a két Architekt-szeletet (OI0a, OI0b) együtt jelenti.
- **Méret:** S = legfeljebb 1 munkanap, M = 1,5–2,5, L = 3–4. A becslés egy ügynök-munkamenet és az átnézés együtt; a QA-javítások PR-ja nincs benne. L-nél nagyobb szelet nincs: ha egy szelet megvalósítás közben nagyobbnak bizonyul, ketté kell vágni, nem összevonni.
- **Minden szeletre érvényes, külön nem ismételt feltételek** ([`definition-of-done.md`](../../../definition-of-done.md)): tesztek a változásra (HTTP-teszt minden végpontra, bérlő-elkülönítés minden új táblára, jogosultsági mátrix az érintett cellákra); audit minden állapotváltoztató műveletre; en és hu fordítás (`ft:i18n:check`); új kódban nincs magyarázó megjegyzés, `declare(strict_types=1)`; csak bővítő migráció a saját modulban; flag alapból ki, kikapcsolva 404; titok nem kerül naplóba, válaszba, tesztmintába; a modul `details.md` érintett szakaszai és az elfogadási feltételek táblája (Adott / Amikor / Akkor) frissítve; napló-bejegyzés a `docs/handoff/entries/` és a `docs/modules/<Modul>/handoff/` alatt, changelog-részlet a `modules/<Modul>/changelog.d/` alatt; zöld `docker compose run --rm ci` és `CI Gate`; a jelentésben külön: mi lett lefuttatva, mi nincs kipróbálva.
- **Munkamenet eleje:** a gyökér `AGENTS.md`, a [`design.md`](design.md) hivatkozott pontjai, az érintett modul `AGENTS.md`-je és `details.md`-je, a `handoff/` utolsó bejegyzései; a megfelelő skillek (`ft-module-scaffold`, `ft-module-boundaries`, `ft-tenancy`, `ft-migrations`, `ft-security`, `ft-testing`, `ft-i18n`, `ft-feature-flags`, `ft-handoff`).
- **NAV-szeletek első lépése** (OI7, OI8, OI10, OI11, OI13): a `design.md` 17. pontjában megnevezett hivatalos forrás érintett szakaszának újraolvasása (a legfrissebb magyar interfész-specifikáció és a rögzített XSD); eltérés esetén előbb a terv javítása, külön `docs:` commitban, utána a kód. Találgatni tilos: ami nem derül ki, az a 13. pont mérési listájára kerül.
- **Külső szolgáltatót a CI nem hív.** A NAV tesztkörnyezetét és a Resendet csak kézi indítású parancs éri el, a titkok környezeti változóból jönnek; titkot chatben kérni vagy közölni tilos.
- **Migráció egyszerre csak egy ágon** indulhat egy modulban; **egyszerre egy PR lehet a CI-ban** (`gh pr list --state open`).
- A szelet **nem dönt el tulajdonosi kérdést**: ahol a „Függ” oszlop TD-t említ, ott a szelet a javaslat szerinti alapértelmezéssel csak akkor indulhat, ha a Tulajdonos a javaslatot elfogadta vagy mást döntött. A „blokkoló” jelölésű döntés nélkül a szelet nem indul. Jogi, adózási és könyvelői kérdést szelet nem dönt el: a megerősítésig a funkció flag mögött marad.
- **Éles NAV-hívást egyik szelet sem végez.** Az éles hoszt a hoszt-őr és a platformszintű kapcsoló mögött van; bekapcsolása nem fejlesztői feladat (TD31).

## Áttekintés

| Szelet | Cím | Modul | Flag | Függ | Méret |
|---|---|---|---|---|---|
| OI0a | Architekt: országprofil-szerződések, PDF-tár szerződése, számlaadat-bővítés, adókezelési katalógus | Invoicing, Core | – | TD1, TD2 (elfogadva) | L |
| OI0b | Architekt: csomag, korlátkulcsok, jogosultságok, NAV-kulcsok környezetenként, szoftverkonfiguráció | Core, Invoicing | – | OI0a; TD24 (irány elfogadva, a keretszámok előzetesek), TD12 (a név és a cím döntve) | M |
| OI1 | `invoicing-own` modulváz, beállítás, aktiválás, kiállítás előtti kapu | InvoicingOwn | `invoicing-own.provider` | OI0a, OI0b; TD6, TD7, TD25 | M |
| OI2 | Számlatömb, hézagmentes sorszám, változtathatatlan bizonylat | InvoicingOwn | u.a. | OI1; TD9 (blokkoló) | L |
| OI3 | PDF-motor mérése és kiválasztása | InvoicingOwn | – | TD5 | S |
| OI4 | PDF-renderelés, közös sablonváz, tárolás, előnézet | InvoicingOwn | u.a. | OI2, OI3; TD5 (blokkoló), TD15, TD22 | L |
| OI5 | Módosító és sztornó bizonylat | InvoicingOwn | u.a. | OI4 | M |
| OI6 | `invoicing-hu` modulváz és a magyar profil (adattartalom, szövegek, sablon) | InvoicingHu | `invoicing-hu.profile` | OI4; TD8 (elfogadva), TD21 | L |
| OI7 | NAV-kliens alapja: aláírás, token, hoszt-őr, kulcskezelés és rotáció, hamis NAV | InvoicingHu | `invoicing-hu.nav-reporting` | OI0b, OI6; TD11, TD12 (blokkoló: a konkrét `softwareId` és a postafiók megerősítése), TD34 (nincs 1.x kód) | L |
| OI8 | NAV számla-XML (új számla) sémaellenőrzéssel | InvoicingHu | u.a. | OI7 | L |
| OI9 | Adatszolgáltatási kimenő sor és állapotgép (hamis adóhatósággal) | InvoicingOwn | – | OI2 | M |
| OI10 | NAV-beküldés: `manageInvoice`, eredménylekérdezés, elveszett tranzakció, hibabesorolás | InvoicingHu | `invoicing-hu.nav-reporting` | OI8, OI9; TD16 | L |
| OI11 | NAV tesztkörnyezeti mérés és a hamis NAV frissítése | InvoicingHu | – | OI10; TD10 (blokkoló: a regisztráció még nincs meg) | M |
| OI12 | Megfelelés: ellenőrzési adatexport, tömeges PDF-export, felhasználói dokumentáció | InvoicingHu, InvoicingOwn | a meglévők | OI8, OI10; TD14, TD19, TD29 | M |
| OI13 | NAV-beküldés módosítóra és sztornóra | InvoicingHu | u.a. | OI5, OI10 | M |
| OI14 | Architekt: Core levél-szerződés kézbesítési állapottal, Resend-webhook | Core, `app/` | – | – | M |
| OI15 | Számla e-mail-kézbesítése: küldés, napló, állapot, újraküldés | Invoicing | `invoicing.delivery-email` | OI0a, OI14; TD26, TD27, TD28, TD33 | L |
| OI16 | Külföldi pénznem, árfolyam és forintos ÁFA | InvoicingOwn, InvoicingHu | `invoicing-hu.foreign-currency` | OI10; SZ10, TD18 (blokkoló) | L |
| OI17 | `invoicing-us` országprofil | InvoicingUs | `invoicing-us.profile` | OI4; TD4, TD23 (blokkoló) | M |
| OI18 | Határidő-figyelő, értesítések, kiállítás-tiltás | InvoicingOwn, InvoicingHu | a meglévők | OI10; TD13 | M |
| OI19 | Megfigyelhetőség, preflight, platform admin nézet, runbook, go-live pontok | több | – | OI18; TD17 | M |
| OI20 | Egyidejűségi és terheléses mérés, kötegelés, az éles próba előkészítése | több | – | OI19 | M |

Összesen kb. 48–62 munkanap. Mérföldkövek: **bizonylat és PDF hamis profillal** az OI5 után (kb. 13–17 nap); **magyar számla beküldve a NAV tesztkörnyezetébe** az OI11 után; **megfelelési minimum** az OI12–OI13 és az OI18 után; **éles próbára kész** az OI20 után, a tulajdonosi és a jogi-könyvelői feltételekkel. Az OI14–OI15 (e-mail) és az OI17 (USA) a NAV-ágtól függetlenül, párhuzamosítható sorrendben készülhet, de a CI-ban így is egyszerre egy PR lehet.

## Szeletek

### OI0a – Architekt: országprofil-szerződések, PDF-tár szerződése, számlaadat-bővítés

- **Cél:** a mag szerződései, amelyekre a saját számlázó és az országmodulok épülnek (design 4.4, 4.6: SZ1, SZ2, SZ3, SZ4), (a terv szövegének igazítása a TD1 és a TD2 miatt már megtörtént a döntés-rögzítő `docs:` változtatásban).
- **Érintett:** `modules/Invoicing/src/Contracts/Country/` (új: `InvoiceCountryProfile`, `InvoiceCountryProfileRegistry`, `CountryAssurance`, `NumberingRules`, `ProfileViolation`, `LegalText`, `PdfTemplate`, `ReadinessIssue`, `CountryDisclosure`, `TaxAuthorityReporter`, `TaxReportReceipt`, `TaxReportOutcome`, `DocumentDraft`, `IssuedDocumentData`, `TaxReportingStatus`, `TaxReportingStatusDirectory`); a nyilvántartás megvalósítása az `Invoices\` alatt; `Contracts\InvoicePdfStore` az `InvoicePdfArchive` fölé; `InvoiceData` és a piszkozat additív mezői (vevő e-mail-címe, adóalanyisága, közösségi adószáma, megjelenési forma, árfolyam és forrása), bővítő migrációval és a kérések ellenőrzésével; az SZ4 első része: a `vat_rate_code` országonként érvényesített adókezelési katalógusának szerződése a magyar első hatókör kódjaira (27%, 18%, 5%, alanyi adómentes); elvont `AbstractCountryProfileContract` (a név nem végződik `Test`-re: az elvont `…Test` osztályra a PHPUnit figyelmeztetést ad); `docs/module-system.md` (a `invoice-country-profile` képesség); `docs/modules/Invoicing/details.md`. A `docs/fountaintrade-plan.md` igazítása a döntés-rögzítő `docs:` változtatásban megtörtént.
- **Nem része:** új modulmappa; bármilyen kiállítási logika; felület az új mezőkhöz a piszkozat-űrlapon túl.
- **Elfogadás:** (1) a nyilvántartás ismeretlen országra `null`-t ad, kétszeri regisztráció kivétel (egységteszt); (2) a DTO-k `final readonly`; (3) a meglévő adapterek (Billingo, Számlázz.hu) tesztjei változtatás nélkül zöldek, az új mezők alapértéke nem töri a régi piszkozatokat; (4) az `InvoicePdfStore` a meglévő D28-útvonalakra ír (teszt: a platform-bérlő és a többi bérlő előtagja változatlan), törölt PDF nem tárolható újra; (5) a vevő e-mail-címe nem kerül a számla jogi pillanatképébe és az auditba; (6) phpat 0 hiba, a szabályok változatlanok; (7) a gyökér `AGENTS.md` nem nő 32 KiB fölé (`sh scripts/check-agents-size.sh`).

### OI0b – Architekt: csomag, korlátkulcsok, jogosultságok, NAV-kulcsok környezetenként, szoftverkonfiguráció

- **Cél:** a közös rétegek előkészítése (design 4.6: SZ5, SZ6, SZ7, SZ11).
- **Érintett:** `modules/Core` (`PlanSeeder`: az `invoicing-own`, `invoicing-hu`, `invoicing-us` modul a TD24 szerinti csomagokban; `own_invoices_per_month`, `invoice_emails_per_month` korlátkulcs; adatmigráció a már telepített csomagsorokra, a Manufacturing M0 mintája); `modules/Invoicing` (`module.json`: `invoicing.invoices.issue`, `invoicing.invoices.send`, `invoicing.own.manage`, `invoicing.tax-reporting.view`; a kiállítás jogosultságának átállítása úgy, hogy aki ma kiállíthat, az a migráció után is kiállíthasson; `NavTechnicalUserSettingsDirectory` környezet-paraméterrel és rotációs metaadattal, bővítő migráció; `config/invoicing.php` `nav.software` blokk, a `config/invoicing-nav-incoming.php` innen olvas); `docs/permissions.md`; `docs/modules/Core/details.md`, `docs/modules/Invoicing/details.md`.
- **Nem része:** a NAV-kliens; a kulcsok kezelőfelülete (OI7); az árjegyzék árainak frissítése.
- **Elfogadás:** (1) a saját számlázó moduljai a TD24 szerinti csomagok bérlőinek járnak, a többinek nem (teszt a seederre és a migrációra); (2) a meglévő `test` készletek a migráció után változatlan tartalommal olvashatók, az `invoicing-nav-incoming` és a `receipt-data` tesztjei zöldek; (3) a teszt- és az éles készlet külön tárolódik, egyik olvasása sem adja vissza a másikat; (4) a jogosultsági mátrix tesztje az új cellákra; a Könyvelő kiállítani és küldeni nem tud; (5) a szoftverazonosító formáját (`[0-9A-Z\-]{18}`) konfigurációs teszt és az `ft:preflight` ellenőrzi, hibás érték FAIL; (6) a kulcsok változása audit, érték nélkül.

### OI1 – `invoicing-own` modulváz, beállítás, aktiválás, kiállítás előtti kapu

- **Cél:** a modul betöltődik, a bérlő aktiválhatja a saját számlázót, és a kiállítás fail-closed, amíg bármely feltétel hiányzik (design 4.5).
- **Érintett:** új `modules/InvoicingOwn/` (`module.json`: `requires` core, invoicing; `provides: ["invoice-provider"]`; flag `invoicing-own.provider`; `composer.json`, szolgáltató, rövid `AGENTS.md`, üres `CHANGELOG.md`); gyökér `composer.json`; `invoicing_own_settings` tábla; `OwnInvoiceProvider` váz (`code() = own`, `isAsync() = false`, a műveletek még `InvoiceProviderRejected`-et adnak), `InvoiceProviderPreflight` megvalósítása; `config/invoicing-own.php` (`issuance_enabled`, alapból `false`); aktiválási és beállítási végpontok és oldal (`invoicing.own.manage`, megerősített jelszó, a TD7 nyilatkozatai), a közlés (`disclosure`) megjelenítése; a szolgáltató-választó a saját számlázót csak akkor mutatja, ha van profil az eladó országához; `tests/` alatt `FakeCountryProfile`; `docs/module-overview.md` sor; `docs/modules/InvoicingOwn/details.md`.
- **Nem része:** sorszám, bizonylat, PDF; országmodul.
- **Elfogadás:** (1) az alkalmazás a modullal elindul; phpat 0 hiba; (2) kikapcsolt flagnél minden útvonal 404, a szolgáltató-választóban a saját számlázó nem szerepel; (3) profil nélküli ország bérlője a saját számlázót nem választhatja (422), és a preflight hamis; (4) a preflight hamis, ha a kiállítási kapcsoló ki van kapcsolva, ha nincs aktiválás, vagy ha a profil `readiness()` listája nem üres (mindegyikre teszt); (5) az aktiválás és a kikapcsolás audit; a Vezető nem aktiválhat (403); (6) a hamis profil élesben nem regisztrálódik; (7) a korlátkulcs kimerülése a TD25 szerint viselkedik (teszt a hamis korláttal).

### OI2 – Számlatömb, hézagmentes sorszám, változtathatatlan bizonylat

- **Cél:** a kiállítás sorszámot oszt és változtathatatlan bizonylatot hoz létre, PDF nélkül (design 5.1–5.3, 4.5).
- **Érintett:** `invoicing_own_series`, `invoicing_own_documents` tábla és modell; `IssueOwnDocument` szolgáltatás (zárolás, sorszám, beszúrás, számláló egy tranzakcióban; dátum-monotonitás; az összeg-invariánsok ellenőrzése); `OwnInvoiceProvider::issue` és `reconcile` (idempotens az `operation_key`-re); a számlatömb beállítása (előtag, a TD9 szerinti minta; egyedi előtag; lezárt tömb nem nyitható újra); `ft:invoicing-own:verify` parancs (folytonosság és `payload_sha256`).
- **Nem része:** PDF; módosító és sztornó; adatszolgáltatás; anonimizálás.
- **Elfogadás:** (1) két külön adatbázis-kapcsolaton párhuzamosan indított 50–50 kiállítás után a sorszámok 1-től 100-ig folytonosak, ismétlés és lyuk nélkül (valódi MariaDB-teszt); (2) a tranzakció bármely pontján dobott hiba után a következő kiállítás a ki nem adott sorszámot kapja; (3) ugyanazzal az `operation_key`-jel ismételt `issue` ugyanazt a bizonylatot adja, új sorszám nélkül; (4) a `reconcile` létező bizonylatra `Issued`-et, nem létezőre `InvoiceProviderRejected`-et ad; (5) a bizonylat modelljének frissítése és törlése kivételt dob; (6) ha a mai nap korábbi a tömb utolsó kiállítási napjánál, a kiállítás elutasítva és naplózva; (7) a D27 mérési esete (3 × 5 Ft, 27%: 15 / 4 / 19) a `payload` összesítőjében; (8) a `verify` parancs mesterségesen elrontott lenyomatra és hiányzó sorszámra nem-nulla kóddal tér vissza; (9) A bérlő nem látja és nem módosítja B bérlő tömbjét és bizonylatát.

### OI3 – PDF-motor mérése és kiválasztása

- **Cél:** adatokkal alátámasztott javaslat a PDF-könyvtárra (design 8.1; TD5).
- **Érintett:** eldobható mérőág (a kód nem olvad be); a `docs/modules/InvoicingOwn/details.md` „PDF-motor” szakasza: a két jelölt könyvtár neve, verziója, licence, PHP 8.5-kompatibilitása (a `composer` valódi feloldásával, nem emlékezetből), renderelési ideje és memóriaigénye 1, 20 és 200 tételes mintaszámlára, az ékezetek (ő, ű), az ismétlődő táblafejléc, az oldalszámozás, a külső erőforrások tilthatósága, ismert biztonsági figyelmeztetések (`composer audit`).
- **Nem része:** éles kód; sablon.
- **Elfogadás:** (1) a mérés táblája a dokumentumban, a lefuttatott parancsokkal; (2) egyértelmű javaslat és a kizárás okai; (3) ami nem volt mérhető, külön felsorolva; (4) a függőség felvételét a szelet **nem** végzi el (az OI4 teszi, a TD5 után).

### OI4 – PDF-renderelés, közös sablonváz, tárolás, előnézet

- **Cél:** a kiállított bizonylatból egyszer készülő, tárolt PDF és a piszkozat vízjeles előnézete (design 8.1, 8.2, 5.3).
- **Érintett:** a TD5 szerint jóváhagyott könyvtár felvétele (`composer.json`, a konténerben); `PdfRenderer` interfész és megvalósítása; közös sablonváz (`resources/views`), amelybe a profil adja a blokkokat, címkéket és kötelező szövegeket; `invoicing_own_document_files` tábla; a kiállítás kiegészítése: renderelés a tranzakción kívül, tárolás az `InvoicePdfStore`-on át, SHA-256 és SHA3-512 lenyomat; `fetchPdf` (csak a tárolt bájtok); a bizonylat sorában a kiállításkor rögzített `renderer` és `renderer_version`; a `reconcile` és az `ft:invoicing-own:complete-pdf` parancs folytatja a megszakadt első renderelést (design 5.3: lezárt `payload`, rögzített verziók, sorzárolás, verzióeltérésnél megállás); előnézet-végpont (vízjel, sorszám nélkül, nem tárolódik); arculat (logó feltöltése: típus- és méretellenőrzés, újrakódolás; lábléc-szöveg); megjelenési forma a kiállításkor (TD15).
- **Nem része:** országspecifikus sablon (a hamis profil sablonjával tesztel); e-mail; módosító és sztornó megjelenítése.
- **Elfogadás:** (1) a PDF szövegkivonata tartalmazza a hamis profil kötelező mezőit; (2) kétszeri `fetchPdf` bájtra azonos, és a renderelő másodszor nem fut (teszt kémmel); (3) a renderelés hibája után a számla `uncertain`, az egyeztetés pótolja a PDF-et, új sorszám nélkül; (4) tételnévben lévő HTML és parancsfájl szövegként jelenik meg; távoli kép és stíluslap nem töltődik be (teszt hamis hálózattal: nulla kimenő kérés); (5) 200 tételes számla az OI3-ban mért korlátokon belül; a profil tételszám-korlátja fölött 422; (6) az előnézet vízjeles, nincs sorszáma, nem kerül a tárba; (7) a PDF a D28 szerinti előtagra kerül, a meglévő törlő és export parancsok tesztjei zöldek; (8) a logó nem megengedett típusra és túl nagy méretre 422; (9) fájlsor nélkül a `fetchPdf` `null`, a letöltés elutasít, és adatszolgáltatási sor nem keletkezik; (10) a pótlás a lezárt `payload`-ból és a rögzített sablonverzióból dolgozik: a piszkozat és a bérlő beállításainak a kiállítás utáni módosítása a pótolt PDF-en nem jelenik meg; (11) két párhuzamos pótlásból egy fájlsor és egy tárolt objektum marad, a renderelő a zárolás után nem fut másodszor; (12) a rögzítettől eltérő renderelő-verziónál a pótlás nem renderel, a bizonylat `pdf_pending` marad, riasztás keletkezik; (13) meglévő fájlsorra a pótlás nem renderel (teszt kémmel).

### OI5 – Módosító és sztornó bizonylat

- **Cél:** a saját számlázó módosító és sztornó bizonylatot állít ki, lánccal (design 5.4).
- **Érintett:** `OwnInvoiceProvider::requestModification`, `requestStorno`, `supportsOperation`, `InvoiceProviderDerivedReconciliation`; a bizonylat `original_document_id`, `modification_index`; a módosító `payload`-jában a különbözet (melyik sor változott); a PDF közös vázában az eredeti számlára hivatkozó blokk.
- **Nem része:** NAV-beküldés (OI13); külföldi pénznem.
- **Elfogadás:** (1) a sztornó az eredeti sorok pontos negatívja, saját sorszámmal ugyanabból a tömbből; egy eredetihez egy sztornó (a második 422); (2) sztornózott számla nem módosítható, sztornó nem sztornózható; (3) a második módosító is az eredetire hivatkozik, `modification_index` 2; (4) a módosító és a sztornó az eredeti profilját és pénznemét örökli; (5) a művelet megszakadása utáni egyeztetés a létező származtatott bizonylatot adja vissza; (6) szolgáltatóváltás után a régi saját bizonylat sztornója a saját számlázón fut (teszt: aktív szolgáltató a hamis külső adapter).

### OI6 – `invoicing-hu` modulváz és a magyar profil

- **Cél:** a magyar országprofil adatszolgáltatás nélkül: kötelező adattartalom, hatókör, szövegek, sablon (design 6.1–6.4, 8.2).
- **Érintett:** új `modules/InvoicingHu/` (`module.json`: `requires` core, invoicing; `provides: ["invoice-country-profile"]`; flag `invoicing-hu.profile`); `HungarianInvoiceProfile` (`assurance() = TaxAuthorityReporting`, de a `reporter()` ebben a szeletben még olyan megvalósítás, amelynek a `readiness()`-e hiányt jelez: kiállítani nem lehet); `validate()` a 169. § táblája és a 6.2 hatóköre szerint, mezőszintű hibakódokkal; kötelező szövegek fordítási kulcsként (TD21); magyar és kétnyelvű sablonblokkok; adószám formai ellenőrzése, a `TaxpayerLookup` eredménye figyelmeztetésként; figyelmeztetés a 8 napnál későbbi kiállításra; a profil örökli az `AbstractCountryProfileContract` készletet; `docs/modules/InvoicingHu/details.md`.
- **Nem része:** NAV-hívás; külföldi pénznem; a 6.2 elutasított ágai.
- **Elfogadás:** (1) a 6.2 minden elutasított esetére külön teszt, mezőszintű hibával; (2) a támogatott esetek aranyfájl-tesztje (27%, vegyes kulcsok, alanyi mentes eladó, magánszemély vevő): a PDF szövegkivonatában a 6.1 minden kötelező adata szerepel; (3) belföldi adóalany vevő adószám nélkül elutasítva; (4) a modul nem hivatkozik az `invoicing-own` és az `invoicing-nav-incoming` névterére (phpat); (5) magyar bérlő a profil flagje nélkül nem aktiválhatja a saját számlázót; (6) amíg az adatszolgáltatás nincs kész, a magyar bérlő kiállítása fail-closed (teszt); (7) a szövegek hu és en fordítása megvan.

### OI7 – NAV-kliens alapja: aláírás, token, hoszt-őr, kulcskezelés és rotáció, hamis NAV

- **Cél:** hitelesített kapcsolat a NAV tesztkörnyezetével, biztonságos kulcskezeléssel (design 7.2–7.4).
- **Érintett:** `InvoicingHu\Nav\` (`NavRequestSigner`: részleges és tételes aláírás; `NavEndpoint` hoszt-őr: csak a két rögzített hoszt, az éles csak a platformszintű kapcsolóval és a bérlői flaggel; `NavClient`: `tokenExchange`, `queryTaxpayer`; válaszfeldolgozás külső entitások nélkül; időkorlátok); a közös szoftverkonfiguráció használata (OI0b); kulcskezelő felület környezetenként (`invoicing.nav-credentials.manage`, megerősített jelszó, a TD11 szerint kétfaktoros belépés): mentés függő állapotba, igazolás `tokenExchange`-dzsel, csere csak siker után; `FakeNavOnlineInvoice` teszt-segéd rögzített mintákkal; a napló-redakció listájának kiegészítése; flag `invoicing-hu.nav-reporting`.
- **Nem része:** `manageInvoice`; számla-XML; az `invoicing-nav-incoming` kliensének átírása (SZ9).
- **Elfogadás:** (1) az aláírás a specifikáció közzétett példaértékeit adja vissza (a `manageInvoice` kétindexes és a részleges példa); (2) az éles hosztra irányuló hívás a kapcsoló nélkül kivétel, hálózati kérés nélkül (teszt); bérlő által megadott cím nem használható; (3) sikertelen igazolásnál az aktív készlet változatlan; sikeresnél a régi törlődik; (4) a titok nem jelenik meg a válaszban, az Inertia-propban, a naplóban, a kivételüzenetben és a `failed_jobs` rekordban (teszt mindegyikre); (5) a token a cserekulccsal fejthető, hibás kulcsnál a kapcsolatpróba hamis; (6) a hitelesítési hibakódok a `Halted` kimenetre képeződnek; (7) a kézi próbaparancs (`ft:invoicing-hu:probe token`) csak a teszt-hosztot hívja; a jelentés rögzíti, lefutott-e valódi tesztkörnyezettel (ha a TD10 még nincs meg: nem).

### OI8 – NAV számla-XML (új számla) sémaellenőrzéssel

- **Cél:** a bizonylatból a hivatalos sémának megfelelő `InvoiceData` XML készül (design 7.9).
- **Érintett:** `InvoicingHu\Nav\Xml\InvoiceDataBuilder` (`XMLWriter`-rel); a hivatalos XSD-k rögzített másolata a tesztforrások közt, a forrás és a letöltés napjának megjelölésével; leképezések: fizetési mód, megjelenési forma, vevő adóalanyisága, adókulcs-ágak az OI0a adókezelési katalógusából (SZ4); magánszemély vevőnél a név és a cím kihagyása; forintos összesítő; `exchangeRate` = 1.
- **Nem része:** beküldés; módosító és sztornó XML (OI13); külföldi pénznem.
- **Elfogadás:** (1) minden aranyfájl-eset XML-je érvényes a rögzített XSD-vel (a teszt a sémával validál); (2) magánszemély vevőnél az XML nem tartalmaz nevet és címet, a PDF igen; (3) a D27 esete: az XML összesítője a kulcsonkénti értéket adja, a sorok összege egyezik; (4) a 6.2-n kívüli bizonylatra az építő kivételt ad (nem állít elő „valamilyen” XML-t); (5) a felhasználói szöveg (tételnév, megjegyzés) helyesen kódolt, vezérlőkarakterek kiszűrve; (6) az XML nem tartalmaz hitelesítő adatot.

### OI9 – Adatszolgáltatási kimenő sor és állapotgép (hamis adóhatósággal)

- **Cél:** az országtól független beküldés-vezérlés a saját számlázóban (design 7.5 állapotgépe, 5.1).
- **Érintett:** `invoicing_own_tax_reports` tábla; a kiállítás a PDF után felveszi a sort (csak `TaxAuthorityReporting` profilnál), a commit után sorfeladatot indít a `invoicing` soron bérlő-kontextussal; `SubmitTaxReport` és `CheckTaxReport` feladat; állapotátmenetek a `TaxReportOutcome` szerint; növekvő várakozás; függőség (`depends_on_report_id`); a `TaxReportingStatusDirectory` megvalósítása; a számlalistán állapotjelvény, a számla oldalán előzmény (`invoicing.tax-reporting.view`); `tests/` alatt `FakeTaxAuthorityReporter`.
- **Nem része:** NAV-specifikus kód; határidő-figyelő és tiltás (OI18).
- **Elfogadás:** (1) a hamis adóhatóság minden kimenetére (`Accepted`, `AcceptedWithWarnings`, `Rejected`, `RetryLater`, `Halted`) állapotgép-teszt; (2) a sorfeladat ismételt futása nem küld másodszor, amíg az előző kísérlet kimenete ismeretlen; (3) függő sor nem megy ki a szülő elfogadása előtt; (4) `DocumentOnly` profilnál nem keletkezik sor, és a felület nem mutat beküldési állapotot; (5) `Halted` után a bérlő többi sora nem próbálkozik, feloldás után maguktól kimennek; (6) a lista egy lekérdezéssel csatolja az állapotot (lekérdezésszám-teszt); (7) a végállapot audit.

### OI10 – NAV-beküldés: `manageInvoice`, eredménylekérdezés, elveszett tranzakció, hibabesorolás

- **Cél:** a magyar profil `TaxAuthorityReporter` megvalósítása új számlára (design 7.5–7.7).
- **Érintett:** `invoicing_hu_nav_transactions`, `invoicing_hu_nav_transaction_items` tábla; `NavClient`: `manageInvoice`, `queryTransactionStatus`, `queryTransactionList`, `queryInvoiceCheck`; `NavInvoiceReporter` (`submit`, `check`, `recover`); a belső XML tárolása privát S3-on a bérlő előtagján (a boríték nem tárolódik); `electronicInvoiceHash` a TD16 szerint; hibabesorolás a 7.7 táblája szerint, ismeretlen kód `RetryLater` és riasztás; platformszintű, Redis-alapú limiter végpontonként; közös megszakító a NAV-kimaradásra; `ft:invoicing-hu:status`.
- **Nem része:** módosító és sztornó (OI13); kötegelés (OI20); technikai érvénytelenítés.
- **Elfogadás:** (1) a hamis NAV-val a teljes út (`tokenExchange` → `manageInvoice` → `queryTransactionStatus` `DONE`) `Accepted`-et ad; (2) `DONE` `WARN`-nal `AcceptedWithWarnings`, az üzenet kódja és mutatója eltárolva, személyes adat nélkül; (3) `ABORTED` `Rejected`; (4) időtúllépés `transactionId` nélkül: 5 percig nincs újraküldés, utána `queryTransactionList` és párosítás a belső XML lenyomatával; ha nincs találat, újraküldés (mindhárom ágra teszt); (5) `MAINTENANCE_MODE` és 5xx: `RetryLater`, a megszakító kinyit, a kimaradás kezdete és vége naplózva; (6) a hitelesítési hibák `Halted`-et adnak; (7) a limiter két bérlő egyidejű forgalmát együtt korlátozza; (8) a `requestId` minden kérésben egyedi és megfelel a mintának; (9) A bérlő nem látja B bérlő tranzakcióit; (10) kikapcsolt flagnél nincs kimenő hívás.

### OI11 – NAV tesztkörnyezeti mérés és a hamis NAV frissítése

- **Cél:** a design 13. pontjának mérései a valódi tesztkörnyezetben, és a hamis NAV mintáinak cseréje a mért válaszokra.
- **Érintett:** `ft:invoicing-hu:probe` alparancsai (M1–M13, M15); a nyers válaszok titoktól és valódi személyes adattól megtisztítva a tesztminták közé; a `design.md` 13. pontjának táblája eredményoszloppal; a `docs/modules/InvoicingHu/details.md` „Mérések” szakasza; M0: a legfrissebb magyar specifikáció és az Áfa tv. 10. melléklet 4–5/C. pontjának elolvasása, az eltérések listája.
- **Nem része:** éles hívás; az M14 (az OI16 része).
- **Elfogadás:** (1) minden mérésnél: mit küldtünk, mit kaptunk, mi a következtetés; ami nem volt elvégezhető, okkal felsorolva; (2) a hamis NAV mintái a mért válaszokból épülnek, a korábbi tesztek az új mintákkal zöldek; (3) a tervtől eltérő viselkedés a `design.md`-ben javítva (külön `docs:` commit) és, ha kódot érint, külön javító szeletben; (4) a titkok nem kerültek a tárba, a naplóba vagy a jelentésbe (a PR diffjének átnézése a jelentésben).

### OI12 – Megfelelés: ellenőrzési adatexport, tömeges PDF-export, felhasználói dokumentáció

- **Cél:** a számlázó programra vonatkozó, beküldésen túli követelmények (design 7.10, 8.3, 9.5).
- **Érintett:** „adóhatósági ellenőrzési adatszolgáltatás” funkció (időszak vagy sorszámtartomány; a TD19 szerinti formátum; sorfeladat, letölthető fájl, audit; `invoicing.tax-reporting.view`); önkiszolgáló tömeges PDF-export (ZIP + jegyzék a lenyomatokkal, a `TenantInvoiceExport` mintájára, képletvédelemmel a jegyzékben); a felhasználói dokumentáció (magyar, verziózott, letölthető; a `/app/invoicing/help` ennek nézete) és egy teszt, amely a dokumentált funkciólistát összeveti a saját számlázó útvonalaival; az aktiválás rögzíti a program nevét, azonosítóját, verzióját és a bérlő adószámát (TD14).
- **Függ:** OI8 és **OI10**: a séma szerinti export az OI10 adatútjára épül (a bizonylat `payload`-jából a NAV-séma szerinti XML-t előállító leképező és az XSD-ellenőrzés); az OI10 előtt a (2) feltétel nem teljesíthető.
- **Nem része:** jogi szövegek véglegesítése (D5); ÁSZF; módosító és sztornó bizonylat exportja (az OI13 leképezőjével, ott kerül az exportba).
- **Elfogadás:** (1) az export időszakra és sorszámtartományra is a megfelelő bizonylatokat adja, a határok zártak; (2) a kimenet az OI10 leképezőjével készül, és érvényes a választott sémával; magánszemély vevő neve és címe az exportban szerepel (a TD19 megerősítéséig a viselkedés kapcsolható); (3) nagy tartomány (1 000 bizonylat) sorfeladatban, korlátos memóriával készül; (4) az export és a letöltés audit; idegen bérlő exportja 404; (5) a tömeges PDF-export jegyzékének lenyomatai egyeznek a tárolt lenyomatokkal; (6) a dokumentációból hiányzó útvonal esetén a teszt elbukik.

### OI13 – NAV-beküldés módosítóra és sztornóra

- **Cél:** a módosító és a sztornó bizonylat adatszolgáltatása (design 5.4, 7.5/5, 7.9).
- **Érintett:** `InvoiceDataBuilder` bővítése (`invoiceReference`, `modificationIndex`, sorhivatkozások, a sorszámozás folytatása, sztornónál ellentétes előjel); `MODIFY` és `STORNO` művelet a beküldésben; a függőség beállítása az eredeti sorára.
- **Nem része:** több számlát módosító okirat; az eredeti nélküli módosítás (`modifyWithoutMaster`).
- **Elfogadás:** (1) a módosító és a sztornó XML-je érvényes a sémával; (2) a sztornó sorai az eredeti folytatólagos sorszámozásával és ellentétes előjellel szerepelnek; (3) a második módosító `modificationIndex`-e 2; (4) a származtatott bizonylat beküldése megvárja az eredeti elfogadását (teszt a hamis NAV késleltetett `DONE` válaszával); (5) az OI11 M7 mérése megismételve az új kóddal, vagy okkal jelezve, hogy nem volt elvégezhető.

### OI14 – Architekt: Core levél-szerződés kézbesítési állapottal, Resend-webhook

- **Cél:** a modulok kézbesítési állapotot kapjanak a levelekről anélkül, hogy az `app/` réteget elérnék (design 4.6: SZ8, 8.4).
- **Érintett:** `modules/Core/src/Contracts/Mail/` (követett küldés: hivatkozási kulccsal küld, visszaadja a szolgáltató üzenetazonosítóját vagy jelzi, hogy állapotkövetés nincs; `MailDeliveryStatus`; tiltólista-olvasó); `Core\Events\MailDeliveryStatusChanged`; `app/Mail/Resend/` (a `ResendClient` adja vissza az `id`-t; webhook-vezérlő aláírás-ellenőrzéssel a nyers törzsre, időablakkal, az eseményazonosító egyediségével; `RESEND_WEBHOOK_SECRET`); `routes/` (webhook-útvonal a `web` middleware nélkül, sebességkorláttal); `docs/operations/email.md`, `secrets-inventory.md`, `ft:preflight` (`mail-resend-webhook-secret`).
- **Nem része:** számlakézbesítés; a meglévő rendszerlevelek átállítása.
- **Elfogadás:** (1) hibás aláírás, hiányzó fejléc és időablakon kívüli időbélyeg 4xx, esemény nélkül; (2) ugyanaz az esemény kétszer egyszer hat; (3) minden ismert eseménytípus a megfelelő állapotra képeződik, ismeretlen típus naplózva és figyelmen kívül hagyva; (4) nem Resend levelezőnél a küldés „állapotkövetés nélkül” jelzéssel tér vissza; (5) a webhook-titok nem jelenik meg a naplóban és a preflight kimenetében; (6) a meglévő levélküldés tesztjei változatlanul zöldek; (7) **nincs kipróbálva** valódi Resend-fiókkal: a jelentés ezt kimondja, és leírja a kézi próbát.

### OI15 – Számla e-mail-kézbesítése: küldés, napló, állapot, újraküldés

- **Cél:** a kiállított számla PDF-je e-mailben kiküldhető, a kézbesítés követhető és megismételhető (design 8.4).
- **Érintett:** `modules/Invoicing`: `invoicing_deliveries`, `invoicing_delivery_events` tábla; `SendInvoiceEmail` szolgáltatás és sorfeladat (a `mail` soron, idempotencia-kulccsal); levélsablon (hu, en; rögzített tartalom + a bérlő rövid, csak szöveges üzenete); küldő és újraküldő végpont (`invoicing.invoices.send`); a `MailDeliveryStatusChanged` figyelője; bérlői tiltólista; a számla oldalán kézbesítési előzmény; letöltés-audit (`invoicing.invoice.pdf_downloaded`); megőrzési szabály a naplóra (`modules/Core/config/retention.php`, TD28); flag `invoicing.delivery-email`.
- **Nem része:** hivatkozásos kézbesítés; automatikus küldés kiállításkor; saját domain.
- **Elfogadás:** (1) piszkozat, `uncertain` számla és PDF nélküli számla nem küldhető (422); (2) legfeljebb 3 címzett, érvénytelen cím 422; (3) a bérlő üzenetében a HTML és a hivatkozás szövegként megy ki vagy elutasítva (teszt); (4) a csatolmány bájtra azonos a tárolt PDF-fel; 10 MB fölött 422; (5) az állapotgép minden átmenetére teszt, a visszapattant cím tiltólistára kerül, az újraküldés a cím javításáig 422; (6) az újraküldés új sort hoz létre, a korábbi megmarad; sebességkorlát számlánként és bérlőnként; (7) az audit nem tartalmaz e-mail-címet; a cím titkosítva tárolódik; (8) A bérlő nem látja B bérlő kézbesítéseit; a Pénztáros és a Könyvelő nem küldhet (403); (9) a külső szolgáltató (Billingo) PDF-je ugyanígy küldhető (teszt hamis adapterrel); (10) a havi levélkeret a TD25 szerint viselkedik.

### OI16 – Külföldi pénznem, árfolyam és forintos ÁFA

- **Cél:** külföldi pénznemű magyar számla a 172. § szerinti forintos ÁFÁval (design 6.5).
- **Érintett:** árfolyamforrás az SZ10 szerint; a bérlő árfolyamszabály-beállítása (MNB vagy EKB a bejelentés nyilatkozatával és dátumával, vagy kézi megadás forrásmegnevezéssel); a bizonylat `exchange_rate`, `exchange_rate_source`, `exchange_rate_date`, `tax_total_tax_currency` mezőinek töltése; forintos ÁFA kulcsonként; a magyar sablon árfolyam-blokkja; az XML `currencyCode`, `exchangeRate` és forintos összegei; az M14 mérés; flag `invoicing-hu.foreign-currency`.
- **Nem része:** külföldi vevő, közösségi és export ügylet (a hatókör bővítése külön szelet).
- **Elfogadás:** (1) a bérlő nyilatkozata nélkül az MNB- és az EKB-árfolyam nem választható; (2) hiányzó árfolyamnál a kiállítás elutasítva (nincs csendes alapérték); (3) az árfolyam, a forrása és a napja a bizonylaton, a PDF-en és az XML-ben egyezik; (4) a módosító és a sztornó az eredeti árfolyamát használja; (5) a forintos ÁFA kerekítésének aranyfájl-esetei a TD18 szerinti szabállyal; (6) az M14 mérés eredménye a dokumentumban, vagy okkal jelezve, hogy nem volt elvégezhető.

### OI17 – `invoicing-us` országprofil

- **Cél:** az első „csak bizonylat” profil (design 8.2).
- **Érintett:** új `modules/InvoicingUs/` (`provides: ["invoice-country-profile"]`, flag `invoicing-us.profile`, tábla nincs); `UnitedStatesInvoiceProfile` (`assurance() = DocumentOnly`, `reporter() = null`, pénznem `USD`, nyelv `en`); `validate()` a TD23 szerint megerősített mezőlistával; angol sablon; a tétel adómértéke a bérlőtől, szabad megnevezéssel, mértékenkénti összesítéssel; a közlés szövegei; a profil örökli a szerződéses tesztkészletet.
- **Nem része:** forgalmi adó számítása joghatóság szerint; adóhatósági kapcsolat; más ország.
- **Elfogadás:** (1) a kiállítás nem hoz létre adatszolgáltatási sort, és a felület nem mutat beküldési állapotot; (2) a PDF szövegkivonatában nem szerepel „VAT”, „ÁFA”, „NAV” és adóhatósági beküldésre utaló kifejezés; (3) a közlés a beállításnál, az aktiválásnál és a súgóban megjelenik; (4) a modul nem hivatkozik más országmodul és az `invoicing-own` névterére (phpat); (5) amerikai bérlő a flag nélkül nem aktiválhat; (6) vegyes adómértékű mintaszámla összegei a D27 számításával egyeznek.

### OI18 – Határidő-figyelő, értesítések, kiállítás-tiltás

- **Cél:** a beküldés elakadása ne maradjon észrevétlen, és a jogszabályi határidők előtt a bérlő tudja, mit kell tennie (design 7.8).
- **Érintett:** ütemezett `ft:invoicing-hu:deadlines` (a `ReceiptDeadlineMonitor` mintájára, ismétlés nélküli riasztásokkal); értesítések (felület és e-mail a Tulajdonosnak és a Vezetőnek); a 24, 40 órás és a 3 munkanapos küszöb; kiállítás-tiltás a TD13 szerint (`issuance_blocked_at`, a preflight része), sztornó és módosító kivételével; feloldás a sorok rendeződésekor; a küszöbök konfigurációja fail-closed ellenőrzéssel.
- **Nem része:** a NAV felé tett bejelentés (az a bérlő dolga a NAV felületén; a rendszer csak figyelmeztet és útmutatót ad).
- **Elfogadás:** (1) minden küszöbre időutaztatott teszt; ugyanarra a sorra egy küszöb egyszer riaszt; (2) NAV-oldali kimaradás alatt nincs tiltás, és a határidő a kimaradás végétől számít; (3) a tiltás alatt a normál számla 422, a sztornó és a módosító kiállítható; (4) a feloldás automatikus és auditált; (5) érvénytelen küszöbérték esetén a parancs hibával áll meg és az `ft:preflight` FAIL-t ad; (6) az értesítés nem tartalmaz vevőadatot.

### OI19 – Megfigyelhetőség, preflight, platform admin nézet, runbook, go-live pontok

- **Cél:** a funkció üzemeltethető legyen (design 10.).
- **Érintett:** strukturált naplóesemények és mérőszámok; `ft:preflight` új ellenőrzései; platform admin nézet (függő, elutasított, felfüggesztett sorok bérlőnként, a megszakító állapota, visszapattanási arány); `docs/operations/` új runbook (NAV-kimaradás, felfüggesztett bérlő, 48 órás bejelentés, technikai érvénytelenítés kézi útja, kulcs-kompromittálódás, visszapattanások, sorszám-ellenőrzés hibája, a NAV-specifikáció változásának követése); `go-live-checklist.md` új pontjai (TD31); `secrets-inventory.md`.
- **Nem része:** külső megfigyelő szolgáltatás bekötése.
- **Elfogadás:** (1) minden preflight-ellenőrzésre OK, WARN és FAIL teszt; (2) az admin nézet csak platform adminnak érhető el (más 404), és nem mutat vevőadatot; (3) a runbook minden lépése parancsra vagy felületre hivatkozik; ami nincs kipróbálva, jelölve; (4) a naplóesemények nem tartalmaznak titkot és személyes adatot (teszt a redakcióra).

### OI20 – Egyidejűségi és terheléses mérés, kötegelés, az éles próba előkészítése

- **Cél:** mért teljesítmény és a belső éles próba feltételeinek ellenőrzése (design 12., 14.).
- **Érintett:** terheléses mérés a `loadtest/` eszközeivel (egyidejű kiállítás több bérlőn és egy bérlőn belül; PDF; a NAV-sor áteresztése a hamis NAV-val és a limiterrel); ha a mérés indokolja, kötegelt `manageInvoice` (≤ 100 számla kérésenként, paraméterezve, emberi beavatkozás nélkül); az eredmények a `docs/` alatt; az éles próba ellenőrzőlistájának kitöltése (mi teljesült, mi nyitott).
- **Nem része:** az éles kapcsoló bekapcsolása (TD31: a Tulajdonos jóváhagyása kell).
- **Elfogadás:** (1) a mérés számai és a lefuttatott parancsok a dokumentumban; a design 12. pontjának céljaihoz viszonyítva; (2) a mérés után a `ft:invoicing-own:verify` minden mérő-bérlőre hibátlan; (3) kötegelésnél: egy tétel hibája nem akasztja meg a köteg többi tételét, és a tételenkénti eredmény a megfelelő bizonylathoz kerül (teszt); (4) a nyitott tulajdonosi, jogi és könyvelői pontok listája naprakész az [`owner-decisions.md`](owner-decisions.md)-ben.

## Ami szándékosan nincs a szeletek között

- A 6.2 pont elutasított ágai (közösségi és export ügylet, fordított adózás, előleg- és végszámla, gyűjtőszámla, pénzforgalmi elszámolás, több számlatömb): a pilot bérlők igénye és a könyvelői megerősítés után, egyenként, külön tervvel.
- Hivatkozásos kézbesítés, automatikus küldés, saját feladó-domain (TD26, TD33).
- Technikai érvénytelenítés gépi úton (TD17).
- A platform saját számláinak kiállítása a saját számlázóval (TD32, SZ12).
- A két NAV-kliens összevonása (SZ9).
- További országmodulok (TD4).
