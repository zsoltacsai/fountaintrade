---
name: ft-module-scaffold
description: "FountainTrade: új modul létrehozása a modules/ mappában (module.json, Composer path-csomag, service provider, útvonal, fordítás, migráció, teszt, modul-AGENTS.md). Használd, ha új modult kell felvenni, vagy egy modul vázát (provider, routes, lang, database/migrations, tests) kell kiegészíteni."
---

# Új modul létrehozása

A minta a `modules/Core`. A betöltő az `App\Modules\ModuleManager`: minden `modules/*` almappában kötelező a `module.json`, és ha a leíró hibás, az alkalmazás nem indul (`InvalidModuleManifest`). A szabályok forrása a gyökér `AGENTS.md` „Modulrendszer” szakasza és a terv 3. pontja (`docs/fountaintrade-plan.md`).

## Elnevezés

| Elem | Minta (`Catalog`) | Több szóból (`InvoicingSzamlazz`) |
|---|---|---|
| Mappa | `modules/Catalog` | `modules/InvoicingSzamlazz` |
| `module.json` `name` | `catalog` | `invoicing-szamlazz` |
| Composer-csomag | `fountaintrade/module-catalog` | `fountaintrade/module-invoicing-szamlazz` |
| Névtér (`src/`) | `FountainTrade\Catalog\` | `FountainTrade\InvoicingSzamlazz\` |
| Teszt-névtér (`tests/`) | `FountainTrade\Catalog\Tests\` | `FountainTrade\InvoicingSzamlazz\Tests\` |
| Táblaelőtag | `catalog_` | `invoicing_szamlazz_` |
| Ág | `module/catalog/<feladat>` | `module/invoicing-szamlazz/<feladat>` |

A névtér a mappanévből jön; a `tests/Unit/Architecture/ModulePackageConventionTest.php` és a phpat-szabályok erre épülnek.

## Mappaszerkezet

```
modules/Catalog/
  module.json
  composer.json
  AGENTS.md
  CHANGELOG.md
  src/
    Providers/CatalogServiceProvider.php
    Contracts/        más modul csak ezt és az Events-et használhatja
    Events/
    Models/ Services/ Http/ Policies/
  database/migrations/
  lang/en/  lang/hu/
  routes/web.php
  tests/
```

Csak azt hozd létre, amire a feladatnak szüksége van; üres mappát ne commitolj.

## `module.json`

A megengedett kulcsok: `name`, `version`, `description`, `requires`, `provides`, `permissions`, `plans`, `settings`, `navigation`, `providers`, `features`. Ismeretlen kulcsra a betöltő hibát dob.

```json
{
    "name": "catalog",
    "version": "2.0.0",
    "description": "Products, variants, categories and prices.",
    "requires": {
        "core": "^2.0"
    },
    "provides": [],
    "permissions": ["catalog.view", "catalog.manage"],
    "plans": [],
    "providers": [
        "FountainTrade\\Catalog\\Providers\\CatalogServiceProvider"
    ]
}
```

- `version` szemantikus verzió, és egyezik a modul `composer.json` `version` mezőjével.
- `requires`: modulnév → Composer-kényszer; hiányzó, nem megfelelő verziójú vagy körkörös függőségnél az alkalmazás nem indul.
- `settings` és `navigation` csak akkor kerül bele, ha a hivatkozott fájl a modulon belül létezik (relatív út, `..` nélkül).
- A szolgáltatót a `providers` lista regisztrálja, nem a Composer package discovery.
- `features`: a modul feature flagjei (`"catalog.bulk-edit": { "description": "...", "since": "2.1.0" }`), a név a modul nevével kezdődik, alapérték nincs (mindig ki). Félkész vagy bekapcsolásra váró funkció flag mögé kerül (DoD F7): lásd `ft-feature-flags`.

## `composer.json`

```json
{
    "name": "fountaintrade/module-catalog",
    "description": "FountainTrade Catalog module.",
    "type": "library",
    "version": "2.0.0",
    "license": "proprietary",
    "require": {
        "php": "^8.5"
    },
    "autoload": {
        "psr-4": {
            "FountainTrade\\Catalog\\": "src/"
        }
    }
}
```

Tilos: `autoload-dev` (a tesztek a gyökérből töltődnek) és `extra.laravel` (nincs package discovery).

## Service provider

```php
<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Providers;

use Illuminate\Support\ServiceProvider;

final class CatalogServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'catalog');
    }
}
```

A `load*` hívás csak akkor kell, ha a mappa létezik. A fordítási névtér a modul `name` mezője (`__('catalog::products.title')`, lásd `ft-i18n`).

## Útvonal (`routes/web.php`)

```php
<?php

declare(strict_types=1);

use FountainTrade\Catalog\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])
    ->prefix('app/catalog')
    ->name('catalog.')
    ->group(function (): void {
        Route::get('products', [ProductController::class, 'index'])->name('products.index');
    });
```

- Az ügyfélfelület az `/app` alatt van, belépéshez kötve (a terv 4. pontja).
- Middleware-t aliasnévvel adj meg: modul nem hivatkozhat az `App\Http` alá (`ft-module-boundaries`).

## Teszt

A `modules/Core/tests/CoreModuleTest.php` mintájára legalább: a modul felderítése (`ModuleManager::has`, verzió, `requires`, `providers`), a szolgáltató regisztrálása, a `module.json` és a `composer.json` verziójának egyezése. A tesztosztály `final`, a `Tests\TestCase`-ből származik, névtere `FountainTrade\Catalog\Tests`. Részletek: `ft-testing`.

## Felvétel a gyökérbe

Ez a lépés a gyökér `composer.json`-t is módosítja; a PR leírásában jelezd.

1. `docker compose run --rm --no-deps app composer require fountaintrade/module-catalog:^2.0`
2. A gyökér `composer.json` `autoload-dev.psr-4` alá: `"FountainTrade\\Catalog\\Tests\\": "modules/Catalog/tests/"`, majd `docker compose run --rm --no-deps app composer dump-autoload`.
3. `docker compose run --rm ci`: a modulkonvenció-teszt, a phpat-szabályok és a modul tesztjei zöldek.
4. A `docs/module-overview.md` („Modul-összesítő”) táblázatába új sor.

## Modul-`AGENTS.md` sablon

A Codex az `AGENTS.md`-láncot (gyökér + modul) csak 32 KiB-ig olvassa, ezért a modul `AGENTS.md`-je **tömör** (kb. 2–3 KiB): felelős, cél, kötelező szabályok, szerződés-igények és hivatkozás. A hosszú részek a `docs/modules/<Modul>/` alatt vannak (`details.md`, `handoff-log.md`; leírás: `docs/module-docs.md`). A méretet a `scripts/check-agents-size.sh` figyeli (a CI `lint` lépése).

```markdown
# <Modul> modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a <Modul> modulra vonatkozik.

## Felelős
- Ügynök: **<szerep>** (a terv 20. pontja). Ág: `module/<név>/<feladat>`, saját worktree-ben.

## Cél

## Szerződés-igények

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/<Modul>/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/<Modul>/details.md): Jelenlegi állapot, Nyilvános szerződések, Kiadott események, Figyelt események, Beállításkulcsok, Táblák, Nyitott feladatok.
- [`handoff/`](../../docs/modules/<Modul>/handoff): az átadási napló bejegyzés-fájljai (`<ÉÉÉÉ-HH-NN>-<téma>.md`); az utolsó bejegyzéseket olvasd el, és a munka végén új fájlt írj (szabály: `docs/handoff/README.md`).
```

A `docs/modules/<Modul>/details.md` szakaszai: `## Jelenlegi állapot (<verzió>)`, `## Nyilvános szerződések (`src/Contracts`)`, `## Kiadott események`, `## Figyelt események`, `## Beállításkulcsok`, `## Táblák` (előtag: `<előtag>_`), `## Nyitott feladatok`. A `handoff/` bejegyzés-fájljai `### <dátum>, <ki>, <téma>` fejlécűek, a formátum az `ft-handoff` szerint; új modulnak nincs `handoff-log.md`-je (az archívum), csak `handoff/` mappája.

A `CHANGELOG.md` új modulnál csak a címsor (`# <Modul> – változásnapló`) és a `docs/handoff-log.md`-ből átvett `> **Archívum.**` megjegyzés sora (modul-specifikus útvonalakkal); a változások a `changelog.d/<téma>.md` fájlokba kerülnek (`- ` listaelemek), a `## <verzió>` fejlécet a kiadás állítja össze.
