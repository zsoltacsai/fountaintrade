---
name: ft-billing
description: "FountainTrade: a Billing modul (bérlő előfizetése a platformhoz). Előfizetés-állapotgép és entitlement-szinkron, szeletek (B1…B12), a fizetési szolgáltató és a webhook szabályai, teszt-mód (Fake, Stripe test, éles kapuk), PCI (kártyaadat soha nem érinti a rendszert), kupon, platform számla, audit és bérlői elkülönítés. Használd minden Billing-munka, előfizetés, csomag-hozzárendelés, fizetési integráció és a billing.* flagek előtt."
---

# Billing

A forrás a [`docs/billing-module-design.md`](../../../docs/billing-module-design.md) (szeletek: 14. pont, nyitott döntések: 15. pont, a javasolt alapértelmezések véglegesek), az állapot és a napló a `docs/modules/Billing/` alatt. A modul: `modules/Billing` (`fountaintrade/module-billing`, tábla-előtag `billing_`, `plans: []`, mindig elérhető).

## Alapelvek

- A **Billing** az előfizetés állapotának és az árnak az igazsága; a **Core `Entitlements`** a jogosultságé és a korlátoké; a fizetési szolgáltató csak végrehajt és értesít. A jogosultság **csak** feldolgozott, hitelesített szolgáltatói állapotból (vagy admin műveletből) változik: a visszatérő oldal, a kliens és a kuponválasz nem ad hozzáférést.
- Az `Entitlements`-t egyetlen hely hívja: `Subscriptions\SubscriptionEntitlementSync` (commit után, idempotensen, csak eltérésnél; `actor` = `admin:<id>` vagy `system:billing`, `source` = `billing:subscription:<id>:<átmenet>`). A rendszergazdai felülírásokat (limit, funkció, modul) soha nem írja és nem törli. A csomag **nem zsugorodik** felfüggesztéskor, a hozzáférési mód változik (SZ1, B5): a `AccessModeSync` mindig rögzíti a módot a Core `TenantAccess` szerződésén át, az érvényesítés (Core `tenant` middleware) a `billing.enforcement` flag mögött van. A próba (`billing.trial`) személyes adatot csak kulcsos HMAC hash-ként őriz (`BILLING_IDENTITY_KEY`); a kuponkód nyersen soha nincs tárolva.
- Állapotváltás csak a `SubscriptionManager`-en át, a `SubscriptionStateMachine` táblája szerint, `lockForUpdate` alatt, az előzmény-sorral egy tranzakcióban; az esemény a commit után megy ki. Új állapot = új enum-eset + a tábla bővítése + táblázatvezérelt teszt (minden érvényes és érvénytelen átmenet). Érvénytelen átmenet kivétel és audit, nem „kijavított” állapot.
- **Kártyaadat sosem érinti a rendszert** (PCI SAQ A): nincs kártyamező; Stripe Checkout átirányítás és a szolgáltató portálja. Tárolható: szolgáltatói azonosító, márka, utolsó 4 számjegy, lejárat hónap/év. Titok (`STRIPE_SECRET`, webhook-titok, `BILLING_IDENTITY_KEY`) csak környezeti változóból; naplóba, auditba, eseménybe, válaszba, propba nem kerül; az admin állapotoldal csak „be van-e állítva” értéket mutat.
- Pénz egész szám + devizakód (`float`/`decimal` tilos). A forint a Core `Money`-ban 0 tizedes, a Stripe kétszámjegyes: a konverzió egyetlen, 100%-ban tesztelt ponton (`ProviderMoney`, B7).
- Az ár és a kupon igazsága a Billing (saját platform-szintű kuponmotor, nem a `Discounts` modul); a szolgáltatónak kedvezmény-specifikációt adunk, nem promóciós kódot.

## Fizetés és teszt-mód (B6 után)

- `PaymentProvider` a Billing belső felülete (nem `Contracts`); az adapter nem tartalmaz üzleti szabályt. Három réteg: `FakePaymentProvider` (CI, helyi, helyben aláírt események; a CI-t hálózat nem terheli), Stripe test mód (kézi, `@group stripe`, nem CI), éles védelem. **Éles fizetés csak három egyidejű feltétellel**: `billing.checkout` flag platform szinten, `BILLING_MODE=live` és a kulcs előtagja egyezik. Minden sor `livemode` jelölést kap; teszt-sor nem számít bevételbe és nem ad éles számlát.
- Webhook: állapotmentes végpont, aláírás a **nyers** törzsön (5 perces tolerancia, több titok a rotációhoz), `livemode` egyezés, tartós beérkezés (`UNIQUE(provider, provider_event_id)`) 2xx-szel, feldolgozás sorfeladatban (`ShouldBeUnique`, újrapróbálás), az állapot a szolgáltatótól **újraolvasva**, a hatás és az esemény `processed` jelölése egy tranzakcióban; a hatások a szolgáltatói számla/előfizetés azonosítóra idempotensek. Hibára általános 400.
- Kimenő hívás: `Idempotency-Key` a mi műveletünkből, rögzített API-verzió, az SDK-kivételből csak hibakód és kérés-azonosító kerül a naplóba. Új függőség (`stripe/stripe-php`, D1) jóváhagyást kér.

## Bérlői elkülönítés és admin

- A bérlői táblák `BelongsToTenant`-ot használnak; a platformszintű olvasás egyetlen helyen (`PlatformBillingQueries`, `withoutTenantScope`), az írás `ManagesTenantContext::runAs`-szal. A bérlő a `TenantContext`-ből jön, soha nem a kérésből; idegen bérlő erőforrása 404. Kötelező A/B elkülönítési teszt minden új bérlői olvasásra.
- Az admin útvonalak `platform` + `platform.2fa` + a flag mögött; minden állapotváltoztató admin művelet indoklást kér (3–500 karakter) és auditált. A számviteli táblák a bérlőre `restrictOnDelete`-tel hivatkoznak (nincs kaszkád).
- Más modul csak a Billing `Contracts` és `Events` névterét használja; a Billing sem hív más modulból többet (phpat). Core/Invoicing változtatás (SZ1…SZ7) az Architekt dolga, szerződés-igényként a modul `AGENTS.md`-jében.

## Szeletek és flagek

B1 kézi (comped) előfizetés és Entitlements-szinkron (`billing.subscriptions`), B2 árjegyzék, B3 kuponok és Barát kód (`billing.coupons`), B4 próbaidő (`billing.trial`), B5 türelmi idő és csak olvasható mód (`billing.enforcement`), B6 fizetési absztrakció + Fake + webhook-napló (`billing.checkout`), B7 Stripe test mód, B8 csomagváltás és lemondás, B9 platform számla (`billing.platform-invoicing`), B10 éles kapcsolás (staging, mentés, könyvelői jóváhagyás), B11 árgarancia és ajánlói program, B12 bővítések. Minden flag alapból ki; ügynök élesben nem kapcsol. Egy szelet = egy ág, egy PR; a hiányzó szerződés miatt a szelet nem indul.

## Teszt

PHPUnit (`ft-testing`): állapotgép táblázatvezérelten, szerződéses tesztek (az `Entitlements`-hívás `actor`/`source`/idempotencia, felülírások érintetlenek, az események PII-mentessége), HTTP jogosultsági mátrix, bérlő-elkülönítés, flag ki = 404, titok- és kártyaadat-mentesség a válaszban és a naplóban. Ami nincs kipróbálva (Stripe test mód, éles fizetés), arról nem állítjuk, hogy működik.
