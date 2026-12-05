### 2026-12-05, Claude, NAV hitelesítő mentési audit (`feat/audit-invitations-nav-credentials`)
- A technikai felhasználó mentését a közös Invoicing hitelesítőadat-tár naplózza (`invoicing.nav_credentials.changed`, csak mezőnevek `set` / `changed` / `removed` bontásban, érték soha), ezért a ReceiptData mentési útvonala ugyanazt a bejegyzést adja; a ReceiptData saját kódja nem változott. Log-redakció: a `password`, `signing_key` és `exchange_key` kulcs a Monolog-redaktorban már takart (`config/logging.php` `redaction.keys`, `LogRedactionTest`), a `login` szándékosan nem (lásd a meglévő tesztet), az adószám a naplóban nincs a kulcslistán (az audit sanitizer viszont takarja). Részletek és tesztek: `modules/Invoicing/AGENTS.md`.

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

# ReceiptData modul – ügynöki leírás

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

## Szabályok

- Minden új PHP-fájl `declare(strict_types=1)`-et használ; minimum PHP 8.5.
- Új kódba ne kerüljön magyarázó megjegyzés.
- Tenant-adat csak tenant-szűrt szerződésből érhető el.
- NAV-kategóriát nem szabad pusztán ÁFA-százalékból kitalálni.
- Ne engedélyezd éles vagy teszt adatszolgáltatás küldését hiányos azonosítókkal vagy nem egyeztetett retry-val.
