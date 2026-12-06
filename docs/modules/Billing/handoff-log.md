# Billing modul – átadási napló

A modul átadási naplója, az `AGENTS.md`-ből kiszervezve. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/Billing/AGENTS.md`](../../../modules/Billing/AGENTS.md). A részletek: [`details.md`](details.md).

Újabb bejegyzés kerüljön legfelülre.

### 2026-12-06, Claude, Billing B1: modulváz, előfizetés-életciklus alapja, entitlement-leképezés (`feat/billing-b1`)
- Kiindulás: `main` (`410a701`); a [`billing-module-design.md`](../../billing-module-design.md) 5., 10., 13., 14. pontja és a D-pontok javaslatai (véglegesek). Részletek: [`details.md`](details.md).
- Készült (modul `modules/Billing`, 2.0.0, `billing.subscriptions` flag, alapból ki):
  - Két bővítő migráció: `billing_subscriptions` (bérlőnként egy sor, `public_id` ULID, `status`, `billing_mode`, `plan_slug`, `comped_until`, `canceled_at`), `billing_subscription_events` (hozzáfűzős előzmény).
  - Szerződések: `SubscriptionSummary`, `SubscriptionAdministration` (`grantComped`, `cancel`), `SubscriptionData`, `SubscriptionStatus` (`active`, `canceled`), `BillingMode` (`comped`), `InvalidSubscriptionTransition`, `SubscriptionTenantNotFound`; események: `SubscriptionGranted`, `SubscriptionCanceled`.
  - Táblázatvezérelt `SubscriptionStateMachine`; `SubscriptionManager` (tranzakció, `lockForUpdate`, esemény a commit után); `SubscriptionEntitlementSync` (idempotens `assignPlanForTenant`, a rendszergazdai felülírások érintetlenek); `EntitlementDrift` jelzés; `PlatformBillingQueries` (platformszintű olvasás).
  - Admin (`/admin/billing`: lista, részlet, comped hozzárendelés, lemondás; `platform` + `platform.2fa`, indoklás kötelező) és bérlői csak olvasható áttekintés (`/app/billing`, `billing.subscription.view`); Vue oldalak, menüpontok, hu+en szövegek, Core jogosultság- és audit-címkék.
  - Audit: `billing.subscription.granted`, `.canceled`, `.transition_rejected`; `ft-billing` skill; `docs/permissions.md`, `docs/audit.md`, modul-összesítő.
- Döntések (konzervatív értelmezés): a szolgáltató-absztrakció és a fake provider a terv szerint B6, ezért nincs; a webhook-fogadó nincs; csak `active`/`canceled` állapot; a lemondás nem szűkíti a jogosultságot (B5, SZ1); a `comped_until` csak adat (lejáratkezelés B5); új throttle nincs (`throttle:api`); nincs Core-, Invoicing-, `Contracts`- vagy phpat-változás, új függőség sincs.
- Kipróbálva (Docker, helyben): Pint tiszta; PHPStan (level 7) + phpat tiszta; `ft:i18n:check`; AGENTS-méret; PHPUnit `modules/Billing/tests`, `modules/Core/tests/Authorization`, `modules/Core/tests/I18n`, `tests/Feature/FeatureFlags`, `tests/Unit`: 333 teszt zöld; `vite build` zöld, a két új admin oldal `vp` formázása javítva.
- Nincs kipróbálva: a teljes tesztkészlet és a `compat` (a GitHub `CI Gate` futtatja); böngészős végigjátszás; Stripe (nincs hívás); a comped lejárat (nincs ütemező).
- Következő: `CI Gate`; B2 (árjegyzék), B3 (kuponok, Barát kódok), B4 (próbaidő), B5 (türelmi idő, csak olvasható mód, `ReconcileEntitlements`), B6 (fizetési absztrakció, Fake adapter, webhook-napló).
