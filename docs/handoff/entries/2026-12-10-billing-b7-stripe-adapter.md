### 2026-12-10, Claude, Billing B7: Stripe adapter (`feat/billing-b7-stripe-adapter`)
- Kiindulás: a friss `main` a #172 (B7 Checkout) merge után.
- Szolgáltató: Stripe. A döntést egy másik ügynöki szál közvetítette, nem közvetlenül a tulajdonos; ezért **nem vettünk fel Composer-függőséget** (a `stripe/stripe-php` jóváhagyása külön megerősítendő), az adapter a Laravel HTTP kliensét használja.
- Készült: `StripePaymentProvider`, `ProviderMoney`, `ProviderRequestFailed`, regisztráció a `PaymentProviderRegistry`-ben, `billing.stripe` config (`STRIPE_SECRET_KEY`, `STRIPE_API_VERSION`), `.env.example`, details.md „Stripe adapter” szakasz (env változók, Dashboard-beállítások).
- Szerződésváltozás: nincs. Séma: nincs.
- Kipróbálva: `StripePaymentProviderTest` (12 teszt, mockolt HTTP) helyben zöld; a teljes helyi CI a PR előtt fut.
- Nincs kipróbálva: valódi Stripe-fiók, kulcs, Stripe CLI-s webhook; élő mód.
- Nyitott: az owner adja meg a test kulcsot, a webhook-titkot és állítja be a Dashboardot; `stripe-php` jóváhagyás megerősítése, ha kell.
