# ReceiptData modul – átadási napló

A modul átadási naplója, az `AGENTS.md`-ből kiszervezve, változatlan bejegyzésekkel. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/ReceiptData/AGENTS.md`](../../../modules/ReceiptData/AGENTS.md). 

> **Archívum.** Ez a fájl változatlan archívum, új bejegyzés nem kerül ide (a CI ellenőrzi). Az új bejegyzés külön fájl: `docs/modules/ReceiptData/handoff/<ÉÉÉÉ-HH-NN>-<téma>.md`; a szabály: [`docs/handoff/README.md`](../../handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --module ReceiptData`.

### 2026-12-07, Claude, Éles eNyugta előkészítése, készpénz-kerekítés, határidő-figyelés (`feat/enyugta-production-prep`)
- A teljes leírás: `docs/handoff-log.md` (központi); részletek: [`details.md`](details.md) („Üzleti keret”, „Készpénz-kerekítés”, „Éles környezet előkészítése”, „Beküldési határidő figyelése”) és [`production-checklist.md`](production-checklist.md).
- Modulban készült: `CashRounding` + a napi előnézet/jelentés a ténylegesen fizetett bruttóra (készpénz 5 Ft); `NavReceiptEndpoint` éles host kapcsolók mögött (`RECEIPT_DATA_PRODUCTION_ENABLED` + `receipt-data.enyugta-production` flag, alapból ki), `NavEnvironment`, környezet a beküldési soron; külön éles hitelesítő (`ReceiptDataCredentials`, `ft:receipt-data:production-credentials`); `ReceiptDeadlineMonitor` + `ft:receipt-data:check-deadlines`; új tesztek (`CashRoundingTest`, `NavReceiptEndpointTest`, bővített `ReceiptSubmissionTest`).
- Döntések: a Vendolum nem e-pénztárgép (számítógépes nyugtázás + adatszolgáltatás; nyitott a jogi/könyvelői megerősítés); a készpénz-kerekítés a POS feladata (szerződés leírva, nincs megépítve), a ReceiptData addig a fizetési módból származtatja.
- QA utáni javítások: határidő-figyelő bérlőnkénti hibaelkülönítése, a figyelmeztetés a címzett nyelvén, `environment()` csak mindkét kapcsolóval éles, `withoutRedirecting()` a NAV-kéréseken (részletek: központi napló, `details.md`).
- Kipróbálva és nincs kipróbálva: lásd a központi naplóbejegyzést. Éles NAV-hívás nem történt.

### 2026-12-07, Claude, Sandbox-próba eredménye és a #105 QA alacsony tételei (`fix/enyugta-sandbox-results`)
- A teljes leírás: `docs/handoff-log.md` (központi); az eredmények: [`details.md`](details.md) „Sandbox-próba eredménye (2026-12-06/07)”.
- Modulban készült: `NavReceiptClient` (szigorú egész összeg a `/receipt/list` egyeztetésben, szűk kivételkezelés), `ReceiptSubmissionRunner` (300 s bérlet), `ReceiptSubmissionService` / `ReceiptSubmission` (`allow_open_day`, új bővítő migráció), `Settings.vue` és a `lang` hibakódok (hu+en), tesztek.
- Igazolt a sandboxban: auth, referenciaadat, `create`, `list`, `total`-tűrés 0, nullás sor, sorszámformátum, kategórianév, UUID `requestId`. Nem igazolható: 5 forintos kerekítés (könyvelői kérdés), módosító bizonylat napja, Áfa tv. kerekítés (POS).
- Kipróbálva: Pint, a modul 90 tesztje (`Http::fake`). Nincs kipróbálva: teljes suite, `compat`, teljes PHPStan (CI).
- Következő: könyvelői válasz a kerekítésről; `/receipt/modify`, `/receipt/invalidate`; sorszámhézag-jelzés.

### 2026-12-06, Claude, NAV eNyugta beküldés a sandboxba (`feat/nav-enyugta-submission`)
- A teljes leírás: `docs/handoff-log.md` (központi), a tervezési döntések és a kézi sandbox-próba: [`details.md`](details.md) „Beküldés a NAV sandboxba”.
- Modulban készült: `Contracts\ReceiptDataSubmissions` (+ adat, állapot, blokkoló kivétel), `ReceiptSubmission` modell és `receipt_data_submissions` migráció, `BuildReceiptDataReport`, `NavReceiptClient`, `NavReceiptEndpoint` (sandbox-őr), `ReceiptSubmissionRunner` / `ReceiptSubmissionService`, `SubmitReceiptData` sorfeladat, két Artisan parancs, vezérlő és útvonalak (`throttle:nav-sandbox`), beállítási oldal beküldési szakasz (hu+en), `receipt-data.enyugta-submission` flag.
- Döntések: bruttó = bizonylatérték, nem a kerekített fizetés; `total` tűrése 0; a beküldés nem számol ÁFÁ-t; egy nap egy adatszolgáltatás; ismeretlen kimenetel után `/receipt/list` egyeztetés az újraküldés előtt.
- Kipróbálva: helyi Pint és a modul tesztjei (`Http::fake`, NAV-hívás nélkül). Nincs kipróbálva: valódi sandbox-hívás, PHPStan/phpat (CI), böngésző.
- Következő: kézi sandbox-próba és a tűrés/kerekítés rögzítése; `/receipt/modify`, `/receipt/invalidate`; sorszámhézag-jelzés.

### 2026-12-05, Claude, NAV kerekítési szabály igazolása (`docs/nav-rounding-and-mojibake`)
- Új szakasz a `details.md`-ben („NAV kerekítési szabály – igazolás”): a NAV nyugta-adatszolgáltatás (leírás v1.3) ÁFA-kategóriánként csak bruttó összeget kér, kerekítési szabályt vagy tűrést nem ír elő; a #82 „nincs újrakerekítés” döntése ezért a NAV felé nem kockázatos. Egyezik, eltérés nem található, kód nem változott.
- Nem igazolt: 5 forintos készpénz-kerekítés az adatszolgáltatásban; a `total` / darabszám NAV-oldali ellenőrzése és tűrése; az Áfa tv. ÁFA-kerekítési szabálya; a leírás–séma verziópárosítás.
- Következő: beküldő építésekor NAV-kategória szerinti összevonás (`EPGP0020`), nem negatív `saleDocument`, `N.00` formátum; a nyitott pontok sandboxban vagy a NAV-tól igazolandók.

### 2026-12-05, Claude, NAV hitelesítő mentési audit (`feat/audit-invitations-nav-credentials`)
- A ReceiptData csak olvassa a technikai felhasználó adatait (`NavTechnicalUserSettingsDirectory::credentials()`), a mentés egyetlen útja a `InvoicingNavIncoming` beállítási űrlapja az Invoicing hitelesítőadat-tárán át; ezt a tár naplózza (`invoicing.nav_credentials.changed`, csak mezőnevek `set` / `changed` / `removed` bontásban, érték soha). A ReceiptData kódja nem változott. Log-redakció: a `password`, `signing_key`, `exchange_key` és (QA-javításként) a `tax_number` kulcs a Monolog-redaktorban takart (`config/logging.php` `redaction.keys`, `LogRedactionTest`), a `login` szándékosan nem (a NAV kérésekben nyílt azonosító, és a kulcs túl általános). Részletek és tesztek: `docs/modules/Invoicing/handoff-log.md`.

### 2026-12-05, Claude, nettó / ÁFA / bruttó bontás az előnézeten (`feat/receipt-net-vat-breakdown`)
- Hiányzott: a napi előnézet csak a bruttót összegezte ÁFA-kategóriánként; a nettó és az ÁFA nem volt benne, és semmi nem ellenőrizte, hogy a tételek összege egyezik-e a bizonylat végösszegével. A POS már tételenként tárolja a nettót, az ÁFÁ-t és a bruttót (HUF, egész forint, `net + vat = gross`), ezt nem kellett újraépíteni.
- Készült: a `BuildReceiptDataPreview` kategóriánként (NAV-kategória × ÁFA-azonosító) külön összegzi az eladások, a módosító bizonylatok (visszáru, sztornó, negatív előjellel) és az összes nettó / ÁFA / bruttó értékét egész számokként (`VatAmounts`), valamint a nap összesített nettó / ÁFA / bruttó értékét. A bucketet a forrás (eladás vagy visszáru) dönti el, nem az összeg előjele. Új blokkoló: `amount_inconsistency`, ha egy tételnél `net + vat ≠ gross`, vagy egy bizonylat tételeinek összege eltér a bizonylat tárolt nettó / ÁFA / bruttó végösszegétől; a hiányzó ÁFA-megfeleltetés a meglévő `nav_vat_category_mapping` blokkolóval jelenik meg (az összegek ekkor is látszanak, a kategórianév üres), kivétel nincs.
- **Kerekítési szabály (döntés):** az előnézet semmit nem kerekít és nem számol újra. A kategória-összeg a POS által a bizonylatra kiírt, tételenként már kerekített (`VatCalculator::fromNet`, fél felfelé, 0 tizedes) értékek egész számú összege. Indok: a vevő kezében lévő nyugta az irányadó bizonylat, a NAV-nak ugyanazt a számot kell látnia; a kategória-nettóból utólag újraszámolt ÁFA eltérhet a kiállított nyugtáktól (3 × 101 Ft 27%-on: tételenként 27, összesen 81; a 303 Ft-ból újraszámolva 82). A bruttó így minden szinten (tétel, bizonylat, kategória, nap) pontosan egyezik, mert `gross = net + vat` tételenként. A részvisszárunál a POS az utolsó darabnál a maradékot adja, ezért a darabokban visszavett tétel kategória-összege pontosan kinullázódik. A magyar gyakorlat általános szabálya (a kiállított bizonylat adata a mérvadó, utólagos módosítás csak módosító bizonylattal) szerint döntöttünk; a NAV elvárt kerekítési módját a hivatalos specifikációval a beküldés előtt külön igazolni kell.
- Felület: az előnézeti táblázat kategóriánként nettó / ÁFA / bruttó oszlopot és az eladások / visszáruk bruttóját mutatja; a nap összesített nettó / ÁFA / bruttó értéke is látszik. Minden összeg szerveroldalon, `Money::format`-tal, az aktív nyelven formázott (ezres tagolás hu/en).
- Szerződésváltozás (`ReceiptDataPreview`, modulon belüli, additív): új `totalNetMinor`, `totalVatMinor` mező; a `vatCategories` sorai új `*_net_minor` / `*_vat_minor` kulcsokat kaptak az `sale`, `modifying` és `total` csoporthoz (a meglévő kulcsok változatlanok); új blokkoló: `amount_inconsistency`. Más modul nem használja.
- Kipróbálva: a ReceiptData tesztek (32 teszt / 565 assertion), köztük az új `ReceiptDataVatBreakdownTest`: vegyes 27% / 5% kulcs kerekítési élekkel, a kategória-ÁFA nem számolódik újra, darabokban visszavett tétel nullára kerekedik, üres nap és nulla összegű tétel, hiányzó megfeleltetés, ellentmondó tárolt összegek, hu/en formázás, bérlő-elkülönítés. NAV hívás nem történt (`Http::preventStrayRequests`).
- Nincs kipróbálva: NAV sandbox hívás; a tényleges beküldés (nincs beküldő osztály, ez a következő mérföldkő).
- Következő: bizonylatsorszám és eredeti/módosító kapcsolat bevonása, majd NAV-payload építés és sandbox-validálás; a NAV kerekítési elvárás igazolása a hivatalos specifikációból.

### 2026-12-05, Claude, kipróbálás utáni javítások (`fix/error-pages-and-ui-polish`)
- Készült: (1) `NavTaxpayerId` közös segéd: a tárolt adószámból (`12345678-1-42`, szóközzel vagy kötőjellel is) az első 8 számjegyet adja; a `NavReceiptAuthToken` (`auth:taxNumber`), a `vat-category/list` és az `issuing-software/*` ezt használja. A formázott adószám korábban NAV 400 `EPGP9001` hibát adott (minta: `[0-9]{8}`). (2) A beállítási oldal a mentett ÁFA-megfeleltetéseket a DB-ből listázza NAV-hívás nélkül (`vatMappings`); a referenciaadat-lekérés csak a szerkeszthető katalógust frissíti. (3) A napi előnézet összegei szerveroldalon formázottak (`*_formatted`, `Money::format` az aktív nyelven), mert a böngésző `Intl` a magyar négyjegyű számokat (`3810`) ezres tagolás nélkül írja, a PHP ICU pedig `3 810`-et.
- Dokumentálva, felületen NEM jelenik meg: az eNyugta `/auth/token` kérés a technikai felhasználó login nevét, a jelszó hash-ét, a 8 számjegyű adóazonosítót és az aláíró kulcsot használja; a **cserekulcsot nem**. A kapcsolat-ellenőrzés sikere ezért nem igazolja a cserekulcs helyességét (az az Online Számla oldali hívásokhoz kell).
- Kipróbálva: `NavReceiptAuthTokenTest` (négy adószám-alak, 8 számjegynél rövid adószám nem küld kérést), `ReceiptDataPreviewTest` (formázott összegek hu/en, mentett megfeleltetés `Http::assertNothingSent()`); böngészőben a mentett megfeleltetés és az ezres tagolású összeg (`13 970 Ft`) látszik.
- Nincs kipróbálva: NAV sandbox hívás nem történt (a feladat tiltotta).
- Következő: lásd `docs/handoff-log.md` 2026-12-05.

### 2026-12-04, Claude, eNyugta `/auth/token` kérés javítása
- Hiba: a NAV sandbox az `/auth/token` kérést HTTP 400 `INVALID_REQUEST` válasszal utasította el, mert a `requestVersion` hiányzott a fejlécből. Ok: a `NavReceiptAuthToken::requestXml()` a `requestVersion` és a `headerVersion` elemet a `srv:` (`.../common/service`) névtérben írta; a NAV sémában és a spec 1.3 5.1 példájában ezek az `auth:` (`.../common/authservice`) névtér elemei, az `AuthTokenRequest` gyökér közvetlen gyerekei az `auth:auth` után.
- Készült: a két elem `auth:` előtagra váltott; új szerkezeti teszt (`NavReceiptAuthTokenTest`): gyökér és névterek, a gyerekek sorrendje (`srv:context`, `auth:auth`, `auth:requestVersion`, `auth:headerVersion`), a `requestId` mintája, a `timestamp` formátuma és a `requestSignature` számítása. A többi NAV hívás (`vat-category/list`, `issuing-software/list`, `issuing-software/create`) kérés-felépítése a spec példáival egyezik (UUID `requestId`, `srv:context`, nincs verziómező), azokon nem kellett változtatni.
- Kipróbálva: a ReceiptData és NavReceipt tesztek; a NAV sandboxon (`bv-receipt-if.enyugta.nav.gov.hu`) a token-csere, a `vat-category/list` és az `issuing-software/list` HTTP 200-zal sikerült, és a friss katalógusból az ÁFA-megfeleltetés mentése is lefutott (lásd `docs/handoff-log.md`).
- Nincs kipróbálva: `register-software` (írási művelet, nem futott); `issuing-software/create`.
- Következő: a tulajdonos által jóváhagyott sandbox szoftverregisztráció; a nyugtaadat-beküldés továbbra sincs engedélyezve.

### 2026-12-04, Claude, QA javítások a #74-en
- Készült: minden útvonal és az Invoicing oldal hivatkozása a `receipt-data.enyugta` feature flag mögé került (kikapcsolva 404; tesztelve be- és kikapcsolt állapotra); a négy NAV sandbox POST `throttle:nav-sandbox` (10/perc felhasználónként) mögött fut; az ÁFA-kulcs feloldás és a mapping-keresés a `BudapestCalendarDay` segéddel a Budapest szerinti naptári napot használja (00:30 Budapest / 23:30 UTC esetre célzott teszt). Feature flag: `receipt-data.enyugta` (alapból kikapcsolva, a bekapcsolás a tulajdonos külön lépése, törlése a teljes bevezetés után).
- Kipróbálva: a modul tesztjei és a teljes helyi CI (lásd `docs/handoff-log.md`); NAV sandbox hívás nem történt.
- Következő: a bizonylatsorszám és az eredeti/módosító kapcsolat bevonása az előnézetbe.

### 2026-12-04, Claude, napi összesítő teszt a #76 sorszámokkal
- Készült: új `ReceiptDataPreviewTest`: HU bérlőnél két eladás, egy részleges visszáru és egy sztornó (`FT-000001..4`) után az előnézet 2 eladási és 2 módosító bizonylatot, az ÁFA-kategóriánként összevont eladási (3810), módosító (-2540) és összes (1270) bruttót adja a mentett NAV-mappinggel; a régi, ÁFA-azonosító nélküli sorokra `legacy_vat_identity` és `nav_vat_category_mapping` blokkolót jelez. A mapping migráció `2026_12_04_100000`-ra átnevezve (ütközött a POS `2026_12_03_180000` időbélyegével).
- Kipróbálva: a ReceiptData és POS tesztek, valamint a teljes helyi CI zöld (lásd `docs/handoff-log.md`).
- Következő: a bizonylatsorszám és az eredeti/módosító kapcsolat bevonása az előnézetbe; a `receipt_serial_mapping` és `modifying_document_serials` blokkolók addig maradnak.

### 2026-12-03, Codex, Vue formázási javítás
- A frontend CI a ReceiptData `Settings.vue` formázását jelezte; `vp check --fix` javította.
- Kipróbálva: célzott `vp check` sikeres, warning és lint hiba nélkül.
- Következő: új frontend CI eredmény ellenőrzése.

### 2026-12-03, Codex, Pint javítás
- A PR lint két ReceiptData PHP-fájl formázási eltérését jelezte; célzott Pint futás mindkettőt javította.
- Kipróbálva: célzott Pint és `git diff --check` sikeres.
- Következő: push utáni lint/static CI ellenőrzése.

### 2026-12-03, Codex, Collection lista shape javítás
- A CI szerint a `values()->all()` nem garantált PHPStan-listatípus; a visszatérő tömb `array_values()`-szal normalizálódik.
- Kipróbálva: CI static log diagnosztika és `git diff --check`; helyi teszt/static futás nem történt.
- Következő: új CI static futás ellenőrzése.

### 2026-12-03, Codex, static CI típushibák
- A PR static futása jelezte a fölösleges nullsafe dátumelérést, redundáns VAT rate null-ellenőrzést és a collection map eredményének lista-típusát. Mindhárom javítva.
- Kipróbálva: CI log diagnosztika és `git diff --check`; helyi teszt és statikus futás nem történt.
- Következő: új PR CI static futás ellenőrzése.

### 2026-12-03, Codex, tenant NAV ÁFA-kategória-megfeleltetés
- Készült: a HU-only beállítási felület Core aktív ÁFA-kulcsonként kézi NAV-kategória választást ment tenant-scoped táblába, a Core és NAV érvényességi időszak metszetével. Mentéskor a NAV-kategória nevét és dátumait a friss sandbox katalógussal ellenőrzi. A napi preview az eladás dátuma és visszárunál az eredeti eladás dátuma szerint mutatja a megfeleltetett kategóriát, és blokkol, ha régi sor ÁFA-identitása hiányzik/eltér vagy nincs mapping. NAV-adatküldés nincs engedélyezve.
- Kipróbálva: `git diff --check` sikeres; PHPUnit, Pint, Larastan és frontend check ebben a körben még nem futott.
- Következő: a CI eredményével ellenőrizni a migrációt, controller és preview statikus típusait, valamint a Vue oldalt; majd POS-nyugtasorszám és módosító-bizonylat lánc.

### 2026-12-03, Codex, NAV sandbox referenciaadatok
- Készült: a NAV eNyugta 1.2 specifikáció alapján `/vat-category/list`, `/issuing-software/list` és `/issuing-software/create` művelet. A token csak szerveroldali HTTP Authorization fejlécben használható; lejárt, hibás vagy ERROR üzleti választ a kliens elutasít. A szoftverregisztráció előtte lekérdezi a listát, hogy ne küldjön duplikált `create` kérést. A beállítási oldalon lekérhetők a NAV VAT-kategóriák és regisztrálható a `Vendolum` szoftver; az útvonalak továbbra is csak HU bérlőknek érhetők el.
- Kipróbálva: 45 célzott teszt / 117 assertion, Pint, Larastan (0 hiba), `vp check` és `vue-tsc` sikeres. A `vue-tsc` előtt `APP_ENV=local php artisan wayfinder:generate --with-form` futott; generált fájlok gitignore-oltak. NAV sandbox API-hívás és teljes MariaDB CI ebben a commitban még nem történt.
- Következő: a friss CI ellenőrzése; zöld esetén NAV sandboxon VAT-katalógus és szoftverregisztrációs műveletek kipróbálása a tenant beállítása után. Utána külön fejlesztés a NAV VAT-kategória tenant mapping és POS nyugtaszám/modifikáció lánc.

### 2026-12-03, Codex, külön eNyugta mérföldkő
- Cél: NAV eNyugta nyugtaadat-szolgáltatás külön modulként, magyar (`countryCode=HU`) bérlőknek.
- Határ: csak `Contracts`/`Events` interfészen át függhet más moduloktól. NAV technikai hitelesítőadatot az Invoicing modul tenant-scoped titkos szerződése ad; a NAV Online Számla és az eNyugta külön protokoll.
- Biztonság: a HU-korlát a navigációban és minden HTTP végponton is kötelező. Titok, JWT és nyers NAV-válasz nem kerül naplóba vagy kliensoldalra.
- Kész: eNyugta sandbox auth ellenőrzés és dátumra szűrhető HUF napi POS összesítő előnézet. Az előnézet nem NAV-payload, és nem küld adatot. A POS belső ID nem tekinthető NAV bizonylatsorszámnak.
- Blokkolók beküldés előtt: NAV VAT-kategória mapping, kiállítói szoftver regisztráció, eladási nyugtasorszám-leképezés, visszáru/módosító bizonylat azonosító lánc, valamint idempotens beküldés és visszaegyeztetés.
- Kipróbálva: eNyugta auth tesztek 2/2 (13 assertion), SourceHygiene 12/12; a MariaDB migrációt igénylő teljes feature teszt helyben SQLite-on nem futott végig. NAV sandbox hívás nem történt.
- Következő: a hivatalos specifikáció alapján katalógus- és szoftverregisztrációs műveletek, majd POS-azonosítók, sandbox payloadvalidálás és eredmény-egyeztetés.
