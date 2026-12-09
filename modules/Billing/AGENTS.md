# Billing modul – ügynöki leírás

Projekt-szintű szabályok: a gyökér `AGENTS.md`. A terv: [`docs/billing-module-design.md`](../../docs/billing-module-design.md) (szeletek: B1…B12).

## Felelős

- Ügynök: **Billing**, ág: `feat/billing-<szelet>`. A Core, az Invoicing és a `Contracts` változtatása az **Architekt** feladata.

## Cél

A bérlő előfizetése a platformhoz: állapot, előzmény és jogosultság a Core `Entitlements` szerződésén át. Kész: B1–B5 (comped előfizetés, árjegyzék, kuponok, próba, türelmi idő, csak olvasható mód); a fizetés (B6+): [`details.md`](../../docs/modules/Billing/details.md).

## Kötelező szabályok

- Az `Entitlements`-t csak a `SubscriptionEntitlementSync` hívja (commit után, idempotensen); a rendszergazdai felülírásokat nem írja.
- Állapotot csak a `SubscriptionManager` vált, az állapotgép táblája szerint; érvénytelen átmenet kivétel és audit.
- Platformszintű olvasás csak a `PlatformBillingQueries`-ben; a bérlő a `TenantContext`-ből jön.
- Kártyaadat, titok, e-mail, név nem kerül naplóba, eseménybe, auditba, válaszba.
- Minden belépési pont a `billing.subscriptions` flag mögött (kupon: `billing.coupons`, próba: `billing.trial`, érvényesítés: `billing.enforcement`); admin: `platform` + `platform.2fa`, indoklással.
- Kupon: nyers kód csak az egyszeri megjelenítésben, tárolva csak hash; a beváltás minden hibára egységes. Próba: személyes adat csak kulcsos HMAC hash (`BILLING_IDENTITY_KEY`), kulcs nélkül nincs próba.
- A hozzáférési módot az `AccessModeSync` állítja a Core `TenantAccess` szerződésén át; a `tenant` middleware csak a `billing.enforcement` mögött érvényesít.

## Szerződés-igények

- SZ1 (hozzáférési mód), `TenantOwners` és SZ4 kész; a többi (SZ2, SZ3, SZ5–SZ7): a terv 10.4 pontja.

## Részletek és napló

A hosszú részek a `docs/modules/Billing/` alatt vannak ([`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:** a [`details.md`](../../docs/modules/Billing/details.md)-t (állapot, döntések, szerződések, táblák, flagek, nyitott feladatok) és a [`handoff/`](../../docs/modules/Billing/handoff/) bejegyzéseit (az archív [`handoff-log.md`](../../docs/modules/Billing/handoff-log.md) is); újat a `handoff/` alá írj.
