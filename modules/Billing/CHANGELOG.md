# Billing – változásnapló

## 2.0.0 (fejlesztés alatt)

- Új Billing modul (`fountaintrade/module-billing` 2.0.0, `core ^2.0`): path-csomag, `module.json` (`plans: []`, mindig elérhető), `BillingServiceProvider`, migrációk, fordítások (hu, en), tesztek.
- B1 szelet: kézi (comped) előfizetés. Táblák: `billing_subscriptions` (bérlőnként egy sor, `active` / `canceled`, `billing_mode` = `comped`), `billing_subscription_events` (hozzáfűzős előzmény). Mindkettő csak új tábla (expand), `restrictOnDelete` a bérlőre.
- Állapotgép (`SubscriptionStateMachine`): hozzárendelés (`none`/`active`/`canceled` → `active`), lemondás (`active` → `canceled`); minden más átmenet kivétel és `billing.subscription.transition_rejected` audit.
- `SubscriptionEntitlementSync`: az előfizetés csomagját az `Entitlements::assignPlanForTenant`-en át írja (`actor` = `admin:<id>`, `source` = `billing:subscription:<id>:<átmenet>`), csak eltérésnél; rendszergazdai felülírást nem érint.
- Nyilvános szerződés: `Contracts\SubscriptionSummary` (olvasó), `Contracts\SubscriptionAdministration` (`grantComped`, `cancel`), `SubscriptionData`, `SubscriptionStatus`, `BillingMode`, `InvalidSubscriptionTransition`, `SubscriptionTenantNotFound`.
- Események: `SubscriptionGranted`, `SubscriptionCanceled`; a `RecordBillingAudit` az audit naplóba írja (`billing.subscription.granted` / `.canceled`).
- Platform admin (`/admin/billing`, `platform` + `platform.2fa`, flag mögött): bérlők és előfizetésük listája, részlet (előzmények, várt és tényleges jogosultság eltérése), comped csomag hozzárendelése, lemondás; minden írás indoklással.
- Bérlői oldal: `/app/billing` (csak olvasható áttekintés), `billing.subscription.view` jogosultság (Tulajdonos, Vezető).
- Feature flag: `billing.subscriptions` (alapból ki).
