# Billing modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok. A rövid, kötelező rész: [`modules/Billing/AGENTS.md`](../../../modules/Billing/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md). A teljes terv és a nyitott döntések (D1…D21, a javasolt alapértelmezések véglegesek): [`docs/billing-module-design.md`](../../billing-module-design.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

A **B1–B5** szelet (a terv 14. pontja) megvan: kézi (comped) előfizetés, árjegyzék és árszámoló, kuponok és Barát kódok, 14 napos próba, türelmi idő és csak olvasható mód. A modul alapból ki van kapcsolva (a flagek lent). A **B6** (2026-12-09) a fizetési absztrakciót, a Fake adaptert és a webhook-fogadót hozza (lásd lent): a `failPayment`/`recoverPayment` ma már a webhook-feldolgozóból hívódik, de csak a `billing.checkout` flag és a Fake szolgáltató mellett; valódi szolgáltató, Checkout és platform számla (B7+) **nincs**.

- **Előfizetés**: bérlőnként egy `billing_subscriptions` sor (`status`: `active` / `canceled`; `billing_mode`: `comped`; `plan_slug`; `comped_until`; `canceled_at`; `public_id` ULID). A hozzárendelés (`grantComped`) létrehozza vagy újraaktiválja ugyanazt a sort (lemondott előfizetés is újraindítható), a lemondás (`cancel`, csak `active`-ból) lezárja. A comped lejárat (`comped_until`) **csak adat**: a lejáratkezelés (`expired` → `suspended`) a B5-ben jön, addig nincs ütemező.
- **Előzmény**: `billing_subscription_events` hozzáfűzős (a modell frissítést és törlést tilt): esemény, előző és új állapot, csomag, `source` (`admin:<user_id>`), az admin indoklása.
- **Entitlement-leképezés** (`Subscriptions\SubscriptionEntitlementSync`): `active` → a csomag a `plan_slug`, a tárolt kiegészítők üresek (a kiegészítők a csomag `included_addons`-ából jönnek, pl. a Barát csomagnál); `canceled` → **változatlan** (a csomag nem zsugorodik, a csak olvasható mód a B5-ben, SZ1). Az `Entitlements::assignPlanForTenant` csak akkor hívódik, ha a bérlő tényleges csomagja vagy tárolt kiegészítői eltérnek; a rendszergazdai felülírások (limit, funkció, modul) érintetlenek. `actor` = `admin:<user_id>`, `source` = `billing:subscription:<id>:<átmenet>`.
- **Drift-jelzés**: a rendszergazdai lista a csomag eltérését jelzi, a részlet a csomagot és a tárolt kiegészítőket is összeveti (`EntitlementDrift`); **automatikus javítás és éjszakai `ReconcileEntitlements` nincs** (a terv szerint a `billing.enforcement` flaghez kötött, B5). Javítás: a hozzárendelés újbóli mentése.
- **Átmenetek** (`SubscriptionStateMachine`, táblázatvezérelt): `none`/`active`/`canceled` + hozzárendelés → `active`; `active` + lemondás → `canceled`; minden más (pl. lemondás előfizetés nélkül vagy lemondott előfizetésen) `InvalidSubscriptionTransition`: nincs változás, `billing.subscription.transition_rejected` audit. Minden átmenet egy tranzakcióban, `lockForUpdate` alatt; az esemény és az entitlement-írás a commit után.
- **Admin** (`/admin/billing`, `platform` + `platform.2fa` + `feature:billing.subscriptions`): a lista a Core bérlőlistáját (keresés névre/slugra) egészíti ki az előfizetéssel, így előfizetés nélküli bérlőnek is adható csomag; a részlet az előzményeket, a várt/tényleges jogosultságot, a comped hozzárendelés és a lemondás űrlapját adja (indoklás kötelező, 3–500 karakter). Nem platform-admin 403, 2FA nélküli admin a biztonsági oldalra irányít, a flag kikapcsolva 404.
- **Bérlői oldal** (`/app/billing`, `billing.subscription.view`): a saját előfizetés csak olvasható áttekintése (csomag, állapot, mód, lejárat); a bérlőazonosító a `TenantContext`-ből jön, belső azonosító vagy szolgáltatói adat nem kerül a propba.

## Döntések és a B1 értelmezése

- **A B1 a terv 14. táblázata szerinti szelet.** A megbízás említette a szolgáltató-absztrakciót és a fake providert: ezeket a terv a **B6**-ba sorolja (`PaymentProvider`, `FakePaymentProvider`, `billing_webhook_events`, webhook), ezért a konzervatívabb értelmezés szerint a B1-ben **nincsenek**. Pénzmozgás a B1-ben fizikailag sem lehetséges (nincs szolgáltató-hívás, a `billing_mode` egyetlen értéke `comped`).
- **Állapotok**: csak `active` és `canceled` (a terv B1 sora: `active`/`comped`/`canceled`); a `trialing`, `past_due`, `suspended`, `expired` a B4/B5/B6 szelettel jön új enum-esetként (a státusz string oszlop, séma-változás nem kell). A `SubscriptionAdministration` szerződésben csak a megvalósított `grantComped` és `cancel` van; a `suspend`, `reactivate`, `extendTrial` az érintett szelettel bővül (additív).
- **Jogosultságok**: csak `billing.subscription.view` (Tulajdonos, Vezető) van deklarálva, mert csak ehhez tartozik végpont. A `billing.subscription.manage` (csomagválasztás, lemondás, kupon) a B2/B8-cal, a `billing.invoices.view` a B9-cel jön, mátrix-teszttel együtt.
- **Táblák**: a `billing_subscription_items` nincs (a kiegészítők a csomag `included_addons`-ából jönnek; a jelölőnégyzetes kiegészítők a B8-ban). A terv 9.1 többi oszlopa (`currency`, `cycle`, `price_*`, `trial_ends_at`, `current_period_*`, `grace_ends_at`, `read_only_since`, `provider*`, `livemode`) a használó szelettel, nullable/alapértékes bővítő migrációval jön.
- **Admin lista = bérlőlista előfizetéssel** (nem csak az előfizetők): a bérlő első csomagja is a Billingen át adható. Az előfizetés-állapot szerinti szűrés a B5-tel jön (több állapot).
- **Admin lemondás** a B1-ben csak az állapotot rögzíti; a jogosultságot nem szűkíti (a csak olvasható mód SZ1-et vár). A felület ezt kimondja.
- **Navigáció (SZ7)**: nincs modul-oldali bővítési pont (a `module.json` `navigation` a `NavItem`-listára nem hat); a bérlői és az admin menüpont az `AppSidebar.vue`-ban, a többi modulhoz hasonlóan, feature flaghez kötve. Az Inertia megosztott prop (SZ4) a B1-nek nem kell.
- **Throttle**: új limiter nincs; a két admin írás a meglévő `throttle:api`-t használja (az értékek változatlanok).
- **Audit-kontextus**: azonosítók, csomag, korábbi állapot, aktor-azonosító és az admin indoklása; nincs e-mail, név, kártya- vagy titokadat. A bérlő saját audit-megjelenítője a `reason` mezőt nem mutatja (nincs az engedélylistán; SZ4).

## B2–B5 (2026-12-07): döntések és működés

**Szeletszámozás.** A feladat szövege eltérően számozott; a terv 14. pontja az irányadó: B2 árjegyzék, B3 kuponok, B4 próba, B5 türelmi idő és csak olvasható mód. Egy PR, szeletenként külön commit (a B4 és a B5 közös állapotgép-alapja miatt egy commitban van).

**Állapotgép** (`SubscriptionStateMachine`, táblázatvezérelt): új állapotok `trialing`, `past_due`, `suspended`; új módok `trial`, `paid`. Átmenetek: `trial_started`, `trial_expired`, `payment_failed`, `payment_succeeded`, `grace_expired`, `comped_expired`, `suspended`, `reactivated` (a `granted` és `canceled` bővült). A módhoz kötött szabályokat a `SubscriptionManager` őrzi (pl. `payment_failed` csak `paid`, `trial_expired` csak `trial`, `comped_expired` csak `comped`); `reactivated` próbán és lejárt comped időszakon `InvalidSubscriptionTransition` (ott csomag-hozzárendelés kell). **Eltérés a terv 5.2 táblájától:** nincs külön `expired` állapot, a lejárt próba és comped azonnal `suspended` (a tábla is „→ azonnal `suspended`”-et ír); a `canceled` bérlő is csak olvasható (a terv 5.6 szerint), de ez csak a `billing.enforcement` bekapcsolásakor érvényesül.

**Entitlement-leképezés.** `trialing` → Üzlet csomag (`billing.trial_plan`), kiegészítők nélkül; `active`, `past_due` → a `plan_slug`; `suspended`, `canceled` → **változatlan** (a csomag nem zsugorodik, csak a hozzáférési mód változik).

**B2 – árjegyzék.** `billing_prices` (elem, deviza, ciklus, `price_version`, `amount_minor`, állapot `draft`/`active`/`retired`; egyedi `(elem, deviza, ciklus, verzió)`). A v1 az `ft:billing:prices:seed` (deploy expand lépés, idempotens) írja a Core `PlanSeeder` havi árából, az éves ár **explicit érték** a `InitialPriceSeeder`-ben (10 havi ár, nem képlet; D12). `PriceListPolicy`: HUF havi csomagár `…990`, más deviza `…90` végű, éves ár és kiegészítő egész főegység. `PriceCalculator` / `PublicPriceCatalog` (szerződés): számolás szerveroldalon, a kliens összegét nem fogadja; deviza-tartalék EUR. Admin: árverzió-lista és **piszkozat** létrehozása (aktiválás nincs, a verziószám ütközésnél újrapróbál). Bérlői csomagválasztó `/app/billing/plans` (csak megjelenítés és árajánlat; a Checkout B7).

**B3 – kuponok.** Csak `plan_grant` típus (comped csomag N hónapra); a százalékos és fix kedvezmény a checkouttal jön (B7/B8). Minden kód egyszer használható, 16 karakteres (`ABCDEFGHJKLMNPQRSTUVWXYZ23456789`), **csak SHA-256 hash** tárolódik + az utolsó 4 karakter; a nyers kódok egyszer látszanak (session flash) és CSV-ként letölthetők. Beváltás (`CouponRedemption` szerződés): csak a Tulajdonos (`billing.subscription.manage`, `"roles": []`), egységes elutasítás minden hibára (ismeretlen, használt, visszavont, lejárt, inaktív, ország, kapcsoló ki, a bérlő már beváltott ebből a kuponból), a pontos ok csak az auditban; limiter `billing-coupons` (5/perc felhasználó+IP, 20/perc IP). A „Barát regisztráció engedélyezve” kapcsoló (`billing_platform_settings`) alapból ki; kikapcsolva a meglévő Barát bérlők megtartják a csomagot. A beváltott előfizetés `source` = `coupon:<id>`, az entitlement `actor` = `system:billing`. A fizetős előfizetés védelme beváltáskor a B6+ szelettel jön (ma nincs fizetős sor).

**B4 – próba.** `billing.trial` flag mögött a `TenantCreated` figyelő 14 napos (`billing.trial_days`) Üzlet próbát indít, ha a bérlőnek még nincs előfizetése. Egyszeri használat: `billing_trial_claims` kulcsos HMAC-SHA256 hash a normalizált adószámra és az e-mailekre (kapcsolattartó + a regisztráló fiók); a kulcs a `BILLING_IDENTITY_KEY` környezeti változó (nem az `APP_KEY`); **kulcs nélkül nincs próba** (fail closed, naplózott hiba). A találat nem árul el semmit másik bérlőről (`billing.trial.denied`, ok: `already_used`). Megőrzés 24 hónap (`ft:billing:lifecycle:run` törli a lejártat). Ütemező: `ft:billing:lifecycle:run` óránként (`billing.subscriptions` flag mögött, `withoutOverlapping`): lejárt próba/comped/türelmi idő → `suspended`, emlékeztetők (próba vége előtt 3 nappal; comped 30/7/1 nappal, mindig a legkisebb érintett küszöb; türelmi idő 3. és 6. nap) a `billing_notice_logs` egyedi kulcsával **egyszer**. Értesítés a bérlő Tulajdonosainak (`TenantOwners`, Core): az értesítés szövege a küldéskor érvényes nyelven készül (a Core szokása szerint), a Tulajdonos saját nyelvén nem. Tenant sáv: az Inertia megosztott `billing_banner` prop (`trial` / `grace` / `read_only` / `comped`), a `BillingBanner` komponens mindkét elrendezésben.

**B5 – türelmi idő és csak olvasható mód.** `failPayment` (csak `paid`): `past_due`, `grace_ends_at` = most + 7 nap (`billing.grace_days`), a bérlő végig teljes módban; `expireGrace` → `suspended`; `recoverPayment` → `active`, azonnal teljes mód. Admin: `SubscriptionAdministration::suspend` / `reactivate` (indoklás kötelező; `billing.enforcement` flag mögött 404). **SZ1 (Core, külön commit):** `Contracts\Tenancy\TenantAccess` (`mode`, `set`), `TenantAccessMode` (`full`, `read_only`), `TenantAccessModeChanged` (audit `tenant.access_mode.changed`), tábla `core_tenant_access_modes`, `TenantOwners`; a `tenant` middleware csak olvasható módban az állapotváltoztató kérést 403 `billing_read_only` (JSON) vagy visszairányítás + toast (Inertia) válasszal tiltja, **csak ha a `billing.enforcement` flag az adott bérlőre aktív**. Engedőlista: GET/HEAD/OPTIONS (olvasás, export), `billing.*`, `core.tenants.*`, `core.notifications.*`, `logout`. A Billing a módot **mindig** rögzíti az állapot szerint (`suspended`, `canceled` → `read_only`, különben `full`), így a flag későbbi bekapcsolása visszamenőleg is érvényesül; a flag a kapcsoló. **A POS offline szinkron 72 órás kivétele nem valósult meg:** ma nincs offline szinkron végpont (nincs mit kivételezni); a POS offline szinkronjával együtt kell megoldani. Nincs `ReconcileEntitlements` automatikus javítás (a drift-jelzés megvan).

**Eltérés (admin lemondás):** az admin `cancel` minden állapotban (`active`, `trialing`, `past_due`, `suspended`) **azonnali** `canceled`; a terv 5.2 táblája a `trialing` bérlői lemondására `cancel_at_period_end`-et ír, de a `cancel_at_period_end` jelölő a bérlői lemondással (B8) jön, a terv 5.6 szerinti azonnali megszüntetés rendszergazdai jog, indoklással. A `canceled` bérlő csak olvasható (a `billing.enforcement` mögött).

**Ütemező kapu:** a `ft:billing:lifecycle:run` akkor fut, ha a `billing.subscriptions`, a `billing.trial` vagy a `billing.enforcement` flag bármelyike platform szinten be van kapcsolva, így a csak a próbával indított bérlők próbája is lejár.

**Nem része (B7 valódi adapter+):** valódi fizetési szolgáltató, platform számla, csomag-/ciklusváltás, százalékos és fix kupon, ajánlói program, árgarancia.

## B6 (2026-12-09): fizetési absztrakció, Fake adapter, webhook-napló

**Szolgáltató-független.** A szolgáltató kiválasztása (Stripe, SimplePay, Barion) tulajdonosi döntés, ezért a B6 csak a belső felületet és a Fake adaptert adja; a `PaymentProvider` nem `Contracts` (más modul nem hívja), így **szerződésváltozás nincs**. A felület ma három művelet: `name()`, `mode()` (`test`/`live`), `verifyWebhook(rawBody, headers)` (normalizált `ProviderEvent` vagy `InvalidWebhook`) és `retrieveSubscription(ref)` (a szolgáltatói állapot, a hiteles forrás); a Checkout, ügyfél- és ársynk, portál stb. a B7-tel jön (additív).

**Fake adapter** (`Payments\FakePaymentProvider`, memóriabeli singleton, mindig `test` mód): `createSubscription(clientReference, plan)`, `setStatus`, `forget`, `signedWebhook(event)` a tesztekhez; a webhook aláírása `t=<unix>,v1=HMAC-SHA256(t.törzs, titok)` (`X-Billing-Signature`, `WebhookSignature`: 5 perc tolerancia, állandó idejű összehasonlítás, több titok egyszerre a rotációhoz, titok nélkül minden elutasítva). **Élesben (`APP_ENV=production`) a Fake nem érhető el** (a végpont 404): valódi szolgáltatóig fizetés nem indítható. Környezeti változók: `BILLING_PAYMENT_PROVIDER` (alapból `fake`), `BILLING_WEBHOOK_SECRETS` (vesszővel elválasztva); a gyökér `config/billing.php`-ban vannak, a `BILLING_IDENTITY_KEY`-hez hasonlóan (a modul-config is bekerül a `config:cache` gyorsítótárba, ez tehát csak projektszokás, nem technikai kötöttség; a QA javította a korábbi, téves indoklást).

**Végpont:** `POST /billing/webhooks/{provider}`, állapotmentes (nincs `web` middleware, nincs süti/CSRF), `feature:billing.checkout` (ki: 404), limiter `billing-webhooks` (600/perc IP), 1 MB törzs-korlát (413), aláírás a nyers törzsön, hibára általános 400 (nincs részlet), ismeretlen szolgáltató 404. Az ellenőrzött esemény azonnal a `billing_webhook_events` táblába kerül (`UNIQUE(provider, provider_event_id)`: az ismételt kézbesítés nem hoz létre sort és nem dolgozódik fel újra), a válasz 200 akkor is, ha a feldolgozás elbukik. Az esemény `livemode` értéke eltérhet a szolgáltató módjától: eltárolva `ignored` (`livemode_mismatch`), naplózott figyelmeztetéssel.

**Feldolgozás** (`ProcessBillingWebhookEvent`: `ShouldBeUnique` az esemény azonosítóján, `tries = 5`, `backoff = [30, 120, 600, 1800, 7200]`, `failed()` → `failed` állapot és hibakód, a hiba szövege sehova nem kerül): **állapotalapú**, nem a payloadra épít. A `WebhookEventProcessor` a szolgáltatói állapotot újraolvassa, és ahhoz igazítja a helyi előfizetést, így a duplikált és a fordított sorrendű események biztonságosak:
- szolgáltatói `active`, még nincs `billing_provider_subscriptions` kapcsolat, az esemény `checkout_completed` vagy `invoice_paid`: `SubscriptionManager::activatePaid` (új `activated` átmenet: `none`/`trialing`/`active` (comped)/`suspended`/`canceled` → `active`, mód `paid`, a csomag a szolgáltatói állapotból, a próba/comped/türelmi mezők törlődnek), majd a kapcsolat létrejön; a már fizetett aktív előfizetés újabb eseménye no-op;
- kapcsolt előfizetés: `active` + helyi `past_due`/`suspended` (paid) → `recoverPayment`; `past_due` + helyi `active` (paid) → `failPayment`; `canceled` + nem lemondott helyi → `cancelFromProvider` (`billing.payment.provider_canceled`); a helyileg lemondott előfizetést egy kósza esemény **nem éleszti újra** (az eltérést az egyeztetés jelzi);
- kapcsolat nélküli, nem aktiváló esemény: `ignored` (`not_linked`); ismeretlen/visszatérítés típus vagy hiányzó előfizetés-azonosító: `ignored` (`not_applicable`); hiányzó helyi előfizetés: `failed` (`subscription_not_found`); ismeretlen csomag: `failed` (`plan_not_found`, a kapcsolat nem jön létre); versenyhelyzeti érvénytelen átmenet: `processed` (`transition_skipped`).
- **Eltérés a terv 6.2/5. pontjától:** az esemény `processed` jelölése nem ugyanabban a tranzakcióban van a hatással, mert a `SubscriptionManager` az eseményt és az entitlement-írást szándékosan a commit után adja ki; az állapotalapú, idempotens hatás miatt egy közben megszakadt feldolgozás újrafuttatása nem változtat többet.
- **QA-javítások (2026-12-09):** a `ProcessBillingWebhookEvent::failed()` csak `received` eseményt ír `failed`-re (a közben sikeresen feldolgozott vagy `ignored` marad); a próbálkozás-számláló atomi (`increment`); a feladat `ShouldBeUnique` marad, `uniqueFor = 3600` mp-cel (a zár egy elveszett worker után sem marad örökre; `ShouldBeUniqueUntilProcessing` nem kell: a feldolgozó állapotalapú és idempotens, a futás alatti újrafeldolgozás-kérést az egyediségi zár szándékosan elnyeli, a `received` esemény a sweep-pel újra sorba kerül); a `ft:billing:payments:sweep` (10 percenként, `billing.checkout` platform flag mögött, `withoutOverlapping`) a 15 percnél régebbi `received` eseményeket (a sorba állítás hibája után) legfeljebb 100-asával újra sorba állítja; a `failed` eseményeket továbbra is csak az admin dolgozza újra.
- **Döntés (kapcsolat nélküli, lemondott előfizetés):** az aláírt, a szolgáltatótól újraolvasott `active` állapotú `checkout_completed` (vagy `invoice_paid`) a helyben `canceled` (vagy `suspended`/`trialing`/comped) előfizetést is újraaktiválja `paid` módban, ha még nincs szolgáltatói kapcsolata: a fizető ügyfél újra-előfizetése a terv 5.2 táblája szerinti szándékos út (az árgarancia-szabály a B11-gyel jön). A kapcsolattal rendelkező, helyben lemondott előfizetést viszont kósza esemény nem éleszti újra, ott az egyeztetés jelez.
- Az előfizetés azonosítója a szolgáltató felé (`client_reference`) a `billing_subscriptions.public_id`; a `none` állapotú bérlőnek a B7 hozza létre a Checkout előtt a sort.

**Admin** (`/admin/billing/payments`, `billing.subscriptions` + `billing.checkout`, `platform` + `platform.2fa`): szolgáltató, mód („Teszt mód” sáv), titok-beállítottság, webhook-napló (szűrés állapotra, lapozás; nyers törzs és titok nem jelenik meg), **újrafeldolgozás** a `failed`/`received` eseményre (indoklás kötelező, audit `billing.webhook.reprocessed`), és az egyeztetés eltérés-listája. **Egyeztetés és megőrzés:** `ft:billing:payments:run` (naponta 03:20, `billing.checkout` platform flag mögött, `withoutOverlapping`): a `ProviderReconciler` a kapcsolt előfizetésekre összeveti a szolgáltatói és a helyi állapotot (`drift`: `provider_<állapot>_local_<állapot>`, `provider_subscription_missing`, `local_subscription_missing`; **nem javít**), és 30 nap után a webhook-törzset `NULL`-ra törli (a metaadat marad).

## B7 (2026-12-10): Checkout, szerveroldali ár, mód-kapu (szolgáltató-független)

**Szolgáltatóválasztás nélkül, a Fake adapterrel.** A tulajdonos még nem döntött a szolgáltatóról (Stripe/SimplePay/Barion) és a függőségről (pl. `stripe/stripe-php`), ezért a B7 **valódi adaptert, ügyfél- és ársynket, portált, `ProviderMoney`-t és a szolgáltatói kupon-specifikációt nem tartalmaz**; ezek a döntés után additívan jönnek a `PaymentProvider` mögé. Ami kész és szolgáltatótól független:
- **Checkout-munkamenet:** `POST /app/billing/checkout` (`billing.checkout` flag, `billing.subscription.manage` = Tulajdonos, limiter `billing-checkout` 10/perc felhasználó+IP, 60/perc IP). A kérésből csak a csomag, a kiegészítők és a ciklus számít: az összeg, a deviza és az árverzió **szerveroldalon** készül a `PublicPriceCatalog::quote`-ból (a kliens `amount`/`currency` mezői figyelmen kívül maradnak). A `CheckoutStarter` a `billing_checkout_sessions` sort (bérlői; `public_id` ULID = a szolgáltató felé a `client_reference`; összeg, árverzió, `livemode`, lejárat 24 óra) létrehozza, a bérlő korábbi `pending` munkamenetét `expired`-re állítja, hívja a `PaymentProvider::createCheckout`-ot (művelet-azonosító: `billing:checkout:<public_id>`), és az átirányítási URL-t adja vissza (`Inertia::location`). Szolgáltatói hiba: a munkamenet `expired`, a bérlő általános üzenetet lát, a hiba csak az osztálynévvel naplózódik. Audit: `billing.checkout.started` (csomag, ciklus, deviza, összeg, árverzió, szolgáltató; e-mail, név, kártya nincs).
- **Kapuk (terv 6.4/3):** a `CheckoutGate` csak akkor enged, ha a szolgáltató elérhető, a szolgáltató módja egyezik a `BILLING_MODE` (`test`/`live`, alapból `test`) értékkel, és a szolgáltató `credentialsMatchMode()` igaz (a kulcs-előtag ellenőrzés az adapter dolga); az éles fizetéshez ezen felül a `billing.checkout` flag kell. A Fake csak `test` módú és élesben nem érhető el, így ma **valódi fizetés nem indítható**.
- **Fizethető ország (D4):** `billing.paid_countries` (alapból `['HU']`, a modul-configban; a platform-beállítás a B9-cel jön): más ország bérlője nem indíthat fizetést (a felület jelzi, a szerver kikényszeríti). Fizetős (`paid`) aktív vagy `past_due` előfizetéssel nem indítható új Checkout (csomagváltás: B8); próbán, lemondottan, felfüggesztetten és comped előfizetéssel igen.
- **A visszatérő oldal nem ad jogosultságot:** a sikeres visszatérés (`/app/billing?checkout=return`) csak a „feldolgozás alatt” üzenetet mutatja; az előfizetést kizárólag az aláírt, feldolgozott webhook állítja (B6). A webhook a `client_reference` alapján először a Checkout-munkamenetet keresi (így az előfizetés-sor nélküli bérlő is aktiválható: a `none` → `active`/`paid` átmenet létrehozza a sort), majd a B6-os előfizetés-azonosítót; sikeres aktiváláskor a munkamenet `completed`.
- **Fake:** `createCheckout` rögzíti a kérést (`checkoutIntent`), `completeCheckout` a teszthez szolgáltatói előfizetést hoz létre a munkamenet hivatkozásával.
- **Nyitott (a szolgáltatóval):** valódi adapter, `ProviderMoney` (a forint szolgáltatói ×100 ábrázolása), ár- és ügyfélszinkron, portál, a szolgáltatói kupon-specifikáció, az `amount_mismatch` ellenőrzés (a `ProviderEvent` ma nem hordoz összeget), a kulcs-előtag kapu, indulási ellenőrzés a hibás módról.

## Nyilvános szerződések (`src/Contracts`)

- `SubscriptionSummary` (olvasó): `forTenant(int): ?SubscriptionData`, `forTenants(list<int>): array<int, SubscriptionData>`. Nem tartalmaz személyes adatot vagy szolgáltatói azonosítót.
- `SubscriptionAdministration` (platform-művelet): `grantComped(tenantId, planSlug, ?compedUntil, actorId, reason)`, `cancel(tenantId, actorId, reason)`, `suspend(tenantId, actorId, reason)`, `reactivate(tenantId, actorId, reason)`; kivételek: `PlanNotFound` (Core), `SubscriptionTenantNotFound`, `InvalidSubscriptionTransition`.
- `SubscriptionData` (új: `trialEndsAt`, `graceEndsAt`, `readOnlySince`), `SubscriptionStatus` (`trialing`, `active`, `past_due`, `suspended`, `canceled`), `BillingMode` (`comped`, `trial`, `paid`).
- `PublicPriceCatalog` (`currencyFor`, `plans`, `addons`, `quote`), `BillingCycle`, `CatalogPlan`, `CatalogAddon`, `PriceQuote`, `PriceLine`, `PriceNotAvailable` (B2).
- `CouponRedemption` (`check`, `redeem`) és `CouponRejected` (egységes kivétel, B3).
- `Lifecycle\BillingDataPurger` (`TenantDataPurger`, modul `billing`, adatvédelmi szelet): a munkaterület végleges eltávolításakor (`ft:tenants:finalize`) törli a bérlő értesítési naplóját, előfizetés-eseményeit, kupon-beváltásait, próba-igénylés ujjlenyomatait és előfizetéseit; ezek `restrictOnDelete` külső kulcsok, enélkül a `tenants` sor nem lenne törölhető. Csak a számviteli megőrzési idő után hívható (`docs/data-protection.md` 9. pont).

## Kiadott események

`SubscriptionGranted`, `SubscriptionCanceled`, `PriceVersionCreated`, `CouponCreated`, `CouponRevoked`, `CouponRedeemed`, `CouponRedemptionRejected`, `PlatformSettingChanged`, `WebhookReprocessed` és az általános `SubscriptionLifecycleEvent` (próba, fizetés, türelmi idő, felfüggesztés; `action` = `billing.trial.started` stb.) mind `BillingAuditEvent`, a `RecordBillingAudit` egy általános figyelővel naplózza. Az eredeti kettő (`Events` névtér, `final readonly`, `toAuditContext()`): a commit után mennek ki, a `RecordBillingAudit` az audit naplóba írja (`billing.subscription.granted` / `.canceled`, tárgy: `billing_subscription`, a `public_id`). Az elutasított átmenet a `billing.subscription.transition_rejected` auditot adja (esemény nélkül). A Core `plan.changed` audit-sora az entitlement-írásnál külön keletkezik.

## Figyelt események

`TenantCreated` (Core): `StartTrialOnTenantCreated` (`billing.trial` flag mögött).

## Beállításkulcsok

`friend_registration_enabled` (`billing_platform_settings`, alapból ki), a `FriendRegistrationSwitch` kezeli. Környezeti változó: `BILLING_IDENTITY_KEY` (a `config/billing.php`-ban).

## Jogosultságok

| Jogosultság | Tulajdonos | Vezető | Pénztáros | Könyvelő |
|---|---|---|---|---|
| `billing.subscription.view` | ✓ | ✓ | – | – |
| `billing.subscription.manage` | ✓ | – | – | – |

A mátrix: [`docs/permissions.md`](../../permissions.md) `## billing`; a HTTP-teszt: `modules/Billing/tests/Authorization/PermissionMatrixTest`. A Core jogosultság-címkéi (hu, en) a `modules/Core/lang/*/permissions.php`-ban vannak (`MembersAndRolesPagesTest` ellenőrzi).

## Feature flagek

- `billing.subscriptions`: a platform admin oldalak és a bérlő saját előfizetés-oldala; alapból ki. Bekapcsolás: a tulajdonos külön lépése (`ft:flag:enable billing.subscriptions --platform ...`), ügynök élesben nem kapcsol. A flag a teljes bevezetés után törlendő (két kiadáson belül, `ft-feature-flags`).
- `billing.coupons`: kuponok és Barát kódok (admin és beváltás), alapból ki.
- `billing.trial`: a 14 napos próba az új bérlőknek, alapból ki.
- `billing.enforcement`: a csak olvasható mód érvényesítése (Core `tenant` middleware) és a felfüggesztés/visszaaktiválás admin; alapból ki.
- `billing.checkout`: a webhook végpont és a platform admin Fizetések oldala (B6, még csak a Fake szolgáltatóval); alapból ki. Éles fizetéshez a terv 6.4 három kapuja (flag, `BILLING_MODE=live`, kulcs-előtag) a B7-ben jön.
- Későbbi flag (a terv 10.3): `billing.platform-invoicing`; a használó szelettel kerül a `module.json`-ba.

## Táblák (előtag: `billing_`)

| Tábla | Bérlői | Tartalom |
|---|---|---|
| `billing_subscriptions` | igen | `tenant_id` (egyedi, `restrictOnDelete`), `public_id` (egyedi ULID), `status`, `billing_mode`, `plan_slug`, `comped_until`, `canceled_at`; index `(status, comped_until)` |
| `billing_subscription_events` | igen | hozzáfűzős: `subscription_id`, `tenant_id` (mindkettő `restrictOnDelete`), `event`, `from_status`, `to_status`, `billing_mode`, `plan_slug`, `source`, `note`, `occurred_at`; index `(subscription_id, occurred_at)`, `(tenant_id, occurred_at)` |

B7 tábla: `billing_checkout_sessions` (bérlői, `restrictOnDelete`, a `BillingDataPurger` törli; új tábla, a meglévők változatlanok).

B6 táblák: `billing_provider_subscriptions` (bérlői: `tenant_id`, `subscription_id` egyedi, szolgáltató és szolgáltatói azonosító egyedi, `livemode`, `provider_status`, `current_period_end`, `drift`, `last_reconciled_at`; `restrictOnDelete`, a `BillingDataPurger` törli) és `billing_webhook_events` (platformszintű napló: egyedi `(provider, provider_event_id)`, típus, `livemode`, állapot `received`/`processed`/`ignored`/`failed`, próbálkozás, hibakód, törzs 30 napig). A szolgáltatói adat **új táblában** van, a `billing_subscriptions` változatlan (nincs új oszlop).

B2–B5 táblák: `billing_prices` (B2), `billing_coupons`, `billing_coupon_codes` (kód-hash), `billing_coupon_redemptions` (egyedi `(coupon, bérlő)` és `code`), `billing_platform_settings` (B3), `billing_trial_claims`, `billing_notice_logs` és három új nullable oszlop a `billing_subscriptions`-on (`trial_ends_at`, `grace_ends_at`, `read_only_since`; B4/B5), a Core-ban `core_tenant_access_modes` (SZ1). Mind bővítő (expand) migráció.

Mindkét migráció új tábla (expand), nincs contract-lépés; a számviteli megőrzés miatt a bérlő fizikai törlése a Billing sorokkal nem lehetséges (SZ6 a GDPR-folyamatban).

## Elfogadási feltételek (a terv 13.2 táblázatának B1 sorai)

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | platform-admin 2FA-val, bérlő csomag nélkül | comped Barát csomagot rendel a Billingen át | `billing_subscriptions` sor `active`/`comped`, `Entitlements` a Barát csomag, audit `source`-szal | Teszt (`SubscriptionAdministrationTest`, `AdminSubscriptionPagesTest`) |
| 2 | A és B bérlő előfizetéssel | A felhasználó olvas | B előfizetése nem látszik, a bérlő nem a kérésből jön | Teszt (`SubscriptionOverviewTest`, `SubscriptionAdministrationTest`) |
| 3 | nem platform-admin vagy 2FA nélküli admin | admin végpontot hív | 403, illetve átirányítás a 2FA-ra, nincs változás | Teszt (`AdminSubscriptionPagesTest`) |
| 4 | a flag kikapcsolva | bármely Billing útvonal | 404 | Teszt (`AdminSubscriptionPagesTest`, `SubscriptionOverviewTest`, a Core `FeatureGatedRoutesTest`) |
| 5 | érvénytelen átmenet, ismeretlen csomag, múltbeli lejárat | admin művelet | kivétel/422, nincs változás, az érvénytelen átmenet auditált | Teszt (`SubscriptionAdministrationTest`, `SubscriptionStateMachineTest`) |
| 6 | rendszergazdai limit- és funkciófelülírás | a csomag változik | a felülírás megmarad | Teszt (`SubscriptionAdministrationTest`) |

## Elfogadási feltételek (B2–B5, a terv 13.2 táblázata)

| # | Sor | Teszt |
|---|---|---|
| 4–6 | érvényes Barát kód beváltása, kapcsoló, egységes elutasítás és rate limit | `Coupons\CouponRedemptionTest`, `Coupons\CouponHttpTest` |
| 7 | árszámolás (5 990 Ft, € 16.90, a 2.4 példák) | `Prices\PriceCalculatorTest`, `Prices\PriceListTest` |
| 10 | `past_due`, a türelmi idő lejár: `suspended`, esemény, kétszeri futás egy átmenet | `Lifecycle\GraceAndReadOnlyTest` |
| 11 | `suspended` bérlő: 403 `billing_read_only`, olvasás engedett | `Lifecycle\GraceAndReadOnlyTest`, Core `TenantAccessTest` |
| 12 | `suspended`, sikeres fizetés: `active`, teljes mód azonnal | `Lifecycle\GraceAndReadOnlyTest` (a fizetést a belső `recoverPayment` jelzi, webhook nincs) |
| 13 | felhasznált próba (adószám/e-mail), nem árul el másik bérlőt | `Trial\TrialTest` |

## Nyitott feladatok

- B7+: valódi fizetési szolgáltató (a választás tulajdonosi döntés: Stripe/SimplePay/Barion), Checkout (a `PaymentProvider` bővítése: ügyfél, ár, Checkout, portál; a `none` bérlő előfizetés-sora), platform számla, csomag-/ciklusváltás, százalékos/fix kupon, ajánlói program. A lemondás (admin) ma nem mondja le a szolgáltatói előfizetést (B8).
- A POS offline szinkron 72 órás kivétele csak olvasható módban (SZ1 része): a POS offline szinkron végpontjával együtt.
- Az értesítések a Tulajdonos saját nyelvén (ma a küldéskor érvényes nyelven készülnek); az automatikus drift-javítás (`ReconcileEntitlements`, a `billing.enforcement` mögött).
- A Vue-oldalak és a billing-hivatkozások (oldalsáv, sáv, admin irányítópult) a Wayfinder által generált útvonal-függvényeket használják (`@/routes/billing`, `@/routes/admin/billing[/coupons|/prices|/settings]`); keménykódolt `/app/billing…` vagy `/admin/billing…` URL nincs. A névvel ellátott útvonal átnevezése így a `vue-tsc`-n elbukik.
- Az admin csomag-hozzárendelés (`TenantController::updatePlan`) a Billing szerződésére cserélése az Architekt dolga (a közvetlen Core-hívás drift-jelzést ad).
- A `ft-billing` skill a B7-ben kapja a hivatalos Stripe-skill hivatkozását.
