# Core modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Core modulra vonatkozik.

## Felelős

- Ügynök: **Core** (a `Contracts`, a közös események és a modul-leíró változtatása az **Architekt** feladata, lásd a terv 20. pontját).
- Ág: `module/core/<feladat>`, saját worktree-ben.

## Cél

A rendszer magja: bérlő, felhasználó, szerepkör és jogosultság, belépés (kasszán gyors PIN), Entitlements (csomag szerinti modul- és korlát-engedélyezés), audit, értesítés, Money. Minden más modul erre épül (a terv 4. és 25. C pontja).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- Váz: `module.json`, `composer.json` (`fountaintrade/module-core`, path-csomag), `src/Providers/CoreServiceProvider.php`, `tests/CoreModuleTest.php`.
- Bérlőkezelés (1.1, `src/Tenancy`, `src/Models/Tenant.php`, `src/Contracts/Tenancy`): `tenants` tábla (alapértelmezett `HU`/`HUF`, egyedi/generált `slug`, `status`, `settings`, `secrets` `encrypted:array` casttal és `$hidden` védelemmel, `SoftDeletes`); `CurrentTenantContext` (`TenantContext` és `ManagesTenantContext` kötése `CoreServiceProvider`-ben); `BelongsToTenant` trait + `TenantScope` (kontextus nélküli olvasás és létrehozás — kézi `tenant_id` megadással is — `MissingTenantContext` kivételt dob, `creating`/`updating`/`deleting` őrök, `withoutTenantScope()`, `forTenant()`); sorfeladat- és ütemező-terjesztés (`TenantQueuePropagator`, `TenantQueuePayloadHook`, `TenantAware`, `ManagesTenantContext::forEachTenant()`, `ScheduledEvent::forTenant()` — utóbbi csak in-process `Schedule::call()`/`Schedule::job()` feladatokra érvényes, `Schedule::command()` alprocesszre `LogicException`-t dob).
- Feature flagek (0.14, `src/Features`, leírás: `ft-feature-flags` skill): definíció a modulok `module.json` `features` kulcsában, érték a `core_feature_flags` táblában (platform, bérlő, felhasználó), Redis-cache hatókörönként; `feature:` route-middleware (kikapcsolva 404, a hitelesítés előtt), `features` Inertia shared prop, `RequiresFeature` job-middleware, `whenFeatureActive` ütemező-makró, `ft:flag:list|enable|disable|purge`.
- Money, ISO 4217, ország- és ÁFA-törzs, központi ÁFA-számító (1.7): `brick/money`-alapú egész-számú `Money` és `Currency` (`HUF` 0 tizedesjegy, `EUR`/`USD`/`GBP`/`CZK`/`PLN`/`RON`/`SEK`/`DKK` 2 tizedesjegy), egységes kerekítési szabályok (`HalfUp`, `HalfEven`, `Cash5` 5 Ft-os készpénz, `Ending90` 0,90 / ...90), `core_countries` és `core_vat_rates` táblák, `CountryVatSeeder` (`ft:reference:seed`, EU 27 + `GB` + `US`), dátum szerinti ÁFA-kulcs feloldás (`valid_from` / `valid_to`), tételenkénti (`PerLine`) és összesített (`Aggregate`) ÁFA-számítás, valamint arányos bruttó felosztás (`allocateGross`).
- Többnyelvűség és `Intl` formázás (1.6, `src/I18n`, `src/Contracts/I18n`, `lang/`, leírás: `ft-i18n` skill): `config/locales.php` (`en`, `hu`), `ConfigLocaleRegistry`, `RequestLocaleResolver` (útvonal → `users.locale` → munkamenet → bérlő → `Accept-Language` → alapértelmezés), `PhpIntlFormatter` (`NumberFormatter`, `IntlDateFormatter`, `Money`), `FileTranslationCatalog` és `ft:i18n:check` (hiányzó kulcs, a CI `lint` lépésében); a `core` fordítási névtér (`core::i18n.*`); a `users.locale` oszlop migrációja (`2026_11_28_160000`). Az alkalmazás-rétegben: `SetLocale` middleware, `LocaleController` (`POST /locale`), `UpdateLocaleRequest`, `i18n` Inertia shared prop; frontenden `vite-i18n.ts`, `useI18n()`, `lib/intl.ts`, `LocaleSwitcher.vue`.
- A modult az `App\Modules\ModuleManager` olvassa fel a `module.json`-ból, ellenőrzi, és regisztrálja a `providers` listában szereplő szolgáltatót.

## Nyilvános szerződések (`src/Contracts`)

- `Contracts\Tenancy\TenantContext`: `currentTenantId()`, `exists()` (valódi kötése a `CurrentTenantContext`, alapból `null`).
- `Contracts\Tenancy\ManagesTenantContext`: `set()`, `clear()`, `runAs()`, `forEachTenant()`.
- `Contracts\Tenancy\BelongsToTenant`, `TenantScope`, `MissingTenantContext`, `TenantAware`, `TenantStatus`.
- `Contracts\Features\FeatureFlags`: `active(flag, ?FeatureContext)`, `defined(flag)`, `enabled(?FeatureContext)`.
- `Contracts\Features\ManagesFeatureFlags`: `set`, `forget`, `purge` (az Admin modul felülete is ezt hívja majd).
- `Contracts\Features\FeatureScope`, `FeatureScopeType`, `FeatureContext`, `FeatureChangeOrigin`, `UnknownFeatureFlag`, `RequiresFeature` (job-middleware).
- `Contracts\Money\Money`, `Currency`, `RoundingRule`, `CurrencyMismatch`, `UnknownCurrency`.
- `Contracts\Countries\CountryRepository`, `CountryData`, `CapabilityLevel`, `CountryNotFound`.
- `Contracts\Vat\VatCalculator`, `VatRateResolver`, `VatBreakdown`, `VatLineInput`, `VatCountryLineInput`, `VatSummary`, `VatRateSummary`, `VatRateData`, `VatRoundingStrategy`, `VatRateNotFound`.
- `Contracts\I18n\LocaleRegistry`, `LocaleData`, `LocaleResolver`, `IntlFormatter`, `IntlDateStyle`, `TranslationCatalog`, `TranslationAuditResult`, `UnsupportedLocale`.
- A többi szerződés (aktuális felhasználó, Entitlements) az 1. szakaszban készül, az Architekt ágán. A 0.14, 1.1, 1.6 és 1.7 szerződéseit a tulajdonos feladata kérte ezen az ágon.

## Kiadott események

- `Events\FeatureFlagChanged` (flag, hatókör, előző és új érték, `actor`, `source`, `reason`, időpont); minden flag-változáskor. Az 1.9 audit napló erre köt rá.
- Tervezett: `TenantCreated`, `PlanChanged` (a terv 3. pontja).

## Figyelt események

- `FeatureFlagChanged` → `LogFeatureFlagChange` (`feature_flag.changed` naplóbejegyzés).

## Beállításkulcsok

- Bérlői beállítás: `settings.locale` (a bérlő alapnyelve, ha a felhasználónak nincs saját nyelve; ennek hiányában az ország `default_locale` értéke). Konfiguráció: `locales.default`, `locales.fallback`, `locales.supported` (`config/locales.php`), `features.cache_store`, `features.cache_ttl` (300), `features.cache_prefix` (`modules/Core/config/features.php`). A `settings` kulcs (beállítás-séma) akkor kerül a `module.json`-ba, amikor az első beállítás megjelenik.

## Feature flagek

- Nincs saját flag. A tesztek tesztflagekkel (`defineFeature`) és a `tests/Fixtures/Modules/Pos` mintával dolgoznak.

## Táblák

- `users.locale` (1.6, `string(16)`, `nullable`; a migráció a Core modulban, `OnlineSchema` `INSTANT` algoritmussal).
- `tenants` (bérlőtörzs: `id`, `name`, `slug`, `country_code`, `currency_code`, `status`, `settings`, `secrets`, időbélyegek, `deleted_at`).
- Előtag: `core_`. `core_feature_flags` (flag, `scope_type`, `scope_id`, `enabled`, `changed_by`, `changed_from`; egyedi: flag + hatókör).
- Központi törzstáblák (1.7): `core_countries` (`code` PK, nevek, alapdeviza, alapnyelv, időzóna, `capability_level`, `tax_id_format`, `address_format`), `core_vat_rates` (`country_code` FK, `code`, nevek, `rate_basis_points`, `valid_from`, `valid_to`). A többi tábla (a starter kit `users`, `sessions` stb. táblái az alkalmazás `database/migrations` mappájában vannak; ezek áthelyezése az 1. szakasz döntése).

## Nyitott feladatok

- Belépés utáni bérlőválasztás, több bérlős felhasználó (1.4), szerepkörök és jogosultságok (1.3).
- A `module.json` `provides`, `permissions`, `plans` mezőinek kitöltése, amikor az első funkció elkészül.
- 1.9: az audit napló kötése a `FeatureFlagChanged` eseményre.
- Admin modul: flag-kezelő felület a `ManagesFeatureFlags` szerződésen át (csomag szintű flag a terv 9. pontjából az Entitlements-szel együtt dől el).

## Szerződés-igények

- **Architekt:** a `FeatureCatalog` közvetlenül az `App\Modules\ModuleManager` és `App\Modules\ModuleFeature` osztályokra függ (a `tests/Architecture/ModuleBoundaries.php` jelenlegi phpat-szabályai csak az `App\Http` névteret tiltják a modulokból, az `App\Modules`-t nem). A modulrendszer következő érintésekor érdemes egy szerződés (`Contracts`) mögé tenni, vagy a phpat-szabályokat kiterjeszteni rá.

## Átadási napló

Újabb bejegyzés kerüljön legfelülre.

### 2026-11-29, 1.6 QA-review javítások (PR #17)
- Készült: `PhpIntlFormatter::formatCurrency()` pontos (nem `float`), `Money::jsonSerialize()` + `fractionDigits`, `TranslationAuditResult` + `emptyByLocale`, `placeholderMismatches`, `unusedKeys`, `FileTranslationCatalog` új ellenőrzései és `locale.<kód>` kötelező kulcs, `RequestLocaleResolver` bérlőnyelv-cache (`tenantCacheKey()`, `TENANT_LOCALE_TTL`), érvénytelenítés a `CoreServiceProvider`-ben; `MailLocaleTest`, bővített `IntlFormatterTest`, `CheckTranslationsCommandTest`, `LocaleSwitchingTest`.
- Kipróbálva: `docker compose run --rm -T ci` zöld (506 teszt, 2143 assertion); böngészős próba a profil- és fejléc-nyelvváltóval (részletek: `docs/handoff-log.md`).
- Nincs kipróbálva: a PR #16 meghívó-felületeinek fordítása (a #16 még nyitott).
- Következő: PR `CI Gate`.

### 2026-11-28, többnyelvűség, nyelvváltás, `Intl` formázás (1.6)
- Készült: `Contracts\I18n\{LocaleRegistry, LocaleData, LocaleResolver, IntlFormatter, IntlDateStyle, TranslationCatalog, TranslationAuditResult, UnsupportedLocale}`, `I18n\{ConfigLocaleRegistry, RequestLocaleResolver, PhpIntlFormatter, FileTranslationCatalog}`, `ft:i18n:check` parancs, `core` fordítási névtér (`lang/en/i18n.php`, `lang/hu/i18n.php`), `users.locale` migráció (`2026_11_28_160000`), valamint `LocaleSwitchingTest`, `IntlFormatterTest`, `CheckTranslationsCommandTest`.
- Kipróbálva: `docker compose run --rm -T ci` zöld (493 PHP-teszt, 2019 assertion; Pint 251 fájl; `ft:i18n:check` 71 kulcs; PHPStan/phpat 0 hiba; frontend; 89 bats-eset), `bash scripts/ci-compat.sh` zöld (`d98199a`, 393 teszt), `migrate:fresh` → `migrate:rollback --step=1` → `migrate` MariaDB-n 0.
- Nincs kipróbálva: GitHub Actions `CI Gate`, a nyelvváltó böngészőben, a bérlő `settings.locale` beállítása felületről (még nincs felülete).
- Következő: PR `CI Gate`.

### 2026-11-28, Money, ISO 4217, központi ÁFA-számító, ország- és ÁFA-törzs (1.7)
- Készült: `brick/money` (`0.15.2`), `Contracts\Money\{Money, Currency, RoundingRule, CurrencyMismatch, UnknownCurrency}`, `Contracts\Countries\{CountryRepository, CountryData, CapabilityLevel, CountryNotFound}`, `Contracts\Vat\{VatCalculator, VatRateResolver, VatBreakdown, VatLineInput, VatCountryLineInput, VatSummary, VatRateSummary, VatRateData, VatRoundingStrategy, VatRateNotFound}`, `core_countries` és `core_vat_rates` migrációk (`2026_11_28_150000`, `2026_11_28_150100`), `CountryVatSeeder` (`ft:reference:seed`), `EloquentCountryRepository`, `EloquentVatRateResolver`, `VatCalculatorService`, valamint `MoneyTest`, `VatCalculatorTest`, `CountryRegistryTest`.
- QA-review javítások (PR #14): `VatCalculatorService` elutasítja a `Cash5`/`Ending90` szabályokat és a negatív `allocateGross` tételeket; táblák `core_countries`/`core_vat_rates` előtagra cserélve; `EloquentVatRateResolver` dátum-normalizálása `config('app.timezone')`-ra állítva.
- Kipróbálva: `docker compose run --rm -T ci` zöld (446 PHP-teszt, 1726 assertion; Pint 211 fájl; PHPStan/phpat 0 hiba; frontend; 89 bats-eset), `migrate:fresh` → `migrate:rollback --step=2` → `migrate` MariaDB-n 0.
- Nincs kipróbálva: GitHub Actions `CI Gate`, külső modulból történő hívás, 1.x tárbeli közvetlen összevetés.
- Következő: PR `CI Gate`, majd 1.5.

### 2026-11-28, Core 1.1 QA-review javítások (PR #15)
- Javítva: `TenantQueuePayloadHook` egyszeri `Queue::createPayloadUsing` regisztráció (dinamikus `app()` feloldással, determinisztikus `'tenant_id' => null` kulccsal) és egyszeri figyelő-kötés (`TenantQueuePropagator::registerListeners`); `BelongsToTenant::creating` aktív `TenantContext` nélkül kézi `tenant_id`-nál is `MissingTenantContext`-et dob; `ScheduledEvent::forTenant()` `Schedule::command()` eseményre `LogicException`-t dob és dokumentálva lett.
- Kipróbálva: `docker compose run --rm -T ci` zöld (393 PHP-teszt, 1529 assertion; 89 bats; Pint 198 fájl, Larastan + phpat 0 hiba, frontend).

### 2026-11-28, Core 1.1 bérlőkezelés alap
- Készült: lásd „Jelenlegi állapot”, „Nyilvános szerződések”; migráció: `2026_11_28_150000_create_tenants_table` (expand); `Tenant` modell (`encrypted:array` secrets, `SoftDeletes`), `CurrentTenantContext`, `ManagesTenantContext`, `BelongsToTenant`, `TenantScope`, `MissingTenantContext`, `TenantAware`, `TenantQueuePropagator`, `ScheduledEvent::forTenant()`.
- Kipróbálva: `docker compose run --rm -T ci` zöld (391 PHP-teszt, 1516 assertion; 89 bats; Pint, Larastan + phpat, frontend), `scripts/ci-compat.sh` zöld (316/316), MariaDB `migrate:fresh`/`rollback`/`migrate` zöld; részletek a központi naplóban.
- Nincs kipróbálva: valódi Redis sor-driver külön `worker` konténerben és külön `schedule:work` folyamat.
- Következő: 1.2 felhasználók/belépés, 1.3 szerepkörök, 1.4 bérlőválasztás belépés után.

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
