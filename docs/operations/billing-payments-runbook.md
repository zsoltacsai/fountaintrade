# Fizetések üzemeltetési leírása (Billing, Stripe)

A Billing fizetési részének teendői a pilot idejére. A viselkedés mockolt HTTP-vel és a Fake adapterrel van tesztelve, és 2026-12-11-én valódi Stripe **teszt módú** fiókon is végig lett mérve (M-3, lásd a 8. pontot). **Éles (live) módban nem futott semmi.**

## 1. Beállítás (egyszeri)

- A Stripe Dashboardon hozz létre egy Product-ot (pl. „Vendolum előfizetés”), az azonosítója (`prod_…`) a `STRIPE_PRODUCT_ID` környezeti változóba kerül. Enélkül a csomagváltás `missing_product` hibával megáll (HTTP-hívás nélkül). Az `ft:preflight` `billing-stripe-product` ellenőrzése jelzi a hiányt (az értéket nem írja ki).
- A Customer portal beállítása (Settings → Billing → Customer portal) kell a kártyacseréhez és a számlákhoz.
- **Stripe API-verzió (kötelező):** a `STRIPE_API_VERSION` értéke a rögzített, tesztelt verzió (`2025-09-30.clover`, `config/billing.php` `stripe.pinned_api_version`). Ha üres, az adapter a rögzített verziót küldi, de az `ft:preflight` `billing-stripe-api-version` ellenőrzése **hibázik** (üres vagy eltérő érték), mert a Stripe-fiók alapverziója ettől eltérhet (a teszt-fiókon 2020-08-27 volt). A **webhook-végpont** API-verzióját a Dashboardon (Fejlesztők → Webhookok → végpont) ugyanerre a verzióra kell állítani, és a változtatást rögzíteni a telepítési jegyzőkönyvben: a végpont verziója határozza meg az esemény-payload alakját, ezt a kódból nem lehet ellenőrizni. Verzióváltás külön, teszt módban lemért változtatás.

## 2. Kettős előfizetés (`duplicate_subscription`)

**Mi ez:** egy már fizető (aktív, fizetős) munkaterülethez a Stripe második előfizetés-azonosítóval jelzett fizetést (pl. a lecserélt Checkout még kifizethető volt). A rendszer a kapcsolatot **nem írja át** és a másodikat **nem állítja le magától**; az eseményt `failed` / `duplicate_subscription` állapotra teszi.

**Hol látszik:** a platform admin Fizetések oldalán piros sáv (a nyitott esetek száma), `billing.payment.duplicate_subscription` audit-bejegyzés (a kötött és a második előfizetés azonosítójával), `billing.payment.duplicate_subscription` hibanapló-sor, és a `ft:billing:payments:run` (ütemezett) a `billing.payment.duplicate_subscriptions_open` hibasorral és a konzolon, valamint a `ft:billing:payments:check` figyelmeztetéssel jelzi a számot.

**Teendő (emberi döntés, a visszatérítés nem automatikus):**
1. Azonosítsd az érintett munkaterületet és a második előfizetést az audit-bejegyzésből (`duplicate_ref`).
2. A Stripe Dashboardon döntsd el, melyik előfizetés marad; a feleslegest mondd le, és szükség esetén térítsd vissza a másodikra beszedett összeget.
3. A Fizetések oldalon dolgozd fel újra az eseményt indoklással (újrafeldolgozás): lemondott második előfizetésnél az esemény `ignored` lesz, a sáv eltűnik.

## 3. A szolgáltatói leállítás sikertelen

Admin lemondáskor, comped adáskor és kupon-beváltáskor a rendszer előbb leállítja a Stripe-előfizetést, és csak utána változtat helyben. Ha ez nem sikerül, a helyi állapot nem változik, és az üzenet jelzi, hogy előfordulhat, hogy a szolgáltatónál már leállt (pl. elveszett válasz). **Az újrapróbálás biztonságos:** a leállítás ismételhető (már lemondott vagy hiányzó előfizetésnél nincs további hívás), és onnan folytatódik. Ha a hiba tartós, nézd meg a Stripe állapotát és a `billing.provider.cancel_now_failed` naplósort.

A webhook biztonsági háló (`billing.payment.orphan_canceled`) leállítja azt a szolgáltatói előfizetést, amely számláz, miközben a helyi állapot nem fizetős vagy lemondott.

## 4. Kártya-hitelesítés (SCA) csomagváltáskor – korlát

A csomagváltás `payment_behavior=error_if_incomplete`-tel megy: ha a kártya hitelesítést (3-D Secure) kér, a váltás hibával elbukik (`subscription_payment_intent_requires_action`, HTTP 402; teszt módban lemérve: a Stripe-előfizetés változatlan marad), és a felhasználó nem kap hitelesítési felületet. A `pending_if_incomplete` (függő frissítés) nincs használva: nem egyértelmű, hogy a Stripe dokumentációja szerint támogatott-e a váltás-típusainkra (csomagcsere és havi↔éves intervallum-csere beágyazott `price_data`-val), ezért a támogatás Stripe teszt módban ellenőrizendő, és csak utána váltható. A felhasználó érthető üzenetet kap (kártya frissítése az ügyfélportálon vagy ügyfélszolgálat), a csomag nem változik. **SCA-s kártyánál korlát, Stripe teszt módban ellenőrizendő** (pl. a `4000002500003155` teszt kártyával).

## 5. Idempotencia-kulcsok

A csomagváltás kulcsa kísérletenként egyedi, hogy az elutasított kártya hibája ne ismétlődjön 24 óráig. Az újrapróbálás előtt a rendszer lekéri az előfizetést, és ha a célár és a csomag már érvényben van, nem küld újabb módosítást (elveszett válasz utáni konvergencia). Ennek a kompromisszumnak a **nyitott kérdése**, amit éles előtt Stripe teszt módban ellenőrizni kell: a bukott `error_if_incomplete` kísérlet nyitva maradó számlája (a Stripe nem feltétlenül törli), és az újrapróbálás elveszett válasz után.

## 6. Élesítés előtti ellenőrzőlista (Stripe teszt mód)

- Csomagváltás `always_invoice`-vel: a különbözet számlája azonnal keletkezik és kifizetődik.
- `price_data[product]` elfogadása a Subscriptions API-n a beállított Product-tal.
- `DELETE /v1/subscriptions/{id}` válasza (és a 404 kezelése).
- Lecserélt Checkout lejáratása (`POST /v1/checkout/sessions/{id}/expire`), és a már kifizetett munkamenet viselkedése.
- SCA-s kártya csomagváltáskor (4. pont) és a bukott kísérlet nyitott számlája (5. pont).

## 7. Éles kapcsolás (B10): kapuk és sorrend

Ez a lista a B10 feltételeit gyűjti; **egyik pontot sem hajtottuk végre**, a staging VPS, a mentés és a valódi Stripe-fiók a tulajdonos és az üzemeltetés dolga.

1. **Kapuk (mind kell):** `BILLING_MODE=live`, `BILLING_PAYMENT_PROVIDER=stripe`, élő (`sk_live_…` / `rk_live_…`) kulcs; az `ft:preflight` csak akkor engedi át, ha a kulcs módja egyezik a `BILLING_MODE`-dal és a `STRIPE_PRODUCT_ID` (`prod_…`), a `BILLING_WEBHOOK_SECRETS` be van állítva, és a `STRIPE_API_VERSION` a rögzített verzió (`billing-stripe-api-version`; a webhook-végpont verziója a Dashboardon egyezik vele).
2. **Számlázás előfeltétel:** a `billing.platform-invoicing` flag bekapcsolva (az `ft:preflight` `billing-live-invoicing` figyelmeztet, ha éles módban kikapcsolt), és a `BILLING_PLATFORM_VAT_STATUS` (`aam` vagy `vat_registered`) a könyvelővel egyeztetve (`billing-platform-vat-status`). A `review` állapotú számlák (külföldi uniós ügyfél, ismeretlen ország, összeg- vagy csomageltérés, 0 fizetett összeg) kézi ellenőrzést kérnek: az `ft:billing:invoices:export` kimenetében a `review_reason` oszlopban látszanak, az issuer nem hívódik rájuk.
3. **Mentés és visszaállítás:** éles kapcsolás előtt mentés, visszaállítási próba (`docs/backup.md`); a kék-zöld telepítés automatikus visszalépéssel (`docs/deploy.md`).
4. **Könyvelői jóváhagyás (D4, D5, D6):** ÁFA-státusz és -kulcs, kerekítés, deviza, uniós B2B (a `docs/modules/Billing/details.md` B9 szakasza javaslatokkal).
5. **Sorrend:** (a) a 6. pont Stripe test módú ellenőrzőlistája lefut és a napló rögzíti; (b) staging VPS, korlátozott (restricted) éles kulccsal; (c) a `billing.platform-invoicing` flag; (d) a `billing.checkout` flag csak a pilot bérlőre (a Barát kódos bérlők fizetés nélkül maradnak); (e) az első valódi fizetés után ellenőrizni: webhook `processed`, `billing_invoices` sor (`recorded` vagy `review`), a havi export.
6. **Visszalépés:** a `billing.checkout` flag kikapcsolása új fizetést nem enged; a már élő szolgáltatói előfizetések leállítása a szolgáltatón és a 2. pont szerinti kezelés emberi döntés.

## 8. Teszt módú mérés (M-3, 2026-12-11): amit tudni kell

Valódi Stripe teszt-fiókon (HU, EUR alapdeviza) lemérve: Checkout indítás, hosztolt Checkout 4242-es, 3-D Secure (`4000002500003155`) és elutasított (`4000000000000002`) kártyával, a webhook-aláírás Stripe CLI-vel, a kettős előfizetés, a `cancelNow`, a csomagváltás hibái, a `paidInvoices` lapozása és az ismételt kézbesítés. Éles módban semmi nem futott.

- **Az események sorrendje nem garantált.** Előfizetés létrehozásakor az `invoice.paid` **megelőzi** a `customer.subscription.created`-et (hosztolt Checkoutnál: `invoice.finalized`, `invoice.paid`, `checkout.session.completed`, `customer.subscription.created`, …). A feldolgozó ezt tűri: az állapotot mindig a szolgáltatótól visszaolvasott előfizetés adja, az aktiválás az `invoice.paid` vagy a `checkout.session.completed` hatására történik. Az `invoice.created`, `invoice.finalized`, `invoice.updated` és `invoice.payment_action_required` események `unknown`-ként mentődnek és szándékosan figyelmen kívül maradnak; ne vegyük fel őket a végpont eseményei közé feleslegesen.
- **SCA (3-D Secure) az első fizetésnél:** az `invoice.payment_failed` és az `invoice.payment_action_required` a hitelesítés **előtt** megérkezik. Aktiválás előtt az `invoice.payment_failed` `ignored` / `not_linked` lesz (nem hoz létre kapcsolatot, nem aktivál), a hitelesítés utáni `invoice.paid` aktivál. Már kötött előfizetésnél az `invoice.payment_failed` önmagában nem indít türelmi időt: a `past_due` csak akkor lesz helyi állapot, ha a szolgáltatótól visszaolvasott előfizetés `past_due`/`unpaid`/`incomplete` (tesztek: `PaymentWebhookTest`).
- **Elutasított kártya a hosztolt Checkouton:** a munkamenet `open`/`unpaid` marad, helyben nincs aktiválás (a próbálkozás újra végezhető).
- **Stripe-oldali kupon NEM használt, sem a pilotban, sem élesben.** A kedvezmény helye az árgarancia és az ajánlói kredit (`owner-decisions.md` D22, D23). A kód ennek ellenére biztonságos: a Stripe-kuponnal csökkentett ciklusszámla (`amount_paid` = `total` < állapot-összeg) `amount_mismatch` / `review` állapotba kerül, az issuer nem hívódik rá; a 100%-os kupon 0 fizetett összeget ad, amit a rögzítő kihagy. A recorder kódja szándékosan változatlan (fail-safe).
- **Stripe vevőegyenleg (customer balance) NEM használt a pilotban.** Nyitott pont: az `amount_paid` < `total` eset (az egyenleg csökkenti a fizetendőt) azonos devizájú (EUR) számlán nem lett lemérve; a recorder az `amount_paid`-et tekinti bruttónak. Bekapcsolás előtt le kell mérni.
- **Nem mért:** 100-nál több számla lapozása (a lapozás `limit=1`-gyel igazolt), a `stripe trigger`, éles mód.
- **Pilot előtti ellenőrzőlista:**
  - [x] A teszt-kulcs rotálva, a „Probe” tesztobjektumok a Dashboardon takarítva (Tulajdonos, kész, 2026-12-11).
  - [ ] A rotált új kulcs és a webhook secret csak az éles telepítéskor kerül be (`request_secret`, az `app.env`-be; a repóba, naplóba, chatbe soha).
  - [ ] A webhook-végpont API-verziója a Dashboardon egyezik a `STRIPE_API_VERSION`-nel.
