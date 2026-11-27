# FountainTrade 2.0 – projekt-összefoglaló és átadási napló

Ezt a fájlt a Claude és a Codex is olvassa, és mindkettő frissíti. A `CLAUDE.md` ide mutat. A modulokra vonatkozó részletek a `modules/<Modul>/AGENTS.md` fájlokban vannak; ez a fájl csak a teljes rendszerre vonatkozó döntéseket és a modul-összesítőt tartja.

## A terv

- A 2.0 terve: [`docs/fountaintrade-plan.md`](docs/fountaintrade-plan.md). Változatlan másolat a `zsoltacsai/stock-manager-app` tár `docs/fountaintrade-2-plan` ágáról (`fountaintrade-plan.md`, átvéve 2026-11-27-én); ha a terv ott változik, a frissítés külön `docs:` commitban kerül át.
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
| Objektumtár | `s3` lemez (`league/flysystem-aws-s3-v3`), path-style végponttal. **Helyben és tesztben RustFS** (`rustfs/rustfs`, rögzített verzió); **élesben szolgáltatott S3** (a szolgáltató még nincs kiválasztva), a `compose.prod.yaml`-ban nincs objektumtár-konténer. A MinIO kiesett (a hivatalos image megszűnt, a fork egyetlen szereplőtől függ). |
| Webszerver | **php-fpm + nginx** (nem FrankenPHP) |
| Futtatás | Docker mindenhol; a gazdagépen nem kell PHP, Composer vagy Node |
| Tesztek | PHPUnit (a starter kit alapértelmezése), `docker compose run --rm test`, külön MariaDB tesztadatbázison |
| Minőség | Pint (`declare_strict_types`), Larastan (level 7), modulhatár-szabályok phpat-tel (`phpat/phpat` 0.12, a Larastannal együtt fut) |
| CI | GitHub Actions (`.github/workflows/ci.yml`) self-hosted runneren (`[self-hosted, linux, fountaintrade]`), a jobok a tár `Dockerfile`-jából és `compose.yaml`-jából dolgoznak; helyben ugyanez: `docker compose run --rm ci`. Kötelező ellenőrzés: `CI Gate`. |
| Környezetek | helyi: `compose.yaml`; éles: `compose.prod.yaml` – **külön fájl, nem azonos** (production-first, a terv 26. pontja) |
| AI-ügynökök | Laravel Boost (`laravel/boost` 2.10, dev-függőség): irányelvek, skillek, MCP-szerver a konténerben; a projekt skilljei a `.ai/skills/ft-*` alatt (lásd lent) |

Windows: a tár és minden bind mount ASCII-s útvonalon legyen (pl. `C:\work\fountaintrade`); ékezetes útvonalon a PHP `proc_open` hibázott.

## Futtatás és tesztelés

A részletes parancsok a `README.md`-ben vannak. A legfontosabbak:

- Indítás: `docker compose up -d` (az első indítás lépései a README-ben).
- Tesztek: `docker compose run --rm test` – ez a teljes tesztkészletet futtatja a `mariadb-test` szolgáltatáson. Minden ügynök ezt a parancsot használja.
- Composer és npm csak a konténerben: `docker compose run --rm --no-deps app composer ...`, `... app npm ...`. A `vendor/` és a `node_modules/` nevesített volume-ban van.
- Pint: `docker compose run --rm --no-deps app vendor/bin/pint`; Larastan: `... app vendor/bin/phpstan analyse --memory-limit=1G`.
- Helyi CI (ugyanazok a lépések, mint a workflow-ban): `docker compose run --rm ci`; egy lépés: `docker compose run --rm --no-deps ci lint|static|frontend`, illetve `docker compose run --rm ci tests`. Commit előtt fusson zölden.

## CI

- A workflow: `.github/workflows/ci.yml`; jobok: `lint`, `static`, `tests`, `frontend` és az összesítő **`CI Gate`** (`needs:` mind a négyre, `if: always()`, csak akkor zöld, ha mindegyik `success`).
- **PR csak zöld `CI Gate`-tel olvad be a `main`-be**; a `main` védelmében ez lesz az egyetlen kötelező ellenőrzés. A telepítés később csak zöld `CI Gate` és tag után indulhat.
- A workflow lépései és a `docker compose run --rm ci` (`docker/ci/run.sh`) egyeznek; új ellenőrzés mindkettőbe egyszerre kerül (a `run.sh`-ba, a workflow ezt hívja).
- Modulhatárok (phpat, `tests/Architecture/ModuleBoundaries.php`, a Larastannal fut): modulból más modulnak csak a `Contracts` és `Events` névtere használható; az `App` és a `Database` réteg modulból csak `Contracts`-ot és `Events`-et használhat; modul nem hivatkozhat az `App\Http` alá. Ezek a szabályok az Architekt hatáskörébe tartoznak; más ügynök nem lazíthat rajtuk.
- Futtató: self-hosted runner (`[self-hosted, linux, fountaintrade]`) Docker-konténerben (`ops/ci-runner/`, példány: `b16-docker-1` a B16G314 gépen), külön `docker:dind` démonnal; kezelése a `docs/ci-runner.md`-ben. A tár: `https://github.com/zsoltacsai/fountaintrade` (privát). A `main` védett (kötelező PR és `CI Gate`, adminra is), oda közvetlenül nem pusholunk. Az actionök főverzióra rögzítettek. A workflow-t módosítás után `actionlint`-tel kell ellenőrizni (`rhysd/actionlint:1.7.12` image, a `.github/actionlint.yaml` ismeri a `fountaintrade` címkét).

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
.ai/skills/ft-*/      a projekt saját skilljei (SKILL.md), ez a forrás
.ai/guidelines/       saját Boost-irányelvek (a generált Boost-blokkba kerülnek)
docs/                 a terv (fountaintrade-plan.md) és az üzemeltetési leírások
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

## Projekt-skillek

A skill egy `SKILL.md` fájl (YAML front matter: `name`, `description`), amelyet az ügynök a témához betölt. **A forrás a `.ai/skills/<név>/SKILL.md`**; csak ezt szerkeszd. Ha az ügynök a skilleket nem tölti be magától, olvasd el közvetlenül a megfelelő fájlt.

| Skill | Mikor kell |
|---|---|
| [`ft-module-scaffold`](.ai/skills/ft-module-scaffold/SKILL.md) | új modul: mappaszerkezet, `module.json`, Composer path-csomag, provider, útvonal, fordítás, teszt, modul-`AGENTS.md` sablon |
| [`ft-module-boundaries`](.ai/skills/ft-module-boundaries/SKILL.md) | más modul, az `App` réteg vagy közös esemény érintése; phpat-szabályok; szerződés-igény |
| [`ft-tenancy`](.ai/skills/ft-tenancy/SKILL.md) | bérlői adat (`tenant_id`, `BelongsToTenant`, sorfeladat, fájl, elkülönítési teszt); **tervezett szabály**, a bérlőkezelés még nincs kész |
| [`ft-migrations`](.ai/skills/ft-migrations/SKILL.md) | migráció: modulonként, táblaelőtag, expand–contract, MariaDB, utf8mb4 |
| [`ft-i18n`](.ai/skills/ft-i18n/SKILL.md) | felhasználói szöveg, fordítás (en, hu), nyelvkód, `Intl` formázás |
| [`ft-security`](.ai/skills/ft-security/SKILL.md) | vezérlő, űrlap, válasz, naplózás, titok, fájl, külső rendszer; biztonsági átnézés |
| [`ft-testing`](.ai/skills/ft-testing/SKILL.md) | tesztírás és -futtatás Dockerben, PHPUnit 12, szerződéses teszt, jelentés |
| [`ft-handoff`](.ai/skills/ft-handoff/SKILL.md) | munkamenet eleje és vége, átadási napló, commit, PR, `CI Gate` |

A szakmai skillek (`ft-money`, `ft-invoicing-provider`, `ft-nav` stb., a terv 20. pontja) az adott hullám előtt készülnek. Külső skill csak a terv 20. pontjának szabályai szerint vehető át; a „Kizárva” listán szereplők semmilyen formában nem.

## Laravel Boost

- A `laravel/boost` dev-függőség (2.10.4). A beállítás a `boost.json` (ügynökök: `claude_code`, `codex`; irányelvek, skillek, MCP) és a `config/boost.php` (a Claude Code irányelvei is az `AGENTS.md`-be kerülnek, mert a `CLAUDE.md` ezt importálja; a Laravel Cloud `deployments` irányelve ki van zárva).
- A Boost a fájl végére, a „Laravel Boost irányelvei (generált)” fejezet alatti, `laravel-boost-guidelines` címkével közrezárt blokkba írja a saját irányelveit; frissítéskor csak a blokkot cseréli. **A blokkot kézzel ne szerkeszd**: a saját kiegészítés a `.ai/guidelines/` alá kerül (`fountaintrade.md`; a `phpunit/core.md` a Boost PHPUnit-irányelvét a Docker-parancsokra cseréli). Ütközés esetén a blokk előtti szabályok az irányadók.
- **A nyitó címkét (kacsacsőrrel) a blokkon kívül, ebben vagy más fájlban, amelybe a Boost ír, ne írd le szó szerint**: a Boost a fájl első előfordulásától a záró címkéig mindent kicserél (kipróbálva: a szövegben szereplő címke miatt a „Laravel Boost” szakasz és a napló egy része elveszett volna).
- Frissítés (irányelvek és skillek, pl. `composer update` vagy skill-módosítás után, és friss klónban vagy worktree-ben): `docker compose run --rm boost`. Teljes újratelepítés: `docker compose run --rm boost boost:install --guidelines --skills --mcp --no-interaction`. A `boost` szolgáltatás (`tools` profil) adja át a Boostnak a Docker-parancsokat (`BOOST_*_EXECUTABLE_PATH`), ezért a generált irányelvekben és az MCP-beállításban a `docker compose ...` alak szerepel. Más módon (pl. `docker compose exec app php artisan boost:update`) ne futtasd, mert akkor a gazdagépen nem működő `php artisan` parancsok kerülnek a fájlokba.
- Generált, nem verziózott: `.claude/skills/` (Claude Code) és `.agents/skills/` (Codex). A Boost beépített skilljeit ide másolja, a `.ai/skills/ft-*` skillekre relatív szimbolikus linket tesz. Verziózott: `boost.json`, `.mcp.json`, `.codex/config.toml`, `.ai/`.
- MCP-szerver: a konténerben fut, `docker compose exec -T app php artisan boost:mcp` (a Claude Code a `.mcp.json`-ból, a Codex a `.codex/config.toml`-ból indítja). Előfeltétel: `docker compose up -d` (az `app` konténer fut), és a parancs a tár gyökeréből indul.
- Codex: az `AGENTS.md`-t olvassa; a skilleket a dokumentációja szerint a `.agents/skills` mappából tölti be (a munkamappától a tár gyökeréig), a szimbolikus linket követi; a projekt `.codex/config.toml`-ját csak megbízhatónak jelölt projektben olvassa. Ezek futó Codexszel nincsenek kipróbálva; ha a skill nem töltődik be, a fenti táblázat fájljait kell közvetlenül olvasni.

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

### 2026-11-27, Claude (Claude Code), 0.4 Laravel Boost és a 8 alap `ft-*` skill
- Készült: a terv átvéve a tárba (`docs/fountaintrade-plan.md`, változatlanul; a git blob-hash egyezik a `stock-manager-app` `docs/fountaintrade-2-plan` ágán lévővel), az `AGENTS.md` és a README erre hivatkozik. `laravel/boost` 2.10.4 dev-függőségként (vele `laravel/mcp` és `laravel/roster`). `boost.json` (ügynökök: `claude_code`, `codex`; `cloud`, `sail`, `nightwatch` kikapcsolva), `config/boost.php` (a Claude Code irányelvei is az `AGENTS.md`-be mennek, a `deployments` irányelv kizárva), `compose.yaml` `boost` szolgáltatás (`tools` profil, a `BOOST_*_EXECUTABLE_PATH` változókkal a Docker-parancsokra), `.ai/guidelines/fountaintrade.md` és `.ai/guidelines/phpunit/core.md` (a Boost PHPUnit-irányelve Docker-parancsokkal). A 8 skill: `.ai/skills/ft-module-scaffold`, `ft-module-boundaries`, `ft-tenancy` (tervezett szabály, a bérlőkezelés nincs kész), `ft-migrations`, `ft-i18n`, `ft-security`, `ft-testing`, `ft-handoff`; a tervből és a mostani kódból írva, külső forrás nélkül. `.gitignore`: a `boost.json`, a `.mcp.json` és a `.codex/config.toml` verziózott, a `.claude/` és az `.agents/` generált marad. `vite.config.ts`: a formázó nem nézi a `boost.json`, `.mcp.json`, `.codex/` fájlokat (a Boost írja őket).
- A Boost által generált fájlok: az `AGENTS.md` végi irányelv-blokk (12 irányelv, a saját tartalom előtte változatlan; a `CLAUDE.md` nem változott), `.claude/skills/` és `.agents/skills/` (15 skill: 7 beépített másolatként, a 8 `ft-*` relatív szimbolikus linkként a `.ai/skills/`-re), `.mcp.json` és `.codex/config.toml` (`docker compose exec -T app php artisan boost:mcp`), `boost.json` `skills` lista.
- Kipróbálva: `docker compose run --rm boost boost:install --guidelines --skills --mcp --no-interaction` (kilépési kód 0; Claude Code és Codex: irányelvek, skillek, MCP ✓); `docker compose run --rm boost` (`boost:update`) kétszer egymás után: az `AGENTS.md` bájtra azonos maradt. Hibát találtam és javítottam: a Boost az első szó szerinti nyitó címkétől cserél, ezért a prózában szereplő címke miatt az első futás a saját szöveg egy részét felülírta volna (a mentésből visszaállítva, a szabály az `AGENTS.md` „Laravel Boost” szakaszában). A szimbolikus linkek Windowsból (PowerShell `Get-Item`: `SymbolicLink`, `..\..\.ai\skills\...`) és Git Bashből is olvashatók. MCP: a `.mcp.json` parancsával stdio-n `initialize` (szerver: „Laravel Boost”, protokoll 2025-06-18), `tools/list` (9 eszköz: `browser-logs`, `database-connections`, `database-query`, `database-schema`, `get-absolute-url`, `last-error`, `read-log-entries`, `record-rule`, `search-docs`), `tools/call` `database-connections` (alapértelmezett: `mariadb`) és `database-schema` (`users` tábla a MariaDB-ből) válaszolt. `docker compose exec -T app php artisan boost:list-skills`: 15 skill, a 8 `ft-*` `local` forrással. `docker compose run --rm ci`: minden lépés zöld, 77 teszt (235 assertion), kilépési kód 0. GitHub Actions a PR #2-n (self-hosted runner, `40a04cd`): `lint`, `static`, `tests`, `frontend` és `CI Gate` zöld (https://github.com/zsoltacsai/fountaintrade/actions/runs/46078491125). Claude Code (T3 Code-ban, a tár gyökeréből): a munkamenet betöltötte a `.claude/skills` 15 skilljét (a 8 `ft-*` is látszik) és a `.mcp.json` `laravel-boost` szerverét; a `database-connections` eszköz Claude Code-ból hívva `mariadb` alapértelmezést adott.
- Nincs kipróbálva: futó Codex munkamenet a skillek és az MCP betöltésével (a T3 Code beállítása a 0.8 feladat). A Codex skill-betöltését (`.agents/skills`, a szimbolikus linkek követése, a `.codex/config.toml` csak megbízható projektben) a Codex dokumentációja alapján írtam le. A `search-docs` MCP-eszköz külső szolgáltatást hív, nem próbáltam.
- Nyitott: a PR #1 (`docs/ci-runner-handover`) is az „Átadási napló” elejére ír; a második beolvasztásnál rebase-szel, mindkét bejegyzés megtartásával oldható.
- Következő: 0.7 (CODEOWNERS, merge queue), 0.8 (T3 Code: szálak, worktree-k, a skillek betöltésének ellenőrzése mindkét szolgáltatóval), majd az 1. szakasz Core-feladatai; a szakmai skillek (`ft-money` stb.) az adott hullám előtt.

### 2026-11-27, Claude (Claude Code), GitHub-tár, Dockeres runner, első CI-futás, a `main` védelme
- Készült: `origin` = `https://github.com/zsoltacsai/fountaintrade` (privát), a `main` feltöltve. `ops/ci-runner/`: saját image a hivatalos `ghcr.io/actions/actions-runner:2.338.2`-re (a hivatalos image-ben nincs Compose bővítmény, ezért `docker/compose-bin:v5.7.1`-ből bekerül; a `runner` felhasználó, uid 1001, kikerült a `sudo` és a `docker` csoportból, a jelszó nélküli `sudo` szabály törölve); `entrypoint.sh` (`register`, `unregister`, `run`; a regisztráció adatai a `state` volume-ban, a token csak `RUNNER_TOKEN` környezeti változóból, a `config.sh` felé `ACTIONS_RUNNER_INPUT_TOKEN`-ként); `compose.yaml` (`runner` + `docker:29.9.3-dind` privilegizált sidecar, `DOCKER_HOST=tcp://docker:2376` TLS-sel, a kliens-tanúsítvány a runnerben csak olvasható, a CA kulcsa nem látszik; a `work` volume mindkét konténerben a `/runner/work` útvonalon, így a workflow bind mountjai a dind-ben is a checkoutra mutatnak; dind cím-tartomány `10.231.0.0/16`; `restart: unless-stopped`, naplóforgatás 10 MB × 3); `hooks/job-started.sh`: minden job előtt `busybox:1.37.0`-val visszaállítja a munkamappa tulajdonosát a runnerre (a dind konténerei rootként írnak bele, ezt a checkout nem tudná törölni). `docs/ci-runner.md` újraírva (felépítés, izoláció, indítás, leállítás, frissítés, token-megújítás, eltávolítás), README CI-szakasz frissítve.
- A `main` védelme (klasszikus branch protection, `gh api -X PUT .../branches/main/protection`): kötelező állapot-ellenőrzés `CI Gate` (`app_id` 15368, GitHub Actions), `strict: true` (a PR-nek naprakésznek kell lennie a `main`-nel); PR kötelező, 0 jóváhagyással; `enforce_admins: true`; force push és törlés tiltva. Merge queue személyes fiók tárában nem érhető el, nincs beállítva.
- Kipróbálva: a runner regisztrált és online (`b16-docker-1`, címkék: `self-hosted`, `Linux`, `X64`, `fountaintrade`); a runner konténerből `docker version` a dind-et éri el TLS-sel (kliens 29.9.2, szerver 29.9.3), a runnernek nincs `sudo`-ja, nem privilegizált, a gazdagép Docker-socketje nincs benne; a dind konténerbe bind mounttal csatolt `/runner/work` alkönyvtárat a dind konténere látja, a rootként írt fájlt a hook a runnerre állította. A két konténer újralétrehozása (`docker compose up -d` a naplóbeállítás után) után a runner a mentett regisztrációval újra online lett. GitHub Actions: <https://github.com/zsoltacsai/fountaintrade/actions/runs/46074374513> (`46e3546`) és <https://github.com/zsoltacsai/fountaintrade/actions/runs/46075756476> (`dc0b37d`): mindkettőben `lint`, `static`, `tests` (77 teszt, 235 assertion), `frontend` és `CI Gate` `success`; a jobok előtt a hook lefutott; a futás után a dind-ben nem maradt konténer, volume vagy `ft-ci-*` hálózat, csak a `mariadb`, `rustfs` és `busybox` image. `vp check` helyben hibátlan, `shellcheck` 0.11.0 a két szkripten hibátlan. A védelem beállítását a GitHub API visszaigazolta.
- Nincs kipróbálva: hogy a GitHub ténylegesen elutasítja-e a közvetlen pusht a `main`-re (szándékosan nem próbáltam); a runner önfrissítése a konténerben; a Docker Desktop újraindítása utáni automatikus indulás; az `unregister` parancs; hosszabb távon a dind lemezfoglalása (a takarítás kézi, lásd `docs/ci-runner.md`). A terv (`fountaintrade-plan.md`) a `stock-manager-app` tárban van, ebben a munkamenetben nem olvastam.
- Következő: ennek a PR-nek a beolvasztása (az első PR a védett `main`-re); utána az 1. szakasz Core-feladatai, PR-enként.

### 2026-11-27, Claude (Claude Code), 0.6 CI
- Készült: `phpat/phpat` 0.12.5 (PHPStan-bővítmény, a Larastannal együtt fut; `phpstan.neon`: `extension.neon`, `show_rule_names`, a `Tests\Architecture\ModuleBoundaries` `phpat.test` szolgáltatásként). Három szabály: modulból más modulnak csak a `Contracts`/`Events` névtere használható (modulonként, a `modules/*` mappákból felderítve); az `App` és `Database` réteg modulból csak `Contracts`/`Events`-et használhat; modul nem hivatkozhat az `App\Http` alá. `tests/Unit/Architecture/ModulePackageConventionTest.php`: minden modul a `FountainTrade\<mappanév>\` névteret tölti a `src/`-ből, nincs `autoload-dev` és `extra.laravel`, a tesztnévtér a gyökér `autoload-dev` alatt van.
- Helyi CI: `docker compose run --rm ci` (`ci` szolgáltatás a `ci` profilban, a `test` szolgáltatás beállításaival; a `mariadb-test` és a `rustfs-test` profilja `["test", "ci"]`), lépései a `docker/ci/run.sh`-ban: `lint` (`.env` a példából, ha nincs; `composer validate --strict`, `composer install`, `pint --test`), `static` (Larastan + phpat), `tests` (teljes PHPUnit MariaDB-n és RustFS-en), `frontend` (`npm ci`, `npm run build`, `npm run check`, `npm run types:check`), `all`. Az `x-app` image-neve felülírható (`APP_IMAGE`, alapból `fountaintrade-app:dev`).
- `vite.config.ts`: a Vite+ formázó (`vp check`) nem nézi a Markdown-, compose-, `pint.json` és `modules/` fájlokat (korábban 7 fájlon hibázott, és a táblázatokat, YAML-t átírta volna).
- `.github/workflows/ci.yml`: `pull_request` és `push` a `main`-re, `permissions: contents: read`, PR-enkénti `concurrency` (PR-nál megszakítja a régit), `runs-on: [self-hosted, linux, fountaintrade]`, `actions/checkout@v6` `persist-credentials: false`-szal; jobok: `lint`, `static`, `tests`, `frontend` (mindegyik a `docker compose ... run --rm ci <lépés>`-t hívja, egyedi `COMPOSE_PROJECT_NAME`-mel és image-taggel, `if: always()` takarítással: `down --volumes --remove-orphans` és az image törlése) és a `CI Gate`. `.github/actionlint.yaml`: a `fountaintrade` címke. `docs/ci-runner.md`: a runner tervezett beállítása.
- Kipróbálva: `docker compose run --rm ci` a munkapéldányban: minden lépés zöld, 77 teszt (235 assertion), kilépési kód 0. Friss klónban (`.env` nélkül, egyedi projektnévvel és image-taggel) a négy job parancsa egymás után, a workflow-val azonos módon: mind 0, 77 teszt, takarítás után nem maradt `ft-ci-*` konténer, volume vagy `:ci-` image. Az első ilyen futásban `.env` nélkül a `php artisan test` 48 tesztnél `file_get_contents(/var/www/html/.env)` figyelmeztetést írt ki (a PHPUnit eredménye ettől OK maradt, a kilépési kód 0 volt), ezért a `run.sh` létrehozza a `.env`-et a példából. Szándékos szabálysértések (ideiglenes `modules/Probe` modul és két osztály, utána törölve, nincs commitolva): mindhárom szabály hibát adott (`[ERROR] Found 6 errors`, kilépési kód 1), az engedett `Contracts`-hivatkozásra nem jött hiba. Pint-hiba esetén a `ci lint` kilépési kódja 1, ismeretlen lépésnél 64. A `CI Gate` szkriptje helyben, bashben: csupa `success` esetén 0, `failure`, `skipped` vagy `cancelled` esetén 1. `actionlint` 1.7.12 (`rhysd/actionlint:1.7.12`, shellcheck 0.11.0-val): 0 hiba; a `.github/actionlint.yaml` nélkül a `fountaintrade` címkére hibát ad. A `run.sh`-ra külön a shellcheck sem jelzett hibát.
- Nem készült vagy nincs kipróbálva: a workflow **GitHubon nem futott** (nincs GitHub-tár és runner); az `actions/checkout@v6` és a self-hosted környezet viselkedése (rootless Docker, munkamappa-takarítás) nincs kipróbálva; branch protection nincs. A terv (`fountaintrade-plan.md`) ebben a munkamenetben nem volt elérhető (nincs remote), a feladatleírás alapján dolgoztam.
- Következő: GitHub-tár (privát) és a runner beállítása a `docs/ci-runner.md` szerint, első futás, majd a `main` védelme a `CI Gate`-tel; utána az 1. szakasz Core-feladatai.

### 2026-11-27, Claude (Claude Code), objektumtár: MinIO helyett RustFS, éles S3
- Döntés (a tulajdonosé): a MinIO kiesik; helyben és tesztben RustFS, élesben szolgáltatott S3 (Contabo, Hetzner, Backblaze B2 vagy Cloudflare R2, a választás később).
- Készült: `league/flysystem-aws-s3-v3` 3.35.3 (`aws/aws-sdk-php` 3.408.1); `compose.yaml`: `rustfs` (`rustfs/rustfs:1.0.7`, `rustfs-data` volume, health-check a `/health/ready` végponton, portok és kulcsok a `.env`-ből, a konzol a 9001-es porton, mindkét port csak `127.0.0.1`-en) és `rustfs-init` (a képben lévő `rc` kliens, `bucket create --ignore-existing`; az `app`, `worker`, `scheduler` ennek sikeres lefutására vár); `test` profil: `rustfs-test` tmpfs-en; `.env.example`: `FILESYSTEM_DISK=s3`, `AWS_ENDPOINT=http://rustfs:9000`, `FORWARD_RUSTFS_PORT`, `FORWARD_RUSTFS_CONSOLE_PORT`; `config/filesystems.php`: az üres `AWS_URL` és `AWS_ENDPOINT` nem számít beállítottnak (üres `AWS_URL` mellett az `url()` hibás címet adott volna), a path-style kapcsoló `bool`; `phpunit.xml`: `FILESYSTEM_DISK=local`; `tests/Feature/Storage/S3DiskIntegrationTest.php` (`s3` csoport); `compose.prod.yaml`: az S3 változói kötelezők (`:?`), `AWS_USE_PATH_STYLE_ENDPOINT` alapból `false`, `FILESYSTEM_DISK` alapból `s3`.
- A helyi `.env`-ben (nincs a tárban) is átállítottam: `FILESYSTEM_DISK=s3`, `AWS_ENDPOINT=http://rustfs:9000`, és felvettem a két `FORWARD_RUSTFS_*` portot. A régi `fountaintrade_minio-data` volume megmaradt, nincs törölve.
- Kipróbálva: `docker compose build`; `docker compose up -d`: a `rustfs` healthy, a `rustfs-init` `Exited (0)` (`"outcome": "created"`, újrafuttatva `"existing"`), `rc ls` mutatja a `fountaintrade` bucketet; `/up` HTTP 200, a RustFS `/health/ready` HTTP 200, a konzol (`/rustfs/console/`) HTTP 200; az app konténerben `tinker`-rel az alapértelmezett (`s3`) lemezen put, get, path-style `url()`, `temporaryUrl()` HTTP-lekérése és delete sikeres; `docker compose run --rm test`: 74 teszt zöld (228 assertion), benne az `s3` csoport 3 tesztje; `--exclude-group=s3`: 71 zöld; `--group=s3`: 3 zöld (19 assertion); a manipulált aláírású URL-re a RustFS 403-at ad; Pint és Larastan hibátlan (a Larastan a `tests/` mappát nem elemzi); `docker compose -f compose.prod.yaml config` próbaértékekkel hibátlan, nincs benne `rustfs` vagy `minio`.
- Nem készült: a `compose.prod.yaml` indítása (csak a `config` lett ellenőrizve), mert éles S3-végpont még nincs; az éles szolgáltató kiválasztása.
- Következő: az éles S3-szolgáltató kiválasztása és bekötése (a path-style kapcsolót a szolgáltatóhoz kell igazítani); 0.6 CI.

### 2026-11-27, Claude (Claude Code), 0. szakasz: 0.1, 0.2, 0.3, 0.5
- Készült: helyi git tár (`main`, remote nélkül, GitHub-tár nincs); Laravel 13.44.1 a hivatalos Vue starter kitből (`laravel/vue-starter-kit` `dev-main`, a Laravel 13-hoz tartozó ág; minden auth-funkció megtartva), PHP 8.5 kötelező (`^8.5`, platform 8.5.0), a `laravel/chisel` és a `laravel/sail` eltávolítva, a starter kit GitHub workflow-ja törölve (a CI a 0.6 feladata).
- Pint `declare_strict_types` szabállyal, lefuttatva; Larastan a `modules/` mappára is.
- Docker: többlépcsős `Dockerfile` (`php:8.5-fpm-bookworm`, pdo_mysql, redis, intl, bcmath, gd, zip, pcntl, OPcache; Node 24 a Vite buildhez), nginx; `compose.yaml` (app, web, worker, scheduler, mariadb 12.3.3, redis 8.12.0, mailpit 1.34.0, minio, vite `dev` profil, test + mariadb-test `test` profil); külön `compose.prod.yaml` váz.
- Modulváz: `App\Modules\ModuleManager`, `ModuleManifest`, `InvalidModuleManifest`, `ModuleServiceProvider`; minta modul `modules/Core` (`module.json`, `composer.json`, `AGENTS.md`, `CHANGELOG.md`, `CoreServiceProvider`).
- Kipróbálva: `docker compose build`; `composer install` és `npm ci && npm run build` a konténerben; `docker compose up -d`, a nyitóoldal, a `/up` és a `/login` HTTP 200 a gazdagépen; a migrációk lefutottak MariaDB-n; `docker compose run --rm test`: 71 teszt zöld (209 assertion), ellenőrizve, hogy a `testing` MariaDB adatbázison futott; Pint és Larastan hibátlan; a `vite` profil elindul, a `public/hot` `http://localhost:5173`-at ír, fájlváltozást pollinggal észlel (böngészős HMR nincs kipróbálva); a `compose.prod.yaml` buildelt, próbaindítással HTTP 200 (próbatitkokkal, utána törölve).
- Eltérés, döntést kér: a hivatalos `minio/minio` image már nem érhető el (Docker Hub, quay.io); helyette a közösségi `pgsty/minio` fork rögzített verziója fut. Az S3-meghajtó csomagja (`league/flysystem-aws-s3-v3`) még nincs telepítve, a `FILESYSTEM_DISK` `local`.
- Nem készült (nem volt feladat): 0.4 (Boost, skillek), 0.6 (CI), 0.7–0.14; bérlőkezelés, jogosultság, további modulok.
- Következő: 0.6 CI (Pint, Larastan, tesztek, architektúra-teszt a modulhatárra), majd az 1. szakasz Core-feladatai.

## Laravel Boost irányelvei (generált)

Az alábbi blokkot a `docker compose run --rm boost` írja újra; kézzel ne szerkeszd (lásd a „Laravel Boost” szakaszt). A fenti projektszabályok az irányadók.

<laravel-boost-guidelines>
=== .ai/fountaintrade rules ===

# FountainTrade

- Az `AGENTS.md` elején lévő projektszabályok minden lenti Boost-irányelvnél erősebbek; eltérés esetén az `AGENTS.md` az irányadó.
- A gazdagépen nincs PHP, Composer és Node: minden parancs Dockerben fut.
  - Tesztek: `docker compose run --rm test` (PHPUnit 12, MariaDB és RustFS; egy teszt: `docker compose run --rm test php artisan test --filter=Name`).
  - Helyi CI minden commit előtt: `docker compose run --rm ci`.
  - Artisan: `docker compose exec app php artisan ...`; Composer és npm: `docker compose run --rm --no-deps app composer ...`, `... app npm ...`.
- Új kódba nem kerül magyarázó megjegyzés; minden PHP fájl `declare(strict_types=1)`-gyel kezdődik.
- A projekt saját skilljei: `.ai/skills/ft-*` (modulváz, modulhatárok, bérlők, migrációk, fordítás, biztonság, tesztelés, átadás). Az adott témájú munka előtt töltsd be a megfelelőt.

=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `docker compose run --rm --no-deps app composer show --direct` to list direct dependencies with versions, or `docker compose run --rm --no-deps app composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `docker compose run --rm --no-deps app npm run build` or ask the user to run `docker compose run --rm --no-deps app npm run dev` or `docker compose run --rm --no-deps app composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `docker compose exec -T app php artisan route:list`). Use `docker compose exec -T app php artisan list` to discover available commands and `docker compose exec -T app php artisan [command] --help` to check parameters.
- Inspect routes with `docker compose exec -T app php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `docker compose exec -T app php artisan config:show app.name`, `docker compose exec -T app php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `docker compose exec -T app php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `docker compose exec -T app php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `docker compose exec -T app php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `docker compose exec -T app php artisan list` and check their parameters with `docker compose exec -T app php artisan [command] --help`.
- If you're creating a generic PHP class, use `docker compose exec -T app php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `docker compose exec -T app php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `docker compose exec -T app php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `docker compose run --rm --no-deps app vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `docker compose run --rm --no-deps app vendor/bin/pint --test --format agent`, simply run `docker compose run --rm --no-deps app vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- A projekt PHPUnit 12-t használ, nem Pestet. Új alkalmazás-teszt: `docker compose exec -T app php artisan make:test --phpunit {name}` (a `{name}` ne tartalmazza a tesztkészlet mappáját: `SomeFeatureTest`, nem `Feature/SomeFeatureTest`). Modulteszt a `modules/<Modul>/tests` alá kerül, a `FountainTrade\<Modul>\Tests` névtérbe (lásd az `ft-testing` skillt).
- Tesztíráshoz olvasd el a `testing-best-practices` és az `ft-testing` skillt.

## Tesztek futtatása

- A változást lefedő legszűkebb tesztkör: `docker compose run --rm test php artisan test --compact --filter=testName` (vagy fájlúttal). Ez a `mariadb-test` és a `rustfs-test` szolgáltatáson fut.
- Változtatás után futtasd újra az érintett tesztet; commit előtt a teljes helyi CI: `docker compose run --rm ci`.

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

</laravel-boost-guidelines>
