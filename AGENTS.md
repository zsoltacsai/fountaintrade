# FountainTrade 2.0 – projekt-összefoglaló és átadási napló

Ezt a fájlt a Claude és a Codex is olvassa, és mindkettő frissíti. A `CLAUDE.md` ide mutat. A modulokra vonatkozó részletek a `modules/<Modul>/AGENTS.md` fájlokban vannak; ez a fájl csak a teljes rendszerre vonatkozó döntéseket és a modul-összesítőt tartja.

## A terv

- A 2.0 terve: `fountaintrade-plan.md` a `zsoltacsai/stock-manager-app` tár `docs/fountaintrade-2-plan` ágán. Olvasás: `git fetch origin docs/fountaintrade-2-plan`, majd `git show origin/docs/fountaintrade-2-plan:fountaintrade-plan.md`.
- Új fejlesztés előtt olvasd el a terv érintett pontjait, legalább: 1. (alapdöntések), 3. (modulrendszer), 11. (technológia, Docker), 20. (ügynök-szabályok), 25. (megvalósítási terv), 26. (production-first).
- Az 1.x (`stock-manager-app`) kódját nem portoljuk soronként; az üzleti szabályai és tesztjei specifikációként szolgálnak. Abban a tárban ne módosíts semmit a 2.0 munkája során.

## Munkamegállapodás

- A tulajdonos elsődleges nyelve a magyar: a dokumentáció, az `AGENTS.md` fájlok és a jelentések magyarul készülnek. A kód, a commit-üzenetek, az ágnevek és a fájlnevek angolul.
- Tiszta kód. **Új kódba nem kerül magyarázó megjegyzés.** (A PHPDoc típusjelölés, pl. `@param array<string, string>`, nem magyarázó megjegyzés, használható.)
- Minden saját PHP fájl `declare(strict_types=1)`-gyel kezdődik; a Pint `declare_strict_types` szabálya ezt kikényszeríti az `app/`, `modules/`, `tests/`, `database/`, `routes/` alatt.
- Git: kis, logikus commitok, conventional commit üzenettel (`feat:`, `fix:`, `chore:`, `build:`, `docs:`, `test:`, `style:`, `refactor:`). A commit üzenetekben **nincs AI-hivatkozás és nincs `Co-Authored-By` sor**.
- Minden munkamenet elején olvasd el ezt a fájlt, az „Átadási napló” utolsó bejegyzéseit és az érintett modul `AGENTS.md`-jét. A munkamenet végén írj új bejegyzést (ide és a modul naplójába is, ha modult érintett).
- Kódmódosítás előtt nézd meg, hogy a kért dolog nincs-e már megcsinálva (napló, `CHANGELOG.md`, `README.md`). Ne írj felül olyan javítást, ami a naplóban szerepel.
- **Ami nincs kipróbálva, arról nem állítjuk, hogy működik.** A jelentésben és a naplóban külön szerepeljen, mi lett ténylegesen lefuttatva.

## Rögzített technológiai döntések

| Téma | Döntés |
|---|---|
| PHP | **8.5 a minimum, ez alatt nem fut** (`composer.json`: `"php": "^8.5"`, `config.platform.php` = `8.5.0`). 8.5 alatti PHP-t sem fejlesztésben, sem tesztben, sem az image-ben nem használunk. |
| Keretrendszer | Laravel 13, a hivatalos Vue starter kit alapján (Inertia 3 + Vue 3 + Vite+, Fortify) |
| Adatbázis | **MariaDB** élesben és tesztben (12.3 LTS, rögzített verzió); SQLite csak gyors egységtesztekhez |
| Cache, munkamenet, sor | Redis (`phpredis`) |
| Webszerver | **php-fpm + nginx** (nem FrankenPHP) |
| Futtatás | Docker mindenhol; a gazdagépen nem kell PHP, Composer vagy Node |
| Tesztek | PHPUnit (a starter kit alapértelmezése), `docker compose run --rm test`, külön MariaDB tesztadatbázison |
| Minőség | Pint (`declare_strict_types`), Larastan (level 7) |
| Környezetek | helyi: `compose.yaml`; éles: `compose.prod.yaml` – **külön fájl, nem azonos** (production-first, a terv 26. pontja) |

Windows: a tár és minden bind mount ASCII-s útvonalon legyen (pl. `C:\work\fountaintrade`); ékezetes útvonalon a PHP `proc_open` hibázott.

## Futtatás és tesztelés

A részletes parancsok a `README.md`-ben vannak. A legfontosabbak:

- Indítás: `docker compose up -d` (az első indítás lépései a README-ben).
- Tesztek: `docker compose run --rm test` – ez a teljes tesztkészletet futtatja a `mariadb-test` szolgáltatáson. Minden ügynök ezt a parancsot használja.
- Composer és npm csak a konténerben: `docker compose run --rm --no-deps app composer ...`, `... app npm ...`. A `vendor/` és a `node_modules/` nevesített volume-ban van.
- Pint: `docker compose run --rm --no-deps app vendor/bin/pint`; Larastan: `... app vendor/bin/phpstan analyse --memory-limit=1G`.

## Szerkezet

```
app/                  keretrendszer-ragasztó (szolgáltatók, a starter kit vezérlői)
app/Modules/          ModuleManager, ModuleManifest, InvalidModuleManifest
modules/<Modul>/      egy modul = egy Composer path-csomag (fountaintrade/module-<név>)
  module.json         a modul leírója
  composer.json       csomagnév, verzió (egyezik a module.json verziójával), PSR-4 autoload
  AGENTS.md           a modul ügynöki leírása és naplója
  CHANGELOG.md        a modul változásnaplója
  src/                Providers, Contracts, Events, Models, Services, Http ...
  tests/              a modul tesztjei (a phpunit.xml Modules tesztkészlete)
docker/               php és nginx konfiguráció
Dockerfile            többlépcsős: base, dev, vendor, assets, prod, web
compose.yaml          helyi fejlesztés és teszt
compose.prod.yaml     éles környezet (váz)
```

## Modulrendszer

- Saját, vékony `ModuleManager` (nem `nwidart/laravel-modules`). A gyökér `composer.json` a `modules/*` mappát path-repositoryként (symlinkkel) húzza be; minden modul szerepel a gyökér `require` listájában.
- A `App\Providers\ModuleServiceProvider` a `modules/` mappát olvassa: minden almappában kötelező a `module.json`; a leíró hibája, ismeretlen kulcs, hiányzó vagy nem megfelelő verziójú függőség, körkörös függőség, névütközés vagy a `composer.json`-tól eltérő verzió esetén az alkalmazás **nem indul** (`InvalidModuleManifest`). A modulok függőségi sorrendben töltődnek be.
- A `module.json` mezői (a terv 3. pontja szerint, két kiegészítéssel):

| Kulcs | Kötelező | Tartalom |
|---|---|---|
| `name` | igen | kebab-case név (`invoicing-szamlazz`) |
| `version` | igen | szemantikus verzió (`2.0.0`), egyezik a modul `composer.json` verziójával |
| `description` | nem | rövid leírás (kiegészítés) |
| `requires` | nem | `{ "modulnév": "Composer-kényszer" }`, pl. `{ "core": "^2.0" }` |
| `provides` | nem | képességek listája (pl. `invoice-provider`) |
| `permissions` | nem | jogosultságkulcsok listája |
| `plans` | nem | csomagok, amelyekben a modul elérhető |
| `settings` | nem | a beállítás-séma fájl relatív útvonala a modulon belül (léteznie kell) |
| `navigation` | nem | a navigációs fájl relatív útvonala a modulon belül (léteznie kell) |
| `providers` | nem | a regisztrálandó `ServiceProvider` osztályok (kiegészítés) |

- Szabályok (a terv 3. és 20. pontja): egy modul csak a másik modul `Contracts` felületét hívhatja; kommunikáció eseményekkel; táblanév-előtag modulonként; migráció csak a saját modulban, csak bővítő (expand) migráció egy kiadáson belül; modulonként saját `CHANGELOG.md` és verzió; szerződéses tesztek a `Contracts` felületeken. A modul-szolgáltatót ne a Composer package discovery regisztrálja (`extra.laravel.providers` ne legyen a modul `composer.json`-jában), hanem a `module.json` `providers` listája.
- Új modul felvétele: `modules/<Modul>/` a fenti fájlokkal, majd `docker compose run --rm --no-deps app composer require fountaintrade/module-<név>:^2.0`, és a modul teszt-névtere a gyökér `autoload-dev` alá.

## Több ügynökös munka (a terv 20. pontja)

- **Egy ügynök = egy modul = egy ág (worktree).** Ágnév: `module/<modul>/<feladat>`.
- Az ügynök csak a saját modul mappájában (`modules/<Modul>/`) módosíthat. A `Contracts`, a közös események, a `ModuleManager`, a modul-leíró formátuma és a Core változtatása az **Architekt** ügynök feladata, külön ágon; a többi ügynök ezt a modul `AGENTS.md`-jében, „Szerződés-igény” alatt kéri.
- Migráció csak a saját modulban, időbélyeggel; két ág nem kezd migrációt ugyanabban a modulban egyszerre.
- Minden ügynök ugyanazt a Docker környezetet használja (`docker compose run --rm test`). Worktree-ben a Compose projektnév a mappanévből jön, így a volume-ok worktree-nként külön vannak.
- Minden modulban `AGENTS.md`: felelős ügynök, cél, nyilvános szerződések, kiadott és figyelt események, beállításkulcsok, nyitott feladatok, szerződés-igények, átadási napló.

## Production-first (a terv 26. pontja)

- A 2.0 először a production környezetbe kerül, a staging később, külön VPS-en. A helyi Docker nem staging, hanem fejlesztői és tesztkörnyezet.
- Az első telepítés után minden változás image-csere, soha nem újratelepítés; mentés minden kiadás előtt; kék-zöld telepítés automatikus visszalépéssel; új funkció feature flaggal, alapból kikapcsolva; külső rendszerek (NAV, Számlázz.hu, WooCommerce) tesztmódban, amíg a tesztek nem igazolják.
- A titkok környezeti változóból jönnek, nem kerülnek a tárba, a naplóba vagy API-válaszba.

## Modul-összesítő

| Modul | Csomag | Verzió | Állapot | Felelős |
|---|---|---|---|---|
| Core | `fountaintrade/module-core` | 2.0.0 | váz (üres szolgáltató, szerződéses teszt) | Core ügynök (Contracts: Architekt) |

## Átadási napló

Újabb bejegyzés kerüljön legfelülre. Formátum: dátum, ki (Claude vagy Codex), mi készült, mi van kipróbálva, mi a következő lépés.

### 2026-11-27, Claude (Claude Code), 0. szakasz: 0.1, 0.2, 0.3, 0.5
- Készült: helyi git tár (`main`, remote nélkül, GitHub-tár nincs); Laravel 13.44.1 a hivatalos Vue starter kitből (`laravel/vue-starter-kit` `dev-main`, a Laravel 13-hoz tartozó ág; minden auth-funkció megtartva), PHP 8.5 kötelező (`^8.5`, platform 8.5.0), a `laravel/chisel` és a `laravel/sail` eltávolítva, a starter kit GitHub workflow-ja törölve (a CI a 0.6 feladata).
- Pint `declare_strict_types` szabállyal, lefuttatva; Larastan a `modules/` mappára is.
- Docker: többlépcsős `Dockerfile` (`php:8.5-fpm-bookworm`, pdo_mysql, redis, intl, bcmath, gd, zip, pcntl, OPcache; Node 24 a Vite buildhez), nginx; `compose.yaml` (app, web, worker, scheduler, mariadb 12.3.3, redis 8.12.0, mailpit 1.34.0, minio, vite `dev` profil, test + mariadb-test `test` profil); külön `compose.prod.yaml` váz.
- Modulváz: `App\Modules\ModuleManager`, `ModuleManifest`, `InvalidModuleManifest`, `ModuleServiceProvider`; minta modul `modules/Core` (`module.json`, `composer.json`, `AGENTS.md`, `CHANGELOG.md`, `CoreServiceProvider`).
- Kipróbálva: `docker compose build`; `composer install` és `npm ci && npm run build` a konténerben; `docker compose up -d`, a nyitóoldal, a `/up` és a `/login` HTTP 200 a gazdagépen; a migrációk lefutottak MariaDB-n; `docker compose run --rm test`: 71 teszt zöld (209 assertion), ellenőrizve, hogy a `testing` MariaDB adatbázison futott; Pint és Larastan hibátlan; a `vite` profil elindul, a `public/hot` `http://localhost:5173`-at ír, fájlváltozást pollinggal észlel (böngészős HMR nincs kipróbálva); a `compose.prod.yaml` buildelt, próbaindítással HTTP 200 (próbatitkokkal, utána törölve).
- Eltérés, döntést kér: a hivatalos `minio/minio` image már nem érhető el (Docker Hub, quay.io); helyette a közösségi `pgsty/minio` fork rögzített verziója fut. Az S3-meghajtó csomagja (`league/flysystem-aws-s3-v3`) még nincs telepítve, a `FILESYSTEM_DISK` `local`.
- Nem készült (nem volt feladat): 0.4 (Boost, skillek), 0.6 (CI), 0.7–0.14; bérlőkezelés, jogosultság, további modulok.
- Következő: 0.6 CI (Pint, Larastan, tesztek, architektúra-teszt a modulhatárra), majd az 1. szakasz Core-feladatai.
