# Billing modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Billing modulra vonatkozik. A terv: [`docs/billing-module-design.md`](../../docs/billing-module-design.md) (szeletek: B1…B12).

## Felelős

- Ügynök: **Billing** (a terv 20. pontja). Ág: `feat/billing-<szelet>`, saját worktree-ben. A Core, az Invoicing és a `Contracts` változtatása az **Architekt** feladata.

## Cél

A bérlő előfizetése a platformhoz: állapot, előzmény és a hozzá tartozó jogosultság a Core `Entitlements` szerződésén át. B1: kézi (comped) előfizetés a platform adminnak; fizetés és külső rendszer nincs.

## Kötelező szabályok

- Az `Entitlements`-t csak a `SubscriptionEntitlementSync` hívja (commit után, idempotensen); a rendszergazdai felülírásokat nem írja.
- Állapotot csak a `SubscriptionManager` vált, az állapotgép táblája szerint; érvénytelen átmenet kivétel és audit.
- Platformszintű olvasás csak a `PlatformBillingQueries`-ben; a bérlő a `TenantContext`-ből jön.
- Kártyaadat, titok, e-mail, név nem kerül naplóba, eseménybe, auditba, válaszba.
- Minden belépési pont a `billing.subscriptions` flag mögött; admin: `platform` + `platform.2fa`, indoklással.

## Szerződés-igények

- SZ1 (B5), SZ4, SZ7 és a többi: a terv 10.4 pontja; a B1 nem kér szerződésváltozást.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a hosszú részek a `docs/modules/Billing/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Billing/details.md): Jelenlegi állapot, döntések, szerződések, események, táblák, flagek, jogosultságok, nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/Billing/handoff-log.md): az átadási napló (újabb bejegyzés felülre); a munka végén ide írj újat.
