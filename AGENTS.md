# FountainTrade 2.0 â€“ projekt-Ă¶sszefoglalĂł

## 2026-12-04 migrációs irány

A tulajdonos döntése alapján a FountainTrade 2.0 cél-backendje Laravel for Rust. A további PHP-központú technológiai és futtatási szabályok csak az átmeneti PHP referenciára vonatkoznak; a Rust alkalmazás szabályait a `rust/AGENTS.md` adja. A PHP 8.5/Laravel 13 itt átmeneti referencia és migrációs alap, az 1.x külön karbantartási termék. A Rust framework béta, ezért a változtatás nem jelent production cutovert: a 0.16 próbaszelet (session auth, MariaDB, tenant isolation, Inventory művelet, tenant-azonosítós queue job, Vue/Inertia és reprodukálható build) minden kapuját külön igazolni kell. Az irány, kockázatok és teljes cutover-feltételek a `docs/fountaintrade-plan.md` 27. pontjában vannak.

Ezt a fĂˇjlt a Claude Ă©s a Codex is olvassa, Ă©s mindkettĹ‘ frissĂ­ti. A `CLAUDE.md` ide mutat. A modulokra vonatkozĂł rĂ©szletek a `modules/<Modul>/AGENTS.md` fĂˇjlokban vannak; ez a fĂˇjl csak a teljes rendszerre vonatkozĂł dĂ¶ntĂ©seket Ă©s a modul-Ă¶sszesĂ­tĹ‘t tartja.

## NĂ©vhasznĂˇlat

- **BelsĹ‘ nĂ©v: FountainTrade.** A tĂˇr, a Composer-csomagok, a nĂ©vterek (`FountainTrade\`), a modulok, a fĂˇjlnevek Ă©s a belsĹ‘ dokumentĂˇciĂł elnevezĂ©sei maradnak. ĂtnevezĂ©s nem rĂ©sze a munkĂˇnak.
- **NyilvĂˇnos mĂˇrka: Vendolum** (`vendolum.com`, jelmondat: â€žClarity in commerce.â€ť). A felhasznĂˇlĂłi felĂĽleten, a marketing oldalon, a levelekben Ă©s a jogi szĂ¶vegekben ez a nĂ©v szerepel; a FountainTrade kĂĽlsĹ‘ szĂ¶vegben nem jelenik meg. DĂ¶ntĂ©s: 2026-11-29 (a `fountaintrade.com` foglalt volt, a rĂ¶vid Ă©letĹ± FountainDesk nevet a Vendolum vĂˇltotta). Arculat: `docs/assets/vendolum-brand-book.pdf`.
- A szolgĂˇltatĂł tovĂˇbbra is a Fountainbridge, a kapcsolattartĂł e-mail `contact@zsoltacsai.com`.

## A terv

- A 2.0 terve: [`docs/fountaintrade-plan.md`](docs/fountaintrade-plan.md). VĂˇltozatlan mĂˇsolat a `zsoltacsai/stock-manager-app` tĂˇr `docs/fountaintrade-2-plan` ĂˇgĂˇrĂłl (`fountaintrade-plan.md`, utoljĂˇra a `37a1ac0` commitbĂłl, 2026-11-28-Ăˇn); ha a terv ott vĂˇltozik, a frissĂ­tĂ©s kĂĽlĂ¶n `docs:` commitban kerĂĽl Ăˇt.
- Ăšj fejlesztĂ©s elĹ‘tt olvasd el a terv Ă©rintett pontjait, legalĂˇbb: 1. (alapdĂ¶ntĂ©sek), 3. (modulrendszer), 11. (technolĂłgia, Docker), 20. (ĂĽgynĂ¶k-szabĂˇlyok), 25. (megvalĂłsĂ­tĂˇsi terv), 26. (production-first).
- Az 1.x (`stock-manager-app`) kĂłdjĂˇt nem portoljuk soronkĂ©nt; az ĂĽzleti szabĂˇlyai Ă©s tesztjei specifikĂˇciĂłkĂ©nt szolgĂˇlnak. Abban a tĂˇrban ne mĂłdosĂ­ts semmit a 2.0 munkĂˇja sorĂˇn.

## MunkamegĂˇllapodĂˇs

- A tulajdonos elsĹ‘dleges nyelve a magyar: a dokumentĂˇciĂł, az `AGENTS.md` fĂˇjlok Ă©s a jelentĂ©sek magyarul kĂ©szĂĽlnek. A kĂłd, a commit-ĂĽzenetek, az Ăˇgnevek Ă©s a fĂˇjlnevek angolul.
- Tiszta kĂłd. **Ăšj kĂłdba nem kerĂĽl magyarĂˇzĂł megjegyzĂ©s.** (A PHPDoc tĂ­pusjelĂ¶lĂ©s, pl. `@param array<string, string>`, nem magyarĂˇzĂł megjegyzĂ©s, hasznĂˇlhatĂł.)
- Minden sajĂˇt PHP fĂˇjl `declare(strict_types=1)`-gyel kezdĹ‘dik; a Pint `declare_strict_types` szabĂˇlya ezt kikĂ©nyszerĂ­ti az `app/`, `modules/`, `tests/`, `database/`, `routes/` alatt.
- Git: kis, logikus commitok, conventional commit ĂĽzenettel (`feat:`, `fix:`, `chore:`, `build:`, `docs:`, `test:`, `style:`, `refactor:`). A commit ĂĽzenetekben **nincs AI-hivatkozĂˇs Ă©s nincs `Co-Authored-By` sor**.
- Minden munkamenet elejĂ©n olvasd el ezt a fĂˇjlt, a [`docs/handoff-log.md`](docs/handoff-log.md) utolsĂł bejegyzĂ©seit Ă©s az Ă©rintett modul `AGENTS.md`-jĂ©t. A munkamenet vĂ©gĂ©n Ă­rj Ăşj bejegyzĂ©st (oda Ă©s a modul naplĂłjĂˇba is, ha modult Ă©rintett).
- KĂłdmĂłdosĂ­tĂˇs elĹ‘tt nĂ©zd meg, hogy a kĂ©rt dolog nincs-e mĂˇr megcsinĂˇlva (naplĂł, `CHANGELOG.md`, `README.md`). Ne Ă­rj felĂĽl olyan javĂ­tĂˇst, ami a naplĂłban szerepel.
- **Ami nincs kiprĂłbĂˇlva, arrĂłl nem ĂˇllĂ­tjuk, hogy mĹ±kĂ¶dik.** A jelentĂ©sben Ă©s a naplĂłban kĂĽlĂ¶n szerepeljen, mi lett tĂ©nylegesen lefuttatva.
- Definition of done (PR, modul, kiadĂˇs) Ă©s az elfogadĂˇsi feltĂ©telek formĂˇja: [`docs/definition-of-done.md`](docs/definition-of-done.md); a PR-sablon ennek ellenĹ‘rzĹ‘listĂˇja.

## RĂ¶gzĂ­tett technolĂłgiai dĂ¶ntĂ©sek

| TĂ©ma | DĂ¶ntĂ©s |
|---|---|
| PHP | **8.5 a minimum, ez alatt nem fut** (`composer.json`: `"php": "^8.5"`, `config.platform.php` = `8.5.0`). 8.5 alatti PHP-t sem fejlesztĂ©sben, sem tesztben, sem az image-ben nem hasznĂˇlunk. |
| Keretrendszer | Laravel 13, a hivatalos Vue starter kit alapjĂˇn (Inertia 3 + Vue 3 + Vite+, Fortify) |
| AdatbĂˇzis | **MariaDB** Ă©lesben Ă©s tesztben (12.3 LTS, rĂ¶gzĂ­tett verziĂł); SQLite csak gyors egysĂ©gtesztekhez |
| Cache, munkamenet, sor | Redis (`phpredis`) |
| ObjektumtĂˇr | `s3` lemez (`league/flysystem-aws-s3-v3`), path-style vĂ©gponttal. **Helyben Ă©s tesztben RustFS** (`rustfs/rustfs`, rĂ¶gzĂ­tett verziĂł); **Ă©lesben szolgĂˇltatott S3** (a szolgĂˇltatĂł mĂ©g nincs kivĂˇlasztva), a `compose.prod.yaml`-ban nincs objektumtĂˇr-kontĂ©ner. A MinIO kiesett (a hivatalos image megszĹ±nt, a fork egyetlen szereplĹ‘tĹ‘l fĂĽgg). |
| Webszerver | **php-fpm + nginx** (nem FrankenPHP) |
| FuttatĂˇs | Docker mindenhol; a gazdagĂ©pen nem kell PHP, Composer vagy Node |
| Tesztek | PHPUnit (a starter kit alapĂ©rtelmezĂ©se), `docker compose run --rm test`, kĂĽlĂ¶n MariaDB tesztadatbĂˇzison |
| MinĹ‘sĂ©g | Pint (`declare_strict_types`), Larastan (level 7), modulhatĂˇr-szabĂˇlyok phpat-tel (`phpat/phpat` 0.12, a Larastannal egyĂĽtt fut) |
| CI | GitHub Actions (`.github/workflows/ci.yml`) self-hosted runneren (`[self-hosted, linux, fountaintrade]`), a jobok a tĂˇr `Dockerfile`-jĂˇbĂłl Ă©s `compose.yaml`-jĂˇbĂłl dolgoznak; helyben ugyanez: `docker compose run --rm ci`. KĂ¶telezĹ‘ ellenĹ‘rzĂ©s: `CI Gate`. |
| KĂ¶rnyezetek | helyi: `compose.yaml`; Ă©les: `compose.prod.yaml` â€“ **kĂĽlĂ¶n fĂˇjl, nem azonos** (production-first, a terv 26. pontja) |
| AI-ĂĽgynĂ¶kĂ¶k | Laravel Boost (`laravel/boost` 2.10, dev-fĂĽggĹ‘sĂ©g): irĂˇnyelvek, skillek, MCP-szerver a kontĂ©nerben; a projekt skilljei a `.ai/skills/ft-*` alatt (lĂˇsd lent) |

Windows: a tĂˇr Ă©s minden bind mount ASCII-s Ăştvonalon legyen (pl. `C:\work\fountaintrade`); Ă©kezetes Ăştvonalon a PHP `proc_open` hibĂˇzott.

## FuttatĂˇs Ă©s tesztelĂ©s

A rĂ©szletes parancsok a `README.md`-ben vannak. A legfontosabbak:

- IndĂ­tĂˇs: `docker compose up -d` (az elsĹ‘ indĂ­tĂˇs lĂ©pĂ©sei a README-ben).
- Tesztek: `docker compose run --rm test` â€“ ez a teljes tesztkĂ©szletet futtatja a `mariadb-test` szolgĂˇltatĂˇson. Minden ĂĽgynĂ¶k ezt a parancsot hasznĂˇlja.
- Composer Ă©s npm csak a kontĂ©nerben: `docker compose run --rm --no-deps app composer ...`, `... app npm ...`. A `vendor/` Ă©s a `node_modules/` nevesĂ­tett volume-ban van.
- Pint: `docker compose run --rm --no-deps app vendor/bin/pint`; Larastan: `... app vendor/bin/phpstan analyse --memory-limit=1G`.
- Helyi CI (ugyanazok a lĂ©pĂ©sek, mint a workflow-ban): `docker compose run --rm ci`; egy lĂ©pĂ©s: `docker compose run --rm --no-deps ci lint|static|frontend|deploy`, illetve `docker compose run --rm ci tests|compat` (worktree-ben a compat: `bash scripts/ci-compat.sh`). Commit elĹ‘tt fusson zĂ¶lden.

## CI

- A workflow: `.github/workflows/ci.yml`; jobok: `lint`, `static`, `tests`, `frontend`, `deploy` (shellcheck, bats), `compat` (az elĹ‘zĹ‘ kiadĂˇs az Ăşj sĂ©mĂˇn, `docs/deploy.md` 7. pont) Ă©s az Ă¶sszesĂ­tĹ‘ **`CI Gate`** (`needs:` mind a hatra, `if: always()`, csak akkor zĂ¶ld, ha mindegyik `success`).
- **PR csak zĂ¶ld `CI Gate`-tel olvad be a `main`-be**; a `main` vĂ©delmĂ©ben ez lesz az egyetlen kĂ¶telezĹ‘ ellenĹ‘rzĂ©s. A telepĂ­tĂ©s kĂ©sĹ‘bb csak zĂ¶ld `CI Gate` Ă©s tag utĂˇn indulhat.
- A workflow lĂ©pĂ©sei Ă©s a `docker compose run --rm ci` (`docker/ci/run.sh`) egyeznek; Ăşj ellenĹ‘rzĂ©s mindkettĹ‘be egyszerre kerĂĽl (a `run.sh`-ba, a workflow ezt hĂ­vja).
- ModulhatĂˇrok (phpat, `tests/Architecture/ModuleBoundaries.php`, a Larastannal fut): modulbĂłl mĂˇs modulnak csak a `Contracts` Ă©s `Events` nĂ©vtere hasznĂˇlhatĂł; az `App` Ă©s a `Database` rĂ©teg modulbĂłl csak `Contracts`-ot Ă©s `Events`-et hasznĂˇlhat; modul nem hivatkozhat az `App\Http` alĂˇ. Ezek a szabĂˇlyok az Architekt hatĂˇskĂ¶rĂ©be tartoznak; mĂˇs ĂĽgynĂ¶k nem lazĂ­that rajtuk.
- FuttatĂł: self-hosted runner (`[self-hosted, linux, fountaintrade]`) Docker-kontĂ©nerben (`ops/ci-runner/`, pĂ©ldĂˇny: `b16-docker-1` a B16G314 gĂ©pen), kĂĽlĂ¶n `docker:dind` dĂ©monnal; kezelĂ©se a `docs/ci-runner.md`-ben. A tĂˇr: `https://github.com/zsoltacsai/fountaintrade` (privĂˇt). A `main` vĂ©dett (kĂ¶telezĹ‘ PR Ă©s `CI Gate`, adminra is), oda kĂ¶zvetlenĂĽl nem pusholunk. Az actionĂ¶k fĹ‘verziĂłra rĂ¶gzĂ­tettek. A workflow-t mĂłdosĂ­tĂˇs utĂˇn `actionlint`-tel kell ellenĹ‘rizni (`rhysd/actionlint:1.7.12` image, a `.github/actionlint.yaml` ismeri a `fountaintrade` cĂ­mkĂ©t).

## Szerkezet

```
app/                  keretrendszer-ragasztĂł (szolgĂˇltatĂłk, a starter kit vezĂ©rlĹ‘i)
app/Modules/          ModuleManager, ModuleManifest, InvalidModuleManifest
modules/<Modul>/      egy modul = egy Composer path-csomag (fountaintrade/module-<nĂ©v>)
  module.json         a modul leĂ­rĂłja
  composer.json       csomagnĂ©v, verziĂł (egyezik a module.json verziĂłjĂˇval), PSR-4 autoload
  AGENTS.md           a modul ĂĽgynĂ¶ki leĂ­rĂˇsa Ă©s naplĂłja
  CHANGELOG.md        a modul vĂˇltozĂˇsnaplĂłja
  src/                Providers, Contracts, Events, Models, Services, Http ...
  tests/              a modul tesztjei (a phpunit.xml Modules tesztkĂ©szlete)
.ai/skills/ft-*/      a projekt sajĂˇt skilljei (SKILL.md), ez a forrĂˇs
.ai/roles/            szerepkĂ¶r-ellenĹ‘rzĹ‘listĂˇk
.ai/guidelines/       sajĂˇt Boost-irĂˇnyelvek (a generĂˇlt Boost-blokkba kerĂĽlnek)
docs/                 a terv, az ĂˇtadĂˇsi naplĂł (handoff-log.md), ĂĽzemeltetĂ©si leĂ­rĂˇsok
loadtest/             terhelĂ©ses teszt (0.9): eldobhatĂł sĂ©ma, generĂˇtor, mĂ©rĹ‘ vĂ©gpontok, k6 (docs/load-test.md)
ops/                  ci-runner; deploy: ft-deploy kĂ©k-zĂ¶ld telepĂ­tĹ‘ (docs/deploy.md); backup: ft-backup (docs/backup.md); deploy-sim: e2e
scripts/              worktree-setup.sh, worktree-wait.sh, worktree-teardown.sh (Ă©s .ps1 hĂ­vĂłk)
docker/               php Ă©s nginx konfigurĂˇciĂł
Dockerfile            tĂ¶bblĂ©pcsĹ‘s: base, dev, vendor, assets, prod, web
compose.yaml          helyi fejlesztĂ©s Ă©s teszt
compose.prod.yaml     Ă©les kĂ¶rnyezet (vĂˇz)
```

## Platform admin

- Az `/admin` felĂĽlet a platform ĂĽzemeltetĹ‘jĂ©nek: bĂ©rlĹ‘k, csomagok, modulok, rendszerĂˇllapot. HozzĂˇfĂ©rĂ©s: `config/platform.php` `admins` listĂˇja (env `PLATFORM_ADMINS`, vesszĹ‘vel elvĂˇlasztott e-mail-cĂ­mek, megerĹ‘sĂ­tett e-mail kĂ¶telezĹ‘), a `PlatformAdministration` szerzĹ‘dĂ©sen Ă©s a `platform` / `platform.2fa` middleware-en Ăˇt; 2FA nĂ©lkĂĽl a fiĂłk biztonsĂˇgi oldalĂˇra irĂˇnyĂ­t.
- A felĂĽlet egyelĹ‘re az `app/` rĂ©tegben Ă©l; a kĂ©sĹ‘bbi Admin modul ugyanezekre a szerzĹ‘dĂ©sekre Ă©pĂĽl.

## BelĂ©pĂ©si pontok

- `GET /` â€“ a nyilvĂˇnos website (`Welcome.vue`, `home` ĂştvonalnĂ©v). BelĂ©pĂ©s nĂ©lkĂĽl is elĂ©rhetĹ‘, ez a marketing felĂĽlet helye.
- `GET /app` â€“ az ĂĽgyfĂ©lfelĂĽlet belĂ©pĂ©si pontja (`auth`, `verified`, `tenant` middleware), a dashboard `dashboard` nĂ©ven. A Core modul `/app/*` Ăştvonalai (bĂ©rlĹ‘vĂˇlasztĂˇs, meghĂ­vĂłk, tagok, szerepkĂ¶rĂ¶k, beĂˇllĂ­tĂˇsok) ugyanez alatt futnak.
- `GET /app/settings/*` â€“ a fiĂłk oldalai (`profile.*`, `security.edit`, `user-password.update`, `appearance.edit`), `auth` (illetve `verified`) mĂ¶gĂ¶tt, bĂ©rlĹ‘vĂˇlasztĂˇs nĂ©lkĂĽl is elĂ©rhetĹ‘k.
- RĂ©gi hivatkozĂˇsok: `/dashboard` â†’ `/app` Ă©s `/settings` â†’ `/app/settings/profile` ĂˇtirĂˇnyĂ­tĂˇs.
- A bejelentkezĂ©s utĂˇni cĂ©l (`config/fortify.php` `home`) `/app`.

## Modulrendszer

- SajĂˇt, vĂ©kony `ModuleManager` (nem `nwidart/laravel-modules`). A gyĂ¶kĂ©r `composer.json` a `modules/*` mappĂˇt path-repositorykĂ©nt (symlinkkel) hĂşzza be; minden modul szerepel a gyĂ¶kĂ©r `require` listĂˇjĂˇban.
- A `App\Providers\ModuleServiceProvider` a `modules/` mappĂˇt olvassa: minden almappĂˇban kĂ¶telezĹ‘ a `module.json`; a leĂ­rĂł hibĂˇja, ismeretlen kulcs, hiĂˇnyzĂł vagy nem megfelelĹ‘ verziĂłjĂş fĂĽggĹ‘sĂ©g, kĂ¶rkĂ¶rĂ¶s fĂĽggĹ‘sĂ©g, nĂ©vĂĽtkĂ¶zĂ©s vagy a `composer.json`-tĂłl eltĂ©rĹ‘ verziĂł esetĂ©n az alkalmazĂˇs **nem indul** (`InvalidModuleManifest`). A modulok fĂĽggĹ‘sĂ©gi sorrendben tĂ¶ltĹ‘dnek be.
- A `module.json` mezĹ‘i (a terv 3. pontja szerint, kĂ©t kiegĂ©szĂ­tĂ©ssel):

| Kulcs | KĂ¶telezĹ‘ | Tartalom |
|---|---|---|
| `name` | igen | kebab-case nĂ©v (`invoicing-szamlazz`) |
| `version` | igen | szemantikus verziĂł (`2.0.0`), egyezik a modul `composer.json` verziĂłjĂˇval |
| `description` | nem | rĂ¶vid leĂ­rĂˇs (kiegĂ©szĂ­tĂ©s) |
| `requires` | nem | `{ "modulnĂ©v": "Composer-kĂ©nyszer" }`, pl. `{ "core": "^2.0" }` |
| `provides` | nem | kĂ©pessĂ©gek listĂˇja (pl. `invoice-provider`) |
| `permissions` | nem | jogosultsĂˇgok listĂˇja vagy objektuma alapkiosztĂˇssal (`ft-permissions`, 1.3) |
| `plans` | nem | csomagok, amelyekben a modul elĂ©rhetĹ‘ |
| `settings` | nem | a beĂˇllĂ­tĂˇs-sĂ©ma fĂˇjl relatĂ­v Ăştvonala a modulon belĂĽl (lĂ©teznie kell) |
| `navigation` | nem | a navigĂˇciĂłs fĂˇjl relatĂ­v Ăştvonala a modulon belĂĽl (lĂ©teznie kell) |
| `providers` | nem | a regisztrĂˇlandĂł `ServiceProvider` osztĂˇlyok (kiegĂ©szĂ­tĂ©s) |
| `features` | nem | a modul feature flagjei: `{ "<modul>.<nĂ©v>": { "description", "since"? } }`, alapĂ©rtĂ©k nĂ©lkĂĽl (mindig ki); lĂˇsd `ft-feature-flags` (kiegĂ©szĂ­tĂ©s, 0.14) |

- SzabĂˇlyok (a terv 3. Ă©s 20. pontja): egy modul csak a mĂˇsik modul `Contracts` felĂĽletĂ©t hĂ­vhatja; kommunikĂˇciĂł esemĂ©nyekkel; tĂˇblanĂ©v-elĹ‘tag modulonkĂ©nt; migrĂˇciĂł csak a sajĂˇt modulban, csak bĹ‘vĂ­tĹ‘ (expand) migrĂˇciĂł egy kiadĂˇson belĂĽl; modulonkĂ©nt sajĂˇt `CHANGELOG.md` Ă©s verziĂł; szerzĹ‘dĂ©ses tesztek a `Contracts` felĂĽleteken. A modul-szolgĂˇltatĂłt ne a Composer package discovery regisztrĂˇlja (`extra.laravel.providers` ne legyen a modul `composer.json`-jĂˇban), hanem a `module.json` `providers` listĂˇja.
- Ăšj modul felvĂ©tele: `modules/<Modul>/` a fenti fĂˇjlokkal, majd `docker compose run --rm --no-deps app composer require fountaintrade/module-<nĂ©v>:^2.0`, Ă©s a modul teszt-nĂ©vtere a gyĂ¶kĂ©r `autoload-dev` alĂˇ.

## TĂ¶bb ĂĽgynĂ¶kĂ¶s munka (a terv 20. pontja)

- **Egy ĂĽgynĂ¶k = egy modul = egy Ăˇg (worktree).** ĂgnĂ©v: `module/<modul>/<feladat>`.
- Az ĂĽgynĂ¶k csak a sajĂˇt modul mappĂˇjĂˇban (`modules/<Modul>/`) mĂłdosĂ­that. A `Contracts`, a kĂ¶zĂ¶s esemĂ©nyek, a `ModuleManager`, a modul-leĂ­rĂł formĂˇtuma Ă©s a Core vĂˇltoztatĂˇsa az **Architekt** ĂĽgynĂ¶k feladata, kĂĽlĂ¶n Ăˇgon; a tĂ¶bbi ĂĽgynĂ¶k ezt a modul `AGENTS.md`-jĂ©ben, â€žSzerzĹ‘dĂ©s-igĂ©nyâ€ť alatt kĂ©ri.
- MigrĂˇciĂł csak a sajĂˇt modulban, idĹ‘bĂ©lyeggel; kĂ©t Ăˇg nem kezd migrĂˇciĂłt ugyanabban a modulban egyszerre.
- Minden ĂĽgynĂ¶k ugyanazt a Docker kĂ¶rnyezetet hasznĂˇlja (`docker compose run --rm test`). Ăšj worktree-ben elĹ‘szĂ¶r `bash scripts/worktree-setup.sh` (sajĂˇt `COMPOSE_PROJECT_NAME`, nem ĂĽtkĂ¶zĹ‘ portok, fĂĽggĹ‘sĂ©gek, Boost-skillek; `--up`: sajĂˇt stack az MCP-hez), tĂ¶rlĂ©s elĹ‘tt `bash scripts/worktree-teardown.sh`. A T3 Code a setupot maga indĂ­tja, a szĂˇllal pĂˇrhuzamosan: a szĂˇl elsĹ‘ lĂ©pĂ©se `bash scripts/worktree-wait.sh` (0: kĂ©sz, 1: hiba, a naplĂł vĂ©ge kiĂ­rĂłdik). A Claude Code a fĹ‘ pĂ©ldĂˇny skilljeit lĂˇtja; ha az Ăˇg a `.ai/skills`-t mĂłdosĂ­tja, a skill-fĂˇjlt kĂ¶zvetlenĂĽl kell olvasni, vagy Ăşj munkamenet kell. A T3 Code beĂˇllĂ­tĂˇsa Ă©s a korlĂˇtok: [`docs/t3-code.md`](docs/t3-code.md).
- Minden modulban `AGENTS.md`: felelĹ‘s ĂĽgynĂ¶k, cĂ©l, nyilvĂˇnos szerzĹ‘dĂ©sek, kiadott Ă©s figyelt esemĂ©nyek, beĂˇllĂ­tĂˇskulcsok, nyitott feladatok, szerzĹ‘dĂ©s-igĂ©nyek, ĂˇtadĂˇsi naplĂł.

## Projekt-skillek

A skill egy `SKILL.md` fĂˇjl (YAML front matter: `name`, `description`), amelyet az ĂĽgynĂ¶k a tĂ©mĂˇhoz betĂ¶lt. **A forrĂˇs a `.ai/skills/<nĂ©v>/SKILL.md`**; csak ezt szerkeszd. Ha az ĂĽgynĂ¶k a skilleket nem tĂ¶lti be magĂˇtĂłl, olvasd el kĂ¶zvetlenĂĽl a megfelelĹ‘ fĂˇjlt.

| Skill | Mikor kell |
|---|---|
| [`ft-module-scaffold`](.ai/skills/ft-module-scaffold/SKILL.md) | Ăşj modul: mappaszerkezet, `module.json`, Composer path-csomag, provider, Ăştvonal, fordĂ­tĂˇs, teszt, modul-`AGENTS.md` sablon |
| [`ft-module-boundaries`](.ai/skills/ft-module-boundaries/SKILL.md) | mĂˇs modul, az `App` rĂ©teg vagy kĂ¶zĂ¶s esemĂ©ny Ă©rintĂ©se; phpat-szabĂˇlyok; szerzĹ‘dĂ©s-igĂ©ny |
| [`ft-tenancy`](.ai/skills/ft-tenancy/SKILL.md) | bĂ©rlĹ‘i adat (`tenant_id`, `BelongsToTenant`, `TenantContext`, sorfeladat, fĂˇjl, elkĂĽlĂ¶nĂ­tĂ©si teszt) |
| [`ft-migrations`](.ai/skills/ft-migrations/SKILL.md) | migrĂˇciĂł: modulonkĂ©nt, tĂˇblaelĹ‘tag, hĂˇromkiadĂˇsos expandâ€“contract (contract mappa, `UnusedSince`, online DDL, ĂˇtmĂˇsolĂˇs), MariaDB, utf8mb4 |
| [`ft-i18n`](.ai/skills/ft-i18n/SKILL.md) | felhasznĂˇlĂłi szĂ¶veg, fordĂ­tĂˇs (en, hu), nyelvkĂłd, `Intl` formĂˇzĂˇs |
| [`ft-security`](.ai/skills/ft-security/SKILL.md) | vezĂ©rlĹ‘, Ĺ±rlap, vĂˇlasz, naplĂłzĂˇs, titok, fĂˇjl, kĂĽlsĹ‘ rendszer; biztonsĂˇgi ĂˇtnĂ©zĂ©s |
| [`ft-testing`](.ai/skills/ft-testing/SKILL.md) | tesztĂ­rĂˇs Ă©s -futtatĂˇs Dockerben, PHPUnit 12, szerzĹ‘dĂ©ses teszt, jelentĂ©s |
| [`ft-handoff`](.ai/skills/ft-handoff/SKILL.md) | munkamenet eleje Ă©s vĂ©ge, ĂˇtadĂˇsi naplĂł, commit, PR, `CI Gate` |
| [`ft-feature-flags`](.ai/skills/ft-feature-flags/SKILL.md) | Ăşj vagy fĂ©lkĂ©sz funkciĂł flag mĂ¶gĂ©, flag felvĂ©tele, kapcsolĂˇsa, tĂ¶rlĂ©se; flag Ă©s bĂ©rlĹ‘i beĂˇllĂ­tĂˇs kĂĽlĂ¶nbsĂ©ge |
| [`ft-permissions`](.ai/skills/ft-permissions/SKILL.md) | jogosultsĂˇg, Gate/Policy, szerepkĂ¶r, szinkronizĂˇlĂˇs, a `docs/permissions.md` mĂˇtrix |

A szakmai skillek (`ft-money`, `ft-invoicing-provider`, `ft-nav` stb., a terv 20. pontja) az adott hullĂˇm elĹ‘tt kĂ©szĂĽlnek. KĂĽlsĹ‘ skill csak a terv 20. pontjĂˇnak szabĂˇlyai szerint vehetĹ‘ Ăˇt; a â€žKizĂˇrvaâ€ť listĂˇn szereplĹ‘k semmilyen formĂˇban nem.

SzerepkĂ¶r-ellenĹ‘rzĹ‘listĂˇk: [`.ai/roles/`](.ai/roles/README.md) (ĂĽtkĂ¶zĂ©skor az `AGENTS.md`, a DoD Ă©s az `ft-*` skillek az irĂˇnyadĂłk).

## Laravel Boost

- A `laravel/boost` dev-fĂĽggĹ‘sĂ©g (2.10.4). A beĂˇllĂ­tĂˇs a `boost.json` (ĂĽgynĂ¶kĂ¶k: `claude_code`, `codex`; irĂˇnyelvek, skillek, MCP) Ă©s a `config/boost.php` (a Claude Code irĂˇnyelvei is az `AGENTS.md`-be kerĂĽlnek, mert a `CLAUDE.md` ezt importĂˇlja; a Laravel Cloud `deployments` irĂˇnyelve ki van zĂˇrva).
- A Boost a fĂˇjl vĂ©gĂ©re, a â€žLaravel Boost irĂˇnyelvei (generĂˇlt)â€ť fejezet alatti, `laravel-boost-guidelines` cĂ­mkĂ©vel kĂ¶zrezĂˇrt blokkba Ă­rja a sajĂˇt irĂˇnyelveit; frissĂ­tĂ©skor csak a blokkot cserĂ©li. **A blokkot kĂ©zzel ne szerkeszd**: a sajĂˇt kiegĂ©szĂ­tĂ©s a `.ai/guidelines/` alĂˇ kerĂĽl (`fountaintrade.md`; a `phpunit/core.md` a Boost PHPUnit-irĂˇnyelvĂ©t a Docker-parancsokra cserĂ©li). ĂśtkĂ¶zĂ©s esetĂ©n a blokk elĹ‘tti szabĂˇlyok az irĂˇnyadĂłk.
- **A nyitĂł cĂ­mkĂ©t (kacsacsĹ‘rrel) a blokkon kĂ­vĂĽl, ebben vagy mĂˇs fĂˇjlban, amelybe a Boost Ă­r, ne Ă­rd le szĂł szerint**: a Boost a fĂˇjl elsĹ‘ elĹ‘fordulĂˇsĂˇtĂłl a zĂˇrĂł cĂ­mkĂ©ig mindent kicserĂ©l.
- FrissĂ­tĂ©s (irĂˇnyelvek Ă©s skillek, pl. `composer update` vagy skill-mĂłdosĂ­tĂˇs utĂˇn, Ă©s friss klĂłnban vagy worktree-ben): `docker compose run --rm boost`. Teljes ĂşjratelepĂ­tĂ©s: `docker compose run --rm boost boost:install --guidelines --skills --mcp --no-interaction`. A `boost` szolgĂˇltatĂˇs (`tools` profil) adja Ăˇt a Boostnak a Docker-parancsokat (`BOOST_*_EXECUTABLE_PATH`), ezĂ©rt a generĂˇlt irĂˇnyelvekben Ă©s az MCP-beĂˇllĂ­tĂˇsban a `docker compose ...` alak szerepel. MĂˇs mĂłdon (pl. `docker compose exec app php artisan boost:update`) ne futtasd, mert akkor a gazdagĂ©pen nem mĹ±kĂ¶dĹ‘ `php artisan` parancsok kerĂĽlnek a fĂˇjlokba.
- GenerĂˇlt, nem verziĂłzott: `.claude/skills/` (Claude Code) Ă©s `.agents/skills/` (Codex). A Boost beĂ©pĂ­tett skilljeit ide mĂˇsolja, a `.ai/skills/ft-*` skillekre relatĂ­v szimbolikus linket tesz. VerziĂłzott: `boost.json`, `.mcp.json`, `.codex/config.toml`, `.ai/`.
- MCP-szerver: a kontĂ©nerben fut, `docker compose exec -T app php artisan boost:mcp` (a Claude Code a `.mcp.json`-bĂłl, a Codex a `.codex/config.toml`-bĂłl indĂ­tja). ElĹ‘feltĂ©tel: `docker compose up -d` (az `app` kontĂ©ner fut), Ă©s a parancs a tĂˇr gyĂ¶kerĂ©bĹ‘l indul.
- Codex: az `AGENTS.md`-t olvassa; a skilleket a dokumentĂˇciĂłja szerint a `.agents/skills` mappĂˇbĂłl tĂ¶lti be (a munkamappĂˇtĂłl a tĂˇr gyĂ¶kerĂ©ig), a szimbolikus linket kĂ¶veti; a projekt `.codex/config.toml`-jĂˇt csak megbĂ­zhatĂłnak jelĂ¶lt projektben olvassa. Ezek futĂł Codexszel nincsenek kiprĂłbĂˇlva; ha a skill nem tĂ¶ltĹ‘dik be, a fenti tĂˇblĂˇzat fĂˇjljait kell kĂ¶zvetlenĂĽl olvasni.

## Production-first (a terv 26. pontja)

- A 2.0 elĹ‘szĂ¶r a production kĂ¶rnyezetbe kerĂĽl, a staging kĂ©sĹ‘bb, kĂĽlĂ¶n VPS-en. A helyi Docker nem staging, hanem fejlesztĹ‘i Ă©s tesztkĂ¶rnyezet.
- Az elsĹ‘ telepĂ­tĂ©s utĂˇn minden vĂˇltozĂˇs image-csere, soha nem ĂşjratelepĂ­tĂ©s; mentĂ©s minden kiadĂˇs elĹ‘tt; kĂ©k-zĂ¶ld telepĂ­tĂ©s automatikus visszalĂ©pĂ©ssel; Ăşj funkciĂł feature flaggal, alapbĂłl kikapcsolva; kĂĽlsĹ‘ rendszerek (NAV, SzĂˇmlĂˇzz.hu, WooCommerce) tesztmĂłdban, amĂ­g a tesztek nem igazoljĂˇk.
- A titkok kĂ¶rnyezeti vĂˇltozĂłbĂłl jĂ¶nnek, nem kerĂĽlnek a tĂˇrba, a naplĂłba vagy API-vĂˇlaszba.

## Modul-Ă¶sszesĂ­tĹ‘

| Modul | Csomag | VerziĂł | Ăllapot | FelelĹ‘s |
|---|---|---|---|---|
| Core | `fountaintrade/module-core` | 2.0.0 | vĂˇz; feature flagek (0.14); bĂ©rlĹ‘kezelĂ©s alap (1.1); felhasznĂˇlĂłk, Fortify, meghĂ­vĂˇs (1.2); tĂ¶bbnyelvĹ±sĂ©g Ă©s `Intl` (1.6); Money/ĂFA/orszĂˇgok (1.7); szerepkĂ¶rĂ¶k (1.3); bĂ©rlĹ‘vĂˇlasztĂˇs (1.4); regisztrĂˇciĂł (1.5); Entitlements (1.8); audit naplĂł Ă©s Ă©rtesĂ­tĂ©si alap (1.9) | Core ĂĽgynĂ¶k (Contracts: Architekt) |
| Catalog | `fountaintrade/module-catalog` | 2.0.0 | vĂˇz; termĂ©kvĂˇz (3.1): bĂ©rlĹ‘i termĂ©klista, termĂ©ktĂ­pus (alapanyag, fĂ©lkĂ©sz, kĂ©sztermĂ©k), termĂ©kkezelĂ©s, szerzĹ‘dĂ©s Ă©s esemĂ©nyek, audit; kategĂłriĂˇk (3.2); termĂ©kvĂˇltozatok (3.3) | Catalog Ă©s Import ĂĽgynĂ¶k |
| Customers | `fountaintrade/module-customers` | 2.0.0 | vevĹ‘tĂ¶rzs: nĂ©v, tĂ­pus, szĂˇmlĂˇzĂˇsi alapadatok, e-mail/telefon, orszĂˇg/cĂ­m; lista, keresĂ©s, lĂ©trehozĂˇs, mĂłdosĂ­tĂˇs, tĂ¶rlĂ©s, szerzĹ‘dĂ©s Ă©s esemĂ©nyek, audit | Customers ĂĽgynĂ¶k |
| Inventory | `fountaintrade/module-inventory` | 2.0.0 | vĂˇz; telephelyek, kĂ©szletszintek Ă©s kĂ©szletmozgĂˇsok (3.4): szerzĹ‘dĂ©sek, esemĂ©nyek, audit, sajĂˇt jogosultsĂˇgok | Inventory Ă©s Purchasing ĂĽgynĂ¶k |
| POS | `fountaintrade/module-pos` | 2.0.0 | online eladĂˇs kĂ©zi Ă©s katalĂłgus-tĂ©telekkel, kĂ©szletkiadĂˇs, kĂ©szpĂ©nz/kĂˇrtya fizetĂ©s, eladĂˇslista, szerzĹ‘dĂ©s, esemĂ©nyek, audit | POS ĂĽgynĂ¶k |
| Cash | `fountaintrade/module-cash` | 2.0.0 | pĂ©nztĂˇrak, kasszanyitĂˇs/zĂˇrĂˇs, pĂ©nzmozgĂˇsok, a kĂ©szpĂ©nzes POS-eladĂˇs automatikus mozgĂˇsa, audit | Cash ĂĽgynĂ¶k |
| Invoicing | `fountaintrade/module-invoicing` | 2.0.0 | vevĹ‘- Ă©s eladĂłi snapshot, tenantonkĂ©nti aktĂ­v szĂˇmlĂˇzĂł-provider beĂˇllĂ­tĂˇsa titkosĂ­tott kulcstĂˇrolĂˇssal; piszkozat/mĂłdosĂ­tĂˇs/sztornĂł mag; provider nĂ©lkĂĽli kiĂˇllĂ­tĂˇs tiltva; privĂˇt S3 PDF-archivĂˇlĂˇs, audit Ă©s jogosultsĂˇg | Invoicing ĂĽgynĂ¶k |
| Invoicing.Billingo | `fountaintrade/module-invoicing-billingo` | 2.0.0 | API v3 kapcsolatprĂłba, vendor ID alapĂş egyeztetĂ©s Ă©s PDF/NAV-stĂˇtusz lekĂ©rĂ©s; kiĂˇllĂ­tĂˇs fail-closed a hiĂˇnyzĂł DTO-adatok miatt | Invoicing ĂĽgynĂ¶k |
| Invoicing.Szamlazz | `fountaintrade/module-invoicing-szamlazz` | 2.0.0 | Agent XML/multipart adapter, műveletkulcsos egyeztetés és PDF-lekérés; issue/MODIFY/STORNO fail-closed, amíg a DTO-szerződés hiányos | Invoicing ügynök |
| Purchasing | `fountaintrade/module-purchasing` | 2.0.0 | beszĂˇllĂ­tĂłi tĂ¶rzs Ă©s ĂˇruĂˇtvĂ©tel, amely a telephely kĂ©szletĂ©t nĂ¶veli, szerzĹ‘dĂ©s, esemĂ©nyek, audit; beszerzĂ©si rendelĂ©s/deviza/Ă©rtĂ©kelĂ©s nĂ©lkĂĽl | BeszerzĂ©s ĂĽgynĂ¶k |
| Reports | `fountaintrade/module-reports` | 2.0.0 | csak olvashatĂł eladĂˇsi, beszerzĂ©si, szĂˇmlĂˇzĂˇsi Ă©s kĂ©szletriport idĹ‘szakra, CSV-exporttal; sajĂˇt tĂˇbla nĂ©lkĂĽl, a modulok szerzĹ‘dĂ©sein | Reports ĂĽgynĂ¶k |

## ĂtadĂˇsi naplĂł

- A naplĂł a [`docs/handoff-log.md`](docs/handoff-log.md) fĂˇjlban van (a teljes rendszert Ă©rintĹ‘ munka); a modulmunka a modul `AGENTS.md`-jĂ©nek naplĂłjĂˇba is bekerĂĽl.
- **Ăšjabb bejegyzĂ©s felĂĽlre.** FormĂˇtum: dĂˇtum, ki (Claude vagy Codex), mi kĂ©szĂĽlt, mi van kiprĂłbĂˇlva, mi nincs kiprĂłbĂˇlva, mi a kĂ¶vetkezĹ‘ lĂ©pĂ©s (minta: `ft-handoff`).
- Munkamenet elejĂ©n olvasd el a naplĂł utolsĂł bejegyzĂ©seit; a munkamenet vĂ©gĂ©n ott Ă­rj Ăşj bejegyzĂ©st.
- A naplĂł nem kerĂĽl vissza ebbe a fĂˇjlba: a Codex az `AGENTS.md`-bĹ‘l csak a `project_doc_max_bytes` hatĂˇrig olvas (alapbĂłl 32 KiB, a lĂˇnc Ă¶sszesen), ezĂ©rt ez a fĂˇjl a Boost-blokkal egyĂĽtt maradjon e hatĂˇr alatt.

## Laravel Boost irĂˇnyelvei (generĂˇlt)

Az alĂˇbbi blokkot a `docker compose run --rm boost` Ă­rja Ăşjra; kĂ©zzel ne szerkeszd.

<laravel-boost-guidelines>
=== .ai/fountaintrade rules ===

# FountainTrade

- Az `AGENTS.md` elejĂ©n lĂ©vĹ‘ projektszabĂˇlyok minden lenti Boost-irĂˇnyelvnĂ©l erĹ‘sebbek; eltĂ©rĂ©s esetĂ©n az `AGENTS.md` az irĂˇnyadĂł.
- A gazdagĂ©pen nincs PHP, Composer Ă©s Node: minden parancs Dockerben fut.
  - Tesztek: `docker compose run --rm test` (PHPUnit 12, MariaDB Ă©s RustFS; egy teszt: `docker compose run --rm test php artisan test --filter=Name`).
  - Helyi CI minden commit elĹ‘tt: `docker compose run --rm ci`.
  - Artisan: `docker compose exec app php artisan ...`; Composer Ă©s npm: `docker compose run --rm --no-deps app composer ...`, `... app npm ...`.
- Ăšj kĂłdba nem kerĂĽl magyarĂˇzĂł megjegyzĂ©s; minden PHP fĂˇjl `declare(strict_types=1)`-gyel kezdĹ‘dik.
- A projekt sajĂˇt skilljei: `.ai/skills/ft-*` (modulvĂˇz, modulhatĂˇrok, bĂ©rlĹ‘k, jogosultsĂˇgok, migrĂˇciĂłk, fordĂ­tĂˇs, biztonsĂˇg, tesztelĂ©s, ĂˇtadĂˇs, feature flagek). Az adott tĂ©mĂˇjĂş munka elĹ‘tt tĂ¶ltsd be a megfelelĹ‘t.

=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package â€” do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `docker compose run --rm --no-deps app composer show --direct` to list direct dependencies with versions, or `docker compose run --rm --no-deps app composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domainâ€”don't wait until you're stuck.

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

- A projekt PHPUnit 12-t hasznĂˇl, nem Pestet. Ăšj alkalmazĂˇs-teszt: `docker compose exec -T app php artisan make:test --phpunit {name}` (a `{name}` ne tartalmazza a tesztkĂ©szlet mappĂˇjĂˇt: `SomeFeatureTest`, nem `Feature/SomeFeatureTest`). Modulteszt a `modules/<Modul>/tests` alĂˇ kerĂĽl, a `FountainTrade\<Modul>\Tests` nĂ©vtĂ©rbe (lĂˇsd az `ft-testing` skillt).
- TesztĂ­rĂˇshoz olvasd el a `testing-best-practices` Ă©s az `ft-testing` skillt.

## Tesztek futtatĂˇsa

- A vĂˇltozĂˇst lefedĹ‘ legszĹ±kebb tesztkĂ¶r: `docker compose run --rm test php artisan test --compact --filter=testName` (vagy fĂˇjlĂşttal). Ez a `mariadb-test` Ă©s a `rustfs-test` szolgĂˇltatĂˇson fut.
- VĂˇltoztatĂˇs utĂˇn futtasd Ăşjra az Ă©rintett tesztet; commit elĹ‘tt a teljes helyi CI: `docker compose run --rm ci`.

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

</laravel-boost-guidelines>

