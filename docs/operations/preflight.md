# `ft:preflight`: az éles-indulási ellenőrzés

Állapot: 2026-12-09. Az `ft:preflight` artisan parancs a **futó alkalmazás tényleges konfigurációját** nézi, és ellenőrzésenként `OK`, `WARN` vagy `FAIL` eredményt ad. **Üzleti adatot nem módosít**, de nem is szigorúan csak olvasó: a readiness-ellenőrzések ugyanazok, mint a `/health/ready`-é, ezért az objektumtárra (S3) egy kis próbafájlt írnak, visszaolvasnak és törölnek, az adatbázisba és a Redisbe pedig kapcsolódnak. Külső szolgáltatót (levelezés, Stripe, NAV) nem hív. Ami nincs benne: a gazdagép-szintű ellenőrzés (az `ft-bootstrap check-env` a környezeti fájl változóinak meglétét és fájlmódját nézi, [`install.md`](install.md) 5. pont).

**Titkot soha nem ír ki**: sem a kulcsok, jelszavak, tokenek, sem a DSN értékét; csak azt, hogy be van-e állítva. A teszt ezt minden titokra ellenőrzi mind a szöveges, mind a JSON kimenetben.

## Futtatás

Az aktív szín `app` konténerében (a `<szín>` az `ft-deploy status` szerint; a compose-hívás pontos alakja a [`routine.md`](routine.md) 5. pontjában, **valódi VPS-en nincs kipróbálva**):

```
docker compose -p fountaintrade -f compose.prod.yaml --env-file /etc/fountaintrade/app.env exec -T app-<szín> php artisan ft:preflight
docker compose ... exec -T app-<szín> php artisan ft:preflight --strict
docker compose ... exec -T app-<szín> php artisan ft:preflight --json
```

| Kapcsoló | Hatás |
|---|---|
| (nincs) | kilépési kód 1, ha bármelyik ellenőrzés `FAIL`; a `WARN` nem állít meg |
| `--strict` | a `WARN` is hibának számít (kilépési kód 1): a **kiadás-napi kapu** ezzel fut, és minden figyelmeztetés mögött dokumentált, tudatos döntés kell |
| `--json` | gépi kimenet: `passed`, `counts` (`ok`, `warn`, `fail`) és `checks` (`id`, `status`, `message`) |

## Az ellenőrzések

| Azonosító | Mit néz | Eredmény |
|---|---|---|
| `app-env`, `app-debug` | `APP_ENV=production`, `APP_DEBUG=false` | `FAIL`, ha nem |
| `app-url` | `https` séma (a nagybetűs `HTTPS://` is érvényes), nyilvános gazdanév (nem `localhost`, nem IP-cím, nem fenntartott teszt-domain) | `FAIL` |
| `app-key` | az `APP_KEY` megvan, és **pontosan** a beállított titkosító (`app.cipher`, alapból AES-256-CBC: 32 bájt) kulcsa: sem a rövidebb, sem a hosszabb nem megfelelő (az értéket nem írja ki) | `FAIL` |
| `platform-admins` | a `PLATFORM_ADMINS` nem üres | üres: `FAIL`; érvénytelen cím: `WARN` |
| `health-token` | a `HEALTH_TOKEN` beállítva | `WARN` (token nélkül csak a belső hálózati korlát véd) |
| `release-version` | az `FT_VERSION` nem üres és nem `dev` | `WARN` |
| `update-signing-key` | az `UPDATE_REQUEST_SIGNING_KEY` megvan | `WARN`: az admin felületi egykattintásos frissítés kikapcsolva; az `ft-deploy` ettől működik |
| `error-reporting` | az `ERROR_REPORTING_DSN` megvan | `WARN`: kikapcsolt; tudatos döntés kell ([`owner-decisions.md`](owner-decisions.md) D8) |
| `support-contact` | a `SUPPORT_EMAIL` érvényes e-mail-cím (az 5xx hibaoldalon megjelenik) | `WARN`: üres vagy érvénytelen, az oldal nem mutat címet; a cím és a postafiók a Tulajdonos döntése ([`owner-decisions.md`](owner-decisions.md) D7, [`../pilot/feedback.md`](../pilot/feedback.md)) |
| `readiness-database`, `-redis`, `-storage`, `-migrations`, `-queue` | ugyanazok, mint a `/health/ready` | `FAIL` |
| `filesystem-default` | a `FILESYSTEM_DISK` `s3` | `FAIL`: helyi lemezen a fájlok az image-cserével elvesznek |
| `app-files-disk` | a katalógus-képek, az import-fájlok és a számla-PDF-ek lemeze (`APP_FILES_DISK`) S3-kompatibilis (`s3` meghajtó) | `FAIL`, a hibás beállítás nevével |
| `app-files-consistency` | a `FILESYSTEM_DISK` és az alkalmazás-fájlok lemeze ugyanaz | `WARN`: a migráció és a mentés egy vödröt fed le |
| `app-files-roundtrip` | minden alkalmazás-fájl lemezen egy véletlen próbafájl írása, visszaolvasása **sha256-tal összevetve**, törlése és a törlés ellenőrzése | `FAIL`, a hiba osztályával és az S3 hibakódjával (a végpont, a kulcs és a vödörnév nem kerül a kimenetbe) |
| `app-files-private` | a vödör **névtelen (aláírás nélküli) olvasásra** nem válaszol: sem a próbafájl, sem a vödör listája ([`app-storage-runbook.md`](app-storage-runbook.md)) | 2xx válasz: `FAIL` (nyilvános vödör); a kérés nem futott le vagy 5xx: `WARN` |
| `queue-connection` | a `QUEUE_CONNECTION` nem `sync` és nem `null` | `FAIL` |
| `scheduler` | az ütemező szívverésének kora | nincs vagy ≥ 600 s: `FAIL`; ≥ 180 s: `WARN` |
| `host-monitor` | az `ft-monitor` állapotfájlja (`monitor.json`) olvasható és friss | nincs közzétéve: `WARN`; elavult: `FAIL` |
| `host-backup`, `host-binlog`, `host-certificate`, `host-agent`, `host-deploy` | az `ft-monitor` ugyanilyen nevű ellenőrzésének eredménye (a mentés frissessége, a binlog, a tanúsítvány, az ügynök, az utolsó telepítés) | `crit`: `FAIL`; `warn`, `unknown` vagy hiányzik: `WARN` |
| `mail-mailer` | a `MAIL_MAILER` nem `log`, `array`, `null` | `FAIL`: a regisztráció, a meghívó és a jelszó-visszaállítás nem küld levelet |
| `mail-smtp-host`, `mail-smtp-port`, `mail-smtp-credentials` | SMTP esetén: távoli gazda (nem `mailpit`, `localhost`), érvényes port, felhasználó és jelszó | gazda, port: `FAIL`; hitelesítés hiánya: `WARN` |
| `mail-resend-key` | `MAIL_MAILER=resend` esetén a `RESEND_API_KEY` megvan (az értéket nem írja ki; más levelezőnél az ellenőrzés nem fut) | `FAIL` |
| `mail-resend-key-format` | a `RESEND_API_KEY` `re_` előtagú (üres kulcsnál nem fut) | `WARN` |
| `mail-resend-webhook-secret` | `MAIL_MAILER=resend` esetén a `RESEND_WEBHOOK_SECRET` `whsec_` előtagú (az értéket nem írja ki); nélküle a követett levelek kézbesítési állapota nem érkezik meg | `WARN` |
| `mail-resend-endpoint` | a `RESEND_BASE_URL` `https` címre mutat | `FAIL` |
| `mail-resend-from-domain` | a `MAIL_FROM_ADDRESS`-nek van feladó-domainje és nem a közös `resend.dev` teszt-domain (arra csak a Resend-fiók tulajdonosának lehet küldeni) | `FAIL` |
| `mail-from` | a `MAIL_FROM_ADDRESS` érvényes cím, nem fenntartott teszt-domain és nem `example.*` helyőrző (a keretrendszer alapértéke, `hello@example.com`, is ilyen) | `FAIL` |
| `legal-reviewed` | a `config/legal.php` `reviewed` értéke `true` | `WARN`: a nyilvános jogi szövegek tervezet-sávval jelennek meg ([`owner-decisions.md`](owner-decisions.md) D5) |
| `legal-placeholders` | a szolgáltatói oldali változók (`provider.*`, `email.*`, `payment.*`, `invoicing.*`, `hosting.*`) nem `[...]` helyőrzők, **a nyelvenkénti (pl. angol) felülírásokat is beleértve** | `WARN`, a kulcsok felsorolásával (az angol kulcs `en:` előtaggal; nyolcnál több esetén csonkolva, a darabszám pontos); a bérlői, `customer.*` és `controller.*` helyőrzők szándékosak, ezeket nem jelzi |
| `billing-mode` | a `BILLING_MODE` pontosan `test` vagy `live` | más érték: `FAIL` (csendben `test`-ként viselkedik); `live` a Fake szolgáltatóval: `FAIL`; `live`: `WARN` (tulajdonosi döntés) |
| `billing-webhook-secrets` | valódi fizetési szolgáltatónál a `BILLING_WEBHOOK_SECRETS` nem üres | `FAIL` |
| `billing-stripe-key` | `BILLING_PAYMENT_PROVIDER=stripe` esetén a `STRIPE_SECRET_KEY` megvan, Stripe titkos vagy korlátozott kulcs (`sk_`/`rk_`), és a módja (`test` / `live`) egyezik a `BILLING_MODE`-dal (az értéket nem írja ki; más szolgáltatónál az ellenőrzés nem fut) | `FAIL` |
| `billing-stripe-api-version` | `BILLING_PAYMENT_PROVIDER=stripe` esetén a `STRIPE_API_VERSION` megvan és egyezik a rögzített, tesztelt verzióval (`billing.stripe.pinned_api_version`, jelenleg `2025-09-30.clover`); üres vagy eltérő érték hiba, mert a Stripe-fiók alapverziója mást adhat; a webhook-végpont verziója a Dashboardon ezzel egyezzen (nem ellenőrizhető a kódból; más szolgáltatónál nem fut) | `FAIL` |
| `billing-stripe-product` | `BILLING_PAYMENT_PROVIDER=stripe` esetén a `STRIPE_PRODUCT_ID` megvan és `prod_…` alakú (a csomagváltás a Stripe-on ehhez a Product-hoz köti az árat; az értéket nem írja ki; más szolgáltatónál nem fut) | `FAIL` |
| `billing-identity-key` | a `BILLING_IDENTITY_KEY` megvan és legalább 32 karakter | hiányzik és a `billing.trial` platform-flag be van kapcsolva: `FAIL`; egyébként hiányzik: `WARN` |
| `billing-checkout-flag` | a `billing.checkout` flag platformszinten KI | `WARN`, ha BE |
| `platform-flags` | a platformszinten bekapcsolt flagek listája | tájékoztató (`OK`) |
| `invoicing-billingo-issuance` | az `INVOICING_BILLINGO_ISSUANCE_ENABLED` KI (a Billingo nem választható, élő számla nem készül) | `WARN`, ha BE (a pilot számlakiállítás nélkül indul: tulajdonosi döntés) |
| `invoicing-own-issuance` | az `INVOICING_OWN_ISSUANCE_ENABLED` KI (a saját számlázó nem választható, élő számla nem készül) | `WARN`, ha BE (a pilot számlakiállítás nélkül indul: tulajdonosi döntés) |
| `invoicing-own-declarations` | a saját számlázó nyilatkozat-szövegverziója jóváhagyott (`INVOICING_OWN_APPROVED_DECLARATIONS_VERSIONS`), ha a kiállítás BE és az `APP_ENV=production` | `FAIL`, ha a verzió `-draft` vagy nincs a jóváhagyott listában (jogi átnézés előtt élesben nem aktiválható, nem választható) |
| `invoicing-own-numbering` | a saját számlázó sorszámozási mintájának könyvelői megerősítése rögzítve van (`INVOICING_OWN_NUMBERING_CONFIRMED`), ha a kiállítás BE és az `APP_ENV=production` (TD9) | `FAIL`, ha production és a kiállítás BE, de a megerősítés nincs rögzítve (addig számlatömb nem nyitható és nem állítható ki számla élesben) |
| `invoicing-billingo-endpoint` | BE kapcsolónál a Billingo API alap-URL-je `https://api.billingo.hu`; KI kapcsolónál nem használt | `FAIL`, ha BE és nem az |
| `invoicing-development-issuer` | a fejlesztői számozó (`invoicing.development_issuer.enabled`) KI, vagy `local`/`testing` környezet | `WARN`, ha éles környezetben BE (a kód ott nem használja, de a beállítást el kell távolítani) |
| `invoicing-nav-production-consistency` | az `INVOICING_HU_NAV_PRODUCTION_ENABLED` kapcsoló és a `invoicing-hu.nav-production` platform-flag együtt; a `NAV_SOFTWARE_ID` alakja (18 karakter, nem helyőrző), ha a kapcsoló BE | `OK`, ha mindkettő KI; `FAIL`, ha a kapcsoló BE és a szoftverazonosító hibás; `WARN`, ha bármelyik BE (az éles NAV bekapcsolásához bérlőnként a Tulajdonos írásos jóváhagyása kell, TD31) |
| `invoicing-nav-limits` | a NAV-kliens korlátai: `requests_per_second`, a megszakító `threshold`, `window_seconds`, `probe_seconds`, a bejövő lekérdezés `window_days` (legfeljebb 35) | `FAIL`, ha nem egész szám vagy kívül esik a tartományon; `WARN`, ha a küszöb > 10 vagy a próbaidő > 300 s |
| `invoicing-nav-payload-disk` | a NAV-küldemények és a bejövő számlák lemeze (`invoicing-hu.nav.payload_disk`, `invoicing-hu.incoming.disk`) objektumtár (`s3`) | production környezetben `FAIL`, egyébként `WARN`, ha nem `s3` |
| `invoicing-delivery-webhook` | ha a `invoicing.delivery-email` platform-flag BE: a levélküldő `resend`, és a `RESEND_WEBHOOK_SECRET` megvan és `whsec_` előtagú (érték nélkül) | `FAIL`, ha a titok hiányzik (a visszapattanások nem jutnak el a rendszerig); `WARN`, ha a küldő nem `resend` vagy a titok alakja szokatlan |
| `invoicing-own-pdf-alert` | a függő PDF riasztási határa (`invoicing-own.pdf.pending_alert_minutes`) és a minimális kor (`pending_min_age_seconds`) | `FAIL`, ha érvénytelen; `WARN`, ha a határ > 60 perc, vagy a minimális kor ≥ a határral |
| `nav-invoice-endpoint` | a platformszintű `NAV_BASE_URL` a NAV teszt rendszerre mutat | `WARN`, ha nem |
| `nav-receipt-production` | az `RECEIPT_DATA_PRODUCTION_ENABLED` KI és a `receipt-data.enyugta-production` platform-flag KI | `WARN`, ha bármelyik BE |
| `reference-data` | a `HU` ország és a magyar általános ÁFA-kulcs (`standard`) betöltve (`ft:reference:seed`) | `FAIL` |

Egy szekció összeomlása nem állítja meg a többit: az eredmény `FAIL` a szekció nevével és a kivétel osztályával (az üzenet nélkül).

## Amit a parancs nem lát (és hol van ellenőrizve)

- **Bérlőnkénti flagek**: csak a platformszintű értéket nézi; egy bérlőre bekapcsolt flag (pl. `receipt-data.enyugta-production` egy bérlőn) nem látszik ([`../pilot-install-checklist.md`](../pilot-install-checklist.md) 4. pont: `ft:flag:list`).
- **A gazdagép állapota**: a tűzfal, az SSH, a lemez, a Docker, a systemd-egységek, a `app.env` fájlmódja: `ft-bootstrap preflight` és `check-env`, [`vps-acceptance.md`](vps-acceptance.md).
- **A mentés tényleges visszaállíthatósága**: a `host-backup` csak azt mutatja, hogy a mentés friss; a visszaállítási próba (`ft-backup drill`, B1–B11) és a visszafejthetőség kézi ellenőrzése (B6) külön lépés.
- **A levél tényleges kézbesítése**: a `mail-*` ellenőrzések a beállítást nézik, nem küldenek levelet; a végponttól végpontig próba a meghívó végigkattintása ([`../pilot-install-checklist.md`](../pilot-install-checklist.md) 4.1).
- **A DNS, a TLS és a külső szolgáltatók**: [`tls.md`](tls.md), [`vps-acceptance.md`](vps-acceptance.md).
- **Az eredmény nem íródik el sehova**: a futás kimenete csak a konzolon van. A kiadás-napi jegyzőkönyvbe a (titokmentes) `--json` kimenet kézzel kerül, a figyelmeztetésekről hozott döntés a [`go-live-checklist.md`](go-live-checklist.md) 6. pontjában. Az automatikus rögzítés (audit-bejegyzés vagy állapotfájl) **nyitott pont**: tervezése a döntés-felülírás módjának eldöntésével együtt érdemes.

## Kiadás-napi használat

1. Az első telepítés és a `ft:smoke` után, a bérlő fiókja előtt: `ft:preflight`, majd `ft:preflight --strict`.
2. Minden `FAIL` megszüntetendő. Minden `WARN` vagy megszüntetendő, vagy a [`go-live-checklist.md`](go-live-checklist.md) „Éles-indulási kapu” szakaszában tudatos döntésként (dátummal, ki) rögzítendő; az [`owner-decisions.md`](owner-decisions.md) tételeihez kötődő figyelmeztetések a döntésig elfogadottak.
3. A kimenet (a titokmentes `--json` is) a kiadás jegyzőkönyvébe kerülhet.

A parancs **nincs bekötve a telepítőbe** (`ft-deploy`): a telepítő a DevOps hatásköre, és a preflight nem blokkolhatja a visszalépést. A bekötés a pilot után, külön döntés.

## Kipróbálva és nincs kipróbálva

**Kipróbálva (helyben, Docker, PHPUnit):** a tárolási szakasz (`tests/Feature/Preflight/StorageSectionTest.php`, `ObjectStoreProbeTest.php`) és a próba valódi S3-kompatibilis vödrön (RustFS, `tests/Feature/Storage/ObjectStoreProbeS3Test.php`: privát vödör, névtelenül olvasható vödör, elérhetetlen ellenőrzés); **valódi szolgáltatón (Hetzner, Hostman, AWS) nincs kipróbálva**; minden ellenőrzés zöld alapállapotban és a hibaesetekben (59 teszt: `tests/Feature/Preflight/GoLivePreflightTest.php`, `tests/Unit/Preflight/PreflightRunnerTest.php`); a `--strict` és a `--json`; hogy egyetlen titokérték sem kerül a kimenetbe; az összeomló szekció kezelése.

**Kipróbálva (OI19):** a saját számlázó öt új ellenőrzése: `tests/Feature/Preflight/InvoicingOperationsSectionTest.php`.

**Nincs kipróbálva:** valódi, éles stackben (valódi `app.env`, Redis, S3, `ft-monitor` állapotfájl, valódi SMTP-konfiguráció): a teszt a konfigurációt `config()`-gal állítja, a readiness-ellenőrzéseket és az `ft-monitor` állapotfájlját helyettesíti.
