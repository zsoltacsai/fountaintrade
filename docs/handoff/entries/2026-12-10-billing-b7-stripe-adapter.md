### 2026-12-10, Claude, Billing B7: Stripe adapter (`feat/billing-b7-stripe-adapter`)
- Kiindulás: a friss `main` a #172 (B7 Checkout) merge után.
- Szolgáltató: Stripe, tulajdonosi döntés (a koordináló szálon keresztül jelezve). A `stripe/stripe-php` felvétele jóváhagyott, de **nem vettük fel**: az adapter a Laravel HTTP kliensét használja (két végpont), ez rendben van; a csomag később, pl. az ügyfélportálhoz (B8) még felvehető.
- Készült: `StripePaymentProvider`, `ProviderMoney`, `ProviderRequestFailed`, regisztráció a `PaymentProviderRegistry`-ben, `billing.stripe` config (`STRIPE_SECRET_KEY`, `STRIPE_API_VERSION`), `.env.example`, details.md „Stripe adapter” szakasz (env változók, Dashboard-beállítások).
- QA-javítások (egy push): aktiváláskor csomag/összeg/deviza keresztellenőrzés (`plan_mismatch`/`amount_mismatch`, nincs aktiválás, `failed` állapot + audit `billing.payment.mismatch`; az állapot hordozza az összeget), éles indulási őr (`production_test_mode`, `ft:billing:payments:check`, figyelmeztetés az ütemezett futásban, a `compose.prod.yaml` átadja a billing env változókat), Stripe `paused` explicit leképezés (a helyi állapot nem változik), a retry valós viselkedésének dokumentálása (legfeljebb két kísérlet, egy újrapróbálás), önálló forgatókönyvekre bontott mód-kapu teszt, 429- és kísérletszám-tesztek.
- Szerződésváltozás: nincs. Séma: nincs.
- Kipróbálva (helyben, Dockerben, mockolt HTTP-vel): `ci lint`, `ci static`, `ci deploy` és a Billing modulteszt-készlet a QA-javítások után (lásd a PR-t).
- Nincs kipróbálva: valódi Stripe-fiók, kulcs, Stripe CLI-s webhook; élő mód.
- Nyitott: az owner adja meg a test kulcsot, a webhook-titkot és állítja be a Dashboardot.
