# FountainTrade 2.0 – projekt-összefoglaló

Ezt a fájlt a Claude és a Codex is olvassa, és mindkettő frissíti. A `CLAUDE.md` ide mutat. A modulokra vonatkozó részletek a `modules/<Modul>/AGENTS.md` fájlokban vannak; ez a fájl csak a teljes rendszerre vonatkozó döntéseket és a modul-összesítőt tartja.

## Névhasználat

- **Belső név: FountainTrade.** A tár, a Composer-csomagok, a névterek (`FountainTrade\`), a modulok, a fájlnevek és a belső dokumentáció elnevezései maradnak. Átnevezés nem része a munkának.
- **Nyilvános márka: Vendolum** (`vendolum.com`, jelmondat: „Clarity in commerce.”). A felhasználói felületen, a marketing oldalon, a levelekben és a jogi szövegekben ez a név szerepel; a FountainTrade külső szövegben nem jelenik meg. Döntés: 2026-11-29 (a `fountaintrade.com` foglalt volt, a rövid életű FountainDesk nevet a Vendolum váltotta). Arculat: `docs/assets/vendolum-brand-book.pdf`.
- A szolgáltató továbbra is a Fountainbridge, a kapcsolattartó e-mail `contact@zsoltacsai.com`.

## A terv

- A 2.0 terve: [`docs/fountaintrade-plan.md`](docs/fountaintrade-plan.md). Változatlan másolat a `zsoltacsai/stock-manager-app` tár `docs/fountaintrade-2-plan` ágáról (`fountaintrade-plan.md`, utoljára a `37a1ac0` commitból, 2026-11-28-án); ha a terv ott változik, a frissítés külön `docs:` commitban kerül át.
- Új fejlesztés előtt olvasd el a terv érintett pontjait, legalább: 1. (alapdöntések), 3. (modulrendszer), 11. (technológia, Docker), 20. (ügynök-szabályok), 25. (megvalósítási terv), 26. (production-first).
- Az 1.x (`stock-manager-app`) kódját nem portoljuk soronként; az üzleti szabályai és tesztjei specifikációként szolgálnak. Abban a tárban ne módosíts semmit a 2.0 munkája során.

## Munkamegállapodás

- A tulajdonos elsődleges nyelve a magyar: a dokumentáció, az `AGENTS.md` fájlok és a jelentések magyarul készülnek. A kód, a commit-üzenetek, az ágnevek és a fájlnevek angolul.
- Tiszta kód. **Új kódba nem kerül magyarázó megjegyzés.** (A PHPDoc típusjelölés, pl. `@param array<string, string>`, nem magyarázó megjegyzés, használható.)
- Minden saját PHP fájl `declare(strict_types=1)`-gyel kezdődik; a Pint `declare_strict_types` szabálya ezt kikényszeríti az `app/`, `modules/`, `tests/`, `database/`, `routes/` alatt.
- Git: kis, logikus commitok, conventional commit üzenettel (`feat:`, `fix:`, `chore:`, `build:`, `docs:`, `test:`, `style:`, `refactor:`). A commit üzenetekben **nincs AI-hivatkozás és nincs `Co-Authored-By` sor**.
- Minden munkamenet elején olvasd el ezt a fájlt, a [`docs/handoff-log.md`](docs/handoff-log.md) utolsó bejegyzéseit és az érintett modul `AGENTS.md`-jét. A munkamenet végén írj új bejegyzést (oda és a modul naplójába is, ha modult érintett).
- Kódmódosítás előtt nézd meg, hogy a kért dolog nincs-e már megcsinálva (napló, `CHANGELOG.md`, `README.md`). Ne írj felül olyan javítást, ami a naplóban szerepel.
- **Ami nincs kipróbálva, arról nem állítjuk, hogy működik.** A jelentésben és a naplóban külön szerepeljen, mi lett ténylegesen lefuttatva.
- Definition of done (PR, modul, kiadás) és az elfogadási feltételek formája: [`docs/definition-of-done.md`](docs/definition-of-done.md); a PR-sablon ennek ellenőrzőlistája.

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
- Helyi CI (ugyanazok a lépések, mint a workflow-ban): `docker compose run --rm ci`; egy lépés: `docker compose run --rm --no-deps ci lint|static|frontend|deploy`, illetve `docker compose run --rm ci tests|compat` (worktree-ben a compat: `bash scripts/ci-compat.sh`). Commit előtt fusson zölden.

## CI

- A workflow: `.github/workflows/ci.yml`; jobok: `lint`, `static`, `tests`, `frontend`, `deploy` (shellcheck, bats), `compat` (az előző kiadás az új sémán, `docs/deploy.md` 7. pont) és az összesítő **`CI Gate`** (`needs:` mind a hatra, `if: always()`, csak akkor zöld, ha mindegyik `success`).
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
.ai/roles/            szerepkör-ellenőrzőlisták
.ai/guidelines/       saját Boost-irányelvek (a generált Boost-blokkba kerülnek)
docs/                 a terv, az átadási napló (handoff-log.md), üzemeltetési leírások
loadtest/             terheléses teszt (0.9): eldobható séma, generátor, mérő végpontok, k6 (docs/load-test.md)
ops/                  ci-runner; deploy: ft-deploy kék-zöld telepítő (docs/deploy.md); backup: ft-backup (docs/backup.md); deploy-sim: e2e
scripts/              worktree-setup.sh, worktree-wait.sh, worktree-teardown.sh (és .ps1 hívók)
docker/               php és nginx konfiguráció
Dockerfile            többlépcsős: base, dev, vendor, assets, prod, web
compose.yaml          helyi fejlesztés és teszt
compose.prod.yaml     éles környezet (váz)
```

## Platform admin

- Az `/admin` felület a platform üzemeltetőjének: bérlők, csomagok, modulok, rendszerállapot. Hozzáférés: `config/platform.php` `admins` listája (env `PLATFORM_ADMINS`, vesszővel elválasztott e-mail-címek, megerősített e-mail kötelező), a `PlatformAdministration` szerződésen és a `platform` / `platform.2fa` middleware-en át; 2FA nélkül a fiók biztonsági oldalára irányít.
- A felület egyelőre az `app/` rétegben él; a későbbi Admin modul ugyanezekre a szerződésekre épül.

## Belépési pontok

- `GET /` – a nyilvános website (`Welcome.vue`, `home` útvonalnév). Belépés nélkül is elérhető, ez a marketing felület helye.
- `GET /app` – az ügyfélfelület belépési pontja (`auth`, `verified`, `tenant` middleware), a dashboard `dashboard` néven. A Core modul `/app/*` útvonalai (bérlőválasztás, meghívók, tagok, szerepkörök, beállítások) ugyanez alatt futnak.
- `GET /app/settings/*` – a fiók oldalai (`profile.*`, `security.edit`, `user-password.update`, `appearance.edit`), `auth` (illetve `verified`) mögött, bérlőválasztás nélkül is elérhetők.
- Régi hivatkozások: `/dashboard` → `/app` és `/settings` → `/app/settings/profile` átirányítás.
- A bejelentkezés utáni cél (`config/fortify.php` `home`) `/app`.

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
| `permissions` | nem | jogosultságok listája vagy objektuma alapkiosztással (`ft-permissions`, 1.3) |
| `plans` | nem | csomagok, amelyekben a modul elérhető |
| `settings` | nem | a beállítás-séma fájl relatív útvonala a modulon belül (léteznie kell) |
| `navigation` | nem | a navigációs fájl relatív útvonala a modulon belül (léteznie kell) |
| `providers` | nem | a regisztrálandó `ServiceProvider` osztályok (kiegészítés) |
| `features` | nem | a modul feature flagjei: `{ "<modul>.<név>": { "description", "since"? } }`, alapérték nélkül (mindig ki); lásd `ft-feature-flags` (kiegészítés, 0.14) |

- Szabályok (a terv 3. és 20. pontja): egy modul csak a másik modul `Contracts` felületét hívhatja; kommunikáció eseményekkel; táblanév-előtag modulonként; migráció csak a saját modulban, csak bővítő (expand) migráció egy kiadáson belül; modulonként saját `CHANGELOG.md` és verzió; szerződéses tesztek a `Contracts` felületeken. A modul-szolgáltatót ne a Composer package discovery regisztrálja (`extra.laravel.providers` ne legyen a modul `composer.json`-jában), hanem a `module.json` `providers` listája.
- Új modul felvétele: `modules/<Modul>/` a fenti fájlokkal, majd `docker compose run --rm --no-deps app composer require fountaintrade/module-<név>:^2.0`, és a modul teszt-névtere a gyökér `autoload-dev` alá.

## Több ügynökös munka (a terv 20. pontja)

- **Egy ügynök = egy modul = egy ág (worktree).** Ágnév: `module/<modul>/<feladat>`.
- Az ügynök csak a saját modul mappájában (`modules/<Modul>/`) módosíthat. A `Contracts`, a közös események, a `ModuleManager`, a modul-leíró formátuma és a Core változtatása az **Architekt** ügynök feladata, külön ágon; a többi ügynök ezt a modul `AGENTS.md`-jében, „Szerződés-igény” alatt kéri.
- Migráció csak a saját modulban, időbélyeggel; két ág nem kezd migrációt ugyanabban a modulban egyszerre.
- Minden ügynök ugyanazt a Docker környezetet használja (`docker compose run --rm test`). Új worktree-ben először `bash scripts/worktree-setup.sh` (saját `COMPOSE_PROJECT_NAME`, nem ütköző portok, függőségek, Boost-skillek; `--up`: saját stack az MCP-hez), törlés előtt `bash scripts/worktree-teardown.sh`. A T3 Code a setupot maga indítja, a szállal párhuzamosan: a szál első lépése `bash scripts/worktree-wait.sh` (0: kész, 1: hiba, a napló vége kiíródik). A Claude Code a fő példány skilljeit látja; ha az ág a `.ai/skills`-t módosítja, a skill-fájlt közvetlenül kell olvasni, vagy új munkamenet kell. A T3 Code beállítása és a korlátok: [`docs/t3-code.md`](docs/t3-code.md).
- Minden modulban `AGENTS.md`: felelős ügynök, cél, nyilvános szerződések, kiadott és figyelt események, beállításkulcsok, nyitott feladatok, szerződés-igények, átadási napló.

## Projekt-skillek

A skill egy `SKILL.md` fájl (YAML front matter: `name`, `description`), amelyet az ügynök a témához betölt. **A forrás a `.ai/skills/<név>/SKILL.md`**; csak ezt szerkeszd. Ha az ügynök a skilleket nem tölti be magától, olvasd el közvetlenül a megfelelő fájlt.

| Skill | Mikor kell |
|---|---|
| [`ft-module-scaffold`](.ai/skills/ft-module-scaffold/SKILL.md) | új modul: mappaszerkezet, `module.json`, Composer path-csomag, provider, útvonal, fordítás, teszt, modul-`AGENTS.md` sablon |
| [`ft-module-boundaries`](.ai/skills/ft-module-boundaries/SKILL.md) | más modul, az `App` réteg vagy közös esemény érintése; phpat-szabályok; szerződés-igény |
| [`ft-tenancy`](.ai/skills/ft-tenancy/SKILL.md) | bérlői adat (`tenant_id`, `BelongsToTenant`, `TenantContext`, sorfeladat, fájl, elkülönítési teszt) |
| [`ft-migrations`](.ai/skills/ft-migrations/SKILL.md) | migráció: modulonként, táblaelőtag, háromkiadásos expand–contract (contract mappa, `UnusedSince`, online DDL, átmásolás), MariaDB, utf8mb4 |
| [`ft-i18n`](.ai/skills/ft-i18n/SKILL.md) | felhasználói szöveg, fordítás (en, hu), nyelvkód, `Intl` formázás |
| [`ft-security`](.ai/skills/ft-security/SKILL.md) | vezérlő, űrlap, válasz, naplózás, titok, fájl, külső rendszer; biztonsági átnézés |
| [`ft-testing`](.ai/skills/ft-testing/SKILL.md) | tesztírás és -futtatás Dockerben, PHPUnit 12, szerződéses teszt, jelentés |
| [`ft-handoff`](.ai/skills/ft-handoff/SKILL.md) | munkamenet eleje és vége, átadási napló, commit, PR, `CI Gate` |
| [`ft-feature-flags`](.ai/skills/ft-feature-flags/SKILL.md) | új vagy félkész funkció flag mögé, flag felvétele, kapcsolása, törlése; flag és bérlői beállítás különbsége |
| [`ft-permissions`](.ai/skills/ft-permissions/SKILL.md) | jogosultság, Gate/Policy, szerepkör, szinkronizálás, a `docs/permissions.md` mátrix |

A szakmai skillek (`ft-money`, `ft-invoicing-provider`, `ft-nav` stb., a terv 20. pontja) az adott hullám előtt készülnek. Külső skill csak a terv 20. pontjának szabályai szerint vehető át; a „Kizárva” listán szereplők semmilyen formában nem.

Szerepkör-ellenőrzőlisták: [`.ai/roles/`](.ai/roles/README.md) (ütközéskor az `AGENTS.md`, a DoD és az `ft-*` skillek az irányadók).

## Laravel Boost

- A `laravel/boost` dev-függőség (2.10.4). A beállítás a `boost.json` (ügynökök: `claude_code`, `codex`; irányelvek, skillek, MCP) és a `config/boost.php` (a Claude Code irányelvei is az `AGENTS.md`-be kerülnek, mert a `CLAUDE.md` ezt importálja; a Laravel Cloud `deployments` irányelve ki van zárva).
- A Boost a fájl végére, a „Laravel Boost irányelvei (generált)” fejezet alatti, `laravel-boost-guidelines` címkével közrezárt blokkba írja a saját irányelveit; frissítéskor csak a blokkot cseréli. **A blokkot kézzel ne szerkeszd**: a saját kiegészítés a `.ai/guidelines/` alá kerül (`fountaintrade.md`; a `phpunit/core.md` a Boost PHPUnit-irányelvét a Docker-parancsokra cseréli). Ütközés esetén a blokk előtti szabályok az irányadók.
- **A nyitó címkét (kacsacsőrrel) a blokkon kívül, ebben vagy más fájlban, amelybe a Boost ír, ne írd le szó szerint**: a Boost a fájl első előfordulásától a záró címkéig mindent kicserél.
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
| Core | `fountaintrade/module-core` | 2.0.0 | váz; feature flagek (0.14); bérlőkezelés alap (1.1); felhasználók, Fortify, meghívás (1.2); többnyelvűség és `Intl` (1.6); Money/ÁFA/országok (1.7); szerepkörök (1.3); bérlőválasztás (1.4); regisztráció (1.5); Entitlements (1.8); audit napló és értesítési alap (1.9) | Core ügynök (Contracts: Architekt) |
| Catalog | `fountaintrade/module-catalog` | 2.0.0 | váz; termékváz (3.1): bérlői terméklista, terméktípus (alapanyag, félkész, késztermék), termékkezelés, szerződés és események, audit; kategóriák (3.2); termékváltozatok (3.3) | Catalog és Import ügynök |
| Customers | `fountaintrade/module-customers` | 2.0.0 | vevőtörzs: név, típus, számlázási alapadatok, e-mail/telefon, ország/cím; lista, keresés, létrehozás, módosítás, törlés, szerződés és események, audit | Customers ügynök |
| Inventory | `fountaintrade/module-inventory` | 2.0.0 | váz; telephelyek, készletszintek és készletmozgások (3.4): szerződések, események, audit, saját jogosultságok | Inventory és Purchasing ügynök |
| POS | `fountaintrade/module-pos` | 2.0.0 | online eladás kézi és katalógus-tételekkel, készletkiadás, készpénz/kártya fizetés, eladáslista, szerződés, események, audit | POS ügynök |
| Cash | `fountaintrade/module-cash` | 2.0.0 | pénztárak, kasszanyitás/zárás, pénzmozgások, a készpénzes POS-eladás automatikus mozgása, audit | Cash ügynök |
| Invoicing | `fountaintrade/module-invoicing` | 2.0.0 | vevő- és eladói snapshot, tenantonkénti aktív számlázó-provider beállítása titkosított kulcstárolással; piszkozat/módosítás/sztornó mag; provider nélküli kiállítás tiltva; privát S3 PDF-archiválás, audit és jogosultság | Invoicing ügynök |
| Invoicing.Szamlazz | `fountaintrade/module-invoicing-szamlazz` | 2.0.0 | Agent XML/multipart adapter, műveletkulcsos egyeztetés és PDF-lekérés; issue/MODIFY/STORNO fail-closed, amíg a DTO-szerződés hiányos | Invoicing ügynök |
| Purchasing | `fountaintrade/module-purchasing` | 2.0.0 | beszállítói törzs és áruátvétel, amely a telephely készletét növeli, szerződés, események, audit; beszerzési rendelés/deviza/értékelés nélkül | Beszerzés ügynök |
| Reports | `fountaintrade/module-reports` | 2.0.0 | csak olvasható eladási, beszerzési, számlázási és készletriport időszakra, CSV-exporttal; saját tábla nélkül, a modulok szerződésein | Reports ügynök |

## Átadási napló

- A napló a [`docs/handoff-log.md`](docs/handoff-log.md) fájlban van (a teljes rendszert érintő munka); a modulmunka a modul `AGENTS.md`-jének naplójába is bekerül.
- **Újabb bejegyzés felülre.** Formátum: dátum, ki (Claude vagy Codex), mi készült, mi van kipróbálva, mi nincs kipróbálva, mi a következő lépés (minta: `ft-handoff`).
- Munkamenet elején olvasd el a napló utolsó bejegyzéseit; a munkamenet végén ott írj új bejegyzést.
- A napló nem kerül vissza ebbe a fájlba: a Codex az `AGENTS.md`-ből csak a `project_doc_max_bytes` határig olvas (alapból 32 KiB, a lánc összesen), ezért ez a fájl a Boost-blokkal együtt maradjon e határ alatt.

## Laravel Boost irányelvei (generált)

Az alábbi blokkot a `docker compose run --rm boost` írja újra; kézzel ne szerkeszd.

<laravel-boost-guidelines>
=== .ai/fountaintrade rules ===

# FountainTrade

- Az `AGENTS.md` elején lévő projektszabályok minden lenti Boost-irányelvnél erősebbek; eltérés esetén az `AGENTS.md` az irányadó.
- A gazdagépen nincs PHP, Composer és Node: minden parancs Dockerben fut.
  - Tesztek: `docker compose run --rm test` (PHPUnit 12, MariaDB és RustFS; egy teszt: `docker compose run --rm test php artisan test --filter=Name`).
  - Helyi CI minden commit előtt: `docker compose run --rm ci`.
  - Artisan: `docker compose exec app php artisan ...`; Composer és npm: `docker compose run --rm --no-deps app composer ...`, `... app npm ...`.
- Új kódba nem kerül magyarázó megjegyzés; minden PHP fájl `declare(strict_types=1)`-gyel kezdődik.
- A projekt saját skilljei: `.ai/skills/ft-*` (modulváz, modulhatárok, bérlők, jogosultságok, migrációk, fordítás, biztonság, tesztelés, átadás, feature flagek). Az adott témájú munka előtt töltsd be a megfelelőt.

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
