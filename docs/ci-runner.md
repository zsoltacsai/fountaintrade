# Self-hosted GitHub Actions runner

A CI (`.github/workflows/ci.yml`, alapértelmezett `runs-on`: `[self-hosted, linux, fountaintrade]`) egy **Docker-konténerben futó** self-hosted runneren megy. Alapértelmezésben a GitHub által adott futtatókat nem használjuk; a váltás (`CI_RUNS_ON` változó) leírása: [`ci-runners.md`](ci-runners.md). A runner a tárban verziózott: [`ops/ci-runner/`](../ops/ci-runner/).

Jelenlegi példány: `b16-docker-1`, a B16G314 gépen (Windows, Docker Desktop), a `zsoltacsai/fountaintrade` privát tárhoz regisztrálva.

## Felépítés

| Elem | Tartalom |
|---|---|
| `ops/ci-runner/Dockerfile` | a hivatalos `ghcr.io/actions/actions-runner:2.338.2` image-re épül; hozzáadja a Docker Compose bővítményt (`docker/compose-bin:v5.7.1`), a `runner` felhasználót kiveszi a `sudo` és a `docker` csoportból, és törli a jelszó nélküli `sudo` szabályt |
| `ops/ci-runner/entrypoint.sh` | `register`, `unregister`, `run` (alapértelmezett) parancsok |
| `ops/ci-runner/hooks/job-started.sh` | minden job előtt a munkamappát a runner felhasználójára állítja vissza (lásd lent) |
| `ops/ci-runner/compose.yaml` | két szolgáltatás: `runner` és `docker` (`docker:29.9.3-dind`); Compose projektnév: `fountaintrade-ci-runner` |

A hivatalos image-ben van Docker CLI (29.9.2) és `buildx`, de **nincs Compose bővítmény**; ezért kell a saját réteg.

### Izoláció

- A CI-futások **nem a gép fő Docker-démonját** használják (azon futnak a fejlesztői konténerek), hanem a `docker` szolgáltatásban futó külön démont (Docker-in-Docker). A runner a `DOCKER_HOST=tcp://docker:2376` címen, TLS-sel (`DOCKER_TLS_VERIFY=1`) éri el; a kliens tanúsítványát a dind generálja a `certs-client` volume-ba, a runner ezt csak olvassa. A CA kulcsa (`certs-ca`) a runner konténerből nem látszik.
- A dind démon saját volume-on tárol (`docker-data`: image-ek, build cache, konténerek), a belső hálózatai a `10.231.0.0/16` tartományból kapnak címet, hogy ne ütközzenek a Docker Desktop hálózataival.
- A runner konténer **nem root** (`runner`, uid 1001), nincs `sudo` joga, nem privilegizált, és nem kapja meg a gazdagép Docker-socketjét.
- A `docker` (dind) szolgáltatás **privilegizált** konténer, ez a Docker-in-Docker feltétele. Egy CI-job ezért a dind démonon keresztül a Docker Desktop virtuális gépéhez hozzáférhet (a Windows gazdagéphez közvetlenül nem). Ezért a runner **csak privát tárhoz** köthető: idegen fork PR-je nem futtathat rajta kódot. Ha a tár valaha nyilvános lesz, a runnert előbb le kell választani.

### Munkamappa és bind mountok

A workflow `docker compose` lépései bind mountot használnak (`.:/var/www/html`). Az útvonalat a dind démon a saját fájlrendszerén oldja fel, ezért a `work` volume **ugyanazon az útvonalon** (`/runner/work`) van csatolva a runnerben és a dind konténerben is; a runner munkamappája (`--work /runner/work`) ez. Így a checkout helye (`/runner/work/fountaintrade/fountaintrade`) a dind számára is létezik, és a konténerek a friss checkoutot látják.

A dind konténerei rootként írnak a munkamappába (`public/build`, `resources/js/actions`, `.env` stb.), ezeket a következő `actions/checkout` a `runner` felhasználóval nem tudná törölni. Ezért a runner minden job előtt lefuttatja a `hooks/job-started.sh`-t (`ACTIONS_RUNNER_HOOK_JOB_STARTED`), amely a dind-en egy `busybox:1.37.0` konténerrel (`--network none`) a teljes munkamappát a runner felhasználójára állítja.

### Állapot

| Volume | Tartalom |
|---|---|
| `state` | a regisztráció adatai (`.runner`, `.credentials`, `.credentials_rsaparams`, 0600-as joggal); indításkor az `entrypoint.sh` visszamásolja őket a runner mappájába |
| `work` | a runner munkamappája (checkoutok, actionök) |
| `docker-data` | a dind démon adatai |
| `certs-ca`, `certs-client` | a dind TLS tanúsítványai |

A naplók a `json-file` meghajtóval, 10 MB-os, legfeljebb 3 fájlos forgatással mennek (`docker compose logs`). A hivatalos image a runner naplóját a standard kimenetre írja (`ACTIONS_RUNNER_PRINT_LOG_TO_STDOUT=1`); a runner a titkokat ebben is maszkolja.

## Kezelés

Minden parancs az `ops/ci-runner` mappából fut. A regisztrációs tokent a `gh` CLI kéri le (bejelentkezett `gh` kell, `repo` jogosultsággal), és **csak környezeti változóként** megy át a konténernek (`-e RUNNER_TOKEN` érték nélkül: a hívó környezetéből veszi). A token nem kerül fájlba, parancssorba vagy a tárba; a runner a `config.sh`-nak is környezeti változóban adja át (`ACTIONS_RUNNER_INPUT_TOKEN`).

### Első indítás (regisztráció)

PowerShell:

```powershell
cd ops/ci-runner
docker compose build
docker compose up -d docker
$env:RUNNER_TOKEN = gh api -X POST repos/zsoltacsai/fountaintrade/actions/runners/registration-token --jq .token
docker compose run --rm -e RUNNER_TOKEN runner register
Remove-Item Env:RUNNER_TOKEN
docker compose up -d
```

Bash:

```sh
cd ops/ci-runner
docker compose build
docker compose up -d docker
RUNNER_TOKEN="$(gh api -X POST repos/zsoltacsai/fountaintrade/actions/runners/registration-token --jq .token)" \
    docker compose run --rm -e RUNNER_TOKEN runner register
docker compose up -d
```

Ellenőrzés: `gh api repos/zsoltacsai/fountaintrade/actions/runners --jq '.runners[] | {name, status, labels: [.labels[].name]}'` – a `b16-docker-1` `online`, címkéi `self-hosted`, `Linux`, `X64`, `fountaintrade`. Más név: `RUNNER_NAME` környezeti változó a `register` előtt; más tár: `RUNNER_URL`.

### Leállítás, indítás, naplók

- Leállítás: `docker compose stop` (a futó jobot a runner megszakítja; a regisztráció megmarad).
- Indítás: `docker compose up -d`. A `restart: unless-stopped` miatt a Docker Desktop indulásakor magától elindul, ha nem volt kézzel leállítva.
- Naplók: `docker compose logs -f runner`, `docker compose logs -f docker`.
- A konténerek fix neve `ft-gha-runner` és `ft-gha-dind` (a Compose-projekt neve `fountaintrade-ci-runner`, a kötetek `fountaintrade-ci-runner_*` maradnak). A név szándékosan nem tartalmaz `ci` részt: a `docker ps --filter name=...` részsztringre illeszt, és a `ci-run` szűrő a korábbi `fountaintrade-ci-runner-*` nevekre is illeszkedett.
- A runnert mindig ugyanabból a könyvtárból indítsd (a Compose a könyvtárat a konténer címkéibe írja): `C:\work\ft-ci-runner\ops\ci-runner`, egy leválasztott worktree az `origin/main`-ről (`git worktree add --detach C:/work/ft-ci-runner origin/main`, frissítés: `git -C C:/work/ft-ci-runner checkout --detach origin/main`). Ügynök-worktree-ből ne indítsd, mert a worktree törlésekor a runner címkéi árvák lesznek.
- Újraindítás vagy átnevezés csak üresjáratban: előbb `gh api repos/zsoltacsai/fountaintrade/actions/runners --jq '.runners[] | [.name,.status,.busy]'` (mindkét runnerre `busy=false`), majd `docker compose up -d --no-build`.

### Frissítés

- **Runner:** a `Dockerfile` `RUNNER_VERSION` értékét és a `compose.yaml` `image` tagjét az új kiadásra kell emelni (<https://github.com/actions/runner/releases>), majd `docker compose build` és `docker compose up -d`. A regisztráció a `state` volume-ban marad, újraregisztrálni nem kell. A runner önfrissítése be van kapcsolva: ha a GitHub újabb verziót kér, a konténerben frissít; a konténer újralétrehozásakor visszaáll az image verziójára, és szükség esetén újra frissít. Havonta érdemes az image-et is felhozni.
- **Compose bővítmény:** `COMPOSE_VERSION` a `Dockerfile`-ban, utána ugyanígy build és `up -d`.
- **Dind:** a `compose.yaml` `docker` image-tagje, utána `docker compose up -d`. A `docker-data` volume megmarad.
- Takarítás (build cache, régi image-ek a dind-ben): `docker compose exec docker docker builder prune --force --filter until=168h` és `docker compose exec docker docker image prune --force`.

### Token megújítása

A regisztrációs token egy óráig érvényes, és **csak a `register` és az `unregister` parancshoz kell**; futás közben a runner a `state` volume-ban tárolt saját hitelesítő adataival dolgozik, ezt nem kell megújítani. Új token csak akkor kell, ha a runnert újra kell regisztrálni: például törölték a GitHubon, vagy a `state` volume elveszett (a GitHub a 14 napnál tovább offline self-hosted runnert magától törli). Ilyenkor:

```powershell
docker compose stop runner
docker compose run --rm --no-deps --entrypoint sh runner -c 'rm -f /runner/state/.runner /runner/state/.credentials /runner/state/.credentials_rsaparams'
$env:RUNNER_TOKEN = gh api -X POST repos/zsoltacsai/fountaintrade/actions/runners/registration-token --jq .token
docker compose run --rm -e RUNNER_TOKEN runner register
Remove-Item Env:RUNNER_TOKEN
docker compose up -d
```

A `--replace` kapcsoló miatt az azonos nevű régi bejegyzést a GitHubon az új regisztráció lecseréli.

### A runner eltávolítása

```powershell
docker compose stop runner
$env:RUNNER_TOKEN = gh api -X POST repos/zsoltacsai/fountaintrade/actions/runners/remove-token --jq .token
docker compose run --rm -e RUNNER_TOKEN runner unregister
Remove-Item Env:RUNNER_TOKEN
docker compose down --volumes
docker image rm fountaintrade-ci-runner:2.338.2
```

Az `unregister` a GitHubról is törli a runnert. Ha a konténer már nem indítható, a GitHubról így törölhető: `gh api repos/zsoltacsai/fountaintrade/actions/runners --jq '.runners[] | "\(.id) \(.name)"'`, majd `gh api -X DELETE repos/zsoltacsai/fountaintrade/actions/runners/<id>`.

## Második példány a VPS-en (`vendolum-docker-1`)

A CI gyorsítására a VPS-en (`213.182.213.208`) is fut egy runner ugyanazzal a `fountaintrade` címkével; a GitHub a szabad példányok között osztja szét a jobokat. **Átmeneti**: a go-live előtt el kell távolítani (`docs/operations/go-live-checklist.md` 2. pont, a TLS-ág PR-ban), mert a dind privilegizált konténer, és az éles gépen nem futhat idegen kód.

| Elem | Érték |
|---|---|
| Gazdagép felhasználó | `ftci` (nem root, a `docker` csoport tagja; a `docker` csoport a gazdagépen root-egyenértékű, ezért ez nem erős izoláció, csak a rendszerfelhasználótól elválasztás) |
| Könyvtár | `/home/ftci/ci/ops/ci-runner` (a tár `ops/ci-runner` mappájának másolata) |
| Compose | `docker compose -f compose.yaml -f compose.vps.yaml …`; a `compose.vps.yaml` korlátozza az erőforrást |
| Korlát | `cpuset` `2-7` (a 0. és 1. mag a gazdagépé, így az SSH és a szolgáltatások elérhetők maradnak), a dind `mem_limit` és `memswap_limit` 12 GiB, a runner konténer 1 GiB; felülírható: `CI_RUNNER_CPUSET`, `CI_RUNNER_MEMORY`, `CI_RUNNER_RUNNER_MEMORY` |
| Név | `vendolum-docker-1` (`RUNNER_NAME`) |
| Titok a gépen | nincs; a regisztrációs token egyszeri, a hívó gépről `stdin`-en jut a `RUNNER_TOKEN` környezeti változóba, fájlba, parancssorba és naplóba nem kerül |

Regisztráció (a hívó gépről, bejelentkezett `gh`-val):

```sh
gh api -X POST repos/zsoltacsai/fountaintrade/actions/runners/registration-token --jq .token \
  | ssh root@<vps> 'read -r RUNNER_TOKEN; export RUNNER_TOKEN; cd /home/ftci/ci/ops/ci-runner \
      && sudo --preserve-env=RUNNER_TOKEN -u ftci docker compose -f compose.yaml -f compose.vps.yaml run --rm --no-deps -e RUNNER_TOKEN runner register'
```

Indítás és leállítás ugyanott: `sudo -u ftci docker compose -f compose.yaml -f compose.vps.yaml up -d` / `stop runner`.

**Terheléses mérés alatt a runner áll** (`stop runner`), hogy a CI ne zavarja a mérést; a mérés után indítható. Eltávolítás (go-live előtt): a „A runner eltávolítása” szakasz `unregister` lépése a `-f compose.vps.yaml` kapcsolókkal, majd `docker compose … down --volumes`, `docker image rm fountaintrade-ci-runner:2.338.2`, `docker image prune -af`, és a `ftci` felhasználó törlése (`userdel -r ftci`).

## Párhuzamos futások és takarítás

- Futtatónként egyszerre egy job fut (két futtató van: `b16-docker-1`, `vendolum-docker-1`), ezért a jobok sorban állnak; a nehéz jobok (`tests`, `compat`, `deploy`) ezért egy jobon belül párhuzamos shardokat futtatnak (`scripts/ci-shards.sh`), hogy a gép többi magját is használják. A dind build cache-e a jobok között megmarad, így csak az első job építi fel az image-et teljesen.
- Minden job saját Compose projektnevet (`ft-ci-<run_id>-<attempt>-<job>`, shardoknál `...-s<N>`) és image-taget (`fountaintrade-app:ci-...`) kap; a jobok utolsó lépése `if: always()` mellett `scripts/ci-down.sh <projektek>` (`docker compose -p <projekt> down --remove-orphans` és a projekt kötetei), majd törli a job image-tagjét. A `ft-ci-cache` (composer- és npm-gyorsítótár) külső kötet, a takarítás nem törli.
- A `concurrency` beállítás PR-enként leállítja a régebbi futást, ha új commit érkezik; a `main` futásait nem szakítja meg.
- A CI gyorsításának mérései, a shardolás, a docs-only kihagyás, a `main`-futás újrafelhasználása és a VPS védelmének javaslatai: [`operations/ci-speedup.md`](operations/ci-speedup.md).

### Takarítás a gazdagépen

- Tilos névrészlet szerinti törlés: `docker rm -f $(docker ps -aq --filter name=ci-run)`, `--filter name=ci` és hasonlók. A szűrő részsztringre illeszt, ezért kilőheti a runnert, a dind-et és más szálak futó `docker compose run --rm ci` konténereit is (2026-12-13: a runner kétszer eltűnt emiatt, a futó CI-jobok elbuktak).
- Takarítás csak a saját Compose-projekt szerint: `docker compose -p <saját ft-* projekt> down --remove-orphans`, vagy `docker ps -aq --filter label=com.docker.compose.project=<saját ft-* projekt>`. A `fountaintrade-ci-runner` projekthez és az `ft-gha-*` konténerekhez nem nyúlunk.

## Titkok

- A CI-nek most **nincs szüksége titokra**: a tesztek a `compose.yaml` tesztszolgáltatásaival (`mariadb-test`, `rustfs-test`) és a benne lévő, csak tesztre szánt kulcsokkal futnak. A workflow `permissions: contents: read`, és az `actions/checkout` `persist-credentials: false`, így a `GITHUB_TOKEN` nem marad a munkamappában.
- Ha később titok kell (pl. registry-feltöltés a telepítéshez), az GitHub Actions secretként vagy environment secretként kerül be, csak az azt igénylő jobba, `env:` alatt; soha nem a tárba, a naplóba vagy a runner fájljaiba.
- A runner gépen nincs production kulcs, SSH-kulcs a production géphez vagy felhőhozzáférés; a runner konténer a gazdagép fájljait nem látja.

## A `main` védelme

Lásd az `AGENTS.md` CI-szakaszát: a `main`-be csak PR-rel és zöld `CI Gate`-tel lehet bevinni. A `CI Gate` job `needs:` az összes többi jobra, `if: always()`, és csak akkor zöld, ha mindegyik `success`; így egy kihagyott vagy megszakított job sem engedi be a PR-t.
