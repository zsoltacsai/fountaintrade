---
name: ft-security
description: "FountainTrade: biztonsági invariánsok (az 1.x tanulságai és a terv 4., 20., 23. pontja): jogosultság minden kérésen, CSRF, XSS, bemenet-ellenőrzés, titok nem kerül naplóba, válaszba vagy a tárba, a belső hiba részletei nem mennek a kliensnek, és az ügynök nem olvassa ki a .env-et és a titkokat. Használd minden vezérlő, űrlap, API-válasz, naplózás, fájlkezelés, külső integráció és titok kezelésekor, valamint biztonsági átnézésnél."
---

# Biztonsági invariánsok

Ezek kötelezők; ha egy feladat ezek megszegését kérné, állj meg, és jelezd. A forrás a terv 4. pontja („Megmaradó biztonsági elvek az 1.x-ből”), a 20. pont (külső skillek kizárási szabálya) és a 23. pont (az 1.x tanulságai).

## Hozzáférés

- Minden kérés felhasználóhoz kötött; nincs „engedékeny” kapu (az 1.x-ben a PIN-es dolgozó nélküli admin-kapu ilyen volt, ez megszűnik).
- Minden műveletnél szerveroldali jogosultság-ellenőrzés (Policy vagy Gate, a modul `module.json` `permissions` kulcsaival). A felület elrejtése nem jogosultság-ellenőrzés.
- A bérlőt a munkamenet adja, nem a kliens (`ft-tenancy`).
- Rate limit a belépésen, a jelszó-visszaállításon, a kasszás PIN-en és az API-n (`RateLimiter`, `throttle` middleware).

## CSRF és munkamenet

- Az állapotváltoztató kérések a `web` middleware-csoport CSRF-védelme alatt futnak; kivételt ne vegyél fel, kivéve aláírás-ellenőrzött webhookot (pl. Stripe), saját teszttel.
- Állapotot `GET` kérés nem változtat.
- A terv szerint a süti `SameSite=Strict`; a mostani `config/session.php` alapértéke `lax` (`SESSION_SAME_SITE`), a váltás az 0.10 feladat része. Élesben `SESSION_SECURE_COOKIE=true`.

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
- Érzékeny paraméter: `#[\SensitiveParameter]`. Naplóba azonosító és esemény kerül, jelszó, token, kulcs, teljes kérés- vagy választörzs nem.
- A nyugta-QR titkos tokenje nem kerül lista- vagy részlet-válaszba.
- A válaszban mezők engedélylistával (API Resource vagy explicit tömb), nem a teljes modell.

## Hibaválasz

- A belső hiba részletei (kivételüzenet, SQL, fájlút, stack trace, konfiguráció) nem mennek a kliensnek. Élesben `APP_DEBUG=false` (a `compose.prod.yaml` így állítja).
- `$e->getMessage()`-t ne adj vissza a kliensnek helyi `catch`-ből sem (az 1.x-ben így szivárgott érzékeny adat, a terv 23. pontja); a hibakezelés központi (`bootstrap/app.php` `withExceptions`), a kliens általános, fordított üzenetet kap.
- Teszt ellenőrizze, hogy a hibaválaszban nincs SQL, útvonal vagy titok.

## Külső rendszerek

- NAV, Számlázz.hu, Billingo, WooCommerce és társai tesztmódban/sandboxban, amíg a tulajdonos másként nem dönt (a terv 26. pontja). Tesztben `Http::fake()` és `Http::preventStrayRequests()`.
- Valódi éles kulccsal ügynök nem dolgozik.

## Az ügynök szabályai

- A `.env`, `.env.*` (kivéve `.env.example`), `auth.json`, a runner `state` volume-ja, a tokenek és kulcsok tartalmát **nem olvasod ki és nem írod ki** (sem `cat`-tel, sem Boost MCP-eszközzel, sem a naplóba vagy a jelentésbe). Ha egy beállítás értéke kell, a tulajdonostól kérdezd; a példaértékek a `.env.example`-ben vannak.
- Tokent a `docs/ci-runner.md` mintájára csak környezeti változóban adsz tovább, parancssorban, fájlban vagy a tárban nem.
- A Boost MCP adatbázis- és naplóeszközeit csak a helyi fejlesztői környezetben használod, élesben nem (a Boost dev-függőség).
- Új Composer- vagy npm-csomag előtt nézd meg a licencét és a biztonsági figyelmeztetést (a `composer require` kiírja). Külső skill csak a terv 20. pontja szerint, a „Kizárva” listán szereplők (pl. `laravel-multi-tenancy`, `laravel-specialist`, `legacy-modernizer`, `laravel-internationalization-and-translation`, `release-manager`, `google-merchant-feed`, `shopify-admin`) semmilyen formában nem.
- Biztonsági átnézéshez a Claude Code beépített `security-review` skillje is használható.
