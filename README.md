# FountainTrade 2.0

Több-bérlős (SaaS) bolt-, készlet- és webshopkezelő rendszer, kisboltok és webáruházak napi üzemeltetéséhez. A FountainTrade 1.x (`stock-manager-app`) utódja, új kódbázison: Laravel 13, PHP 8.5, Inertia + Vue 3, MariaDB, Redis, moduláris monolit.

Állapot: **0. szakasz (előkészítés)**. A váz, a Docker-környezet és a modulbetöltő kész; üzleti funkció még nincs. A terv: [`docs/fountaintrade-plan.md`](docs/fountaintrade-plan.md) (változatlan másolat a `zsoltacsai/stock-manager-app` tár `docs/fountaintrade-2-plan` ágáról).

## Követelmények

- Docker Desktop (Compose v2). A gazdagépen **nem kell PHP, Composer vagy Node**: minden a konténerekben fut.
- Git.
- Windows: a tárat ASCII karakterekből álló útvonalon tartsd (pl. `C:\work\fountaintrade`). Ékezetes útvonalon (pl. `C:\Users\Felhasználó\...`) a PHP és a bind mount hibázott. A T3 Code worktree-i (`C:\Users\<felhasználó>\.t3\worktrees\...`) ettől eltérhetnek; ott is minden a konténerben fut, a gazdagépen PHP-t futtatni tilos (lásd [`docs/t3-code.md`](docs/t3-code.md)).

## Első indítás

```sh
cp .env.example .env
docker compose build
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps app php artisan key:generate
docker compose run --rm --no-deps app sh -c "npm ci && npm run build"
docker compose up -d
docker compose exec app php artisan migrate
docker compose run --rm boost
```

Az utolsó lépés a Laravel Boost irányelveit és skilljeit generálja az AI-ügynököknek (lásd lent); friss klónban kell. Új git worktree-ben a fenti lépések helyett `bash scripts/worktree-setup.sh` (lásd „Worktree-k”).

Ezután az alkalmazás a <http://localhost:8080> címen érhető el.

## Worktree-k (T3 Code, több ügynök)

Párhuzamos munkához (egy ügynök = egy modul = egy ág = egy worktree) minden worktree saját compose-projektet, volume-okat és portokat kap:

```sh
bash scripts/worktree-setup.sh        # .env egyedi COMPOSE_PROJECT_NAME-mel és szabad portokkal, composer install, npm ci, APP_KEY, Boost
bash scripts/worktree-setup.sh --up   # ugyanez, plusz a saját stack (app, web) és migráció, hogy a Boost MCP csatlakozhasson
bash scripts/worktree-wait.sh         # megvárja a (pl. a T3 által indított) setup végét; 0: kész, 1: hiba
bash scripts/worktree-teardown.sh     # a worktree compose-projektjének leállítása és a volume-ok törlése (a fő példányban nem fut)
```

Windows PowerShellből: `powershell -NoProfile -ExecutionPolicy Bypass -File scripts\worktree-setup.ps1`. A portkiosztás, a T3 Code projekt-szkript és az ismert korlátok: [`docs/t3-code.md`](docs/t3-code.md).

A `vendor/` és a `node_modules/` nevesített Docker volume-ban van (nem a gazdagép mappájában), mert a Windows bind mount nagyon lassú. A `composer` és az `npm` parancsokat ezért mindig a konténerben futtasd.

## Napi parancsok

| Feladat | Parancs |
|---|---|
| Indítás / leállítás | `docker compose up -d` / `docker compose down` |
| Artisan | `docker compose exec app php artisan <parancs>` |
| Composer | `docker compose run --rm --no-deps app composer <parancs>` |
| Frontend build | `docker compose run --rm --no-deps app npm run build` |
| Vite fejlesztői szerver (HMR) | `docker compose --profile dev up -d vite` |
| Kódstílus (Pint) | `docker compose run --rm --no-deps app vendor/bin/pint` |
| Statikus elemzés (Larastan és modulhatárok) | `docker compose run --rm --no-deps app vendor/bin/phpstan analyse --memory-limit=1G` |
| Naplók | `docker compose logs -f app worker` |

## Tesztek

```sh
docker compose run --rm test
```

A teljes tesztkészlet (PHPUnit) egy külön, memóriában (tmpfs) futó MariaDB tesztadatbázison (`mariadb-test`, `testing` adatbázis) fut; a fejlesztői adatbázist nem érinti. Egy teszt futtatása: `docker compose run --rm test php artisan test --filter=ModuleManagerTest`.

A tesztek alapértelmezett lemeze a `local` (`phpunit.xml`). Kivétel az `s3` csoport (`tests/Feature/Storage/S3DiskIntegrationTest.php`): ez egy külön, szintén tmpfs-en futó RustFS-en (`rustfs-test`, `testing` bucket) feltölt, letölt, listáz, töröl, és aláírt (temporary) URL-t kér le és hív meg. Az alapértelmezett `docker compose run --rm test` ezt is lefuttatja. Csak ez a csoport: `docker compose run --rm test php artisan test --group=s3`; nélküle: `... php artisan test --exclude-group=s3`.

## CI (helyben is)

```sh
docker compose run --rm ci
```

Ez pontosan azokat a lépéseket futtatja, mint a GitHub Actions workflow (`.github/workflows/ci.yml`), ugyanabban a Docker-környezetben (`docker/ci/run.sh`); bármely hibánál nem nulla kilépési kóddal áll le:

| Lépés | Parancs | Tartalom |
|---|---|---|
| `lint` | `docker compose run --rm --no-deps ci lint` | `composer validate --strict`, `composer install`, Pint (`--test`), `composer audit --locked`, `ft:i18n:check` |
| `static` | `docker compose run --rm --no-deps ci static` | Larastan (level 7) és a modulhatár-szabályok (phpat, `tests/Architecture/ModuleBoundaries.php`) |
| `tests` | `docker compose run --rm ci tests` | a teljes PHPUnit-készlet a `mariadb-test` és `rustfs-test` szolgáltatáson |
| `frontend` | `docker compose run --rm --no-deps ci frontend` | `npm ci`, `npm run build`, `npm run check` (Vite+ lint és formázás), `npm run types:check` (`vue-tsc`) |
| `deploy` | `docker compose run --rm --no-deps ci deploy` | shellcheck és bats a telepítőre (`ops/deploy`), a szimulációra és a kompatibilitási próbára |
| `compat` | `docker compose run --rm ci compat` | az előző kiadás (`v*` címke vagy a `main`) füsttesztje és tesztkészlete a PR sémáján, csak migrációs változásnál (`docs/deploy.md` 7. pont); worktree-ben `bash scripts/ci-compat.sh` |

A `composer audit` kivételei a `composer.json` `config.audit.ignore` listájában vannak, advisory-nként indoklással. Jelenleg két `laravel/framework` találat szerepel itt (`PKSA-4hy6-m98j-dz9f`, `PKSA-8qx3-n5y5-vvnd`): a Packagist tartománya hibás (a `|` VAGY, ezért minden 12-es és újabb verzióra illik), az upstream GitHub advisory szerint a 13.x javítása a 13.27.0, illetve a 12.1.1 / 11.44.1, a használt 13.47.0 nem érintett. Egy `laravel/mcp` találat is (`PKSA-88pq-9bwm-q4nh`, a Boost dev-függősége): a tartomány `>=1.0.0|>=0.8.0` felső korlát nélküli, az upstream advisory szerint a javítás az 1.1.0 és a 0.9.7, a zárolt 1.3.0 nem érintett. A kivételt felül kell vizsgálni és törölni, amint a Packagist javítja a tartományt (ellenőrzés: `composer audit` a kivételek nélkül).

Paraméter nélkül (`all`) mind a hat lefut, ebben a sorrendben. Több lépés is megadható: `docker compose run --rm ci lint static`.

A modulhatár-szabályok (a Larastannal együtt futnak):

- egy modul (`FountainTrade\<Modul>`) a saját névterén kívül más modulból csak a `Contracts` és az `Events` névteret használhatja;
- az alkalmazás (`App`, `Database`) modulból csak a `Contracts` és az `Events` névteret használhatja;
- modul nem hivatkozhat az `App\Http` alá.

A `tests/Unit/Architecture/ModulePackageConventionTest.php` azt ellenőrzi, hogy minden modul a `FountainTrade\<mappanév>\` névteret tölti be a `src/`-ből, és a tesztjei a gyökér `autoload-dev` alatt vannak; erre épülnek a fenti szabályok.

A workflow self-hosted runneren fut (`runs-on: [self-hosted, linux, fountaintrade]`). A runner maga is Docker-konténer (`ops/ci-runner/compose.yaml`: a hivatalos `actions-runner` image Compose bővítménnyel, nem root felhasználóval, és egy külön `docker:dind` démon TLS-sel, hogy a CI ne a fejlesztői Docker-démont használja). Indítás, regisztráció, frissítés és eltávolítás: [`docs/ci-runner.md`](docs/ci-runner.md). A `main` védett: csak PR-rel és zöld `CI Gate`-tel lehet bevinni. Workflow-ellenőrzés helyben: `docker run --rm -v "$PWD:/repo" -w /repo rhysd/actionlint:1.7.12`.

## Szolgáltatások (helyi `compose.yaml`)

| Szolgáltatás | Leírás | Cím a gazdagépen |
|---|---|---|
| `app` | PHP 8.5 php-fpm | – |
| `web` | nginx | <http://localhost:8080> |
| `worker` | sorfeldolgozó (`queue:work`, Redis) | – |
| `scheduler` | ütemező (`schedule:work`) | – |
| `mariadb` | MariaDB 12.3 LTS | `127.0.0.1:3307` |
| `redis` | Redis 8 (cache, munkamenet, sor) | – |
| `mailpit` | levelek elfogása | <http://localhost:8025> |
| `rustfs` | RustFS 1.0.7, S3-kompatibilis objektumtár | <http://127.0.0.1:9000>, konzol: <http://127.0.0.1:9001/rustfs/console/> |
| `rustfs-init` | egyszer lefutó bucket-létrehozás (`AWS_BUCKET`), utána leáll | – |
| `vite` | Vite fejlesztői szerver (`dev` profil) | <http://localhost:5173> |
| `test`, `mariadb-test`, `rustfs-test` | tesztfuttatás (`test` profil) | – |
| `ci` | a helyi CI (`ci` profil, a `mariadb-test` és `rustfs-test` szolgáltatással) | – |
| `boost` | a Laravel Boost irányelveinek és skilljeinek generálása (`tools` profil, egyszer lefut) | – |

A portok a `.env`-ben átállíthatók (`APP_PORT`, `FORWARD_DB_PORT`, `FORWARD_RUSTFS_PORT`, `FORWARD_RUSTFS_CONSOLE_PORT`, `VITE_PORT` stb.).

## Objektumtár (S3)

- **Helyben és tesztben RustFS** (Apache 2.0, `rustfs/rustfs:1.0.7`). A fájlok az `s3` lemezen vannak (`FILESYSTEM_DISK=s3`), path-style végponttal (`AWS_ENDPOINT=http://rustfs:9000`, `AWS_USE_PATH_STYLE_ENDPOINT=true`). A RustFS hozzáférési kulcsai megegyeznek az `AWS_ACCESS_KEY_ID` és `AWS_SECRET_ACCESS_KEY` értékével; a `.env.example` értékei csak fejlesztői minták.
- A bucketet (`AWS_BUCKET`) a `rustfs-init` szolgáltatás hozza létre minden `docker compose up` alkalmával, ha még nincs meg; az alkalmazás konténerei csak ennek sikeres lefutása után indulnak.
- **Élesben szolgáltatott S3** (pl. Contabo Object Storage, Hetzner, Backblaze B2, Cloudflare R2; a szolgáltató még nincs kiválasztva). A `compose.prod.yaml`-ban nincs objektumtár-konténer.
- A korábbi MinIO adatai a `fountaintrade_minio-data` volume-ban maradtak; a Compose már nem használja, kézzel törölhető (`docker volume rm fountaintrade_minio-data`).

## Éles környezet

Az éles környezet külön fájl: `compose.prod.yaml` (a terv 26. pontja szerint nem azonos a helyivel). A titkok környezeti változóból jönnek (`APP_KEY`, `APP_URL`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD`), mailpit, vite és objektumtár-konténer nincs benne. Az S3 kizárólag környezeti változóból jön, és ezek nélkül a Compose nem indul: `AWS_ENDPOINT`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`; nem kötelező: `AWS_USE_PATH_STYLE_ENDPOINT` (alapból `false`), `AWS_URL`, `FILESYSTEM_DISK` (alapból `s3`). A `compose.prod.yaml` kék és zöld színre bontott `app-*`, `web-*`, `worker-*`, `scheduler-*` szolgáltatásokat és egy `edge` proxyt tartalmaz; kézzel nem indítjuk, hanem a frissítő ügynök (`ops/deploy/ft-deploy`: `install`, `deploy`, `rollback`, `status`). A lépések, a deploy-napló és a szimulált környezet: [`docs/deploy.md`](docs/deploy.md). A mentés és a visszaállítás próbája a 0.13. feladat.

Az éles image-ek (verziócímkével):

```sh
docker build --target prod --build-arg FT_VERSION=2.0.1 -t fountaintrade-app:2.0.1 .
docker build --target web --build-arg FT_VERSION=2.0.1 -t fountaintrade-web:2.0.1 .
```

## Modulok

A modulok a `modules/` mappában vannak, mindegyik saját Composer path-csomag (`fountaintrade/module-<név>`) és `module.json` leíróval rendelkezik. A leírót az `App\Modules\ModuleManager` olvassa fel és ellenőrzi, majd regisztrálja a modul szolgáltatóit. A szabályok és a leíró mezői az `AGENTS.md`-ben vannak.

## AI-ügynökök: Laravel Boost és projekt-skillek

- A `laravel/boost` (dev-függőség) a Claude Code-nak és a Codexnek ad Laravel-irányelveket, skilleket és MCP-szervert (dokumentáció-keresés a telepített verziókhoz, adatbázis-séma, napló, Artisan-információk).
- A projekt saját skilljei a `.ai/skills/ft-*/SKILL.md` fájlokban vannak (modulváz, modulhatárok, bérlők, migrációk, fordítás, biztonság, tesztelés, átadás); a lista az [`AGENTS.md`](AGENTS.md)-ben.
- Generálás és frissítés: `docker compose run --rm boost` (a `boost` szolgáltatás a `tools` profilban). Ez az `AGENTS.md` végén lévő generált blokkot, a `.claude/skills/` (Claude Code) és a `.agents/skills/` (Codex) mappát írja; a két mappa nincs verziózva. Teljes újratelepítés: `docker compose run --rm boost boost:install --guidelines --skills --mcp --no-interaction`.
- Az MCP-szerver a konténerben fut: `docker compose exec -T app php artisan boost:mcp` (`.mcp.json` a Claude Code-nak, `.codex/config.toml` a Codexnek). Előfeltétel a futó `app` konténer (`docker compose up -d`).

## Fejlesztői szabályok

Lásd az [`AGENTS.md`](AGENTS.md) fájlt (ügynököknek és embereknek egyaránt).
