# Privát (rejtett) számlázó-API – terv

Állapot: terv; az S0 és az S1 első szelete megvalósult (lásd az alábbi megvalósítási állapotot), a többi szelet a 15. pont szerint jön. A megvalósítás a 15. pont szeletei szerint, külön PR-okban jön; a Contracts, a Core és a `bootstrap/app.php` változásai az Architekt hatáskörébe tartoznak (a 13. pont felsorolja).

> **Megvalósítási állapot (2026-12-05):** az S0 és az S1 első szelete elkészült a `feat/private-invoicing-api-slice-1` ágon: a rejtett flag (`hidden`), `platform.concealed`, üres CORS, a hozzáférés- és tokenkezelés, a `POST/GET /invoices`, `GET /invoices/{id}`, `POST /invoices/{id}/issue` végpont, az idempotencia, a hívásnapló, az audit és az admin felület. 2026-12-07: a PDF-végpont, a sandbox/éles mód (D19, szigorúbb változatban: sandboxban nincs kiállítás), a vész-CLI (`ft:private-api:list|revoke`), a build-ellenőrzés és a teljes belső útmutató (S7, a `docs/internal/` alatt, `ft-private-invoicing-api` skill, egyezés-teszt) elkészült. Nincs megvalósítva: WooCommerce webhook-fogadó HMAC-aláírással és kérés-aláírás (S5), WP-bővítmény (S3), WP CareGrid kliens (S4). 2026-12-09: az útmutató átvételi tesztje (18.5) lefutott helyi, sandbox módú próbabérlőn három független ügynökkel; a 3. kör hibátlan volt, az útmutató 1.2.0 lett (részletek: `docs/modules/Invoicing/details.md`, a kiállított, `live` módú kör és a PDF letöltése nincs kipróbálva). Eltérések a tervtől és a részletek: [`docs/modules/Invoicing/details.md`](modules/Invoicing/details.md) és a [`handoff-log.md`](handoff-log.md) 2026-12-05-i bejegyzése; belső útmutató: [`docs/internal/private-invoicing-api-integration.md`](internal/private-invoicing-api-integration.md).


Az igény eredete: Zsolt (tulajdonos) kérése, hogy a számlázó (Invoicing) **nem nyilvános** hozzáféréssel külsőleg is hívható legyen a saját szolgáltatásaiból: (1) WooCommerce webáruház rendeléséből egy kattintással számla készüljön; (2) a WP CareGrid (saját Laravel-szolgáltatás, Stripe fizetés) sikeres fizetés után számlát kérjen; (3) később más saját szolgáltatás is. A funkció **rejtett**: a rendes felhasználó ne tudjon róla, a végpontok jogosulatlan hívónak semmit ne áruljanak el (404, nem 403), és kizárólag a platform adminban legyen kioszthatóan beállítható, hogy melyik felhasználónak, melyik bérlőjében van hozzá joga.

A jelölések: **ellenőrzött** = a tár adott fájljában utánanéztem (a hivatkozás ott van); **ellenőrizendő** = nem volt ellenőrizhető vagy nem lett ellenőrizve, a megvalósítás előtt igazolni kell; **szerződés-igény** = az Architekt hatáskörébe tartozó változtatás.

## 1. Összefoglaló

| Téma | Javaslat (alapértelmezés) | Indoklás röviden |
|---|---|---|
| Hol él | az **Invoicing modulban** (`FountainTrade\Invoicing\PrivateApi\…`), nem új modulban | a számlakészítés belső osztályait (`DraftInvoices`, `IssueInvoice`) használja, amelyek nem `Contracts`; új modul a bérlői modul- és csomaglistákban, a `module.json` jogosultságok között is látszana (7. pont) |
| Hozzáférés | **grant** (felhasználó × bérlő) tábla, lejárattal, visszavonással; a platform adminban osztható | a feature flag `--user` hatóköre nem bérlőfüggő és nincs lejárata (7.2) |
| Feature flag | `invoicing.private-api`, **platform szinten kapcsolóként**, alapból ki; a flag neve ne kerüljön a böngészőbe (szerződés-igény: „rejtett flag”) | a `features` Inertia prop minden bekapcsolt flag nevét elküldi (7.2) |
| Hitelesítés | **egyedi, hash-elve tárolt bearer token** (nem Sanctum) | a Sanctum nincs a projektben; a tenant-kötés, IP-korlát, grant-kötés úgyis egyedi kód, a Sanctum útvonalat és külső táblát hozna (8.1) |
| Útvonal | `/api/private/v1/…`, állapotmentes, `web` middleware (munkamenet, süti, CSRF) nélkül | nincs `Set-Cookie`, nincs CSRF, nincs CORS |
| Jogosulatlan hívó | minden hiba (nincs token, rossz token, lejárt, visszavont, rossz IP, flag ki, grant érvénytelen, nem létező útvonal, rossz metódus, `OPTIONS`) **ugyanaz a 404** | a 403, a 401, a 405 és a 429 mind elárulná, hogy az útvonal létezik (11.1) |
| Végpont | egy közös, minimális `POST /invoices` (piszkozat, opcionálisan kiállítás), `GET`, `POST …/issue`; **ügyfélspecifikus leképezés a kliens oldalán** | a WooCommerce és a WP CareGrid ugyanazt hívja (6. pont) |
| Idempotencia | `Idempotency-Key` fejléc **és** `(bérlő, kliens, external_reference)` egyediség: ugyanaz a rendelés vagy Stripe-számla soha nem ad két számlát | az Invoicing ma csak a kiállításnál idempotens (`operation_key`), a piszkozat-létrehozás nem (3. pont) |
| Első szelet | API-mag + CLI + admin kiosztás, **csak piszkozat** (`invoices:issue` scope alapból nincs); a WooCommerce-oldali gomb egy vékony bővítmény, a WP CareGrid-oldali hívás egy `InvoiceSubmissionProvider` megvalósítás | a Channels magja nélkül működik (4. pont) |
| Kiállítás | a meglévő kapukon át (provider preflight, aznapi számladátum-kapu); az API ezeket nem kerüli meg | 11.6 |
| Csomag | nincs csomaghoz kötve, nincs `module.json` jogosultság, nincs bérlői felület | rejtett (7.4) |
| Belső integrációs útmutató | az API elkészülte után **kötelező szállítandó**: ügynök-olvasható útmutató `docs/modules/Invoicing/private-api-integration.md` + vékony projekt-skill `ft-private-invoicing-api`; automatikus egyezés-teszt a route-listával; átvételi teszt: egy másik ügynök csak az útmutatóból tesztszámlát készít egy próbabérlőn (18. pont) | a WP CareGrid, a WooCommerce-bővítmény és a jövőbeli szolgáltatások önállóan, titok-szivárgás nélkül csatlakozhassanak |

## 2. Cél, nem-célok, felhasználási esetek

### 2.1 Cél

Saját, megbízható szolgáltatások gép-gép (service-to-service) hívással számlát (piszkozatot, majd kiállítást) kérjenek egy bérlő nevében, a bérlő beállított számlázó-szolgáltatóján át, a meglévő Invoicing szabályok és kapuk megkerülése nélkül.

### 2.2 Felhasználási esetek

| # | Eset | Hívó | Mi történik |
|---|---|---|---|
| UC1 | WooCommerce rendelés → számla „egy kattintással” | a WooCommerce webáruházban futó vékony bővítmény (a rendelés oldalán gomb, vagy tömeges művelet) | a bővítmény a rendelést leképezi a közös bemenetre, `POST /invoices`; a válaszban a számla állapota, a számlaszám, a PDF-hivatkozás |
| UC2 | WP CareGrid: Stripe sikeres fizetés után számla | a WP CareGrid sorfeladata (a meglévő `invoice.paid` → számlaszándék folyamat végén) | `POST /invoices` Stripe-számla alapú idempotencia-kulccsal; bizonytalan állapotnál `GET` egyeztetés |
| UC3 | más saját szolgáltatás | bármely szerver | ugyanaz a végpont és ugyanaz a tokenmodell, új `client_key`-jel |

### 2.3 Nem-célok

- **Nem a nyilvános API.** A terv 19. pontja külön, bérlői, csomaghoz kötött, dokumentált „Nyilvános API és webhookok” (`Api` modul, `/api/v1`, Prémium csomag) funkciót tartalmaz; ez attól független (más útvonal, más tokenmodell, nincs dokumentáció a bérlőknek). Ha a nyilvános API megépül, a közös token-kód Core-ba emelése akkor mérlegelendő (8.1).
- Nem önkiszolgáló: bérlő nem hozhat létre, nem láthat és nem módosíthat tokent; nincs felület hozzá a `/app` alatt.
- Nem a Channels WooCommerce csatlakozó (terv 12. pont): rendelés-tár, jóváhagyási folyamat, termék- és készletszinkron nincs benne; a Channels később ugyanazt a belső számlakészítő szolgáltatást hívhatja, de ennek a tervnek nem feltétele.
- Nincs kimenő webhook, nincs értesítés a bérlőnek, nincs PDF-megosztás nyilvános URL-lel.
- Nincs módosító és sztornó végpont az első szeletben (a bérlő a felületen javít; később bővíthető, lásd 9. pont).
- Nem hoz létre a NAV felé közvetlen hívást; a számlakibocsátás a bérlő provider-adapterén (Számlázz.hu, Billingo) át marad.
- Nincs deviza-átváltás és nincs több-pénznemű számla (az Invoicing ma a bérlő pénznemében számol; „Devizás árfolyam és NAV-adatok” a nyitott feladatok között, `docs/modules/Invoicing/details.md`).

## 3. Kiindulás: mi van a tárban (ellenőrzött tények)

| Tény | Forrás |
|---|---|
| A Laravel Sanctum **nincs** a projektben (`composer.json` és `composer.lock`: 0 találat). A terv 4. pontja a kassza eszköz-párosításához említi, de nincs felvéve. | `composer.json`, `composer.lock` |
| Nincs `api` útvonalfájl: a `bootstrap/app.php` csak `web`, `commands` és `health` útvonalat regisztrál. A kivételkezelő viszont az `api/*` útvonalra JSON-hibát ad. | `bootstrap/app.php` (`withRouting`, `shouldRenderJsonWhen`) |
| Van elnevezett `api` limiter (60/perc, felhasználó vagy IP szerint), amelyet még semmi nem használ; ezt a terv **nem módosítja és nem használja**, új limitereket vesz fel. | `app/Providers/RateLimitServiceProvider.php`, `.ai/skills/ft-security/SKILL.md` |
| Az Invoicing útvonalai mind a `web`, `auth`, `verified`, `tenant` middleware mögött vannak, `/app/invoicing` alatt; nincs gép-gép belépő. | `modules/Invoicing/routes/web.php` |
| A bemenet-ellenőrzés (`StoreInvoiceRequest`): vevőmezők (`buyer_name`, `buyer_tax_number`, `buyer_country_code`, `buyer_postal_code`, `buyer_city`, `buyer_address_line`, `buyer_street`, `buyer_house_number`), `note` (≤ 500), `invoice_date`, `fulfillment_date`, `due_date`, `payment_method` (`transfer`/`cash`/`card`), `language_code` (`hu`/`en`), `lines` (1–50 sor: `description`, `quantity` ≤ 3 tizedes, `unit_price` nettó ≤ 2 tizedes, `vat_rate_bp` 0–10000, `unit`, `vat_rate_code`). | `modules/Invoicing/src/Http/Requests/StoreInvoiceRequest.php` |
| A piszkozat létrehozása (`DraftInvoices::create`) **nem idempotens**: nincs benne külső azonosító vagy kulcs. A kiállítás (`IssueInvoice::issue`) idempotens a `operation_key` (`/^[A-Za-z0-9._:-]{16,128}$/`, egyedi `(tenant_id, operation_key)`) miatt; ismeretlen provider-válasz `uncertain` állapotba visz, újraküldés nincs. | `modules/Invoicing/src/Invoices/DraftInvoices.php`, `IssueInvoice.php`, `docs/modules/Invoicing/details.md` (Táblák, Architekt-döntések) |
| A kiállítás kapui: provider nélkül csak `local`/`testing` környezetben, kikapcsolt fejlesztői számozóval; providerrel a `InvoiceProviderPreflight::isLocallyReady()` a foglalás előtt; hiányzó vagy nem kész állapot esetén fail-closed. **Egyik adapter issue-képessége sincs engedélyezve** (Billingo és Számlázz), amíg a tesztfiókos és jogi igazolás nincs meg. | `IssueInvoice.php`, `docs/modules/Invoicing/details.md` (Nyitott feladatok) |
| A Billingo adapternek van „aznapi” számladátum-kapuja (Europe/Budapest szerinti mai dátum). | `docs/handoff-log.md`: „2026-12-03, Codex, Billingo v3 seller verification és aznapi issuance gate” |
| A feature flag feloldása: felhasználó → bérlő → platform, a legszűkebb tárolt érték dönt, alapérték `false`. A `feature:` útvonal-middleware kikapcsolt flagnél 404-et ad, a hitelesítés előtt. A flag nem tud bérlőt és felhasználót együtt kötni; nincs lejárata; a CLI `ft:flag:enable|disable|list|purge` kezeli, felület még nincs. | `modules/Core/src/Features/FeatureFlagService.php`, `modules/Core/src/Contracts/Features/FeatureContext.php`, `modules/Core/src/Http/Middleware/EnsureFeatureIsActive.php`, `.ai/skills/ft-feature-flags/SKILL.md` |
| Az Inertia közös `features` prop **minden bekapcsolt flag nevét** elküldi a böngészőnek az aktuális felhasználó és bérlő szerint. | `app/Http/Middleware/HandleInertiaRequests.php` (`'features' => … enabled()`) |
| A `vite-i18n.ts` a gyökér és **minden modul `lang` mappájának** szövegeit a frontend szótárba fordítja; így a modul-fordítófájlok szövegei a böngészőbe kerülhetnek. | `vite-i18n.ts` (`loadLocaleDictionary`) |
| A platform admin: `config/platform.php` `admins` lista (env `PLATFORM_ADMINS`), megerősített e-mail kötelező; a `platform` middleware nem adminnak **403**-at ad; a `platform.2fa` 2FA nélkül a biztonsági oldalra irányít. Az admin útvonalak a `routes/admin.php`-ban vannak. | `app/Http/Middleware/EnsurePlatformAdministrator.php`, `app/Authorization/ConfiguredPlatformAdministration.php`, `config/platform.php`, `routes/admin.php`, `AGENTS.md` „Platform admin” |
| Az audit napló: `core_audit_logs`, `tenant_id` nullable (a bérlő nélküli sor platformszintű, a bérlői `AuditLog::recent()` nem adja vissza); a `AuditContextSanitizer` kulcs szerint takar (`token`, `secret`, `signature`, …); a naplózás soha nem dob kivételt. | `docs/audit.md`, `modules/Core/src/Contracts/Audit/AuditEntry.php` |
| A Monolog-redakció a kontextus kulcsait szóelem szerint takarja: `password`, `secret`, `token`, `api_key`, `authorization`, `cookie`, `session`, `pin`, `private_key`, `recovery_codes`, `credentials`, `signature`, `signing_key`, `exchange_key`, `tax_number`; a kulcsnév normalizálása kisbetű és nem-alfanumerikus → `_`. | `config/logging.php` (`redaction`), `app/Logging/SensitiveDataRedactor.php` |
| Az `APP_KEY` mit titkosít, és hogyan rotálható (`encrypted` mezők, `APP_PREVIOUS_KEYS`): új titkosított mező felvétele itt is szerepel. | `docs/app-key-rotation.md` |
| A bérlő-kontextus HTTP-n a munkamenetből és a `TenantSelector`-ból jön; a `ManagesTenantContext` szerződés (`set`, `clear`, `runAs`) munkamenet nélkül is használható; a jogosultság-ellenőrzés `TenantPermissions::allows($user, $permission)` az aktuális bérlő-kontextus szerint, aktív tagságot kér. | `modules/Core/src/Http/Middleware/ResolveSelectedTenant.php`, `modules/Core/src/Contracts/Tenancy/ManagesTenantContext.php`, `modules/Core/src/Contracts/Authorization/TenantPermissions.php`, `modules/Core/src/Authorization/TenantPermissionResolver.php` |
| A repóban **nincs** `Channels` modul (a `modules/` alatt: Cash, Catalog, Core, Customers, Inventory, Invoicing, InvoicingBillingo, InvoicingNavIncoming, InvoicingSzamlazz, Pos, Purchasing, ReceiptData, Reports); a Channels a terv 9. szakasza. | `modules/`, `docs/module-overview.md`, `docs/fountaintrade-plan.md` 12. és 16. pont |

Nincs ellenőrizve (lásd a 17. pontot is): a WooCommerce REST/webhook mezőinek és fejléceinek pontos, aktuális alakja; a keretrendszer alapértelmezett `cors` beállítása (a `vendor/` ebben a worktree-ben nincs telepítve, a `config/cors.php` a tárban nincs); az `ft:i18n:check` viselkedése fordítókulcs nélküli, szándékosan angol hibaüzeneteknél.

## 4. WooCommerce: folyamatváltozatok és az első szelet

### 4.1 Három lehetséges folyamat

| | A) Channels.WooCommerce (terv 12. pont) | B1) WooCommerce natív webhook | B2) vékony WooCommerce-bővítmény (gomb) |
|---|---|---|---|
| Irány | mi húzzuk a rendelést a WooCommerce REST API-ján (consumer key és secret) | a WooCommerce kéri a mi végpontunkat rendelés-eseményre | a WooCommerce-ban futó kód hívja a mi végpontunkat a felhasználó kattintására |
| „Egy kattintás” | a jóváhagyás után opcionális számla (terv 12. pont, „Beérkező rendelések”) | nincs kattintás: eseményre automatikus (pl. státuszváltás) | **van**: gomb a rendelés oldalán, tömeges művelet a listán |
| Mit kér | Channels mag, Webshop réteg, közös rendelés-tár, csatlakozó-állapot, jóváhagyási folyamat (a 9. szakasz teljes kiépítése) | aláírás-ellenőrző végpont (a WooCommerce a törzset megosztott titokkal HMAC-eli; a pontos fejléc-nevek ellenőrizendők), a WooCommerce rendelés-JSON szerveroldali leképezése | egy kis WordPress-bővítmény (külön tár), a leképezés a bővítményben |
| Leképezés helye | nálunk | **nálunk**, így a WooCommerce-verzió változása a mi API-nkat törheti | a kliensben; az API a közös, stabil sémát kapja |
| Újrajátszás elleni védelem | a saját lekérdezés | az aláírás nem tartalmaz időbélyeget: idempotencia és kézbesítés-azonosító (ellenőrizendő fejléc) a védelem | a bearer token, IP-korlát, idempotencia |
| Függőség | a 16. pont 9. szakasza (még nincs) | egy új, aláírt belépő végpont | egy bővítmény karbantartása (külön tár) |

### 4.2 Javaslat: minimális első szelet, a Channels nélkül

1. **Közös végpont** (6., 9. pont) a hozzáférési és idempotencia-réteggel (S1). Ez önmagában is kész: bárki, akinek tokenje van, hívhatja.
2. **B2: vékony WooCommerce-bővítmény** (S3): a rendelés szerkesztő oldalán „Számla készítése” gomb és tömeges művelet; a bővítmény a WooCommerce rendelés-objektumából a 6.3 szerinti leképezéssel összeállítja a bemenetet, a végpontot szerveroldalról (PHP `wp_remote_post`) hívja, a tokent a bővítmény beállítása tárolja (nem böngészőből hívja, a token nem kerül a böngészőbe). Indok: a mi API-nk a stabil, nem WooCommerce-függő séma marad; a WooCommerce-verziófüggő leképezés ott van, ahol a WooCommerce kódja is fut.
3. **B1 (natív webhook)** csak S5 kiegészítésként, ha Zsolt automatikus számlát akar (pl. „Teljesítve” státuszra): külön aláírt belépő, ugyanaz a belső szolgáltatás; nem az első szelet.
4. **A (Channels.WooCommerce)** később ugyanezt a belső számlakészítő szolgáltatást hívja a közös rendelés-tárból; ennek a tervnek nem feltétele, és azt a Channels tervének kell eldöntenie, hogy a számlázás a hozzáférési réteg alatt vagy fölött él.

Az első szelet értéke szándékosan **piszkozat**: amíg az Invoicing issue-képessége nincs engedélyezve (3. pont), a kiállítás `409 issuing_unavailable` hibával áll meg, a piszkozat megmarad, és a bérlő a felületen kiállíthatja. Így a teljes láncot (gomb → API → piszkozat) valós adattal ki lehet próbálni a kibocsátás engedélyezése előtt.

## 5. Második használati eset: WP CareGrid

A WP CareGrid egy publikus GitHub tár (`zsoltacsai/wpcaregrid`); az alapértelmezett ág neve `claude/ecstatic-wozniak-oemyuf`, az ellenőrzött fej: `b0275eac4878a178d2c4aa1797afbae425a4208d` (2026-12-05). A tárat csak olvastam (`gh api`), semmit nem klónoztam és nem módosítottam. Az alábbi tények forrása a tár `README.md` „Where things live”, „Checkout” és „Customers, subscriptions and accounts” része és a megnevezett fájlok.

### 5.1 Hogyan keletkezik ott fizetés, előfizetés és számlaszándék (ellenőrzött)

- A fizetést a Stripe jelzi aláírt webhookkal: `POST /stripe/webhook` (`routes/web.php`) → `StripeWebhookController` → `Checkout\AcceptStripeWebhook` (aláírás, 5 perces tolerancia, mód-ellenőrzés) → beérkezési napló (`ProcessStripeWebhookInbox`) és `Jobs\ProcessStripeWebhookInboxJob` (`ShouldBeUnique`, `tries = 5`, `backoff = [30, 120, 600, 1800]`).
- A `Checkout\StripeWebhookHandler` minden Stripe-eseményt egyszer dolgoz fel (`stripe_events` tábla, ugyanabban a tranzakcióban, mint a hatása; újrakézbesítés kimarad). Az `invoice.paid` esemény a `Billing\InvoiceEvents::paid` felé megy, amely Stripe-hitelesített, kifizetett számlánál a `Invoicing\InvoiceIntentWorkflow::recordPaidInvoice` hívással **számlaszándékot** (`InvoiceIntent`) hoz létre.
- A számlaszándék idempotens: egyediség `(stripe_invoice_id, purpose = 'subscription_invoice')` és idempotencia-kulcs `szamlazz:stripe-invoice:<sha256(stripe_invoice_id)>:subscription_invoice` (`InvoiceIntentWorkflow.php`, `createForPaidInvoice`).
- A szándék állapotai (`InvoiceIntentStatus`): `pending`, `blocked_identity`, `blocked_seller_profile`, `blocked_tax_review`, `ready_for_dry_run`, `dry_run_validating`, `dry_run_validated`, `dry_run_failed`, `issuance_disabled`, `reconciliation_required`, `issued`, `failed`. A `Jobs\Invoicing\PrepareInvoiceIntentJob` sorfeladat az `InvoiceIntentWorkflow::prepare`-t hívja (`tries` a `config('szamlazz.retry_limit')` szerint 1–5, `backoff [30, 120]`, a `failed()` a szándékot hibaállapotba írja); hogy ki indítja a sorfeladatot, nem lett ellenőrizve.
- A kibocsátás ma a **Számlázz.hu Agent**en át megy: az `InvoiceIssuanceWorkflow` az `InvoiceSubmissionProvider` felületet hívja (`submit(NormalizedInvoiceRequest): ProviderSubmissionResult`, `lookupByExternalReference(string): ProviderLookupResult`), a megvalósítás `Invoicing\Providers\SzamlazzAgentProvider`. Az éles írás több kapu mögött van: `config/szamlazz.php` `provider_enabled`, `dry_run` (alapból `true`), `issuance_enabled` (alapból `false`), `permitted_environments` (alapból üres).
- A szolgáltatói hívás mintája: `Http::timeout($timeout)->connectTimeout(min($timeout, 5))->withOptions(['allow_redirects' => false])`, a timeout 2–20 mp közé szorítva (`SzamlazzAgentProvider::request`). A külső hivatkozás formája a szolgáltató felé `wpcg-invoice-<szándék-azonosító>`, amelyet az `InvoiceIssuanceWorkflow` `hash_equals`-szal ellenőriz.
- A `NormalizedInvoiceRequest` mezői: `externalReference`, `currency`, `amountMinor`, `issueDate`, `performanceDate`, `paymentDueDate`, `paymentDate`, `paymentMethod`, `seller`, `buyer`, `description`, `taxDecision`, `billingSettings`. Egyetlen leírás és egyetlen összeg: **egysoros** számla (előfizetési díj).
- A WP CareGrid csak a magyar piacra ad árat (HUF); az adókezelés rögzített üzleti beállítás (`final_price_no_vat_added` Magyarországon), az eladói adóprofil rendelkezik `aam_status` mezővel (`InvoiceIntentWorkflow`).
- Technológia: Laravel 13.44.1+, PHP `^8.4.1`, `stripe/stripe-php ^23.0`, sor: alapból `database` (`QUEUE_CONNECTION`), **nincs Sanctum** (`composer.json`, `config/queue.php`). A saját gép-gép hitelesítésük (connector) bearer: `cgc_` + 48 karakter, SHA-256 hash tárolva (`Connector::hashCredential`), `X-CareGrid-Website` fejléc, middleware `AuthenticateConnector`, hibaforma `{"error": {"code", "message", "details"}}`. Ugyanezt a hibaformát és tokenhash-elést javasolja ez a terv is (8., 10. pont), hogy a két rendszer mintái egyezzenek.

### 5.2 Illesztés (vázlat, a WP CareGrid tárába ennek a PR-nak nem készül kód)

A WP CareGrid oldalon a legkisebb beavatkozás egy **új `InvoiceSubmissionProvider` megvalósítás** (pl. `app/Invoicing/Providers/…InvoiceProvider.php`), amelyet a szolgáltatói kötés választ. A meglévő számlaszándék-folyamat, a próbafutás (`dry_run`), az `InvoiceIssuanceAttempt` és az egyeztetés (`reconciliation_required`) változatlan marad.

- **Kliens:** Laravel `Http` kliens; `Authorization: Bearer <token>`, `Idempotency-Key`, `Accept: application/json`; `timeout` és `connectTimeout` a `SzamlazzAgentProvider::request` mintájára (2–20 mp, kapcsolat ≤ 5 mp), `allow_redirects = false`; **újrapróbálás csak hálózati hibára és 5xx-re** (biztonságos, mert az idempotencia-kulcs azonos), 4xx-re soha.
- **Idempotencia-kulcs:** a Stripe számla azonosítójából (nem az eseményéből): egy fizetés több eseményt is adhat, a számla (`in_…`) stabil, és a számlaszándék is arra egyedi. Javasolt: `Idempotency-Key` és `external_reference` = `wpcg:stripe-invoice:<in_…>:<purpose>` (≤ 80 karakter). A Stripe esemény azonosítója (`evt_…`) csak a hívásnaplóba/auditba kerülhet (nem kulcs).
- **Sor:** a hívás a meglévő sorfeladatból fut (a `PrepareInvoiceIntentJob`/az `InvoiceIssuanceWorkflow::submit` hívó lánca), **nem** a Stripe-webhook tranzakciójában; `$tries` és `backoff` a meglévő minta szerint, a `failed()` a szándékot hibaállapotba írja. A webhook-kezelő így nem függ a mi rendszerünk elérhetőségétől.
- **Eredmény-leképezés:** `201/200` + `status: issued` → `ProviderSubmissionResult` sikeres kimenet számlaszámmal; `202` + `status: uncertain` → az a kimenet, amely a szándékot `reconciliation_required`-ra viszi, `lookupByExternalReference` pedig `GET /invoices?external_reference=…` hívás; `409 issuing_unavailable` → a meglévő `issuance_disabled` állapot.
- **Konfiguráció:** új config-fájl a `szamlazz.php` mintájára: alap URL, token **csak környezeti változóból** (`config()`-on át; a név tartalmazza a `TOKEN` szót), időkorlátok, `enabled` (alapból `false`), `dry_run` (alapból `true`: ilyenkor `issue=false`, azaz csak piszkozat jön létre nálunk), engedélyezett környezetek.
- **A WP CareGrid tár publikus**, ezért abba **nem kerülhet** az útmutató, token, alap URL vagy bármilyen titok; a mi API-nk alap URL-je (gazdagép **és** útvonal-prefix) csak környezeti változóból jöjjön (a kliens kódja ne tartalmazza az `/api/private/…` előtagot), és a tesztekben kitalált értékek szerepeljenek. A kliens kódjából így is kiolvasható marad a végpontok alakja (pl. `/invoices`), ez a hitelesítés nélküli 404 miatt elfogadott maradék kockázat (18.6). A WooCommerce-bővítmény tára is **privát** legyen.
- **Kiváltás vagy párhuzamos futás** (nyitott döntés, 16. pont): a WP CareGrid ma a saját Számlázz.hu-hozzáférésével számláz; a mi API-nk használata a kibocsátót a mi bérlőnk providerére cseréli. Az `InvoiceIssuanceWorkflow` Számlázz-specifikus előfeltételei (pl. `invoice_prefix_unconfigured`, `approved_tax_decision_missing`) az átállásnál felülvizsgálandók (`InvoiceIssuanceWorkflow.php`, `blockReason`).

## 6. Közös végpont és mezőleképezés

### 6.1 Elv

Egy közös, minimális számlakészítő belépő; az **ügyfélspecifikus leképezés a kliensben él** (a bővítményben, a WP CareGrid provider-osztályában). Az API bemenete az Invoicing meglévő bemenetével **azonos mezőnevekkel** épül (`StoreInvoiceRequest`), hogy a validáció egyetlen igazságforrásból jöjjön; az API-burkoló mezői csak azok, amelyek az idempotenciához és a védelemhez kellenek.

### 6.2 Bemenet (v1)

| Mező | Kötelező | Megjegyzés |
|---|---|---|
| `external_reference` | igen | 1–80 karakter, `^[A-Za-z0-9._:-]+$`; a kliens névterében egyedi (WooCommerce: rendelésszám/azonosító; WP CareGrid: `wpcg:stripe-invoice:<in_…>:<purpose>`) |
| `currency` | igen | ISO 4217; v1-ben **egyeznie kell a bérlő pénznemével**, különben `422 currency_unsupported` |
| `expected_totals` | javasolt | `{net, vat, gross}` egész másodlagos pénzegységben; ha a szerver által számolt összeg eltér, `422 totals_mismatch`, nem készül számla (kerekítési védőháló) |
| `buyer_name`, `buyer_tax_number`, `buyer_country_code`, `buyer_postal_code`, `buyer_city`, `buyer_address_line`, `buyer_street`, `buyer_house_number` | a `StoreInvoiceRequest` szerint | változatlan szabályok |
| `fulfillment_date`, `due_date`, `payment_method`, `language_code`, `note` | opcionális | változatlan szabályok; a `note` ≤ 500 karakter |
| `lines[]` | igen, 1–50 | `description`, `quantity`, `unit_price` (nettó), `vat_rate_bp`, `unit`, `vat_rate_code` |
| `issue` | opcionális, alap `false` | `true`: a piszkozat után azonnal kiállítás (az `invoices:issue` scope kell) |

**Szándékosan nincs** a v1 bemenetben: `invoice_date` (a számla dátumát a szerver állítja, így a kliens nem kerülheti meg a szolgáltató aznapi számladátum-kapuját), `tenant_id` és minden bérlő- vagy felhasználóazonosító (a bérlő a grantból jön, 11.4), eladói adatok (az eladó a bérlő számlázási profiljából jön, `TenantInvoiceProfileDirectory`), provider-azonosítók. Ismeretlen mezőre `422` (a bemenet **engedélylistás**).

### 6.3 WooCommerce rendelés → bemenet (a bővítmény leképezése)

A WooCommerce REST API mezőnevei a WooCommerce dokumentációja alapján szerepelnek; a pontos, aktuális alakot a megvalósítás előtt igazolni kell (a terv 18. pontja is ellenőrizendőként jelöli a WooCommerce REST API aktuális verzióját).

| Bemenet | WooCommerce forrás | Megjegyzés |
|---|---|---|
| `external_reference` | `id` (és a kliens névtere a tokenből) | a rendelésszám (`number`) a `note`-ba kerülhet |
| `buyer_name` | `billing.company`, ennek hiányában `billing.first_name` + `billing.last_name` | |
| `buyer_country_code` | `billing.country` | kétbetűs kód |
| `buyer_postal_code`, `buyer_city` | `billing.postcode`, `billing.city` | |
| `buyer_address_line` | `billing.address_1` + `billing.address_2` | a WooCommerce nem bontja utcára és házszámra; a `buyer_street`/`buyer_house_number` üres marad (a provider-leképezés igénye ellenőrizendő) |
| `buyer_tax_number` | bővítményfüggő meta (pl. adószám-mező) | opcionális; a mező neve telepítésfüggő, ellenőrizendő |
| `fulfillment_date` | `date_paid` vagy `date_completed` | |
| `payment_method` | `payment_method` azonosító → táblázat (`bacs` → `transfer`, `cod` → `cash`, kártyás/online → `card`) | a bővítmény beállítása adja, ismeretlenre a bővítmény alapértéke |
| `lines[]` (termék) | `line_items[]`: `name`, `quantity`, `total` (kedvezmény után, nettó), a sor adója a `taxes`/`tax_lines` szerint | **kerekítés**: az egységár = sor-nettó / mennyiség; ha nem pontosan két tizedes, a kerekítési eltérést az `expected_totals` jelzi (lásd 6.4) |
| `lines[]` (szállítás) | `shipping_lines[]`: `method_title`, `total`, adója | külön sor, `quantity = 1` |
| `lines[]` (díj) | `fee_lines[]`: `name`, `total`, adója | külön sor |
| `vat_rate_bp` | az adósor `rate_percent` × 100 | 0%-os sornál `vat_rate_code` kötelező (lásd alább) |
| `note` | `Order #<number>` (+ opcionálisan kuponkód) | a vevő megjegyzése nem kerül át |
| `currency` | `currency` | |

A 0%-os, mentes vagy fordított adózású sorok: az Invoicing architekt-döntése szerint **százalék alapján provider-kódot következtetni tilos**, ezért ilyen soron a `vat_rate_code` kötelező, és az API 422-vel utasítja el, ha hiányzik. A kódok központi katalógusa az Invoicing nyitott feladata (`docs/modules/Invoicing/details.md`).

### 6.4 Hiányok, amelyek szerződés-igényt vagy új munkát jeleznek

| Hiány | Hatás | Teendő |
|---|---|---|
| Az Invoicing sorbemenete **egységár × mennyiség** (nettó egységár ≤ 2 tizedes); a WooCommerce és a WP CareGrid sor-összeget ad | a kerekítés miatt a számla bruttója eltérhet a rendelésétől | `expected_totals` (fent) védi; szerződés-igény az Architektnek: sor-nettó összeg (`line_net_total`) vagy több tizedes az egységárra (az Invoicing agent és az Architekt döntése) |
| Nincs külső azonosító a számlán | nincs hová menteni a rendelés- vagy Stripe-azonosítót | az API saját `invoicing_api_requests` táblája köti (13.3); a számla tábláján nem változik semmi az első szeletben |
| Pénznem csak a bérlőé | devizás rendelés nem számlázható | `422 currency_unsupported` v1-ben; devizás számla az Invoicing nyitott feladata |
| A `vat_rate_code` katalógus hiányzik | mentes sorok (pl. AAM, mentes) kódja nincs egységesítve | az Invoicing nyitott feladata; addig fail-closed |
| Nincs engedélyezett kiállítás-képesség egy adapteren sem | `issue=true` mindig `409 issuing_unavailable` | függőség (15. pont): provider-igazolás és jogi jóváhagyás |
| Nincs `invoice_date` a bemenetben | a szolgáltató aznapi kapuja miatt nem is lehet | szándékos; a régebbi piszkozat kiállítása `409 issuing_unavailable` lehet (az `InvalidInvoice` ok pontos leképezése ellenőrizendő) |

### 6.5 WP CareGrid szándék → bemenet

| Bemenet | WP CareGrid forrás (`NormalizedInvoiceRequest`) | Megjegyzés |
|---|---|---|
| `external_reference`, `Idempotency-Key` | a Stripe számla azonosítója és a cél (`subscription_invoice`) | lásd 5.2 |
| `currency` | `currency` | ma csak HUF |
| `lines[]` | egy sor: `description`, az összeg az `amountMinor`-ból, `quantity = 1` | az `amountMinor` a Stripe számla bruttója; az adókezelés a WP CareGrid rögzített üzleti beállítása (nem ÁFA-t hozzáadó ár Magyarországon): ilyenkor a sor `vat_rate_code` adja a mentességet; **a pontos kód és a bruttó/nettó értelmezés a könyvelővel egyeztetendő** |
| `buyer_*` | `buyer` (a `CustomerBillingIdentity` pillanatképe) | |
| `fulfillment_date`, `due_date` | `performanceDate`, `paymentDueDate` | az `issueDate` nem megy át (a szerver állítja) |
| `payment_method` | Stripe → `card` | |
| `language_code` | `taxDecision` nyelve | `hu` vagy `en` |

Az **eladó** a mi oldalunkon a bérlő számlázási profilja; a WP CareGrid saját eladói adóprofilja (`SellerTaxProfile`) és a mi bérlőnk profiljának egyezését az átállás előtt igazolni kell (nyitott döntés: melyik jogi személy a kibocsátó).

## 7. Hozzáférési modell

### 7.1 Ki kaphat hozzáférést, és hogyan

- A hozzáférést **kizárólag platform admin** (`PLATFORM_ADMINS` lista, megerősített e-mail, 2FA) oszthatja ki az admin felületen, illetve a kiegészítő `ft:` parancsokkal (12. pont). Bérlői felület nincs.
- Egy **grant** egy `(felhasználó, bérlő)` pár: ugyanannak a felhasználónak több bérlőben külön grantja lehet. A grant tartalma: a megengedett scope-ok plafonja, kötelező lejárat, kötelező indoklás, ki adta, mikor, visszavonás (ki, mikor, miért).
- Feltételek, amelyeket a rendszer **kiosztáskor és minden kérésnél** ellenőriz; bármelyik sérülése a hívó számára 404 (egységesen, 11.1): a felhasználó létezik és megerősített e-mailű; aktív tagja a bérlőnek (`core_tenant_user.status = active`); a bérlő `active` vagy `trial`; a felhasználónak a bérlőben megvan a scope-hoz tartozó jogosultság (`invoices:create` és `invoices:issue` → `invoicing.invoices.manage`, `invoices:read` → `invoicing.invoices.view`); a grant nem járt le és nem lett visszavonva; a platform flag be van kapcsolva.
- **A token sosem erősebb a felhasználónál**: a tényleges jogosultság a scope és a felhasználó bérlői jogosultságának metszete; ha a felhasználó szerepét csökkentik vagy kiveszik a bérlőből, a token azonnal használhatatlan.
- Javasolt: a hozzáférést egy **dedikált szolgáltatásfiók** kapja (saját, megerősített e-mail cím, nem személyes fiók, a bérlőben **Vezető** szerepkörrel, nem Tulajdonossal), így a személyes fiók változása nem érinti az integrációt, és a legkisebb jogosultság elve teljesül.

### 7.2 Tárolás: feature flag `--user` vagy új tábla (értékelés és választás)

| Szempont | Feature flag `--user` hatókör | Új grant-tábla (javasolt) |
|---|---|---|
| Bérlőhöz kötés | **nincs**: a felhasználói hatókör minden bérlőjében érvényes (`FeatureContext` feloldás: felhasználó → bérlő → platform); a kérés „melyik bérlőjében” része nem fejezhető ki | `(tenant_id, user_id)` egyediség |
| Lejárat | nincs; nem is lehet utólag ráépíteni a flagre | `expires_at` kötelező |
| Visszavonás, indoklás, ki adta | a `changed_by`/`changed_from` és a `feature_flag.changed` audit megvan, de a visszavonás oka, a kiosztás indoklása nincs | mezők a táblában |
| Scope-ok, IP-korlát, tokenek | nem tárolható | tokenekkel összekötött táblák |
| Listázás („kinek van”) | CLI `ft:flag:list` összesítő darabszámot ad; a `ManagesFeatureFlags` szerződésben nincs listázó metódus; admin flag-felület még nincs | egyszerű lekérdezés az admin listához |
| Kiszivárgás a böngészőbe | a `features` Inertia prop a **felhasználónak** a flag nevét küldi (a hozzáféréssel rendelkező fiókban) | nincs ilyen adat |
| Kapcsolóként | jó: gyors, auditált, kéznél lévő CLI | – |

**Döntés (hibrid):**

- A **hozzáférés igazságforrása a grant-tábla** (és a hozzá tartozó token-tábla).
- A feature flag `invoicing.private-api` **globális kapcsoló** (kiadás és vészleállítás, DoD F7): alapból ki, és `ft:flag:disable invoicing.private-api --platform` azonnal minden hívást 404-re vált, még érvényes tokennel is. A `feature:` middleware a hitelesítés előtt dönt, így kikapcsolt állapotban semmi nem derül ki.
- **Probléma és szerződés-igény (Architekt):** a `features` Inertia prop platform szinten bekapcsolt flagnél minden felhasználó böngészőjébe elküldené a `invoicing.private-api` nevet, ami a rejtettség ellen szól. Javaslat: a `module.json` `features` kulcsa kapjon opcionális `hidden: true` jelölést; az ilyen flag a `enabled()` Inertia-megosztásból kimarad (az `active()` és a CLI látja). **Tartalék**, ha az Architekt ezt elutasítja: a flag csak `--user` hatókörben kapcsolható a hozzáféréssel rendelkező szolgáltatásfiókra (így a név csak annak a fióknak a prop-jába kerül), és a grant-tábla marad az igazságforrás; ekkor a flag-kapcsolás és a grant két helyen él (a kiosztó lépéseknek mindkettőt kezelniük kell), ezért ez a gyengébb változat.

### 7.3 Láthatatlanság a rendes felhasználó számára

| Felület | Teendő |
|---|---|
| Böngészős felület (Invoicing, `/app/invoicing`, súgó) | semmi új prop, link, menüpont vagy szöveg; a `InvoiceController::index` tartalma nem változik; a `HelpController` súgóba nem kerül említés |
| `features` Inertia prop | rejtett flag (7.2) |
| Nyelvi fájlok | a `vite-i18n.ts` a `modules/*/lang` minden szövegét a frontend szótárba fordítja (3. pont): ezért az API hibaüzenetei **nem kapnak fordítókulcsot**, `__()`-t sem használnak: szándékosan angol, gépi `code` + rövid `message`; az admin felület szövegei semlegesek („Integration access”, „Service token”), nem említik az „API”-t vagy a számlázót; ha ez nem elég, az admin szövegek csak az admin vezérlő Inertia propjából jönnek (nyitott döntés, 16. pont) |
| Útvonal-felderítés | a `Wayfinder` a vezérlők útvonalaiból TypeScript-függvényeket generál (`resources/js/actions`, `resources/js/routes`, a `.gitignore` szerint nem a tárban): **ellenőrizve (2026-12-07): a `laravel/wayfinder` és a vite-plugin 0.1.11 nem tud útvonalat kizárni (csak `patterns`, `actions`, `routes`, `formVariants`, `skipDatabase`, `path`, `command` van), ezért a generált fájlok (`resources/js/routes/private-api`, `resources/js/actions/.../PrivateApiController.ts`) tartalmazzák a `/api/private/v1` útvonalakat.** Ezek gitignore-ban vannak és nem kerülnek az image-be (csak a `public/build`); a tree-shaking miatt a buildbe csak az importált modul jut, ezért a CI-ellenőrzés a buildelt `public/build` tartalmára fut: nincs benne `api/private` és `invoicing.private-api` (14. pont; `scripts/check-private-api-concealment.sh`). Aki a privát útvonal-függvényt importálná, azt ez az ellenőrzés fogja meg |
| `OPTIONS`, `HEAD`, rossz metódus, záró perjel | minden a 404-es válaszra fut (11.1) |
| CORS | nincs CORS-fejléc; a `config/cors.php` a tárban nincs, a keretrendszer alapértelmezése `api/*`-ra engedékeny lehet (ellenőrizendő): explicit, üres `paths` konfiguráció és teszt |
| Dokumentáció | a nyilvános és a `/app` súgóban, a marketing oldalon, az árlistán, a csomagleírásokban nem szerepel; az ügyfél felé nem készül OpenAPI. A specifikáció ez a dokumentum és a modul `docs/modules/Invoicing/` leírása (a tár belső dokumentuma) |
| Modul- és csomaglisták, jogosultságok | **nincs új modul, nincs `module.json` jogosultság, nincs csomag-kötés**: így nem jelenik meg a bérlői szerepkör-szerkesztőben, a modul- vagy csomagoldalon, az `Entitlements` felületein |
| Audit | a kiosztás és a tokenek életciklus-eseményei bérlő nélküli (platformszintű) sorok; a bérlői `AuditLog::recent()` nem adja vissza (7.4) |
| E-mail és értesítés | a kiosztás és a token létrehozása **nem küld** e-mailt vagy értesítést a bérlő tagjainak |
| Számla a bérlő listájában | az API-n át létrehozott számla **rendes számla**, a bérlő listáján megjelenik (ez a szándék: a bérlő számlázási adata); semmilyen jelölés nem utal az eredetére (a `note` az API-ból csak a kliens saját szövegét tartalmazza) |
| Hiba- és belső válaszok | a belső hibák a meglévő `ConcealInternalErrors` mintát követik (általános üzenet, hivatkozás), a 4xx üzenetek nem hivatkoznak belső osztályra, útvonalra vagy bérlőre |
| Admin útvonalak | a `platform` middleware nem adminnak 403-at ad (ellenőrzött), ami elárulná az útvonal létezését; ezeken az útvonalakon **404** kell: új alias (pl. `platform.concealed`), szerződés-igény |

Ismert, elfogadott maradék: az a bérlői felhasználó, akinek a bérlőjében egy szolgáltatásfiók számlát készít, a számlát látja (a szerzőt is, mint felhasználót). Az API létezésére ebből nem következik semmi.

### 7.4 Nincs csomaghoz kötve

A funkció nem kerül a csomagok (`start`, `business`, `premium`, `friend`) és kiegészítők (`marketplace`, `ai`) közé; az `Entitlements`-et nem használja, a `module.json` `plans` kulcsa üres marad, nincs új jogosultság és nincs bérlői beállítás. A korlátokat (token-lejárat, hívásszám) a grant és a limiterek adják.

## 8. Hitelesítés

### 8.1 Sanctum vagy egyedi token

| | Laravel Sanctum | Egyedi token (javasolt) |
|---|---|---|
| Jelenlét | **nincs** a projektben (3. pont); új függőség jóváhagyást kér (`AGENTS.md`: függőséget jóváhagyás nélkül nem módosítunk) | nincs új függőség |
| Tábla és migráció | a `personal_access_tokens` tábla a keretrendszer-szintű (nem modulos) migrációval jönne; a projekt szabálya a modulonkénti táblaelőtag és a migráció a saját modulban | `invoicing_api_*` táblák az Invoicing modulban |
| Bérlő- és grant-kötés, IP-korlát, scope-plafon | nincs; a Sanctum `tokenable` a felhasználóhoz köt, ezt mind egyedi kód adná | a modell része |
| Útvonalak | alapból regisztrál egy `sanctum/csrf-cookie` útvonalat (kikapcsolható), amely felesleges és elárulna valamit | nincs |
| Token-forma | azonosító + titok, SHA-256 hash, `abilities` | azonos elv, saját forma |
| Később | a terv 4. pontja a kassza-eszköz párosításához említi: ott lehet értelme | ha a nyilvános API megépül, a közös token-kód Core-ba emelése mérlegelendő (Architekt) |

**Választás: egyedi token.** Indok: a tényleges követelmények (grant-kötés, bérlő, IP, scope-plafon, azonnali érvénytelenítés a tagság és a jogosultság változására, útvonal-rejtés) a Sanctumot egyébként is kiegészítésre szorítanák, a függőség és a keretrendszer-szintű tábla viszont ellentétes a modulhatárokkal. A váltás költsége kicsi, ha a token csak a `(key_id, secret_hash)` párra épít.

### 8.2 Token-forma és tárolás

- Forma: `vdl_<key_id>.<secret>`, ahol a `key_id` 12 karakter (nyilvános, indexelt), a `secret` 43 karakter (256 bit, base64url, `random_bytes`-ból). A `vdl_` előtag a nyilvános márkára (Vendolum) utal, nem a belső névre; a forma titokellenőrző eszközökkel (secret scanning) mintára illeszthető.
- Tárolás: **csak a `secret` SHA-256 hash-e** (`hash('sha256', …)`), a `key_id` külön oszlopban. A keresés `key_id` szerint, majd `hash_equals`. Nagy entrópiájú titok esetén a gyors hash megfelelő (ugyanezt a mintát használja a WP CareGrid connector-hitelesítője). **Szándékosan nincs `APP_KEY`-alapú pepper**, hogy a token ne függjön az `APP_KEY` rotációjától (`docs/app-key-rotation.md`).
- A nyers token **csak létrehozáskor** látszik: az admin válaszában, `Cache-Control: no-store` fejléccel, **nem** munkamenet-flash vagy redirect útján (a munkamenet-tár ne őrizze meg); a nyers érték nem kerül naplóba, auditba, e-mailbe vagy az adatbázisba. Az admin lista csak a `key_id`-t (és a név, a lejárat és az utolsó használat adatait) mutatja.
- A kulcsmező neve legyen `key_id`, **nem** `token_id`: a Monolog-redakció a `token` szóelemet takarja (`(^|_)token(_|$)`), és a nyilvános azonosító a hibakereséshez a naplóban kell.

### 8.3 Scope-ok és tulajdonságok

| Scope | Mit enged | Szükséges bérlői jogosultság |
|---|---|---|
| `invoices:create` | piszkozat létrehozása; olvasás a saját létrehozású számlákon | `invoicing.invoices.manage` |
| `invoices:issue` | kiállítás (a piszkozat után vagy `issue=true`) | `invoicing.invoices.manage` |
| `invoices:read` | állapot, keresés külső azonosítóra, PDF | `invoicing.invoices.view` |

Alapból új token **csak `invoices:create`** (és `invoices:read`) scope-ot kap: a kiállítás külön, tudatos admin-lépés (az új token „piszkozat-módban” indul, a WP CareGrid `dry_run` mintájára).

Token-tulajdonságok: név és `client_key` (a külső azonosítók névtere, pl. `woo-shop-1`, `wpcaregrid`; admin adja, a kliens nem hamisíthatja); scope-ok (a grant plafonján belül); kötelező lejárat (alap 90 nap, legfeljebb 365); opcionális, de **éles tokenhez ajánlott (alap: kötelező, indoklással felülírható)** IP-engedélylista (CIDR); legfeljebb 3 egyidejűleg aktív token grantonként (átfedő rotációhoz); utolsó használat időpontja és IP-je (legfeljebb percenként frissítve, a WP CareGrid connector mintájára).

### 8.4 Életciklus

- **Létrehozás:** csak admin, jelszó-megerősítés után (a Fortify `password.confirm` használata az admin útvonalakon ellenőrizendő), indoklással; audit.
- **Rotáció:** admin „rotálás”: új token jön létre az átfedéshez, a régi lejárata `min(eredeti, most + 7 nap)` értékre rövidül; az új tokent a kliens beállításába kell átvezetni; a régit az admin azonnal visszavonhatja. Önkiszolgáló rotációs végpont nincs.
- **Visszavonás:** azonnali; a hitelesítés minden kérésnél adatbázisból olvas (nincs gyorsítótár), így a hatás a következő kérésnél érvényesül. Grant-visszavonás az összes tokent érvényteleníti. Vészleállítás: `ft:flag:disable invoicing.private-api --platform` (mindenre 404).
- **Lejárat:** a lejárt token 404; az admin lista lejárat előtt (14 nap) jelzi a közelgő lejáratot.
- **Nyers token elvesztése:** nincs visszaállítás; új token készül.

### 8.5 Aláírt kérés és webhook (HMAC)

- **Alap:** bearer token + TLS + IP-korlát + idempotencia. Ez a saját, szerver-oldali kliensekre (WP CareGrid, a WooCommerce-bővítmény PHP-oldali hívása) elegendő.
- **Opcionális kérés-aláírás (S5):** tokenenkénti `require_signature`: a kliens külön **aláíró titkot** kap (nem a bearer), és minden kéréshez `X-Timestamp` és `X-Signature` fejlécet küld: `HMAC-SHA256(aláíró titok, időbélyeg + "." + metódus + "." + útvonal + "." + sha256(törzs))`; ±300 mp tolerancia (a WP CareGrid Stripe-fogadója is 300 mp-et használ); a `(key_id, aláírás)` pár Redisben 600 mp-ig megjegyezve (újrajátszás ellen). Az aláíró titok **visszafejthetően** kell (HMAC-hez), ezért `encrypted` cast: ez egy új `APP_KEY`-függő mező, amelyet a `docs/app-key-rotation.md` felsorolásába be kell vezetni a megvalósításkor.
- **WooCommerce natív webhook (B1, S5):** külön belépő: `POST /api/private/v1/hooks/woocommerce/{hook_key}`, ahol a `hook_key` 128 bites, kitalálhatatlan azonosító; a törzs HMAC-SHA256 aláírását a WooCommerce megosztott titokkal számolja (a pontos fejléc-nevek és kódolás ellenőrizendők), a mi oldalunkon `encrypted` titokkal ellenőrizve, `hash_equals`-szal. A WooCommerce aláírása időbélyeget nem tartalmaz, ezért az újrajátszás elleni védelem az idempotencia (rendelésazonosító) és a kézbesítés-azonosító megjegyzése. Ismeretlen `hook_key` vagy rossz aláírás: 404.
- A bearer és az aláíró titok **nem azonos**, és más-más életciklusuk lehet.

## 9. Végpontok (v1)

Alap: `/api/private/v1`, JSON, UTF-8, állapotmentes. A prefix konfigurálható (`invoicing.private_api.prefix`), de nem lehet azonos a nyilvános API-éval (`/api/v1`).

| Metódus és útvonal | Scope | Leírás |
|---|---|---|
| `POST /invoices` | `invoices:create` (`issue=true` esetén + `invoices:issue`) | számla létrehozása piszkozatként, opcionálisan azonnali kiállítással; `Idempotency-Key` kötelező |
| `GET /invoices/{id}` | `invoices:read` | állapot; csak a **ugyanezzel a `client_key`-jel létrehozott** számla látható, minden más 404 (nincs bérlő-szintű felsorolás vagy kitalálható azonosító-bejárás) |
| `GET /invoices?external_reference=…` | `invoices:read` | keresés a kliens névterében (bizonytalan állapot egyeztetéséhez) |
| `POST /invoices/{id}/issue` | `invoices:issue` | meglévő piszkozat kiállítása; `Idempotency-Key` kötelező |
| `GET /invoices/{id}/pdf` | `invoices:read` | a számla PDF-je (csak ha archiválva van; különben 404 `pdf_not_available`) |
| `GET /self` | bármely érvényes token | a token állapota: scope-ok, lejárat, a bérlő pénzneme, `can_issue` (provider-előellenőrzés összegzése) |

Nincs `PUT`, `DELETE`, sztornó és módosító végpont az első szeletben. Későbbi bővítés: `POST /invoices/{id}/storno` az `InvoiceType::Storno` meglévő útján, külön scope-pal.

**Fejlécek:** kérés: `Authorization: Bearer …`, `Content-Type: application/json`, `Accept: application/json`, `Idempotency-Key`. Válasz: `X-Request-Id` (ULID, a naplóval és a hibával közös), `Idempotent-Replayed: true` ismétlésnél, `Cache-Control: no-store`, `Retry-After` 409 `request_in_progress` és 429 esetén. Max törzsméret 256 KiB.

**Válasz-erőforrás (engedélylista):** `id`, `status` (`draft`, `issued`, `uncertain`), `invoice_number`, `invoice_type`, `external_reference`, `currency`, `net_total`, `vat_total`, `gross_total` (egész másodlagos pénzegység), `issued_at`, `has_pdf`. **Nem** része: eladói pillanatkép, provider-azonosítók és -kód, hitelesítő adat, belső hibaok, a vevő adatai (a hívó ezeket küldte be).

**Állapotkódok:** `201` új piszkozat; `200` ismétlés vagy sikeres kiállítás; `202` a kiállítás `uncertain` (a hívó a `GET`-tel egyeztet, **újra nem küld**); `404` minden jogosulatlan eset; a többi a 10.2 szerint.

## 10. Idempotencia és hibamodell

### 10.1 Idempotencia

Két, egymást kiegészítő védelem:

1. **HTTP-szintű:** `Idempotency-Key` (`/^[A-Za-z0-9._:-]{16,128}$/`, mint a `operation_key` szabálya). Azonos kulcs és azonos törzs → az eredeti válasz (`Idempotent-Replayed: true`); azonos kulcs, **eltérő** törzs (`request_hash` = a kanonizált törzs SHA-256-ja) → `409 idempotency_conflict`.
2. **Üzleti szintű:** `(bérlő, client_key, external_reference)` egyedi. Ugyanaz a rendelés vagy Stripe-számla **új kulccsal sem** készít második számlát: azonos tartalommal `200`, a meglévő számla; eltérő tartalommal `409 external_reference_conflict` (a már kiállított számlát nem írjuk felül; javítás a felületen vagy későbbi módosító/sztornó végponttal).

Megvalósítás: a `invoicing_api_requests` tábla (13.3) beszúrása és a piszkozat létrehozása **egy tranzakcióban** történik; az egyediségi kulcs ütközése a párhuzamos kérést a meglévő sorra tereli (a második kérés `409 request_in_progress`-t kap `Retry-After: 2`-vel, ha az első még nem fejeződött be). A kiállításnál a szerver a `operation_key`-t **determinisztikusan** képzi: `pa:` + `sha256(tenant_id + ":" + invoice_id)`, így az ismétlés ugyanazt a meglévő `IssueInvoice` idempotens ágát éri el, és a szolgáltató felé is ugyanaz a hivatkozás megy. Az idempotencia-sorok a számla élettartamáig megmaradnak (nincs időablak, mert az üzleti egyediség ezen nyugszik).

### 10.2 Hibamodell

Forma (a WP CareGrid connector hibaformájával egyezően): `{"error": {"code": "snake_case", "message": "English text", "details": {…}, "request_id": "…"}}`. Az üzenet rövid, angol, belső részletet nem tartalmaz; a `details` csak validációnál (mezőnév → ok kód) és konfliktusnál (`invoice_id`) van.

| Státusz | `code` | Mikor |
|---|---|---|
| 400 | `idempotency_key_required`, `malformed_request` | hiányzó vagy rossz kulcs, nem JSON |
| 403 | `insufficient_scope` | **érvényes** token, de a művelethez nincs scope-ja |
| 404 | (a jogosulatlan eseteknél nincs `code`, a keretrendszer alap 404-es válasza) | minden jogosulatlan, érvénytelen vagy nem létező eset |
| 404 | `invoice_not_found`, `pdf_not_available` | érvényes token, nem létező vagy nem a kliensé |
| 409 | `idempotency_conflict`, `external_reference_conflict`, `request_in_progress` | 10.1 |
| 409 | `issuing_unavailable` | a kiállítás kapuja zár (nincs provider, a preflight nem kész, a szolgáltatói dátum-kapu zár, a fejlesztői számozó nem engedélyezett környezetben); a piszkozat megmarad |
| 413 | `payload_too_large` | > 256 KiB |
| 422 | `validation_failed`, `currency_unsupported`, `totals_mismatch`, `vat_code_required` | bemenet |
| 429 | `rate_limited` | **csak érvényes tokennél** |
| 500 | `server_error` | általános hiba, `request_id`-val |

Az `InvalidInvoice` okait (`empty_lines`, `invalid_line`, `invalid_vat_treatment`, `already_issued`, `operation_key_conflict`, `original_not_issued`, `missing_seller_profile`, `provider_unavailable`, `not_uncertain`) egy rögzített térkép képezi a fenti kódokra; a `missing_seller_profile` és a `provider_unavailable` kifelé egyaránt `issuing_unavailable` (a bérlő konfigurációs részletét nem adjuk ki).

## 11. Biztonság és visszaélés elleni védelem

### 11.1 Egységes 404 (rejtettség)

- Egyetlen belépő middleware (pl. `private.api`) hajtja végre a döntést, és **minden sikertelen ág ugyanazt a `NotFoundHttpException`-t dobja**: hiányzó vagy rossz formájú token, ismeretlen `key_id`, hash-eltérés, visszavont vagy lejárt token, grant visszavonva vagy lejárt, rossz IP, a platform flag ki, a felhasználó vagy a tagság vagy a bérlő nem megfelelő, a jogosultság hiányzik. A keretrendszer ugyanazt a választ adja, mint egy nem létező `/api/…` útvonalra: azonos státusz, törzs és releváns fejléc; teszt hasonlítja össze byte-szinten.
- A `405 Method Not Allowed`, az `OPTIONS` és a `HEAD` is ide fut (a prefix alatti `fallback` útvonal és a `MethodNotAllowedHttpException` leképezése 404-re **hitelesítés nélküli** hívónál; érvényes tokennél a 405 megengedett).
- **A 429 nem árulkodhat:** a hitelesítési kudarcokra nincs 429; a sikertelen próbák IP-nkénti számlálója (`private-api-miss`, pl. 30/perc) túllépésekor a hívó **továbbra is 404-et** kap, és az adatbázis-keresés elmarad. A throttle a hitelesítés **után** fut az érvényes hívónál.
- Olcsó elővizsgálat adatbázis-hívás előtt: a token formai ellenőrzése (reguláris kifejezés); a hash-összevetés a kudarc-ágon is `hash_equals`-szal, az időeltérés minimalizálására.
- Nincs `Set-Cookie`, nincs munkamenet, nincs `Link`/előtöltési fejléc; a globális `AddSecurityHeaders` változatlanul fut.

### 11.2 Throttle (új limiterek, a meglévők érintetlenek)

| Limiter (új) | Kulcs és korlát (kiindulás, mérés után hangolandó) |
|---|---|
| `private-api-miss` | IP: 30/perc a sikertelen próbákra (a válasz nem változik, 11.1) |
| `private-api` | token (`key_id`): 60/perc minden hívásra |
| `private-api-write` | token: 20/perc `POST`-ra |
| `private-api-issue` | bérlő: 20/perc és napi plafon (grantonként beállítható, alap 200 kiállítás/nap) |

A meglévő `api` és más limiterek értékei nem változnak; az új limiterek az `app/Providers/RateLimitServiceProvider.php`-ban kapnak helyet (Architekt-hatáskörű fájl), tesztekkel a `RateLimitTest` mintájára (429, a törzsben csak a `message`, itt a 10.2 forma).

### 11.3 Audit és hívásnapló

- **Életciklus-események** (`core_audit_logs`, **`tenant_id = NULL`**, a célbérlő a `context.target_tenant_id`-ben, így a bérlői `AuditLog::recent()` nem adja vissza): `invoicing.private_api.grant.created|updated|revoked|expired`, `invoicing.private_api.token.created|rotated|revoked|expired`; aktor a platform admin; indok és scope-ok a kontextusban, **titok soha** (csak a `key_id`).
- **Hívásnapló** (`invoicing_api_calls`, 13.3): minden hitelesített hívásról egy sor: bérlő, grant, token (`key_id`), metódus, útvonal-név, státusz, hibakód, számlaazonosító, IP, felhasználói ügynök (rövidítve), `request_id`, időtartam, ismétlés-e. **Törzset nem tárol** (vevői személyes adatok). A sikertelen (jogosulatlan) próbák nem a hívásnaplóba, hanem az alkalmazásnaplóba kerülnek (IP, útvonal, időpont; token nélkül), mert ott nincs grant, amelyhez a sor köthető.
- **Számlaesemények:** a számla létrehozása és kiállítása a meglévő `InvoiceDrafted`/`InvoiceIssued` eseményeken és a `RecordInvoiceAudit`-on át naplózódik (a hívó felhasználó mint aktor); ez a bérlő saját számlaadata, nem az API metaadata.
- **Megőrzés:** a hívásnapló 180 nap (konfigurálható), napi `…:prune-calls` parancs az `ft:audit:prune` mintájára.

### 11.4 Bérlői izoláció

- A bérlő **kizárólag a grantból** jön; a kérésben nincs `tenant_id`, és ha van ismeretlen mező, 422. A middleware a `ManagesTenantContext` szerződéssel állítja be (és `finally`-ban törli) a kontextust, a felhasználót a kérés őrére állítja (munkamenet nélkül), így a `BelongsToTenant` modellek, a `TenantPermissions`, az audit-aktor és a feature-kontextus ugyanúgy működik, mint a webes úton.
- Az összes lekérdezés a meglévő bérlői hatókörön át fut: másik bérlő számlájára hivatkozó azonosító 404. A sorfeladatok a meglévő `TenantQueuePropagator` útján viszik a kontextust.
- Kötelező elkülönítési teszt (DoD P3): A bérlő tokenje nem látja és nem módosítja B számláját, a külső azonosító névtere bérlőnként és kliensenként külön.

### 11.5 CSRF, CORS, süti

A privát útvonalcsoport **nem a `web` csoportban** van: nincs munkamenet, süti, CSRF-ellenőrzés; ezt a CSRF-teszt (`CsrfProtectionTest` minden `web` állapotváltoztató útvonalra 419-et vár) nem érinti, mert a csoport tokenhez kötött, és a teszt külön bizonyítja, hogy token nélkül mindig 404. Böngészős munkamenet-süti **nem** hitelesít: süti + token nélkül a hívás 404. CORS: nincs fejléc, az `OPTIONS` 404 (11.1); böngészőből a token használata nem támogatott, a kliensek szerveroldaliak.

### 11.6 A kiállítás kapuinak megőrzése

- Az API a meglévő `IssueInvoice::issue()` útját hívja: ugyanaz a provider-feloldás, `InvoiceProviderPreflight::isLocallyReady()` a foglalás előtt, ugyanaz az `uncertain` foglalás és az újraküldés-tiltás, ugyanaz a Core ÁFA-ellenőrzés. **Új kiállító út nem keletkezik.**
- A fejlesztői számozó éles környezetben nem használható; az API-ban nincs kapcsoló, amely ezt oldaná.
- A számla dátumát a szerver adja, így a szolgáltatói „aznapi” dátumkapu nem kerülhető meg a kliens által küldött dátummal.
- Új hívási hiba (pl. `provider_unavailable`) a piszkozatot nem törli.
- A `issue=true` csak `invoices:issue` scope mellett működik, amely alapból **nincs** kiosztva; az issue-képesség engedélyezése az adaptereken külön, jogi és tesztfiókos igazolás után történik (a jelenlegi fail-closed állapot változatlan).

### 11.7 Titokkezelés, adatvédelem, visszaélés

- Titkok (bearer, aláíró titok, webhook-titok) a környezeti változón vagy a fent leírt hash-elt/`encrypted` tárolón kívül sehol: nem kerülnek naplóba, az Inertia-propba, e-mailbe, audit-kontextusba. A Monolog-redakció a `token`, `secret`, `authorization`, `signature` kulcsokat takarja; a mezőneveket úgy kell választani, hogy illeszkedjenek (`signing_secret`, `webhook_secret` illeszkedik a `secret`-re; a nyilvános `key_id` szándékosan nem). Új, nem illeszkedő érzékeny mező esetén a `logging.redaction.keys` bővítendő, a `LogRedactionTest` kiegészítendő, a `SensitiveInput::DONT_FLASH` pedig az admin űrlap mezőivel.
- Adatvédelem: a kérés vevői személyes adatot hordoz (név, cím, adószám); ezt a rendszer a bérlő számlaadataként tárolja, a hívásnapló törzset nem; az IP-címek a hívásnaplóban 180 napig élnek. Az adatkezelési és megőrzési kérdések (számviteli megőrzés, az érintetti törlés kapcsolata) a `docs/legal-todo.md` ügye; a jogi értékelés **ellenőrizendő**, a saját szolgáltatások esetén a bérlő (Zsolt cége) az adatkezelő. Harmadik fél (nem saját) bérlőnek adott hozzáférés előtt adatfeldolgozási feltételek kellenek.
- Visszaélés ellen: a 11.2 limiterek és a napi kiállítási plafon, az admin által bármikor azonnal visszavonható grant, a „piszkozat-mód” alapértelmezés, az olvasás a kliens saját számláira korlátozva (nincs enumeráció), 50 soros és 256 KiB-os korlát, hibásan sokszor ütköző (`idempotency_conflict`) kliens riasztása a naplóban (`invoicing.private_api.anomaly`).

## 12. Admin felület (platform admin)

Útvonal: a `routes/admin.php`-ban, a meglévő `auth`, `verified`, `platform`, `platform.2fa` mögött, **nem admin számára 404** (7.3), az Inertia oldalak neve semleges (pl. `admin/integrations/…`, mert a Vite-build az oldalakat külön fájlokba teszi, és a nevek a manifestben látszhatnak; ellenőrizendő). A vezérlők az `app/Http/Controllers/Admin` alatt az Invoicing által adott **szerződésen** át dolgoznak (az `app` réteg modulból csak `Contracts`-ot és `Events`-et használhat); a későbbi Admin modul ugyanerre épül.

| Képernyő | Tartalom |
|---|---|
| Hozzáférések (lista) | grantok: felhasználó (név, e-mail), bérlő, állapot, lejárat, scope-plafon, aktív tokenek száma, utolsó használat és IP; szűrők (bérlő, felhasználó, állapot, közelgő lejárat) |
| Hozzáférés kiosztása | felhasználó keresése e-mail alapján; bérlő választása **csak a felhasználó aktív tagságai közül**; scope-plafon, lejárat, kötelező indoklás; a jogosultsági előfeltételek ellenőrzésének listája (megerősített e-mail, aktív tagság, szerep, a scope-hoz tartozó jogosultság) és a hiányok magyarázata; jelszó-megerősítés |
| Hozzáférés részletei | tokenek (név, `client_key`, `key_id`, scope-ok, lejárat, IP-lista, utolsó használat); új token létrehozása (a nyers érték egyszer látszik); rotálás; visszavonás; a grant letiltása (azonnal minden tokent érvénytelenít) |
| Hívásnapló | hívások szűréssel (grant, token, státusz, hibakód, időszak); sorok: idő, metódus, útvonal-név, státusz, hibakód, számlaazonosító, IP, időtartam, `request_id`; **törzs nincs** |
| Vészleállítás | a flag globális kikapcsolása a rendszerállapot-oldalon (a CLI ugyanezt teszi): megerősítéssel |

CLI-egyenérték (üzemeltetői, a `ft:flag:*` mintájára): `ft:private-api:grant`, `:revoke`, `:list`, `:prune-calls` (a pontos aláírás a megvalósításkor); a vész-visszavonás (`--all`) az adminfelület nélkül is elérhető. Minden műveletnek audit-sora van (11.3). A szövegek az `en`/`hu` fordításban szerepelnek, semleges szavakkal (7.3); az admin felület szövegeinek helye a 16. pontban nyitott döntés.

## 13. Hatás a többi modulra, szerződés-igények, migrációk, flag

### 13.1 Hatás

| Modul | Hatás |
|---|---|
| Invoicing | itt él az API, a grant- és token-modell, az idempotencia-sorok és a hívásnapló; a meglévő web-útvonalak, a `InvoiceController`, a súgó és az Inertia propok **nem változnak** |
| Core | szerződés-igények (13.2); a platform admin és az audit meglévő mechanizmusait használja |
| Customers | nincs hatás (a vevő pillanatkép a bemenetből jön, nem a vevőtörzsből) |
| POS, Cash, Inventory, Purchasing, Catalog, Reports, ReceiptData | nincs hatás; az API-n át készült számla rendes számla, a Reports számlázási riportjában megjelenik |
| Invoicing.Billingo, Invoicing.Szamlazz | nem változnak; a kiállítás kapuit az Invoicing hívja |
| Channels (később) | a belső számlakészítő szolgáltatást használhatja; nem függ ettől a tervtől |

### 13.2 Szerződés-igények (Architekt)

1. **Core, hidden feature:** `module.json` `features` opcionális `hidden: true`; az ilyen flag nem kerül az Inertia `features` megosztásba (`HandleInertiaRequests`), az `active()`/CLI változatlan. (7.2)
2. **Core, aktív tagság és bérlő ellenőrzése munkamenet nélkül:** szerződés (pl. `TenantMembership::isActive(userId, tenantId)` és a bérlő állapota), a `TenantSelector` belső logikájának nyilvános, munkamenet nélküli megfelelője; a `TenantPermissions::allows` hívhatósága kérés-őrre állított felhasználóval (igazolandó).
3. **App, `platform.concealed` alias:** nem admin számára 404 (a `platform` 403-at ad). (7.3)
4. **App, útvonal és CORS:** a prefix alatti állapotmentes útvonalcsoport regisztrálása (a modul `loadRoutesFrom` mintájával, de `web` middleware nélkül), explicit üres `cors` konfiguráció, a `RateLimitServiceProvider` bővítése az új limiterekkel (11.2).
5. **Invoicing Contracts:** az admin felület szerződése (grant- és token-kezelés, hívásnapló-lekérdezés) a `Contracts\PrivateApi` névtérben; a DoD P15 2026-11-28-i kivétele szerint a `Contracts` a funkció saját PR-jében is változhat külön „Szerződésváltozás” szakasszal.
6. **Invoicing, bemenet:** sor-nettó összeg vagy több tizedes az egységárhoz (6.4); a `vat_rate_code` központi katalógusa (nyitott feladat).
7. **Vite/Wayfinder:** a plugin nem támogatja a kizárást (ellenőrizve, lásd a 11. pont útvonal-felderítés sorát); a védelem a buildelt frontend CI-ellenőrzése.

### 13.3 Migrációk (az Invoicing modulban, csak bővítő, `docs/modules/Invoicing/…`, `ft-migrations`)

Új táblák, a meglévők változatlanok (nincs contract lépés):

| Tábla | Fő oszlopok |
|---|---|
| `invoicing_api_grants` | `tenant_id`, `user_id`, `status`, `scope_ceiling` (json), `expires_at`, `reason`, `granted_by`, `revoked_at`, `revoked_by`, `revoke_reason`; egyedi `(tenant_id, user_id)` |
| `invoicing_api_tokens` | `grant_id`, `tenant_id`, `key_id` (egyedi), `secret_hash` (64), `name`, `client_key`, `scopes` (json), `ip_allowlist` (json, null), `expires_at`, `last_used_at`, `last_used_ip`, `revoked_at`, `rotated_from_id`, `signing_secret` (`encrypted`, null, csak S5), `created_by` |
| `invoicing_api_requests` | `tenant_id`, `client_key`, `operation` (`create`/`issue`), `idempotency_key`, `external_reference` (null az `issue` soron), `request_hash`, `invoice_id`, `response_status`; egyedi `(tenant_id, client_key, operation, idempotency_key)` és `(tenant_id, client_key, external_reference)` |
| `invoicing_api_calls` | `tenant_id`, `grant_id`, `token_id`, `method`, `route`, `status`, `error_code`, `invoice_id`, `ip`, `user_agent`, `request_id`, `duration_ms`, `replayed`, `occurred_at`; indexek `(tenant_id, occurred_at)`, `(token_id, occurred_at)` |

A kompatibilitási (`compat`) lépés szempontjából az új táblák az előző kiadást nem érintik. Az `invoicing_api_tokens.signing_secret` mező csak az S5-tel jön, vele együtt a `docs/app-key-rotation.md` frissítése.

### 13.4 Feature flag, entitlement

- Flag: `invoicing.private-api` (az `invoicing.` előtag a modulé, `since`: a megvalósító kiadás), alapból **ki**, leírás angolul. A bekapcsolás **élesben a tulajdonos külön lépése** (terv 26. pont); ügynök csak tesztben kapcsolja.
- A flag törlése nem tervezett (vészleállító kapcsoló, tartós): ezt a `details.md` „Feature flagek” sora indokolja; ez eltérés az `ft-feature-flags` skill flag-adósság szabályától (a teljes bevezetés után legkésőbb két kiadáson belül törlendő), ezért Zsolt jóváhagyását kéri.
- Entitlement és csomag: nincs (7.4).

## 14. Teszt- és elfogadási terv

Minden tesztet MariaDB-n (a `docker compose run --rm test` szolgáltatáson) kell futtatni; külső hívás `Http::fake()` és `Http::preventStrayRequests()` mellett. A „rendes felhasználó nem érzékeli” és a bérlői izoláció a legfontosabb.

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | belépett, megerősített, a bérlő tagja, grant **nélkül** | `GET`, `POST`, `PUT`, `DELETE`, `OPTIONS`, `HEAD` a `/api/private/v1/…` bármely útvonalára (létező és nem létező) | ugyanaz a 404 státusz, törzs és releváns fejléc, mint egy nem létező útvonalra; nincs `Set-Cookie` | Teszt |
| 2 | érvényes token, de a platform flag **ki** | hívás | ugyanaz a 404 | Teszt |
| 3 | lejárt, visszavont, rossz IP-ről használt, hibás formájú, ismeretlen `key_id`, visszavont grant, felfüggesztett tagság, felfüggesztett bérlő, megszűnt jogosultság, nem megerősített e-mail | hívás | mind ugyanaz a 404 | Teszt |
| 4 | érvényes token, hibás metódus | `GET /invoices` helyett `DELETE` | 405 csak érvényes tokennél, hitelesítés nélkül 404 | Teszt |
| 5 | rendes felhasználó, minden meglévő Invoicing oldal és az Inertia propok | oldalbetöltés | nincs `invoicing.private-api` a `features` propban (rejtett flag), nincs hivatkozás, szöveg vagy útvonal az API-ra; a `lang` mappákban nincs API-kulcs | Teszt; Review |
| 6 | a buildelt frontend | `grep` a `public/build` tartalmában (a generált útvonal-fájlok szándékosan tartalmazzák az útvonalat, nem szkennelődnek: lásd a 11. pont útvonal-felderítés sorát) | nincs `api/private` és `invoicing.private-api` | CI (a `frontend` lépés után); **megvalósítva**: `scripts/check-private-api-concealment.sh`, a `docker/ci/run.sh` `frontend` lépésének végén, bats-teszttel |
| 7 | A és B bérlő, A tokenje | B számlájának azonosítójával `GET`, `POST …/issue`, ismert külső azonosító B-ben | 404, B adata változatlan; a kérésben küldött `tenant_id` 422 | Teszt (P3) |
| 8 | kétféle `client_key` ugyanabban a bérlőben | azonos `external_reference` | két külön névtér; az egyik kliens a másik számláját 404-ként látja | Teszt |
| 9 | azonos `Idempotency-Key` és törzs | kétszer `POST /invoices` | egy számla, a második `Idempotent-Replayed: true` | Teszt |
| 10 | azonos kulcs, eltérő törzs | `POST /invoices` | `409 idempotency_conflict`, nincs új számla | Teszt |
| 11 | azonos `external_reference`, új kulcs, azonos tartalom | `POST /invoices` | `200`, a meglévő számla | Teszt |
| 12 | tíz párhuzamos, azonos kérés (külön adatbázis-kapcsolaton) | `POST /invoices` | pontosan egy számla és egy kiállítási kísérlet | Teszt (MariaDB) |
| 13 | piszkozat, `issue` ismételve | `POST …/issue` kétszer | egy provider-hívás (`Http::fake` számlálja), azonos válasz | Teszt |
| 14 | nincs provider, vagy a preflight nem kész, vagy éles környezetben fejlesztői számozó | `issue=true` | `409 issuing_unavailable`, a piszkozat megmarad, külső hívás nincs | Teszt |
| 15 | `uncertain` provider-válasz | `issue=true`, majd ismétlés | `202`, az ismétlés nem küld újra | Teszt |
| 16 | a kliens `invoice_date`-et küld | `POST /invoices` | 422 (a dátumot a szerver adja) | Teszt |
| 17 | a token-életciklus | létrehozás, használat, lejárat, rotálás (átfedés), visszavonás, grant-letiltás, legfeljebb 3 aktív token | a nyers token csak a létrehozás válaszában; az adatbázisban csak hash; a visszavonás a következő kérésnél hat; `last_used_at` frissül | Teszt |
| 18 | scope-ok | `invoices:create`-es token `issue`-ra; `invoices:read`-es token `POST`-ra | `403 insufficient_scope`; a felhasználó szerepének csökkentése után 404 | Teszt |
| 19 | IP-engedélylista | engedélyezett és tiltott forrás | engedélyezettnél működik, tiltottnál 404 | Teszt |
| 20 | limiterek | érvényes tokennel a limit fölé; hitelesítés nélkül a `private-api-miss` fölé | érvényesnél 429 (`rate_limited`, `Retry-After`); hitelesítés nélkül továbbra is 404, soha 429 | Teszt (`RateLimitTest` minta) |
| 21 | audit | grant- és token-életciklus, hívások | bérlő nélküli audit-sorok a megfelelő kontextussal; a bérlői `AuditLog::recent()` nem adja vissza; a hívásnapló sora létezik, törzs nincs | Teszt |
| 22 | titkok | teljes folyamat | a nyers token, az aláíró titok és a jelszó nincs a naplófájlban, az auditban, az adatbázisban (csak hash), az Inertia propban | Teszt (a meglévő log-teszt mintájára, `LogRedactionTest` bővítve) |
| 23 | CSRF és süti | tokenes `POST` CSRF-token nélkül; munkamenet-süti token nélkül | az első működik, a második 404; `Set-Cookie` nincs | Teszt |
| 24 | admin | nem admin; admin 2FA nélkül; admin | nem admin 404 (rejtett útvonal), 2FA nélkül átirányítás, admin működik; token egyszer látszik | Teszt |
| 25 | `expected_totals` | eltérő összeg | `422 totals_mismatch`, nincs számla | Teszt |
| 26 | 0%-os sor `vat_rate_code` nélkül | `POST /invoices` | `422 vat_code_required` | Teszt |
| 27 | migrációk | `migrate`, `migrate:rollback`, `migrate` | zöld; az előző kiadás az új sémán (`compat`) | CI |
| 28 | WP CareGrid-kliens (az ő tárában) | `Http::fake` szerződéses teszt | a 5.2 szerinti leképezés, újrapróbálás csak hálózati hibára és 5xx-re, az idempotencia-kulcs azonos az újrapróbálásnál | Teszt (ottani tár) |
| 29 | WooCommerce-bővítmény (külön tár) | WordPress-teszt | leképezés a 6.3 szerint, a token nem kerül a böngészőbe | Teszt (külön tár) |
| 30 | az útmutató és a route-lista | `PrivateApiGuideTest` (18.4) | az útmutató gépi blokkjában szereplő végpontok, scope-ok és hibakódok pontosan egyeznek a regisztrált útvonalakkal és a hibakód-felsorolással | Teszt (CI) |
| 31 | az útmutató és a rejtettség | `PrivateApiGuideHygieneTest` | az útmutató és a skill nem hivatkozott a `lang` fájlokból, a `public/` alatt nincs másolata, nincs hozzá útvonal vagy sitemap-bejegyzés, a fájlokban nincs token-szerű érték | Teszt (CI) |
| 32 | egy **másik ügynök**, csak az útmutatót olvasva | tesztszámla létrehozása egy próbabérlőn (18.5) | a számla (a próbabérlő módjának megfelelően piszkozat vagy kiállított) létrejön, az ismétlés ugyanazt a számlát adja, a titok nem szerepel a repóban, a naplóban és a beszélgetésben | Kézi (átvételi teszt). **Elvégezve 2026-12-09** (helyi sandbox próbabérlő, piszkozat; 3 kör, a 3. hibátlan; lásd a 18.5 pont és a `details.md`) |

**Kézi, a kibocsátás engedélyezése előtt (nincs kipróbálva, amíg el nem készül):** teljes lánc szolgáltatói **tesztfiókkal** (WooCommerce teszt-áruház és WP CareGrid staging → API → piszkozat → kiállítás), éles szolgáltatói kulccsal ügynök nem dolgozik. Biztonsági átnézés a `security-review` és a `code-review` skillekkel (DoD F6).

Elfogadási kritérium a PR-ekre: a DoD 1. pontja (P1–P15) és a 2. pont (F1–F10): különösen F3 (jogosultsági mátrix: a platform admin, a grant nélküli felhasználó, a tokenes hívó), F4 (audit), F7 (flag), F9 (külső rendszer csak tesztmódban).

## 15. Szeletelés, becslés, függőségek

A becslés ügynök-munkanap (≈ egy fókuszált munkanap), tájékoztató, nem vállalás; a bizonytalansága nagy, mert az Architekt döntései és a provider-igazolás külső függőség.

| Szelet | Tartalom | Becslés | Függőség |
|---|---|---|---|
| S0 | Architekt: 13.2 szerződés-igények (hidden flag, tagság-szerződés, `platform.concealed`, útvonal/CORS/limiter váz) | 1,5–2 nap | Zsolt jóváhagyása |
| S1 | Invoicing: grant- és token-táblák, belépő middleware (egységes 404), `POST/GET /invoices`, issue, idempotencia, hívásnapló, audit, limiterek, CLI, tesztek 1–4, 7–26 | 6–8 nap | S0 |
| S2 | Admin felület: kiosztás, tokenek, hívásnapló, vészleállítás; tesztek 24 | 3–4 nap | S1 |
| S3 | WooCommerce-bővítmény (külön tár): gomb, tömeges művelet, leképezés, beállítások, WordPress-tesztek | 4–5 nap | S1 (stabil séma); a WooCommerce mezők igazolása |
| S4 | WP CareGrid-kliens (az ő tárában, a tulajdonos döntése szerint): `InvoiceSubmissionProvider`, config, sorfeladat-illesztés, szerződéses teszt | 2–3 nap | S1; a 16. pont 9–10. döntése |
| S5 | opcionális: kérés-aláírás és WooCommerce natív webhook-fogadó (HMAC), `app-key-rotation` frissítés | 3–4 nap | S1; Zsolt döntése automatikus számlázásról |
| S6 | keményítés: QA és biztonsági átnézés, a 6. pont CI-ellenőrzése, dokumentáció (`details.md`, `audit.md`, `ft-security`), terheléses próba a hívásnapló írására | 2–3 nap | S1–S4 |
| S7 | belső integrációs útmutató (18. pont): az útmutató, a vékony skill, a `docs/project-skills.md` sor, az egyezés- és higiénia-teszt, az átvételi teszt lefuttatása és naplózása | 2–3 nap | S1 (stabil végpontok), S2 (token kiosztás), próbabérlő |
| Összesen | S0–S4, S6 és S7 (S5 nélkül) | ≈ 21–28 nap | |

Külső függőségek, amelyek nem ennek a tervnek a részei: az Invoicing issue-képességének engedélyezése (provider-igazolás tesztfiókkal és jogi/adatmező-jóváhagyás) és a `vat_rate_code` katalógus; ezek nélkül az API **piszkozatot** készít, kiállítani nem tud. Sorrend: S0 → S1 → (S2 ‖ S3 ‖ S4) → S6 → S7. **Az API-szelet (S1) és az integráció (S3, S4) csak akkor „kész”, ha az S7 átvételi tesztje (18.5) lefutott**, vagyis az útmutató nem utólagos kiegészítés, hanem a „kész, ha” része.

## 16. Nyitott döntések (Zsolt, Architekt) javasolt alapértelmezéssel

| # | Kérdés | Javasolt alapértelmezés | Ki dönt |
|---|---|---|---|
| D1 | WooCommerce: bővítmény-gomb, natív webhook, vagy Channels? | B2 vékony bővítmény az első szelet; B1 később, ha automatikus számla kell; Channels külön | Zsolt |
| D2 | Token: egyedi vagy Sanctum? | egyedi (8.1) | Zsolt, Architekt |
| D3 | Hozzáférés tárolása: grant-tábla vagy csak `--user` flag? | grant-tábla + platform flag mint kapcsoló (7.2) | Zsolt, Architekt |
| D4 | Rejtett flag a Core-ban (`hidden`) vagy a flag csak `--user` hatókörben? | rejtett flag a Core-ban | Architekt |
| D5 | Útvonal-prefix | `/api/private/v1`, konfigurálható | Zsolt |
| D6 | `invoices:issue` scope alapból? | nincs; csak admin tudatos lépéssel; piszkozat-mód az alap | Zsolt |
| D7 | IP-engedélylista kötelező éles tokenhez? | igen, indoklással felülírható | Zsolt |
| D8 | Admin szövegek: semleges `lang`-kulcsok vagy csak Inertia prop? | semleges `lang`-kulcsok (a `ft-i18n` szabály szerint) | Architekt |
| D9 | WP CareGrid: a saját Számlázz.hu-útját kiváltjuk, vagy párhuzamosan, piszkozat-módban futtatjuk? | párhuzamos, `dry_run` mellett (csak piszkozat nálunk), az átállás Zsolt döntése | Zsolt |
| D10 | A WP CareGrid számláinak kibocsátója (melyik jogi személy és bérlő nálunk, AAM-státusz, kódok) | Zsolt és a könyvelő igazolja az átállás előtt | Zsolt |
| D11 | Hívásnapló megőrzése | 180 nap | Zsolt |
| D12 | Szolgáltatásfiók vagy személyes fiók a grantban | dedikált szolgáltatásfiók, Vezető szerep | Zsolt |
| D13 | A számla-dátum: szerver adja vagy a kliens is küldhet? | szerver adja (kapuk megőrzése) | Zsolt, Invoicing |
| D14 | A WooCommerce-bővítmény tára és felelőse | külön tár, a tulajdonos kijelöli | Zsolt |
| D15 | Napi kiállítási plafon | 200/nap grantonként, felülírható | Zsolt |
| D16 | Token-előtag | `vdl_` | Zsolt |
| D17 | A számlasor-modell bővítése (sor-nettó összeg vagy több tizedes) | az Invoicing agent és az Architekt a kerekítési eltérés mérése után dönt | Architekt |
| D18 | A belső útmutató helye és formája | `docs/modules/Invoicing/private-api-integration.md` + vékony `ft-private-invoicing-api` skill (18.1) | Zsolt, Architekt |
| D19 | `sandbox`/`live` mód a grantban, és a sandbox kiállítás feltétele | `sandbox` az alap; `live` külön admin-megerősítéssel; a sandbox grant csak olyan bérlőre adható, amelynek a providere tesztfiókkal fut (az adapterek tesztmód-jelzése ellenőrizendő, szerződés-igény lehet) | Zsolt, Architekt |
| D20 | A DoD kiegészítése („az API-t módosító PR frissíti az útmutatót”) | új P-pont a `docs/definition-of-done.md`-ben (jóváhagyáshoz kötött, DoD 5. pont) | Zsolt |

## 17. Ellenőrizendő (nem igazolt)

- A WooCommerce REST API és webhook pontos, aktuális mezői és fejléc-nevei (rendelés-objektum, `line_items`, `tax_lines`, aláírás-fejléc, kézbesítés-azonosító); a „sor-nettó a kedvezmény után” és az adó-struktúra.
- A WooCommerce adószám-mező bővítményfüggő neve.
- A keretrendszer alapértelmezett `cors` konfigja (a `vendor/` ebben a worktree-ben nincs telepítve).
- Hogy az `ft:i18n:check` mit vár a szándékosan fordítókulcs nélküli API-üzenetektől.
- A Wayfinder kizárási lehetőségei a privát vezérlőkre (a `vite.config.ts` konfigurációja).
- A Fortify `password.confirm` használhatósága az admin útvonalakon.
- A Billingo aznapi dátumkapuja pontosan melyik `InvalidInvoice` okkal zár (a `issuing_unavailable` leképezéshez).
- A WP CareGrid: a kibocsátó jogi személye és az AAM-kezelés kódjai, a Stripe számla bruttó/nettó értelmezése, az `InvoiceIssuanceWorkflow` Számlázz-specifikus előfeltételei; a WP CareGrid más számlaszándék-célja (`purpose`) a `subscription_invoice` mellett.
- Adatvédelem: a számviteli megőrzés és az érintetti jogok kapcsolata, a hívásnapló IP-címeinek jogalapja.
- Nincs lefuttatva semmi a megvalósításból: ez a dokumentum csak a tár fájljainak és a WP CareGrid tár olvasott fájljainak elemzése.

## 18. Belső integrációs útmutató

Az API elkészülte után kötelező szállítandó egy **belső, ügynök-olvasható útmutató**, amelyből más AI-ügynökök és fejlesztők önállóan, kérdezés nélkül tudnak a rejtett API-hoz csatlakozni (WP CareGrid, WooCommerce-összekötés, jövőbeli saját szolgáltatások). Most **nem készül el** (az API még nem létezik); ez a pont rögzíti, mit, hol, milyen tartalommal és milyen ellenőrzéssel kell szállítani. Az útmutató az S7 szelet terméke, és a „kész, ha” feltétel része (15. és 18.5 pont).

### 18.1 Hely és forma (választás indoklással)

A tár konvenciói: a modul hosszú leírásai a `docs/modules/<Modul>/` alatt vannak (`docs/module-docs.md`); a projekt-skillek forrása a `.ai/skills/<név>/SKILL.md`, a listájuk a `docs/project-skills.md`-ben van, a gyökér `AGENTS.md`-hez nem nyúlunk (30 052 / 32 768 bájt, a Codex 32 KiB-os korlátja miatt); `docs/internal/` mappa a tárban nincs.

| Változat | Előny | Hátrány |
|---|---|---|
| `docs/internal/private-invoicing-api-integration.md` (új mappa) | a „belső” jelleg a névben | új konvenció a tárban; a modul-részletek helye a `docs/modules/Invoicing/` |
| csak skill | az ügynök betölti a témához | a skill rövid, kötött szerkezetű; hosszú referencia (példák, hibakódok) oda nem illik, és a skill-leírások minden munkamenet kontextusába bekerülnek |
| **útmutató a `docs/modules/Invoicing/` alatt + vékony skill (javasolt)** | a modul-dokumentáció konvenciójának megfelel; a hosszú referencia nem terheli az `AGENTS.md`-láncot (nem töltődik automatikusan); a skill megoldja a felfedezést | két fájl, ezért a skill nem ismételheti meg a tartalmat (drift) |

**Javaslat (D18):**

- Az útmutató: `docs/modules/Invoicing/private-api-integration.md`. A modul `AGENTS.md` „Részletek és napló” szakaszába egyetlen hivatkozás kerül (a modulfájl 3 KiB alatt marad); az `AGENTS.md`-lánc nem nő érdemben.
- A skill: `.ai/skills/ft-private-invoicing-api/SKILL.md` (a `docs/project-skills.md` táblázatába egy sor kerül, **csak oda**; a gyökér `AGENTS.md` és a generált Boost-blokk változatlan). A skill rövid: mikor kell (privát számlázó-API hívása vagy módosítása), a **kemény szabályok** (titokkezelés, éles számla tiltása tesztből, a rejtettség), és hivatkozás az útmutatóra; a végpont-referencia **csak az útmutatóban** van.
- A skill leírása semmilyen felhasználói felületre nem jut el: a skillek az ügynökök eszközei (a Boost a fejlesztői ügynökök mappáiba generálja), a frontend szótárba nem kerülnek.
- A mozgatás költsége kicsi: ha Zsolt a `docs/internal/` változatot kéri, az útmutató mozgatható, a skill hivatkozása egy sor.

**Rejtettség:** az útmutató és a skill **nem kerülhet** nyilvános oldalra, marketing-, ÁSZF- vagy felhasználói súgó-szövegbe, nyelvi fájlba (`lang`), sitemapba, útvonalra, és a `public/` alá sem; a rendes felhasználó semmilyen felületén nem jelenhet meg. A `docs/` mappa nincs útvonalon kiszolgálva (a webgyökér a `public/`); hogy a gyártási image tartalmazza-e a `docs/` mappát, ellenőrizendő (a `.dockerignore` nem zárja ki), de kiszolgálva nincs. A 31. számú teszt ezt rögzíti (14. pont).

### 18.2 Tartalom-vázlat (tartalomjegyzék, az átvétel feltétele)

Az útmutató **önálló**: egyetlen fájlból érthető, külső tár fájljaira nem épít (hogy egy másik tár ügynöke a tulajdonostól kapott másolatból is használni tudja). A tartalomjegyzék:

1. **Mi ez és mire való**: a hatókör, a nem-célok, a rejtettség elve, a `sandbox` és `live` mód különbsége (D19).
2. **Hozzáférés kérése**: nem önkiszolgáló; a platform admin osztja ki (felhasználó, bérlő, scope-ok, lejárat, IP-lista); ki a felelős és hogyan kérhető (a kapcsolattartó a 18.7 szerint); mit kell a kérésben megadni (kliens neve, `client_key`, futtató IP-k, szükséges scope-ok, indoklás).
3. **Token átvétele és tárolása (titokkezelés ügynöknek)**: a token az admin felületen egyszer látszik, és a **tulajdonos** helyezi el a céltár titokkezelőjében vagy környezeti változójában; **ügynök soha nem kér, nem lát és nem másol tokent** beszélgetésbe, promptba, parancssorba, repóba, naplóba, tesztkimenetbe, PR-leírásba vagy dokumentumba; a kódban csak a változó neve szerepel (`config()`-on át); ha a token mégis kiszivárgott, azonnali visszavonás és új token (18.6).
4. **Alap URL-ek környezetenként**: helyi (Docker, a helyi stack portja), staging (a terv 26. pontja szerint később, külön VPS-en), éles (a Vendolum domainen; a pontos gazdagép a megvalósításkor kerül be). Az alap URL a **gazdagépet és az útvonal-prefixet** együtt egyetlen környezeti változóban adja; a céltárban a prefix nem lehet beégetve (a WP CareGrid tár publikus, 5.2).
5. **Hitelesítés és scope-ok**: a `Authorization: Bearer` fejléc; a scope-ok táblája (`invoices:create`, `invoices:issue`, `invoices:read`) és a hozzájuk tartozó bérlői jogosultság; a `GET /self` használata az induló ellenőrzéshez (mód, scope-ok, lejárat, pénznem, `can_issue`); az egységes 404 jelentése (ha minden hívás 404: a token, a grant, az IP vagy a flag a hibás, nem az útvonal; ezt a 18.6 hibakeresési lista bontja).
6. **Végpont-referencia**: minden végponthoz metódus, útvonal, scope, fejlécek, kérés- és válasz-JSON **kitalált, nem valós adatokkal** (kitalált vevő, kitalált adószám-forma, kitalált azonosítók, `example.test` címek), minden státuszkód külön példával; a mezők táblázata (típus, kötelező-e, korlát, forrás: `StoreInvoiceRequest` szabályai).
7. **Hibamodell és kódok**: a 10.2 szerinti forma, a teljes kódlista jelentéssel, és hogy melyik hibára mit kell tenni (újrapróbálható, nem újrapróbálható, emberi beavatkozás).
8. **Idempotencia használata**: az `Idempotency-Key` és az `external_reference` képzési szabálya (WooCommerce: kliens + rendelés; Stripe: számlaazonosító + cél), mit jelent a `Idempotent-Replayed`, a 409 esetek kezelése, **bizonytalan állapotban tilos új kulccsal újraküldeni**, helyette `GET` egyeztetés.
9. **Újrapróbálás és időkorlátok**: ajánlott `timeout`/`connectTimeout`, újrapróbálás csak hálózati hibára és 5xx-re ugyanazzal a kulccsal, exponenciális visszalépés, a `Retry-After` tiszteletben tartása, a sorfeladat `tries`/`backoff` mintája (Laravel).
10. **Throttle**: a limiterek értékei és a 429 kezelése (csak érvényes tokennél), a napi kiállítási plafon.
11. **Tesztelés**: a **próbabérlő** és a hozzá tartozó `sandbox` grant; a számlakibocsátó **tesztfiókja**; kötelező szabályok: **éles számla kiállítása tesztből tilos**; teszt csak `sandbox` módú tokennel fut, a teszt indulásakor `GET /self` `mode = sandbox` ellenőrzése, különben leáll; külső hívás a saját tesztben `Http::fake()` mögött; a tesztadatok kitaláltak; hogyan kell a próbabérlőn létrejött tesztszámlákat a tulajdonosnak jelezni (a törlés nem az ügynök feladata).
12. **Példa-integrációk vázlata**: (a) WooCommerce: a bővítmény folyamata, a rendelés → bemenet leképezés (6.3), a beállítások, hibakezelés a rendelés oldalán; (b) Laravel / WP CareGrid: `InvoiceSubmissionProvider` megvalósítás, `Http` kliens, sorfeladat, eredmény-leképezés (5.2). Mindkettő rövid, **kitalált értékekkel**, a végleges kód nem része.
13. **Biztonsági ellenőrzőlista az integrálónak**: a token csak szerveroldalon; nem böngészőből; TLS ellenőrzés be; átirányítás követése ki; a token és a törzs nem kerül naplóba (a vevői személyes adat sem); a hibaüzenet nem kerül a végfelhasználónak; a céltár nyilvános-e (akkor nincs benne az útmutató, token, alap URL); függőségek és titokellenőrzés (secret scanning); IP-lista beállítva; lejárat és rotáció naptárba véve.
14. **Hibakeresési útmutató**: „minden hívás 404” döntési fa (flag, token formája, lejárat, visszavonás, IP, grant, tagság, jogosultság, útvonal-prefix); 403 `insufficient_scope`; 409 típusok; 422 mezőhibák; `issuing_unavailable`; `uncertain` állapot; 429; hogyan kell a `request_id`-t kérni a tulajdonostól a hívásnapló megnézéséhez (az admin felületen).
15. **Verziózás és változásnapló**: az útmutató és az API verziója (`v1`), kompatibilitási szabályok (mezőt hozzáadni szabad, törölni nem; új hibakód csak bővítés), elavulási folyamat, és a változásnapló (dátum, verzió, mi változott, kit érint).
16. **Kapcsolattartó és felelős**: az API felelőse (Invoicing ügynök, Architekt a szerződéseknél), a tulajdonos (Zsolt) elérhetősége a hozzáférés-kéréshez és a vészhelyzethez (a `contact@zsoltacsai.com` a repóban dokumentált szolgáltatói kapcsolat; az integrálóknak szánt csatorna a megvalósításkor rögzítendő).

A végpontok, a scope-ok és a hibakódok az útmutatóban **gépi blokkban** (rögzített formátumú, a 18.4 teszt által olvasott kódblokk) is szerepelnek, a fenti szöveges referencia mellett.

### 18.3 Titokkezelés az útmutatóban

- Az útmutatóban, a skillben és a mellékelt példákban **semmilyen valós token, kulcs, gazdagép-titok vagy személyes adat** nem szerepel; a token-forma illusztrációja nyilvánvalóan hamis (`vdl_EXAMPLE000000.…`), és a CI titokellenőrzése (31. teszt) azt a mintát elutasítja, amely valódi token alakú és nem a jelölt példa.
- Az útmutató kimondja az ügynökre vonatkozó szabályt: a `.env`, a titokfájlok és a tokenek tartalmát nem olvassa ki, nem írja ki (összhangban az `ft-security` „Az ügynök szabályai” szakaszával); ha a feladathoz token kell, a tulajdonost kéri meg, hogy a futtatási környezetben állítsa be.

### 18.4 Karbantartás és automatikus ellenőrzés

- **Folyamat:** az API-t (útvonal, mező, hibakód, scope, limiter, viselkedés) módosító minden PR frissíti az útmutatót, annak verzióját és a változásnaplót. Javaslat (D20): új pont a `docs/definition-of-done.md` 1. szakaszába („Ha a privát számlázó-API viselkedése változik, az útmutató és a változásnapló frissül, az egyezés-teszt zöld”); a DoD módosítása Zsolt jóváhagyását kéri (DoD 5. pont), ezért itt csak javaslat. Addig a modul `details.md` „Nyitott feladatok” sora és a skill szabálya tartja.
- **Egyezés-teszt (kicsi, ≈ fél–egy nap): `PrivateApiGuideTest`.** Az útmutató gépi blokkja soronként `METHOD /útvonal scope` alakú végpont-listát és a hibakódok listáját tartalmazza. A teszt (1) beolvassa a blokkot, (2) a regisztrált útvonalakból (`Route::getRoutes()`, a privát prefix alatt, a fallback nélkül) összeállítja a `METHOD útvonal scope` halmazt (a scope az útvonal middleware-paraméteréből), (3) összeveti a kettőt mindkét irányban (hiányzó vagy felesleges végpont bukik), (4) ugyanígy veti össze a dokumentált hibakódokat a kód hibakód-felsorolásával (`enum`), (5) ellenőrzi, hogy a dokumentált verzió egyezik a konfigurált API-verzióval. Új végpont dokumentálás nélkül így nem megy át a CI-n.
- **Higiénia-teszt: `PrivateApiGuideHygieneTest`.** A fájlok léteznek a kijelölt helyen; a `lang` fájlok, az Inertia propok, a `routes/*.php` (nem privát) és a `public/` nem hivatkoznak rájuk és nem tartalmazzák; nincs rájuk útvonal és sitemap-bejegyzés; a fájlok nem tartalmaznak token-szerű értéket (a jelölt példa kivételével).
- A teszteket a `docker compose run --rm test` futtatja; az útmutató változása a `CI Gate` részeként ellenőrződik.

### 18.5 „Kész, ha” és átvételi teszt

Az API-szelet (S1), a WooCommerce-bővítmény (S3) és a WP CareGrid-kliens (S4) **kész, ha** az általános DoD mellett ezek teljesülnek:

1. Az útmutató a 18.2 tartalomjegyzék minden pontját tartalmazza, a példák kitalált adatokkal futtathatók.
2. A `PrivateApiGuideTest` és a `PrivateApiGuideHygieneTest` zöld a `CI Gate`-en.
3. A skill és a `docs/project-skills.md` sor megvan; a gyökér `AGENTS.md` változatlan (méret-ellenőrzés zöld).
4. **Átvételi teszt:** egy **másik ügynök** (friss munkamenet, nincs előzetes kontextus a tervről és a kódról), **kizárólag az útmutatót** olvasva, egy **próbabérlőn** (sandbox grant, a számlakibocsátó tesztfiókja) sikeresen létrehoz egy **tesztszámlát**: `GET /self` ellenőrzés; `POST /invoices` kitalált adatokkal; az ismétlés ugyanazt a számlát adja (`Idempotent-Replayed`); `GET` állapot-lekérdezés. Ha a próbabérlő providerén a kiállítás még nincs engedélyezve, az átvétel piszkozatra szól, és a kiállításos kör a képesség engedélyezése után külön, naplózott lépés. A token **nem** a beszélgetésen át érkezik: a tulajdonos előre beállítja a futtatási környezetben.
5. Az átvételi teszt bizonyítéka: az ügynök kimenete és a hívásnapló sorai (`request_id`-k), a megállapítás, hogy az ügynök **mit nem tudott az útmutatóból megoldani** (ezek az útmutató javítandó hiányai, a javítás után a próba megismétlendő); a titok nincs a repóban, a naplóban és a beszélgetésben.
6. Éles számla a tesztben nem készült (a grant `sandbox` módú; a `live` mód külön admin-lépés).

A folyamat és az eredmény a `docs/handoff-log.md` és a modul naplójának bejegyzésében szerepel (mi futott, mi nem).

### 18.6 Maradék kockázatok

- A publikus céltárak kódjából (WP CareGrid) a végpontok alakja kiolvasható; ellensúly: az alap URL és a prefix környezeti változóból jön, a hitelesítés nélküli hívó 404-et kap, a token nincs a tárban.
- Egy ügynök vagy fejlesztő mégis token-értéket másolhat naplóba vagy promptba: ellensúly a rövid lejárat, az IP-lista, a `sandbox` mód, az azonnali visszavonás és a titokellenőrzés (secret scanning) a céltárakban.
- Az útmutató elavulhat: ellensúly az egyezés-teszt és a DoD-pont; ami a tesztnek nem ellenőrizhető (leírások, példák), azt az átvételi teszt megismétlése fogja meg nagyobb változás után.

### 18.7 Kapcsolattartó

A hozzáférés kérésének és a vészhelyzeti visszavonásnak a felelőse a tulajdonos (Zsolt); a szolgáltatói kapcsolattartó e-mail a gyökér `AGENTS.md`-ben dokumentált cím. A integrálók felé szánt, rejtettséget nem sértő csatornát (pl. magánszálon átadott útmutató-másolat) a megvalósításkor kell rögzíteni; nyilvános tárba az útmutató nem másolható.

## Függelék: forrásjegyzék a WP CareGrid tárból

A tár: `https://github.com/zsoltacsai/wpcaregrid`, ág: `claude/ecstatic-wozniak-oemyuf`, fej: `b0275eac4878a178d2c4aa1797afbae425a4208d`. Elolvasott fájlok: `README.md`, `composer.json`, `routes/api.php`, `routes/web.php`, `config/http.php`, `config/queue.php`, `config/services.php`, `config/szamlazz.php`, `app/Http/Controllers/StripeWebhookController.php`, `app/Checkout/AcceptStripeWebhook.php`, `app/Checkout/StripeWebhookHandler.php`, `app/Jobs/ProcessStripeWebhookInboxJob.php`, `app/Billing/InvoiceEvents.php`, `app/Invoicing/InvoiceIntentWorkflow.php`, `app/Invoicing/InvoiceIssuanceWorkflow.php`, `app/Invoicing/NormalizedInvoiceRequest.php`, `app/Invoicing/InvoiceIntentStatus.php`, `app/Invoicing/Providers/InvoiceProvider.php`, `app/Invoicing/Providers/InvoiceSubmissionProvider.php`, `app/Invoicing/Providers/ProviderSubmissionResult.php`, `app/Invoicing/Providers/SzamlazzAgentProvider.php`, `app/Jobs/Invoicing/PrepareInvoiceIntentJob.php`, `app/Models/InvoiceIntent.php`, `app/Models/Connector.php`, `app/Http/Middleware/AuthenticateConnector.php`, `app/Providers/AppServiceProvider.php` (limiterek). A tárban semmi nem változott.
