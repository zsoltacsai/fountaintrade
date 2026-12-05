### 2026-12-03, Codex, NAV hitelesítőadat-megosztás és HU eNyugta
- Készült: az Invoicing titkos, bérlői NAV technikai hozzáférését a NAV Incoming és külön `ReceiptData` modul használja; az Invoicing oldal csak HU bérlőnek mutatja a beállítási hivatkozásokat. Az eNyugta külön mérföldkő, nem a NAV Online Számla része.
- Kipróbálva: ebben a szakaszban automatikus kódellenőrzés és PHPUnit még nincs; külső NAV-hívás nem történt.
- Következő: az eNyugta NAV-kategória, sorszám és módosító-bizonylat megfeleltetése; küldés marad tiltva, amíg ezek és az idempotens egyeztetés nincsenek igazolva.

### 2026-12-02, Codex, Billingo ág main-szinkron a #61 merge után
- Készült: a PR #67 tiszta worktree-jébe beolvasztottam az aktuális `origin/main` (`2d33e4f`) változásait, köztük a már merge-elt #61 Számlázz adaptert. A kézi ütközés a közös átadási naplóban és Invoicing `AGENTS.md`-ben volt; mindkét ág bejegyzéseit megtartottam. Az importált hivatalos XSD fixture-ökből eltávolítottam a záró whitespace-t.
- Kipróbálva: a merge-elt fájlokra `git diff --cached --check` sikeres. A #61 GitHub CI-ja 7/7, a #67 korábbi SHA-jának CI-ja 7/7 zöld; a #67 új main-szinkron utáni GitHub CI még szükséges. A lokális #67 CI a merge közben indult, ezért nem tekintem az új állapot teljes ellenőrzésének.
- Következő: a szinkron commit pusholása, majd a friss #67 CI megvárása és csak zöld `CI Gate` után merge.

### 2026-12-02, Codex, Billingo provider invoice date reconciliation
- Készült: a Billingo reconcile a Document válasz dátumát validálja és továbbadja az `InvoiceProviderResult`-ban; hiányzó/rossz dátum miatt nincs `Issued` lezárás.
- Kipróbálva: célzott PHPUnit 14/55 zöld MariaDB 12.3.3-on; Larastan 0 hiba; Pint és PHP syntax zöld. Live API nincs.
- Következő: PR #67 friss CI; issuance marad fail-closed.

### 2026-12-02, Codex, Billingo ág frissítése provider dátum szerződéssel
- Készült: a `main`-ből érkező provider által visszaadott számladátum persistálása integrálva a Billingo issue ágba; meglévő adapterkorlátok és fail-closed működés változatlan.
- Kipróbálva: merge eredmény ellenőrizve; teljes adapterteszt és CI még hátra van.
- Következő: PR #67 friss CI; issuance engedélyezése továbbra is blokkolt.

### 2026-12-02, Codex, Számlázz reconcile válaszfeldolgozás
- Készült: a hivatalos sikeres XML válasz `szamla/alap` mezői alapján történik a bizonylatszám, típus és provider által igazolt keltezés feldolgozása; típuseltérés és érvénytelen dátum nem zárja le a műveletet.
- Kipróbálva: PHP 8.5 Dockerben Pint sikeres; a célzott 15 teszt/57 assertion és a célzott Larastan zöld; élő API nincs.
- Következő: friss PR #61 teljes CI; a Számlázz issue capability továbbra is kikapcsolt.

### 2026-12-02, Codex, provider által igazolt számladátum integrálása
- Készült: a `main`-ből érkező `InvoiceProviderResult::invoiceDate` mező és szinkron/asenkron persistálás integrálva a Számlázz adapterágba; a naplóütközés mindkét ágának tartalma megmaradt.
- Kipróbálva: Pint és PHP 8.5 szintaxisellenőrzés az öt érintett PHP-fájlon sikeres; PHPUnit és teljes CI még nincs.
- Következő: friss PR #61 CI; provider capability továbbra is kikapcsolva.

### 2026-12-02, Codex, #62 merge és #66 main-szinkron
- Készült: a tenant-scoped Billingo konfigurációs API a #62 PR-rel bekerült a main ágba; a friss main integrálva a #66 preflight worktree-be, a közös naplóbejegyzések adatvesztés nélkül egyesítve.
- Kipróbálva: a #62 CI Gate zöld; a merge-elt érintett PHP fájlok `php -l` ellenőrzése és `git diff --cached --check` sikeres. A #66 friss teljes CI még hátravan.
- Következő: a merge commit pusholása és a #66 CI ellenőrzése.

### 2026-12-02, Codex, #66 Pint stílushiba
- Készült: eltávolítottam a `InvoiceProviderLifecycleTest` metódusai közötti fölösleges üres sort; a GitHub lint log egy Pint stílushibát jelzett.
- Kipróbálva: `php -l` és `git diff --check` sikeres; Pint/PHPUnit helyben nem futott.
- Következő: a friss #66 CI-ban igazolni a lint és a teljes ellenőrzés sikerét.

### 2026-12-02, Codex, számlasor VAT treatment snapshot
- Készült: kezelés mentése/kiolvasása és issue előtti Core-egyezés ellenőrzése; mismatch esetén provider issue() hívás tiltott. Teszt DB/DTO snapshotot és explicit no-call elvárást rögzít.
- Kipróbálva: git diff --check sikeres; PHPUnit még nem futott.
- Következő: Invoicing célzott teszt, Pint és teljes CI.

### 2026-12-02, Codex, VAT snapshot dátum és sztornó
- Készült: a számlasor treatment a dokumentum dátuma szerint oldódik fel, a sztornó pedig átveszi az eredeti sor treatment értékét; mindkettőre regressziós teszt került.
- Kipróbálva: `git diff --check` és PHP lint sikeres PHP 8.6.0-val; PHPUnit/Pint/Larastan még nem futott.
- Következő: a teljes PHP 8.5 Docker CI eredményének ellenőrzése.

### 2026-12-02, Codex, PDF retry lifecycle teszt
- Készült: a preflight művelettípus-teszt most a queue fake-elésével ellenőrzi az archiváló job ütemezését, hogy a PHPUnit `sync` queue ne próbálja külső PDF nélkül az archiválást.
- Kipróbálva: az eredeti B16 futás reprodukálta a `ArchiveInvoicePdf.php:67` kivételt; az archiváló teszt 2/2 (7 assertion), a javított lifecycle tesztfájl 6/6 (52 assertion) teszttel zöld PHP 8.5 Dockerben.
- Következő: PR #66 teljes CI.

# Invoicing modul – ügynöki leírás

### 2026-12-02, Codex, adapter preflight állapot pontosítása
- Készült: rögzítettem, hogy Billingo implementál hálózat nélküli `InvoiceProviderPreflight`-et, Számlázz nem; mindkét adapter issue és operation capability továbbra is fail-closed. A #61 és #67 CI zöld a felhasználó jelzése szerint.
- Kipróbálva: `git diff --check` sikeres; provider API-t nem hívtam.
- Következő: hivatalos tesztkörnyezetben ellenőrizni a dátum-, eladó- és bizonylat-egyeztetési szerződést, majd csak bizonyított readiness után bármilyen issue capability engedélyezését mérlegelni.

### 2026-12-02, Codex, VAT snapshot seed CI-javítás
- Készült: a metadata round-trip teszt explicit betölti a `CountryVatSeeder` katalógust, hogy a HU `standard` kulcs Core-kezelése Standard legyen a snapshotban.
- Kipróbálva: `git diff --check` és a teszt `php -l` sikeres; PHPUnit/Docker CI ezen a gépen nem futott.
- Következő: a push utáni #64 tests eredmény ellenőrzése.

### 2026-12-02, Codex, VAT treatment issue guard CI
- A CI szerint a tárolt számlasor `vat_treatment` szöveg; az issue guard most enumra alakítva ellenőrzi az immutable snapshotot. A provider mock tesztek explicit képességet adnak meg és helyes „nem történt hívás” ellenőrzést használnak.
- A fókuszált CI újrafuttatása még szükséges.

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak az Invoicing modulra vonatkozik.

## Felelős

- Ügynök: **Invoicing** (a terv 8. pontja). Ág: `feature/invoicing-mvp`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

A számlázás magja: vevő-pillanatképpel rendelkező piszkozat- és kiállított számlák, tenant-szintű számozás, módosító/sztornó dokumentumok és provider-szerződés. A külső számlázó-modulok, NAV-adatszolgáltatás és PDF-renderer külön szeletek.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `invoicing_invoices` / `invoicing_invoice_lines` táblák; `Invoice` / `InvoiceLine` a `BelongsToTenant` traittal.
- Piszkozat életciklus: létrehozás, lista, szerkesztés, törlés; kiállítás után a bizonylat nem szerkeszthető vagy törölhető.
- Kiállítás: provider nélkül csak local/testing fejlesztői számozás; aktív provider esetén műveletet előbb `uncertain`-ként foglal, majd külső hívást tranzakción kívül végez. Ismeretlen válasz esetén nincs automatikus újraküldés.
- Módosító piszkozat kiállított számlához kapcsolható; sztornó piszkozat az eredeti összegek és sorok pontos negatívjával készül, egy eredeti számlához legfeljebb egy sztornó.
- `Contracts\InvoiceProvider`: szinkron/async issue, enqueue, módosítás, sztornó, bizonytalan művelet lekérdezése, kapcsolatpróba és PDF-lekérés felülete.
- `Contracts\InvoiceProviderPreflight`: a provider helyi konfigurációját és mappingjeit a művelet-foglalás előtt ellenőrző, külső hálózati hívást nem végző kapu (`isLocallyReady`); hiányzó implementáció vagy nem kész állapot esetén a kiállítás fail-closed.
- `Contracts\InvoiceProviderRegistry` és `InvoiceProviderSettingsDirectory`: adaptermodul-konfigurációból provider-feloldás, bérlőnként egy aktív provider, provider-kódonkénti titkos hitelesítőadatok. Provider beállítás olvasása: `GET /app/invoicing/provider`; mentés/kiválasztás: `PUT /app/invoicing/provider`.
- Hitelesítőadat csak a `InvoiceProviderCredentials::secret()` metódussal olvasható; az objektum JSON/debug kimenete maszkolt, szerializálása hibát dob. A provider-választás `invoicing.provider.selected` auditot ír, titok nélkül.
- Az `invoice-provider` képességet csak adapter-modul deklarálja; az Invoicing mag nem provider.
- A vevő adatai (név, adószám, ország, irányítószám, város, cím) a számlára másolt **pillanatkép**; a modul nem függ a Customers modelltől. Kiállításkor az eladó számlázási adatai is pillanatképként mentődnek.
- Az eladói snapshot a Core `TenantInvoiceProfileDirectory`-ből jön, tenant-kontextus szerint; a kapcsolattartói személyes adatok nem részei a számlasnapshotnak. Módosító/sztornó esetén az eredeti eladói snapshot és provider-kód marad.
- A `FT-{tenant}-{év}` számsor csak ideiglenes fejlesztői számozás; szolgáltatói adapterre kötésig nem jelenti jogi számla kiállítását.
- A fejlesztői számozó alapból ki van kapcsolva (`invoicing.development_issuer.enabled=false`), és bekapcsolva is csak `local` vagy `testing` alkalmazáskörnyezetben használható. Éles kiállításhoz konfigurált provider adapter szükséges.
- Az összegek a bérlő pénznemében, a Core `VatCalculator`-ral; a tétel nettó egységár + mennyiség + ÁFA-kulcs. A mértékegység és explicit ÁFA-kód a szerződésben tárolható.
- `/app/invoicing` oldal (kiállítás, módosító- és sztornópiszkozat) és `/app/invoicing/help` súgó, en/hu; JSON-válasz is.
- `Invoicing\Events\InvoiceDrafted` / `InvoiceUpdated` / `InvoiceDeleted` / `InvoiceIssued` és `RecordInvoiceAudit`.
- A Könyvelőnek `invoicing.invoices.view` olvasási jogosultsága van; kezelési és kiállítási joga nincs. Nincs feature flag.

## Elfogadási feltételek

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | A és B bérlő, B-nek piszkozata | A listáz | B piszkozata nem látszik | Teszt |
| 2 | A felhasználója | B piszkozatát módosítja/törli | 404, B piszkozata változatlan | Teszt |
| 3 | Vezető | érvényes piszkozatot hoz létre | a vevő-pillanatkép és a nettó/ÁFA/bruttó mentődik, audit készül | Teszt |
| 4 | Vezető | a piszkozatot módosítja | a tételek cserélődnek, az összegek újraszámolódnak, audit készül | Teszt |
| 5 | Vezető | a piszkozatot törli | a számla és a tételek törlődnek, audit készül | Teszt |
| 6 | hiányzó vevőnév, rossz országkód, üres tételek, rossz mennyiség/ár/ÁFA | létrehozás | 422 a megfelelő mezőn, nem keletkezik számla | Teszt |
| 7 | kisbetűs országkód | létrehozás | nagybetűsre normalizálva mentődik | Teszt |
| 8 | Pénztáros vagy Könyvelő | listázna vagy kezelne | 403 | Teszt (mátrix) |
| 9 | nincs bérlő-kontextus | a szerződést hívja | `MissingTenantContext` | Teszt |

## Nyilvános szerződések

- `Contracts\NavTechnicalUserCredentials` és `NavTechnicalUserSettingsDirectory`: a bérlő NAV technikai felhasználójának (belépési név, jelszó, adószám, aláírókulcs, cserekulcs) titkos, tenant-scoped tárolása és olvasása. A titok csak a `secret(név)` metódussal olvasható, a JSON-kimenet csak a `configured` értéket adja; a `save()` a mentett kulcsokat egészíti ki. A NAV Incoming és a ReceiptData modul használja.
- `Contracts\InvoiceDirectory`: `find(id): ?InvoiceData`, `recent(limit = 20): list<InvoiceData>`, `between(CarbonImmutable $from, CarbonImmutable $to): list<InvoiceData>` (zárt időszak, `created_at` szerint); bérlőre szűrve, kontextus nélkül `MissingTenantContext`.
- `Contracts\InvoiceData` (teljesítés/fizetési határidő, fizetési mód, nyelv és külön provider-próba idő), `InvoiceLineData` (mértékegység és explicit ÁFA-kód), `InvoiceProviderResult` (provider kiállítási időpont és opcionálisan a ténylegesen visszaadott számladátum), `InvoiceStatus` (`Draft`, `Issued`, `Uncertain`), `InvoiceType` (`Normal`, `Modification`, `Storno`), `InvoiceProvider`, `InvoiceProviderPreflight`, `InvoiceProviderRegistry`, `InvoiceProviderSettingsDirectory`, `InvoiceProviderCredentials`.

## Kiadott események

- `InvoiceDrafted`, `InvoiceUpdated`, `InvoiceDeleted` (`tenantId`, `invoiceId`, vevőnév, pénznem/összegek, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.
- `InvoiceProviderSelected` (`tenantId`, `providerCode`, `actorId`, `occurredAt`, `toAuditContext()`); a `RecordProviderSelectionAudit` csak a provider-kódot naplózza.
- `NavTechnicalUserCredentialsChanged` (`tenantId`, `actorId`, `set`, `changed`, `removed`: mezőnevek listái, `occurredAt`, `toAuditContext()`): a `NavTechnicalUserSettingsDirectory::save()` adja ki, ha legalább egy mező változott; érték, hash vagy részlet nem része.
- `Invoices\RecordInvoiceProviderResult::record()` az async provider-feladatok tenant-scope-olt eredménykapuja; csak a műveletkulccsal egyező bizonytalan számlát zárhat le, az `InvoiceIssued` eseményt egyszer küldi ki.

## Figyelt események

- A saját négy eseményét a `RecordInvoiceAudit` naplózza (`invoicing.invoice.drafted` / `.updated` / `.deleted` / `.issued`, subject `invoicing_invoice`).
- `NavTechnicalUserCredentialsChanged` → `RecordNavCredentialsAudit` (`invoicing.nav_credentials.changed`, subject `nav_technical_user`, a bérlő azonosítójával): csak a mezők neve szerepel `set` / `changed` / `removed` bontásban.

## Táblák

- `invoicing_invoices` (`tenant_id`, `status`, invoice number/type, confirmed issue time, provider attempt time, fulfillment/due dates, payment method/language, original invoice link, provider/PDF references, idempotency key, vevő/eladó-pillanatkép, `currency_code`, net/vat/gross, `note`, `actor_id`; unique `(tenant_id, invoice_number)` és `(tenant_id, operation_key)`).
- `invoicing_number_series` (`tenant_id`, `series_year`, `prefix`, `last_number`; unique `(tenant_id, series_year)`).
- `invoicing_provider_settings` (`tenant_id` unique, `active_provider_code`, `credentials_by_provider` `encrypted:array` cast; a régi providerek credentialjei a váltáskor megmaradnak a korábbi számlákhoz).
- `invoicing_nav_technical_user_settings` (`tenant_id` unique, `credentials` `encrypted:array`; a modell a `credentials` mezőt elrejti).
- `invoicing_invoice_lines` (`tenant_id`, `invoice_id`, `description`, `quantity` `decimal(12,3)`, `unit_price_net`, `vat_rate_basis_points`, nullable `unit` és `vat_rate_code`, net/vat/gross; kompozit FK a számlára, cascade).

## Jogosultságok

- `invoicing.invoices.view` (Tulajdonos, Vezető, Könyvelő) és `invoicing.invoices.manage` (Tulajdonos, Vezető); a mátrix a `docs/permissions.md` `## invoicing` szakaszában.

## Architekt-döntések (2026-12-01)

- `TenantDetail` nem bővül érzékeny számlázási adatokkal. A Core külön `TenantInvoiceProfileDirectory::current()` szerződést ad; ez csak az aktuális tenant-profil számlázási mezőit teszi elérhetővé, kontextus nélkül `MissingTenantContext`-et dob.
- A provider a számlaszám és a kiállítási státusz hiteles forrása. A belső `FT-...` számsor átmeneti teszt/fejlesztői mechanizmus; valós használat előtt providerre kell kötni és eltávolítani vagy a saját PDF-számlázási módra korlátozni.
- Módosító és sztornó bizonylat az eredeti providerhez és eladói snapshothoz kötött. A provider adapter határozza meg az adott szolgáltató jogi tartalmát; a mostani módosító piszkozat teljes javított tételeket tárol.
- Az ismeretlen provider-válasz `uncertain` állapotba vezet, ismételt küldés előtt egyeztetni kell a szolgáltatóval. A queue retry nem jelenthet második számlakiállítást.
- PDF csak privát S3 objektumtárba kerülhet `tenants/{tenant_id}/invoices/{invoice_id}/...` úton; a `pdf_path` nem publikus URL.

## Architekt-döntések (2026-12-02)

- Provider-specifikus partner- és számlatömb-azonosító az adapter tenant-beállításában/mappingjében marad; nem része a közös üzleti számlaadatoknak.
- A számlaadat külön tárolja a teljesítés és fizetés határidejét, a fizetési módot, a nyelvet, a sor mértékegységét és explicit országos ÁFA-kódját. Százalék alapján provider-kódot következtetni tilos.
- A külső küldési próba `issue_attempted_at`; az `issued_at` csak megerősített kiállításkor állhat be. A `InvoiceProviderResult` opcionális szolgáltatói időpontot és a provider által igazolt számladátumot hozhat vissza; utóbbi csak megerősített kiállításkor írhatja felül az előre rögzített dátumot.
- A régi vagy hiányos piszkozat provider adapterben továbbra is fail-closed; a jogi számlakiállítás csak a szükséges üzleti mezők és ország-/provider-ÁFA megfeleltetés jelenlétében kapcsolható be.
- Az adapter `InvoiceProviderPreflight::isLocallyReady()` ellenőrzése az uncertain foglalással azonos tranzakcióban, de minden állapotírás előtt fut; meglévő idempotens művelet visszaadása nem függ új preflight-tól.

## Nyitott feladatok

- A provider PDF-letöltés retryzható tenant-aware queue jobja elkészült; saját-PDF renderer és országkészültség szerinti bekapcsolás még nyitott. Az archiváló privát S3-ba ír és tenant-szűrt végponton szolgál ki.
- Provider-beállítási tároló és választó API elkészült; a szinkron küldés, az async enqueue, az eredmény-visszaírás és mindkét adapter uncertain-egyeztető útja be van kötve. A szolgáltatói tesztfiókos egyeztetés és kibocsátó-adatok összevetése még nincs igazolva.
- Devizás árfolyam és NAV-adatok.
- A provideres kiállítás a Core `VatRateResolver` alapján validálja az explicit országkódot és kulcsot, a számla dátumával; a piszkozatban a kulcs a korábbi adatkompatibilitás miatt opcionális.
- Billingo és Számlázz is implementál helyi `InvoiceProviderPreflight`-et. A readiness csak helyi mezőket és tenant mappinget ellenőriz; egyik adapter issue- és operation capability-je sincs engedélyezve, amíg a provider account/seller egyezés, a szolgáltatói dátumviselkedés és a jogi mezők tesztfiókban nincsenek igazolva.
- A `vat_rate_code` értékeinek központi, országonként validált adókezelési katalógusa; a szolgáltató-adapter nem következtethet a kódból pusztán az ÁFA százaléka alapján.
- Számlakibocsátó-adapterek (Számlázz.hu, Billingo) külön modulok; a mag egy aktív kibocsátót enged bérlőnként. A NAV Online Számla API külön `Invoicing.NavReporting` adatszolgáltatási integráció, nem számlakibocsátó.
- A vevő kiválasztása a Customers szerződésből és a snapshot frissítésének szabálya (jelenleg kézi vevőadatok).
- A piszkozat és a POS-eladás összekötése; most a modul független.
- Lapozás és keresés a számlalistán; most 20 piszkozat.
- Egyidejű, külön adatbázis-kapcsolatokon futó kiállítási terheléspróba.

## Szerződés-igények

- **Architekt:** provider-váltáskor az előző credentials megőrzése most biztosítja a régi számlák olvasását; törlési/rotációs UX és adatmegőrzési idő még tisztázandó.

## Átadási napló

### 2026-12-05, Claude, NAV hitelesítő mentési audit (`feat/audit-invitations-nav-credentials`)
- Készült: az `EloquentNavTechnicalUserSettingsDirectory::save()` a mentés előtti és utáni értékeket összeveti, és ha változott, `NavTechnicalUserCredentialsChanged` eseményt ad ki (`login`, `password`, `tax_number`, `signing_key`, `exchange_key` mezőnevekkel `set` / `changed` / `removed` bontásban); a `RecordNavCredentialsAudit` hallgató `invoicing.nav_credentials.changed` audit sort ír (bérlő, aktor, idő). A mentési pont a hitelesítőadat-tár, ezért a NAV Incoming űrlap és minden más hívó (ReceiptData is) fedett. Érték, hash vagy utolsó karakterek nincsenek a bejegyzésben.
- Szerződésváltozás: az `Invoicing\Events` új eseménye; a `NavTechnicalUserSettingsDirectory` szerződés aláírása nem változott. Nincs új tábla vagy migráció.
- Kipróbálva: `NavTechnicalUserCredentialsAuditTest` (első mentés, csak a módosult mező, változatlan mentés nem naplózódik, üres érték `removed`, aktor nélküli mentés, bérlői elkülönítés, hibás audit nem töri a mentést és nem szivárog a naplóba), `NavIncomingSettingsTest` (HTTP mentés).
- Nincs kipróbálva: NAV hívás nem történt; a törlés művelet nem létezik, ezért csak az üres értékre állítás (`removed`) van tesztelve.

### 2026-12-03, Codex, PDF RustFS integrációs teszt
- Készült: új `#[Group('s3')]` integrációs teszt a valós `s3` lemez privát láthatóságára, a hitelesített PDF útvonalra és a másik bérlő 404 válaszára; az objektumot a teszt után törli. A két bérlő elkülönítését egy tesztfolyamatban ellenőrzi. Provider API-hívás nincs.
- Kipróbálva: `git diff --cached --check` sikeres. Teszt és statikus ellenőrzés nem futott. A helyi Docker socket nem elérhető, a B16 Docker-hálózat poolja kimerült; nincs igazoltan szabad alhálózat.
- Nincs kipróbálva: RustFS valódi ACL/láthatóság, PHPUnit, Pint, Larastan és teljes CI.
- Következő: PR CI a self-hosted runneren; CI nélkül a teszt eredménye nem tekinthető igazoltnak.

### 2026-12-02, Codex, provider integrációk CI-zárása és fail-closed döntés
- Készült: a #61–#68 Invoicing PR-ok mind merge-elve; a Core seller/VAT szerződések, provider registry és tenant kiválasztás, uncertain állapotgép, PDF privát S3-archívum, Számlázz XML-egyeztetés, Billingo konfiguráció/mapping és mindkét adapter előkészített issue/reconcile útja a `main` része. A Billingo adapterben hálózat nélküli `InvoiceProviderPreflight` is van; a Számlázz adapterben nincs.
- Döntés: mindkét adapter `supportsOperation()`/kiállítási capability maradjon kikapcsolva. A Billingo preflight csak a helyi tenant konfigurációt, mappingeket és VAT-kezelést ellenőrzi; az `issue()` fail-closed, mert a dokumentált létrehozási kérésben nincs tervezett számlakelte mező, és az organization válasz nem igazolja a teljes eladó-pillanatképet. A Számlázz `issue()` szintén fail-closed, és preflight implementáció, valamint teljes kötelezőmező-igazolás még szükséges. Élő API és könyvelői/jogi jóváhagyás nem történt.
- Kipróbálva: a #67 `1c3a771bfd517512271bb4092cb0c888f2fb605a` commit helyi Docker CI-ja 0 kilépési kóddal: Pint 829 fájl, 1268 fordítási kulcs, PHPStan 0 hiba, PHPUnit 1351/6959, frontend build/type-check, `vp check`, ShellCheck, Bats 89/89. A kompatibilitási próba helyben worktree-előzmény hiányában kimaradt; a GitHub CI 7/7 (`CI Gate` zöld).
- Következő: hivatalos tesztkörnyezetben adapterenként igazolni a teljes seller/date/VAT/művelet-egyeztetési szerződést; csak teljes preflight és teszt után a kiállítás engedélyezése. Saját PDF-renderer, országkészültségi szabályok, provider-selected UI végigjátszása és külön adatbázis-kapcsolatokon futó kiállítási terheléspróba továbbra is nyitott.

### 2026-12-02, Codex, preflight és művelettípus zárolása
- Készült: a művelettípus a zárolt számla állapotából származik, a provider capability/preflight és a külső kérés ugyanazt az értéket kapja; módosító számlára regressziós teszt készült.
- Kipróbálva: `git diff --check` és három érintett PHP-fájl `php -l` ellenőrzése sikeres; PHPUnit nem futott, nincs `vendor/bin/phpunit`, a Docker socket nem érhető el.
- Következő: PR #66 CI-ban ellenőrizni a módosító számla esetet.

### 2026-12-02, Codex, provider preflight szerződés
- Készült: az `InvoiceProviderPreflight` kontraktus és az issue folyamatba illesztése; hiányzó vagy nem kész adapter nem tud uncertain foglalást létrehozni. A preflight a seller snapshotot, számlát, műveletet, eredeti számlát és tenant credentialt kapja.
- Kipróbálva: `git diff --check` és az öt módosított PHP-fájl `php -l` ellenőrzése sikeres. A `bash scripts/worktree-setup.sh` az `.env` létrehozása után Composer telepítésnél elakadt, mert a Docker socket nem érhető el; PHPUnit és CI nem futott.
- Nincs kipróbálva: Billingo/Számlázz adapter konkrét readiness mappingje és élő provider.
- Következő: a célzott Invoicing teszt és CI; a szolgáltató PR-ekben az adaptereknek implementálniuk kell az interface-t a kiállítás engedélyezése előtt.

### 2026-12-02, Codex, Billingo beállítási link
- Készült: az Invoicing index az opcionális Billingo settings route regisztrálásakor, kezelői jogosultsággal jeleníti meg a beállítási hivatkozást; route nélkül a payload változatlan.
- Kipróbálva: kódellenőrzés és Inertia/JSON teszt a Billingo PR-ben készült; PHP/Frontend CI még nem futott.
- Következő: a Billingo konfigurációs felület és API CI-eredményének ellenőrzése.

### 2026-12-02, Codex, PR #65 merge és #64 ág szinkronizálása
- Készült: a #65 PDF-archiválás retry szelet merge-ölve `ef6af4a`-val; a #64 VAT-snapshot ág szinkronizálva az új mainnel, a közös naplókonfliktusok mindkét oldalának megőrzésével.
- Kipróbálva: a #65 hat GitHub CI jobja és CI Gate sikeres. A külön B16 local CI a Docker subnet-pool kimerülésén állt meg, a teszt/statisztikai lépések nem indultak. A szinkronizált #64 munkafán `git diff --check` és az érintett PHP-fájlok `php -l` sikeres.
- Következő: a #64 friss CI ellenőrzése és hibajavítása.

### 2026-12-02, Codex, VAT snapshot statikus típusok és modulfal
- Készült: a prepared számlasor PHPDoc-ja tartalmazza a `vat_treatment` mezőt; a snapshot teszt `VatRateResolver` contract mockot használ Core seeder közvetlen hívása helyett.
- Kipróbálva: `git diff --check` és két érintett PHP-fájl `php -l` sikeres; teljes teszt/static még hátra van.
- Következő: a PR #64 friss CI eredményét ellenőrizni.

### 2026-12-02, Codex, Invoicing Core VAT CI-javítás
- Készült: a PR #64 CI-ben jelzett Pint import- és teljesen minősített névhibái javítva.
- Kipróbálva: `git diff --check` és a két módosított PHP-fájl `php -l` ellenőrzése sikeres PHP 8.6.0-val. Pint és PHPUnit nem futott; GitHub CI szükséges.
- Következő: a friss #64 CI eredményének ellenőrzése, majd a nyitott PDF-archiválási hibák kezelése.

### 2026-12-02, Codex, PDF queue tenantId Larastan javítás
- Készült: az `ArchiveInvoicePdf::tenantId()` `int` visszatérési típusra szűkítve a static ellenőrzés `return.unusedType` diagnosztikája alapján.
- Kipróbálva: `php -l` és `git diff --check` sikeres; a teljes Docker CI még hátravan.
- Következő: a friss PR CI-ban ellenőrizni a Larastan és teszt lépéseket.

### 2026-12-02, Codex, későn elkészülő provider PDF retry
- Készült: a PDF-et még nem visszaadó provider-válasz többé nem zárja sikeresen az archiváló jobot; retryzható hibát ad, különösen a Billingo HTTP 202 feldolgozásához. Regressziós teszt kéri számon ezt az állapotot.
- Kipróbálva: `git diff --check` és a két módosított PHP-fájl `php -l` ellenőrzése sikeres. PHPUnit/Pint/Larastan nem futott; Docker CI szükséges a PHP 8.5 ellenőrzéshez.
- Következő: a PR CI-jában igazolni a retryt és az S3 archiválást.

### 2026-12-02, Codex, Invoicing PDF-archiválás retry
- Készült: provider-issued PDF letöltése külön tenant-aware queue jobba került, 5 próbálkozással és növekvő várakozással; storage/provider hiba most retryzható, a sikeres archíválás idempotens. Sikertelen állapotnál nincs hamis letöltési hivatkozás.
- Kipróbálva: `git diff --check` és az öt módosított/új PHP-fájl `php -l` ellenőrzése sikeres PHP 8.6.0-val. Worktree setup Composer lépése Docker socket jogosultsághiány miatt megállt; PHPUnit/Pint/Larastan nem futott.
- Következő: a külön PR Docker CI-ja ellenőrizze a queue retryt és S3-archívumot; nincs provider API-hívás.


### 2026-12-02, Codex, main merge és Invoicing frontend check
- Készült: az `origin/main` `304aa259e4f335d970ff6028844e479497b51af6` commitja merge-ölve lett; a #56 Invoicing módosítások és a Core feature flag teszt javítása megmaradt. Egyedüli ütközés: `docs/handoff-log.md`, a naplóbejegyzések összevonva.
- Kipróbálva: `git diff --check`; `npm ci` (237 csomag) és `npm run check` sikeres (134 formázott fájl, 121 lintelt fájl). Merge után PHP statikus/tesztellenőrzés és `composer validate --strict` nem futott.
- Következő: a merge eredményét fast-forward pusholni a #56 ágra, ha a távoli head nem mozdult.

### 2026-12-02, Codex, frontend formázási check
- Készült: a #56 PR `vp check` által jelzett `resources/js/pages/invoicing/Index.vue` formázása javítva; `8141091fa8f1f14eaf99203b3e2a6cdce8ed8b87` pusholva a PR ágára.
- Kipróbálva: `npm ci` sikeres (237 csomag); formatter előtti `npm run check` csak az `Index.vue`-t jelezte; `npm run check:fix` sikeres; az ismételt check 134 formázott fájllal és 121 lintelt fájllal zöld. GitHub Actions run 197 (`46805354503`) pending a bejegyzéskor; a helyi `ci frontend` Composer archívumhibán megállt.
- Következő: a #56 CI eredményének ellenőrzése.

Újabb bejegyzés kerüljön felülre.

### 2026-12-02, Codex, provideres kiállítás előtti ÁFA-ellenőrzés
- Készült: a szolgáltatói kiállítás az `uncertain` foglalás előtt ellenőrzi a számla dátumát, seller snapshot országát, soronként az explicit Core `vat_rate_code`-ot és a hozzá tartozó bp-értéket. Hiányzó/eltérő adatnál nem történik provider-hívás vagy állapotmódosítás. EN/HU hibaüzenet és regressziós teszt.
- Kipróbálva: `git diff --check`; PHPUnit/Pint még nem futott.
- Következő: célzott teszt és CI; adapterek továbbra sem képezhetnek provider VAT-kódot százalékból.

### 2026-12-02, Codex, üzleti mezők UI-formázási javítása
- Készült: a #56 PR `vp check` által jelzett `Index.vue` sablonformázása javítva, commit `afbbcc8` pusholva.
- Kipróbálva: `git diff --check`; a korábbi `d254db3` fejen futott frontend check ezt a fájlt jelezte. Az új fejen teljes CI még függőben.
- Következő: zöld CI után merge; a modul nyitott feladatai közül a központi, országonként validált VAT treatment katalógus és az adapter mapping még szükséges az issue guard feloldása előtt.

### 2026-12-02, Codex, Architekt-review és provider üzleti adatok
- Döntés: adapter-specifikus partner-/tömb-azonosító az adapterbeállításban marad; üzleti számlaadat a teljesítés/fizetési határidő, fizetési mód, nyelv, mértékegység, explicit ÁFA-kód. A próbálkozási és kiállítási idő külön mező.
- Készült: DTO, Invoicing expand migráció, validáció, mentés, sztornó-öröklés, JSON-kimenet; próbálkozási idő rögzítése és szolgáltatói kiállítási idő átvétele.
- Kipróbálva: `git diff --check`; PHP/Pint/PHPUnit és Docker CI nem futott.
- Következő: Invoicing UI, strukturált vevőcím és VAT katalógus-validáció; teljes CI B16-on, majd adapter-reconcile hibajavítások.

### 2026-12-01, Codex, provideres kiállítási állapotgép
- Készült: aktív providerrel szinkron issue/módosítás/sztornó küldés, külső hívás előtt `uncertain` foglalás, async eredmény tenant-scope-olt visszaírója, opcionális privát PDF-archiválás és kezelői reconcile gomb/útvonal; regressziós teszt a bizonytalan státusz egyeztetésére és az idempotens lezárásra.
- Kipróbálva: `npm run check` és `git diff --check` zöld. PHPUnit és migráció nem futott: host PHP/Composer nincs, Docker socket tiltott.
- Következő: a PR CI-jában ellenőrizni a PHP-teszteket és statikus elemzést; utána bizonytalan állapot kezelő UI, PDF-renderer és valós provider adapterek.

### 2026-12-01, Codex, seller snapshot és PDF archívum
- Döntés: a Core számlázási profil-szerződés a tenant-kontextusban elérhető, kapcsolattartói személyes adat nélkül; a fejlesztői számozó alapból tiltott, és csak local/testing környezetben használható.
- Készült: seller snapshot létrehozása és megőrzése; módosító/sztornó öröklés; privát S3 PDF-archívum és tenant-ellenőrzött letöltés; provider nélküli kiállítás tiltása alapértelmezésben.
- Kipróbálva: `npm run check`, `git diff --check`. GitHub CI a `0c4c99c` fejre 1271 teszt sikerét és 3 assertion hibát mutatott; az elvárásokat javítottam, a legújabb (`6f832ca`) CI még várat magára.
- Következő: a provider feloldás és tenant-szintű kiválasztás szerződése, majd adapter + aszinkron egyeztetési folyamat.

### 2026-12-01, Codex, tenant-szintű provider-választás
- Készült: konfigurált adapter-regiszter, tenantonként egy aktív provider, provider-kódonkénti titkos hitelesítőadat-tárolás, provider-választó API, dinamikus validáció és titokmentes audit; tesztek a titkosított tárolásra és tenant-elkülönítésre.
- Kipróbálva: `npm run check`, `git diff --check`; PHP-teszt és migráció még nem futott. A korábbi CI-futás a provider API előtti fejre tart, ezért nem igazolja ezt a változtatást.
- Következő: provider-választó bekötése az idempotens kiállítási folyamatba és a provider eredmény-visszajelzőbe.

### 2026-12-01, Codex, kiállítási mag és Architekt-review (Day 8)
- Döntés: provider a hivatalos számlaszám és státusz forrása; az ideiglenes `FT-...` számsor nem jogi kiállítás. Kiállításkor rögzített, bérlői eladói pillanatkép kell; módosítás/sztornó az eredeti providerhez kötött.
- Készült: tenant/év fejlesztői számozás és idempotens issue művelet; Core `TenantInvoiceProfileDirectory` szerződés és Invoicing eladói snapshot; módosító/sztornó piszkozat; `InvoiceProvider` szerződés; privát S3 PDF-archiválás és tenant-szűrt letöltés; Könyvelői olvasási jogosultság; UI, fordítások, migráció és tesztek.
- Kipróbálva: `npm run check` zöld, `git diff --check` zöld. PHP/Composer és Docker jogosultság híján a PHPUnit, migráció, build Wayfinder-része és típusellenőrzés nem zárható le; részletek a központi átadási naplóban.
- Nyitott: Architekt-review a nyilvános szerződésre; teljes kiállítói snapshot mezők Core-ban; PDF és szolgáltató nincs implementálva; módosító tartalom szolgáltatói adaptertől függ.

### 2026-12-01, Claude, piszkozat-számla mag (Day 5)
- Készült: a modul, a két tábla, a `InvoiceDirectory`/DTO-k, a `DraftInvoices` szolgáltatás, a CRUD oldal és súgó, a három esemény és audit, a jogosultságok és a tesztek.
- Kipróbálva: fókuszált tesztek 32/110, teljes készlet, frontend check/build, MariaDB migráció, böngészős folyamat (a központi naplóban).
- Nincs kipróbálva: kiállítás/számozás/PDF/szolgáltató (nincs), angol böngészős kör, éles telepítés.
