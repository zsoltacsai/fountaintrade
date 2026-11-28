# Kék-zöld telepítés és frissítés (0.12)

Állapot: 2026-11-28. A telepítő elkészült, és egy **helyi, VPS-t szimuláló környezetben** (a B16-on, saját dind-konténerben) végig lett futtatva. Valódi VPS-en, TLS-sel, DNS-sel, GHCR-ből és cosign-aláírással **nincs kipróbálva** (lásd „Mi nincs kipróbálva”).

Kapcsolódó pontok a tervben: 10. (Telepítés a VPS-en), 26. (production először, kompenzáló intézkedések 1–3. és 9.).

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
| `php artisan ft:migrate` | a függő migrációkat `pretend` módban elemzi; ha bármelyik destruktív (tábla vagy oszlop eldobása, átnevezése, `CHANGE`, `TRUNCATE`, vagy nem elemezhető migráció), egyiket sem futtatja; különben `migrate --force` | 0, 3 = megtagadva |
| `php artisan ft:migrate --check` | csak az elemzés | 0, 3 |
| `php artisan ft:smoke --url=http://web-<szín>` | `/health/live`, `/health/ready`, `/`, `/login` (200, átirányítás nem elég), adatbázis írás és olvasás visszagörgetett tranzakcióban | 0, 1 |
| `php artisan ft:queue:idle` | a kritikus sorok (`DEPLOY_CRITICAL_QUEUES`, alapból `critical`) futó (lefoglalt) feladatai | 0 = nincs, 1 = fut |

A contract-lépés (oszlop vagy tábla eldobása egy későbbi kiadásban, karbantartási móddal) még nincs megoldva: most minden destruktív migrációt megtagad a telepítő.

## 2. A frissítő ügynök (`ops/deploy/ft-deploy`)

Bash 5 szkript a gazdagépen (systemd vagy kézi futtatás root-ként vagy a `docker` csoport tagjaként). Az app-konténer nem kap Docker-socketet. Függőség: bash 5, Docker Engine a compose pluginnal, coreutils, util-linux (`flock`), gzip; cosign csak bekapcsolt aláírás-ellenőrzésnél.

**Miért bash:** a feladat jórészt `docker compose` hívások sorrendje és kilépési kódjai; bashben ez közvetlen, nincs build és futtatókörnyezet a gazdagépen (a PHP nem kerülhet a gazdagépre, egy PHP CLI-konténernek viszont Docker-socket kellene). Tesztelni a legegyszerűbb: a `docker` és a `cosign` parancsot egy stub váltja ki a `PATH`-on, a bats-tesztek (31 eset, `ops/deploy/tests`) így másodpercek alatt minden hibaágat bejárnak; a shellcheck a statikus ellenőrzés. Mindkettő a fejlesztői image-ben van, és a CI `deploy` jobjában fut.

### Parancsok

```
ft-deploy install <verzió|image:tag>   első telepítés (csak egyszer)
ft-deploy deploy <verzió|image:tag>    kék-zöld frissítés automatikus visszalépéssel
ft-deploy rollback                     vissza az inaktív szín rögzített kiadására
ft-deploy status                       aktív és inaktív kiadás, fut-e, az utolsó eredmény, konténerek
```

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
| – | `rollback` | ha már átváltott: az edge vissza a régi színre, az ütemező vissza; az új szín konténerei törölve; `/health/ready` az edge-en át | 1, ha sikerült; 5, ha nem |
| – | `result` | `success`, `rolled_back`, `refused`, `failed`, `rollback_failed`, teljes időtartam | |

Az állapot (`state.env`) csak a megfigyelési ablak után változik, így bármely hiba vagy megszakadás után az aktív szín az előző marad. A migrációt a visszalépés nem görgeti vissza: a bővítő migráció mellett a régi kód is fut.

Az install ugyanez mentés, verzió-összevetés és kritikus-sor ellenőrzés nélkül, a `blue` színen, az infrastruktúra (`FT_INFRA_SERVICES`) és az edge indításával. **Megtagadja** (3), ha van `installed` jelölő vagy `state.env`, vagy a compose-projektnek van bármilyen konténere vagy volume-ja (a 26. pont 1. intézkedése: nincs újratelepítés, sérült állapotmappa esetén sem írja felül az adatot). Ha az install elbukik, a létrehozott volume-ok miatt az újabb install is megtagad: a hibás első telepítés volume-jait kézzel kell törölni (ez szándékos).

### A deploy-napló (`/var/lib/fountaintrade/deploy.log`)

Soronként egy JSON-objektum, csak hozzáfűzés. Mezők: `ts` (UTC), `deploy_id`, `command`, `step`, `status` (`started`, `ok`, `failed`, `refused`, illetve a `result` sorban az eredmény), `duration_ms` (a lépés vagy a futás ideje), `color` (a célszín), `from_version`, `to_version`, `message` (legfeljebb 500 karakter; titok nem kerül bele, a mentési horog kimenetéből csak az utolsó sor).

```json
{"ts":"2026-11-28T12:00:41Z","deploy_id":"20261128T115930Z-1a2b3c4d","command":"deploy","step":"observe","status":"failed","duration_ms":6120,"color":"green","from_version":"2.0.2","to_version":"2.0.4","message":"ready failed 2 times in a row through the edge (check 3)"}
```

### Állapotmappa (`FT_STATE_DIR`, alapból `/var/lib/fountaintrade`)

`state.env` (aktív szín, színenként verzió és digest), `installed`, `inflight.env` (futó vagy megszakadt futás), `deploy.lock`, `deploy.log`, `edge/active.conf` (az edge ezt olvassa), `backups/`.

## 3. Első telepítés és frissítés

Előfeltétel a gazdagépen: Docker Engine és compose plugin, bash 5, a tár `compose.prod.yaml`-ja és `ops/deploy` mappája a `FT_PROJECT_DIR`-ben (alapból `/opt/fountaintrade`).

1. `/etc/fountaintrade/deploy.env` a `ops/deploy/deploy.env.example` alapján (repository, cosign-beállítás, időzítések).
2. `/etc/fountaintrade/app.env` (`chmod 600`, root tulajdon): az alkalmazás titkai (`APP_KEY`, `APP_URL`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD`, `AWS_*`, opcionálisan `HEALTH_TOKEN`, `HTTP_PORT`). A telepítő ezt nem olvassa, csak `--env-file`-ként adja a compose-nak.
3. `mkdir -p /var/lib/fountaintrade/backups && chmod 700 /var/lib/fountaintrade`.
4. Ha a registry privát: `docker login ghcr.io` egy csak olvasási jogú tokennel (a token nem kerül a tárba).
5. Első telepítés: `ft-deploy install 2.0.0`. Utána `ft-deploy status`.
6. Frissítés: `ft-deploy deploy 2.0.1`. Kézi visszalépés: `ft-deploy rollback`.

A kilépési kód és a napló `result` sora a riasztás alapja (a 26. pont 9. intézkedése); az értesítés bekötése még nincs kész.

## 4. GHCR és cosign: mi kell a kiadási workflow-hoz (nem része ennek a tételnek)

- Tag (`v2.1.0`) után, csak zöld `CI Gate` mellett: `docker build --target prod` és `--target web` a `FT_VERSION` és a `FT_MIN_UPGRADE_FROM` build-argumentummal, push a `ghcr.io/<owner>/fountaintrade-app` és `-web` repositoryba (`permissions: packages: write`, a `GITHUB_TOKEN`-nel; külön titok nem kell).
- Kulcs nélküli cosign-aláírás (`permissions: id-token: write`, `cosign sign --yes <repo>@<digest>`), SBOM (pl. `syft` vagy `docker buildx --sbom`), és a GitHub Release a modulonkénti jegyzettel és a migrációk listájával.
- A VPS-en: `FT_COSIGN_VERIFY=1`, `FT_COSIGN_ARGS` a workflow identitásával (minta a `deploy.env.example`-ben), cosign telepítve.
- A `min-upgrade-from` értéke a kiadás döntése (kötelező közbenső verzió); a forrása egy tárbeli fájl vagy a workflow bemenete lesz.

## 5. Bizonyítás a szimulált környezetben

`ops/deploy-sim/` (külön compose-projekt: `ft-deploy-sim`; a gép fő Docker-démonján csak a dind, a registry, az S3 és a k6 konténer fut, a telepítés a dind belsejében):

- `vps`: `docker:29.9.3-dind` + bash, jq, util-linux; ide kerül a `compose.prod.yaml` és az `ops/deploy` (tarral, mint egy másolás a VPS-re), és itt fut a `ft-deploy`, mint a gazdagépen.
- `registry` (`registry:3.0.0`): a GHCR helyett; a `vps` innen húz (`FT_PULL=1`), digestre rögzít. Cosign kikapcsolva.
- `s3` (RustFS 1.0.7, rögzített IP): a „szolgáltatott S3”; a `compose.prod.yaml` itt sem tartalmaz objektumtárat.
- `k6` (`grafana/k6:1.8.3`, `k6/traffic.js`): folyamatos forgalom (`/` és `/login`, 20 kérés/s) a `vps:8080`-ra.
- Kiadások (`images/Dockerfile`, a valódi `prod` és `web` image-re építve): 2.0.1; 2.0.2 (bővítő migráció: `sim_notes` tábla); 2.0.3 (hibás Redis-beállítás, a ready elbukik); 2.0.4 (jó kiadás, a hibát az átváltás után kívülről idézzük elő: az új szín `app` konténerének leállítása); 2.0.5 (destruktív migráció: a `sim_notes.body` oszlop eldobása); 2.1.0 (`min-upgrade-from` 2.0.9).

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

## 6. Mi nincs kipróbálva

- Valódi VPS (Contabo), a gazdagép systemd-egysége, a `docker` csoport jogai, a lemezméret-ellenőrzés valódi lemezen.
- TLS és a tanúsítvány megújítása (az edge most csak HTTP-t szolgál; HSTS és `X-Forwarded-Proto: https` a TLS-sel jön), DNS.
- GHCR-ből húzás privát tokennel, cosign-ellenőrzés valódi aláírással (csak a bats-teszt ellenőrzi, hogy a hívás megtörténik és a hibája megtagad).
- A mentés és a visszaállítás a 0.13-ban elkészült (`docs/backup.md`): az alapértelmezett horog most `ops/backup/ft-backup full` (adatbázis és objektumtár, titkosítva, külső helyre); a 0.12 e2e-je továbbra is a régi `hooks/backup-mariadb.sh`-t használja.
- Hosszú kérések és WebSocket a reload alatt; a worker és az ütemező viselkedése valódi sorfeladatokkal az átváltás körül.
- Az admin felület gombja (aláírt kérés a sorba) és az értesítés sikertelen telepítésnél.

## 7. Nyitott kérdés: a wpcaregrid-tanulság (a 26. pont 10. tétele)

A terv szerint nem ismert, mi okozta a wpcaregrid-projekt hetekig tartó leállását. A 0.12 a következőket kezeli: nincs újratelepítés (az install egyszer fut, meglévő volume fölött megtagad), mentés minden frissítés előtt, kék-zöld átváltás automatikus visszalépéssel, napló minden lépésről. Ami nyitott, és a tulajdonos leírásától függ: volt-e szerepe a DNS-nek, a tanúsítványnak, a jogosultságoknak (fájl, Docker, adatbázis), a mentés hiányának vagy a visszaállítás ki nem próbált útjának, illetve kézi lépéseknek a telepítésben. Ezek közül a TLS, a DNS és a visszaállítási próba még nincs lefedve; a leírás alapján kerülnek a 0.13 és a 10. pont feladatai közé.
