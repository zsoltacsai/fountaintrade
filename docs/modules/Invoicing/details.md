# Invoicing modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/Invoicing/AGENTS.md`](../../../modules/Invoicing/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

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
- `/app/invoicing` oldal (kiállítás, módosító- és sztornópiszkozat) és `/app/invoicing/help` súgó, en/hu; JSON-válasz is. A számlalista szerveroldalon lapozott (20/oldal) és kereshető: `page` (legfeljebb 1000, nagyobb érték erre vágódik, nem hibázik), `search` (vevőnév, adószám, számlaszám; a `%`, `_` és `\` szó szerint értendő, legfeljebb 80 karakter) és `status` (`draft`, `issued`, `uncertain`; ismeretlen érték figyelmen kívül marad) lekérdezési paraméter, a válaszban `pagination` és `filters`; a Billingo által használt `InvoiceDirectory::recent()` változatlan.
- `Invoicing\Events\InvoiceDrafted` / `InvoiceUpdated` / `InvoiceDeleted` / `InvoiceIssued` és `RecordInvoiceAudit`.
- A Könyvelőnek `invoicing.invoices.view` olvasási jogosultsága van; kezelési és kiállítási joga nincs. Nincs feature flag.
## Adatalanyi jogok (7a. S7)

- `Privacy\InvoiceBuyerPersonalDataSource` és `Privacy\InvoiceBuyerPersonalDataEraser` (`customer` tárgy, `priority()` 50). A számla nem hivatkozik a vevő rekordjára, ezért az egyezés a vevő adószámán (`CustomerDirectory::find()->taxNumber`, pontos egyezés a `buyer_tax_number` mezővel) alapul; adószám nélküli vevőhöz nem talál számlát. Az export a számla vevő-pillanatképét adja. A számla a törvényi megőrzési ideig érintetlen: a törlő csak `retained` darabszámot jelent (jogalap `accounting_records`), nem módosít. A modul új függősége: `customers` (`module.json` `requires`).

- `Privacy\InvoicingTenantData` (S8; `TenantDataEraser`, `priority()` 50): a munkaterület törlésekor a számlázó szolgáltatók és a NAV technikai felhasználó titkos beállításai (`invoicing_provider_settings`, `invoicing_nav_technical_user_settings`), az API tokenek, hozzáférések és a hívásnapló (`invoicing_api_*`) törlődnek; a számlák és az API-kérések naplója (idempotencia) a törvényi megőrzési ideig marad (`retained`).

- `Privacy\ExpiredInvoiceAnonymizer` (`ExpiredRecordAnonymizer`, szabály `invoicing.invoices`): a számlázási idő (a számla dátuma, `invoice_date`, vagy a létrehozás napja) lejárta után a vevő pillanatképe (név `[anonymized]`, adószám, cím, megjegyzés, készítő azonosítója) ürül; az ország, az összegek és a sorok maradnak. Az `ft:retention:anonymize-expired` hívja (`docs/data-protection.md` 9. pont).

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
- `Contracts\InvoiceReportSource` (2026-12-11, additív, a Reports riportjaihoz): `totalsBetween(CarbonImmutable $from, CarbonImmutable $to): InvoiceTotals` (`count`, `netTotal`, `vatTotal`, `grossTotal`; zárt időszak, `created_at` szerint, ugyanazokkal a határokkal, mint az `InvoiceDirectory::between`); adatbázis-szintű összesítés, a számlák és sorai nem töltődnek be; bérlőre szűrve, kontextus nélkül `MissingTenantContext`. Teszt: `InvoiceReportSourceContractTest`.
- `Contracts\InvoiceDirectory`: `find(id): ?InvoiceData`, `recent(limit = 20): list<InvoiceData>`, `between(CarbonImmutable $from, CarbonImmutable $to): list<InvoiceData>` (zárt időszak, `created_at` szerint); bérlőre szűrve, kontextus nélkül `MissingTenantContext`.
- `Contracts\InvoiceData` (teljesítés/fizetési határidő, fizetési mód, nyelv és külön provider-próba idő), `InvoiceLineData` (mértékegység és explicit ÁFA-kód), `InvoiceProviderResult` (provider kiállítási időpont és opcionálisan a ténylegesen visszaadott számladátum), `InvoiceStatus` (`Draft`, `Issued`, `Uncertain`), `InvoiceType` (`Normal`, `Modification`, `Storno`), `InvoiceProvider`, `InvoiceProviderPreflight`, `InvoiceProviderRegistry`, `InvoiceProviderSettingsDirectory`, `InvoiceProviderCredentials`.

## Kiadott események

- `InvoiceDrafted`, `InvoiceUpdated`, `InvoiceDeleted` (`tenantId`, `invoiceId`, vevőnév, pénznem/összegek, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.
- `InvoiceProviderSelected` (`tenantId`, `providerCode`, `actorId`, `occurredAt`, `toAuditContext()`); a `RecordProviderSelectionAudit` csak a provider-kódot naplózza.
- `NavTechnicalUserCredentialsChanged` (`tenantId`, `actorId`, `set`, `changed`, `removed`: mezőnevek listái, `occurredAt`, `toAuditContext()`): a `NavTechnicalUserSettingsDirectory::save()` adja ki, ha legalább egy mező változott; érték, hash vagy részlet nem része. A mezők körét a `NavTechnicalUserCredentials::FIELDS` állandó adja (ezt használja a `configured()`, az audit és a NAV Incoming űrlap is); az állandón kívüli kulcs nem kerül az auditba.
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

## Privát (rejtett) számlázó-API (első szelet)

Terv: [`docs/private-invoicing-api-design.md`](../../private-invoicing-api-design.md). Belső integrációs útmutató (nem publikus): [`docs/internal/private-invoicing-api-integration.md`](../../internal/private-invoicing-api-integration.md). A funkció a `invoicing.private-api` rejtett flag mögött van (`module.json`, `hidden: true`; platform-hatókör, alapból ki).

- **Szerződések** (`Contracts\PrivateApi`, az admin felület ezeken át éri el a funkciót): `PrivateApiAccess` (grants, grant, candidates, createGrant, revokeGrant, createToken, rotateToken, revokeToken, calls), `PrivateApiScope` (`invoices:create` / `invoices:issue` / `invoices:read`), `PrivateApiException` (okkód + problémalista), `PrivateApiGrantData`, `PrivateApiTokenData`, `PrivateApiIssuedToken` (a nyers token egyetlen hordozója: maszkolt `__debugInfo`, szerializálása hibát dob, `reveal()`), `PrivateApiMembershipOption`, `PrivateApiCallData`.
- **Táblák** (csak bővítő migráció, `2026_12_05_150000_create_invoicing_private_api_tables`, majd `2026_12_07_120000_add_mode_to_invoicing_api_grants` a `mode` oszlopra; platform által kezelt, `BelongsToTenant` nélkül, a lekérdezések kifejezetten tenant-szűrtek): `invoicing_api_grants` (egy felhasználó–bérlő pár egy sora, jogosultsági plafon, napi kiállítási korlát, lejárat, indoklás, visszavonás), `invoicing_api_tokens` (`key_id`, `secret_hash` SHA-256, kliensazonosító, jogosultságok, IP-engedélylista, lejárat, utolsó használat, forgatás kapcsolata), `invoicing_api_requests` (idempotencia: egyedi `(tenant, client_key, operation, idempotency_key)` és `(tenant, client_key, external_reference)`, kérés-lenyomat, kompozit FK a számlára), `invoicing_api_calls` (hívásnapló törzs nélkül, 180 napos megőrzéssel).
- **Hitelesítés**: saját token (`vdl_<12 hex>.<43 base64url>`, 256 bit), nem Sanctum; a titokból csak az SHA-256 lenyomat tárolódik, `hash_equals`, ismeretlen kulcsnál is lefut egy hamis összehasonlítás. Minden hiba egységes 404 (lásd az útmutatót); a route-csoportban nincs `web` middleware (nincs munkamenet, süti, CSRF), a CORS üres (`config/cors.php`).
- **Jogosultság minden híváskor**: aktív hozzáférés, aktív token, aktív bérlő, aktív tag, megerősített e-mail, a szerepkör tényleges jogosultságai (`invoicing.invoices.manage` / `.view`); a hozzáférés plafonja és a token jogosultságai metszete számít.
- **Idempotencia**: a tervezet és a kérés-sor egy tranzakcióban jön létre; a `expected_totals`-eltérés a tranzakción belül dob, így visszagördül. A kiállítás művelet-kulcsa a számlából származik (`pa:` + sha256), ezért az újrapróbálkozás a meglévő `IssueInvoice` idempotenciájára fut, szolgáltatói hívás legfeljebb egy. Bizonytalan eredmény 202, soha nem küldjük újra.
- **Limiterek** (a meglévő limiterek változatlanok; a `config/invoicing.php` `private_api.limits` alatt): érvénytelen tokenekre IP-nként 30/perc (soha nem 429), érvényes tokenre 60/perc, írásra 20/perc, kiállításra 20/perc bérlőnként és tokenenként, napi hozzáférés-szintű kiállítási plafon. A 429 csak érvényes tokennek jár, hogy a hiba ne árulja el a végpont létét.
- **Audit**: a hozzáférés és a tokenek életciklusa platformszintű (`tenant_id` NULL) auditnapló-sor, `invoicing.private_api.grant.created|revoked`, `token.created|rotated|revoked`; a kontextusban `target_tenant_id`, `grant_id`, `key_id`, soha titok; a bérlő saját naplójában nem jelenik meg.
- **Admin felület** (`/admin/integrations`, `platform.concealed` + `platform.2fa`; guest és normál felhasználó 404): hozzáférés adása e-mail alapú kereséssel és jogosultsági ellenőrzéssel, tokenlétrehozás/forgatás/visszavonás, hívásnapló. A nyers token csak a JSON-válaszban (`Cache-Control: no-store`) van, az Inertia-propokban és a session-ben soha.
- **Rejtettség**: a flag nem kerül az Inertia `features` propba (`ModuleManager::hiddenFeatures()`), a hu/en szótárban és a frontend forrásaiban nincs utalás az API-ra (higiéniai teszt). A buildelt frontendet a CI `frontend` lépése is ellenőrzi (`scripts/check-private-api-concealment.sh`): `api/private` és `invoicing.private-api` nem szerepelhet a `public/build` alatt; a generált Wayfinder-fájlok (`resources/js/routes`, `resources/js/actions`) szándékosan tartalmazzák a privát útvonalakat (a plugin nem tud kizárni, a fájlok gitignore-osak és nem kerülnek az image-be), ezért alapból nem szkennelődnek; hiányzó vagy üres `public/build` esetén a lépés hibával áll meg (terv 11. pont, 6. sor; teszt: `scripts/tests/check-private-api-concealment.bats`).
- **Parancsok**: `ft:private-api:prune-calls` (`--days`, `--dry-run`), naponta ütemezve; `ft:private-api:list` (hozzáférések, titok nélkül); `ft:private-api:revoke {grant}` vagy `--all` (vészleállítás az admin felület nélkül; aktor nélküli, platformszintű audit, `--reason`). A szerződésben a `revokeGrant` `?int $administratorId`-t fogad, és új a `revokeAllGrants(?int, string): int`.
- **PDF-végpont**: `GET /invoices/{id}/pdf` (`invoices:read`): csak a saját `client_key` számlájának, csak az archivált (privát S3) PDF-et adja `application/pdf`, `attachment`, `nosniff` fejléccel; tervezetnél vagy archiválatlan PDF-nél `404 pdf_not_available`, idegen számlára `404 invoice_not_found`. A `InvoicePdfArchive::contents()` tenant-ellenőrzését használja.
- **Sandbox/éles mód** (a terv D19, a hozzáférésen, nem a tokenen): `invoicing_api_grants.mode` (`sandbox`/`live`, alap `sandbox`; a `Contracts\PrivateApi\PrivateApiMode`, a `createGrant` záró paramétere, alapértéke `Sandbox`; a `PrivateApiGrantData::$mode`). Sandboxban a kiállítás (`issue: true` és az `issue` végpont) `409 sandbox_mode`, a szolgáltató felé hívás nem megy, a tervezet megmarad; a `GET /self` `mode`-ot ad, és `can_issue` hamis. A `live` az adminban külön megerősítéssel (`confirm_live`) és jelszóval adható; a mód utólag nem módosítható (visszavonás és új hozzáférés). Tervtől eltérés: a „sandbox csak tesztfiókos providerű bérlőre adható” feltétel nem kényszeríthető, mert az adapterek nem jeleznek tesztmódot; a sandbox ezért szigorúbb (soha nem állít ki).
- **Jogosultság-ellenőrzés**: az útvonalak `RequirePrivateApiScope:<jogosultság>` middleware-t kapnak (403 `insufficient_scope`); az `issue: true` törzsmező jogosultsága a vezérlőben ellenőrződik. A jogosultság így az útvonal-listából olvasható, ezt használja az egyezés-teszt.
- **Útmutató és egyezés-teszt**: belső útmutató `docs/internal/private-invoicing-api-integration.md` (1.1.0, a terv 18.2 szerinti 16 pont és gépi blokk; hely a tervtől eltérően a már meglévő `docs/internal/`), vékony skill `.ai/skills/ft-private-invoicing-api`, `PrivateApiGuideTest` (végpontok, jogosultságok, módok, verzió, hibakódok egyezése a kóddal; a rejtettség: sem a `lang`, `resources`, `public`, `routes`, `app`, `config` nem hivatkozik rájuk) és a `PrivateApiHygieneTest`. A `config/invoicing.php` `private_api.version` az útvonal verziója.
- **Átvételi teszt (terv 18.5, elvégezve 2026-12-09):** helyi Docker stack, próbabérlő `sandbox` módú hozzáféréssel (nincs szolgáltató, a számla piszkozat), a tokent a koordinátor a konténerben generálta és a repón kívüli fájlból, környezeti változón át adta át; a tesztet független ügynökök (nincs kontextus, csak az útmutató másolata) futtatták. 1. kör (Codex, használati korlát miatt nem indult el; helyette Claude Opus): a létrehozás, az ismétlés, az állapot-lekérdezés és a PDF az útmutatóból ment, a kiállítási kísérlet `403 insufficient_scope` lett a leírt `409 sandbox_mode` helyett, mert az alap token nem kap `invoices:issue`-t (a kiértékelési sorrend nem volt leírva); további hiányok: pénzegység („másodlagos egység”), a keresés válaszának alakja, mezőtípusok. 2. kör (1.2.0 javított útmutató, `issue`-jogosultságú sandbox token): minden lépés az útmutató szerint ment; maradék észrevételek: a `can_issue` jelentése, az ütközések sorrendje, `Content-Type`, kerekítés, időkorlát. 3. kör (Claude Sonnet, ugyanazon útmutató a maradék javításokkal): az a)–g) lépés (köztük az előre kiszámolt tizedes összegek, az `issue` ismétlése és mindkét ütközésfajta) hibátlanul és az előzetes várakozás szerint lefutott; csak kiegészítés-javaslatok maradtak, ezeket az útmutató átvette. Tanulságok: az útmutatónak ki kell mondania a kiértékelési sorrendet, a pénzegységet és a kerekítést, a `can_issue` jelentését; a `409 sandbox_mode` csak `invoices:issue` jogosultságú sandbox tokennel látható. Nincs kipróbálva: `live` mód és szolgáltatói kiállítás (nincs tesztfiók), `200 application/pdf` (kiállított számla kell), a bérlők közötti elkülönítés az ügynökkel (azt a `PrivateApi*` tesztek bizonyítják), IP-engedélylista. A próbabérlőn négy sandbox tervezet maradt (helyi, eldobható adatbázis).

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
- Egyidejű, külön adatbázis-kapcsolatokon futó kiállítási terheléspróba.
- Privát (rejtett) számlázó-API saját szolgáltatásoknak (WooCommerce rendelés, WP CareGrid Stripe fizetés): az első szelet, a PDF-végpont, a sandbox/éles mód, a vész-CLI, a build-ellenőrzés és a belső útmutató elkészült, lásd fent; nyitott: a WooCommerce webhook-fogadó HMAC-aláírással és a kérés-aláírás (S5, Zsolt döntése automatikus számlázásról és a WooCommerce mezők igazolása kell), a WP-bővítmény és a CareGrid kliens (más tárban), az útmutató átvételi tesztje elkészült (lásd fent; a `live` módú kiállítási kör és a PDF letöltése szolgáltatói tesztfiók nélkül nem végezhető el), a `vat_rate_code` katalógus és a sor-nettó bemenet (Architekt), a platform adminból kiosztott hozzáférés, a tokenes, 404-et adó belépő és az idempotencia leírása: [`docs/private-invoicing-api-design.md`](../../private-invoicing-api-design.md). Szerződés-igények az Architektnek a 13.2 pontban; nem azonos a terv 19. pontjának nyilvános API-jával.
