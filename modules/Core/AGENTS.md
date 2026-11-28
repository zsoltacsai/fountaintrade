# Core modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Core modulra vonatkozik.

## Felelős

- Ügynök: **Core** (a `Contracts`, a közös események és a modul-leíró változtatása az **Architekt** feladata, lásd a terv 20. pontját).
- Ág: `module/core/<feladat>`, saját worktree-ben.

## Cél

A rendszer magja: bérlő, felhasználó, szerepkör és jogosultság, belépés (kasszán gyors PIN), Entitlements (csomag szerinti modul- és korlát-engedélyezés), audit, értesítés, Money. Minden más modul erre épül (a terv 4. és 25. C pontja).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- Váz: `module.json`, `composer.json` (`fountaintrade/module-core`, path-csomag), `src/Providers/CoreServiceProvider.php`, `tests/CoreModuleTest.php`.
- Feature flagek (0.14, `src/Features`, leírás: `ft-feature-flags` skill): definíció a modulok `module.json` `features` kulcsában, érték a `core_feature_flags` táblában (platform, bérlő, felhasználó), Redis-cache hatókörönként; `feature:` route-middleware (kikapcsolva 404, a hitelesítés előtt), `features` Inertia shared prop, `RequiresFeature` job-middleware, `whenFeatureActive` ütemező-makró, `ft:flag:list|enable|disable|purge`.
- A modult az `App\Modules\ModuleManager` olvassa fel a `module.json`-ból, ellenőrzi, és regisztrálja a `providers` listában szereplő szolgáltatót.

## Nyilvános szerződések (`src/Contracts`)

- `Contracts\Features\FeatureFlags`: `active(flag, ?FeatureContext)`, `defined(flag)`, `enabled(?FeatureContext)`.
- `Contracts\Features\ManagesFeatureFlags`: `set`, `forget`, `purge` (az Admin modul felülete is ezt hívja majd).
- `Contracts\Features\FeatureScope`, `FeatureScopeType`, `FeatureContext`, `FeatureChangeOrigin`, `UnknownFeatureFlag`, `RequiresFeature` (job-middleware).
- `Contracts\Tenancy\TenantContext`: `currentTenantId()`, `exists()`. Most a `NoTenantContext` köti (nincs bérlő); az 1.1 köti újra.
- A többi szerződés (aktuális felhasználó, Entitlements, Money) az 1. szakaszban készül, az Architekt ágán. A 0.14 szerződéseit a tulajdonos feladata kérte ezen az ágon.

## Kiadott események

- `Events\FeatureFlagChanged` (flag, hatókör, előző és új érték, `actor`, `source`, `reason`, időpont); minden flag-változáskor. Az 1.9 audit napló erre köt rá.
- Tervezett: `TenantCreated`, `PlanChanged` (a terv 3. pontja).

## Figyelt események

- `FeatureFlagChanged` → `LogFeatureFlagChange` (`feature_flag.changed` naplóbejegyzés).

## Beállításkulcsok

- Nincs bérlői beállítás. Konfiguráció: `features.cache_store`, `features.cache_ttl` (300), `features.cache_prefix` (`modules/Core/config/features.php`). A `settings` kulcs (beállítás-séma) akkor kerül a `module.json`-ba, amikor az első beállítás megjelenik.

## Feature flagek

- Nincs saját flag. A tesztek tesztflagekkel (`defineFeature`) és a `tests/Fixtures/Modules/Pos` mintával dolgoznak.

## Táblák

- Előtag: `core_`. `core_feature_flags` (flag, `scope_type`, `scope_id`, `enabled`, `changed_by`, `changed_from`; egyedi: flag + hatókör). A többi tábla (a starter kit `users`, `sessions` stb. táblái az alkalmazás `database/migrations` mappájában vannak; ezek áthelyezése az 1. szakasz döntése).

## Nyitott feladatok

- Bérlőkezelés (`tenant_id`, globális szűrő), szerepkörök és jogosultságok (1. szakasz).
- A `module.json` `provides`, `permissions`, `plans` mezőinek kitöltése, amikor az első funkció elkészül.
- 1.1: a `TenantContext` valódi kötése; a `--tenant` addig hibát ad.
- 1.9: az audit napló kötése a `FeatureFlagChanged` eseményre.
- Admin modul: flag-kezelő felület a `ManagesFeatureFlags` szerződésen át (csomag szintű flag a terv 9. pontjából az Entitlements-szel együtt dől el).

## Szerződés-igények

- **Architekt:** a `FeatureCatalog` közvetlenül az `App\Modules\ModuleManager` és `App\Modules\ModuleFeature` osztályokra függ (a `tests/Architecture/ModuleBoundaries.php` jelenlegi phpat-szabályai csak az `App\Http` névteret tiltják a modulokból, az `App\Modules`-t nem). A modulrendszer következő érintésekor érdemes egy szerződés (`Contracts`) mögé tenni, vagy a phpat-szabályokat kiterjeszteni rá.

## Átadási napló

Újabb bejegyzés kerüljön legfelülre.

### 2026-11-28, 0.14 QA-review javítások
- Javítva: `PurgeFeatureFlags` definíció-ellenőrzés (`--undefined` nélkül definiálatlan flagnél `FAILURE`), védekező `FeatureScopeType::tryFrom` olvasás a `FeatureValueRepository`-ban, `MakeContractMigrationTest` célzott takarítása (ne törölje a Core migrációt), valamint a `FeatureCatalog` → `App\Modules` függőség feljegyzése az Architektnek.
- Kipróbálva: `docker compose run --rm ci`: minden lépés zöld (`compat` a worktree miatt kihagyva), 370 PHP-teszt (1403 assertion), 89 bats-eset, kilépési kód 0.

### 2026-11-28, Claude (Claude Code), feature flag rendszer (0.14)
- Készült: lásd „Jelenlegi állapot”, „Nyilvános szerződések”; migráció: `2026_11_28_140000_create_core_feature_flags_table` (új tábla, expand).
- Kipróbálva: a Core és a flag-tesztek MariaDB-n (`docker compose run --rm test`), részletek a központi naplóban.
- Következő: 1.1 `TenantContext`, 1.9 audit, Admin felület.

### 2026-11-27, Claude (Claude Code), modulváz (0.5)
- Készült: a Core modul váza és a `CoreServiceProvider`; a modul a gyökér `composer.json` path-repositoryjából (`modules/*`, symlink) töltődik be.
- Kipróbálva: `docker compose run --rm test` – a `CoreModuleTest` 3 tesztje zöld (a modul felderítése, a szolgáltató regisztrálása, a `module.json` és a `composer.json` verziójának egyezése).
- Következő: az 1. szakasz Core-feladatai (bérlő, felhasználó, Money, szerződések).
