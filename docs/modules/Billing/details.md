# Billing modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok. A rövid, kötelező rész: [`modules/Billing/AGENTS.md`](../../../modules/Billing/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md). A teljes terv és a nyitott döntések (D1…D21, a javasolt alapértelmezések véglegesek): [`docs/billing-module-design.md`](../../billing-module-design.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

Csak a **B1** szelet (a terv 14. pontja) van meg. A modul alapból ki van kapcsolva (`billing.subscriptions` flag), a bérlő csomagját **kézi hozzárendelés** állítja; fizetés, külső szolgáltató, webhook, kupon, próbaidő, számla nincs.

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

## Nyilvános szerződések (`src/Contracts`)

- `SubscriptionSummary` (olvasó): `forTenant(int): ?SubscriptionData`, `forTenants(list<int>): array<int, SubscriptionData>`. Nem tartalmaz személyes adatot vagy szolgáltatói azonosítót.
- `SubscriptionAdministration` (platform-művelet): `grantComped(tenantId, planSlug, ?compedUntil, actorId, reason)`, `cancel(tenantId, actorId, reason)`; kivételek: `PlanNotFound` (Core), `SubscriptionTenantNotFound`, `InvalidSubscriptionTransition`.
- `SubscriptionData`, `SubscriptionStatus` (`active`, `canceled`), `BillingMode` (`comped`).
- A `PublicPriceCatalog` és a `CouponRedemption` a B2/B3 szeletben jön.

## Kiadott események

`SubscriptionGranted`, `SubscriptionCanceled` (`Events` névtér, `final readonly`, `toAuditContext()`): a commit után mennek ki, a `RecordBillingAudit` az audit naplóba írja (`billing.subscription.granted` / `.canceled`, tárgy: `billing_subscription`, a `public_id`). Az elutasított átmenet a `billing.subscription.transition_rejected` auditot adja (esemény nélkül). A Core `plan.changed` audit-sora az entitlement-írásnál külön keletkezik.

## Figyelt események

Nincs (a `TenantCreated` figyelő a B4-gyel jön).

## Beállításkulcsok

Nincs (a `billing_platform_settings` a B3-mal jön).

## Jogosultságok

| Jogosultság | Tulajdonos | Vezető | Pénztáros | Könyvelő |
|---|---|---|---|---|
| `billing.subscription.view` | ✓ | ✓ | – | – |

A mátrix: [`docs/permissions.md`](../../permissions.md) `## billing`; a HTTP-teszt: `modules/Billing/tests/Authorization/PermissionMatrixTest`. A Core jogosultság-címkéi (hu, en) a `modules/Core/lang/*/permissions.php`-ban vannak (`MembersAndRolesPagesTest` ellenőrzi).

## Feature flagek

- `billing.subscriptions`: a platform admin oldalak és a bérlő saját előfizetés-oldala; alapból ki. Bekapcsolás: a tulajdonos külön lépése (`ft:flag:enable billing.subscriptions --platform ...`), ügynök élesben nem kapcsol. A flag a teljes bevezetés után törlendő (két kiadáson belül, `ft-feature-flags`).
- Későbbi flagek (a terv 10.3): `billing.coupons`, `billing.trial`, `billing.enforcement`, `billing.checkout`, `billing.platform-invoicing`; a használó szelettel kerülnek a `module.json`-ba.

## Táblák (előtag: `billing_`)

| Tábla | Bérlői | Tartalom |
|---|---|---|
| `billing_subscriptions` | igen | `tenant_id` (egyedi, `restrictOnDelete`), `public_id` (egyedi ULID), `status`, `billing_mode`, `plan_slug`, `comped_until`, `canceled_at`; index `(status, comped_until)` |
| `billing_subscription_events` | igen | hozzáfűzős: `subscription_id`, `tenant_id` (mindkettő `restrictOnDelete`), `event`, `from_status`, `to_status`, `billing_mode`, `plan_slug`, `source`, `note`, `occurred_at`; index `(subscription_id, occurred_at)`, `(tenant_id, occurred_at)` |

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

## Nyitott feladatok

- B2 árjegyzék és csomagválasztó-adat, B3 kuponok és Barát kódok (a pilot ügyfelek kóddal indulnak), B4 próbaidő (SZ4), B5 türelmi idő és csak olvasható mód (SZ1, `billing.enforcement`, `ReconcileEntitlements`), B6 fizetési absztrakció, Fake adapter, webhook-napló: a terv 14. pontja szerint.
- A comped lejárat (`comped_until`) kezelése és a lejárati értesítések (30, 7, 1 nap): B5.
- Az admin csomag-hozzárendelés (`TenantController::updatePlan`) a Billing szerződésére cserélése az Architekt dolga (a közvetlen Core-hívás drift-jelzést ad).
- A `ft-billing` skill a B7-ben kapja a hivatalos Stripe-skill hivatkozását.
