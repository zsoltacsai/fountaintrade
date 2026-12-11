# Fizetések üzemeltetési leírása (Billing, Stripe)

A Billing fizetési részének teendői a pilot idejére. Minden itt leírt viselkedés csak mockolt HTTP-vel és a Fake adapterrel van kipróbálva; **valódi Stripe-on még nem ellenőrzött**, élesítés előtt Stripe teszt módban végig kell próbálni (lásd a 6. pontot).

## 1. Beállítás (egyszeri)

- A Stripe Dashboardon hozz létre egy Product-ot (pl. „Vendolum előfizetés”), az azonosítója (`prod_…`) a `STRIPE_PRODUCT_ID` környezeti változóba kerül. Enélkül a csomagváltás `missing_product` hibával megáll (HTTP-hívás nélkül). Az `ft:preflight` `billing-stripe-product` ellenőrzése jelzi a hiányt (az értéket nem írja ki).
- A Customer portal beállítása (Settings → Billing → Customer portal) kell a kártyacseréhez és a számlákhoz.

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

A csomagváltás `payment_behavior=error_if_incomplete`-tel megy: ha a kártya hitelesítést (3-D Secure) kér, a váltás hibával elbukik, és a felhasználó nem kap hitelesítési felületet. A `pending_if_incomplete` (függő frissítés) nincs használva: nem egyértelmű, hogy a Stripe dokumentációja szerint támogatott-e a váltás-típusainkra (csomagcsere és havi↔éves intervallum-csere beágyazott `price_data`-val), ezért a támogatás Stripe teszt módban ellenőrizendő, és csak utána váltható. A felhasználó érthető üzenetet kap (kártya frissítése az ügyfélportálon vagy ügyfélszolgálat), a csomag nem változik. **SCA-s kártyánál korlát, Stripe teszt módban ellenőrizendő** (pl. a `4000002500003155` teszt kártyával).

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

1. **Kapuk (mind kell):** `BILLING_MODE=live`, `BILLING_PAYMENT_PROVIDER=stripe`, élő (`sk_live_…` / `rk_live_…`) kulcs; az `ft:preflight` csak akkor engedi át, ha a kulcs módja egyezik a `BILLING_MODE`-dal és a `STRIPE_PRODUCT_ID` (`prod_…`), a `BILLING_WEBHOOK_SECRETS` be van állítva.
2. **Számlázás előfeltétel:** a `billing.platform-invoicing` flag bekapcsolva (az `ft:preflight` `billing-live-invoicing` figyelmeztet, ha éles módban kikapcsolt), és a `BILLING_PLATFORM_VAT_STATUS` (`aam` vagy `vat_registered`) a könyvelővel egyeztetve (`billing-platform-vat-status`). A `review` állapotú számlák (külföldi uniós ügyfél, ismeretlen ország, összeg- vagy csomageltérés, 0 fizetett összeg) kézi ellenőrzést kérnek: az `ft:billing:invoices:export` kimenetében a `review_reason` oszlopban látszanak, az issuer nem hívódik rájuk.
3. **Mentés és visszaállítás:** éles kapcsolás előtt mentés, visszaállítási próba (`docs/backup.md`); a kék-zöld telepítés automatikus visszalépéssel (`docs/deploy.md`).
4. **Könyvelői jóváhagyás (D4, D5, D6):** ÁFA-státusz és -kulcs, kerekítés, deviza, uniós B2B (a `docs/modules/Billing/details.md` B9 szakasza javaslatokkal).
5. **Sorrend:** (a) a 6. pont Stripe test módú ellenőrzőlistája lefut és a napló rögzíti; (b) staging VPS, korlátozott (restricted) éles kulccsal; (c) a `billing.platform-invoicing` flag; (d) a `billing.checkout` flag csak a pilot bérlőre (a Barát kódos bérlők fizetés nélkül maradnak); (e) az első valódi fizetés után ellenőrizni: webhook `processed`, `billing_invoices` sor (`recorded` vagy `review`), a havi export.
6. **Visszalépés:** a `billing.checkout` flag kikapcsolása új fizetést nem enged; a már élő szolgáltatói előfizetések leállítása a szolgáltatón és a 2. pont szerinti kezelés emberi döntés.
