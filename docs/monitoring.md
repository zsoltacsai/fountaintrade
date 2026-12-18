# Monitorozás és riasztás

A terv 7. szakasza („monitorozás”) és a 26. pont (production-first) VPS-független része. A rendszer három rétegből áll, külső SaaS (Sentry, Grafana Cloud) nélkül, mert a hoszt kiválasztása és az adatkezelési döntés még nyitott:

1. **Az alkalmazás állapot-végpontjai** (`/health/live`, `/health/ready`, `/health/metrics`), a `RestrictToInternalNetwork` mögött.
2. **A gazdagépi figyelő**: `ops/monitor/ft-monitor` (systemd időzítő, percenként), amely a végpontokat, a lemezt, a mentéseket, a frissítő ügynököt, a telepítés állapotát és a tanúsítványt ellenőrzi, és csak állapotváltozáskor riaszt.
3. **A nyilvános állapotoldal** (`/status`, `/status.json`), amelyet az edge nginx a figyelő által írt statikus fájlból szolgál ki.

## 1. Végpontok

| Végpont | Cél | Hozzáférés |
|---|---|---|
| `GET /health/live` | a folyamat él (a konténer-healthcheck ezt hívja) | belső hálózat vagy `X-Health-Token` |
| `GET /health/ready` | adatbázis, Redis, tároló elérhető; a telepítő és a figyelő ezt hívja | ugyanaz |
| `GET /health/metrics` | sorok mélysége, sikertelen jobok, az ütemező szívverése, kivételszámláló, verzió | ugyanaz |
| `GET /health/metrics?format=prometheus` | ugyanez Prometheus szöveges formában (`ft_queue_pending{queue="…"}` stb.) | ugyanaz |

Az edge nginx a `/health/` útvonalat csak `127.0.0.1`-ről engedi át, kívülről nem érhető el. A figyelő a `docker exec <edge-konténer> wget …` hívással éri el (a konténer neve: `<FT_COMPOSE_PROJECT>-edge-1`, felülírható: `FT_MONITOR_EDGE_CONTAINER`). Ha a végpont tokent kér (`HEALTH_TOKEN`), a token fájlja: `FT_MONITOR_HEALTH_TOKEN_FILE` (a fájl nem kerül a tárba, jogosultsága 0600). A token nem kerül parancssorba: a figyelő környezeti változóként adja át a `docker exec -e`-vel, a konténerben a `nc` a kérés fejlécét a szabványos bemenetről kapja.

A `/health/metrics` JSON-ja:

```json
{
  "version": "2.0.0",
  "queues": {"critical": {"pending": 0, "delayed": 0, "reserved": 0}, "…": {}},
  "failed_jobs": 0,
  "scheduler_heartbeat_age_seconds": 20,
  "exceptions": {"window_minutes": 5, "count": 0}
}
```

- A sorok listája: `MONITORING_QUEUES` (az alapérték a `config/monitoring.php`-ban van: `critical,default,invoicing,channels,feeds,ai,mail`).
- Az ütemező szívverését az `ft:monitor:heartbeat` parancs írja percenként a gyorsítótárba; a mért érték a legutóbbi írás kora. `null`: még nem futott.
- A kivételszámláló az `bootstrap/app.php` jelentési horgában számol (percenkénti vödrök a gyorsítótárban, `MONITORING_EXCEPTION_WINDOW` perces ablak); a kivétel szövege nem kerül a válaszba.
- Egy sor, amelynek mélysége nem olvasható (pl. Redis kiesett), `null` értékeket ad, a végpont nem hibázik.

## 2. A figyelő (`ft-monitor`)

Telepítés (a VPS-en): az `ft-bootstrap install` ([`operations/install.md`](operations/install.md) 4. pont) a `ops/monitor/systemd/ft-monitor.{service,timer}` fájlokat a `/etc/systemd/system/` alá teszi, a `ops/monitor/monitor.env.example` fájlt `/etc/fountaintrade/monitor.env` néven másolja (meglévőt nem ír felül), a logrotate-szabályt a `/etc/logrotate.d/fountaintrade` alá teszi, és engedélyezi a `ft-monitor.timer`-t. Kézzel ugyanez: a fájlok másolása, `systemctl daemon-reload`, `systemctl enable --now ft-monitor.timer`.

Parancsok: `ft-monitor run` (ellenőrzés, állapotfájlok, riasztás), `ft-monitor check` (csak kiírás), `ft-monitor status` (az utolsó eredmény). Kilépési kód: 0 minden rendben, 1 figyelmeztetés vagy kritikus, 2 hibás használat.

### Riasztási szabályok

| Ellenőrzés | Figyelmeztetés (`warn`) | Kritikus (`crit`) | Alapértelmezett küszöb (felülírható a `monitor.env`-ben) |
|---|---|---|---|
| `application` | – | `/health/ready` nem 200 | – |
| `scheduler` | a szívverés ≥ 180 s régi | ≥ 600 s régi vagy nincs szívverés | `FT_MONITOR_HEARTBEAT_WARN/CRIT` |
| `queues` | egy sor mélysége > 1000; a `critical` és `invoicing` soré > 50 | – | `FT_MONITOR_QUEUE_PENDING_WARN`, `FT_MONITOR_CRITICAL_QUEUES`, `FT_MONITOR_CRITICAL_PENDING_WARN` |
| `invoicing` | egy bizonylatnak a riasztási határnál (alapból 900 s) régebben nincs PDF-je; van felfüggesztett (`halted`) adatszolgáltatási sor; a NAV-megszakító nyitva van (csak ha a `/health/metrics` tartalmaz `invoicing` kulcsot) | – | a határ a `invoicing-own.pdf.pending_alert_minutes` beállításból jön |
| `failed_jobs` | > 50 sikertelen job | – | `FT_MONITOR_FAILED_JOBS_WARN` |
| `exceptions` | > 25 kivétel az ablakban | – | `FT_MONITOR_EXCEPTIONS_WARN` |
| `disk` | ≥ 80 % foglalt | ≥ 90 % foglalt vagy < 2048 MB szabad | `FT_MONITOR_DISK_*` |
| `backup` | – | a legutóbbi sikeres teljes mentés > 26 órás vagy nincs | `FT_MONITOR_BACKUP_MAX_HOURS` |
| `binlog` | – | a legutóbbi sikeres binlog-feltöltés > 15 perces vagy nincs (az RPO ≤ 5 perc célhoz) | `FT_MONITOR_BINLOG_MAX_MINUTES` |
| `drill` | nincs rögzített próba; a legutóbbi sikeres próba az `FT_MONITOR_DRILL_MAX_DAYS` egész napnál régebbi; a sikeres próba időbélyege nem olvasható vagy jövőbeli; a `backup.log` utolsó próbasora nem érvényes JSON | a legutóbbi próba állapota **bármi, ami nem `success`** (`failed`, `refused`, hiányzó állapot), az időbélyegtől függetlenül; a korábbi sikeres próba ezt nem fedi | `FT_MONITOR_DRILL_MAX_DAYS` (alapból 35) |
| `agent` | a frissítő ügynök szívverése > 120 s régi vagy nincs | – | `FT_MONITOR_AGENT_MAX_SECONDS` |
| `deploy` | az utolsó telepítés `refused` | az utolsó telepítés nem `success` | – |
| `maintenance` | – | a karbantartási mód > 30 perce be van kapcsolva | `FT_MONITOR_MAINTENANCE_MAX_MINUTES` |
| `certificate` | a tanúsítvány 14 napon belül lejár, vagy a fájl nem olvasható | 5 napon belül lejár vagy lejárt | `FT_MONITOR_CERT_FILE`, `FT_MONITOR_CERT_WARN_DAYS/CRIT_DAYS` |

A mentés-ellenőrzés a `backup.log` (`FT_BACKUP_LOG`) `"step":"result","status":"success"` sorait olvassa a `full` és `binlog` parancsra, ezért a `ft-backup` naplóformátumához kötött. A `drill` ellenőrzés a `drill` parancs **legutóbbi** `result` sorát nézi (bármilyen állapotút), és **előbb az állapotot, utána a kort** vizsgálja: ami nem `success`, az kritikus, olvashatatlan vagy jövőbeli időbélyeggel is (az üzenet jelzi), amíg egy újabb sikeres próba nem követi. Sikeres próbánál a kor egész napokra lefelé kerekítve számít: a figyelmeztetés akkor jön, ha az érték nagyobb a küszöbnél (a 35 alapérték mellett a 36. teljes naptól); olvashatatlan vagy jövőbeli időbélyeg figyelmeztetés. A `backup.log` utolsó `drill` `result` sora, ha nem érvényes JSON, külön üzenettel figyelmeztet (nem „nincs próba”). Ha a próbát a `restore.lock` zárolása miatt nem lehetett elindítani (4-es kilépési kód: a `backup.log`-ban `step: lock`, `status: refused`, `result` sor nélkül), az **nem próba**: az ellenőrzés az előző `result` sor alapján ítél, és az üzenet jelzi a blokkolt kísérletet; egy hibás próbát a blokkolt kísérlet nem fed el, egy jót nem ront el. A próba hiánya az első éles próba előtt figyelmeztetés (a `FT_MONITOR_BACKUP_CHECK=0` ezt is kikapcsolja). A `drill` nem része a nyilvános állapotoldalnak.

A sorok küszöbei a sor-topológiából jönnek (`docs/scaling.md`, a sor-topológia és a worker-felosztás PR-jával, #122, érkezik); a küszöbök a terheléses teszt (`docs/load-test.md`) valódi gépen mért értékei után finomítandók.

### Riasztás küldése

- Csak **állapotváltozáskor** megy riasztás (`ok → warn/crit`, `warn ↔ crit`, visszaállás `ok`-ra), tartós hibánál `FT_ALERT_REPEAT_MINUTES` (alapból 360) percenként ismétlés. Az `unknown` eredmény (pl. a metrika-végpont nem válaszol) nem riaszt és megőrzi az előző állapotot; a `/health/ready` hibája önmagában `crit`.
- A riasztást az `FT_ALERT_COMMAND` küldi; környezeti változók: `FT_ALERT_CHECK`, `FT_ALERT_STATUS`, `FT_ALERT_PREVIOUS`, `FT_ALERT_MESSAGE`, `FT_ALERT_HOST`. Ha a parancs hibázik, az állapotváltozás a következő futáskor újra próbálkozik. Üres parancs esetén csak a `monitor.log` kap sort.
- Mellékelt küldő: `ops/monitor/ft-alert-webhook` (JSON POST a `FT_ALERT_WEBHOOK_URL_FILE` fájlban lévő URL-re; Slack- és Mattermost-kompatibilis `text` mezővel; az URL nem kerül a parancssorba). E-mailhez: `FT_ALERT_COMMAND='mail -s "[FountainTrade] $FT_ALERT_CHECK $FT_ALERT_STATUS" ops@example.test <<<"$FT_ALERT_MESSAGE"'` (a címzett a VPS-konfigurációban).
- **Szívverés (dead man's switch):** ha az `FT_MONITOR_PING_URL_FILE` egy `0600` fájlra mutat, amely egyetlen http(s) URL-t tartalmaz (pl. egy külső szívverés-figyelő szolgáltatás ping-címe), a `ft-monitor run` minden futás végén `GET` kérést küld oda, a címet nem a parancssorba téve. `crit` összesített állapotnál az `FT_MONITOR_PING_FAIL_SUFFIX` (alapból üres; pl. `/fail`; csak betű, szám, `/`, `_` és `-` lehet, különben a ping elmarad és a `monitor.log`-ba kerül) kerül az URL végére. Ha a fájl csoport- vagy másoknak olvasható, a figyelő a hibakimenetre (journal) figyelmeztet, de pingel. Mindkét változó a `monitor.env`-ből és a környezetből is jöhet (a környezet erősebb). Ezt a gazdagép **kívülről** figyeli: ha a gép, a Docker, a systemd-időzítő vagy a figyelő áll, a pingek elmaradnak, és a külső szolgáltatás riaszt; ezt a belső figyelő nem tudja jelezni. A sikertelen ping a `monitor.log`-ba kerül (`check: heartbeat`, `delivered: failed`), a kilépési kódot nem változtatja. **Nincs kipróbálva** valódi szolgáltatással.
- A telepítő saját értesítése (`FT_NOTIFY_COMMAND`, `docs/deploy.md`) külön csatorna: a telepítések eredményét jelzi.

### Kimenetek

- `FT_STATE_DIR/status/monitor.json`: a teljes eredmény (a rendszergazdai felület innen olvas).
- `FT_STATE_DIR/monitor.state`: az előző állapot és az utolsó riasztás ideje (a változás-észleléshez).
- `FT_STATE_DIR/monitor.log`: egy JSON-sor riasztásonként (`delivered`: `yes`, `failed` vagy `skipped`).

## 3. Nyilvános állapotoldal

A figyelő minden futáson átírja az `FT_STATE_DIR/edge/status/` alatti `index.html` és `status.json` fájlt; az edge nginx `/status` és `/status.json` néven szolgálja ki (karbantartási módban is, `Cache-Control: no-store`).

- Állapotok: `operational`, `degraded`, `outage`, `maintenance`. Két komponens látszik: alkalmazás (`/health/ready`) és háttérfeldolgozás (ütemező, sorok, sikertelen jobok).
- **Belső részlet nem látszik**: a nyilvános fájlok nem tartalmaznak ellenőrzés-neveket, számokat vagy hibaszöveget (a teszt ezt ellenőrzi).
- Ha a figyelő nem fut, az oldal utoljára írt állapota marad látható; a `status.json` `updated_at` mezője mutatja a frissességét.

## 4. Naplók

- Minden konténer `json-file` naplót ír, `FT_LOG_MAX_SIZE` (20m) és `FT_LOG_MAX_FILE` (5) korláttal (`compose.prod.yaml`, `x-logging`); a gazdagépi lemez így nem telik meg a konténernaplóktól.
- Az edge nginx JSON-hozzáférési naplót ír a szabványos kimenetre (`ts, status, uri, color, version, upstream, request_time`); a `docker logs <edge>` a lekérdezés helye.
- A gazdagépi naplók (`deploy.log`, `backup.log`, `monitor.log`): `ops/monitor/logrotate/fountaintrade`, hetente, 26 hétig, 50 MB-nál korábban (`copytruncate`).
- Titok, jelszó és token nem kerül naplóba; a kivételjelentés a `SensitiveInput` szűrőt használja.

## 5. Elhárítási teendők (runbook)

| Riasztás | Első lépések |
|---|---|
| `application crit` | `docker compose ps`, `docker logs <web-szín>`; ha a legutóbbi telepítés után kezdődött: `ft-deploy rollback` (az admin felületen is); adatbázis/Redis: `docker compose ps mariadb redis`. |
| `scheduler crit/warn` | az `scheduler-<szín>` konténer fut-e (`docker compose ps`), `docker logs`; újraindítás: `docker compose restart scheduler-<szín>`. |
| `queues warn` | melyik sor: a `worker-<szín>` konténer naplója; a worker-bővítés (`QUEUE_WORKERS`, leírása a `docs/scaling.md`-ben a #122-vel); tartós torlódás: a bérlőnkénti korlát (`QUEUE_FAIRNESS_*`) és a hibás job vizsgálata. |
| `failed_jobs warn` | `php artisan queue:failed`; okot megszüntetni, majd `queue:retry`; a sikertelen jobok a bérlői adatot nem sértik. |
| `exceptions warn` | `docker logs <app-szín>`, a kivétel-kontextus a naplóban; frissítés után: visszalépés mérlegelése. |
| `disk warn/crit` | `docker system df`; a régi image-ek törlése (`docker image prune`), a mentések lejárata (`FT_BACKUP_KEEP_*`), a naplók mérete; a binlog-megőrzés (`DB_BINLOG_EXPIRE_SECONDS`). |
| `backup/binlog crit` | `ft-backup full` / `binlog` kézzel; a `backup.log` utolsó sorai; külső tároló elérhetősége (`docs/backup.md`). Binlog-kimaradás az RPO-t sérti: ne telepíts, amíg nincs friss feltöltés. |
| `drill warn/crit` | `warn`: a havi próba elmaradt vagy még nem futott: `systemctl status ft-backup-drill.timer`, `ft-backup drill` kézzel; `crit`: az utolsó próba elbukott: a `backup.log` utolsó sorai és a `FT_BACKUP_DRILL_DIR` jelentése; a mentés visszaállíthatósága addig nem igazolt, a [`operations/backup-restore-runbook.md`](operations/backup-restore-runbook.md) D. pontja szerint. Ne telepíts, amíg nincs sikeres próba. |
| `invoicing warn` | a saját számlázó teendői: [`operations/own-invoicer-runbook.md`](operations/own-invoicer-runbook.md); az admin „Saját számlázó” nézet (`/admin/invoicing`) megmutatja a bérlőket és a NAV-állapotot. |
| `agent warn` | `ft-bootstrap status` (az `update agent:` sor), `systemctl status ft-deploy-agent`, `journalctl -u ft-deploy-agent`. Ha az egység telepítve van, de nem fut (`ft-bootstrap install --no-enable` után), a bekapcsolás a `docs/deploy.md` „A frissítő ügynök bekapcsolása” szerint; semmi nem indítja el magától. |
| `deploy crit` | `ft-deploy status`, a `deploy.log` utolsó sorai; az automatikus visszalépés eredménye (`docs/deploy.md` 7. pont). |
| `maintenance crit` | a karbantartási mód be maradt: `ft-deploy maintenance off`. |
| `certificate warn/crit` | `ft-tls status`, `ft-tls renew`, `systemctl status ft-tls-renew.timer` ([`operations/tls.md`](operations/tls.md)). |

## 6. Az admin felület nézetei (R6)

- **Rendszerállapot** (`/admin/system`): a `/health/metrics` mérőszámai (soronkénti várakozó, késleltetett és futó feladat, sikertelen feladatok, ütemező-szívverés kora, kivételszám az ablakban, verzió) és a gazdagép-figyelő állapota (`monitor.json`: összesített eredmény, minden ellenőrzés, elavulás-jelzés, ha a frissítés `3 × interval_seconds`-nál régebbi); külön „Mentések” kártya a `backup`, `binlog` és `drill` ellenőrzésből.
- **Modulok** (`/admin/modules`): a `ModuleManager` leírói (név, verzió, függőségek, csomagok, funkciójelzők, jogosultságok száma). Csak olvasható.
- A `monitor.json`-t az alkalmazás csak olvassa, ugyanabból a (csak olvasható) állapotmappából, amelyet a frissítések oldal is használ (`MONITORING_STATUS_DIR`, ennek hiányában `UPDATES_STATUS_DIR`); ha a fájl nincs vagy hibás, az oldal „a figyelő még nem tett közzé állapotot” üzenetet mutat, hiba nélkül. Titok és belső útvonal nem kerül a nézetbe (a figyelő üzenetei eleve titokmentesek).

## 7. Kipróbálva és nincs kipróbálva

**Kipróbálva (helyben):**

- A `/health/metrics` végpont és a Prometheus-forma, a szívverés, a kivételszámláló, a hozzáférési korlát: PHPUnit (`tests/Feature/Monitoring`).
- A figyelő minden ellenőrzése, a küszöbök, a riasztási és helyreállási logika, az ismétlés, a hibás riasztóparancs, a nyilvános oldal tartalma és a belső részletek hiánya: bats (`ops/monitor/tests`, 65 teszt; `docker`, `df` csonkokkal), shellcheck.
- A tokenes lekérdezés `printf | nc` kérése a valódi busybox `nc`-vel és nginx-szel (`nginx:1.30.8-alpine`, `/_edge/health` ellen: 200).
- Az edge nginx konfigurációja a `/status` és `/status.json` útvonalakkal: `nginx -t` és valódi kérés a rögzített `nginx:1.30.8-alpine` image-en.
- A `compose.prod.yaml` naplókorlátja minden szolgáltatáson (`docker compose config`).

**Nincs kipróbálva (VPS vagy külső szolgáltatás kell):**

- A figyelő valódi `docker exec` hívása a futó edge-konténeren és a valódi `/health/metrics` válasza éles stackben.
- A systemd időzítő és a logrotate a gazdagépen.
- Az `ft-alert-webhook` egy valódi webhook-végponttal és az e-mailes riasztás.
- A szívverés-ping (`FT_MONITOR_PING_URL_FILE`) egy valódi külső szolgáltatással és a „elmaradt ping” riasztás.
- A tanúsítvány-ellenőrzés valódi (Let's Encrypt vagy más) tanúsítványfájllal; a lemezküszöbök valódi lemezen.
- A küszöbök finomhangolása terhelés alatt (a 500 bérlős terheléses teszt után).

## 8. A saját számlázó mérőszámai és naplói (OI19)

A `/health/metrics` JSON-ja és Prometheus-formája az `invoicing` kulcs alatt (`ft_invoicing_*`) a saját számlázó állapotát is adja; az értékeket az `InvoicingOperations` állítja össze a modulok `Contracts` felületein át (`OwnOperations`, `AuthorityHealth`, `DeliveryHealth`), egy percig gyorsítótárazva. Ha az összeállítás hibázik, a kulcs hiányzik, a végpont többi része változatlan marad, és az `ft-monitor` `invoicing` ellenőrzése kimarad. A mérőszámok **bérlőazonosítót és személyes adatot nem tartalmaznak**; a bérlőnkénti bontás csak a platform-admin „Saját számlázó” nézetén (`/admin/invoicing`) látszik.

| Mérőszám (JSON) | Prometheus | Jelentés |
|---|---|---|
| `invoicing.tax_reports.{pending,rejected,halted,blocked_tenants}` | `ft_invoicing_tax_reports{state}`, `ft_invoicing_blocked_tenants` | az adatszolgáltatási sorok állapot szerint; `pending`: függő, beküldés alatt, eredményre váró, újrapróbálandó és bizonytalan |
| `invoicing.tax_reports.oldest_pending_age_seconds` | `ft_invoicing_oldest_pending_age_seconds` | a legrégebbi függő sor kora |
| `invoicing.pdf.{pending,oldest_pending_age_seconds,alert_after_seconds}` | `ft_invoicing_pending_pdfs`, `ft_invoicing_pdf_oldest_pending_age_seconds` | PDF nélküli bizonylatok |
| `invoicing.issue_to_accepted_seconds`, `invoicing.pdf.completion_seconds` | `ft_invoicing_duration_seconds{measure,quantile}` | medián és 95. percentilis az elmúlt 24 órában (legfeljebb 5000 minta) |
| `invoicing.nav.breaker_open`, `invoicing.nav.operations[]` | `ft_invoicing_nav_breaker_open`, `ft_invoicing_nav_calls{operation,outcome}` | a megszakító és a NAV-hívások sikere műveletenként (óránkénti vödrök a gyorsítótárban, 24 óra) |
| `invoicing.delivery.*` | `ft_invoicing_deliveries{outcome}` | átadott, kézbesített, visszapattant és panaszolt levelek; a visszapattanási arány = (visszapattant + panasz) / átadott |

**Naplóesemények** (JSON-sorok, a `docker logs <app-szín>` helyen): `invoicing_hu.nav.request_failed`, `invoicing_hu.nav.outage_started`, `invoicing_hu.nav.outage_ended`, `invoicing-own.tax_report.halted`, `invoicing-own.tax_report.paused`, `invoicing-own.tax_report.released`, `invoicing-own.issue.sequence_guard`, `invoicing-own.issuance.blocked`, `invoicing-own.issuance.unblocked`, `invoicing-own.pdf.pending_stale`, `invoicing.delivery.bounced`. A mezők csak azonosítók, kódok és számlálók; a `tests/Unit/Logging/InvoicingLogEventsTest.php` próbája őrzi, hogy az események megvannak, és a kontextus-kulcsok az engedélyezett listában maradnak. (A tervben a pont-alakú, aláhúzásos `invoicing_own.*` nevek szerepeltek; a kód az addig is használt `invoicing-own.*` előtagot viszi tovább.)

A teendők: [`operations/own-invoicer-runbook.md`](operations/own-invoicer-runbook.md).

**Kipróbálva (helyben):** a mérőszámok összeállítása, a bérlői szétválasztás, a hibatűrés és a gyorsítótár (`tests/Feature/Monitoring/MetricsEndpointTest.php`, `modules/*/tests`), az admin nézet és hozzáférés (`tests/Feature/Admin/AdminInvoicingTest.php`), a naplóesemények jelenléte; az `ft-monitor` `invoicing` ellenőrzése (bats, 4 teszt).

**Nincs kipróbálva:** valódi NAV-kimaradás vagy -hiba a mérőszámokban, valódi Resend-visszapattanás, a mérőszámok gyűjtése valódi Prometheusszal, az `ft-monitor` új ellenőrzése a VPS-en.
