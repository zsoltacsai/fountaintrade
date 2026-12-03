# InvoicingBillingo modul – ügynöki leírás

### 2026-12-03, Codex, PR #73 frontend formázási javítás
- Készült: a sikertelen frontend check a Billingo beállítási Vue-oldal formázását jelezte; a fájl a Vite+ Oxfmt beállításaival újraformázva.
- Kipróbálva: Oxfmt 0.79.0 `--check` az érintett Vue-fájlon és `git diff --check` sikeres. A teljes `vp check` nem futott helyben: a Docker sockethez nincs jogosultság, a projekt Node-függőségei pedig nincsenek telepítve.
- Következő: a javítás pusholása, majd a friss PR frontend és kötelező CI-eredményének ellenőrzése. Billingo issuance továbbra is fail-closed.

### 2026-12-03, Codex, PR #73 Pint formázási javítás
- Készült: a sikertelen lint két Pint-eltérését javítottam a konfigurációs katalógus PHPDoc igazításával és a provider teszt metódusának kapcsos zárójel-formátumával.
- Kipróbálva: Pint `--test` a két érintett fájlon sikeres; mindkét fájl PHP szintaxisellenőrzése és `git diff --check` sikeres. A Composer post-autoload `artisan package:discover` lépése a helyi production konfiguráció `SESSION_SECURE_COOKIE` védelmén elbukott; PHPUnit és teljes CI nem futott.
- Következő: a javítás pusholása, majd a PR friss CI-jának ellenőrzése. Billingo issuance továbbra is fail-closed.

### 2026-12-03, Codex, PR #73 Larastan és fordítási CI-javítás
- Készült: a seller-verifier strukturált provider payloadjai kaptak `array<string, mixed>` PHPDoc típusokat; a mindig string címérték felesleges `is_string()` ellenőrzése kikerült. A hibafordítások kiválasztása `match`-re váltott, így az i18n audit látja az `unavailable` és `mismatch` kulcsokat.
- Kipróbálva: a CI static logban azonosított négy Larastan-hiba és a PHPUnit 1 fordításellenőrzési hibája. A javítás után teljes check még nem futott.
- Következő: a friss PR CI `static` és `tests` eredményének ellenőrzése; issuance továbbra is fail-closed.

### 2026-12-03, Codex, Billingo seller verification és v3 issue gate
- Készült: jogosultságvédett seller verification endpoint és UI-gomb. A tenant adatokat összeveti a v3 organization profile és a kiválasztott bankszámla adataival, ellenőrzi a számlatömböt; csak HMAC-ujjlenyomat és ellenőrzési idő kerül tárolásra. A konfiguráció megváltozásakor az igazolás törlődik, a helyi preflight ezt megköveteli.
- Készült: JSON POST a `documents` végpontra, tenant-scoped determinisztikus 32 hex `vendor_id`, operation-key reconcile és Budapest szerinti mai számladátum-kapu. A szolgáltatói válasz dátumát ellenőrzi; a hivatalos API-specifikáció nem fogad `invoice_date` bemenetet.
- Ellenőrizve: Billingo tesztkulccsal csak olvasó GET-ek HTTP 200-zal tértek vissza a `organization-settings/profile`, `bank-accounts`, `bank-accounts/{id}` és `document-blocks?type=invoice` útvonalakon. A szervezeti cím beágyazott objektum, a bankszámla részlet `account_number` mezőt ad; értékek nem kerültek kiírásra.
- Kipróbálva: `git diff --check`; syntax, PHPUnit, Pint, Larastan, frontend és teljes CI nem futott. Számlát nem hoztunk létre; a `invoicing-billingo.issuance_enabled` alapból `false`, és a provider nincs regisztrálva.
- Következő: a CI-ben ellenőrizni a provider DTO/POST és tenant verification útvonalat; a kiállítást csak a kibocsátói profil tényleges tesztfiókos egyezése és jogi mező-ellenőrzés után bekapcsolni. Billingo lezárása után a következő számlázási mérföldkő NAV.

### 2026-12-03, Codex, Billingo v3 kibocsátói profil végpont
- Készült: a hivatalos fejlesztői changelog 3.0.15.22-es bejegyzése említi a `GET /organization-settings/profile` végpontot, amely az örökölt `GET /organization` adószám-only válaszánál részletesebb profilt ad. A v3 tesztkulccsal végzett csak olvasó kérés HTTP 200-at és nevet, strukturált címet, adószámot, csoportazonosítót, EU-adószámot és vállalkozási/adózási jelzőket tartalmazó választ adott. Értékeket nem naplóztunk, számlát nem hoztunk létre. Az endpoint hiányzik a lekért SwaggerHub 3.0.15 sémából, ezért integráció előtt a hivatalos changelog és a tesztprofil élő válasza a bizonyíték.
- Következő: a profile válasz teljes, tenant seller snapshothoz kötött validálása és v3 issuance-flow; a `DocumentInsert` továbbra sem tartalmaz `invoice_date` mezőt, ezért kiállítási dátum-szabályt kell alkalmazni, mielőtt a capability feloldható.

### 2026-12-03, Codex, Billingo v3 konfigurációs katalógus
- Készült: a hivatalos Billingo OpenAPI 3.0.15 alapján a beállítási oldal a `GET /document-blocks?type=invoice` és `GET /bank-accounts` végpontból töltheti be az elérhető v3-as azonosítókat; a listák lapozottak, a bankszámlaszám csak utolsó négy karakterrel jelenik meg. A végpont jogosultságvédett és csak a Billingo credentialt használja. A felhasználó engedélyezte a v2-t, de külön kérés nélkül nem építjük be: a hivatalos v2 dokumentáció elavultként jelöli, a v3 az ajánlott út.
- Kipróbálva: `git diff --check` sikeres. PHPUnit, frontend check, Pint, Larastan és teljes Docker CI nem futott.
- Következő: a konfigurációs katalógus célzott CI-ellenőrzése; a számlakiállítás továbbra is fail-closed, amíg a v3 által nem fogadott `invoice_date` és a teljes kibocsátói pillanatkép biztonságos szerződése nincs rendezve.

### 2026-12-02, Codex, Billingo reconcile provider-dátum
- Készült: a reconcile a Billingo `Document.invoice_date` mezőt szigorúan validálja és továbbadja az Invoicing provider eredménynek; hiányzó/hibás dátumnál nem zárja Issued státuszba.
- Kipróbálva: Pint 2 fájlon, `php -l`, célzott PHPUnit 14 teszt / 55 assertion MariaDB 12.3.3-on, célzott Larastan 0 hiba. Élő API és teljes CI nem futott.
- Következő: a friss #67 GitHub CI ellenőrzése; issuance capability továbbra is fail-closed.

### 2026-12-02, Codex, közvetlen Billingo issue fail-closed regresszió
- Készült: a provider `issue()` azonnali tiltással kezdődik, amíg az immutable `invoice_date` és a teljes seller snapshot nem része a támogatott Billingo contractnak. A felesleges issue előtti Billingo GET/POST út eltávolítva.
- Kipróbálva: `php -l` és mindkét staged/unstaged diff-check sikeres; PHPUnit/Pint/Larastan és live API nem futott.
- Következő: CI a friss `main`-nel szinkronizált Billingo ágon; issue capability marad kikapcsolva.

### 2026-12-02, Codex, tenant konfigurációs felület
- Készült: Inertia oldal számlatömb- és bankszámla-beállításhoz, explicit VAT mapping CRUD-hoz és számlánkénti partner mappinghez; az Invoicing oldal csak a Billingo útvonal regisztrálásakor mutat linket. A beállítási API JSON és Inertia használatot is kezel.
- Kipróbálva: `git diff --check` és az öt módosított PHP-fájl `php -l` ellenőrzése sikeres PHP 8.6.0-val; a PHP 8.5 Docker CI, Pint, frontend check és PHPUnit nem futott.
- Következő: a teljes CI, majd a nyitott adapter-leképezés és jogosultsági tesztek alapján folytatni.

### 2026-12-02, Codex, Billingo issue payload előkészítése
- Készült: a tenant settings, snapshot-alapú partner mapping és explicit VAT mapping alapján előállítható a Billingo API v3 normál számlakérése. A Core preflight ellenőrzi a tenant mappingeket és a dátum szerinti VAT treatmentet külső HTTP nélkül; a mapping, mapper és provider scoped életciklusú, hogy a worker-kérések ne őrizhessenek korábbi tenant contextet. A közvetlen `issue()` továbbra is fail-closed, külső POST nincs.
- Korlát: a hivatalos Billingo `DocumentInsert` séma nem fogad `invoice_date` mezőt, ezért a Core számladátum nem küldhető át és nincs biztonságos szabály a szolgáltatói dátum előzetes rögzítésére. A `GET /organization` válasz csak az organization adószámát adja, ezért a teljes aktuális seller snapshotot a mutáció előtt sem lehet ellenőrizni. A provider registry és `supportsOperation()` továbbra is kikapcsolt; módosítás/sztornó is tiltott. Deviza csak HUF, mert a Core még nem ad árfolyam-snapshotot.
- Kipróbálva: a módosított PHP-fájlok `php -l` és mindkét indexelt diff `git diff --check` sikeres PHP 8.6.0-val; PHPUnit/Pint/Larastan és élő API nem futott.
- Következő: B16 Docker CI a Billingo adapter ágon, a számladátum-korlát megoldása, majd csak utána provider dispatch engedélyezése.

## Friss állapot (2026-12-03)

- A Billingo v3 `organization-settings/profile` válaszát a beállítási felületről indított, jogosultságvédett ellenőrzés egyezteti a tenant seller profillal (név, adószám, ország, irányítószám, város, cím, megadott csoport- és EU-adószám). A kiválasztott számlatömbnek és bankszámlának szerepelnie kell a v3 katalógusban, a bankszámlaszámnak egyeznie kell a tenant bankAccount/IBAN mezővel. Csak app-key HMAC és időbélyeg marad az adatbázisban; beállításváltozáskor a proof törlődik.
- A v3 POST-útvonal és reconcile közös, tenant-szintű, 32 hex karakteres hash `vendor_id`-t használ; az operation key nincs kiküldve. A számlakiállítás csak a `Europe/Budapest` szerinti aktuális számladátummal fogadható el, a Billingo visszaadott dátumának pontosan egyeznie kell.
- `invoicing-billingo.issuance_enabled` alapértéke `false`; módosítás/sztornó nem támogatott, a modul provider registryjébe nincs felvéve. API POST nem történt, jogi mező-ellenőrzés és teszt/CI még hátravan.

- Billingo saját tenant-beállítás, partner- és explicit ÁFA-mapping táblák/modellek, tenant-scoped repository és buyer-snapshot HMAC fingerprint került a külön mapping PR-be.
- A vevő-pillanatképből csak alkalmazáskulccsal készített, tenantonként eltérő fingerprint tárolódik; nyers vevőadatot a mapping tábla nem tárol.
- Application key rotációja után a fingerprint újragenerálódik; külön kulcsrotációs támogatásig a partner mappingeket újra fel kell venni.
- A normál issue API-kéréstérkép elkészült, de a provider selection és `supportsOperation()` továbbra is false; módosítás/sztornó fail-closed. Deviza csak HUF, mert a Core még nem ad árfolyam snapshotot. A partner mapping GET/PUT/DELETE API szerveroldali InvoiceDirectory lookupot, invoicing.invoices.manage jogosultságot és numeric partner_id validációt használ; PII/fingerprint HTTP input nem fogadható el. A törlés tenant context és invoice tenant-egyezés után HMAC fingerprint alapján történik.
- Teszteredmény a PR CI után kerül rögzítésre; éles API-hívás nem történt.

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Billingo adapterre vonatkozik.

## Cél

Billingo API v3 integráció az Invoicing provider szerződésén keresztül. A NAV Online Számla itt csak kiállított Billingo-dokumentum státuszának lekérésére szolgál; a NAV-adatszolgáltatás külön modul.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- API-kulcs kizárólag tenantonkénti `InvoiceProviderCredentials` objektumból olvasható.
- Kapcsolatpróba a `GET /documents?per_page=1` végponttal működik.
- Bizonytalan művelet egyeztetése a `GET /documents/vendor/{vendor_id}` végponttal történik; egyezés hiánya nem indít ismételt kiállítást.
- Az egyeztetés csak az eredeti számla normál/módosító/sztornó típusának megfelelő provider dokumentumot fogadja el.
- PDF a `GET /documents/{id}/download`, NAV-státusz a `GET /documents/{id}/online-szamla` végponton kérhető le.
- A NAV-státusz olvasó csak a formai ellenőrzésen átment `status` kódot adja vissza; teljes provider payloadot nem továbbít.
- A tenant settings GET/PUT, partner mapping GET/PUT/DELETE és VAT mapping GET/POST/DELETE backend végpontjai `invoicing.invoices.manage` jogosultság mögött vannak. A partner mapping szerveroldali, tenant-scoped invoice lookupot használ; nyers vevőadat vagy kliensoldali fingerprint nem fogadható el. A kiállítás, módosítás és sztornó fail-closed marad.
- A provider nincs regisztrálva az Invoicing választható adapterei között, amíg a provider-specifikus konfiguráció, mapping és kötelező mező-ellenőrzés nincs kész.
- A választest és a titkok nem kerülnek naplóba vagy hibaüzenetbe.

## Nyitott feladatok

- A provider kiállítása csak a jogi számlatartalom és a provider konfigurációs felület CI-ellenőrzése után értékelhető újra. A `DocumentInsert` nem fogad `invoice_date` mezőt; az implementáció ezért kizárólag mai számladátumot enged, de a szolgáltatói tesztfiókos POST-minta és visszatérő mezők még nincsenek ellenőrizve.
- A v3 tesztprofil API-kulcsával korábban csak olvasó próba történt; a kapcsolat működött, és egy letöltött PDF szövegében megjelent a `TESZT` jelölés. Új számlát ebben a körben nem hoztunk létre.
- A beállítási oldal v3 katalógusbetöltése az API dokumentációja alapján elkészült; ellenőrző teszt és CI még nem futott.

## Átadási napló

### 2026-12-02, Codex, PR #67 Pint lint javítás
- Készült: a CI két Pint-jelzése alapján a provider fájl fölösleges záró üres sora eltávolítva; a mapper import-sorrendje és `continue` előtti sortörése a Laravel formátumhoz igazítva. A provider műveletek továbbra is fail-closed.
- Kipróbálva: PHP 8.5 Dockerben célzott `pint --test` sikeres; mindkét módosított PHP-fájl `php -l` és `git diff --check` sikeres. Teljes CI és Billingo API nem futott.
- Következő: friss PR #67 lint és kötelező `CI Gate` ellenőrzés.

### 2026-12-02, Codex, settings UI és partner input CI-javítás
- Készült: Inertia facade import a package namespace-re javítva; partner mapping API a nyers vevőadat és fingerprint mezőket tiltja.
- Kipróbálva: `git diff --check` és controller `php -l` sikeres; PHPUnit CI-val fut újra.
- Következő: új CI eredmény és további statikus diagnosztika.

### 2026-12-02, Codex, Billingo beállítási oldal Pint javítása
- Készült: a CI `46875717169`, frontend job `143446481757` pontos hibája alapján a `Settings.vue` formázási eltérései javítva.
- Kipróbálva: `npm run check -- --fix` és az ezt követő `npm run check` sikeres; CI build és lint lépése sikeres volt, ezt követően csak a `vp check` bukott a formázási hibán. PHPUnit és külső Billingo API nem érintett.
- Következő: a friss commit teljes CI-jának ellenőrzése.


### 2026-12-02, Codex, PR #62 main-konflikt feloldása
- Készült: a main ág naplóütközése feloldva az összes handoff-bejegyzés megtartásával; a Billingo issue/módosítás/sztornó továbbra is fail-closed.
- Kipróbálva: konfliktusjelölők eltávolítva, git diff --check sikeres.
- Következő: merge commit utáni PR CI ellenőrzése.


### 2026-12-02, Codex, Billingo Pint utókövetés
- Készült: CI #232 egyetlen lint hibája javítva a controller üres konstruktorának Pint formátumával; issue/módosítás/sztornó továbbra is fail-closed.
- Kipróbálva: CI #232 Pint jelzése felhasználva; célzott Pint ellenőrzés sikeres, `git diff --check` sikeres. Éles API-hívás nem történt.
- Következő: az új CI futás ellenőrzése.

### 2026-12-02, Codex, Billingo partner mapping API
- Készült: tenant-scoped partner mapping GET/PUT/DELETE és célzott feature tesztek; a provider issue, módosítás és sztornó továbbra is fail-closed, és nincs regisztrálva.
- Kipróbálva: CI #224 a legutóbbi ellenőrzéskor függőben/queue-ban volt. Helyi PHP/PHPUnit nem futott, mert a Docker hálózati subnet pool elfogyott (`all predefined address pools have been fully subnetted`). `git diff --check` ellenőrizve.
- Következő: CI #224 eredményének ellenőrzése; konfigurációs UI elkészítése.

### 2026-12-02, Codex, Billingo VAT mapping API
- Készült: jogosultságvédett VAT mapping listázás, létrehozás és törlés; tenant-szeparációs, authorization és validációs feature teszt. Partner mapping API nyitott a szerveroldali invoice lookup hiánya miatt.
- Kipróbálva: `git diff --check`, PHP syntax check és PHPUnit eredmény lent/frissítendő.
- Következő: a PHPUnit futtatás és partner lookup kialakítása.

### 2026-12-02, Codex, Billingo settings API
- Készült: tenant-scoped settings GET/PUT végpont és role/tenant/validáció feature teszt; titok/API-kulcs nem része a végpontnak.
- Kipróbálva: `git diff --check`; Docker PHPUnit nem indult, mert a Docker hálózati címtartománya elfogyott.
- Következő: a teszt futtatása felszabadult Docker subnet mellett, majd partner/VAT CRUD API és PR.

### 2026-12-02, Codex, Billingo eredeti számla referenciájának ellenőrzése
- Készült: a módosító/sztornó művelet a meglévő eredeti DTO `providerInvoiceId` mezőjét követeli meg és ellenőrzi az eredeti invoice ID-t és provider-kódot; új általános mezőt nem vezet be. Regressziós teszt a fail-closed viselkedéshez.
- Kipróbálva: `git diff --check`; Docker/PHPUnit még nem futott.
- Következő: a PR CI futásban ellenőrizni a tesztet.

### 2026-12-02, Codex, Billingo egyeztetési művelettípus
- Készült: reconciliation összeveti a visszaadott Billingo dokumentumtípust az invoice normal/modification/storno típusával; eltérésnél uncertain marad. Regressziós teszt készült.
- Kipróbálva: `git diff --check`; Docker/PHP-teszt nem futott.
- Következő: a B16 PR CI eredményét ellenőrizni; a Billingo issue API továbbra is fail-closed a hiányzó mezők miatt.

### 2026-12-02, Codex
- Készült: Billingo API v3 olvasó/egyeztető adapter és fail-closed kiállítási határ.
- Kipróbálva: hivatalos OpenAPI 3.0.15 mező- és végpontellenőrzés. Kódteszt és Docker CI még nincs.
- Következő: B16-on teljes CI, majd a nyitott Invoicing-szerződés áttekintése.

### 2026-12-02, Codex, CI #227 fix
- Changes: fixed controller import and constructor formatting; partner API feature setup creates invoices through the Invoicing JSON endpoint, avoiding direct cross-module model use and missing tenant context.
- Verified: diff check and PHP syntax checks passed for the controller, tenant concern, and feature test. Docker CI could not start because all predefined Docker address pools are subnetted.
- Not run: PHPUnit, Pint, and phpat because Docker could not create its network. No live Billingo API call.
- Next: inspect PR CI for this fix.
