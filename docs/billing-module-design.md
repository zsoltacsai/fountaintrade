# Billing alap – terv

Állapot: tervezet, 2026-12-06; a **B1–B5** szelet megvalósult (`modules/Billing`, `docs/modules/Billing/details.md`), a többi szelet (B6…B12) nem. A megvalósítás a 14. pont szeletei (B1…B12) szerint jön, külön PR-okban, külön ágakon. A `Contracts`, a Core, a `bootstrap/app.php` és az Invoicing szerződéseinek változtatása az Architekt hatáskörébe tartozik; a 10. pont felsorolja a szerződés-igényeket.

Az igény: a terv 5. pontja (csomagok, kuponok, Barát csomag, Stripe és PayPal), a 16. pont ütemterve (10. sor „Billing alap”, 13. sor „Billing fizetés”), a 25. pont 2.4–2.6 tételei és a 19. pont ügyfélszerzési tételei (korai árgarancia, ajánlói program) egyetlen, szeletekre bontott tervbe foglalva.

A **nyitott döntéseknél** (15. pont) a tulajdonos döntési jogát az orchestrátor gyakorolja a megbízás szerint: minden tételhez konzervatív, indokolt alapértelmezés tartozik. A megvalósítás ezekkel indulhat; a tulajdonos bármelyiket felülírhatja, a felülírás hatása a táblázat „Mikor kell végleges” oszlopában látszik. **Két javasolt döntés eltér a terv szövegétől**: nincs Laravel Cashier (D1, a terv 5. pontja), és az előfizetési kupon nem a `Discounts` modulra épül (D21, a terv 6. pontja); a terv módosítása csak külön `docs:` commitban követheti, ha a javaslatok maradnak.

Jelölések: **ellenőrzött** = a tár adott fájljában utánanéztem (a hivatkozás ott van); **ellenőrizendő** = nem volt ellenőrizhető vagy nem lett ellenőrizve, a megvalósítás előtt igazolni kell (a 16. pont gyűjti); **szerződés-igény** = az Architekt hatáskörébe tartozó változtatás; **javaslat** = az orchestrátor által adott, felülírható alapértelmezés.

## 1. Összefoglaló

| Téma | Javaslat (alapértelmezés) | Indoklás röviden |
|---|---|---|
| Mi a Billing | a **bérlő előfizetése a platformhoz**: csomag, kiegészítők, ciklus, próbaidő, kupon, fizetés, a platform saját számlái a bérlő felé | nem a bérlő saját eladásainak vagy számláinak kezelője (2. pont) |
| Modul | új `Billing` modul (`fountaintrade/module-billing`, tábla-előtag `billing_`), a Core mellett mindig bekapcsolt, nem csomaghoz kötött | az előfizetés-kezelő oldalnak akkor is működnie kell, ha a bérlő felfüggesztett (4.6, 10.4) |
| Igazság forrása | a **Billing** az előfizetés állapotának és az árnak; a **Core `Entitlements`** a jogosultságé és a korlátoké; a fizetési szolgáltató csak végrehajt és értesít | a terv 5. pontja: „a fizetési szolgáltató csak végrehajt”; a Core már megvalósítja a csomag → modul/funkció/korlát számítást (3. pont) |
| Entitlement-írás | a Billing **csak a meglévő** `Entitlements::assignPlanForTenant` / `setAddonsForTenant` hívásokat használja, `actor = system:billing`, `source = billing:subscription:<id>:<átmenet>`; a rendszergazdai felülírásokat (limit, funkció, modul) soha nem törli | a Core szerződése ehhez elég, szerződésváltozás nem kell (3., 4.2) |
| Fizetési szolgáltató | `PaymentProvider` absztrakció a Billingen belül; **Stripe az első**, **közvetlen `stripe/stripe-php`**, nem Laravel Cashier (D1); PayPal később, külön adapter | a Cashier saját táblákat és `Billable` modellt hozna az `app/` rétegbe, szemben a modul-előtagos táblákkal és a modulhatárokkal (6.1) |
| Kártyaadat | **soha nem érinti a rendszert**: Stripe Checkout (átirányítás) és a Stripe által tárolt fizetési mód; PCI hatókör: SAQ A | 11. pont |
| Webhook | aláírás- és mód-ellenőrzés a nyers törzsön, tartós beérkezési napló, idempotens feldolgozás sorfeladatban, a Stripe API-ból újraolvasott állapot | a WP CareGrid-ben bevált minta (6.2) |
| Teszt-mód | három réteg: `FakePaymentProvider` (CI, helyi), Stripe test mód és teszt-órák, `livemode` jelölés mindenhol; éles mód csak három egyidejű feltétellel (6.4) | production-first (terv 26. pont): külső rendszer tesztmódban, amíg a tesztek nem igazolják |
| Platform számla | a platform üzemeltetőjének **saját bérlője** a saját Invoicing szolgáltatóján át; első szeletben **csak piszkozat**, a kiállítás az Invoicing szolgáltatói készültségétől függ; közbülső megoldás: kézi kiállítás exportból (7. pont) | az Invoicing kiállítási képessége még nincs élesítve (3.3) |
| Első fizetős piac | **csak HU bérlő, HUF, 0% ÁFA (AAM)**; EUR/GBP/USD és külföldi adózás a könyvelői döntésig csak próba és Barát (7.3) | a terv 17. pont 2–3. nyitott pontja és a „Devizás árfolyam és NAV-adatok” Invoicing-teendő még nyitott |
| Mérés | 2.0-ban **csak olvasó** használat-kimutatás; nincs használat-alapú díjazás | a korlátok kemények (`assertWithinLimit`), a túllépési díj utólagos funkció (8. pont) |
| Admin felület | a Billing modulban él (`/admin/billing/…`), a meglévő `platform` és `platform.2fa` middleware-rel | az `app/` réteg nem bővül (10.1) |
| Első mérhető szelet | **B1**: kézi (Barát/comped) előfizetés a Billingen át, Entitlements-vezérlés, audit, admin; külső rendszer nélkül | a pilot ügyfelek fizetés nélkül, kóddal indulnak (terv 16. pont, 10. sor); 14. pont |
| Éles kapcsolás | csak staging VPS, könyvelői jóváhagyás, mentés és visszaállítási próba után (B10) | terv 26. pont: a staging az első fizető ügyfél előtt jön |

## 2. Célok, határok, nem-célok

### 2.1 Cél

A platform üzemeltetője (Fountainbridge) a bérlőktől előfizetési díjat szed a platform használatáért: a bérlő csomagot és kiegészítőket választ, próbaidővel, kuponnal vagy Barát kóddal indul, kártyával fizet, és a fizetésről szabályos számlát kap. A rendszer a bérlő aktuális állapotából számolja, mihez fér hozzá, és mikor válik csak olvashatóvá. Mindez auditálható, a bérlők elkülönítettek, és semmilyen kártyaadat nem érinti a rendszert.

### 2.2 Mi a Billing alap, és mi nem

| Terület | Ki felel | Megjegyzés |
|---|---|---|
| Csomag- és kiegészítő-**tartalom** (modulok, funkciók, korlátok) | **Core** `core_plans`, `core_addons`, `Entitlements` | változatlan; a Billing slug szerint hivatkozik rájuk (ellenőrzött: `modules/Core/database/migrations/2026_11_29_120000_create_core_entitlement_tables.php`) |
| **Ár**, ciklus, árverzió, árgarancia | **Billing** (`billing_prices`) | a Core `prices` mezője megjelenítési tartalék, amíg minden fogyasztó át nem áll (D2) |
| Előfizetés állapota, próbaidő, türelmi idő, lemondás | **Billing** | |
| Hozzáférési mód (teljes, csak olvasható) érvényesítése | **Core** (`tenant` middleware) a Billing jelzése alapján | szerződés-igény SZ1 |
| Fizetés végrehajtása, kártya, SCA, újrapróbálás | **fizetési szolgáltató** (Stripe) | mi csak megfigyeljük (webhook) és kérjük (Checkout, módosítás) |
| Kupon, Barát kód, ajánló | **Billing** (D21) | a terv 5. pontja szerint az előfizetési kupon igazsága a Billing, a 6. pont viszont a Billinget is a `Discounts` modul használójának nevezi; a `Discounts` modul még nincs meg, bérlői hatókörű és a bérlő vevőinek szól, ezért a javaslat: a Billing **saját, platform-szintű kuponmotort** kap, a két terv-pont összehangolása külön `docs:` commit |
| A platform számlája a bérlő felé | **Invoicing** (a platform bérlőjében), a Billing kérésére | 7. pont |
| A bérlő saját számlái a vevői felé | **Invoicing** | nem Billing |
| A bérlő saját eladásainak fizetése (POS kártyaterminál, webshop) | POS, Channels | nem Billing; a Stripe Terminal a 19. pont terve |
| Bérlő törlése, adatmegőrzés | Core/Admin (7a) | a Billing csak a számviteli megőrzést kéri (11.6) |
| Rendszergazdai bérlő- és csomagkezelés | Admin (`app/`) | a csomag-hozzárendelés a Billingen át megy (4.2) |

### 2.3 Nem-célok (a Billing alap nem tartalmazza)

- Nem a bérlő saját számlázása és nem a bérlő vevőinek fizetése.
- Nincs nyilvános ingyenes szint (terv döntés); a Barát csomag csak kóddal.
- Nincs használat-alapú díjazás (túllépési díj, AI-költség továbbszámlázás): 8. pont.
- Nincs PayPal, SEPA, Stripe Tax, merchant of record az első fizetős szeletekben (B12).
- Nincs automatikus pénzvisszatérítés és nincs automatikus adattörlés; mindkettő rendszergazdai, indoklással, auditálva.
- Nincs több-pénznemű és külföldi adózású **fizetés** a könyvelői döntésig (7.3).
- Nincs saját kártyatár, saját tokenizálás, kártyaadat-beviteli mező az alkalmazásban.
- Nincs mennyiségi kiegészítő (plusz telephely, kassza, GB) az első szeletekben; ehhez Core-szerződés kell (4.3).

### 2.4 Szóhasználat

- **Bérlő** = a platform ügyfele. **Előfizetés** = a bérlő és a platform szerződése. **Platform számla** (`billing_invoices`) = a platform számlája a bérlőnek; **bérlői számla** = az Invoicing számlája, amelyet a bérlő állít ki a saját vevőjének. A két fogalom a kódban, a naplóban és a felületen sem keveredhet.

## 3. Kiindulás: mi van a tárban (ellenőrzött tények)

Az alábbiakat a tár állapotán ellenőriztem: az első változat a `main` `d27d76f` fején készült, a QA-javítások során újra ellenőriztem a `main` `b03c88b` fején (a #91 privát számlázó-API első szelete és a #92 Import I1 már benne van). Az Invoicing modul (`modules/Invoicing`, `docs/modules/Invoicing/`) a `main`-en megvan, a privát API-val együtt. Forrásként a modul `AGENTS.md`-je és az általa hivatkozott `docs/modules/<Modul>/details.md` szolgál; ahol nem tudtam ellenőrizni, a 16. pont tartalmazza.

### 3.1 Core Entitlements, csomagok

- Táblák: `core_plans` (`slug`, `prices` JSON minor unit, `default_limits`, `default_modules`, `default_features`, `included_addons`, `is_public`), `core_addons` (`prices`, `modules`, `features`, `limit_bonuses`, `plan_limits`), `core_tenant_entitlements` (egy sor bérlőnként, `plan_id`, `addons`, `limit_overrides`, `feature_overrides`), `core_tenant_modules`.
- Szerződés `Contracts\Entitlements\Entitlements`: `hasModule`, `canUseFeature`, `limit`, `withinLimit`, `assertWithinLimit` (`LimitExceeded`: 403 és JSON), `assignPlanForTenant(tenant, plan, addons, actor, source)`, `setAddonsForTenant`, `set/clearLimitOverrideForTenant`, `set/clearFeatureOverrideForTenant`, `enable/disable/resetModuleForTenant`, `currentPlan`, `activeAddons`, `enabledModules`, `forget`. `PlanRepository`: `find`, `get`, `all`, `public`, `findAddon`, `allAddons`.
- A `PlanSeeder` a terv 5. pontjának csomagjait és két kiegészítőjét (Marketplace, AI) tartalmazza, az árak minor unit-ban (HUF, EUR, GBP, USD). Korlát-kulcsok: `locations`, `registers`, `users`, `products`, `storage_mb`, `marketplace_channels`, `marketplace_monthly_orders`, `ai_monthly_budget_cents`. A Barát csomag nem publikus, mindkét kiegészítővel.
- Események: `PlanChanged`, `TenantEntitlementOverridden`, `TenantModuleEntitlementChanged` (mind `actor`, `source`, `occurredAt`, `toAuditContext()`), a Core audit-naplója ezekre köt.
- **A regisztráló bérlőnek ma nincs csomagja**: a `modules/Core/AGENTS.md` által hivatkozott `docs/modules/Core/details.md` (Nyitott feladatok) szerint a regisztrációkori alapcsomag az üzleti döntés után kerül be; ugyanott: a felfüggesztett bérlő nem választható (404), a fizetési vagy tájékoztató oldal az előfizetés feladata. A Billing ezt a rést tölti be a próbaidővel (B4).
- A rendszergazdai felület (`app/Http/Controllers/Admin/TenantController::updatePlan`) ma közvetlenül az `Entitlements::assignPlanForTenant`-et hívja; a `PlanController` csak olvas. Az `app/` réteg a `platform` és `platform.2fa` middleware-t használja.
- `TenantStatus`: `active`, `trial`, `suspended`. A felfüggesztett bérlő a választóban sem látszik (404): ez **nem** a „csak olvasható” mód, ahhoz új hozzáférési mód kell (SZ1).
- Pénz: a Core `Money` egész minor unit, a **HUF kitevője 0** (`Currency.php`), azaz a forint minor egysége a forint. Ez a Stripe-kapcsolatnál konverziót igényel (6.5).

### 3.2 Feature flag, bérlői környezet, audit

- Feature flag: a definíció a `module.json` `features` kulcsában, alapból kikapcsolva, az érték a `core_feature_flags` táblában (platform, bérlő, felhasználó); funkciókapu: útvonal `feature:` middleware, sorfeladat `RequiresFeature`, ütemező `whenFeatureActive` (`.ai/skills/ft-feature-flags`).
- Bérlői környezet: `BelongsToTenant` + globális scope; kontextus nélkül `MissingTenantContext`; platform/webhook kód a `ManagesTenantContext::runAs(...)` vagy a tesztelt `withoutTenantScope()` útját használja (`.ai/skills/ft-tenancy`).
- Audit: csak hozzáfűzhető `core_audit_logs`, platformszintű esemény `tenant_id = NULL`-lal; az események `toAuditContext()`-ből naplózódnak (`docs/audit.md`). Értesítés: Core `NotificationCenter`. Hozzájárulás-napló: `core_consent_logs`.
- A scheduler konténer (`schedule:work`) a `compose.prod.yaml`-ban megvan: az időzített feladatok (próbaidő lejárat, türelmi idő) rá építhetnek.

### 3.3 Invoicing

- Tenant-hatókörű (`BelongsToTenant`); a kiállítás fail-closed: provider nélkül csak local/testing fejlesztői számozás. **A `docs/modules/Invoicing/details.md` (Nyitott feladatok) szerint egyik szolgáltatói adapter (Számlázz.hu, Billingo) issue-képessége sincs engedélyezve**, amíg a szolgáltatói tesztfiókos igazolás meg nem történik; a devizás árfolyam és a NAV-adatok még nyitottak.
- Idempotencia: a kiállításnál `operation_key` (egyedi `(tenant_id, operation_key)`), ismeretlen szolgáltatói válasz `uncertain`, ismételt küldés előtt egyeztetés (Architekt-döntés, 2026-12-01).
- A szerződések (`InvoiceDirectory`, `InvoiceData`, `InvoiceProvider*`, `NavTechnicalUser*`) olvasásra és adapter-oldalra valók; a `Contracts\PrivateApi\*` (`PrivateApiAccess` stb.) a **hozzáférés- és tokenkezelés** szerződése az admin felületnek, nem számlakérésé. **Modulból számlát kérni** ma csak belső osztályokkal lehet (`DraftInvoices`, `IssueInvoice`, `PrivateApi\PrivateApiInvoices`), ezek nem `Contracts` (ellenőrzött: `modules/Invoicing/src/Contracts`, `src/PrivateApi`). Ezért SZ5.
- PDF: privát S3, `tenants/{tenant_id}/invoices/{invoice_id}/…`.

### 3.4 A privát számlázó-API terve és a WP CareGrid

- A privát számlázó-API terve: `docs/private-invoicing-api-design.md`; **az első szelet a `main`-en van** (#91: `modules/Invoicing/src/PrivateApi`, `routes/private-api.php`, `invoicing_api_*` táblák, `invoicing.private-api` rejtett flag, admin: `/admin/integrations`; leírás: `docs/modules/Invoicing/details.md` „Privát (rejtett) számlázó-API”, belső útmutató: `docs/internal/private-invoicing-api-integration.md`). Tokenes, rejtett belépő az Invoicing felé a saját szolgáltatásoknak (WooCommerce, WP CareGrid); az idempotencia `(tenant, client_key, external_reference)` és `Idempotency-Key`, a kiállítás művelet-kulcsa a számlából származik.
- A WP CareGrid Stripe-kezelése (a terv 5.1 pontja szerint): aláírt webhook (`AcceptStripeWebhook`: aláírás, 5 perces tolerancia, mód-ellenőrzés), beérkezési napló és `ShouldBeUnique` sorfeladat (`tries = 5`, `backoff = [30, 120, 600, 1800]`), egyszeri feldolgozás (`stripe_events`, ugyanabban a tranzakcióban, mint a hatás), a számlaszándék a Stripe **számla** azonosítójára idempotens (nem az eseményére). Ezeket a tényeket **a privát API terv alapján vettem át**, a WP CareGrid tárat ehhez nem olvastam újra (az ott ellenőrzött fej: `b0275eac4878a178d2c4aa1797afbae425a4208d`, 2026-12-05).
- A privát API **nem a Billing útja**: a Billing ugyanabban az alkalmazásban fut, ezért folyamaton belüli szerződést kap (SZ5), nem HTTP-hívást és nem tokent. A kettő viszont ugyanazt az idempotencia-elvet követi (7.4); a kész `PrivateApiInvoices` logika a SZ5 megvalósításánál újrahasznosítható (az Invoicing ügynök döntése).

### 3.5 Ami nincs

- Nincs `modules/Billing`, nincs `docs/modules/Billing`, nincs `ft-billing` projekt-skill (a terv 20. pontja ígéri, `.ai/skills` alatt ma `ft-feature-flags`, `ft-handoff`, `ft-i18n`, `ft-migrations`, `ft-module-boundaries`, `ft-module-scaffold`, `ft-permissions`, `ft-security`, `ft-tenancy`, `ft-testing`).
- Nincs Stripe SDK és Cashier a `composer.json`-ban (ellenőrzött).
- Nincs hozzáférési mód a Core-ban, nincs használat-szerződés, nincs mennyiségi kiegészítő.

## 4. Csomagok, tervek és entitlement-leképezés

### 4.1 Katalógus és árjegyzék: ki mit tárol

- **Tartalom (Core)**: `core_plans` / `core_addons`: modulok, funkciók, korlátok, `included_addons`, láthatóság. Ezt a rendszergazda szerkeszti (terv 5. és 9. pont); a Billing nem másolja.
- **Árjegyzék (Billing)**: `billing_prices`: `(item_type, item_slug, currency, cycle, price_version)` → `amount_minor`, `valid_from`, `valid_until`. Az árak **fix árlisták**, nem árfolyamból számoltak; az éves ár **explicit** (nem képlet), a `.90` végződés szabályait árjegyzék-teszt őrzi (terv 5. pont: a forintár `…990`, az euró/font/dollár `.90`, a kiegészítők felára egész összeg).
- **Árverzió**: új ár soha nem módosítja a régit; új `price_version` jön `valid_from`-mal. A meglévő előfizetés a **következő ciklustól**, előzetes e-mail értesítés után vált (terv 5. pont); az előfizetésen `price_locked_until` rögzíti a **12 hónapos korai ügyfél árgaranciát** (terv 19. pont): addig a zárolt verzió él.
- **Átállás (D2)**: a B2 szelet a Core `PlanSeeder` árait **magként** veszi át az első árverzióba; ettől kezdve a terhelés és a csomagválasztó összege a Billingből jön. A Core `prices` mező megjelenítési tartalék marad; a végleges kivezetés (contract-migráció) az Architekt külön döntése, nem a Billing szeleteié.
- Végösszeg-számítás: `PriceCalculator` (csomag + kiegészítők + ciklus + deviza + kupon + árverzió) tiszta, hálózat nélküli osztály; a terv 5. pont példa-táblája (pl. Start + Marketplace + AI = 5 990 Ft / € 16.90) a tesztje.

### 4.2 Előfizetés → Entitlements (a leképezés)

Az **effektív csomag** az előfizetés állapotából és a függő változásokból adódik; a Billing minden tényleges változásnál egyetlen helyen (`SubscriptionEntitlementSync`) hívja az `Entitlements`-t, tranzakción kívül, a commit után, és idempotensen (azonos csomag és kiegészítők esetén nem ír).

| Előfizetés állapota | Effektív csomag | Kiegészítők | Hozzáférési mód |
|---|---|---|---|
| `trialing` | Üzlet (próba) | nincs (bejelölhető, de a próba alatt benne a Marketplace és AI **nincs**: javaslat) | teljes |
| `active` (fizetős) | a választott csomag | a választottak | teljes |
| `active` (`comped`: Barát vagy kuponos hozzárendelés) | a kód csomagja (Barát: a Barát csomag a két kiegészítővel) | a csomag `included_addons` | teljes |
| `past_due` (türelmi idő) | változatlan | változatlan | teljes; a kassza elad |
| `suspended` (a türelmi idő lejárt vagy a próba lejárt) | **változatlan** (az adat és a beállítás megmarad) | változatlan | **csak olvasható** (SZ1) |
| `canceled` (a ciklus vége után) | változatlan | változatlan | csak olvasható 30 napig, utána a bérlő export-állapotban marad; a törlés rendszergazdai, késleltetett (D7) |

Elv: **a csomag nem „zsugorodik” a felfüggesztéskor**, a hozzáférés módja változik. Így a visszaaktiválás azonnal visszaadja a teljes működést, és nincs adatvesztés vagy korlátot túllépő, törölt adat.

Szabályok:
- A Billing a **rendszergazdai felülírásokat** (limit, funkció, modul: `core_tenant_entitlements.limit_overrides`, `feature_overrides`, `core_tenant_modules`) soha nem írja és nem törli.
- A `source` tartalmazza az előfizetést és az átmenetet (`billing:subscription:42:payment_succeeded`), az `actor` mindig `system:billing`; emberi művelet esetén `admin:<user_id>` és kötelező indoklás. A Core `PlanChanged` eseménye ezt auditálja; külön Billing-audit is készül (10.3).
- **Drift**: az éjszakai `ReconcileEntitlements` összeveti a várt effektív csomagot az `Entitlements::currentPlan()` / `activeAddons()` értékével, az eltérést a rendszergazdai állapotoldalon jelzi. Automatikus javítás csak a `billing.enforcement` flag bekapcsolt állapotában és csak akkor, ha a legutóbbi változtató `source` nem emberi (`admin:`); emberi felülírást a Billing nem ír át.
- Az admin csomag-hozzárendelés (ma `TenantController::updatePlan`) a B1 után a **Billing szerződésén** (`SubscriptionAdministration`) megy; az Architekt a hívást cseréli, a közvetlen Core-hívás drift-jelzést ad.

### 4.3 Kiegészítők

- **Jelölőnégyzetes kiegészítők (Marketplace, AI)** már a Core `AddonSlug` értékei; a Billing ezek bejelölését `setAddonsForTenant`-tel tükrözi. Felár: a terv 5. pont szerint (+1 000 Ft / +€ 3 stb.), az árjegyzékben tételként.
- **Mennyiségi kiegészítők (plusz telephely, kassza, GB)**: a Core `AddonData::limit_bonuses` fix érték, nem mennyiség × bónusz, és a `limit_overrides` bérlőnként kulcsonként egyetlen szám, amelyet a rendszergazda is ír. Ezért **az első szeletekben nem értékesítjük**; szerződés-igény SZ3 (mennyiségi kiegészítő a Core-ban: `setAddonQuantities`), a Billing B12-ben veszi át.
- Barát csomag: mindkét kiegészítő benne; nincs ár, nincs Stripe-objektum.

### 4.4 Barát csomag és kuponos csomag-hozzárendelés

- A Barát kód egy **`plan_grant` típusú kupon**: beváltáskor a Billing `billing_mode = comped` előfizetést hoz létre a kód csomagjával (Barát) és opcionális lejárattal (`comped_until`); fizetési szolgáltató-objektum nem keletkezik, számla nem készül (terv 5. pont, „0 Ft”).
- A **„Barát regisztráció engedélyezve”** kapcsoló platform-beállítás (`billing_platform_settings`, nem feature flag: üzemeltetési kapcsoló, nem kiadási): kikapcsolva az új beváltás és a speciális URL nem működik (404), a meglévő Barát bérlő megtartja a csomagot (terv 5. és 9. pont).
- Lejáratkor a bérlő `past_due` helyett **`expired`** → `suspended` útra lép (a comped nem fizetési hiba): értesítés a lejárat előtt 30, 7 és 1 nappal; fizetős csomagra váltással folytatható.
- Az admin nézet külön szűrője: Barát bérlők száma, erőforrás- és AI-használat (a 8. pont használat-olvasójával).

### 4.5 Regisztrációkori csomag

- A `TenantCreated` eseményre (megengedett, `Events` névtér) a Billing 14 napos Üzlet próbát indít (B4, `billing.trial` flag mögött); a flag kikapcsolt állapotában a mai működés marad (nincs csomag), amíg az admin nem rendel hozzá.
- A Start csomag nem „alapértelmezett”: nincs nyilvános ingyenes szint.

### 4.6 Csomagváltás és korlát-túllépés

- Felfelé: azonnal, időarányos elszámolással; lefelé: a ciklus végén (terv 5. pont). A lefelé váltás **előnézete** felsorolja, mit kell lezárni (pl. 3 telephely → Start): ehhez a Billingnek a használatra van szüksége (8. pont, SZ2). Az előnézet nélkül a lefelé váltás B8-ban nem engedélyezett.
- Adat nem törlődik; a korlát fölötti rész csak olvasható. A modulok `assertWithinLimit`-et hívnak létrehozáskor (ez már megvan); a „fölösleg csak olvasható” viselkedés a modulok dolga, a Billing csak a váltást és az előnézetet adja.

## 5. Előfizetés-életciklus

### 5.1 Állapotok

Egy előfizetés-sor bérlőnként (`billing_subscriptions.tenant_id` egyedi): az újraindítás ugyanazt a sort frissíti, az előzmény a `billing_subscription_events` hozzáfűzős naplóban van. Két ortogonális mező: `status` és `billing_mode`.

- `status`: `none` (nincs sor), `trialing`, `active`, `past_due`, `suspended`, `expired` (comped vagy próba lejárt, még nem felfüggesztett), `canceled`.
- `billing_mode`: `trial`, `paid`, `comped`.
- Külön jelölők: `cancel_at_period_end`, `grace_ends_at`, `read_only_since`, `current_period_start/end`, `trial_ends_at`, `comped_until`, `price_locked_until`.

### 5.2 Átmenetek

| Honnan | Esemény / feltétel | Hová | Entitlements | Értesítés | Audit-esemény |
|---|---|---|---|---|---|
| (nincs) | `TenantCreated`, trial nincs még felhasználva | `trialing` / `trial` | Üzlet | üdvözlő, a próba vége | `TrialStarted` |
| `trialing` | 3 nappal a vége előtt (ütemező) | `trialing` | – | „a próba hamarosan lejár” | `TrialEnding` |
| `trialing` | sikeres fizetés (Checkout) | `active` / `paid` | a választott | nyugta | `SubscriptionActivated` |
| `trialing` | lejár, nincs fizetés | `expired` → azonnal `suspended` | változatlan | „csak olvasható; válassz csomagot” | `TrialExpired` |
| `active` (paid) | `invoice.paid` | `active` (új periódus) | – | – | `BillingInvoicePaid` |
| `active` | `invoice.payment_failed` | `past_due`, `grace_ends_at = most + 7 nap` | – | értesítés 0., 3., 6. napon | `PaymentFailed`, `GracePeriodStarted` |
| `past_due` | sikeres fizetés | `active` | – | „rendben” | `SubscriptionReactivated` |
| `past_due` | `grace_ends_at` lejárt | `suspended` | – (hozzáférési mód: csak olvasható) | „csak olvasható” | `SubscriptionSuspended` |
| `suspended` | sikeres fizetés / új Checkout | `active` | – (teljes mód) | „visszaállt” | `SubscriptionReactivated` |
| `active` | bérlői lemondás | `active`, `cancel_at_period_end = true` | – | megerősítés, következmények | `CancellationScheduled` |
| `active`, `cancel_at_period_end` | a periódus vége | `canceled` | – (csak olvasható) | „megszűnt; export 30 napig” | `SubscriptionCanceled` |
| `canceled` / `suspended` | új Checkout a megszűnéstől számított 30 napon belül | `active` | – (teljes mód) | – | `SubscriptionReactivated` |
| `canceled` | új Checkout **30 napon túl** | `active` / `paid` (**ugyanaz a sor**, új periódus; a sor `status`-a, `provider_subscription_id`-ja és időpontjai felülíródnak, az előzmény az eseménynaplóban marad) | a választott csomag | üdvözlő, nyugta | `SubscriptionActivated` (a `reason`: `resubscribed`) |
| `past_due` | bérlői lemondás | `canceled` **azonnal** (a lejárt periódus miatt nincs „periódus vége”; a szolgáltatói előfizetés megszűnik, további fizetési kísérlet nincs) | – (csak olvasható, 30 nap export) | megerősítés | `SubscriptionCanceled` (`reason`: `canceled_while_past_due`) |
| `trialing` | bérlői lemondás | `trialing`, `cancel_at_period_end = true`: a próba a `trial_ends_at`-ig teljes, a végén `canceled` (nem `expired`, így a „válassz csomagot” emlékeztető nem megy ki) | a próba végéig Üzlet | megerősítés | `CancellationScheduled` |
| `active` (paid), `suspended` | admin: `SubscriptionAdministration::suspend` | `suspended` (csak olvasható, indoklással) | – | értesítés a Tulajdonosnak | `SubscriptionSuspended` (`source`: `admin:<id>`) |
| `suspended` | admin: `SubscriptionAdministration::reactivate` | `active` (a billing_mode változatlan; fizetős előfizetésnél a következő fizetési kísérlet a szolgáltatónál marad, a türelmi idő órája újraindul, ha a periódus lejárt) | – (teljes mód) | értesítés | `SubscriptionReactivated` (`source`: `admin:<id>`) |
| bármely | admin: comped hozzárendelés / meghosszabbítás | `active` / `comped` | a csomag szerint | – | `SubscriptionGranted` |
| `active` (comped) | `comped_until` közeledik (30, 7, 1 nap) | – | – | emlékeztető | `CompedExpiring` |
| `active` (comped) | `comped_until` lejárt | `expired` → `suspended` | változatlan | értesítés | `SubscriptionSuspended` |

**Az árgarancia sorsa (`price_locked_until`)**: a zárolás a **folyamatos** előfizetőnek jár (terv 19. pont: korai ügyfél árgarancia). Megszűnés után 30 napon belüli újraaktiváláskor megmarad; 30 napon túli új előfizetésnél törlődik (a bérlő az aktuális árverziót kapja), kivéve ha a tulajdonos rendszergazdai döntéssel megtartja (indoklással, auditálva). Deviza-váltásnál (5.8) a szabály ugyanez: a zárolt `price_version` megmarad, ha az új előfizetés a 30 napos ablakon belül indul, és ha az árjegyzékben van ár az új devizára az adott verzióban; ha nincs, az aktuális verzió érvényes, és a zárolás törlődik.

Minden átmenet **egy tranzakcióban**, `lockForUpdate` alatt, a `billing_subscription_events` sorával együtt történik; az esemény (a Core eseményeihez hasonlóan) a commit után megy ki. Érvénytelen átmenet kivétel és audit, nem „kijavított” állapot.

### 5.3 Próbaidő

- 14 nap, Üzlet csomag, **bankkártya nélkül** (terv döntés); a próba **helyi állapot**, a fizetési szolgáltatóban ekkor nincs előfizetés. Az átváltás Stripe Checkout `subscription` munkamenettel történik, amikor a bérlő fizetni kezd (így a próba a Stripe-tól független, és nincs „kártya nélküli Stripe-próba” kezelés).
- **Egyszeri használat**: azonos adószámmal vagy e-maillel nem indítható újra. A Billing a kulcsokat **nem nyersen** tárolja: `billing_trial_claims.identity_hash` = `HMAC-SHA256(normalizált adószám | normalizált e-mail, BILLING_IDENTITY_KEY)`; kulcs külön környezeti változó (nem az `APP_KEY`, hogy a rotáció ne érvénytelenítse), mert az adószám alacsony entrópiájú, sima hash visszafejthető. A találat nem árul el semmit a másik bérlőről („a próba már felhasznált”). Megőrzés: 24 hónap (D7, jogásszal egyeztetendő).
- A próba végén nincs automatikus csomagváltás; a bérlő választ vagy `suspended` lesz (a terv „Start-ra vagy fizetősre vált” mondata a **választással** történik, nem hallgatólagosan: ez konzervatív, mert a hallgatólagos Start-ra váltás kártya nélkül fizetési kötelezettséget sugallna).

### 5.4 Aktiválás

1. A bérlő a csomagot, kiegészítőket, ciklust és (opcionálisan) kupont választ; a szerver újraszámolja az összeget (`PriceCalculator`), a kliens összegét nem fogadja el.
2. A Billing Checkout-munkamenetet kér a szolgáltatótól (opaque `client_reference_id` = az előfizetés nyilvános azonosítója, a metaadat nem tartalmaz személyes adatot), a bérlőt átirányítja.
3. A visszatérő (success) oldal **nem ad jogosultságot**: csak a „feldolgozás alatt” állapotot mutatja, és lekérdez. A jogosultságot kizárólag az aláírt, feldolgozott webhook (és annak nyomán az Stripe-ból újraolvasott előfizetés) változtatja (11. pont).
4. A webhook-feldolgozó `active`-ra állít, az `Entitlements` szinkronizál, a platform számla (7. pont) elindul.

### 5.5 Felfüggesztés, türelmi idő, csak olvasható mód

- Türelmi idő: **7 nap** az első sikertelen fizetéstől (terv „pl. 7 nap”, D6); a kassza ez idő alatt is elad (teljes mód). A Stripe újrapróbálási ütemét (smart retries) úgy kell beállítani, hogy a 7 napon belül lezáruljon vagy a mi órát ne befolyásolja: **a türelmi idő órája a miénk** (`grace_ends_at`), a Stripe retry csak okot ad a sikerre.
- `suspended`: csak olvasható mód. Engedett: olvasás, **export**, a Billing oldalai (fizetés, számlák, lemondás), kijelentkezés, bérlőváltás, a súgó. Tiltott: minden más állapotváltoztató kérés (403 `billing_read_only`, JSON és Inertia hibaoldal a Számlázás oldalra mutató hivatkozással).
- **Offline kassza-adat**: az offline létrehozott eladásoknak szinkronizálódniuk kell, különben adat vész el. Javaslat: csak olvasható módban a POS offline szinkron-végpont **72 óráig** még fogad (D6); ennek a kivételnek a megvalósítása SZ1 része, a POS-sal egyeztetve. Új offline eladás a kliensen csak olvasható módban nem indítható.
- Feloldás: az első sikeres fizetés azonnal, kézi beavatkozás nélkül (webhook → `active` → teljes mód).

### 5.6 Lemondás és megszűnés

- Alap: lemondás a periódus végére (`cancel_at_period_end`); a bérlő a periódus végéig mindent használ. Azonnali megszüntetés csak rendszergazdai, indoklással.
- A megszűnés után: 30 nap csak olvasható + export (terv); utána a bérlő `canceled` marad. A **törlés nem a Billing dolga és nem automatikus**: a Billing `SubscriptionCanceled` eseményt ad ki, a Core/Admin késleltetett törlési folyamata (7a, GDPR) dönt; 2.0.0-ban a törlés rendszergazdai, értesítés után (D7).
- Pénzvisszatérítés: nincs automatikus; rendszergazdai, indoklással, a szolgáltatón át, amelyhez sztornó/jóváíró számla tartozik (7.6). A 14 napos elállási jog egyéni vállalkozó bérlőnél **ellenőrizendő** (jogász).

### 5.7 Csomag- és ciklusváltás

- Havi ↔ éves: következő periódus kezdetétől, kivéve ha a bérlő azonnali átváltást kér (arányosítás a szolgáltatón át).
- Árváltozás: a következő ciklustól, e-mail értesítéssel a változás előtt legalább 30 nappal (D12: a 30 nap javaslat; a terv csak „előzetes e-mail”-t ír), a korai ügyfél árgarancia (12 hónap) felülírja.
- A függő változások `billing_subscription_changes` sorokban, `effective_at`-tel; az ütemező hajtja végre, idempotensen.

### 5.8 Deviza

Az előfizetés devizája a létrehozáskor rögzül (a bérlő alapdevizája, ha szerepel az árjegyzékben, különben EUR), és nem változik; deviza-váltás csak lemondás + új előfizetés (az árgarancia megtartásának szabálya az 5.2 pont végén). Az első fizetős szeletben csak HUF (7.3).

## 6. Fizetési szolgáltató-absztrakció

### 6.1 Szerkezet

A `PaymentProvider` a Billing **belső** felülete (nem `Contracts`: más modul nem hívja). Az adapter nem tartalmaz üzleti szabályt; a Billing dönt, az adapter végrehajt.

| Művelet | Tartalom |
|---|---|
| `mode()` | `test` vagy `live`; az adapter a kulcs előtagjából ellenőrzi (6.4) |
| `ensureCustomer(billingCustomer)` | szolgáltatói ügyfél létrehozása/frissítése (név, e-mail, adószám; nem kártya) |
| `syncPrice(price)` | árjegyzék-tétel → szolgáltatói ár; az azonosító a `billing_provider_prices`-ba kerül |
| `createCheckout(subscriptionIntent)` | Checkout-munkamenet URL-je (átirányítás), `Idempotency-Key` a mi műveletünkből |
| `createPortalSession(customer)` | csak fizetési mód frissítéséhez és a szolgáltatói nyugták megtekintéséhez; csomagváltás a portálon **ki van kapcsolva** |
| `previewChange`, `applyChange`, `scheduleCancel`, `cancelNow` | változtatások arányosítással |
| `retrieveSubscription(id)` | **az állapot hiteles forrása a webhook után** |
| `verifyWebhook(rawBody, headers)` | aláírás- és mód-ellenőrzés → normalizált `ProviderEvent` vagy kivétel |
| `refund(payment, amount, reason)` | rendszergazdai |

Normalizált `ProviderEvent`: `provider`, `event_id`, `type` (belső enum: `checkout_completed`, `subscription_updated`, `invoice_paid`, `invoice_payment_failed`, `subscription_canceled`, `refund_created`, `unknown`), `livemode`, `subscription_ref`, `invoice_ref`, `occurred_at`. A PayPal aláírás-ellenőrzése más (a szolgáltató API-jának hívása), ezért az ellenőrzés az adapter dolga.

**D1: nincs Laravel Cashier.** A terv 5. pontja Cashiert említ; javaslat helyette a közvetlen `stripe/stripe-php`: (a) a Cashier saját táblákat (`subscriptions`, `subscription_items`, `customers`) és migrációkat hozna, amelyek az `app/database/migrations`-be kerülnének, a modul-előtag és a „migráció csak a saját modulban” szabály ellen; (b) a `Billable` a User/Tenant modellre kerülne, a Core modelljeibe; (c) a mi állapotgépünk (türelmi idő, csak olvasható, comped, próba helyi) amúgy sem a Cashier modelljére épülne; (d) a WP CareGrid is közvetlen `stripe/stripe-php`-t használ. Új függőség **jóváhagyást** kér (`AGENTS.md`): B7. A Cashier–Laravel 13–PHP 8.5 kompatibilitás így nem blokkol (a terv 18. pontja ezt ellenőrizendőnek jelölte, megszűnik).

### 6.2 Webhook: HMAC, idempotencia, újrapróbálás

A WP CareGrid mintája (3.4) szerint:

1. **Útvonal**: `POST /billing/webhooks/stripe`, állapotmentes (nincs `web` middleware: nincs munkamenet, süti, CSRF), egyedi throttle, 1 MB törzs-korlát, csak POST.
2. **Aláírás**: a **nyers** törzsön, a `Stripe-Signature` fejléc alapján (időbélyeg + HMAC-SHA256 a végpont titkával, állandó idejű összehasonlítás, **5 perces tolerancia**; ellenőrizendő a hivatalos dokumentációban), JSON-értelmezés előtt. Több titok fogadható egyszerre (rotáció átfedése). Hibára általános 400, nincs részlet.
3. **Mód-ellenőrzés**: az esemény `livemode` értéke egyezzen a konfigurált móddal, különben figyelmen kívül hagyás és riasztás.
4. **Tartós beérkezés**: az ellenőrzött esemény azonnal a `billing_webhook_events` táblába kerül (`UNIQUE(provider, provider_event_id)`: az ismételt kézbesítés nem hoz létre második sort), a végpont **2xx**-et ad; a feldolgozás sorfeladatban fut, ezért a Billing elérhetősége nem függ a Stripe-tól és fordítva.
5. **Feldolgozás**: `ProcessBillingWebhookEvent` (`ShouldBeUnique` az esemény azonosítóján, `tries = 5`, `backoff = [30, 120, 600, 1800, 7200]`, `failed()` a sort `failed` állapotba írja és riaszt; a WP CareGrid mintája a `[30, 120, 600, 1800]` (3.4), a mi ötödik, `7200` mp-es lépésünk **saját döntés**, a hosszabb szolgáltatói kiesésre). A Stripe nem garantálja a sorrendet, ezért a kezelő **nem a payload-ra, hanem az újraolvasott szolgáltatói állapotra** (`retrieveSubscription`) épít; a hatás és az esemény `processed` jelölése **ugyanabban a tranzakcióban** történik (a WP CareGrid `stripe_events` mintája).
6. **Ismeretlen típus**: eltárolva, `ignored`; nincs hiba.
7. **Idempotencia**: az előfizetés- és számlahatások a szolgáltatói **számla/előfizetés azonosítóra** egyediek (nem az eseményre): egy fizetés több eseményt is adhat, a számla stabil.
8. **Visszajátszás**: rendszergazdai „újrafeldolgozás” a naplóból (indoklással, auditálva); idempotens, ezért biztonságos.
9. **Megőrzés**: a payload személyes adatot (név, e-mail, cím) tartalmazhat; 30 nap után a törzs `NULL`-ra törlődik, a metaadat (típus, azonosító, állapot) marad.
10. **Egyeztetés**: éjszakai `ReconcileProviderState` összeveti a szolgáltató aktív előfizetéseit a helyiekkel, az eltérést az állapotoldalon jelzi (nem javít szó nélkül).

### 6.3 Kimenő hívások

Minden módosító kimenő hívás a mi műveletünk-azonosítónkból képzett `Idempotency-Key`-jel megy, hálózati hiba után ugyanazzal újrapróbálható; időkorlát és korlátozott újrapróbálás; a SDK-kivételből csak a hibakód és a kérés-azonosító kerül a naplóba (nincs kulcs, fejléc, kártya). Az API-verzió rögzített (`Stripe-Version` fejléc), a váltás tudatos, tesztelt lépés.

### 6.4 Pénzmozgás nélküli teszt-mód (három réteg)

1. **`FakePaymentProvider`**: memóriabeli, determinisztikus; helyi fejlesztésben és minden CI-tesztben ez fut; a webhookokat **helyben aláírt** eseményekkel szimulálja, így a teljes életciklus (próba → aktív → sikertelen fizetés → felfüggesztés → visszaaktiválás, lemondás, csomagváltás) hálózat nélkül tesztelhető. A CI Gate-et hálózati függőség nem terheli.
2. **Stripe test mód**: `sk_test_…` (vagy korlátozott `rk_test_…`) kulcs, a Stripe **teszt-órái** a próba-, megújulás- és sikertelen-fizetés időutazáshoz; kézi, nem CI (`@group stripe`, csak környezeti kulccsal fut).
3. **Éles védelem**: az éles fizetés csak ha **mindhárom** teljesül: `billing.checkout` flag a platform szinten bekapcsolt, `BILLING_MODE=live`, és a kulcs előtagja egyezik (`sk_live_`/`rk_live_`). Bármelyik hiánya esetén a Billing nem indít valódi Checkoutot, és a modul indulási ellenőrzése hibát naplóz. Minden sor `livemode` jelölést kap; teszt-sor soha nem számít bevételbe, nem hoz létre éles számlát (7.5), és az admin felület „TESZT MÓD” sávot mutat.

### 6.5 Pénzösszegek és a szolgáltató

- A Core `Money` minor unit-ja a forintnál 0 tizedes; a Stripe a forintot **kétszámjegyes** pénznemként kezeli (az összeg ×100, a végén két nulla; ellenőrizendő a hivatalos dokumentációban). Az adapter egyetlen, 100%-os tesztelt konverziós pontot tartalmaz (`ProviderMoney`), minden irányban, az összes támogatott devizára; eltérés esetén a feldolgozás megáll, nem kerekít.
- A `invoice.paid` feldolgozásánál a szolgáltatói összeget össze kell vetni a várt (árjegyzék + kupon + adó) összeggel; eltérésnél `amount_mismatch` jelölés és rendszergazdai felülvizsgálat, a platform számla nem készül magától. A szolgáltató kerekítése kuponnál és adónál eltérhet a helyi számítástól; a hamis riasztás ellen kerekítési egyezés-teszt és tűrés kell (16. pont).

### 6.6 Kuponok a szolgáltató felé

- A kuponokat és Barát kódokat **mi érvényesítjük** (egyediség, lejárat, korlátok, bérlőnként egyszer, ország, csak új ügyfél). A szolgáltató felé nem a kódot, hanem az érvényesített **kedvezmény-specifikációt** adjuk (százalék vagy fix összeg devizánként, időtartam: egyszeri, N hónap, határozatlan) létrehozott Stripe kupon-objektumként, az előfizetésre csatolva; a Stripe promóciós kódjaira nem támaszkodunk. Így az igazság forrása a Billing (terv 5. pont), nincs kettős érvényesítés, és a Stripe-kupon azonosítója a `billing_coupon_provider_refs`-ben cache.
- A **PayPal** nem tud ilyet (terv 5. pont): ott a kedvezményes árat mi számoljuk (külön árterv); ez B12, a PayPal-adapter előfeltétele.

### 6.7 Stripe által küldött számlák és nyugták

A Stripe saját számlái nem magyar áfás számlák és nem NAV-bejelentettek. A **Stripe által küldött számla-e-mailt és a hosted számlaoldalt ki kell kapcsolni**, hogy a bérlő ne kapjon két, eltérő „számlát”; a fizetési nyugta (receipt) maradhat, de a szövege nem számla (ellenőrizendő a Stripe beállításokban; jogász/könyvelő). A hiteles számla a 7. pont szerinti.

## 7. Számlázás a bérlő felé (a platform saját számlái)

### 7.1 Két dolog, két tábla

`billing_invoices` = a periódusos terhelés **kötelezettségi/főkönyvi rekordja** (összeg, adókezelés, szolgáltatói azonosító, állapot). A **jogi számla** az Invoicing számla, amelyre a rekord hivatkozik (`invoicing_invoice_id`, nem idegen kulcs: modulhatár). Egy fizetett periódus = egy `billing_invoices` sor = egy kérés az Invoicing felé.

### 7.2 Kibocsátás: lehetőségek és javaslat

| | A) Saját Invoicing, a platform bérlőjében | B) Szolgáltatói (Stripe) számla | C) Kézi, exportból |
|---|---|---|---|
| Mit jelent | az üzemeltető **saját bérlője** a FountainTrade-ben, saját Számlázz.hu/Billingo szolgáltatóval; a Billing számlakérést ad | a Stripe Invoicing/Tax állítja ki | a tulajdonos Számlázz.hu-ban kiállítja a havi exportból |
| Magyar jog, NAV | a szolgáltató intézi (Számlázz.hu/Billingo) | **nem megfelelő** magyar bérlőnek (a Stripe számla nem NAV-bejelentett) | megfelelő, kézi |
| Idempotencia, audit | a saját rendszerünkben, `operation_key` | szolgáltatónál | nincs |
| Függőség | az Invoicing issue-képesség élesítése és SZ5 | – | nincs |
| Mikor | cél | nem | **átmeneti** (B9 előtt/alatt) |

**Javaslat (D3): A**, csak piszkozatként indul, a kiállítás az Invoicing szolgáltatói készültségének igazolása után kapcsol be; addig **C** (a `billing_invoices` rekordokból havi CSV/XLSX export a tulajdonosnak). Az első fizető ügyfélnél a C elég, mert a számlák száma kicsi.

### 7.3 ÁFA, EU, devizák

Minden jogi állítás **könyvelővel egyeztetendő** (terv 17. pont 3., 18. pont utolsó tétele). A terv jelenlegi döntése: a nettó ár mellett az ÁFA-kulcs beállítható, **most 0%, AAM jelöléssel**; árváltozás a következő ciklustól.

- **Adókezelés-feloldó**: `TaxTreatmentResolver` a bérlő országa, típusa (`b2b_vat_id` / más), érvényes közösségi adószáma és a számla dátuma alapján adja a kezelést: `domestic` (kulccsal, a Core `VatRate` törzséből, `vat_treatment`-tel), `aam` (alanyi adómentes, 0%), `reverse_charge` (uniós adóalany, VIES-igazolt adószám, tárolt kérésazonosítóval és időponttal), `eu_review` (nem hazai uniós ügyfél, amíg nincs országonkénti kulcs és VIES-ellenőrzés: adó nélkül, `review` állapotban, kézi ellenőrzésre; az OSS-kezelés a könyvelői egyeztetés (D6) után külön szelet), `out_of_scope`. Az eredmény a `billing_invoices` soron **pillanatkép** (kezelés, kulcs, adószám, VIES hivatkozás), utólag nem változik.
- **Az első fizetős kör (D4, javaslat)**: **csak `HU` bérlő, HUF**. Az `billing.paid-countries` platform-beállítás alapból `["HU"]`; más ország bérlője fizetni még nem tud (próbál, Barát), a felület ezt jelzi, a szerver is kikényszeríti. Az országlistát a könyvelő jóváhagyása után bővíti a tulajdonos; a külföldi bérlők számlájához a **devizás árfolyam és NAV-adatok** Invoicing-teendő is kell (3.3).
- **Terhelt összeg és ÁFA**: ha a kulcs 0% (AAM), a nettó = bruttó. Ha a platform ÁFA-körbe kerül, a terhelendő összeg bruttó; a Stripe-nak a **saját TaxRate-eket** adjuk át (amelyeket a Core ÁFA-törzséből szinkronizálunk), automatikus Stripe Tax nélkül (D5); a Stripe Tax értékelése B12.
- **Devizák**: az árak fix árlisták (HUF, EUR, GBP, USD); a számla a terhelés devizájában készül.

### 7.4 Idempotencia és sorrend

- Kulcs: `billing:<provider>:<provider_invoice_id>:subscription_invoice` (a WP CareGrid és a privát API terv szerint a szolgáltatói **számla** azonosítóján, nem az eseményén). `billing_invoices.invoice_request_key` egyedi; az Invoicing `operation_key` ugyanebből képzett.
- A számla-kérés **sorfeladat** (`invoicing`-jellegű sor), nem a webhook-tranzakció része; sikertelen vagy `uncertain` kérésnél a Billing **nem** kér újat, hanem az Invoicing egyeztetését várja (Architekt-döntés, 2026-12-01).
- Időzítés: a számla a **fizetés megerősítésekor** (`invoice.paid`) készül; a teljesítési dátum és a fizetési mód a szolgáltatói fizetésből jön (kártya). A pontos jogi időzítés (teljesítés napja előfizetésnél) könyvelői egyeztetésre vár.

### 7.5 Teszt-mód és számla

Teszt-módú (`livemode = false`) fizetésből **soha nem készül éles számla**: a platform számla-kérés teszt módban piszkozatként a **teszt bérlőben** marad, vagy sehol (beállítás); az éles platform bérlő kiállító szolgáltatója teszt módban nem hívható.

### 7.6 Sztornó, jóváírás, visszatérítés

A visszatérítés rendszergazdai műveletként a szolgáltatón át megy, és az Invoicing sztornó/módosító folyamatát indítja (az eredeti szolgáltatón, eredeti eladói pillanatképpel, `docs/modules/Invoicing/details.md` szerint). B12 előtt nincs automatizmus.

### 7.7 Kézbesítés és hozzáférés

A számla PDF-je a platform bérlőjének privát tárában van (`tenants/{platform}/invoices/…`), a bérlő a **Billing számlalistájáról** tölti le: a Billing végpontja ellenőrzi, hogy `billing_invoices.tenant_id` a **hívó bérlő**, majd az Invoicing szerződésén át adja a PDF-et (SZ5). A számlaazonosító kitalálása nem ad hozzáférést (404 idegen bérlőre). A szolgáltató (Számlázz.hu/Billingo) saját e-mailje a bérlőnek menjen-e, vagy a Billing értesítése: a szolgáltatói beállítás és a GDPR miatt **a Billing értesítése** (javaslat), a szolgáltatói e-mail kikapcsolva.

## 8. Használat-alapú mérés

- **2.0-ban nincs használat-alapú díj**: a korlátok keményen érvényesülnek (`assertWithinLimit`), a túllépés felsőbb csomagot vagy kiegészítőt jelent, nem utólagos számlát. A terv 5. pont „rendelésenként 3 Ft” javaslata és az AI-költségkeret továbbszámlázása **nem része a Billing alapnak** (D10).
- **Mire kell mégis a használat**: (1) a bérlői számlázási oldal korlát-sávjai, (2) a lefelé váltás előnézete (4.6), (3) a Barát bérlők erőforrás-nézete (4.4), (4) a közelgő határ jelzése (terv 5. pont „előre jelzi”).
- **Szerződés-igény SZ2** (Core): `Contracts\Entitlements\UsageMeter` (egy modul egy `limitKey` szerinti aktuális értéket ad: `usage(string $limitKey): ?int`), Core-regisztrációval (címkézett kötés) és egy `UsageSnapshot` olvasóval, amelyet a Billing használhat. Így a Billing nem hív modulokat közvetlenül.
- **Számlálók** (`billing_usage_counters`, B12): havi, nem levezethető értékekhez (marketplace-rendelés, AI-költség); a modulok `Core\Events\UsageRecorded` eseménnyel jelzik, idempotensen `(tenant, kulcs, időszak, forrás-esemény)` szerint. A szolgáltatói mérőkre (Stripe Meters) átállás a túllépési díjjal együtt, B12; ellenőrizendő.
- Tárhely (`storage_mb`): a fájlkezelés (nem a Billing) méri; a Billing csak olvassa.

## 9. Adatmodell és expand/contract migrációk

A Billing modul tábla-előtagja `billing_`; minden migráció a `modules/Billing/database/migrations/` alatt, **kizárólag bővítő** (új tábla, új nullable oszlop), a `ft-migrations` skill szerint (MariaDB, utf8mb4, pénz egész szám + `char(3)` deviza). A szakaszok tábláit a B-szeletek adják hozzá (14. pont).

### 9.1 Táblák

| Tábla | Bérlői? | Fő oszlopok | Kulcsok |
|---|---|---|---|
| `billing_prices` | nem | `item_type` (`plan`/`addon`), `item_slug`, `currency`, `cycle`, `price_version`, `amount_minor`, `valid_from`, `valid_until`, `status` | egyedi `(item_type, item_slug, currency, cycle, price_version)` |
| `billing_provider_prices` | nem | `price_id`, `provider`, `livemode`, `provider_price_id` | egyedi `(price_id, provider, livemode)` |
| `billing_customers` | igen | `tenant_id`, `provider`, `livemode`, `provider_customer_id`, `card_brand`, `card_last4`, `card_exp_month/year` (csak megjelenítéshez) | egyedi `(tenant_id, provider, livemode)` |
| `billing_subscriptions` | igen | `tenant_id`, `public_id`, `status`, `billing_mode`, `plan_slug`, `currency`, `cycle`, `price_version`, `price_locked_until`, `trial_ends_at`, `current_period_start/end`, `cancel_at_period_end`, `grace_ends_at`, `read_only_since`, `comped_until`, `provider`, `provider_subscription_id`, `livemode` | egyedi `tenant_id`, egyedi `public_id`, index `(status, grace_ends_at)` |
| `billing_subscription_items` | igen | `subscription_id`, `item_type`, `item_slug`, `quantity` (alap 1), `price_id`, `provider_item_id` | |
| `billing_subscription_changes` | igen | `subscription_id`, `effective_at`, `target` (JSON: csomag, kiegészítők, ciklus), `status`, `requested_by` | index `(status, effective_at)` |
| `billing_subscription_events` | igen | hozzáfűzős: `subscription_id`, `tenant_id`, `from_status`, `to_status`, `reason`, `source` (`webhook:<id>` / `admin:<id>` / `system:<feladat>`), `occurred_at` | |
| `billing_coupons` | nem | `type` (`percent`/`fixed`/`plan_grant`), `percent_basis_points`, `amounts` (devizánként), `duration` (`once`/`months`/`forever`), `duration_months`, `applies_to` (csomagok, kiegészítők, ciklusok), `new_customers_only`, `countries`, `max_redemptions`, `expires_at`, `plan_grant_slug`, `plan_grant_months`, `issued_to`, `is_active` | |
| `billing_coupon_codes` | nem | `coupon_id`, `code_hash` (SHA-256), `code_hint` (utolsó 4 karakter), `redeemed_at`, `revoked_at` | egyedi `code_hash` |
| `billing_coupon_redemptions` | igen | `coupon_id`, `code_id`, `tenant_id`, `subscription_id`, `discount_snapshot`, `redeemed_at` | egyedi `code_id`; egyedi `(coupon_id, tenant_id)` |
| `billing_coupon_provider_refs` | nem | `coupon_hash` (a specifikáció hash-e), `provider`, `livemode`, `provider_coupon_id` | egyedi |
| `billing_invoices` | igen | `tenant_id`, `subscription_id`, `provider`, `provider_invoice_id`, `livemode`, `period_start/end`, `currency`, `net_minor`, `tax_minor`, `gross_minor` (előjeles), `tax_treatment`, `tax_rate_basis_points`, `customer_vat_id`, `vies_ref`, `status`, `paid_at`, `invoicing_invoice_id`, `invoice_request_key`, `amount_mismatch`, `review_reason` | egyedi `(provider, livemode, provider_invoice_id)`, egyedi `invoice_request_key` |
| `billing_payment_attempts` | igen | `invoice_id`, `status`, `failure_code` (csak kód), `attempted_at` | |
| `billing_webhook_events` | **nem** | `provider`, `provider_event_id`, `livemode`, `type`, `payload` (30 nap után `NULL`), `status`, `attempts`, `error_code`, `received_at`, `processed_at` | egyedi `(provider, provider_event_id)` |
| `billing_trial_claims` | nem | `identity_hash` (HMAC), `kind`, `tenant_id`, `claimed_at` | egyedi `identity_hash` |
| `billing_platform_settings` | nem | `key`, `value` (JSON), `updated_by`, `updated_at`: pl. Barát regisztráció engedélyezve, fizethető országok, mód | egyedi `key` |
| `billing_usage_counters` (B12) | igen | `tenant_id`, `key`, `period_start`, `quantity`, `source_event_id` | egyedi `(tenant_id, key, period_start, source_event_id)` |
| `billing_referral_links`, `billing_referrals` (B11) | igen | ajánlói hivatkozás és kapcsolat; a kuponrendszerre épül | |

### 9.2 Szabályok a táblákhoz

- **Bérlői táblák**: `BelongsToTenant`, minden index `(tenant_id, …)` kezdetű lehetőség szerint, kötelező bérlő-elkülönítési teszt. A webhook-, ütemező- és adminkód a bérlői táblákat **`runAs` / tesztelt `withoutTenantScope()`** útján éri el, egyetlen helyen (`PlatformBillingQueries`), nem szétszórva.
- **Nem bérlői táblák** (ár, kupon, webhook, beállítás): nincs `tenant_id`; hozzáférés csak platform-útvonalon (`platform.2fa`) vagy rendszerkódból; a kuponok a bérlőnek csak beváltáskor, egy kód-bevitelre adott egységes válaszban jelennek meg.
- **Nincs `cascadeOnDelete` a `tenants` felé** a számviteli táblákon (`billing_invoices`, `billing_payment_attempts`, `billing_subscription_events`): a bérlő végleges törlése nem törölheti a számviteli bizonylatot (Magyarországon a megőrzés jellemzően 8 év; ellenőrizendő a könyvelővel). A Core entitlement-táblái ma `cascadeOnDelete`-et használnak; a Billing táblái `restrictOnDelete`-et, és a törlés előtt a GDPR-folyamat (7a) anonimizálja a nem kötelező mezőket. Ezt az Architektnek is jelezzük (SZ6).
- Személyes adat minimalizálása: `billing_customers` csak szolgáltatói azonosítót és megjelenítési kártyaadatot (márka, utolsó 4 számjegy, lejárat) tárol; név, cím, e-mail a Core bérlői profiljából jön, a számlán pillanatképként.
- Kuponkód: a nyers kód csak a generáláskor, **egyszer** jelenik meg a rendszergazdának (és CSV-ben letölthető); tárolva csak a hash és az utolsó 4 karakter. A kód legalább 12 karakter, véletlen (`random_bytes`), a beváltás rate-limitelt és auditált (terv 5. pont).
- Pénz: egész szám + devizakód; sehol `float`/`decimal` összeg.

### 9.3 Migrációs terv

- Minden szelet **csak új táblát** hoz; nincs oszlop-átnevezés, -törlés vagy típusváltás, tehát nincs szükség contract-migrációra a B1…B11 alatt. Későbbi oszlop-hozzáadás nullable vagy alapértékes, az `ft-migrations` háromkiadásos szabálya szerint.
- A Core `core_plans.prices` / `core_addons.prices` kivezetése (D2) az Architekt-szeletben, **N+2** kiadással (contract mappa, `#[UnusedSince]`), csak miután a Website és a Core admin már a Billing árjegyzékét olvassa; nem előfeltétele a Billing szeleteknek.
- A seed: az árjegyzék első verziója a `PlanSeeder::plans()` / `addons()` árait másolja (B2), idempotensen (`firstOrCreate` a kulcsra).
- Visszalépés: az előző image-nek az új sémán futnia kell; a Billing új táblái ezt nem sértik. A kompatibilitási jobot (`compat`) a szeletek nem érintik.

## 10. Szerződések, események, jogosultságok, flagek

### 10.1 Modulszerkezet és határok

- `modules/Billing`, csomag `fountaintrade/module-billing`, `module.json`: `requires` a Core (a verzió-megkötéssel), `plans: []` (mindig elérhető, nem csomaghoz kötött), `providers` a saját szolgáltatója. Admin- és bérlői útvonalak, vezérlők, Inertia-oldalak a modulban (az `app/` réteg nem bővül); az admin útvonalak a meglévő `platform` és `platform.2fa` **alias-névvel** védettek (szöveges hivatkozás, nem `App\Http` osztály, így a phpat-szabályt nem sérti); a `PlatformAdministration` szerződést használja.
- Modulhatár: a Billing csak más modul `Contracts` és `Events` névterét használja (phpat). Az `App` réteg a Billingből csak a `Contracts`-ot és az `Events`-et érheti el.
- Ellenőrizendő: a navigációs bejegyzés és az Inertia megosztott prop (sáv a felületen) hogyan veszi fel egy modul; ha nincs bővítési pont, az SZ7.

### 10.2 A Billing által használt meglévő szerződések (változtatás nélkül)

`Entitlements` (csomag, kiegészítők írása; `currentPlan`, `activeAddons` olvasása), `PlanRepository` (tartalom és megjelenítési tartalék), `TenantContext` / `ManagesTenantContext` (`runAs`), `AuditLog`, `NotificationCenter`, `Money` / `Currency`, `VatRate` törzs (a Core `VatRateResolver`/`VatCalculator` szerződésén át), `TenantInvoiceProfileDirectory` (a bérlő számlázási adatai a platform számlához), `PlatformAdministration`, `FeatureFlags`. Figyelt események: `TenantCreated`, `PlanChanged`, `TenantEntitlementOverridden`.

### 10.3 A Billing által kiadott szerződések és események

- `Contracts\Billing\SubscriptionSummary` (olvasó): a bérlő előfizetés-összegzése (csomag, állapot, periódus vége, türelmi/csak olvasható jelzők, comped lejárat) a Core felülete, az admin bérlőlista és a Website számára. Személyes adat és szolgáltatói azonosító nincs benne.
- `Contracts\Billing\SubscriptionAdministration` (platform-művelet): `grantComped`, `extendTrial`, `suspend`, `reactivate`, `cancel`; kötelező `actor` és `reason`; az `app/` admin hívja.
- `Contracts\Billing\PublicPriceCatalog` (olvasó): a publikus csomagválasztó/árak oldal adata (a terv 2.4 tétele), a `Website` és a regisztráció használja.
- `Contracts\Billing\CouponRedemption`: kód ellenőrzése és beváltása (a regisztrációkori és a Számlázás oldali útvonal, valamint a Barát landing); egységes, rate-limitelt válasz.
- Események (`Billing\Events`, `final readonly`, `tenantId`, `occurredAt`, `toAuditContext()`, **nincs benne e-mail, név, kártya- vagy titokadat**, a commit után mennek ki): `TrialStarted`, `TrialEnding`, `TrialExpired`, `SubscriptionActivated`, `SubscriptionChanged`, `PaymentFailed`, `GracePeriodStarted`, `SubscriptionSuspended`, `SubscriptionReactivated`, `CancellationScheduled`, `SubscriptionCanceled`, `SubscriptionGranted`, `CompedExpiring`, `CouponRedeemed`, `BillingInvoiceCreated`, `BillingInvoicePaid`, `BillingInvoiceIssued`. A `RecordBillingAudit` figyelő az `AuditLog`-ba ír; a `NotifyBillingEvent` a Core `NotificationCenter`-en és levélen át értesít (hu/en, `billing::` fordítókulcsok, `ft-i18n`).
- Jogosultságok (`module.json`, `docs/permissions.md` frissítés a megvalósításnál): `billing.subscription.view` (Tulajdonos, Vezető), `billing.subscription.manage` (csak Tulajdonos: csomagválasztás, lemondás, kupon), `billing.invoices.view` (Tulajdonos, Könyvelő). A fizetési/előfizetési döntés a Tulajdonosé.
- Feature flagek (mind alapból kikapcsolva, `module.json features`, `ft-feature-flags`): `billing.subscriptions` (a bérlői oldalak), `billing.coupons` (kupon és Barát kód beváltás), `billing.trial`, `billing.enforcement` (hozzáférési mód érvényesítése és drift-javítás), `billing.checkout` (valódi fizetés a szolgáltatónál), `billing.platform-invoicing` (számlakérés az Invoicing felé). A flag a kiadás kapcsolója, a „Barát regisztráció engedélyezve” viszont üzemeltetési beállítás (9.1).

### 10.4 Szerződés-igények (Architekt; a Billing nem módosít Core-t vagy Invoicinget)

| # | Igény | Kinek | Mikorra | Megjegyzés |
|---|---|---|---|---|
| **SZ1** | **Hozzáférési mód** a bérlőn (`full` / `read_only`), amelyet a Billing állít egy Core-szerződésen át (`TenantAccess`, esemény: `TenantAccessModeChanged`), és a Core `tenant` middleware érvényesít (engedőlista: olvasás, export, Billing-oldalak, kijelentkezés, bérlőváltás); a POS offline szinkron 72 órás kivétele | Core (Architekt), POS | **B5** | a `TenantStatus::Suspended` nem megfelelő (nem választható, 404); hozzáférés-kezelés nem lehet a Billing dolga |
| **SZ2** | `UsageMeter` + `UsageSnapshot` (használat olvasása korlátkulcsonként) | Core, modulok | B8 | a lefelé váltás előnézetéhez és a számlázási oldalhoz |
| **SZ3** | mennyiségi kiegészítők az Entitlements-ben (`setAddonQuantities`, kulcsonkénti bónusz × mennyiség, a rendszergazdai felülírástól külön) | Core | B12 | |
| **SZ4** | Billing-eseményekre figyelő értesítési sablonok és az Inertia megosztott prop (próba-, türelmi idő- és csak olvasható sáv) bővítési pontja, ha nincs | Core | **B4** (az első sáv a próba-sáv; ha a bővítési pont már megvan, nincs szerződésváltozás) | ellenőrizendő, 10.1; a B4 szelet ezt várja |
| **SZ5** | Az Invoicing **`Contracts\PlatformInvoiceRequests`** (név a modul döntése): számla-piszkozat kérése idempotens kulccsal egy kijelölt bérlő nevében, kiállítás kérése, állapot lekérdezése, PDF átadása; hívás a platform bérlő kontextusában (`runAs`) | Invoicing (Architekt, Invoicing ügynök) | **B9** | a privát API terv `invoices:create` + `external_reference` + `Idempotency-Key` elve folyamaton belül, a kapuk (provider preflight, számladátum-kapu) megkerülése nélkül |
| **SZ6** | a Core `tenants` törlésének **számviteli megőrzése**: a végleges törlés előtt a Billing számviteli sorai nem törölhetők (nincs kaszkád); törlési folyamat a Billing `RetentionGuard` hívásával | Core / 7a | B9 | |
| **SZ7** | a Billing admin menüpontja és a bérlői menüpont felvétele a navigációba (`module.json navigation`), ha nincs rá mechanizmus | Core | B1 | ellenőrizendő |

A Billing a szerződések megjelenéséig **flag mögött, funkció nélkül** marad (az érintett szelet a hiányzó szerződés miatt nem indul): B1–B3 és B6 semmilyen új szerződést nem kér.

## 11. Biztonság

### 11.1 Kártyaadat és PCI hatókör

- **Kártyaadat sosem érinti az alkalmazást**: nincs kártyamező, nincs beágyazott fizetési űrlap az első szeletekben; a fizetés a Stripe Checkouton (átirányítás) történik, a fizetési mód frissítése a Stripe portálon. A PCI hatókör így a legkisebb (SAQ A; ellenőrizendő a Stripe aktuális útmutatóját és az üzemeltető jogi/könyvelői besorolását).
- Tilos: PAN, CVV, teljes lejárat és bármely hitelesítő kártyaadat a naplóban, adatbázisban, eseményben, hibaüzenetben, API-válaszban, tesztadatban. Megjelenítésre csak a márka, az utolsó 4 számjegy és a lejárat (hónap/év) tárolható.
- A Checkout `success_url` / `cancel_url` szerveroldalon, `route()`-ból épül (nincs nyílt átirányítás), a metaadatba csak átlátszatlan azonosítók kerülnek.

### 11.2 Titkok

- `STRIPE_SECRET` (javaslat: **korlátozott kulcs**, `rk_…`, csak a szükséges jogokkal; ellenőrizendő a szükséges jogok listája), `STRIPE_WEBHOOK_SECRET` (és az átfedéshez a második), `BILLING_IDENTITY_KEY` kizárólag **környezeti változóból** jönnek (a prod compose titokkezelése szerint), a tárba, adatbázisba, naplóba, auditba, eseménybe, API-válaszba, Inertia propba, hibaoldalra nem kerülnek. Az admin állapotoldal csak azt mutatja, hogy **be vannak-e állítva** és milyen módban (igen/nem), értéket vagy részletet soha.
- Rotáció: a webhook-titok két érték egyidejű elfogadásával (átfedés), a kulcsok cseréje a mentési és kiadási rend szerint; a lépéseket a megvalósításnál külön leírás rögzíti (a `docs/app-key-rotation.md` mintájára). A `BILLING_IDENTITY_KEY` cseréje a próba-azonosítókat érvényteleníti: a rotáció terve a megvalósításnál külön döntés (újra-HMAC nem lehetséges a nyers adat nélkül); javaslat: nem rotáljuk, csak kompromittálódáskor.
- A szolgáltatói SDK kivételeit a kapu elkapja; a naplóba csak a hibakód és a kérés-azonosító kerül.

### 11.3 Hitelesítés, jogosultság, bérlői elkülönítés

- Minden bérlői végpont `Gate::authorize('billing.…')`; a bérlő a `TenantContext`-ből jön, soha nem a kérésből; idegen bérlő erőforrása 404. Kötelező elkülönítési teszt (A nem látja B előfizetését, számláit, kuponbeváltásait; A nem tölti le B számlájának PDF-jét).
- Admin végpontok: `platform` + `platform.2fa`; minden **állapotot változtató** admin művelet (comped hozzárendelés, kupon létrehozás/visszavonás, újrafeldolgozás, visszatérítés, ár-aktiválás) **indoklást** kér, és auditált.
- CSRF minden állapotváltoztató bérlői/admin kérésen; a webhook végpont az egyetlen kivétel (aláírással védett, állapotmentes, 11.4).
- Rate limit: Checkout-létrehozás (bérlőnként), kuponellenőrzés (IP és bérlő szerint, a terv szerint), portál-link kérése; a kuponellenőrzés **egységes válasza** nem árulja el, hogy a kód létezett-e (lejárt, felhasznált, nem létező ugyanazt adja), az összehasonlítás állandó idejű.

### 11.4 A webhook védelme

Aláírás nyers törzsön, időkorlát (tolerancia), mód-egyezés, tartós beérkezés előtt semmi hatás, egységes hibaválasz, törzs-korlát, throttle; az IP-engedélylistára nem támaszkodunk (változik). Az esemény azonosítója és a hatás ugyanabban a tranzakcióban jelölődik; egyidejű feldolgozás ellen `ShouldBeUnique` és soronkénti zárolás.

### 11.5 Integritás és visszaélés

- A jogosultság **csak** feldolgozott, hitelesített szolgáltatói állapotból változik: a visszatérő oldal, a kliens és a kuponválasz nem ad hozzáférést.
- A szolgáltatói összeg ≠ várt összeg esetén megállás és felülvizsgálat (6.5). A próba-visszaélés ellen identitás-HMAC (5.3). Barát kód: egyszer használatos, lejáratos, visszavonható, a kapcsoló a meglévőket nem érinti.
- Pénzügyi műveletek (visszatérítés, comped hozzárendelés, ár-aktiválás) kétszemélyes jóváhagyás nélkül is naplózottak; kétszemélyes jóváhagyás **2.0.0-ban nincs** (egy platform-adminnal indul az üzemeltetés), ez tudatos maradék kockázat.
- Időzített feladatok idempotensek és zároltak (`withoutOverlapping`), hogy a kétszeres futás ne adjon két átmenetet.

### 11.6 Adatvédelem (7a. szakasz)

- Adatfeldolgozó: a Stripe a bérlők üzleti adatainak (név, e-mail, cím, adószám) feldolgozója; az **adatfeldolgozói szerződés sablonba** és az adatvédelmi tájékoztatóba fel kell venni (legal-todo; jogász). Nemzetközi adattovábbítás: ellenőrizendő.
- Megőrzés: a számviteli rekord (számla, fizetés) a jogszabályi határidőig marad (ellenőrizendő, jellemzően 8 év), a webhook-payload 30 napig, a próba-azonosító hash 24 hónapig (javaslat), a nem kötelező személyes mezők törléskor anonimizálódnak. A bérlő adatexportja (hordozhatóság) tartalmazza a saját előfizetési és számlaadatait.
- Hozzájárulás: a Billing marketing e-mailt nem küld; a tranzakciós értesítések (próba, fizetés, felfüggesztés) szerződéses alapúak és külön kategóriák.

### 11.7 Audit

Minden állapotátmenet, rendszergazdai művelet, árjegyzék-változtatás és aktiválás, kupon létrehozás/visszavonás/beváltás, sikertelen webhook és újrafeldolgozás auditált (események → `RecordBillingAudit`; `toAuditContext()` nem tartalmaz titkot, e-mailt, nevet vagy kártyaadatot). A bérlő a saját audit-megjelenítőjében az őt érintő előfizetési eseményeket látja (a Core `AuditEntryPresenter` engedélyezőlistájának bővítése SZ4 része).

## 12. Admin felület (platform) és bérlői felület

### 12.1 Platform admin (`/admin/billing/…`, `platform.2fa`, kötelező indoklás az írásoknál)

| Oldal | Tartalom |
|---|---|
| Csomagok és árak | árverziók listája és létrehozása (piszkozat → aktiválás dátummal → az értesítés előnézete), a Core csomagtartalmak olvasása; a szerkesztés nem módosít múltbeli verziót |
| Előfizetések | lista (állapot, csomag, próba vége, türelmi idő, comped lejárat; szűrők: próba hamarosan lejár, türelmi idő, felfüggesztett, Barát) |
| Előfizetés-részlet | állapot-idővonal (`billing_subscription_events`), a várt és a tényleges entitlement összevetése (drift), számlák, műveletek: comped hozzárendelés, próba meghosszabbítás, felfüggesztés/visszaaktiválás, lemondás, újrafeldolgozás |
| Kuponok és Barát kódok | létrehozás, kódok generálása (közös vagy egyedi; **a kód csak egyszer látszik**, letölthető), „kinek adtuk”, lejárat, visszavonás, beváltások listája, **„Barát regisztráció engedélyezve”** kapcsoló |
| Webhook-napló | érkezett/feldolgozott/hibás/figyelmen kívül hagyott, újrafeldolgozás |
| Platform számlák | `billing_invoices`, Invoicing-állapot, újrapróbálás (B9), export (a kézi kiállításhoz) |
| Rendszerállapot | mód (teszt/éles) és a három kapu állapota, a kulcsok megléte (igen/nem), utolsó webhook, utolsó egyeztetés és drift, a függő feladatok |
| Riport (B12) | MRR, lemorzsolódás, Barát bérlők használata; csak éles adatból |

### 12.2 Bérlői felület (`/app/billing`, `billing.subscriptions` flag, `billing.subscription.*` jogosultság)

| Oldal | Tartalom |
|---|---|
| Áttekintés | csomag, állapot, következő számlázás és összeg, a fizetési mód márkája és utolsó 4 számjegye; próba-, türelmi idő- és csak olvasható sáv a teljes alkalmazás tetején |
| Csomagválasztó | csomagok, jelölőnégyzetes kiegészítők, havi/éves, **élő végösszeg** (szerveroldali számítás), lefelé váltás előnézete (mit kell lezárni), kupon |
| Fizetés | átirányítás a Checkoutra / portálra; a visszatérő oldal „feldolgozás alatt” állapota |
| Számlák | a platform számlái (`billing.invoices.view`), PDF-letöltés bérlő-ellenőrzéssel |
| Használat | korlát-sávok (a SZ2 után); közelgő határ jelzése |
| Lemondás | következmények (csak olvasható, export, 30 nap) és megerősítés |

Nyilvános: az `/arak` és a regisztrációs csomagválasztó a `PublicPriceCatalog` szerződésből dolgozik; a Barát landing (`/hu/barat/{kód}`, `noindex`, érvénytelen kódra 404) a `CouponRedemption` szerződést hívja; ezek a Website modul útvonalai.

Minden felirat hu és en (`billing::` fordítókulcsok, `ft-i18n`), a pénz `Intl`-lel formázott, a deviza a bérlőé; hozzáférhetőség: billentyűzettel kezelhető, a sávok `role="status"`, a színen kívüli jelzés.

## 13. Tesztterv

Az elv: **ami nincs kipróbálva, arról nem állítjuk, hogy működik**. A CI Gate hálózati függőség nélkül fut; a Stripe teszt mód kézi, külön csoport.

### 13.1 Rétegek

| Réteg | Tartalom |
|---|---|
| Egység | `PriceCalculator` (terv 5. pont példái, `.90` szabály, éves ár, kupon, árverzió és árgarancia); állapotgép (táblázatvezérelt: minden érvényes és érvénytelen átmenet); `TaxTreatmentResolver`; kuponszámítás és -érvényesítés; `ProviderMoney` (HUF ×100 minden irányba, kerekítés nélkül); identitás-HMAC; türelmi idő és lejárat számítása `Carbon::setTestNow`-nal |
| Feature (HTTP) | jogosultsági mátrix (Tulajdonos/Vezető/Pénztáros/Könyvelő); bérlő-elkülönítés (előfizetés, számla, kuponbeváltás, PDF); admin: nem platform-admin és 2FA nélküli hívó elutasítva; Checkout-létrehozás (Fake); a visszatérő oldal nem ad jogosultságot; kuponbeváltás rate limit és egységes válasz; „Barát regisztráció engedélyezve” ki/be; csak olvasható mód érvényesítése |
| Webhook | érvényes aláírás; módosított törzs; régi időbélyeg; rossz `livemode`; azonos esemény kétszer (egy hatás); fordított sorrend; ismeretlen típus; párhuzamos feldolgozás (egy hatás); hibás feldolgozás → újrapróbálás → siker; végpont 2xx tartósítás után; titok nem kerül a válaszba/naplóba |
| Szerződés | az `Entitlements` hívások (`actor`, `source`, idempotencia; rendszergazdai felülírás érintetlen); a kiadott események alakja és PII-mentessége; `PublicPriceCatalog`, `SubscriptionSummary`, `SubscriptionAdministration`, `CouponRedemption` |
| Életciklus (Fake) | próba → aktív → sikertelen fizetés → türelmi idő → felfüggesztés → visszaaktiválás; lemondás periódus végére és visszavonása; felfelé váltás arányosítással; lefelé váltás ütemezve, a túllépés blokkolva; comped lejárat; kuponos és Barát indulás |
| Migráció | `MigrationPlacementTest` (csak bővítő), tábla-előtag, egyedi kulcsok, nincs bérlő-kaszkád a számviteli táblákon |
| Architektúra | phpat: a Billing csak `Contracts`/`Events`-et használ más modulból; nincs `App\Http` hivatkozás |
| Biztonság | nincs titok/kártyaadat a naplóban, auditban, eseményben, válaszban (kényszerített hibák); a kód-ellenőrzés időzítés-egyenletessége; idegen `provider_*` azonosító nem szivárog a bérlői propba |
| Egyeztetés | `ReconcileEntitlements` és `ReconcileProviderState` driftet jeleznek, emberi felülírást nem írnak át |
| Stripe test mód (kézi) | Checkout teszt-kártyával, webhook, portál, teszt-óra a próba/megújulás/sikertelen fizetés útvonalra; az eredmény a naplóba kerül, **nem** a CI-be |

A Stripe-payload fixture-ök a hivatalos dokumentáció példáiból készülnek, az API-verzió rögzítve; ha a verzió változik, a fixture frissítése külön lépés.

### 13.2 Elfogadási feltételek (a B1–B6 alapján; a B7+ a szeletek PR-jában bővül)

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | platform-admin 2FA-val, bérlő csomag nélkül | comped Barát csomagot rendel a Billingen át | `billing_subscriptions` sor `active`/`comped`, az `Entitlements::currentPlan()` Barát, audit-esemény `source`-szal | Teszt |
| 2 | A és B bérlő előfizetéssel | A felhasználó listáz/olvas | B előfizetése és számlái nem látszanak, idegen azonosító 404 | Teszt |
| 3 | nem platform-admin vagy 2FA nélküli admin | admin végpontot hív | elutasítva (404/átirányítás a 2FA-ra), nincs változás | Teszt |
| 4 | érvényes Barát kód, a kapcsoló be | a bérlő beváltja | comped előfizetés indul, a kód felhasználva, audit | Teszt |
| 5 | a kapcsoló ki | új beváltás; meglévő Barát bérlő | az új 404/elutasítva; a meglévő megtartja a csomagot | Teszt |
| 6 | lejárt/felhasznált/nem létező kód | beváltási kísérlet | azonos, egységes válasz, rate limit a határnál | Teszt |
| 7 | Start + Marketplace + AI, HUF/EUR, havi | összeg számítása | 5 990 Ft / € 16.90 (és a terv 5. pont többi példája) | Teszt |
| 8 | egy esemény két azonos aláírt kézbesítéssel | feldolgozás | egyetlen hatás, a második `ignored`/azonos eredmény | Teszt |
| 9 | módosított törzs, régi időbélyeg, rossz `livemode` | webhook beérkezés | elutasítva/figyelmen kívül, nincs hatás, nincs részlet a válaszban | Teszt |
| 10 | `past_due`, a türelmi idő lejár | az ütemező fut | `suspended`, csak olvasható mód, esemény kiadva; kétszeri futás egy átmenet | Teszt |
| 11 | `suspended` bérlő | állapotváltoztató kérés; olvasás; export | 403 `billing_read_only`; olvasás és export engedett | Teszt (B5) |
| 12 | `suspended`, sikeres fizetés | feldolgozás | `active`, teljes mód, azonnal | Teszt |
| 13 | próba felhasználva (adószám/e-mail) | új bérlő ugyanazzal | nincs új próba, az üzenet nem árul el másik bérlőt | Teszt |
| 14 | a webhook után az Stripe-ból újraolvasott állapot eltér a payloadtól | feldolgozás | az újraolvasott állapot érvényesül | Teszt (Fake) |
| 15 | bármilyen Billing-művelet | a naplók, események, válaszok átvizsgálása | nincs titok, kártyaadat, e-mail | Teszt |
| 16 | `livemode = false` fizetés | számlakérés | nem készül éles számla | Teszt (B9) |

## 14. Szeletelés (B1…B12)

A szeletek a terv 16. pontjának **10. sorát** (Billing alap: B1–B5) és **13. sorát** (Billing fizetés: B6–B11) bontják; a **B12 a 2.0.0 utáni bővítés**, nem tartozik a 10./10a. vagy a 13. sorhoz (a terv 16. pontjában a 14a. „Kiegészítő funkciók” mellett külön sort kap, amikor elindul). Egy szelet = egy ág (`module/billing/<szelet>`), egy PR, flag mögött; az Architekt-szerződésváltozások külön ágon és PR-ban előzik meg az őket igénylő szeletet.

| Szelet | Tartalom | Függés | Flag | Mérhető kimenet („kész, ha”) | Méret |
|---|---|---|---|---|---|
| **B1** Váz, kézi előfizetés, Entitlements-vezérlés | modulváz (`module.json`, provider, config, jogosultságok, `ft-billing` skill, `docs/modules/Billing`), `billing_subscriptions`, `billing_subscription_events`, állapotgép (`status`: `active`/`canceled`; a comped a `billing_mode = comped` jelölő, nem külön állapot), `SubscriptionEntitlementSync`, `SubscriptionAdministration`, `SubscriptionSummary`, események, audit, admin: bérlő comped csomag-hozzárendelése, előfizetések lista és részlet, drift-jelzés | – (Core meglévő szerződései; SZ7 ha kell) | `billing.subscriptions` | a 13.2 táblázat 1–3. sora zöld; az admin a Billingen át ad csomagot, az `Entitlements` követi, auditálva; bérlő-elkülönítési teszt zöld; **külső rendszer nélkül** | M |
| **B2** Árjegyzék és csomagválasztó-adat | `billing_prices`, seed a `PlanSeeder`-ből, `PriceCalculator`, `PublicPriceCatalog`, admin árverzió-lista és -létrehozás (aktiválás nélkül élesben), az `/arak` és regisztrációs választó adata | B1 | `billing.subscriptions` | a végösszeg helyes minden csomagnál, kiegészítővel, ciklussal, devizában (13.2 / 7. sor, a terv 2.4 tétele) | M |
| **B3** Kuponok, Barát kódok | kupon- és kódtáblák, hash-elt kódok, egyszeri megjelenítés és CSV, beváltás (`CouponRedemption`, rate limit, egységes válasz), `plan_grant` → comped előfizetés, „Barát regisztráció engedélyezve”, Barát landing szerződés, admin | B1 | `billing.coupons` | 13.2 / 4–6. sor; a kupon beváltható, a kapcsoló működik (terv 2.5): **a pilot ügyfelek kóddal, fizetés nélkül indulnak** | M |
| **B4** Próbaidő | `TenantCreated` figyelő → 14 napos Üzlet próba, `billing_trial_claims` (HMAC), ütemező (lejárati emlékeztető, lejárat), értesítések, bérlői sáv | B1; **SZ4** (megosztott prop a sávhoz); a csak olvasható érvényesítés a B5-tel él | `billing.trial` | 13.2 / 13. sor; új bérlő a próba alatt Üzlet jogosultságot kap, ugyanazzal az adószámmal nem indul újra | S–M |
| **B5** Türelmi idő és csak olvasható mód | **SZ1 (Core, előzetes ág)**, a hozzáférési mód beállítása a Billingből, türelmi idő ütemező, értesítések, felfüggesztés/visszaaktiválás admin, `billing.enforcement` | B1, SZ1 | `billing.enforcement` | 13.2 / 10–12. sor; felfüggesztett bérlő olvas és exportál, nem módosít; visszaaktiválás azonnal oldja | M |
| **B6** Fizetési absztrakció, Fake adapter, webhook-napló | `PaymentProvider`, `FakePaymentProvider`, `billing_webhook_events`, aláírás-keret, feldolgozó sorfeladat, egyeztetés-váz, admin webhook-napló és állapotoldal, a teljes életciklus Fake-kel | B1, B5 | `billing.checkout` (még Fake) | 13.2 / 8–9., 14. sor; a szimulált, aláírt események az életciklust hálózat nélkül végigviszik; duplikált és fordított sorrendű esemény biztonságos | M–L |
| **B7** Stripe adapter, test mód | `stripe/stripe-php` (**függőség-jóváhagyás**), `ProviderMoney`, ár- és ügyfélszinkron, Checkout, portál, webhook végpont, kulcs-előtag és mód-kapu, kupon-specifikáció a szolgáltatónak, `ft-billing` skill kiegészítése | B6, D1 jóváhagyás | `billing.checkout` (csak test mód) | Stripe test módban teszt-kártyával egy próbabérlő előfizet, a webhook aktiválja, az `Entitlements` követi (kézi, naplózva); a 13.2 / 14. sor | L |
| **B8** Csomag-, kiegészítő-, ciklusváltás, lemondás | felfelé azonnal arányosítva, lefelé ütemezve, előnézet, kiegészítő jelölőnégyzet, lemondás periódus végére, visszavonás, bérlői csomagválasztó és lemondás oldal | B7, **SZ2** | `billing.subscriptions`, `billing.checkout` | a váltás helyes összeggel és entitlementtel, a túllépő lefelé váltás blokkolt/előnézettel | L |
| **B9** Platform számlázás | `billing_invoices`, `TaxTreatmentResolver`, fizethető országok kapu (HU), számlakérés **piszkozatként** a platform bérlőben (**SZ5**, **SZ6**), idempotens kulcsok, `uncertain` kezelés, havi export a kézi kiállításhoz (C), bérlői számlalista és PDF | B7, SZ5, SZ6 | `billing.platform-invoicing` | minden fizetett teszt-periódus pontosan egy piszkozatot ad; az ismétlés nem duplikál; a kiállítás külön, tudatos bekapcsolás az Invoicing igazolása után | L |
| **B10** Éles kapcsolás | `billing.checkout` élesben, korlátozott kulcs, mód-kapu, **staging VPS**, mentés és visszaállítási próba, futókönyv, könyvelői jóváhagyás, az első fizető pilot ügyfél | B9, staging (terv 26. pont), D4/D5 könyvelői jóváhagyás | `billing.checkout` (éles) | az első valódi fizetés és számla; a naplóba a kipróbált és a ki nem próbált tételek külön | S (munka), hosszú átfutás |
| **B11** Árgarancia, ajánlói program, árváltoztatás | 12 hónapos árzárolás, `billing_referral_*`, kuponra épülő jutalom (1 hónap mindkét félnek, azonos adószámra nem jár), árváltozás-értesítés és ütemezés | B3, B10 | `billing.coupons` | a zárolt ár a változás után is érvényes 12 hónapig; az ajánlói jutalom egyszer jár | M |
| **B12** Bővítések | PayPal-adapter, SEPA, mennyiségi kiegészítők (SZ3), Stripe Tax értékelés, más országok/devizák (könyvelői döntés után), használati számlálók és túllépési díj, MRR-riport, visszatérítési folyamat | B10 és a megfelelő döntések | külön flagek | szeletenként külön „kész, ha” | – |

- **Az első mérhető szelet a B1**, mert (a) kicsi, (b) nem függ külső rendszertől vagy Architekt-szerződéstől, (c) a pilot ügyfelek kóddal és fizetés nélkül való indulását (terv 16. pont, 10. sor) már a B1+B3 lehetővé teszi, (d) a Billing minden későbbi része a `SubscriptionEntitlementSync`-re és az eseménykészletre épül.
- Párhuzamosítható: B2 és B3 (B1 után), a B6 a B3–B5-tel; a B5 az Architekt SZ1-ét várja, ezért a SZ1 ágat a B1 PR-jával egy időben érdemes indítani.
- A B10 előtt **kötelező**: staging VPS, mentés előtte, visszaállítási próba, a három éles kapu, a könyvelői jóváhagyás (D4, D5), az Invoicing issue-képesség igazolása vagy a C (kézi) út.
- A modul-összesítő a **`docs/module-overview.md`** (ellenőrzött: a `main`-en megvan, táblázat modulonként; a gyökér `AGENTS.md` „Modul-összesítő” szakasza csak ide mutat, ezért a gyökér `AGENTS.md` változtatására a Billing-szeletek nem számítanak). A Billing sora, a modul `AGENTS.md`, `docs/modules/Billing/details.md` és `handoff-log.md` a **B1** PR-jában jön létre; ehhez a tervhez csak a hivatkozás és az ütemterv-sor tartozik.

## 15. Nyitott döntések (javasolt alapértelmezéssel)

A tulajdonos kérése szerint az orchestrátor dönt; a javasolt alapértelmezések konzervatívak (kisebb kockázat, visszafordítható). A „Mikor kell végleges” oszlop azt mutatja, melyik szelet kezdése előtt kell a tulajdonosi megerősítés.

| # | Kérdés | Javasolt alapértelmezés | Indok | Mikor kell végleges |
|---|---|---|---|---|
| D1 | Laravel Cashier vagy közvetlen Stripe SDK | **közvetlen `stripe/stripe-php`**, Cashier nélkül; a terv 5. pontját ennek megfelelően külön `docs:` commitban módosítani | a Cashier táblái az `app/database/migrations`-be és a `Billable` a Core modellekre kerülne, a modulhatárok és az előtagos táblák ellen; a mi állapotgépünk nem Cashier-modell; a WP CareGrid is közvetlen SDK | B7 (függőség-jóváhagyás) |
| D2 | Az ár igazság forrása | **Billing árjegyzék**; a Core `prices` megjelenítési tartalék, a kivezetés Architekt-szelet | az árnak verziója, érvényessége, árgaranciája van, a Core mezőjének nincs | B2 |
| D3 | A platform számlája | **Invoicing a platform bérlőjében**, piszkozat először; közben kézi kiállítás exportból | magyar számla NAV-bejelentéssel csak szolgáltatón át; az Invoicing kiállítási képessége még nincs élesítve | B9 |
| D4 | Ki fizethet először | **csak HU bérlő, HUF**; mások próba/Barát | külföldi adózás és devizás NAV-adat nyitott (terv 17. pont 3.) | B9; bővítés B12 |
| D5 | ÁFA az előfizetésen | **0% AAM** a mai döntés szerint, a feloldó kész a kulcsos esetre; saját TaxRate-ek, Stripe Tax nélkül | a terv 5. pontja; a cégalapítás után egyeztetendő | B9–B10 (könyvelő) |
| D6 | Türelmi idő és csak olvasható | **7 nap**, a kassza a türelmi idő alatt elad; csak olvasható módban a POS offline szinkron **72 óráig** még fogad | a terv „pl. 7 nap”; adatvesztés elleni védelem | B5 |
| D7 | Próba és megszűnés | Üzlet **14 nap, kártya nélkül**, a végén **választás** (nincs hallgatólagos Start); azonosító-HMAC 24 hónapig; megszűnés után 30 nap csak olvasható; **nincs automatikus törlés** | a terv döntései; a törlés késleltetett, rendszergazdai (7a) | B4 |
| D8 | Lemondás és visszatérítés | lemondás a periódus végére; **nincs automatikus visszatérítés**, rendszergazdai indoklással | pénzügyi és jogi kockázat | B8 |
| D9 | Alapcsomag regisztrációkor | **nincs**, amíg a `billing.trial` nem él; utána a próba | nincs nyilvános ingyenes szint | B4 |
| D10 | Használat-alapú díj | **nincs a 2.0-ban**; kemény korlátok, olvasó használat-kimutatás | egyszerűség, a költségkeret mérése az AI-modulban még nincs meg | B12 |
| D11 | PayPal | **Stripe élesedése és 30 nap tapasztalat után**, külön adapter, saját kuponszámítással | a PayPal más aláírás- és kedvezménymodell (terv 5. pont) | B12 |
| D12 | Árváltozás előzetes értesítése és éves ár | árváltozás **legalább 30 nap** előzetes e-mail után, a következő ciklustól; az éves ár explicit árjegyzék-tétel (2 hónap ingyen, kerek végződéssel) | a terv „előzetes e-mail” és „2 hónap ingyen” | B2/B11 |
| D13 | Hol él az admin felület | **a Billing modulban**, `platform.2fa`-val | az `app/` réteg ne nőjön; a terv a későbbi Admin modult is ide mutatja | B1 |
| D14 | Kupon érvényesítése | **mi érvényesítjük**, a Stripe-nak kedvezmény-specifikációt adunk (nem promóciós kódot) | egyetlen igazság, a PayPal-kal azonos modell | B3/B7 |
| D15 | Staging az élesítés előtt | **kötelező** a B10 előtt (az első fizető ügyfél előtt a terv 26. pont szerint) | production-first kompenzáló intézkedés | B10 |
| D16 | Számviteli megőrzés és bérlőtörlés | a számviteli táblák **nem kaszkádolnak** a `tenants` törlésére; törlés előtt anonimizálás | a számla megőrzési kötelezettség (könyvelő) | B9 |
| D17 | Stripe számla-e-mail és hosted számlaoldal | **kikapcsolva**, a hiteles számla a miénk | két eltérő „számla” zavaró és jogilag félrevezető | B7 |
| D18 | Kártyaadat-megjelenítés | márka, utolsó 4 számjegy, lejárat **tárolva** (emlékeztetőhöz), semmi más | PCI-n belül, kényelmi érték | B7 |
| D19 | Kétszemélyes jóváhagyás pénzügyi műveletekhez | **2.0.0-ban nincs**, minden írás indoklással és auditálva | egy üzemeltetővel indulunk | B12 felülvizsgálat |
| D20 | A Billing mindig bekapcsolt-e | **igen**, nem csomaghoz kötött (`plans: []`) | az előfizetés-kezelő a felfüggesztett bérlőnek is kell | B1 |
| D21 | Előfizetési kupon: saját motor vagy a `Discounts` modul | **saját, platform-szintű kuponmotor a Billingben**; a `Discounts` a bérlő vevői felé marad | a terv 5. pontja (a Billing igazsága) és 6. pontja (a Billing a Discountst használja) ütközik; a `Discounts` modul nincs meg, bérlői hatókörű és csomagfüggő, a Billing platform-szintű és nem csomagfüggő | B3 |

## 16. Ellenőrizendő (nem igazolt)

**Szolgáltató (Stripe)**
- A `stripe/stripe-php` verziója és kompatibilitása PHP 8.5-tel és Laravel 13-mal; az API-verzió rögzítése.
- A `Stripe-Signature` sémája, az alapértelmezett tolerancia, a webhook-titok átfedéses rotációja, az újrakézbesítés ütemezése és időtartama, az események sorrendje (nem garantált).
- A forint kezelése a Stripe-ban (kétszámjegyes pénznem, az összeg utolsó két számjegye 00) és ennek egyezése a Core `Money` 0 tizedesével; a támogatott kártyatípusok, SCA, Apple/Google Pay engedélyezése a Checkoutban, SEPA aszinkron fizetések kezelése.
- Checkout `subscription` mód: kupon-objektum csatolása, adókulcsok (`tax_rates`) és arányosítás adóval, `payment_method_collection`, helyi nyelv (hu); a portál beállításai (csomagváltás kikapcsolása, csak fizetési mód).
- Korlátozott kulcs (`rk_…`) szükséges jogai; teszt-órák korlátai; a Stripe számla-e-mail és hosted számlaoldal kikapcsolhatósága előfizetés és fiók szinten.
- Stripe fiók és kereskedő-besorolás az üzemeltető jogi személyére (Fountainbridge); díjak HUF-kártyára és SEPA-ra (az árazás a díjakat fedezi-e).
- PayPal Subscriptions API kedvezmény-lehetőségei, webhook-ellenőrzés (terv 18. pont).

**Rendszer (tár)**
- Hogyan veszi fel egy modul a navigációs bejegyzést és az Inertia megosztott propot (sávok); van-e bővítési pont (SZ4, SZ7).
- A `tenant` middleware pontos viselkedése, a csak olvasható mód hookolása, a POS offline szinkron-végpont jelenlegi állapota (SZ1).
- A Core ÁFA-törzs (`VatRate`, `vat_treatment`) lefedi-e az AAM és a fordított adózás jelölését a platform számlához.
- Az Invoicing `InvoiceProviderPreflight`, számladátum-kapu és `operation_key` viselkedése folyamaton belüli híváskor a platform bérlő kontextusában; az issue-képesség élesítésének feltételei; PDF-szerződés (SZ5).
- A Core entitlement-cache (`EntitlementCache`) viselkedése többszálas írásnál és a `forget` hívások szerepe a Billing-szinkron után.
- A WP CareGrid-ből átvett tények (3.4) a privát API terv alapján szerepelnek; **a tárat ehhez nem olvastam újra** (a pontos osztálynevek és értékek a megvalósítás előtt újraellenőrizendők).
- A CI Gate hogyan kezeli a külön `@group stripe` csoportot (kihagyás hiányzó kulcsnál).
- **Stripe-oldali kupon-kerekítés és a helyi `PriceCalculator`**: a Stripe a százalékos kupon és az adó kerekítését a saját szabálya szerint végzi (forintnál a végösszeg és az utolsó két számjegy kezelése is); ha ez a mi kerekítésünktől akár 1 minor egységgel eltér, a 6.5 pont `amount_mismatch` ellenőrzése **hamis riasztást** adna minden kuponos számlán. Megvalósítás előtt kell egy kerekítési egyezés-teszt (kuponok × adókulcsok × devizák a Stripe teszt módban) és egy megengedett eltérés (tűrés) szabálya; a döntés addig nyitott: javaslat, hogy a `PriceCalculator` a Stripe által ténylegesen számlázott összeget tekintse hiteles forrásnak, és a helyi számítás csak az előnézethez és az ellenőrzéshez tűréssel szolgáljon.
- **Nyugtaadási kötelezettség kártyás fizetésnél**: a fizetés (Stripe `invoice.paid`) és a platform számla kiállítása között eltelő idő alatt (a számlakérés sorfeladat, az Invoicing kiállítása aszinkron lehet, a B9 előtt kézi) keletkezik-e a bérlő felé azonnali nyugtaadási vagy számlakiállítási kötelezettség, és mi a számla kiállításának határideje; kell-e a fizetéskor a Stripe-nyugtán túl bármilyen bizonylat (könyvelői és jogi kérdés; a 7.4 „időzítés” pont ettől függ).

**Jogi, adózási, könyvelői**
- Az előfizetési díj adózása (alanyi adómentesség, AAM jelölés a számlán, a cégalapítás utáni ÁFA), EU B2B fordított adózás VIES-sel, OSS, UK, USA (terv 17. pont 3.).
- Az előfizetésnél a teljesítés napja és a számla kiállításának határideje kártyás fizetésnél.
- Devizás számla és a NAV-árfolyam (terv 17. pont 12.).
- Számviteli megőrzési idő, és annak viszonya a GDPR törlési joghoz; a próba-azonosító hash megőrzési ideje és jogalapja.
- Elállási jog egyéni vállalkozó bérlőnél; az ÁSZF előfizetési és felmondási pontjai; Stripe mint adatfeldolgozó és nemzetközi adattovábbítás (7a, DPA-sablon).
- PCI-besorolás (SAQ A) megerősítése.

**Üzleti**
- Az árak és korlátok véglegesítése (terv 17. pont 1.), a Marketplace és AI felár fenntarthatósága (AI-költségkeret mérése), az éves árak végleges számai.
- A „Barát” csomag adózási következménye (ingyenes szolgáltatásnyújtás; a terv 5. pontja már jelzi).

## 17. Hatás, dokumentáció, kockázatok

- **Dokumentáció a megvalósításnál (B1)**: `modules/Billing/AGENTS.md` (tömör), `docs/modules/Billing/details.md` és `handoff-log.md`, a `docs/module-overview.md` sora, a `docs/permissions.md` Billing szakasza, `ft-billing` projekt-skill (a terv 20. pontja ígéri; a hivatalos Stripe-skill hivatkozásával), `docs/audit.md` művelet–esemény leképezés bővítése; a gyökér `AGENTS.md` **nem** változik (a modul-összesítő és a modul-dokumentáció viszi az állapotot).
- **Fő kockázatok és kezelésük**: (1) élő pénz tévedésből: három kapu, `livemode` jelölés, teszt mód először, staging (6.4, D15); (2) kettős igazság az árnál és a jogosultságnál: egyetlen szinkronizáló, drift-jelzés (4.2, D2); (3) hozzáférés elvesztése tévedésből: a csomag nem zsugorodik, a visszaaktiválás azonnali, a türelmi idő alatt teljes mód, offline szinkron kivétel (4.2, 5.5); (4) számviteli adat törlése: nincs kaszkád (9.2); (5) a számlázás függése az Invoicingtól: piszkozat és kézi út (7.2); (6) függőség a külső szolgáltatótól: a webhook tartós beérkezése és az egyeztetés (6.2); (7) jogi hiány külföldi adózásnál: HU/HUF a kapu (7.3).
- **Hatás más modulokra**: Core (SZ1–SZ4, SZ6, SZ7), Invoicing (SZ5), POS (offline szinkron kivétel), Website (árak, Barát landing), Admin (csomag-hozzárendelés a Billingen át). A szerződésváltozásokat a megvalósítás külön, Architekt-ágon kéri; ez a dokumentum **nem változtat szerződést**.
