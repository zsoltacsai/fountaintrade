# ReceiptData modul – részletek

A modul `AGENTS.md`-jéből kiszervezett leírás (lásd [`docs/module-docs.md`](../../module-docs.md)). A rövid, kötelező rész: [`modules/ReceiptData/AGENTS.md`](../../../modules/ReceiptData/AGENTS.md); a napló: [`handoff-log.md`](handoff-log.md).

## Nettó / ÁFA / bruttó bontás (napi előnézet)

- A `BuildReceiptDataPreview` kategóriánként (NAV-kategória × ÁFA-azonosító × a megfeleltetés érvényessége) külön összegzi az eladások (`sale_*`), a módosító bizonylatok (`modifying_*`, visszáru és sztornó, negatív előjellel) és az összes (`total_*`) nettó / ÁFA / bruttó értékét (`*_net_minor`, `*_vat_minor`, `*_gross_minor`), valamint a nap összesített `totalNetMinor` / `totalVatMinor` / `totalGrossMinor` értékét. Minden összeg minor unit (HUF-nál egész forint), egész szám (`VatAmounts`), lebegőpontos érték nincs.
- A bucketet a forrás dönti el (eladás vagy visszáru), nem az összeg előjele.
- A hiányzó NAV-megfeleltetésű kategória is megjelenik az összegeivel (a kategórianév üres), és a `nav_vat_category_mapping` blokkoló jelzi; kivétel nincs.
- Ellenőrzés (`amount_inconsistency` blokkoló): egy tételnél `net + vat ≠ gross`, vagy egy bizonylat tételeinek összege eltér a bizonylat tárolt nettó / ÁFA / bruttó végösszegétől.
- Az összegek szerveroldalon, `Money::format`-tal, az aktív nyelven formázottak (`*_formatted`).

## Döntések

### Kerekítési szabály (2026-12-05)

Az előnézet semmit nem kerekít és nem számol újra. A kategória-összeg a POS által a bizonylatra kiírt, tételenként már kerekített (`VatCalculator::fromNet`, fél felfelé, 0 tizedes) értékek egész számú összege.

- Indok: a vevő kezében lévő nyugta az irányadó bizonylat, a NAV-nak ugyanazt a számot kell látnia. A kategória-nettóból utólag újraszámolt ÁFA eltérhet a kiállított nyugtáktól: 3 × 101 Ft 27%-on tételenként 27, összesen 81; a 303 Ft-ból újraszámolva 82.
- Mivel tételenként `gross = net + vat`, a bruttó tétel, bizonylat, kategória és nap szinten pontosan egyezik.
- Részvisszárunál a POS az utolsó darabnál a maradékot adja, ezért a darabokban visszavett tétel kategória-összege minden komponensben pontosan kinullázódik (teszt: `ReceiptDataVatBreakdownTest`).
- A döntés a „kiállított bizonylat adata a mérvadó, utólagos módosítás csak módosító bizonylattal” elvet követi. A NAV elvárt kerekítési módját a nyilvános specifikációval 2026-12-05-én ellenőriztük: a nyugta-adatszolgáltatás csak kategóriánkénti bruttót kér, kerekítési szabályt nem ír elő, ezért a döntés ellentmondásba nem ütközik (részletek: „NAV kerekítési szabály – igazolás”).

### Szerződésváltozás (`ReceiptDataPreview`, 2026-12-05)

Modulon belüli, additív: új `totalNetMinor`, `totalVatMinor` mező; a `vatCategories` sorai új `sale_*`, `modifying_*`, `total_*` `_net_minor` / `_vat_minor` kulcsokat kaptak (a meglévők változatlanok); új blokkoló: `amount_inconsistency`. Más modul nem használja.

## NAV kerekítési szabály – igazolás

Állapot: 2026-12-05. A vizsgálat csak nyilvános forrásokból készült; NAV-API hívás nem történt.

### Ellenőrzött források

- NAV Nyugta-adatszolgáltatás interfészleírás **v1.3** (2026-08-31; a tárban v1.0, v1.2 és v1.3 van, ez a legfrissebb): [`NAV_Nyugta_adatszolgaltatas_IF_specifikacio_v1.3.pdf`](https://github.com/nav-gov-hu/eRECEIPT/blob/master/docs/specification/NAV_Nyugta_adatszolgaltatas_IF_specifikacio_v1.3.pdf) (nav-gov-hu/eRECEIPT), a `/receipt/create`, `/receipt/modify`, `/receipt/detail` és a hibakódok.
- A sémák: [`receipt-if-schema-v1.1.1.xsd`](https://github.com/nav-gov-hu/eRECEIPT/blob/master/xsd/1.1/receipt_datareport/receipt-if-schema-v1.1.1.xsd) és `v1.1.xsd` (`http://schemas.nav.gov.hu/NTCA/1.0/receipt`). Hogy a v1.3 leírás melyik sémaverzióra hivatkozik, a leírás nem mondja ki; a `FixedDecimal112Type`, `FixedDecimal212Type`, `PositiveFixedDecimal112Type` és `ForintValueType` a leírás facet-tábláival egyezik.
- NAV, [Nyugtaadat-szolgáltatás – kérdések és válaszok](https://nav.gov.hu/ado/enyugta/kerdesek-es-valaszok/nyugtaadat-szolgaltatas) (hivatalos GYIK, 1. és 2. oldal).
- A tár `README.md`-je és a #74, #89 vita (letöltött oldalszöveg): kerekítésről nem szól.
- Másodlagos, **nem hivatalos** (csak tájékoztatásul): hvg.hu, 2008-02-27 (az 1 és 2 forintos érmék kivonása utáni 5 forintos készpénz-kerekítés); Billzone.eu wiki.

A `nem igazolt` jelölés azt jelenti: a fenti forrásokban nincs rá állítás, és más forrásból sem lett igazolva.

### Eredmény a kérdésenként

| Kérdés | Igazolt állítás | Forrás |
|---|---|---|
| (a) ÁFA-összesítő sorok | **Nincs `vatRateSummary`-szerű nettó / ÁFA összesítő.** A beküldött `vatCategoryItems/vatCategory` sora csak `vat` (kategórianév), `saleDocument` és `modifyingDocument` mezőt tartalmaz; mindkét összeg **bruttó** (a séma szerint: „bruttó összeérték adott ÁFA csoporthoz”). Nettó és ÁFA-összeg sem a kérésben, sem a `/receipt/detail` válaszban nincs. | Leírás 2.1.3.1 (7. pont), 2.1.4.2; XSD `ReceiptVatCategoryRowType` |
| (a) összesítés módja | A nap nyugtáinak adót is tartalmazó ellenértékét (bruttó összeg) az alkalmazott adómérték szerint **összesíteni** kell; az értékesítési és a módosító / érvénytelenítő nyugtákat külön, összeg és darabszám szerint; a módosítót a végösszege **előjele szerint**, az adott adómértékhez számítva. A `total` az összes ÁFA-kategória bruttó összegének „szummája”. | NAV GYIK; leírás 2.1.3.1 (7–8. pont) |
| (a) tételenkénti vagy összesítőből számolt | **Nem igazolt**, hogy a NAV mit vár tételenkénti kerekítésről: ilyen szabály nincs, mert a tételszintű összeg, nettó és ÁFA nem része az adatszolgáltatásnak. | (hiány) |
| (b) tűrés a `nettó + ÁFA = bruttó` összefüggésre | **Nem alkalmazható és nem igazolt:** nettó és ÁFA mező nincs, így tűrést sem ad meg a dokumentáció. A sémában nincs `xs:assert`; a leírásban nincs a `total` és a kategóriák összege közti tűrés, és az sem, hogy a NAV ezt ellenőrzi-e (az általános `EPGP9001` „tartalmi összefüggések” hiba mögötti szabályok nincsenek felsorolva). | XSD (0 `xs:assert`); leírás 3.2 |
| (c) HUF kerekítés, 5 forintos készpénz-kerekítés | **Nem igazolt.** A leírás, a séma, a GYIK és a tár vitái nem tartalmazzák a „kerek” szótövet sem. Az összegmezők formátuma pénznemtől függetlenül legfeljebb kétjegyű fix tizedes; az átszámított forintérték (`totalAmountInForint`) 0 tizedesjegyű. A készpénz-kerekítés ÁFA-alapra gyakorolt hatása csak másodlagos forrásban (hvg.hu 2008; Billzone) szerepel („a kerekítési különbözet nem ÁFA-alap”), hatályos jogszabályi szöveggel nem lett igazolva. | XSD `FixedDecimal112Type`, `ForintValueType`; másodlagos források |
| (d) számformátum | `saleDocument`: `PositiveFixedDecimal112Type`, tehát **≥ 0**, legfeljebb 2 tizedes, ±999 999 999,99; `modifyingDocument`: `FixedDecimal112Type`, előjeles, legfeljebb 2 tizedes, ±999 999 999,99; `total`: `FixedDecimal212Type`, előjeles, legfeljebb 2 tizedes, ±9 999 999 999 999 999 999,99; `exchangeRate`: 1–1000, legfeljebb 4 tizedes (forintnál `nil` vagy `1`); darabszámok: 0–9 999 999, a két darabszám közül legalább az egyik nem 0. A leírás példái egész számot (`1000`) és `0.00` / `120000.00` alakot is használnak, tizedespont a tagoló. Egy ÁFA-kategória egyszer szerepelhet (`EPGP0020`). | Leírás 2.1.3.1 és 5.2, 5.5 példák; XSD |

### Összevetés a megvalósítással

- **ReceiptData (`BuildReceiptDataPreview`, `VatAmounts`)**: a kategória bruttója a POS által a bizonylatra kiírt tételenkénti bruttó egész számú összege, újrakerekítés nélkül. Ez a NAV GYIK „bruttó összeg adómérték szerinti összesítése” és a `total` = kategóriák összege követelményét **kielégíti**; a `totalGrossMinor` definíció szerint a kategóriák (eladás + módosító) összege. A módosító bizonylat előjeles összege a `modifyingDocument`-be kerül (a visszárut az előnézet negatív előjellel veszi), az eladás a `saleDocument`-be, a forrás szerint; a GYIK „végösszeg előjele szerint” szövegével ez egyezik (az előnézet jelenleg csak a `ReturnDirectory` visszáruit kezeli módosító bizonylatként, ezek mind csökkentők; növelő módosító bizonylat nincs, így az előjel-szabály eltérő esetet nem hoz).
- **A nettó és az ÁFA az előnézeten belső ellenőrző adat**, a NAV-nak nem kerül beküldésre; a #82 kerekítési döntése (nincs újraszámolás a kategória-nettóból) ezért a NAV felé **nem hordoz kerekítési kockázatot**, és a NAV-tól eltérő eredményt sem okozhat. Az `amount_inconsistency` blokkoló szigorúbb, mint bármely NAV-elvárás (pontos egyezés, tűrés nélkül); ez szándékos belső védelem.
- **POS (`Checkout`, `ProcessReturn`, `VatCalculatorService::fromNet`)**: tételenként a nettóból számolt ÁFA, fél felfelé, 0 tizedesre (`BigRational`, pontos osztás, majd `toScale(0, HalfUp)`); `gross = net + vat`. A POS az eladás bizonylatára 5 forintos készpénz-kerekítést nem alkalmaz (a kódban `Cash5` az eladási és visszáru útvonalon nincs használva), így a beküldendő bruttó a bizonylat bruttó végösszege. Hogy a törvény szerinti ÁFA-kerekítés tételenként, bizonylatonként vagy összesítve történik-e, az Áfa tv. szövegéből **nem lett igazolva** (a szöveg nem lett lekérve); ez a POS-ÁFA helyességét érinti, a NAV adatszolgáltatást nem.
- **`VatCalculatorService::summarize` (`Aggregate` stratégia)** a ReceiptData-ban nincs használatban; a NAV semmilyen követelménye nem indokolja.

### Következtetés

**Egyezik, eltérés nem található.** A NAV nyugta-adatszolgáltatás kategóriánként csak bruttó összeget vár, az összeg a kiállított bizonylatok összesítése, kerekítési vagy egyezési szabályt (tűrést) a nyilvános dokumentáció nem ad. A #82 megvalósítása ezt teljesíti; kódmódosításra nincs spec-igazolt ok, ezért kód nem változott.

**Nem igazolt (nyitva):**

- az 5 forintos készpénz-kerekítés kezelése az adatszolgáltatásban (bruttó = a bizonylat tárgyi értéke vagy a ténylegesen fizetett, kerekített összeg), és hogy a NAV ezt akár a tesztben, akár élesben ellenőrzi-e;
- hogy a NAV a `total` és a kategóriák összegét, valamint a darabszámokat a feldolgozásnál ellenőrzi-e, és mekkora tűréssel (a sandboxban kell kipróbálni, jelen munkában NAV-hívás nem történt);
- az Áfa tv. ÁFA-kerekítési szabálya (tételenkénti, bizonylatonkénti vagy összesített számítás);
- hogy a v1.3 leírás a `v1.1.1` sémát használja-e (a v1.2 leírás a v1.1 sémára hivatkozik).

### A beküldő építésekor figyelembe veendő (a leírásból igazolt kötések)

- Az összeget a minor unit egész számából kell képezni (HUF-nál `N` vagy `N.00`), lebegőpontos érték nélkül; a `saleDocument` nem lehet negatív, tehát egy kategória eladás-összege negatív esetén blokkolni kell, nem előjelet cserélni.
- Egy NAV-kategória egyszer szerepelhet (`EPGP0020`): a belső kategóriasorok kulcsa (ÁFA-azonosító × NAV-kategória × megfeleltetés érvényessége) finomabb, ezért a beküldés előtt a NAV-kategórianév szerint össze kell vonni az azonos nevű sorokat (az előnézeten a belső bontás marad).
- Egy adatszolgáltatás egy pénznemre, egy tárgynapra és egy sorszámtartományra (nyugtatömbre) szól; a napi összesítés ezért sorszámtartományonként külön kerül beküldésre (a `receipt_serial_mapping` blokkoló ezt takarja).


## Üzleti keret: nem e-pénztárgép (2026-12-07, tulajdonosi döntés)

A Vendolum **nem e-pénztárgép**: nincs NAV-engedélyeztetés (felhőalapú e-pénztárgép: 1 000 000 Ft igazgatási díj, ügyintézés kb. 30 nap + típusvizsgálat; 8/2025. (III. 31.) NGM rendelet). A modell az **egyszerű számítógépes nyugtázás + nyugtaadat-szolgáltatás** (eNyugta M2M, ez a modul). Az e-pénztárgép újragondolása az **500 előfizetőnél** esedékes. **Nyitott:** jogi/könyvelői megerősítés, hogy a számítógépes nyugta + adatszolgáltatás modell engedély nélkül jogszerű-e a Vendolumra (a forgalmazói tájékoztató erről nem szól); ez az éles bekapcsolás előfeltétele, lásd [`production-checklist.md`](production-checklist.md).

## Készpénz-kerekítés (2026-12-07, tulajdonosi döntés)

Magyarországon a fizikai fizetőeszközzel (készpénz) fizetett összeget 5 és 0 forintra kerekítik: az utolsó számjegy 0, 1, 2 → 0; 3, 4 → 5; 5, 6, 7 → 5; 8, 9 → 10. Bankkártyás fizetés és utalás nem kerekített. **Ez a korábbi döntést („a bizonylat bruttó tárgyi értéke”, lásd a „Döntések a nyitott pontokra” 1. pontját) felülírja:** a napi összesítő a *ténylegesen fizetett* bruttót viszi.

### Mi történik a ReceiptData oldalon

- **A kerekítés forrása a POS (K9 óta).** Az eladás kerekítése a `SaleData::roundingTotal` (fizetett − bruttó, előjeles), a módosító bizonylaté a `SaleReturnData::roundingTotal` negáltja, amelyet a POS a visszatérítés módja (`refundMethod`) szerint rögzített. Készpénznél a POS az 5 forintos szabályt alkalmazza (legfeljebb ±2 Ft), minden más fizetési módnál 0. Egy készpénzes eladás készpénzes visszatérítése pontosan nullázódik, a bankkártyás visszatérítés viszont megtartja a kerekítési különbözetet (a vevő készpénzt fizetett, kártyára kapta vissza). A korábbi, a fizetési módból és a bruttóból származtató `CashRounding` osztály megszűnt, a szabály egyetlen helye a POS.
- A nettó / ÁFA / bruttó bontás **változatlan** (a kerekítési különbözet nem ÁFA-alap, `net + vat = gross` marad; `amount_inconsistency` nem érinti). Az előnézet sorai új, additív kulcsokat kaptak: `sale_rounding_minor`, `modifying_rounding_minor`, `total_rounding_minor`, `sale_settled_minor`, `modifying_settled_minor`, `total_settled_minor`, a `ReceiptDataPreview` pedig `totalRoundingMinor`, `totalSettledMinor` mezőt. A beküldés (`BuildReceiptDataReport`) a `*_settled_minor` értékeket összegzi; a `total` ellenőrzése a `totalSettledMinor`-ral történik (tűrés 0).
- **Elosztás kategóriák közt:** a NAV kategóriánként kér összeget, a kerekítési különbözet viszont bizonylatonként keletkezik. A bizonylat különbözete a bizonylat legnagyobb bruttójú (egyenlő esetén magasabb adókulcsú, majd kulcs szerint első) kategóriájába kerül. Ez **belső megállapodás**, a NAV nem írja elő; hogy a különbözet melyik ÁFA-csoporthoz tartozik, könyvelői kérdés (lásd `production-checklist.md`).
- Tesztek: `ReceiptSubmissionTest` (készpénzes és kártyás eladás, több kategóriás elosztás, készpénzes és kártyás visszatérítés a POS-on át, a jelentés a POS rögzített kerekítését követi); a rögzítés szabályait a POS `CashRoundingTest` fedi.

### POS-szerződés (megépítve: K1 és K9)

A kerekítés *forrása* a POS: a kasszának ténylegesen is a kerekített összeget kell kérnie és visszaadnia. Jelenleg a `Checkout` a bruttó végösszeget kéri (`paid_total` = átvett készpénz, `change_total` = átvett − bruttó), kerekítés nincs, ezért **élesítés előtt a POS-nak a következőt kell megvalósítania** (Architekt/POS ág, a ReceiptData nem nyúl a POS-hoz):

1. Készpénzes fizetésnél a fizetendő összeg `CashRounding::payable(gross)` (5 forintos szabály, a fenti táblázat), a visszajáró és a készpénzes `paid_total` ehhez igazodik; kártyánál nincs kerekítés.
2. A bizonylaton (nyugta és visszáru) külön sor a kerekítési különbözet, az eladásnál és a módosító bizonylatnál is; a bizonylat tárolt `gross_total` a ÁFA-s érték marad (tétel-összeg), a fizetett összeg új mező.
3. A `SaleData` és `SaleReturnData` (`modules/Pos/src/Contracts`) új, nem negatívra szűkített `int $roundingTotal` mezőt kap (fizetett − bruttó, előjeles; a módosító bizonylatnál a visszatérített összeg előjelével), a kassza zárása (`DailyClosingData`) a készpénzt a kerekített összegekből számolja.
4. A POS ezt a mezőt kiadja (K1), a ReceiptData a K9-ben átállt rá (`BuildReceiptDataPreview`, egyetlen hely).

**Sorszám (K9).** A `ReceiptSerialRange` az offline eszközsorozatot (`FT-D01-000017`, a kezdő sorszám a nap legkisebb száma) egyetlen sorozatként befogadja. Egy napon belül **egy** sorozat jelenthető: ha az online `FT-000001` és az eszközsorozat, vagy két eszköz sorozata keveredik, a `receipt_serial_mapping` blokkoló marad (nyitott: a több sorszámtartományos napi beküldés).

A POS kerekítését az élesben igazolni kell: **az éles beküldés fail-closed:** a `BuildReceiptDataReport` éles környezetben `pos_cash_rounding_missing` blokkolóval megáll, amíg a `RECEIPT_DATA_POS_CASH_ROUNDING_READY` (alapból `false`, üzemeltetői, `config/receipt-data.php`) nincs `true`-ra állítva, amit csak a POS-kerekítés megvalósítása és élesben igazolása után szabad; a sandbox nem érintett. A flag-bekapcsolás előtt az `ft:receipt-data:production-readiness <tenant>` mutatja meg (NAV-hívás nélkül) a POS-kerekítés, az éles hitelesítő és a beküldési flag állapotát. Az élesítési ellenőrzőlista kötelező pontja. A sandbox ezt nem tudja ellenőrizni (a NAV mindkét összeget elfogadná).

## ÁFA-megfeleltetés helyreállítása (K2, 2026-12-14)

- A mentés a **másik NAV-kezdőnapú, átfedő** sort (azonos bérlő, ÁFA-azonosító és Core-kulcs-kezdet) lecseréli, tranzakcióban és zárolva; a külön érvényességű (nem átfedő) sorok megmaradnak. A `findForRate` ezért egy érvényes napra nem ad `null`-t egy elírás javítása után.
- A százalékos nevű NAV-kategória („5%”, „27 %”) csak olyan kulcshoz menthető, amelynek mértéke egyezik; a nem százalékos nevek („AAM”, „TAM”, …) továbbra is kézi választással mentődnek, a rendszer nem következtet százalékból.
- Törlés: `DELETE /app/receipt-data/settings/vat-mappings/{mapping}` (`receipt-data.settings.vat-mappings.delete`, `nav-sandbox` limiter, bérlőre szűrt, `invoicing.invoices.manage`); a beállítások oldalon soronként „Törlés” gomb. Törlés után a nap `nav_vat_category_mapping` blokkolót kap, amíg a megfeleltetés újra fel nem vétele megtörténik.
- Audit: `receipt_data.vat_mapping.saved` (az előző és a lecserélt sorok értékeivel) és `receipt_data.vat_mapping.deleted`.

## Éles környezet előkészítése (2026-12-07)

**Az éles végpont alapból tiltott; a bekapcsolás külön tulajdonosi döntés. Éles NAV-hívás ebben a munkában nem történt, és a tesztkörnyezetre sem készült új hívás (a tesztek `Http::fake`-kel futnak).**

- **Hostok** (NAV specifikáció v1.2, 4. fejezet és 2.1.3): éles `https://receipt-if.enyugta.nav.gov.hu/v1/…`, felhasználókezelő `https://uam.nav.gov.hu`; teszt `https://bv-receipt-if.enyugta.nav.gov.hu/v1/…`, felhasználókezelő `https://uam-test.nav.gov.hu`. A `NavReceiptEndpoint::ALLOWED_HOSTS` a két hostot tartalmazza; a környezet a host szerint ellenőrzött: a sandbox környezet csak a sandbox hostot, az éles csak az éles hostot fogadja (port, felhasználó, query nélkül, https).
- **Kapcsolók (mindkettő kell, alapból mindkettő ki):** (1) `RECEIPT_DATA_PRODUCTION_ENABLED` környezeti változó (`config('receipt-data.production_enabled')`, üzemeltetői, telepítésenként); (2) `receipt-data.enyugta-production` feature flag (bérlőnként, `ft:flag:enable`). `NavReceiptEndpoint::url(…, Production)` kapcsoló nélkül `NavEndpointNotAllowed`-et dob, kérés nélkül; a `NavReceiptEndpoint::productionAllowed()` mindkettőt ellenőrzi. Az éles host a konfigurációból (`production_base_url`) jön, de csak az éles hostra mutathat. Teszt: `NavReceiptEndpointTest`.
- **Környezet a beküldésen:** új bővítő oszlop, `receipt_data_submissions.environment` (`sandbox` / `production`, alapérték `sandbox`). A környezetet `NavReceiptEndpoint::environment()` adja, és csak akkor `production`, ha **mindkét** kapcsoló be van (`productionAllowed()`): a flag önmagában (az üzemeltetői kapcsoló nélkül, rossz sorrendű bekapcsolás) **nem** hoz létre beragadó `production` sort, a beküldés `sandbox` marad, és a `ft:receipt-data:production-readiness` figyelmeztet. Egy `production` sor `ReceiptSubmissionRunner`-ben csak akkor fut, ha az éles végpont engedett; ha a kapcsoló ki van, a sor érintetlenül `queued` marad, kérés nincs (és a `process-due` parancs sem adja fel újra).
- **Egy nap egy sor** (egyedi `(tenant_id, applicable_date)`, ezt az index-dobás miatt ebben a kiadásban nem bővítjük): egy sandbox-próba sorát az ugyanarra a napra kiadott **éles** beküldés felülírja (sorszám, azonosító, állapot nullázva, mert a sandbox-kísérlet nem számít beküldésnek); fordítva tilos: meglévő éles sor után sandbox-beküldés `production_submission_exists` blokkolót kap. A `(tenant_id, environment, applicable_date)` egyediség a következő contract-kiadásra marad.
- **Hitelesítők külön:** a sandbox hitelesítő továbbra is az Invoicing NAV technikai felhasználó tára. Az éles technikai felhasználó (uam.nav.gov.hu) külön, titkosított `receipt_data_production_credentials` táblába kerül (`ReceiptProductionCredential`, `encrypted:array`, bérlőnként egy sor), a `ReceiptDataCredentials::for(Production)` olvassa; **a sandbox hitelesítő éles kérésben soha nem használatos** (hiányzó éles hitelesítő: `credentials_missing`, kérés nélkül). Mentés: `docker compose exec app php artisan ft:receipt-data:production-credentials <tenant-id>` (kérdésekre, argumentumban titok nem megy; nem interaktív futás elutasított); a mentés auditált (`receipt_data.production_credentials.saved`, csak a mezőnevekkel). Nincs felület az éles hitelesítőhöz (szándékosan: a titok ne a böngészőn át menjen), a sandbox próba felülete (`settings`) változatlanul sandbox.
- **A referenciaadat-lekérés és a szoftverregisztráció a felületen csak a sandboxot éri** (`NavReceiptReferenceData`, változatlan). A szoftver éles regisztrációja és az éles ÁFA-kategóriák egyeztetése az ellenőrzőlista kézi/külön lépése (`production-checklist.md`).
- **A `/receipt/modify` és `/receipt/invalidate` továbbra sincs megvalósítva** (éles módosításhoz külön munka).

## Beküldési határidő figyelése (2026-12-07)

A NAV szabálya: kibocsátás után 3 naptári napon belül, napi összesítve. A határidő a tárgynap + 3 naptári nap (budapesti idő; a tárgynap május 1., a határidő május 4.).

- Parancs: `ft:receipt-data:check-deadlines`, naponta 08:00-kor (Europe/Budapest) ütemezve, csak az éles végponttal engedélyezett bérlőre (kapcsoló és flag) fut (`ReceiptDeadlineMonitor`).
- Mit figyel: a mai napot megelőző napokat a tárgynap + 3 napos határidő szerint, legfeljebb `receipt-data.deadline.lookback_days` (14) napra visszamenőleg, és legkorábban az éles hitelesítők első mentésének napjától (`receipt_data_production_credentials.created_at`), hogy az élesítés előtti napokra ne érkezzen riasztás. Csak olyan napra riaszt, amelyen van POS-eladás vagy visszáru, és amelyre **nincs éles `submitted` sor** (a sandbox-elfogadás nem számít; a sorban lévő, elutasított, sikertelen, ütközéses vagy még nem is sorba állított nap egyaránt „nem befogadott”).
- Szintek: `due_soon`, ha a határidőig legfeljebb `receipt-data.deadline.warn_when_days_left` (1) nap van (a határidő előtti nap és a határidő napja); `overdue`, ha a határidő lejárt. Szintenként és naponként egyszer (egyedi `receipt_data_deadline_alerts` sor), tehát egy nap legfeljebb két riasztást kap.
- Riasztás: a bérlő tulajdonosainak adatbázis-értesítés (`ReceiptDeadlineNotification`, `NotificationCenter`; az `url` a beállítási oldalra mutat), audit (`receipt_data.deadline.due_soon|overdue`) és `warning` naplóbejegyzés (`receipt_data.deadline_at_risk`, a platformüzemeltetőnek a naplóból). Az értesítés hibája naplózott, nem szakítja meg a futást. A szöveg a címzett (tulajdonos) nyelvén készül (`User::preferredLocale()`); ha a címzettnek nincs nyelve, a bérlő nyelve (`LocaleResolver::forTenant`, a bérlő beállítása, majd az országa) a tartalék, és ezt `info` bejegyzés jelzi (`receipt_data.deadline_notice_locale_fallback`).
- Bérlőnkénti hibaelkülönítés: egy bérlő hibája (`receipt_data.deadline_check_failed` napló, `receipt_data.deadline.check_failed` audit, csak az osztálynévvel) nem állítja meg a többi bérlő ellenőrzését; a parancs a végén `FAILURE` kóddal tér vissza, ha legalább egy bérlőnél hiba volt.
- A mechanizmus a már meglévő Billing-minta (értesítés + `…_notice_logs` egyediség) és az Import audit mintáját követi; új platform-admin felület nem készült.
- Tesztek: `ReceiptSubmissionTest::test_an_unaccepted_day_near_the_three_day_deadline_alerts_the_owner_once_per_level`, `…_accepted_production_day…`, `…_while_production_is_disabled…`.

## Beküldés a NAV sandboxba (2026-12-06)

Feature flag: `receipt-data.enyugta-submission` (bérlőnként, alapból ki; a `receipt-data.enyugta` mellett kell). Alapból csak a sandbox érhető el: a `NavReceiptEndpoint` minden kimenő NAV-hívás előtt ellenőrzi az URL-t, és a sandbox környezetben csak `https://bv-receipt-if.enyugta.nav.gov.hu` (port, felhasználó, query nélkül) fogadható el; minden más `NavEndpointNotAllowed`, kérés nélkül. Az éles host csak a két külön kapcsoló együttes bekapcsolásával nyílik (lásd „Éles környezet előkészítése”). A hitelesítés (`/auth/token`), a referenciaadatok és az új hívások (`/receipt/create`, `/receipt/list`) ugyanazon az őrön mennek át. Az engedélyezett hostok a kódban vannak (`ALLOWED_HOSTS`), nem a konfigurációban, hogy a konfiguráció átírása ne nyisson meg tetszőleges hostot.

### Adatfolyam és szerződés

- `Contracts\ReceiptDataSubmissions` (`submit`, `retry`, `find`, `recent`), `ReceiptSubmissionData`, `ReceiptSubmissionStatus`, `ReceiptSubmissionBlocked`. Az implementáció a `ReceiptSubmissionService`.
- A `BuildReceiptDataReport` a napi előnézetből adatszolgáltatást (`ReceiptDataReport`) készít: a kategóriasorokat NAV-kategórianév szerint összevonja (`EPGP0020`), a bruttó összeget a minor unit egész számából `N.00` alakban írja, a `saleDocument` nem lehet negatív, a kategóriaösszeg legfeljebb ±999 999 999, a darabszám legfeljebb 9 999 999, a `total` a kategóriák pontos összege. A kezdő sorszám (`serialNumber`) a nap összes bizonylatának (eladás és módosító) legkisebb `FT-nnnnnn` sorszáma; egy tárgynap egy adatszolgáltatás (egy sorszámtartomány). Hiányzó vagy nem egységes sorszám: `receipt_serial_mapping` / `modifying_document_serials` blokkoló az előnézeten is (a korábbi, mindig jelzett `issuing_software_registration` megszűnt, a regisztrációt a NAV `EPGP0002` hibája jelzi; az előnézet `receipt_serial_mapping` jelzése csak hiányzó vagy használhatatlan sorszámnál marad).
- Csak lezárt nap (budapesti idő szerint a mai nap előtti) küldhető: `day_not_closed`, `future_date`, `nothing_to_report` blokkoló; az `--open-day` kapcsoló csak a kézi sandbox-próbánál van (a mai nap adata még változhat); éles környezetben a `BuildReceiptDataReport` az engedélyt figyelmen kívül hagyja, a mai nap mindig `day_not_closed` (K5, 2026-12-16).
- Tárolás: `receipt_data_submissions` (bővítő migráció, új tábla, backfill nincs), `BelongsToTenant`, egyedi `(tenant_id, applicable_date)`. A sor a kész adatszolgáltatást (`payload`: kategóriák, összeg, darabszámok, sorszám; hitelesítő adat, token nem), a tartalom SHA-256 hash-ét, az állapotot, a kísérletek számát, a NAV-azonosítót és csak egy rövid, szűrt hibakódot tárol (NAV-válasz törzs soha).

### Állapotok és idempotencia

- Állapot: `queued` → `submitting` → `submitted` (végleges), `retry_scheduled`, `rejected` (a NAV elutasította, adatjavítás után kézi újrapróbálás), `failed` (kísérlet-korlát vagy hiányzó hitelesítő; kézi újrapróbálás), `conflict` (a NAV-nál ugyanerre a napra és sorszámra eltérő adat van; kézi egyeztetés).
- Az `--open-day` engedély a sorban (`allow_open_day`) is tárolódik: a kézi újrapróbálás megőrzi, ezért az `--open-day`-jel készült sor nem akad `day_not_closed`-on; engedély nélkül készült sor újrapróbálása nem kap engedélyt. A riport a készítésekor érvényes környezetet hordozza, a mentés a zár alatt ellenőrzi (`environment_changed`), így a nyitott napi payload nem kerülhet éles sorba.
- Ugyanarra a napra újra `submit`: azonos adattartalomnál nincs új sor és nincs új NAV-hívás (visszaadja a meglévőt); megváltozott adatnál a még el nem fogadott sor tartalma frissül; **elfogadott napnál megváltozott adat blokkol** (`already_submitted_with_different_data`): beküldött adatszolgáltatás módosítása (`/receipt/modify`) nincs megvalósítva.
- A beküldés sorfeladat (`SubmitReceiptData`, `TenantAware`); egyetlen, atomi `UPDATE`-es foglalás (`claim`) engedi a kísérletet, ezért a duplán ütemezett vagy elveszett sorfeladat nem küld kétszer. A foglalás 300 másodperces bérlet (`ReceiptSubmissionRunner::LEASE_SECONDS`): a legrosszabb egy kísérlet minden hívása 15 s időkorlátos: egyeztetés = hitelesítés 15 s + 5 listaoldal × 15 s = 90 s, majd a `create` = hitelesítés 15 s + `create` 15 s = 30 s, összesen legfeljebb 120 s; a bérlet ennek két és félszerese, és a lejárt bérletű `submitting` sor újra felvehető anélkül, hogy egy még futó kísérletet kettőzne.
- **Környezetváltás és futó kísérlet (K1, 2026-12-16):** ha a nap sora `submitting` állapotú és a bérlete él, a környezetváltó (sandbox → éles) beküldés `submission_in_progress`-sel blokkol. A futtató minden állapotírása feltételes `UPDATE` (`status = submitting`, egyező környezet és kísérletszám): az elavult kísérlet eredménye eldobódik és naplózódik (`Log::warning`), a `create` előtti jelzőírás elmaradásakor kérés nem megy. Lejárt bérlet mellett is, ha a sorban `outcome_uncertain` van, a környezetváltás `submission_outcome_unreconciled`-del blokkol (a valódi NAV-eredmény és a `last_request_id` nem veszhet el, kettős beküldés nélkül); a nap sorának beszúrása/frissítése kulcsütközésnél, holtpontnál és zárolási időtúllépésnél legfeljebb 4 próbát tesz.
- **Modul-jogosultság (K1 QA-kör, 2026-12-16):** az útvonalak `entitlement:receipt-data` mögött vannak; a `ReceiptDataGate` a szolgáltatás belépési pontjain (`submit`, `retry` → `module_unavailable` blokkoló, kérő felhasználónál `invoicing.invoices.manage` jogosultság, különben `AuthorizationException`; `find`/`recent` → üres), a futtatóban és az esedékes-újraküldő parancsban is ellenőriz. A modul egyik csomagban sincs benne: bérlőnként kell bekapcsolni (Architekt-döntés a csomagkatalógusról).
- **Audit és értesítés (K3, 2026-12-16):** a beküldés életútja auditált (`receipt_data.submission.queued|submitted|rejected|failed|conflict|retry_scheduled`; nap, környezet, kérésazonosító, hibakód, kísérletszám, kérő; titok nem). Az újrasorolás (`queued`) a felülírt sor korábbi állapotát (`replaced`: állapot, környezet, kérésazonosító, hibakód, kísérletszám, NAV azonosító) is rögzíti, így a korábbi kérésazonosító nem vész el. A végállapotú hibáról (`rejected`, `failed`, `conflict`) a bérlő tulajdonosai adatbázis-értesítést kapnak (`ReceiptSubmissionFailedNotification`) és `receipt_data.submission_failed` napló készül. 5xx válasz ismeretlen hibakóddal ismeretlen kimenetel (újrapróbálható), nem elutasítás.
- **A befogadott nap utólagos változása (M1, 2026-12-16):** a `ft:receipt-data:verify-submitted-days` (napi 06:30 Budapest, `--days` alapból 60) a lezárt, `submitted` vagy `needs_correction` állapotú napok tárolt `payload_hash`-ét összeveti a mostani POS-adatból épített riporttal (`ReceiptSubmissionVerifier`). Eltérésnél a nap feltételes átmenettel `needs_correction` állapotba kerül (audit `receipt_data.submission.needs_correction`: tárolt és mostani összeg, darabszám, hash; tulajdonosi értesítés, egyszer), az újrabeküldés `already_submitted_with_different_data`-val blokkolt; ha az adat újra egyezik, `submitted`-re áll vissza (`correction_resolved`). Nem ellenőrizhető nap (pl. hiányzó ÁFA-megfeleltetés) nem kap jelzést. A POS-oldali zárolást a `ReceiptSubmittedDays` adja (a `Pos\Contracts\SubmittedDayLookup` megvalósítása): a bérlő budapesti napja zárt a POS-ban, ha arra éles beküldés `submitted` vagy `needs_correction` állapotban van; a sandbox-beküldés nem zár.
- **Sorfeladat-időkorlát és kísérletkorlát (K6, 2026-12-16):** a `SubmitReceiptData` feladat `timeout`-ja 150 s (a legrosszabb, 120 s-os kísérletnél hosszabb; a munkás alapértelmezett 60 s-ját felülírja). Az elveszett (lejárt bérletű) `submitting` sor csak `MAX_ATTEMPTS` alatt foglalható újra; kimerített kísérletszámnál a futtató `failed` állapotba teszi (`attempts_exhausted`, auditálva és értesítéssel), így a tartósan lassú NAV mellett a sor nem indul újra végtelenül.
- Újrapróbálás: legfeljebb 6 kísérlet, várakozás 1, 5, 15, 60, 120 perc; a sorfeladat késleltetett új sorfeladatot ad fel, és az `ft:receipt-data:process-due` parancs (5 percenként ütemezve, csak bekapcsolt flagű bérlőnél) újraadja az esedékes vagy elveszett munkát.
- Kimenet-osztályozás (`NavReceiptClient`; csak a kapcsolati és HTTP-kliens kivételek, `ConnectionException` → `connection`, a többi `HttpClientException` → `request_failed`, számítanak ismeretlen kimenetelnek; a programhiba nem nyelődik le, továbbmegy a futtatóhoz, ami `internal_error`-ként ütemez újra egyeztetéssel): `SUCCESS` + érvényes azonosító = elfogadva; `EPGP0002/0013/0017/0020/0046/9001` és más, nem ideiglenes hibakód vagy 4xx = elutasítva; `EPGP9000`, 429, hitelesítési hiba = ideiglenes (nem dolgozta fel a NAV); időtúllépés, kapcsolati hiba, 5xx, `EPGP0010`, értelmezhetetlen válasz = **ismeretlen kimenetel**.
- **Ismeretlen kimenetel után a következő kísérlet előtt egyeztetés**: `/receipt/list` az adott napra; ha a NAV-nál megtalálható azonos dátumú, sorszámú, darabszámú és összegű `RECORDED` adatszolgáltatás (a `totalAmount` szigorú, lebegőpont nélküli elemzéssel `N`, `N.0` vagy `N.00` alakú egész összeg; minden más alak, pl. tört, kitevő, ezres tagolás, nem egyezik, ezért `conflict`), a sor `submitted` lesz a NAV azonosítójával, új `create` nélkül; ha a lista üres, újra küld; ha a lista nem érhető el, nem küld, hanem újra ütemez; ha ugyanarra a napra és sorszámra eltérő adat van, `conflict`. A kérésazonosító (`requestId`) kísérletenként új UUID.
- Bérlő-elkülönítés: a modell `BelongsToTenant`, a sorfeladat a bérlő környezetében fut, a hitelesítő adat a bérlő saját NAV beállításából jön; más bérlő sorát se lekérdezni, se újrapróbálni, se futtatni nem lehet (teszt).

### Döntések a nyitott pontokra (2026-12-06)

1. **5 forintos készpénz-kerekítés. FELÜLÍRVA 2026-12-07-én** (lásd „Készpénz-kerekítés (2026-12-07, tulajdonosi döntés)”): a beküldés a ténylegesen fizetett bruttót viszi (készpénznél 5 forintra kerekítve). Az eredeti, 2026-12-06-i döntés szövege: az adatszolgáltatás a bizonylatra kiírt bruttó tárgyi értéket (`gross_total`) összesíti, soha nem a ténylegesen fizetett, kerekített összeget (`paid_total`). Indok: a POS az eladás bizonylatára nem alkalmaz készpénz-kerekítést (a kerekítési különbözet nem része a bizonylat értékének), a NAV kategóriánként a bizonylatolt értékesítés bruttó összértékét kéri, és a másodlagos források szerint a kerekítési különbözet nem ÁFA-alap. A hatályos jogszabályi szöveggel **nem igazolt**, és a sandbox sem dönti el (a próbán a bizonylat bruttója elfogadott, a kerekített fizetésre nincs ellenpróba; **könyvelői kérdés**); ha a könyvelőtől vagy a NAV-tól más szabály derül ki, ez az egyetlen hely (`BuildReceiptDataReport`) változik. Az akkori teszt (`…never_the_cash_rounded_payment`) helyébe a `test_a_cash_sale_is_reported_with_the_cash_rounded_amount_that_was_actually_paid` lépett (1274 Ft bruttó, készpénz → 1275 Ft).
2. **A `total` ellenőrzés tűrése: 0.** A `total` a kategóriák (eladás + módosító) bruttójának pontos, egész számú összege; a beküldés előtt a builder egyezést ellenőriz, eltérésnél `total_mismatch` blokkol, nem küld. A sandbox-próbán igazolódott: a `total`-tól ±1 eltérés `EPGP9001` elutasítás, a nulla tűrés tehát a NAV szabálya is (lásd „Sandbox-próba eredménye”).
3. **Áfa tv. szerinti kerekítés.** A beküldés nem számol ÁFÁ-t és nem kerekít újra: csak a POS által kiállított bizonylatok tételenként (fél felfelé, 0 tizedes) kerekített bruttó összegét összegzi (lásd „Kerekítési szabály (2026-12-05)”); a NAV nettót és ÁFA-t nem kap. Így a törvény szerinti kerekítési mód (tétel, bizonylat vagy összesített szint) kizárólag a POS számítását érinti, nem a beküldést; ez továbbra is a POS/Core oldal nyitott, jogilag igazolandó pontja, a beküldő nem rögzíti és nem is kerüli meg.

### Kézi sandbox-próba (a felhasználó adja a hozzáférést, a repóba nem kerül titok)

Előfeltétel: a bérlő magyar; a NAV technikai felhasználó mentve van (NAV Incoming űrlap); a `receipt-data.enyugta` és a `receipt-data.enyugta-submission` flag a bérlőre be van kapcsolva (`ft:flag:enable ...`); a NAV ÁFA-megfeleltetés mentve; a szoftver regisztrálva a sandboxban (`docs/pilot-install-checklist.md` 5.1); a napnak van POS-forgalma és sorszámozott bizonylata.

1. Szárazon (semmi nem tárolódik, NAV-hívás nincs): `docker compose exec -T app php artisan ft:receipt-data:submit <tenant-id> <YYYY-MM-DD> --dry-run`. Kiírja az adatszolgáltatást (kategóriák, összeg, darabszámok, kezdő sorszám) vagy a blokkolók listáját.
2. Beküldés a sandboxba: ugyanez `--dry-run` nélkül (a mai napra `--open-day`). A parancs először kiírja a végpontot (csak a sandbox fogadható el), tárolja és beküldi az adatszolgáltatást, és az állapotot írja ki (`submitted` + NAV azonosító, `retry_scheduled`, `rejected` + kód). A felületen ugyanez a Napi összesítő alatt (Beküldés szakasz) érhető el.
3. Mit kell megfigyelni és rögzíteni a naplóban: elfogadja-e a NAV a `N.00` összegeket; a `total` és a darabszám ellenőrzése (próba: szándékosan eltérő érték csak a NAV tesztben, soha éles adattal); elfogadja-e a `FT-000001` sorszámformátumot; mit ad a `/receipt/list` ugyanarra a napra (az egyeztetés ezt használja); a kerekítésre vonatkozó bármely hibaüzenet. Hibakód a felületen és a parancs kimenetén szűrt rövid kóddal jelenik meg; részletek a NAV oldalán a `requestId`-val (a sor `last_request_id` oszlopa) kereshetők.
4. Újrapróbálás: elutasított vagy sikertelen sor a felületen az „Újrapróbálás” gombbal vagy `ft:receipt-data:process-due` az esedékes munkára; elfogadott napot a rendszer nem küld újra.

### Sandbox-próba eredménye (2026-12-06/07)

Valódi hívások a NAV sandboxba a `main` `656769a` kódjával (a felhasználó adta a hozzáférést; titok a tárba nem került, a próbák csak a sandboxot érték).

- **Hitelesítés és referenciaadat:** az `auth/token` sikeres. A referenciaadat ÁFA-kategóriái: `0%`, `5%`, `18%`, `27%`, `Alanyi adómentes`, `Egyéb`. A regisztrált szoftver neve: `Vendolum`.
- **Beküldés és egyeztetés:** a `receipt/create` elfogadta az adatszolgáltatást; az azonosító alakja `<adószám 8>_<YYYYMMDD>_<n>`. A `receipt/list` ugyanazt a napot megtalálja, tehát az ismeretlen kimenetel utáni egyeztetés működik.
- **`total` tűrése: 0.** Az összegtől ±1 eltérés `EPGP9001` elutasítás, ezért a nulla tűrés (pontos összeg) helyes marad. A `total` = eladás + módosító összeg; a módosító összeg negatív is lehet (elfogadott), az eladás − módosító összegzés elutasított.
- **Nullás kategóriasor** (pl. `Alanyi adómentes` 0.00 / 0.00) elfogadott; a kód a nullás sort változatlanul beküldi, nem hagyja el.
- **Sorszámformátum:** az `FT-000001` és az `A/2026/000001` is elfogadott, tehát a POS sorszámformátuma nem korlátoz.
- **Ismeretlen ÁFA-kategórianév** (`99%`): `EPGP0017` elutasítás (a kategória csak a referenciaadat nevei közül választható).
- **`requestId`:** a `receipt/create`-nél kötelezően UUID formátumú (nem UUID: `EPGP9001`); a futtató `Str::uuid()`-ot használ, ez megfelel (a teszt-azonosítók, pl. `req-1`, csak `Http::fake`-ben élnek).
- **Nem igazolható a sandboxban** (ezek nyitott pontok maradnak):
  - az 5 forintos készpénz-kerekítés hatása: a kód a bizonylat bruttóját küldi, nem a kerekített fizetést; a NAV mindkettőt elfogadná, a helyes érték **könyvelői kérdés**;
  - a módosító bizonylat napja: a visszáru napja és az eredeti bizonylat napja közül a NAV mindkettőt elfogadja, a sandbox nem dönt;
  - az Áfa tv. szerinti tételenkénti kerekítés: a POS oldal számítása, a beküldésben nincs ÁFA, a NAV nem ellenőrzi.

### Nyitva marad

- Beküldött adatszolgáltatás módosítása és érvénytelenítése (`/receipt/modify`, `/receipt/invalidate`), jelenleg `already_submitted_with_different_data` blokkol.
- A sorszámtartomány folytonosságának ellenőrzése (a NAV csak a kezdő sorszámot kéri; hézag figyelmeztetés nincs).
- Éles NAV: az előkészítés megvan (kapcsolók, külön hitelesítő, határidő-figyelés, ellenőrzőlista), de **bekapcsolva nincs**; a bekapcsolás külön tulajdonosi döntés (`production-checklist.md`).
- A sandbox viselkedése a fenti „Sandbox-próba eredménye” szerint igazolt (hitelesítés, `create`, `list`, `total`-tűrés, nullás sor, sorszámformátum, kategórianév, `requestId`); nyitott marad az 5 forintos kerekítés (könyvelői kérdés), a módosító bizonylat napja és az Áfa tv. szerinti kerekítés. Automatikus teszt NAV-hívást nem végez (minden teszt `Http::fake`-kel fut).
