# Billing modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok. A rövid, kötelező rész: [`modules/Billing/AGENTS.md`](../../../modules/Billing/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md). A teljes terv és a nyitott döntések (D1…D21, a javasolt alapértelmezések véglegesek): [`docs/billing-module-design.md`](../../billing-module-design.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

A **B1–B5** szelet (a terv 14. pontja) megvan: kézi (comped) előfizetés, árjegyzék és árszámoló, kuponok és Barát kódok, 14 napos próba, türelmi idő és csak olvasható mód. A modul alapból ki van kapcsolva (a flagek lent), a fizetési szolgáltató, a webhook és a platform számla (B6+) **nincs**: a fizetési események (`failPayment`, `recoverPayment`) belső életciklus-hívások a későbbi webhook-feldolgozónak, élesben senki nem hívja őket.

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

**Nem része (B6+):** fizetési szolgáltató, webhook, Checkout, platform számla, csomag-/ciklusváltás, százalékos és fix kupon, ajánlói program, árgarancia.

## Nyilvános szerződések (`src/Contracts`)

- `SubscriptionSummary` (olvasó): `forTenant(int): ?SubscriptionData`, `forTenants(list<int>): array<int, SubscriptionData>`. Nem tartalmaz személyes adatot vagy szolgáltatói azonosítót.
- `SubscriptionAdministration` (platform-művelet): `grantComped(tenantId, planSlug, ?compedUntil, actorId, reason)`, `cancel(tenantId, actorId, reason)`, `suspend(tenantId, actorId, reason)`, `reactivate(tenantId, actorId, reason)`; kivételek: `PlanNotFound` (Core), `SubscriptionTenantNotFound`, `InvalidSubscriptionTransition`.
- `SubscriptionData` (új: `trialEndsAt`, `graceEndsAt`, `readOnlySince`), `SubscriptionStatus` (`trialing`, `active`, `past_due`, `suspended`, `canceled`), `BillingMode` (`comped`, `trial`, `paid`).
- `PublicPriceCatalog` (`currencyFor`, `plans`, `addons`, `quote`), `BillingCycle`, `CatalogPlan`, `CatalogAddon`, `PriceQuote`, `PriceLine`, `PriceNotAvailable` (B2).
- `CouponRedemption` (`check`, `redeem`) és `CouponRejected` (egységes kivétel, B3).
- `Lifecycle\BillingDataPurger` (`TenantDataPurger`, modul `billing`, adatvédelmi szelet): a munkaterület végleges eltávolításakor (`ft:tenants:finalize`) törli a bérlő értesítési naplóját, előfizetés-eseményeit, kupon-beváltásait, próba-igénylés ujjlenyomatait és előfizetéseit; ezek `restrictOnDelete` külső kulcsok, enélkül a `tenants` sor nem lenne törölhető. Csak a számviteli megőrzési idő után hívható (`docs/data-protection.md` 9. pont).

## Kiadott események

`SubscriptionGranted`, `SubscriptionCanceled`, `PriceVersionCreated`, `CouponCreated`, `CouponRevoked`, `CouponRedeemed`, `CouponRedemptionRejected`, `PlatformSettingChanged` és az általános `SubscriptionLifecycleEvent` (próba, fizetés, türelmi idő, felfüggesztés; `action` = `billing.trial.started` stb.) mind `BillingAuditEvent`, a `RecordBillingAudit` egy általános figyelővel naplózza. Az eredeti kettő (`Events` névtér, `final readonly`, `toAuditContext()`): a commit után mennek ki, a `RecordBillingAudit` az audit naplóba írja (`billing.subscription.granted` / `.canceled`, tárgy: `billing_subscription`, a `public_id`). Az elutasított átmenet a `billing.subscription.transition_rejected` auditot adja (esemény nélkül). A Core `plan.changed` audit-sora az entitlement-írásnál külön keletkezik.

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
- Későbbi flagek (a terv 10.3): `billing.checkout`, `billing.platform-invoicing`; a használó szelettel kerülnek a `module.json`-ba.

## Táblák (előtag: `billing_`)

| Tábla | Bérlői | Tartalom |
|---|---|---|
| `billing_subscriptions` | igen | `tenant_id` (egyedi, `restrictOnDelete`), `public_id` (egyedi ULID), `status`, `billing_mode`, `plan_slug`, `comped_until`, `canceled_at`; index `(status, comped_until)` |
| `billing_subscription_events` | igen | hozzáfűzős: `subscription_id`, `tenant_id` (mindkettő `restrictOnDelete`), `event`, `from_status`, `to_status`, `billing_mode`, `plan_slug`, `source`, `note`, `occurred_at`; index `(subscription_id, occurred_at)`, `(tenant_id, occurred_at)` |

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

- B6+: fizetési szolgáltató, webhook, Checkout (a `failPayment`/`recoverPayment` a webhook-feldolgozót várja), platform számla, csomag-/ciklusváltás, százalékos/fix kupon, ajánlói program.
- A POS offline szinkron 72 órás kivétele csak olvasható módban (SZ1 része): a POS offline szinkron végpontjával együtt.
- Az értesítések a Tulajdonos saját nyelvén (ma a küldéskor érvényes nyelven készülnek); az automatikus drift-javítás (`ReconcileEntitlements`, a `billing.enforcement` mögött).
- A Vue-oldalak és a billing-hivatkozások (oldalsáv, sáv, admin irányítópult) a Wayfinder által generált útvonal-függvényeket használják (`@/routes/billing`, `@/routes/admin/billing[/coupons|/prices|/settings]`); keménykódolt `/app/billing…` vagy `/admin/billing…` URL nincs. A névvel ellátott útvonal átnevezése így a `vue-tsc`-n elbukik.
- Az admin csomag-hozzárendelés (`TenantController::updatePlan`) a Billing szerződésére cserélése az Architekt dolga (a közvetlen Core-hívás drift-jelzést ad).
- A `ft-billing` skill a B7-ben kapja a hivatalos Stripe-skill hivatkozását.
