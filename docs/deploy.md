# Kék-zöld telepítés és frissítés (0.12)

Állapot: 2026-11-28 (0.15: contract fázis, 7. pont). A telepítő elkészült, és egy **helyi, VPS-t szimuláló környezetben** (a B16-on, saját dind-konténerben) végig lett futtatva. Valódi VPS-en, TLS-sel, DNS-sel, GHCR-ből és cosign-aláírással **nincs kipróbálva** (lásd „Mi nincs kipróbálva”).

Kapcsolódó pontok a tervben: 10. (Telepítés a VPS-en; „Expand és contract migrációk”), 26. (production először, kompenzáló intézkedések 1–3. és 9.).

## 1. Felépítés

```
internet ──► edge (nginx 1.30.8, a gazdagép 80-as portja)
               │  upstream: /var/lib/fountaintrade/edge/active.conf
               ├──► web-blue (nginx, statikus fájlok) ──► app-blue (php-fpm)    worker-blue, scheduler-blue
               └──► web-green                         ──► app-green              worker-green, scheduler-green
                                       mariadb, redis (közös, backend hálózat); S3: szolgáltató
```

- `compose.prod.yaml`: a két szín `blue` és `green` profilban (`app-*`, `web-*`, `worker-*`, `scheduler-*`), közös `mariadb`, `redis`, `edge`. A színek image-ét a frissítő ügynök adja át (`FT_BLUE_APP_IMAGE`, `FT_BLUE_WEB_IMAGE`, `FT_GREEN_*`). A `web-<szín>` a saját hálózatán (`blue`/`green`) az `app` álnévvel éri el a saját php-fpm-jét, így a `docker/nginx/default.conf` változatlan.
- Az átváltás az `edge` konfigurációjának újratöltése (`nginx -s reload`): az új workerek az új upstreamre mennek, a régiek befejezik a folyamatban lévő kéréseket (`worker_shutdown_timeout 120s`). Újraindítás nincs.
- Az `edge` csak `127.0.0.1`-ről engedi a `/health/*` és az `/_edge/*` útvonalat (kívülről 403), az `X-Forwarded-For`-t felülírja a valódi kliens címére. Az access log JSON-sor, benne az aktív szín és verzió (`color`, `version`), az upstream és a státusz.
- Production entrypoint (`docker/php/entrypoint-prod.sh`): `config:cache`, `route:cache`, `view:cache`, utána a parancs. **Migráció itt nem fut**, csak a frissítő ügynök futtatja, egyszer, az új színen.
- Health-check a compose-ban: `app-*` (`php-fpm -t`), `web-*` (`/health/live` a saját php-fpm-en át), `edge`, `mariadb`, `redis`.

### Health-végpontok

| Végpont | Tartalom | Válasz |
|---|---|---|
| `/health/live` | a folyamat él | `200 {"status":"ok"}` |
| `/health/ready` | adatbázis (`select 1`), Redis (`ping`), tároló (próbaobjektum írása, olvasása, törlése), migrációk (nincs függő), sor (`size`) | `200` vagy `503`, `{"status":"ok|fail","checks":{"database":"ok",...}}` |

- Csak belső hálózatról (`HEALTH_ALLOWED_NETWORKS`, alapból a magánhálózati tartományok és a loopback) vagy a `X-Health-Token` fejléccel (`HEALTH_TOKEN`, ha be van állítva) érhetők el; más kérésre 404. A kliens címét a `TrustProxies` adja (`TRUSTED_PROXIES`, alapból a magánhálózatok), így az edge mögül érkező külső kérés külsőnek számít.
- A válaszban csak az ellenőrzés neve és `ok`/`fail` van; a hiba osztálya a naplóba megy (`check`, `exception_class`), az üzenete nem. Munkamenetet nem indít.
- Tesztek: `tests/Feature/Health` (hozzáférés, hamisított `X-Forwarded-For`, token, 503 és szivárgás, az egyes ellenőrzések).

### Parancsok az image-ben

| Parancs | Mit csinál | Kilépési kód |
|---|---|---|
| `php artisan ft:migrate` | expand fázis: a függő migrációkat (a contract mappa nélkül) `pretend` módban elemzi; ha bármelyik destruktív (tábla vagy oszlop eldobása, átnevezése, `CHANGE`, `TRUNCATE`, egyedi, elsődleges vagy idegen kulcs, `CHECK` vagy `CONSTRAINT` eldobása, a meglévő oszlopot nem csak lazító `MODIFY`, vagy nem elemezhető migráció), egyiket sem futtatja; különben `migrate --force`. Üres adatbázison (első telepítés) utána a jelölt contract-migrációkat is lefuttatja, hogy a friss telepítés a végső sémát kapja | 0, 3 = megtagadva |
| `php artisan ft:migrate --check` | csak az elemzés | 0, 3 |
| `php artisan ft:migrate --contract --installed=X --rollback-target=Y [--check]` | contract fázis (7. pont): csak a contract mappa, csak `#[UnusedSince]` jelöléssel, a kiadási szabály szerint; kiírja a `due: N`, a `rollback floor: Z`, illetve a `manifest incomplete: …` sort | 0, 1 = egy contract-migráció elbukott, 2 = hibás paraméter, 3 = megtagadva, 4 = a kiadási manifest hiányos |
| `php artisan ft:release:manifest X.Y.Z [--check]` | a kiadást a `release-manifest.json` végére írja (csak a legutolsónál újabbat); `--check`: csak ellenőrzi, hogy szerepel-e | 0, 1 = hiányzik vagy nem újabb, 2 = nem szemantikus verzió |
| `php artisan ft:migrate --contract --all` | fejlesztésben és tesztben: minden jelölt contract-migráció, a kiadási szabály nélkül; `production` alatt 2 | 0, 1, 2, 3 |
| `php artisan ft:make:contract-migration <név> --unused-since=X.Y.Z --table=… [--column=…] [--module=…]` | jelölt contract-migráció a `database/migrations/contract/` (vagy a modul `database/migrations/contract/`) mappába | 0, 2 |
| `php artisan ft:smoke --url=http://web-<szín>` | `/health/live`, `/health/ready`, `/`, `/login` (200, átirányítás nem elég), adatbázis írás és olvasás visszagörgetett tranzakcióban | 0, 1 |
| `php artisan ft:queue:idle` | a kritikus sorok (`DEPLOY_CRITICAL_QUEUES`, alapból `critical,invoicing`; a sorok: `docs/scaling.md`) futó (lefoglalt) feladatai | 0 = nincs, 1 = fut |

A destruktív változás (oszlop vagy tábla eldobása, átnevezés befejezése, típusváltás) a contract fázisban fut, a 7. pont szerint.

## 2. A frissítő ügynök (`ops/deploy/ft-deploy`)

Bash 5 szkript a gazdagépen (systemd vagy kézi futtatás root-ként vagy a `docker` csoport tagjaként). Az app-konténer nem kap Docker-socketet. Függőség: bash 5, Docker Engine a compose pluginnal, coreutils, util-linux (`flock`), gzip; cosign csak bekapcsolt aláírás-ellenőrzésnél.

**Miért bash:** a feladat jórészt `docker compose` hívások sorrendje és kilépési kódjai; bashben ez közvetlen, nincs build és futtatókörnyezet a gazdagépen (a PHP nem kerülhet a gazdagépre, egy PHP CLI-konténernek viszont Docker-socket kellene). Tesztelni a legegyszerűbb: a `docker` és a `cosign` parancsot egy stub váltja ki a `PATH`-on, a bats-tesztek (31 eset, `ops/deploy/tests`) így másodpercek alatt minden hibaágat bejárnak; a shellcheck a statikus ellenőrzés. Mindkettő a fejlesztői image-ben van, és a CI `deploy` jobjában fut.

### Parancsok

```
ft-deploy install <verzió|image:tag>   első telepítés (csak egyszer)
ft-deploy deploy <verzió|image:tag>    kék-zöld frissítés automatikus visszalépéssel
ft-deploy rollback [verzió|image:tag]  vissza az inaktív szín rögzített kiadására, vagy egy megadott régebbi
                                       kiadásra; a visszalépési határnál régebbire soha
ft-deploy status                       aktív és inaktív kiadás, visszalépési határ, fut-e, az utolsó eredmény
```

A `status` futó telepítés alatt `running: yes (…)` sort ír, utána a `current step:` sort (a napló legutolsó sora), és az előző futás eredményét `last result (of an earlier run, not the one in progress):` néven; így egy folyamatban lévő telepítés mellett nem az előző (akár `refused`) eredmény látszik aktuálisnak. Ha nem fut semmi, a sor `last result:`.

Kilépési kódok: 0 siker, 1 hiba és sikeres visszalépés, 2 használati hiba, 3 megtagadva (előellenőrzés, mentés, már telepítve), 4 zárolva (másik futás), 5 a visszalépés is elbukott (kézi beavatkozás kell).

Verzió megadásakor az image `FT_APP_REPOSITORY:<verzió>` és `FT_WEB_REPOSITORY:<verzió>`; image-hivatkozásnál a web image `FT_WEB_REPOSITORY:<tag>`. Letöltés után a telepítő a digestre rögzít (`repo@sha256:…`), az aláírást is ezen ellenőrzi, és ezt írja az állapotba.

### Lépések (a terv 10. pontja szerint)

| # | Lépés a naplóban | Mit csinál | Hiba esetén |
|---|---|---|---|
| – | `lock` | `flock` a `deploy.lock`-on | 4, semmi nem indul |
| – | `recover` | ha egy előző futás megszakadt (`inflight.env`), az edge-et az aktív színre állítja, a másik színt eltávolítja | 5 |
| 1 | `preflight` | szabad hely (`FT_MIN_FREE_MB`, az állapotmappán és a Docker gyökerén), letöltés (`FT_PULL`), cosign (`FT_COSIGN_VERIFY`), a címkék: verzió egyezik a kérttel és a web image-ével, újabb az aktívnál, és az aktív legalább a `io.fountaintrade.min-upgrade-from` címke értéke; nincs futó kritikus sorfeladat | 3, semmi nem indul |
| 2 | `backup` | `FT_BACKUP_COMMAND` (alapból `ops/backup/ft-backup full`, lásd `docs/backup.md`; a régi `hooks/backup-mariadb.sh` helyi `mariadb-dump`-ot készít) | 3, nincs telepítés |
| 3 | `start` | az új szín `app` és `web` szolgáltatása a régi mellett (`--wait`, health-check) | visszalépés |
| 4 | `migrate` | `ft:migrate` az új színen (csak bővítő) | visszalépés |
| – | `worker` | az új szín workere (a migráció után) | visszalépés |
| 5 | `ready`, `smoke` | `/health/ready` a `web-<szín>`-en belülről (`FT_READY_ATTEMPTS` × `FT_READY_INTERVAL`), `ft:smoke` | visszalépés |
| 6 | `switch`, `observe` | az edge upstreamjének cseréje és újratöltése, ellenőrzés az `/_edge/active`-on, az ütemező átköltöztetése; utána `FT_OBSERVE_SECONDS` ideig `/health/ready` az edge-en át, `FT_OBSERVE_MAX_FAILURES` egymás utáni hiba bukás | visszalépés |
| 7 | `stop_old` | a régi szín leállítása (a konténer megmarad, a kézi rollback újraindítja) | csak naplózott hiba |
| 8 | `contract_check` | csak `deploy`-nál: `ft:migrate --contract --check --installed=<új> --rollback-target=<régi>` az új színen; a `rollback floor` sort az állapotba írja | `warning`, a telepítés sikeres |
| 8 | `contract_backup` | csak ha van esedékes contract-migráció: a mentés-horog (`FT_BACKUP_COMMAND`, ugyanaz, mint a 2. lépésben) | `warning`, a contract elmarad, a következő telepítés újrapróbálja |
| 8 | `contract`, `rollback_floor` | `ft:migrate --contract …`; az új visszalépési határ az állapotba (`ROLLBACK_FLOOR`) és a naplóba | `warning`, a forgalom marad az új színen, a következő telepítés újrapróbálja |
| – | `resolve`, `floor` | `rollback`-nél: a megadott kiadás feloldása; a cél nem lehet régebbi a visszalépési határnál, megadott célnál régebbinek kell lennie az aktívnál | 3, semmi nem indul |
| – | `rollback` | ha már átváltott: az edge vissza a régi színre, az ütemező vissza; az új szín konténerei törölve; `/health/ready` az edge-en át | 1, ha sikerült; 5, ha nem |
| – | `result` | `success`, `rolled_back`, `refused`, `failed`, `rollback_failed`, teljes időtartam | |

Az állapot (`state.env`) csak a megfigyelési ablak után változik, így bármely hiba vagy megszakadás után az aktív szín az előző marad. A migrációt a visszalépés nem görgeti vissza: a bővítő migráció mellett a régi kód is fut. A contract fázis figyelmeztetése a `result` sor üzenetében is szerepel (`…; warning: …`), a kilépési kód 0.

Az install ugyanez mentés, verzió-összevetés és kritikus-sor ellenőrzés nélkül, a `blue` színen, az infrastruktúra (`FT_INFRA_SERVICES`) és az edge indításával. **Megtagadja** (3), ha van `installed` jelölő vagy `state.env`, vagy a compose-projektnek van bármilyen konténere vagy volume-ja (a 26. pont 1. intézkedése: nincs újratelepítés, sérült állapotmappa esetén sem írja felül az adatot). Ha az install elbukik, a létrehozott volume-ok miatt az újabb install is megtagad: a hibás első telepítés volume-jait kézzel kell törölni (ez szándékos).

### A deploy-napló (`/var/lib/fountaintrade/deploy.log`)

Soronként egy JSON-objektum, csak hozzáfűzés. A fájl 0640 módú (a `request` sorok `message` mezője a kérő e-mail-címét is tartalmazza, ezért nem világosan olvasható). Mezők: `ts` (UTC), `deploy_id`, `command`, `step`, `status` (`started`, `ok`, `failed`, `refused`, `warning`, `manifest_incomplete`, illetve a `result` sorban az eredmény), `duration_ms` (a lépés vagy a futás ideje), `color` (a célszín), `from_version`, `to_version`, `message` (legfeljebb 500 karakter; titok nem kerül bele, a mentési horog kimenetéből csak az utolsó sor).

```json
{"ts":"2026-11-28T12:00:41Z","deploy_id":"20261128T115930Z-1a2b3c4d","command":"deploy","step":"observe","status":"failed","duration_ms":6120,"color":"green","from_version":"2.0.2","to_version":"2.0.4","message":"ready failed 2 times in a row through the edge (check 3)"}
```

### Állapotmappa (`FT_STATE_DIR`, alapból `/var/lib/fountaintrade`)

`state.env` (aktív szín, színenként verzió és digest, `ROLLBACK_FLOOR`), `installed`, `inflight.env` (futó vagy megszakadt futás), `deploy.lock`, `deploy.log`, `edge/active.conf` (az edge ezt olvassa), `backups/`.

## 3. Első telepítés és frissítés

Előfeltétel a gazdagépen: Docker Engine és compose plugin, bash 5, a tár `compose.prod.yaml`-ja és `ops/deploy` mappája a `FT_PROJECT_DIR`-ben (alapból `/opt/fountaintrade`).

1. `/etc/fountaintrade/deploy.env` a `ops/deploy/deploy.env.example` alapján (repository, cosign-beállítás, időzítések).
2. `/etc/fountaintrade/app.env` (`chmod 600`, root tulajdon): az alkalmazás titkai (`APP_KEY`, `APP_URL`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD`, `AWS_*`, opcionálisan `HEALTH_TOKEN`, `HTTP_PORT`). A telepítő ezt nem olvassa, csak `--env-file`-ként adja a compose-nak.
3. `mkdir -p /var/lib/fountaintrade/backups && chmod 700 /var/lib/fountaintrade`.
4. Ha a registry privát: a GHCR olvasási tokenje a `/etc/fountaintrade/ghcr-read.token` fájlba (lásd „Tokenek a gazdagépen”). Az `ft-deploy` ebből maga jelentkezik be; kézi `docker login` nem kell, és az ügynöknek nem is segítene (lásd lent).
5. Első telepítés: `ft-deploy install 2.0.0`. Utána `ft-deploy status`.
6. Frissítés: `ft-deploy deploy 2.0.1`. Kézi visszalépés: `ft-deploy rollback`.
7. A frissítő ügynök (`ft-deploy-agent.service`) bekapcsolása: lásd „A frissítő ügynök bekapcsolása”.

A kilépési kód és a napló `result` sora a riasztás alapja (a 26. pont 9. intézkedése); az értesítés bekötése még nincs kész.

### Tokenek a gazdagépen

Két külön, csak olvasási jogú token van; a tulajdonos hozza létre és írja a fájlba a VPS-en. A titok nem kerül a tárba, a naplóba, a jelentésbe, a parancssorba vagy a shell-előzménybe, és a csomagolt dokumentáció sem tartalmaz értéket.

| Fájl (`0600`, root) | Mire | Token | `deploy.env` |
|---|---|---|---|
| `/etc/fountaintrade/ghcr-read.token` | az `ft-deploy` ebből jelentkezik be a `ghcr.io`-ra az image-ek letöltése előtt (`install`, `deploy`, `rollback`); az `ft-bootstrap sync` a cosign-ellenőrzéshez | klasszikus GitHub personal access token egyetlen joggal: `read:packages` (a GHCR a megírásakor csak klasszikus tokent fogad; a lejárat legyen rövid, és a csomagokhoz csak olvasási hozzáférése legyen) | `FT_GHCR_TOKEN_FILE` (alapból ez a fájl a `deploy.env` mappájában), `FT_GHCR_USER` (alapból az image tulajdonosa, `ghcr.io/<tulajdonos>/…`) |
| `/etc/fountaintrade/github-releases.token` | `ft-deploy check` és az ügynök óránkénti kiadás-ellenőrzése (kiadási lista, `release-meta.json`); az `ft-bootstrap sync` kiadási módja (kiadás, melléklet, forrásarchívum) | finomhangolt token, **csak erre az egy tárra**, repository-jog: `Contents: Read-only` (a `Metadata: Read` automatikus), más jog nem | `FT_GITHUB_TOKEN_FILE` |

A fájl létrehozása a VPS-en (a token beillesztése nem látszik és nem kerül se a shell-előzménybe, se a folyamatlistába, mert a `read` és a `printf` shell-beépítések):

```sh
umask 077
read -r -s -p 'GHCR token: ' TOKEN && printf '%s\n' "$TOKEN" >/etc/fountaintrade/ghcr-read.token; unset TOKEN
chown root:root /etc/fountaintrade/ghcr-read.token && chmod 600 /etc/fountaintrade/ghcr-read.token
```

A GitHub-token ugyanígy, a `github-releases.token` fájlba. A token lejártakor vagy visszavonásakor ugyanezzel a lépéssel kell lecserélni; a tárba, a naplóba semmi nem kerül.

Viselkedés (bats-tesztekkel igazolt, `registry.bats`, `check.bats`, `sync-release.bats`; valódi GitHubbal és GHCR-rel **nincs kipróbálva**):

- **GHCR.** Az `ft-deploy` az első letöltés előtt, `ghcr.io`-s image-nél, a fájlból `docker login ghcr.io --username <tulajdonos> --password-stdin` hívással jelentkezik be (a token csak a szabványos bemeneten megy át, parancssorban nem látszik, a naplóba és az állapotfájlokba nem kerül). A bejelentkezés egy privát Docker-konfigurációs mappában él (`/var/lib/fountaintrade/docker-config.*`, `0700`), amelyet a `docker pull` és a `cosign verify` használ, és az előellenőrzés végén törlődik; a `/root/.docker` fájlhoz az `ft-deploy` nem nyúl. Ez azért kell, mert az ügynök egysége `ProtectHome=true`-val fut, tehát a `/root/.docker/config.json` kézi bejelentkezése az ügynök számára nem látszik. Más registry (nem `ghcr.io`) esetén nincs bejelentkezés.
- **A fájl hiányzik:** nincs bejelentkezés, a letöltés nyilvános csomagra így is megy; privát csomagnál a megtagadás üzenete: `cannot pull …: the registry requires authentication. no registry token file at …`.
- **A fájl üres vagy a futtató nem olvassa:** az előellenőrzés megtagadja (3), az üzenet megmondja, mi a baj (`is empty`, `is not readable by …; chown root, chmod 600`).
- **A bejelentkezést elutasítják:** `login to ghcr.io as <tulajdonos> failed: the token in … is expired, revoked, not a classic token with read:packages, or does not belong to <tulajdonos>`; a letöltés el sem indul. Ha a token érvényes, de az adott csomagot nem érheti el: `the registry refused the token in …`.
- **Kiadás-ellenőrzés (`ft-deploy check`).** Ha a `FT_GITHUB_TOKEN_FILE` által megnevezett fájl **nincs meg**, a lekérdezés token nélkül megy (nyilvános tárhoz ez elég, nincs szükség tokenre); privát tárnál a GitHub 404-et ad, és az üzenet jelzi: `no token file at …; works for a public repository only`. Ha a fájl megvan, de **üres** vagy **nem olvasható**, a `check` hibával áll meg és megmondja az okot (`is empty`, `exists but is not readable by …`), hálózati kérés nélkül.

### A frissítő ügynök bekapcsolása

A `ft-deploy agent` a kérés-postaládát olvassa és óránként ellenőrzi a kiadásokat (8. pont); önmagában nem telepít, telepítést csak aláírt, ellenőrzött kérésre indít. A systemd-egység (`ft-deploy-agent.service`) az `ft-bootstrap install` része:

- `ft-bootstrap install` (alapesetben) telepíti és `enable --now`-val indítja. **`--no-enable`-lel** (az `operations/install.md` 2.1 pontja az első futásnál ezt ajánlja) az egység csak telepítve van, az ügynök **nem fut**. Ilyenkor a gazdagép-figyelő `agent` ellenőrzése `no update agent heartbeat` figyelmeztetést ad, és az admin „Frissítések” oldal nem éri el az ügynököt. Ez volt a `2.0.0-alpha.4` telepítésén.
- Az `ft-bootstrap status` kiírja: `update agent: running (…)` vagy `update agent: NOT RUNNING (ft-deploy-agent.service: <engedélyezve>, <aktív>)` az indítási paranccsal; az `ft-bootstrap check-env` ugyanezt figyelmeztetésként jelzi (a kilépési kód nem változik). **Egyik sem kapcsol be semmit**, és az `ft-bootstrap sync` csak `try-restart`-ot ad, tehát egy leállított ügynököt nem indít el.
- Bekapcsolás (a tulajdonos döntése; élő rendszerre hat): előbb legyen kész a `deploy.env` (nincs `OWNER` helyőrző, `FT_GITHUB_REPOSITORY`), a token(ek), és ha az admin felületről is frissítenének, az `update-request.pub` (9. pont). Ezután: `systemctl enable --now ft-deploy-agent.service`. Ellenőrzés: `ft-bootstrap status` (`update agent: running`), `systemctl status ft-deploy-agent`, `cat /var/lib/fountaintrade/status/agent.json` (a `heartbeat_at` percenként frissül), `ft-monitor check` (`agent` ok), kiadás-ellenőrzés: `ft-deploy check` vagy az `available.json`.

## 4. GHCR és cosign: a kiadási workflow

A `.github/workflows/release.yml` (`v*.*.*` címkére, csak a `main`-en lévő, zöld `CI Gate`-es commitból) elkészült; leírása, a `release.json` és a kiadási ellenőrzőlista: [`release-process.md`](release-process.md). Ami a telepítőt érinti:

- Az image-ek: `ghcr.io/<owner>/fountaintrade-app:X.Y.Z` és `-web:X.Y.Z` (plusz `-backup-tools:X.Y.Z`), a címkéken az `org.opencontainers.image.version`, `io.fountaintrade.min-upgrade-from` és `io.fountaintrade.requires-maintenance`; az app image-ben `FT_VERSION` és `FT_REVISION` környezeti változó.
- A VPS-en: `FT_COSIGN_VERIFY=1`, `FT_COSIGN_ARGS` a workflow identitásával (minta a `deploy.env.example`-ben), cosign telepítve; privát tárnál `docker login ghcr.io` olvasási tokennel.
- A `min-upgrade-from` a `release.json`-ból jön (a kiadás döntése); a Release mellékletében a `release-meta.json` gépi leírása van.

## 5. Bizonyítás a szimulált környezetben

`ops/deploy-sim/` (külön compose-projekt: `ft-deploy-sim`; a gép fő Docker-démonján csak a dind, a registry, az S3 és a k6 konténer fut, a telepítés a dind belsejében):

- `vps`: `docker:29.9.3-dind` + bash, jq, util-linux; ide kerül a `compose.prod.yaml` és az `ops/deploy` (tarral, mint egy másolás a VPS-re), és itt fut a `ft-deploy`, mint a gazdagépen.
- `registry` (`registry:3.0.0`): a GHCR helyett; a `vps` innen húz (`FT_PULL=1`), digestre rögzít. Cosign kikapcsolva.
- `s3` (RustFS 1.0.7, rögzített IP): a „szolgáltatott S3”; a `compose.prod.yaml` itt sem tartalmaz objektumtárat.
- `k6` (`grafana/k6:1.8.3`, `k6/traffic.js`): folyamatos forgalom (`/` és `/login`, a 2.2.x-eknél `/sim/items` is; útvonalak: `PATHS`; 20 kérés/s) a `vps:8080`-ra.
- Kiadások (`images/Dockerfile`, a valódi `prod` és `web` image-re építve; a 2.2.x-ek leírása lent): 2.0.1; 2.0.2 (bővítő migráció: `sim_notes` tábla); 2.0.3 (hibás Redis-beállítás, a ready elbukik); 2.0.4 (jó kiadás, a hibát az átváltás után kívülről idézzük elő: az új szín `app` konténerének leállítása); 2.0.5 (destruktív migráció: a `sim_notes.body` oszlop eldobása); 2.1.0 (`min-upgrade-from` 2.0.9).

Futtatás: `bash ops/deploy-sim/e2e.sh all` (vagy lépésenként: `up`, `images`, `prepare`, `scenarios`, `down`). Az eredmény: `ops/deploy-sim/results/summary.jsonl`, `deploy.log`, `status.txt` (nem verziózott). A CI ezt nem futtatja (több perc és dind kell); a CI-ben a bats, a shellcheck és a PHP-tesztek futnak.

### Eredmények (2026-11-28, B16)

A második teljes futás (`e2e.sh images`, `prepare`, `scenarios`; az első futás eredménye ugyanez volt, kivéve a 4. esetet, lásd lent). Forgalom: 20 kérés/s, `/` és `/login`; a „hibás” a k6 `http_req_failed` (nem 2xx/3xx vagy hálózati hiba). Az edge-oszlop az edge access logjából számolt kérések verziónként és státuszonként.

| # | Eset | Kilépési kód, eredmény | Forgalom (k6) | Edge szerint | Idő |
|---|---|---|---|---|---|
| 1 | install 2.0.1 | 0, `success` | – | – | 55,3 s |
| 2 | deploy 2.0.2 forgalom alatt | 0, `success`; a `sim_notes` tábla létrejött | 916 kérés, **0 hibás** | 2.0.1: 358 × 200, 2.0.2: 558 × 200 | 34,7 s (ebből megfigyelés 20,8 s) |
| 3 | deploy 2.0.3, a ready elbukik (hibás Redis-host) | 1, `rolled_back` (`ready: web-blue /health/ready failed 10 times`) | 898 kérés, **0 hibás** | 2.0.2: 898 × 200 (végig a v2-n) | 33,9 s |
| 4 | deploy 2.0.4, az új szín `app` konténere az átváltás után 3 s-mal leáll | 1, `rolled_back` (`observe: ready failed 2 times in a row`) | 753 kérés, **127 hibás** (16,9%), 33 eldobott iteráció | 2.0.2: 536 × 200; 2.0.4: 90 × 200, 4 × 502, 123 × 504 | 28,3 s; a leállítástól a megfigyelés bukásáig ~8 s, a visszalépés 4,3 s |
| 5 | elbukó mentés (hiányzó mentési mappa) | 3, `refused` (`backup directory is missing or not writable`) | – | az inaktív szín nem indult el | 1,4 s |
| 6 | deploy 2.0.5 destruktív migrációval | 1, `rolled_back` (`destructive migration refused: 2026_11_28_110000_drop_sim_notes_body`); a `body` oszlop megmaradt | 475 kérés, **0 hibás** | 2.0.2: 475 × 200 | 12,7 s |
| 7a | régebbi verzió (2.0.1) | 3, `refused` (`2.0.1 is older than the active 2.0.2`) | – | – | 0,9 s |
| 7b | közbenső verzió átugrása (2.1.0, `min-upgrade-from` 2.0.9) | 3, `refused` (`2.1.0 requires 2.0.9 or newer`) | – | – | 1,9 s |
| 8 | második install | 3, `refused` (`already installed`) | – | – | 0,03 s |
| 9 | párhuzamos futás: deploy 2.0.4 közben második deploy és rollback | a második deploy 4, a rollback 4 (`lock refused`); az első 0, `success` | 965 kérés, **0 hibás** | 2.0.2: 374 × 200, 2.0.4: 591 × 200 | 35,3 s |
| 10 | kézi `rollback` (2.0.4 → 2.0.2) forgalom alatt | 0, `success`, migráció nélkül | 878 kérés, **0 hibás** | 2.0.4: 324 × 200, 2.0.2: 554 × 200 | 33,0 s |

Megjegyzések:

- A 2., 6. és 10. esetben az edge naplójában 1-1 `499` is van: ez a k6 leállításakor (SIGINT) megszakított utolsó kérés, a k6 nem számolja hibásnak.
- A 4. eset **első futásában** a kiesett php-fpm felé a kérések 30 s-ig lógtak (a k6 időkorlátjáig): 1262 kérésből 81 hibás, a visszalépés 31 s volt, mert a régi web-konténer leállása a lógó kérésekre várt. Javítás: `fastcgi_connect_timeout 3s` a `docker/nginx/default.conf`-ban és 3 s-os próba a megfigyelésben; a második futás számai a táblázatban. A kiesés és a visszaváltás közötti kérések elvesznek; ezt csak az edge-en egy második upstream (a régi szín tartalékként) vagy rövidebb megfigyelési intervallum csökkentené (nyitott).
- Minden frissítés előtt készült mentés (5 darab, egyenként ~690 KB gzip), a mentés ideje 0,5–0,7 s ezen az üres adatbázison.
- Kívülről (a szimulált hálózatból) a `/health/ready` és `/health/live` 403, hamisított `X-Forwarded-For: 127.0.0.1`-gyel is; a `/`, a `/login` és az `/up` 200.

### Háromkiadásos átnevezés és contract (0.15, 2026-11-28, B16)

A 10. eset után ugyanabban a futásban (`cmd_rename`). Kiadások: 2.2.0 (`sim_items.title`, `NOT NULL`); 2.2.1 (expand: új nullable `name` `INSTANT`-tal, a `title` nullable `INPLACE, LOCK=NONE`-nal, kettős írás, `coalesce(name, title)` olvasás, `sim:backfill` a `Backfill` alaposztállyal, 200-as kötegekkel, bérlőnként); 2.2.2 (csak a `name`-et írja és olvassa); 2.2.3 (contract: `title` eldobása, `#[UnusedSince('2.2.1')]`); 2.2.4 (contract a `note`-ra, `#[UnusedSince('2.2.3')]`, túl korai); 2.2.5 (plusz egy jelöletlen contract-migráció a `spare`-re); 2.2.6 (a jelöletlen nélkül). A forgalom 20 kérés/s, a 2.2.0 után a kérések fele a `/sim/items` (ír egy sort és visszaolvassa), a többi `/` és `/login`. Az „eldobott” a k6 `dropped_iterations` (nem érte el a 20 kérés/s-ot, mert a VU-k elfogytak); hibát nem jelent.

Két teljes futás volt. A táblázat a második (`e2e.sh prepare`, `scenarios`; az image-ek az elsőből) számait mutatja; az első futás minden eredménye (kilépési kód, oszlopok, határ) ugyanez volt, 0 hibás kéréssel. Az elsőben a 15. eset összesítő sora érvénytelen JSON volt (idézőjel a parancsban), ezért a mentést elrontó horog szkriptfájl lett.

| # | Eset | Kilépési kód, eredmény | Forgalom (k6): kérés / hibás / eldobott | `sim_items` oszlopai utána | Határ |
|---|---|---|---|---|---|
| 11 | deploy 2.2.0 | 0, `success` | 1101 / **0** / 0 | `title, note, spare` | – |
| 12 | deploy 2.2.1 (expand) | 0, `success` | 1088 / **0** / 60 | `title, note, spare, name` | – |
| 12b | `sim:backfill` | 550 sor, 6 s alatt 0 maradt `NULL`, 0 eltérés | – | | |
| 13 | rollback 2.2.1 → 2.2.0, újra deploy 2.2.1, backfill | 0, 0; a backfill 1525 sor, 3 s, 0 `NULL` | 972 / **0** / 17; 1021 / **0** / 27 | változatlan | – |
| 14 | deploy 2.2.2, rollback → 2.2.1, újra deploy 2.2.2 | 0, 0, 0 | 1199 / **0** / 49; 1207 / **0** / 19; 1271 / **0** / 0 | változatlan | – |
| 15 | deploy 2.2.3, a contract előtti mentés elbukik | 0, `success`, `warning: the backup before the contract phase failed…`; `contract_backup: failed`, contract nem futott | 1018 / **0** / 0 | a `title` megmaradt | – |
| 16 | rollback 2.2.3 → 2.2.2, újra deploy 2.2.3 | 0; 0, `contract_check` (1 esedékes), `contract_backup`, `rollback_floor`, `contract`: ok | 959 / **0** / 0; 1140 / **0** / 0 | **`title` eldobva** | 2.2.2 |
| 17 | a contract után: rollback → 2.2.2, újra deploy 2.2.3 | 0 (`floor`: 2.2.2 nem régebbi a határnál), 0 (0 esedékes) | 975 / **0** / 0; 1161 / **0** / 21 | változatlan | 2.2.2 |
| 17b | `rollback 2.2.1` | **3**, `refused` (`2.2.1 is older than the rollback floor 2.2.2: a contract migration removed what it needs`), 3,1 s, semmi nem indult | – | változatlan | 2.2.2 |
| 18 | deploy 2.2.4, `UnusedSince` túl friss | 0, `success`; `contract_check`: `0 due; 1 deferred` | 1084 / **0** / 39 | a `note` megmaradt | 2.2.2 |
| 19 | deploy 2.2.5, jelöletlen contract-migráció | 0, `success`, `warning: the contract phase was refused…`; `refused: missing or invalid #[UnusedSince('X.Y.Z')]`, semmi nem futott (a már esedékes `note` sem) | 1115 / **0** / 0 | a `note` és a `spare` megmaradt | 2.2.2 |
| 20 | deploy 2.2.6 (a jelöletlen nélkül): újrapróbálás | 0, `success`; a halasztott contract lefutott | 1148 / **0** / 0 | **`note` eldobva** | 2.2.4 |

- A QA-javítások után (az osztályozó, az egy elemes és `IF EXISTS`-es contract, a szigorú manifest) a teljes e2e (`e2e.sh all`) harmadszor is lefutott: minden kilépési kód, oszlop és határ ugyanaz, az átnevezés minden lépése 0 hibás kéréssel (952–1256 kérés lépésenként, 0 eldobott iteráció), a backfill 525 és 1550 sor, 0 `NULL`. A 0.12-es 10. eset (kézi rollback) itt 0, `success` volt (1028 kérés, 0 hibás).
- Egy deploy vagy rollback 36–52 s volt (ebből a megfigyelés ~20 s); a contract-lépések (ellenőrzés, mentés, migráció) együtt 1–3 s ezen a ~5000 soros táblán.
- A második futásban a 0.12-es 10. eset (kézi rollback 2.0.4 → 2.0.2) **1-gyel visszaléptetett**: az átváltás után a megfigyelésben az edge-en át a `/health/ready` kétszer egymás után nem válaszolt 3 s alatt; a k6 szerint 976 kérésből 0 hibás. Az első futásban ugyanez 0, `success` volt. Az ok nem derült ki (a health-kérések nincsenek az edge naplójában); a futás alatt ugyanazon a gépen egy másik szimuláció (0.13) is futott. Ezt a lépést a 0.15 nem változtatta (a `floor` ellenőrzés előtte ok volt). Ezért az átnevezés a második futásban 2.0.4-ről indult.

## 6. Mi nincs kipróbálva

- Valódi VPS (Contabo), a gazdagép systemd-egysége, a `docker` csoport jogai, a lemezméret-ellenőrzés valódi lemezen.
- TLS és a tanúsítvány megújítása valódi CA-val és DNS-sel: az edge TLS-konfigurációja (`ops/deploy/edge/nginx-tls.conf`, HSTS, `X-Forwarded-Proto: https`) és az `ops/vps/ft-tls` elkészült és helyben tesztelt, de valódi gépen **nincs kipróbálva** ([`operations/tls.md`](operations/tls.md)); az edge alapból továbbra is csak HTTP-t szolgál, amíg az `ft-tls enable` nem fut.
- GHCR-ből húzás privát tokennel és cosign-ellenőrzés valódi aláírással: a token-fájlból történő bejelentkezés, a hibaágak és a `cosign` hívása csak bats-tesztben (stub `docker`, `cosign`) vannak ellenőrizve; valódi GHCR-rel és valódi aláírással nincs kipróbálva.
- A mentés és a visszaállítás a 0.13-ban elkészült (`docs/backup.md`): az alapértelmezett horog most `ops/backup/ft-backup full` (adatbázis és objektumtár, titkosítva, külső helyre); a 0.12 e2e-je továbbra is a régi `hooks/backup-mariadb.sh`-t használja.
- Hosszú kérések és WebSocket a reload alatt; a worker és az ütemező viselkedése valódi sorfeladatokkal az átváltás körül.
- Az admin felület gombja (aláírt kérés a sorba) és az értesítés sikertelen telepítésnél.
- A contract fázis valódi, sok millió soros táblán (az `INPLACE` újraépítés ideje és I/O-terhe; a mérés a 0.9 adatán lehetséges); a `Backfill` futása nagy bérlőn és a sor terhelése mellett.
- A kompatibilitási próba egy valódi, tagből épült előző kiadás ellen (még nincs `v*` címke; most a `main` a bázis).

## 7. Contract fázis: destruktív séma-változás leállás nélkül (0.15)

A terv 10. pontja („Expand és contract migrációk”) szerint. A változás három kiadásban megy, a visszalépés végig működik:

| Kiadás | Kód | Migráció | Visszaléphető |
|---|---|---|---|
| N (expand) | mindkét helyre ír, az újat olvassa (átmenetben `coalesce(új, régi)`) | új, nullable oszlop; a régi `NOT NULL` oszlop nullable lesz; átmásoló sorfeladat | N−1-re |
| N+1 | a régi elembe sem ír | – | N-re |
| N+2 (contract) | – | `database/migrations/contract/…` `#[UnusedSince('N')]` | N+1-re |

### Hely és jelölés

- Contract-migráció helye: `database/migrations/contract/`, modulban `modules/<Modul>/database/migrations/contract/`. Létrehozás: `php artisan ft:make:contract-migration drop_title_from_items --unused-since=2.3.0 --table=items --column=title [--module=Catalog]`.
- Kötelező jelölés az anonim osztályon: `return new #[UnusedSince('2.3.0')] class extends Migration { … }` (`App\Database\UnusedSince`). Jelölés nélkül, hibás verzióval vagy nem elemezhető fájllal a contract fázis **egyetlen** migrációt sem futtat (3).
- **Egy contract-migráció egy elemet töröl, egy utasítással, idempotensen** (`App\Deploy\ContractMigrationShape`, a contract fázis és a `MigrationPlacementTest` is ellenőrzi). A MariaDB-ben a DDL automatikusan commitol, ezért egy több utasításos migráció félúton elakadhatna. Az `OnlineSchema::table()` a dobásokat `IF EXISTS`-szel adja ki (`drop column if exists`, `drop index if exists`, `drop foreign key if exists`, `drop constraint if exists`), táblára `Schema::dropIfExists()`. Ha a dobás lefutott, de a migráció nem rögzült, az újrapróbálás így nem bukik el. Az elsődleges kulcs dobása nem idempotens, ezért contractban sem megengedett (karbantartási ablak, a terv 10. pontja).
- A Laravel migrátora a `contract` almappát nem olvassa (a `migrate` nem rekurzív). Ha mégis contract-migráció indulna a contract fázison kívül (`migrate --path=…/contract`, vagy jelölt migráció a rendes mappában), a `MigrationStarted` eseményre kötött kapu (`ContractMigrationGate`) az `up()` előtt kivételt dob; a migráció nem fut és nem rögzül. A `/health/ready` migrációs ellenőrzése a függő contract-migrációt nem számolja függőnek.
- A tesztkészlet a végső (contract utáni) sémán fut: a `Tests\TestCase` a `migrate:fresh` után egyszer `ft:migrate --contract --all`-t futtat.

### A „két kiadás” jelentése (a terv 10. pontja, a szigorúbb értelmezés, döntve 2026-11-28)

Ahogy a kód (`App\Deploy\ContractPolicy`) érti:

- **Kiadáslista.** A „kiadás” a kiadási manifest (`release-manifest.json`, `{"releases": ["2.0.0", …]}`, szigorúan növekvő szemantikus verziók) egy eleme. A távolság a listában mért pozíció-különbség, **nem** a verziószámok különbsége: 2.0.9 → 2.1.0 egy kiadás, 2.0.1 → 2.0.3 is egy, ha 2.0.2 nem jelent meg.
- **Hiányos manifest.** Ha van függő vagy már alkalmazott contract-migráció, és a telepített verzió, a visszalépési cél vagy bármelyik `UnusedSince` nincs a listában, az `ft:migrate --contract` semmit nem futtat, `manifest incomplete: …` sort ír, és 4-gyel lép ki. A telepítő ezt külön állapotként kezeli: `contract` lépés `manifest_incomplete` státusszal, a `result` üzenetében figyelmeztetés, az állapotban `CONTRACT_STATUS=manifest_incomplete: …`, a `ft-deploy status` `contract:` sorában is. A telepítés sikeres marad, a forgalom nem áll le.
- **`UnusedSince` = N**, az első kiadás, amely a régi elemet már nem olvassa (egyszerű törlésnél: egyáltalán nem használja). Átnevezésnél N még írja (a visszaléphetőség miatt), N+1 már nem.
- **1. feltétel:** a telepített verzió legalább két kiadással későbbi az `UnusedSince`-nél (`ContractPolicy::MINIMUM_RELEASES_AFTER_UNUSED = 2`): legkorábban N+2-ben fut.
- **2. feltétel:** a visszalépési cél (az inaktív szín kiadása, a telepítő adja át) **szigorúan későbbi** az `UnusedSince`-nél, mert átnevezésnél N még írja a régi oszlopot: ha N+1-et visszaléptették N-re, és utána N+2 jön, a contract a visszalépési célt (N) törné el. Ilyenkor a migráció halasztott.
- **Visszalépési határ** (a legrégebbi még kompatibilis kiadás): az alkalmazott contract-migrációk közül a legnagyobb `UnusedSince` utáni kiadás a listában (N+1); N-re a contract után nem lehet visszalépni. A telepítő az állapotba (`ROLLBACK_FLOOR`) és a naplóba (`rollback_floor`) írja, sosem csökkenti; a `rollback` ennél régebbire 3-mal megtagad. Ha a listában nincs N utáni kiadás, a határ nem becsülhető: hiba (4), nem csendes N.
- A nem esedékes contract-migráció **halasztott** (`deferred`, a kilépési kód 0): a következő telepítés újra megvizsgálja.
- Friss telepítésen (üres adatbázis) az expand után minden jelölt contract-migráció lefut: régi kód nincs, a friss séma a végső.

### A kiadási manifest karbantartása

- A kiadás a tag előtti kiadási commitban kerül a listába: `docker compose run --rm --no-deps app php artisan ft:release:manifest 2.1.0` (csak a legutolsónál újabb verziót fogad; a tag ugyanerre a commitra mutat, így az image a saját verzióját is listázza).
- A CI `lint` jobja `v*` tagnél (`FT_RELEASE_TAG`) lefuttatja a `ft:release:manifest <tag> --check`-et: ha a tag verziója hiányzik, a job és a `CI Gate` piros, a kiadás nem készülhet el. A listát a `ReleaseManifestTest` minden futáskor ellenőrzi (szigorúan növekvő, szemantikus).
- A kiadási workflow (GHCR, cosign, a 4. pont) még nincs kész; a fenti lépést az fogja futtatni.

### A telepítő lépése

A 7. lépés (`stop_old`) után, csak `deploy`-nál: `contract_check` → ha van esedékes: `contract_backup` (a meglévő mentés-horog) → `contract`. Bármelyik hibája csak figyelmeztetés: a forgalom az új színen marad, a `result` `success`, az üzenetben `warning: …`, a következő telepítés újrapróbálja. Az eredmény a `CONTRACT_STATUS` állapotkulcsba és a `ft-deploy status` `contract:` sorába kerül: `ok: nothing due`, `ok: N contract migration(s) applied`, `deferred: …`, `manifest_incomplete: …`, `warning: …`. A contract nem görgethető vissza: a visszalépés a határig megy, régebbire a mentésből visszaállítás (0.13) kell. A 0.13 mentés-horga (`ft-backup full`) 10–70 s; a contract-lépés csak akkor hívja, ha van esedékes contract-migráció.

### Online DDL MariaDB-n (`App\Database\OnlineSchema`)

A séma-építő SQL-jét (`Blueprint::toSql()`) futtatja, és minden `ALTER TABLE` végére odateszi az `algorithm=instant`, illetve az `algorithm=inplace, lock=none` záradékot; ha a szerver így nem tudja végrehajtani, zárolás helyett azonnal hibát ad (1845/1846), amit `OnlineDdlUnavailable` kivétellé alakít. Nem `ALTER TABLE` utasítást (pl. `create table`) elutasít. A dobásokat `IF EXISTS`-szel adja ki (lásd fent). Nyers alak: `OnlineSchema::alter('items', 'add `code` varchar(32) null')`. A specifikáció `literal-string` (a Larastan level 7 a nem literál argumentumot hibának jelzi az `app/`, `database/`, `modules/` alatt), és futáskor is ellenőrzött: a táblanév azonosító, és nincs benne `;`, megjegyzés (`--`, `#`, `/* */`), visszaper, saját `algorithm`/`lock` záradék vagy páratlan backtick.

### Mi számít expand-változásnak (`App\Deploy\SchemaChangeClassifier`)

A pretend-elemzés utasításait záradékonként vizsgálja, a `MODIFY`-t és az indexdobást a meglévő sémával (`Schema::getColumns`, `getIndexes`) összevetve. Szűk engedélylista: minden más destruktív.

| Változás | Expand |
|---|---|
| új tábla, oszlop, index | szabad |
| `MODIFY` ugyanarra a típusra: `NOT NULL` → `NULL`, hosszabb `varchar`, vagy változatlan | szabad |
| `MODIFY` szűkítés, `NULL` → `NOT NULL`, típus- vagy pontosságváltás, új vagy eltűnő alapérték, eltérő kolláció visszaállítása, nem létező oszlop | destruktív |
| nem egyedi index dobása | szabad |
| egyedi index (a Laravel `dropUnique`-ja is `drop index`), elsődleges kulcs, idegen kulcs, `CHECK`, `CONSTRAINT` dobása, ismeretlen index | destruktív |
| oszlop vagy tábla dobása, átnevezés, `CHANGE`, `TRUNCATE` | destruktív |

Kipróbálva MariaDB 12.3.3-on (kézzel és az `OnlineSchemaTest`-ben):

| Változás | `INSTANT` | `INPLACE, LOCK=NONE` |
|---|---|---|
| új nullable oszlop, új `NOT NULL DEFAULT` oszlop | fut | – |
| oszlop eldobása, átnevezése, `varchar` bővítése | fut | – |
| `NOT NULL` → `NULL` | 1845, a tábla változatlan | fut (újraépítés, írás közben) |
| új index | 1846 („Try ALGORITHM=NOCOPY”) | fut |
| elsődleges kulcs cseréje | – | fut (újraépítés) |
| `int` → `bigint` | 1846 („Try ALGORITHM=COPY”) | 1846, a tábla változatlan |
| fulltext index | – | 1846 („requires a lock. Try LOCK=SHARED”) |

Ami online nem megy (típusváltás, fulltext), az új oszlop + kettős írás + átmásolás mintával vagy karbantartási ablakban (a terv 10. pontja) megy.

### Átmásolás (`App\Database\Backfill\Backfill`)

Absztrakt sorfeladat: `table()`, `pending()` (még át nem másolt sorok), `copy()` (egy kötegre); választható `batchSize()`, `tenantColumn()` (alapból `tenant_id`), `keyColumn()`, `completed()`. Bérlőnként egy lánc (`dispatchForTenants()`), kötegenként egy tranzakció, a következő köteg a kurzorral (`after`) kerül a sorba. Folytatható: a köteg idempotens (`pending()` szűr), egy elbukott köteg után az újraindítás ott folytatja, ahol a még át nem másolt sorok vannak. Az adatmásolás soha nem a migrációban fut.

### Kompatibilitási próba a CI-ben (`compat` job)

- `docker compose run --rm ci compat` (`docker/ci/compat.sh`): a bázis az előző `v*` címke, ha nincs, a `merge-base origin/main HEAD` (a `main`-en futva a `HEAD^`). Csak akkor fut, ha a bázis óta változott migráció, a kiadási manifest, az `app/Database`, az `app/Deploy`, az `app/Console/Commands` (a stubokkal), a `config/deploy.php` vagy maga a próba; tagnél mindig (`FT_COMPAT_FORCE=1`). A job mindig lefut (a kihagyás is siker), így a `CI Gate` megvárja. A bázis feloldása (`::notice`), a kihagyás oka (`::warning`) és az eredmény a job összefoglalójába (`GITHUB_STEP_SUMMARY`) is bekerül; ha a checkoutban nincs `origin/main` és `v*` tag sem, a job piros.
- Menete: a PR kódja `migrate:fresh`-sel felépíti az új (expand) sémát; a bázis kódja (`git archive`, saját `composer install`) `schema:dump`-pal elmenti, majd a bázis füsttesztje (`ft:smoke` a `php artisan serve` ellen, `public/hot`-tal a Vite-manifest helyett) és teljes tesztkészlete fut rajta. A bázis `migrate:fresh`-e a dumpot tölti be, így a régi kód az új sémán fut, az új migrációk PHP-kódja nélkül. Ha a PR új contract-migrációt hoz, ugyanez a contract utáni sémán is lefut.
- Worktree-ben a konténer nem látja a git-történetet; ott `bash scripts/ci-compat.sh` (a gazdagépen bontja ki a bázist). A `docker compose run --rm ci` ilyenkor kiírja, hogy a próba kimaradt.
- A szándékosan rossz példa (contract-migráció, amely a még használt `users.name`-et dobja): a contract utáni sémán a bázis 197 tesztjéből 46 elbukott, a job piros (helyben és a GitHubon, lásd az átadási naplót).
- Statikus ellenőrzés (`tests/Feature/Deploy/MigrationPlacementTest`, a `tests` jobban): a rendes mappákban nincs destruktív utasítás (a fenti osztályozóval) és nincs `#[UnusedSince]`; a contract mappában minden fájl jelölt, elemezhető, és egy elemet töröl idempotensen.

## 8. Az ügynök üzemmódja: aláírt kérések, kiadás-ellenőrzés, karbantartási mód, állapot (R2)

A terv 10. pontja szerint az alkalmazás-konténer nem kap Docker-socketet: a „telepítsd a vX.Y.Z-t” kérést a gazdagépen futó ügynök fogadja. Az ügynök ugyanaz a `ft-deploy`, `agent` paranccsal (`ops/deploy/systemd/ft-deploy-agent.service`); a függőségei a bashon kívül `jq`, `openssl` (3.0 vagy újabb) és `curl`.

### Parancsok

```
ft-deploy agent [--once]       a kérések fogadása és a kiadás-ellenőrzés ciklusa (--once: egy kör, tesztekhez)
ft-deploy check                a közzétett kiadások listája és telepíthetősége (status/available.json)
ft-deploy maintenance on|off   a karbantartási oldal kézi be- és kikapcsolása (az /health/* és az /_edge/* elérhető marad)
```

### A kérés-postaláda (`FT_STATE_DIR/requests/`)

| Mappa | Ki írja | Tartalom |
|---|---|---|
| `inbox/` (0770, `FT_REQUEST_OWNER`, alapból 33:33 = `www-data`) | az alkalmazás (az admin „Frissítések” oldal, R3) | `<id>.json` és `<id>.sig` |
| `processed/`, `seen/` (0700) | az ügynök | a feldolgozott kérés másolata; a már felhasznált azonosítók |
| `../status/requests/<id>.json` (0644) | az ügynök | a kérés eredménye az alkalmazásnak |

- **Kérés** (`<id>.json`, legfeljebb 4096 bájt): `{"v":1,"id":"…","action":"check|deploy|rollback|sync","version":"X.Y.Z","requested_by":"…","issued_at":"UTC","expires_at":"UTC"}`; a `version` `deploy`-nál kötelező, `rollback`-nél elhagyható, `check`-nél tilos; `sync`-nél kötelező (a gazdagép-fájlok szinkronja, `ft-bootstrap sync X.Y.Z --apply --no-restart`). Az `id` 8–64 karakter (`A–Z a–z 0–9 -`), egyezik a fájlnévvel.
- **Aláírás** (`<id>.sig`): a `.json` fájl pontos bájtjainak Ed25519 aláírása, base64-ben. Az alkalmazás a titkos kulcsot csak a saját környezetében tartja; a gazdagépen csak a nyilvános kulcs van (`FT_REQUEST_PUBLIC_KEY`, PEM). Az alkalmazás előbb a `.sig`-et, utána a `.json`-t írja (átnevezéssel), így a `.json` megjelenése jelzi, hogy a kérés kész.
- **Ellenőrzések** (mind elbukhat „rejected” eredménnyel, semmit nem hajt végre): a fájlok kis, szabályos fájlok (szimbolikus link nem); az aláírás érvényes; a mezők pontosan a fentiek; az `action` az engedélyezett négy közül való (`check`, `deploy`, `rollback`, `sync`); a verzió szemantikus; az érvényesség 1–`FT_REQUEST_MAX_AGE` (600) másodperc, még nem járt le, és legfeljebb `FT_REQUEST_CLOCK_SKEW` (60) másodperccel van a jövőben; az `id` még nem szerepelt (nincs újrajátszás). A kérés a **feldolgozás előtt** átkerül az ügynök privát mappájába, így az alkalmazás már nem cserélheti ki.
- **Mit nem tud a kérés:** parancsot, útvonalat, image-hivatkozást nem hordoz. A `deploy` kérés ugyanazt az előellenőrzést futtatja, mint a kézi `ft-deploy deploy` (cosign, verzió, `min-upgrade-from`, szabad hely, kritikus sorfeladatok, mentés), tehát egy feltört alkalmazás sem tud mást kérni, mint egy aláírt, újabb, még telepíthető kiadás telepítését.
- **A `sync` kérés előellenőrzése** (a `deploy`-éhoz hasonló, a gazdagépen fut, a `ft-bootstrap`-ot csak ezután indítja): van telepített kiadás; a kért verzió nem régebbi az aktívnál; és vagy egyezik az aktívval, vagy szerepel a `check` által írt kiadáslistában (`status/available.json`). Ismeretlen, hiányzó listában lévő vagy régebbi verzióra a kérés „refused” eredményt kap, a `ft-bootstrap` nem fut. A tag létezését, az aláírását és a helyi módosítások hiányát utána a `ft-bootstrap sync` ellenőrzi. Egy feltört alkalmazás így nem állíthatja vissza régebbi gazdagép-fájlokra a gépet, és nem is közzé nem tett kiadásra kérhet szinkront.
- **Adatvédelem:** a kérés `requested_by` mezője a kérő admin e-mail-címe; a `processed/` (0700) és a `deploy.log` (0640) mellett az eredményfájl (`status/requests/<id>.json`, 0644) is tartalmazza, mert az alkalmazásnak olvasnia kell. Ez szándékos: az eredményfájlt csak a gazdagép és az alkalmazás konténere olvassa, nyilvánosan nem szolgáljuk ki.
- **Eredmény:** `status` (`done` vagy `rejected`), `outcome` (`success`, `rolled_back`, `refused`, `failed`, `rollback_failed`, `busy`, `rejected`), `exit_code`, `reason`, `deploy_id`; az utolsó 100 marad.
- A kérés-ellenőrzés a `deploy.log`-ban `request` lépésként is megjelenik (`accepted`, `rejected`).

### Kiadás-ellenőrzés (`check`)

A GitHub Releases API-t olvassa (`FT_GITHUB_REPOSITORY` vagy `FT_RELEASES_URL`; privát tárnál `FT_GITHUB_TOKEN_FILE`; a token csak fejlécként megy ki, parancssorban és naplóban nem jelenik meg; ha a fájl nincs meg, token nélkül kérdez, ami nyilvános tárnál elég: „Tokenek a gazdagépen”, 3. pont). Minden nem piszkozat kiadásnál a `release-meta.json` mellékletet olvassa (`docs/release-process.md` 7. pont), és csak az aktívnál újabb verziókat veszi fel az `available.json`-ba (legújabb elöl): `installable` és `reason` (előkiadás; a telepített verzió régebbi a `min_upgrade_from`-nál, tehát előbb a közbenső kiadás kell; nincs telepítve), `requires_maintenance`, a változott modulok, a migrációk száma, a jegyzet hivatkozása. Hiba esetén az előző lista marad és az `error` mező kitöltődik; a forrás-URL-be írt hitelesítő adat (`user:token@`) a `source` és az `error` mezőben `***`-ra cserélődik. A hibás típusú metaadatú kiadást (`modules`, `migrations`) kihagyja. Az ügynök `FT_CHECK_INTERVAL` másodpercenként (alapból óránként) ellenőriz; 0 kikapcsolja.

### Karbantartási mód

- Csak akkor, ha az image `io.fountaintrade.requires-maintenance=true` címkéjű (a `release.json` döntése). Menete: `maintenance_on` (az edge a 503 oldalt adja, `Retry-After: 120`; az `/api/v1` szinkron-kérések is 503-at kapnak, a kassza a sorában tartja őket), `start`, `migrate`, … `observe`, `stop_old`, `maintenance_off`.
- **Hiba a migráció előtt:** visszalépés és a karbantartás kikapcsolása. **Hiba a migráció indítása után:** a visszalépés az edge-et visszaállítja, de **a karbantartási oldal bekapcsolva marad**, az eredmény `rollback_failed` (5), mert a régi kód az új sémán nem biztonságosan fut: mentésből visszaállítás (`docs/backup.md`) vagy javítás előre, majd `ft-deploy maintenance off`.
- A kapcsoló az edge `maintenance-on.map` fájlja (`FT_STATE_DIR/edge`); a `ft-deploy status` és a `status/current.json` mutatja. Az edge `nginx.conf` változása host-oldali fájlcsere és `nginx -s reload` (a telepítő csak image-eket cserél).

### Állapot-export (`FT_STATE_DIR/status/`, 0755, csak olvasásra az alkalmazásnak)

| Fájl | Tartalom |
|---|---|
| `current.json` | telepítve-e, fut-e, aktív és inaktív szín és verzió, visszalépési határ, contract állapot, karbantartás, utolsó eredmény |
| `history.json` | az utolsó 50 telepítési eredmény, legújabb elöl |
| `available.json` | a `check` eredménye |
| `notice.json` | a tervezett frissítés közleménye (a telepítés előtt kerül ki, a végén törlődik; az állapotoldal és az admin felület mutatja: terv 26. pont 4.) |
| `agent.json` | az ügynök szívverése (`heartbeat_at`), a monitor ezt figyeli (R5) |
| `requests/<id>.json` | a kérések eredménye |

Titok, jelszó, token nincs bennük (teszt: `status.bats`).

### Értesítés sikertelen telepítésnél

`FT_NOTIFY_COMMAND` (bash-parancs) fut minden nem sikeres eredménynél (`FT_NOTIFY_ON=all`: sikernél is), a környezetében `FT_NOTIFY_EVENT=deploy.result`, `FT_NOTIFY_STATUS`, `FT_NOTIFY_MESSAGE`, `FT_NOTIFY_DEPLOY_ID`, `FT_NOTIFY_COMMAND_NAME`, `FT_NOTIFY_FROM_VERSION`, `FT_NOTIFY_TO_VERSION`; legfeljebb 30 másodpercig. A hibája csak `notify warning` naplósor, a kilépési kód nem változik. A konkrét küldő (webhook, e-mail) a monitorozás szelet (R5) része; az admin felület értesítése az R3-é.

### Mi van kipróbálva és mi nincs (R2)

- Kipróbálva: bats (`requests.bats`, `check.bats`, `maintenance.bats`, `status.bats`; az aláírás php/libsodium-mal készül, az ellenőrzés a gazdagép `openssl pkeyutl`-jával: a két oldal együttműködése így tesztelt); a karbantartási oldal egy valódi `nginx:1.30.8-alpine` edge-en (503, `Retry-After`, a kérés a `/health/*` és `/_edge/*` útvonalra átmegy, kikapcsolás után visszaáll).
- **Nincs kipróbálva:** valódi GitHub API és token (a `curl` a tesztekben stub), a systemd-egység valódi gépen, az `agent` hosszú futása (memória, naplóforgatás), a kérés-postaláda jogosultságai az alkalmazás-konténerrel (R3 köti be), a karbantartási oldal valódi felhasználói forgalom alatt (a kassza-PWA 503-kezelése), a `rollback_failed` karbantartás-ág valódi sémaváltozással.

## 9. Az admin felület: egy kattintásos frissítés (R3)

Az `/admin/updates` oldal (platform admin, 2FA) az ügynök állapot-exportját olvassa, és a kéréseit aláírva a postaládába teszi; az alkalmazás **nem fér hozzá** a Dockerhez, a hoszthoz vagy a telepítőhöz.

### Kulcspár

1. `docker compose run --rm --no-deps app php artisan ft:updates:keygen --public-key-file=/tmp/update-request.pub` (a titkos kulcs egyszer jelenik meg, `UPDATE_REQUEST_SIGNING_KEY=…` alakban).
2. A titkos kulcs a produkciós `.env`-be kerül (`UPDATE_REQUEST_SIGNING_KEY`), a tárba, naplóba nem. A publikus PEM a hoszton `/etc/fountaintrade/update-request.pub` (`FT_REQUEST_PUBLIC_KEY`), 0644. Kulcscsere: új pár, a PEM cseréje, az `.env` frissítése, az app újraindítása; a régi kulccsal aláírt kérés a következő ellenőrzéskor elutasul.
3. A `compose.prod.yaml` az app és az ütemező szolgáltatásokba köti: `FT_STATE_DIR/status` (csak olvasható) és `FT_STATE_DIR/requests/inbox` (írható; az `ft-deploy install` és az `agent` hozza létre, 0770, tulajdonos `FT_REQUEST_OWNER`, alapból 33:33 = www-data).

### Műveletek és védelem

| Művelet | Útvonal | Védelem |
|---|---|---|
| Ellenőrzés most | `POST /admin/updates/check` | platform admin + 2FA, `throttle:6,1`; csak üres várakozási sor mellett |
| Telepítés | `POST /admin/updates/install` | + a jelenlegi jelszó; csak az `available.json`-ban szereplő, `installable` verzió |
| Visszagörgetés | `POST /admin/updates/rollback` | + a jelenlegi jelszó; csak ha van inaktív szín |

- Minden kérés Ed25519-tel aláírt, 300 másodperces érvényességű, egyszer használható azonosítóval (az ügynök a lejárt, ismétlődő, hibás aláírású kérést elutasítja, `docs/deploy.md` 8. pont). Egyszerre egy kérés lehet folyamatban: a foglaltság-ellenőrzés és a függő kérés rögzítése a gyorsítótár `updates.submit` zárja alatt fut (két egyidejű kattintásból csak egy jut át; a másik `busy`). A `updates.pending` kulcs a kérés eredményéig él, legfeljebb `UPDATE_PENDING_TTL` (3600) másodpercig, hogy egy hosszú telepítés eredménye is megjelenhessen; az ügynök által soha meg nem válaszolt kérés `UPDATE_REQUEST_TTL` + 60 másodperc után már nem tart foglaltnak (a futó telepítést a `current.json` `running` jelzője továbbra is foglaltnak mutatja). A kérés fájlpárjából (`.sig`, `.json`) a `.json` írási hibájakor a `.sig` is törlődik.
- Az elutasított kérés (hibás jelszó vagy mező: `platform.update.{deploy,sync,rollback}_rejected`) és a megtagadott kérés (`platform.update.{check,deploy,sync,rollback}_refused`) is audit-bejegyzést kap, `reason` kóddal és érték nélkül (jelszó, verzió nem kerül bele). Minden kérés audit-bejegyzést kap: `platform.update.{check,deploy,sync,rollback}_requested` (a kérő, a verzió, az IP); az eredmény az ügynök naplójában és a `status/requests/<id>.json` fájlban van.
- Az oldal a folyamatban lévő frissítés alatt négy másodpercenként frissül; a tervezett frissítés közleménye (`notice.json`) is itt jelenik meg.
- `ft:updates:sync` (10 percenként az ütemezőből): e-mailt küld a `PLATFORM_ADMINS` címekre az új telepíthető kiadásról és a sikertelen, visszagörgetett frissítésről, mindegyikről egyszer (`updates.notified.*` kulcsok a gyorsítótárban).

### Mi van kipróbálva és mi nincs (R3)

- Kipróbálva (PHPUnit): hozzáférés (nem admin 403), az oldal állapotfájlok nélkül és ezekkel, a szívverés lejárata, az aláírt kérés felépítése és az **`openssl pkeyutl -rawin` ellenőrzés** a PHP-val aláírt kérésen, a jelszó-megerősítés, ismeretlen és nem telepíthető verzió elutasítása, offline ügynök és folyamatban lévő frissítés, a függő kérés feloldása, hiányzó kulcs, audit-bejegyzés, a kulcsgenerálás, az értesítések egyszeri küldése.
- **Nincs kipróbálva:** a postaláda jogosultságai valódi konténerrel és hoszt-felhasználóval (az `ft-deploy` ellenőrzi a hoszton), egy valódi e-mail kiküldése, a Vue oldal böngészőben (csak típus- és build-ellenőrzés fut), a frissítés végigfutása az admin felületről valódi hoszton.

## 10. Gazdagép-fájlok szinkronja: git-klón és kiadási archívum

A `compose.prod.yaml` és az `ops/` nem része az image-nek (`operations/install.md`, „Ismert hiányok”): ha egy kiadás `release-meta.json`-jában `host_files.requires_update` igaz, a gazdagépen szinkron kell, mielőtt a `ft-deploy deploy` fut. Az `ft-bootstrap sync X.Y.Z` két forrásból dolgozik; a forrást a projektmappa dönti el (`--source git|release` felülírja):

| Forrás | Mikor | Mit csinál `--apply`-nál |
|---|---|---|
| `git` | a `FT_PROJECT_DIR` git-klón | `git fetch --tags`, a címke kicsekkolása, idempotens `install`, ügynök-újraindítás; helyi módosítás esetén megtagad |
| `release` | a mappa **nem** git-klón (pl. `git archive`-ból vagy a kiadási archívumból készült, mint a Hostman-gépen) | az alábbiak; a `.git` nem kell |

A parancs a `/usr/local/bin/ft-bootstrap` linken át is a valódi helyéről számolja a projektmappát (korábban a link mappájából: `/usr`-t vett projektnek, innen a `/usr is not a git checkout` hiba).

### Kiadási mód (`release`)

Beállítás a `deploy.env`-ből: `FT_GITHUB_REPOSITORY` (kötelező, `tulajdonos/név`), `FT_GITHUB_TOKEN_FILE` (privát tárhoz; hiányzó fájlnál token nélkül), `FT_COSIGN_VERIFY` és `FT_COSIGN_ARGS` (mint a telepítőnél), `FT_GHCR_TOKEN_FILE` és `FT_GHCR_USER` (a cosign-ellenőrzés registry-bejelentkezéséhez). Környezeti változók: `FT_CONFIG` (a `deploy.env` helye), `FT_SYNC_TIMEOUT` (letöltési időkorlát, alapból 120 s), `FT_GITHUB_API` (a GitHub API alap-URL-je, tesztekhez).

Lépések (az előnézet 1–5. lépése csak olvas és letölt; semmit nem ír a projektmappába):

1. A `GET /repos/<tár>/releases/tags/vX.Y.Z` kiadás (nem piszkozat) `release-meta.json` melléklete: `schema` 1, a `version` és a `tag` egyezik, a `revision` 40 jegyű commit-azonosító. A token fejlécként, fájlleíróról megy ki.
2. A forrásarchívum a **commit-azonosító** szerint töltődik le (`GET /repos/<tár>/tarball/<revision>`, legfeljebb 100 MiB), nem a címke neve szerint, így egy később áthelyezett címke nem változtat rajta.
3. **Az archívum a kiadott commitból való:** a `git archive` pax-fejlécében lévő commit-azonosító egyezik a `revision`-nel; ha az archívumnak nincs ilyen fejléce, a legfelső mappa nevének végén álló rövid azonosító a `revision` előtagja kell legyen. Eltérésnél megáll.
4. **Aláírás (a telepítő szabálya szerint):** `FT_COSIGN_VERIFY=1` mellett (alapérték) a `cosign verify` a `release-meta.json` `images.app` digest-hivatkozását ellenőrzi a `FT_COSIGN_ARGS`-szal (a `release.yml` identitása a címkén), és az aláírásba foglalt `githubWorkflowSha` pontosan a `revision` kell legyen; így az archívum és az aláírt image ugyanahhoz a commithoz tartozik. Hiányzó `cosign`, digest nélküli meta vagy eltérő commit esetén megáll. `FT_COSIGN_VERIFY=0` mellett látható figyelmeztetés van, és csak a 3. lépés véd.
5. Kicsomagolás ideiglenes mappába: csak a `compose.prod.yaml` és az `ops/`; link, speciális fájl, setuid/setgid bit esetén megáll.
6. **Előnézet:** a mai fájlok és a kiadás összevetése: `M` (eltér), `A` (új), és külön lista a csak a gazdagépen lévő fájlokról (**ezeket soha nem törli**). `--diff` az eltérő fájlok egységes diffjét is kiírja. A mappában lévő `.source-ref` és `.source-commit` a mai állapotot mutatja (`unknown`, ha nincsenek).
7. `--apply`: a telepítés zárja (`deploy.lock`; fut telepítés: kilépési kód 4, semmi nem változik) → **mentés** `/var/backups/fountaintrade-host-<időbélyeg>-<mai ref>.tar.gz` (`0600`: `compose.prod.yaml`, `ops/`, a két jelölőfájl) → a fájlok cseréje tarral, a módok megőrzésével (a futó szkriptet a csere nem szakítja meg) → ellenőrzés, hogy nem maradt eltérés; **ha a csere félbeszakad, vagy utána még van eltérés, a szkript maga visszaállítja a mentést** (a kiadás által újonnan hozott fájlokat törli, a mentést visszacsomagolja, majd a fák tartalmát és módjait összeveti a mentéssel), és csak utána jelez hibát: `restored from …` (a fák úgy vannak, ahogy a sync előtt, a következő futás tiszta lappal indul) vagy `restoring them … failed or could not be verified` (kézi lépés: `tar -xzf` a mentésből és a kiadás által hozott fájlok törlése), mindkét esetben kilépési kód 1 → a `.source-ref` (`vX.Y.Z`) és a `.source-commit` (a teljes azonosító) frissítése → az idempotens `ft-bootstrap install` az **új** szkripttel (egységek, linkek, mintafájlok; meglévő konfigurációt nem ír felül) → `systemctl try-restart ft-deploy-agent.service` (`--no-restart` nélkül; leállított ügynököt nem indít el). A `compose.prod.yaml` változása a következő `ft-deploy deploy`-jal lép életbe.
8. Ha az `install` elbukik, a fájlok már az új kiadáson vannak, és a következő `sync X.Y.Z --apply` **megismétli** az `install`-t (nem „nothing to apply”). A helyi módosításokat a csere felülírja: a mentésben megvannak; visszaállítás: `tar -xzf /var/backups/fountaintrade-host-….tar.gz -C /opt/fountaintrade`, majd `ft-bootstrap install`.

Az admin felület „Gazdagép-fájlok frissítése” gombja (8. és 9. pont) ugyanezt futtatja (`--apply --no-restart`), tehát kiadási módban is működik.

### Kézi lépések (a gép még a régi `ft-bootstrap`-pal fut, vagy a GitHub nem érhető el)

A kiadási mód az `alpha.5`-tel jön; egy `alpha.4`-es gépen az `alpha.4` parancs még nem tudja, ezért az **első** átállás kézi, ugyanazokkal a védelmekkel. A `<tulajdonos>` a GitHub-szervezet, az `X.Y.Z` a kiadás; minden parancs root-ként fut, a token a fájlból olvasódik, nem kerül a parancssorba vagy az előzménybe.

```sh
VERSION=X.Y.Z
BASE=https://api.github.com/repos/<tulajdonos>/fountaintrade
AUTH=/etc/fountaintrade/github-releases.token
WORK=$(mktemp -d) && cd "$WORK"
api() { curl --fail --silent --show-error --location --header @<(printf 'Authorization: Bearer %s\n' "$(tr -d '\r\n' <"$AUTH")") "$@"; }

api --header 'Accept: application/vnd.github+json' "$BASE/releases/tags/v$VERSION" -o release.json
api --header 'Accept: application/octet-stream' "$(jq -r '.assets[] | select(.name == "release-meta.json") | .url' release.json)" -o meta.json
REVISION=$(jq -r .revision meta.json)
api --header 'Accept: application/vnd.github+json' "$BASE/tarball/$REVISION" -o source.tar.gz

head -c 2048 < <(gzip -dc source.tar.gz) | tr -d '\0' | grep -a -o 'comment=[0-9a-f]\{40\}'   # a REVISION értéke kell legyen
cosign verify <a deploy.env FT_COSIGN_ARGS értékei> "$(jq -r .images.app meta.json)" | jq -r '.[].optional.githubWorkflowSha'   # ugyanaz a REVISION

TOP=$(tar -tzf source.tar.gz | head -n 1 | cut -d/ -f1)
mkdir tree && tar -xzf source.tar.gz -C tree --strip-components=1 --no-same-owner -- "$TOP/compose.prod.yaml" "$TOP/ops"
find tree ! -type f ! -type d     # nem lehet kimenet
diff -ru /opt/fountaintrade/ops tree/ops; diff -u /opt/fountaintrade/compose.prod.yaml tree/compose.prod.yaml

flock -n /var/lib/fountaintrade/deploy.lock true || echo "fut egy telepítés, várj"
( cd /opt/fountaintrade && umask 077 && tar -czf "/var/backups/fountaintrade-host-$(date -u +%Y%m%dT%H%M%SZ)-manual.tar.gz" compose.prod.yaml ops .source-ref .source-commit )
tar -C tree -cf - compose.prod.yaml ops | tar -C /opt/fountaintrade -xf - --no-same-owner
printf 'v%s\n' "$VERSION" >/opt/fountaintrade/.source-ref; printf '%s\n' "$REVISION" >/opt/fountaintrade/.source-commit
/opt/fountaintrade/ops/vps/ft-bootstrap install --project-dir /opt/fountaintrade
systemctl try-restart ft-deploy-agent.service
cd / && rm -rf "$WORK"
```

Ha az `install` a mappában még nem fut jól az új kiadásnál, a mentésből visszaállítható (fent). A kézi lépések az `alpha.4 → alpha.5` átálláson **nincs kipróbálva** valódi gépen; utána minden további kiadás `ft-bootstrap sync X.Y.Z` (előnézet), `ft-bootstrap sync X.Y.Z --apply`.

### Mi van kipróbálva és mi nincs (a gazdagép-szinkron kiadási módja)

- Kipróbálva (bats, `ops/vps/tests/sync-release.bats`, stub `curl`, `cosign`, `docker`, `systemctl`; a kiadás és az archívum helyi `git archive`-ból készül): az előnézet git-klón nélkül, `--diff`, a csak a gazdagépen lévő fájlok megtartása, a félbeszakadt csere automatikus visszaállítása a mentésből (az újonnan hozott fájlok törlésével, a gazdagépes fájlok érintetlenek), az eltérő módok és a csere utáni eltérés visszaállítása, a mentés és a csere a módok megőrzésével, a jelölőfájlok, az ügynök újraindítása és a `--no-restart`, a zár (4), a `--dry-run`, a sikertelen `install` ismétlése, a token fejlécként és soha nem parancssorban, token nélküli kérés, a hiányzó kiadás, piszkozat, hibás `release-meta.json`, másik commit archívuma, a pax-fejléc nélküli archívum két ága, link az archívumban, hiányzó `compose.prod.yaml`, a cosign minden ága (egyezik, eltérő commit, elbukik, digest nélkül, kikapcsolva), a registry-bejelentkezés a cosignhoz és annak törlése, a symlinken át indítás.
- **Nincs kipróbálva:** valódi GitHub API és token (a `curl` stub); hogy a GitHub `tarball` archívuma a `git archive` pax-fejlécét hordozza (ezen alapul a 3. lépés fő ága; ha nem, a mappanév-ág véd); a valódi `cosign verify` kimenete a `githubWorkflowSha` mezővel (a keyless GitHub-azonosságú aláírások tanúsítványkiterjesztéséből jön; ha a mező hiányzik, a sync megáll és a kézi lépések maradnak); valódi GHCR-bejelentkezés; a systemd alatt futó ügynök `sync` kérése; a valódi VPS.
