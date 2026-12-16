# CI futtatók: self-hosted és GitHub-hosted

A CI (`.github/workflows/ci.yml`) minden jobja ugyanabból a kifejezésből veszi a futtatóját:

```yaml
runs-on: ${{ fromJSON(vars.CI_RUNS_ON || '["self-hosted","linux","fountaintrade"]') }}
```

- **Alapértelmezés** (nincs `CI_RUNS_ON` változó): a self-hosted Docker runner (`[self-hosted, linux, fountaintrade]`, lásd [`ci-runner.md`](ci-runner.md)).
- **Átkapcsolás**: a tár `CI_RUNS_ON` Actions változója, JSON-tömbként. Kód, PR és commit nem kell; a következő futás (vagy újraindított futás) már az új futtatót használja.

## Váltás

```sh
# GitHub-hosted futtatóra
gh variable set CI_RUNS_ON --body '["ubuntu-latest"]' --repo zsoltacsai/fountaintrade

# vissza a self-hosted futtatóra (a változó törlése az alapértelmezést adja)
gh variable delete CI_RUNS_ON --repo zsoltacsai/fountaintrade

# ellenőrzés
gh variable list --repo zsoltacsai/fountaintrade
```

- Az érték mindig JSON-tömb (`["ubuntu-latest"]`), akkor is, ha egy elemű. Üres érték vagy törölt változó = self-hosted.
- A változó futás **indulásakor** értékelődik ki: a már futó vagy sorban álló futás a régi futtatón marad. Váltás után a függőben lévő PR-ekre új futás kell (`gh run rerun <id>` vagy új commit). A sorban várakozó (`queued`) futás, ha a self-hosted runner nem érhető el, nem vált át magától: állítsd le (`gh run cancel <id>`), és indítsd újra a váltás után.
- Az ellenőrzések nevei (`plan`, `lint`, `static`, `tests`, `frontend`, `deploy`, `compat`, `CI Gate`) és a `CI Gate` logikája mindkét módban azonos, a `main` védelme nem változik. A nehéz jobok (`tests`, `compat`, `deploy`) futtatója külön is állítható a `CI_RUNS_ON_HEAVY` változóval ([`operations/ci-speedup.md`](operations/ci-speedup.md)); alapból a `CI_RUNS_ON`-t követik.
- A `CI Gate` is a `CI_RUNS_ON` szerinti futtatón megy; GitHub-hosted módban ez futásonként 1 számlázott perc.

## Mi különbözik GitHub-hosted módban

| Téma | Self-hosted | GitHub-hosted (`ubuntu-latest`) |
|---|---|---|
| Image építése | `docker compose build ci`, a dind démon rétegtárát a jobok között megtartja | `docker/setup-buildx-action` + `docker/build-push-action`, `type=gha` réteg-gyorsítótár (`scope=ci-dev`); a `.github/actions/ci-image` összetett action választja a módot |
| Takarítás (`Clean up`) | `docker compose down --volumes`, a job image-tagjének törlése | kimarad: a virtuális gép eldobódik |
| Gép | B16G314, a runner konténer | 2 vCPU, 7 GB RAM, 14 GB SSD (privát tár, standard futtató), futásonként friss VM |
| Docker Hub | a dind gyorsítótárából | minden job újra letölti a `mariadb`, `rustfs`, `redis` és az építéshez használt alap-image-eket; anonim letöltés, IP-alapú korláttal, ezért a letöltések a `mirror.gcr.io` tükrön át mennek (lásd lent) |
| Költség | nincs | **GitHub-perc**, jobonként felfelé kerekítve |

### Docker Hub korlát és a tükör

A GitHub-hosted futtatók közös IP-címeiről a Docker Hub névtelen letöltési korlátja (429 `Too Many Requests`, majd `authentication required`) gyakran elérhető, titok nélkül ezt tükrözéssel és újrapróbálással kezeljük. A `.github/actions/ci-image` action hosted módban:

- a démonhoz `registry-mirrors` tükröt ad (`https://mirror.gcr.io`, a `/etc/docker/daemon.json` egyesítése, démon-újraindítás); ha ez nem sikerül, figyelmeztetés után a letöltések a Hubra mennek;
- a BuildKit image-et a `mirror.gcr.io/moby/buildkit:buildx-stable-1@sha256:...` (digestre rögzített) címről húzza (előbb korlátozott újrapróbával, majd a `setup-buildx-action` `driver-opts: image=...` beállításával), és a BuildKit `buildkitd-config-inline` beállítása a `docker.io` feloldást is a tükörre irányítja (`# syntax=docker/dockerfile:1` keretrendszer, `FROM` alap-image-ek, `COPY --from=composer:2`); a tükörből hiányzó image-nél a Hub a tartalék, ezért a `Dockerfile` nem változik, és a release/prod image tartalma sem;
- a `tests` és a `compat` job a `services` bemenettel előre letölti a `mariadb-test`, `rustfs-test` és `redis` image-et (`scripts/ci-retry.sh`: 3 próba, 10 s és 30 s várakozással, a végső hiba megmarad);
- az image-építés `docker/build-push-action` lépése 3 próbát kap (20 s és 60 s szünettel); a tényleges építési hiba a harmadik próba után is bukik.

A `release.yml` saját `setup-buildx-action` lépése és a prod image építése változatlan, a Hubról (vagy a gyorsítótárból) húz. Opcionális, titkot igénylő lépés (nincs bekapcsolva): Docker Hub bejelentkezés `docker/login-action`-nel egy `DOCKERHUB_USERNAME` változóval és `DOCKERHUB_TOKEN` titokkal, csak ha a titok létezik és a futás nem fork-PR-ról jön.

A lépések (`docker compose run --rm ... ci <lépés>`) mindkét módban azonosak, a `docker/ci/run.sh` változatlan; az image-et a hosted mód a job `APP_IMAGE` címkéjével tölti be a démonba, a `docker compose run` ezt használja (nem épít újra).

### Réteg-gyorsítótár

- A `lint` job írja vissza a gyorsítótárat (`export-cache: "true"`, `mode=max`, `ignore-error=true`); a többi job csak olvassa. Így nincs hat egyidejű írás ugyanarra a kulcsra.
- A gyorsítótár a **ref szerint látható**: a `main` push-futás írja, a PR-ok onnan olvasnak; a PR saját ágára is ír. A `Dockerfile` (vagy a build kontextus rétegeit érintő fájl) módosítása után az első futásban mind a hat job hidegen épít, utána meleg a gyorsítótár.
- A GitHub tárenként 10 GB gyorsítótárat tart; a régit magától törli.
- A Composer- és npm-csomagok az `ft-ci-cache` Docker-kötetben vannak gyorsítótárazva (`compose.ci.yaml`); GitHub-hosted módban a kötet futásonként új, tehát ott csak a futáson belüli shardok osztoznak rajta. A `vendor` és `node_modules` kötetek jobonként (shardonként) újak.

## GitHub-percek

Mért értékek (próbafutás a GitHub-hosted módban, egy eldobható draft PR-en; a változót nem állítottuk be, a próbaág alapértelmezése volt `ubuntu-latest`). A számlázás jobonként felfelé kerekít egész percre, Linux 1×-es szorzóval.

| Job | Hideg: futásidő | Hideg: számlázott perc | Meleg: futásidő | Meleg: számlázott perc |
|---|---|---|---|---|
| `lint` | 3:19 | 4 | 1:15 | 2 |
| `static` | 3:10 | 4 | 1:10 | 2 |
| `tests` | 4:48 | 5 | 2:49 | 3 |
| `frontend` | 3:04 | 4 | 1:15 | 2 |
| `deploy` | 2:53 | 3 | 1:23 | 2 |
| `compat` | 3:25 (a próba kimaradt: nincs migrációváltozás) | 4 | 3:06 (a próba lefutott) | 4 |
| `CI Gate` | 0:03 | 1 | 0:04 | 1 |
| **Összesen** | | **25** | | **16** |

- Az image építése a meleg gyorsítótárral ~25–30 s jobonként (hidegen ~2,5 perc, mind a hat job párhuzamosan épít).
- Összehasonlításul a self-hosted futások (meleg dind gyorsítótár, de egyetlen runner, ezért sorban): `lint` ~1,6–2, `static` ~1,2, `deploy` ~2, `frontend` ~2, `tests` ~5–7, `compat` ~5 perc, vagyis a falióra-idő sorosan ~17–20 perc; hosted módban a jobok párhuzamosak, a teljes futás ~3–6 perc.
- **Becslés a 3000 percre:** futásonként ~14–16 perc (meleg gyorsítótár; 14, ha a `compat` kimarad, 16, ha lefut), hidegen ~25. Ez 3000 percből ~190–210 meleg futás, óvatosan (kerekített 20 perc/futás, a megszakított futások részleges költségével és az időnkénti hideg gyorsítótárral) **~150 futás**. A `concurrency` miatt egy PR-on az új commit megszakítja a régi futást; a megszakított jobok az addigi percekig számlázódnak.
- Percek nézése: `gh api repos/zsoltacsai/fountaintrade/actions/runs/<id>/timing` (futásonként), a havi összesítő a GitHub Settings → Billing oldalán.

## Biztonság

- A workflow `permissions: contents: read`, az `actions/checkout` `persist-credentials: false`; ez GitHub-hosted módban is így marad. A CI-nek nincs titka, és a váltás nem ad hozzá újat; a tesztkulcsok a `compose.yaml` tesztszolgáltatásaiban vannak.
- A tár privát, ezért fork PR nem releváns. Ha a tár valaha nyilvános lesz, a self-hosted runnert (privilegizált dind) előbb le kell választani, a hosted mód ettől független.
- A GitHub-hosted VM minden futás után megsemmisül: a konténerek által gyökérként írt fájlok (`.env`, `public/build`, `storage`) nem maradnak vissza, a self-hosted `job-started` hook itt nem kell.
- A `CI_RUNS_ON` változó a tárban írható (admin) jogú felhasználóknak módosítható. Az `actionlint` csak a kifejezés szintaxisát ellenőrzi, az értéket nem: érvénytelen JSON (pl. `ubuntu-latest` idézőjel és szögletes zárójel nélkül) a `fromJSON`-ban futásidejű hibát ad, a nem létező címke a jobot `queued` állapotban hagyja. A `null` és a `[]` szöveg nem üres, ezért **nem** esik vissza az alapértelmezésre (a job nem kap érvényes futtatót); csak az üres vagy törölt változó ad self-hosted futtatót. Egyik esetben sem zöld a `CI Gate`. Javítás: a változó törlése vagy helyes JSON-tömb beállítása.

## Visszatérés a self-hosted futtatóra

1. `gh variable delete CI_RUNS_ON --repo zsoltacsai/fountaintrade`
2. Ellenőrizd, hogy a runner `online`: `gh api repos/zsoltacsai/fountaintrade/actions/runners --jq '.runners[] | {name, status}'` (kezelés: [`ci-runner.md`](ci-runner.md)).
3. A hosted módban futó, még nem kész futásokat nem kell leállítani; az újak már a self-hosted futtatóra mennek.
