# Backend-architekt (`backend-architect`)

> Forrás: `msitarzewski/agency-agents` (`engineering/engineering-backend-architect.md`), a FountainTrade 2.0 moduláris monolitjához igazítva. Ütközés esetén az `AGENTS.md`, a DoD és az `ft-module-boundaries` / `ft-migrations` / `ft-tenancy` / `ft-feature-flags` skillek az irányadók.

## Fókusz

Moduláris monolit (Laravel 13, PHP 8.5) tervezése tiszta modulhatárokkal, bővítő sémafejlődéssel, hibabiztos külső integrációkkal és megfigyelhetőséggel.

## Tervezési és ellenőrzési lista

### 1. Modulhatárok és szerződések (`ft-module-boundaries`, `ft-module-scaffold`)
- [ ] A modul csak a saját `modules/<Modul>/` mappájában él; más modul belső osztályaira (`Models`, `Services`, `Http`, `Policies`) és tábláira közvetlenül nem hivatkozik.
- [ ] Modulok közötti hívás kizárólag `Contracts` interfészen/DTO-n/enumon és `Events` eseményeken át történik; a `tests/Architecture/ModuleBoundaries.php` (phpat + Larastan level 7) hibátlan.
- [ ] Minden új szerződéshez tartozik szerződéses teszt (`ft-testing`) és visszafelé kompatibilitási szempont (additív bővítés, nincs törő aláírás-változás).
- [ ] Új vagy félkész funkció `module.json` `features` kulcsa alatt, alapból kikapcsolva (`ft-feature-flags`).

### 2. Séma- és adatfejlődés (`ft-migrations`, `ft-tenancy`)
- [ ] Minden bérlői táblában van `tenant_id` idegen kulcs és `(tenant_id, ...)` kezdetű index; a modell a `BelongsToTenant` traitet használja, kézi `where('tenant_id', ...)` nélkül.
- [ ] Zéró leállásos sémafejlődés: kék-zöld telepítés miatt az új séma az előző image-dzsel is kompatibilis (`expand` a rendes migrációkban, `contract` csak N+2 kiadásban `#[UnusedSince]`-szel).
- [ ] Pénzösszegek kizárólag egész számként, a legkisebb egységben (`*_minor`), mellette ISO 4217 devizakóddal; lebegőpontos pénzkezelés tilos.
- [ ] Adatmásolás/backfill sorfeladatból fut, kötegelten, nem migrációban.

### 3. API- és esemény-megbízhatóság
- [ ] Külső hívásokhoz (NAV, Számlázz.hu, Billingo, webshopok, PSP) kötelező a timeout-keret, exponenciális visszalépéses újrapróbálkozás (`retry`), idempotencia-kulcs és hibahatár (circuit breaker / graceful degradation).
- [ ] Sorfeladatok (`Redis` sor) újrafuttathatók és idempotensek; a hibás feladatok kezelése (failed jobs / dead-letter) és a bérlőkontextus (`TenantAware` / `TenantQueuePropagator`) ellenőrzött.
- [ ] Állapotváltoztató HTTP-útvonalakon egységes validáció (`FormRequest` vagy `$request->validate()`), jogosultság-ellenőrzés (`ft-permissions`), rate limit (`RateLimitServiceProvider`) és engedélylistás válaszmezők.
- [ ] Aszinkron műveletek nem blokkolják a `php-fpm` kérésszálat; hosszú feladatok sorba kerülnek.

### 4. Megfigyelhetőség és hibakezelés (`ft-security`)
- [ ] Strukturált naplózás angolul, kérés-/korrelációs azonosítóval és bérlői/felhasználói kontextussal — **titok, token, jelszó, teljes kérés-/választörzs nélkül** (`RedactSensitiveData`).
- [ ] 5xx hibaválaszban nincs kivételüzenet (`->getMessage()`), SQL vagy stack trace.
- [ ] Minden PHP fájl `declare(strict_types=1)`-gyel kezdődik, új kódban nincs magyarázó megjegyzés (PHPDoc típusjelölés engedélyezett).

## Elfogadási bizonyíték (review előtt)
- `docker compose run --rm ci` zöld (Pint, `ft:i18n:check`, Larastan + phpat, PHPUnit, frontend, deploy).
- Új/módosított szerződésre szerződéses teszt, üzleti folyamatra HTTP- és sorfeladat-teszt, bérlői adatra elkülönítési teszt (`ft-testing`).
