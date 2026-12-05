---
name: ft-security
description: "FountainTrade: biztonsági invariánsok (az 1.x tanulságai és a terv 4., 20., 23. pontja): jogosultság minden kérésen, CSRF, XSS, bemenet-ellenőrzés, titok nem kerül naplóba, válaszba vagy a tárba, a belső hiba részletei nem mennek a kliensnek, és az ügynök nem olvassa ki a .env-et és a titkokat. Használd minden vezérlő, űrlap, API-válasz, naplózás, fájlkezelés, külső integráció és titok kezelésekor, valamint biztonsági átnézésnél."
---

# Biztonsági invariánsok

Ezek kötelezők; ha egy feladat ezek megszegését kérné, állj meg, és jelezd. A forrás a terv 4. pontja („Megmaradó biztonsági elvek az 1.x-ből”), a 20. pont (külső skillek kizárási szabálya) és a 23. pont (az 1.x tanulságai).

## Hozzáférés

- Minden kérés felhasználóhoz kötött; nincs „engedékeny” kapu (az 1.x-ben a PIN-es dolgozó nélküli admin-kapu ilyen volt, ez megszűnik).
- Minden műveletnél szerveroldali jogosultság-ellenőrzés (Gate vagy Policy, a modul `module.json` `permissions` kulcsaival; a minta és a mátrix: `ft-permissions`). A felület elrejtése nem jogosultság-ellenőrzés.
- A bérlőt a munkamenet adja, nem a kliens (`ft-tenancy`).
- Rate limit a belépésen, a jelszó-visszaállításon, a regisztráción, a kasszás PIN-en és az API-n (lásd „Rate limit”).

## Rate limit

Minden elnevezett limiter az `app/Providers/RateLimitServiceProvider.php`-ban van, a háttér az alapértelmezett cache-tár (élesben Redis, tesztben `array`).

| Limiter | Kulcs és korlát | Hol |
|---|---|---|
| `login` | e-mail + IP: 5/perc; IP: 20/perc | Fortify `login.store` (`fortify.limiters.login`) |
| `two-factor`, `passkeys` | a Fortify alapján | Fortify |
| `password-reset` | e-mail + IP: 3/perc; IP: 20/óra | `password.email`, `password.update` |
| `registration` | IP: 10/óra | `register.store` |
| `api` | felhasználó, ennek hiányában IP: 60/perc; az 1. szakaszban bérlői kulcs | jövőbeli API-útvonalak: `throttle:api` |
| `pos-pin` | felhasználó vagy IP: 5/perc; később a párosított eszköz | a kasszás PIN-útvonal: `throttle:pos-pin` |
| `tenant-switch` | felhasználó, ennek hiányában IP: 10/perc | bérlőváltás (`core.tenants.switch`) |

- Új limiter: `RateLimiter::for()` a providerben, teszttel (`tests/Feature/Security/RateLimitTest.php`: a limit után 429, a törzsben csak `message`).
- Saját útvonalon `->middleware('throttle:<név>')`. Fortify-útvonalra (amelyet nem mi regisztrálunk) a `RateLimitServiceProvider::ROUTE_LIMITERS` térkép tesz limitert (`bootstrap/app.php`, `withRouting(then:)`); ha az útvonalnév megszűnik, az alkalmazás nem indul.

## CSRF és munkamenet

- Az állapotváltoztató kérések a `web` middleware-csoport CSRF-védelme alatt futnak; kivételt ne vegyél fel, kivéve aláírás-ellenőrzött webhookot (pl. Stripe), saját teszttel. A `tests/Feature/Security/CsrfProtectionTest.php` minden `POST`/`PUT`/`PATCH`/`DELETE` webes útvonalat token nélkül meghív, és 419-et vár; új útvonal ezért automatikusan bekerül.
- Állapotot `GET` kérés nem változtat.
- A munkamenet-süti `SameSite=Lax` (a `config/session.php` alapértéke; döntve 2026-11-28), `HttpOnly`; élesben `SESSION_SECURE_COOKIE=true`. A boot-ellenőrzés `production` alatt csak `lax` vagy `strict` értéket enged (a `none`-t és a hiányzó értéket nem), és a Secure sütit is kikényszeríti.
- Miért Lax: két réteg véd. A CSRF token minden állapotváltoztató kérésen kötelező, a Lax süti pedig más oldalról érkező `POST`-ra, `iframe`-be és háttérkérésre nem megy el. A Strict nem használható, mert a más oldalról érkező navigációnál (levélben kapott link, Stripe/PayPal visszatérés, OAuth-callback) sem küldi a sütit. Kipróbálva: Strict mellett a levelezőből kattintott e-mail-megerősítő link nem erősített meg, és a belépett felhasználót kiléptette. Lax mellett a belépett felhasználó megerősít és belépve marad, a kilépett belépés után megerősít, a jelszó-visszaállító link működik.
- Mivel a Lax süti más oldalról érkező `GET`-tel elmegy, állapotot `GET` útvonal soha nem változtathat (az aláírt megerősítő link a kivétel, a `signed` middleware-rel).

## Biztonsági fejlécek

- `app/Http/Middleware/AddSecurityHeaders.php` (globális middleware): `Content-Security-Policy` kérésenkénti nonce-szal (`Vite::useCspNonce()`), `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`; `Strict-Transport-Security` csak HTTPS-kérésen.
- `script-src`: `'self'` és a nonce, `'unsafe-inline'` és `'unsafe-eval'` nincs. Inline `<script>` csak `nonce="{{ Vite::cspNonce() }}"`-szal. `style-src` megengedi az inline stílust (Vue- és Reka-stílusok, a Laravel hibaoldalai).
- Ha fut a Vite dev szerver (`public/hot`), a forrása a `script-src`, `style-src`, `img-src`, `font-src` és `connect-src` (ws is) listába kerül; élesben nem.
- Külső forrás (CDN, fizetési oldal, térkép) csak a middleware bővítésével és teszttel kerülhet be. Kamera kell majd a vonalkód-olvasáshoz: akkor a `Permissions-Policy` `camera=(self)`.
- Az nginx csak a `/build/` statikus fájlokra tesz `nosniff`-et, a többit az alkalmazás adja. A `fastcgi_buffer_size 32k` kell, mert a `Link` preload-fejléc és a CSP együtt meghaladja az alapértelmezett 4 KB-ot (502-t okozott).

## XSS

- Blade-ben `{{ }}`; `{!! !!}` felhasználói vagy külső adattal tilos.
- Vue-ban `v-html` felhasználói vagy külső adattal tilos; ha HTML-t kell megjeleníteni, szerveroldalon engedélylistás tisztítással.
- Külső rendszerből (webshop, marketplace, import) érkező szöveg is felhasználói adatnak számít.

## Bemenet-ellenőrzés

- Minden bemenet `FormRequest`-tel vagy `$request->validate()`-tel, típusra, hosszra és engedélylistára (`Rule::in`, `Rule::enum`).
- Tömeges értékadáshoz csak `$request->validated()`; `$request->all()` modellbe tilos. A modellben explicit `$fillable`.
- SQL csak paraméterkötéssel (Eloquent, query builder); `DB::raw`/`whereRaw` csak állandó szöveggel vagy kötött paraméterrel.
- Fájlútba, `include`-ba, parancssorba felhasználói bemenet nem kerül; feltöltésnél MIME- és méretellenőrzés, a fájlnevet a rendszer adja, a hely `tenants/{id}/...` az `s3` lemezen.

## Titkok

- Titok csak környezeti változóból jön, a kódban `config()`-on át (az `env()` csak a `config/` fájlokban). Titok nem kerül a tárba, a naplóba, a kivételüzenetbe, az API-válaszba, az Inertia-propba, a commitba, a PR-be vagy az `AGENTS.md`-be.
- Bérlőnkénti titok (Számlázz.hu, Billingo, NAV, WooCommerce, AI kulcs): `encrypted` cast, a modellben `$hidden`, és a válaszban legfeljebb a megléte jelenik meg („be van állítva”).
- Az `APP_KEY` mit titkosít, és hogyan rotálható (előző kulcsok, a kulcstól függő HMAC-ek, passkey): [`docs/app-key-rotation.md`](../../../docs/app-key-rotation.md).
- Érzékeny paraméter: `#[\SensitiveParameter]`. Naplóba azonosító és esemény kerül, jelszó, token, kulcs, teljes kérés- vagy választörzs nem.
- A nyugta-QR titkos tokenje nem kerül lista- vagy részlet-válaszba.
- A válaszban mezők engedélylistával (API Resource vagy explicit tömb), nem a teljes modell.

### Új titok felvétele

1. A `.env.example`-be példaértékkel (soha nem valódival), élesre a `compose.prod.yaml` `environment` listájába `${NÉV:?…}` alakban.
2. A `config/<fájl>.php`-ban `env('NÉV')`; a kódban `config('…')`.
3. A neve tartalmazza a `PASSWORD`, `SECRET`, `TOKEN`, `KEY`, `CREDENTIAL` vagy `DSN` szót (és ne `_ID`-re végződjön), és legalább 6 karakter: akkor az **értéke** minden naplóbejegyzésből kitakarva kerül ki (`logging.redaction.env_pattern`). Ha a név más, bővítsd a mintát.

### Naplószűrő

- `app/Logging/RedactSensitiveData.php` (tap, minden csatornán a `config/logging.php`-ban; teszt ellenőrzi, hogy egy csatorna sem maradhat ki), `RedactSensitiveDataProcessor` (Monolog-processzor), `SensitiveDataRedactor` (a szabályok).
- Kitakarja (`[REDACTED]`): a kontextus és az `extra` érzékeny kulcsait bármilyen mélységben (`logging.redaction.keys`: `password`, `secret`, `token`, `api_key`, `authorization`, `cookie`, `session`, `pin`, `private_key`, `recovery_codes`, `credentials`, `signature`; szóelem-egyezés, pl. `client_secret`, `pos_pin`, `X-XSRF-TOKEN`, de `shipping` nem); az üzenetben és minden szövegben a `kulcs=érték`, `"kulcs":"érték"`, `kulcs: érték` párokat, a `Bearer`/`Basic` tokent, a JWT-t, a bcrypt/argon hash-t, az URL-be írt jelszót és a környezeti titkok értékét. A kivételt (`exception` kontextus) osztály, kitakart üzenet, fájl:sor és kitakart trace formában írja ki, az előző kivételekkel együtt.
- A szűrő nem tud kitalálni egy tetszőleges, mintázat nélküli titkot: ami nem környezeti változóból jön és nem kulcs–érték alakú, azt ne írd naplóba.

## Hibaválasz

- A belső hiba részletei (kivételüzenet, SQL, fájlút, stack trace, konfiguráció) nem mennek a kliensnek. Élesben `APP_DEBUG=false`; a `ProductionConfigurationGuard` (`app/Security`, az `AppServiceProvider` bootjában) `production` környezetben `APP_DEBUG=true` vagy nem biztonságos munkamenet-süti esetén `InsecureConfiguration` kivétellel megállítja az indulást.
- Központi hibakezelő, `bootstrap/app.php` `withExceptions`:
  - `ConcealInternalErrors` (`app/Exceptions`): ha `app.debug` hamis és a státusz ≥ 500 (kivéve az 503-as karbantartást), a válasz JSON-ban `{"message", "reference"}`, HTML-ben és Inertia-kérésnél a közös, márkázott `resources/views/errors/page.blade.php` (Vite és adatbázis nélkül). Az üzenet fordított (`errors.server`, `lang/en.json`, `lang/hu.json`).
  - `RenderClientErrors` + `ErrorPage` (`app/Exceptions`): a 401, 403, 404, 410, 419, 429 és 503 HTML-válasz (debug módban is) ugyanazt a `errors/page.blade.php` oldalt kapja: Vendolum márka, en/hu szöveg (`errors.page.*`), a nyelv a kérésből (ha a `web` middleware nem futott, a `LocaleResolver`-ből), 429-nél és 503-nál a `Retry-After` alapján „Próbáld újra X másodperc múlva”, a fejléc megmarad. A kivétel üzenete csak a 403 és 410 oldalon jelenik meg (a szándékos, fordított `abort(403|410, __(...))`), a Laravel alapértelmezett „This action is unauthorized.” szövege és minden más státusz üzenete nem. JSON-kérés változatlan. Inertia-kérés 429-nél (ReceiptData NAV-gombok és minden `throttle`-os Inertia-útvonal) nem a nyers párbeszédablakot kapja, hanem visszairányítást fordított `error` toasttal (`Inertia::flash('toast', ...)`).
  - Új státusz vagy szöveg: az `ErrorPage::TEXTS` térképbe és mindkét nyelvi fájlba (`errors.page.<státusz>.title|message`); a tesztje a `tests/Feature/Security/ClientErrorPagesTest.php`.
  - `ErrorReference`: kivételenként egy ULID; az `ExceptionReportContext` ugyanezt `error_reference` néven a naplóba írja, a kérés metódusával, útvonalával, útvonalnevével és a bemenet **kulcsaival** (értékek nélkül).
  - Az 5xx `HttpException` (pl. `abort(500)`) is naplózódik; a 4xx és az 503 nem.
  - `dontFlash`: `App\Security\SensitiveInput::DONT_FLASH` (jelszavak, `pin`, `code`, `recovery_code`, `token`, `secret`, `api_key`); új érzékeny mezőnél bővítsd.
- A 422 (validáció) és a JSON-válaszok a Laravel alapválaszai; a 403 és 410 oldalon az `abort(4xx, 'üzenet')` üzenete kimegy, ezért abba belső adat nem kerülhet.
- `$e->getMessage()`-t ne adj vissza a kliensnek helyi `catch`-ből sem (az 1.x-ben így szivárgott érzékeny adat, a terv 23. pontja). A kliens általános, fordított üzenetet kap; a kivételt `report($e)`-vel naplózd.
- Teszt (`tests/Feature/Security/ErrorResponseTest.php`): `QueryException`, útvonalat és titkot tartalmazó `RuntimeException` és `abort(500)` JSON-, HTML- és Inertia-kérésre; a válaszban nincs SQL, útvonal, osztálynév, trace vagy titok, a hivatkozás megvan a naplóban, a titok nincs.

## Amit a tesztek tiltanak

- `tests/Unit/Architecture/SourceHygieneTest.php` (tokenelemzés az `app`, `bootstrap`, `config`, `database`, `routes`, `modules`, `loadtest`, `tests` alatt):
  - `dd`, `ddd`, `dump`, `ray`, `var_dump` hívás (metódusként is, pl. `->dump()`);
  - `env()` a `config/` mappán kívül (ezt a Larastan `noEnvCallsOutsideOfConfig` szabálya is jelzi);
  - `->getMessage()` a HTTP-rétegben (`app/Http`, `routes`, `modules/*/src/Http`, `modules/*/routes`, `loadtest` útvonalai).
- Új útvonal: ha állapotot változtat, a CSRF-teszt magától lefedi; ha belépés, kód vagy PIN, kapjon limitert és 429-tesztet; a válasza mezőit engedélylistával add.

## Külső rendszerek

- NAV, Számlázz.hu, Billingo, WooCommerce és társai tesztmódban/sandboxban, amíg a tulajdonos másként nem dönt (a terv 26. pontja). Tesztben `Http::fake()` és `Http::preventStrayRequests()`.
- Valódi éles kulccsal ügynök nem dolgozik.

## Az ügynök szabályai

- A `.env`, `.env.*` (kivéve `.env.example`), `auth.json`, a runner `state` volume-ja, a tokenek és kulcsok tartalmát **nem olvasod ki és nem írod ki** (sem `cat`-tel, sem Boost MCP-eszközzel, sem a naplóba vagy a jelentésbe). Ha egy beállítás értéke kell, a tulajdonostól kérdezd; a példaértékek a `.env.example`-ben vannak.
- Tokent a `docs/ci-runner.md` mintájára csak környezeti változóban adsz tovább, parancssorban, fájlban vagy a tárban nem.
- A Boost MCP adatbázis- és naplóeszközeit csak a helyi fejlesztői környezetben használod, élesben nem (a Boost dev-függőség).
- Új Composer- vagy npm-csomag előtt nézd meg a licencét és a biztonsági figyelmeztetést (a `composer require` kiírja). Külső skill csak a terv 20. pontja szerint, a „Kizárva” listán szereplők (pl. `laravel-multi-tenancy`, `laravel-specialist`, `legacy-modernizer`, `laravel-internationalization-and-translation`, `release-manager`, `google-merchant-feed`, `shopify-admin`) semmilyen formában nem.
- Biztonsági átnézéshez a Claude Code beépített `security-review` skillje is használható.
