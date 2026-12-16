# A CI gyorsítása: mérés, felépítés, beállítások

Állapot: 2026-12-14. Ez a dokumentum a CI (`.github/workflows/ci.yml`) gyorsításának alapját, a változtatásokat, a beállítható értékeket és a futtatók (gépoldali) javaslatait tartalmazza. A futtatók leírása: [`../ci-runner.md`](../ci-runner.md), az átkapcsolás GitHub-hosted módra: [`../ci-runners.md`](../ci-runners.md).

## 1. Kiindulás (mért)

A 2026-12-14-i 13 utolsó futás (`gh api repos/zsoltacsai/fountaintrade/actions/runs/<id>/jobs`): PR- és `main`-futások vegyesen, köztük két docs-only PR és a hozzájuk tartozó `main`-futás. Két futtató van (`b16-docker-1`, `vendolum-docker-1`), mindkettő egyszerre **egy** jobot futtat.

| Mutató | Medián | Legkisebb | Legnagyobb |
|---|---|---|---|
| Egy futás ideje (az első job létrejöttétől a `CI Gate` végéig) | 19,8 perc | 12,3 | 32,5 |
| Egy job leghosszabb sorban állása egy futáson belül | 11,8 perc | 3,1 | 27,9 |
| Összes jobidő futásonként | 32,9 perc | 19,5 | 39,1 |

| Job | `vendolum-docker-1` (medián) | `b16-docker-1` (medián) | Megjegyzés |
|---|---|---|---|
| `tests` | 7,8 perc | 13,3 perc | ebből ~0,3 perc előkészítés, a többi egyetlen PHPUnit-folyamat (4860 teszt, 424 fájl, egy mag) |
| `compat` | 7,7 perc | 12,3 perc (7–20) | az előző kiadás teljes tesztkészlete az új sémán; contract-migrációnál kétszer; migrációváltozás nélkül 0,5–0,9 perc |
| `deploy` | 7,6 perc | 10,5 perc | 0,2 perc shellcheck, a többi bats (sorosan) |
| `lint` | 1,9 perc | 2,6 perc | |
| `static` | 0,8 perc | 2,1 perc | |
| `frontend` | 1,1 perc | 2,5 perc | |

Következtetések, amelyekre a változtatások épülnek:

- A futásidő nem a jobok számából, hanem **három hosszú, egymagos jobból** (`tests`, `compat`, `deploy`) áll; a gépeken a többi mag üresen áll.
- Egy `main`-futás (a PR beolvadása után) ugyanazt a fát futtatja újra, amelyet a PR utolsó futása már zölden lefuttatott, és a következő PR-ok elé áll a sorba.
- A docs-only PR-ok és a hozzájuk tartozó `main`-futások is a teljes készletet futtatták (12–20 perc), mert a `compat` is az előző kiadáshoz mér, nem a PR-hoz.

## 2. Mi változott

| Téma | Régi | Új |
|---|---|---|
| Döntés a futtatandó jobokról | nincs | **`plan` job** (`scripts/ci-plan.sh`): docs-only felismerés, `main`-futás újrafelhasználása, compat-döntés; kimenete a `heavy`, `reuse`, `compat`, `compat_base` |
| `tests` | egy PHPUnit-folyamat | **N párhuzamos shard egy jobon belül** (`scripts/ci-shards.sh`; N a tesztszámból számolódik, lásd 2.1.1) |
| `compat` | egy folyamat, a futtatóban döntött a kihagyásról | a döntés a `plan`-ben; N párhuzamos shard az előző kiadás tesztkészletén |
| `deploy` | sorosan minden bats-könyvtár | párhuzamos csoportok, alapból 2 (a shellcheck az utolsóban; a könyvtárak a mért bats-idők szerint osztva) |
| `CI Gate` | mind a hat `success` | minden job **pontosan azt az eredményt** adja, amit a `plan` várt (`success`, illetve kihagyásnál `skipped`); `scripts/ci-gate.sh` |
| Függőség-gyorsítótár | nincs | `ft-ci-cache` Docker-kötet (composer és npm), `compose.ci.yaml` |
| Concurrency | PR-onként megszakítja a régit, `main`-en nem | változatlan (lásd 6. pont) |

### 2.1 Shardolás

- A shard a tesztfájl **útvonalának crc32-értéke modulo N** (`docker/ci/phpunit-shard.php`): a fájl shardja nem függ a többitől, így új fájl nem mozgat más fájlt, és a felosztás nem függ a futási sorrendtől. A mérés szerinti kiegyenlítettség (az egyik futás tesztfájl-idői alapján, N=4): 103 / 105 / 124 / 98 másodperc.
- A shard a PHPUnit-konfigurációból (`phpunit.xml`: `<directory>`, `<file>`, `<exclude>`) számolja a fájllistát, és egy `phpunit.shard.xml`-t ír ugyanabból a konfigurációból, de csak a saját `<file>` listájával; a `source`, a bootstrap és a `php` beállítások megmaradnak. A `compat` az előző kiadás **saját** `phpunit.xml`-jére alkalmazza ugyanezt.
- **Elkülönítés:** minden shard saját munkamappa-másolatot (`.ci-shards/sN`, `.git` nélkül), saját Compose projektet (`<projekt>-sN`), saját MariaDB-t, RustFS-t, Redist, `vendor` és `node_modules` kötetet kap; semmi nincs megosztva a shardok között, a két futtató pedig külön dind-démon, így nem ütközhetnek. A kimenet shardonként külön naplócsoportban jelenik meg, a sikertelen shard hibaannotációt kap.
- **Lefedettség:** a `lint` job minden futáson ellenőrzi (`php docker/ci/phpunit-shard.php --verify=N`), hogy a shardok párosával diszjunktak, együtt minden tesztfájlt lefednek, és egyik sem üres; ugyanezt egységteszt is ellenőrzi (`tests/Unit/Ci/PhpunitShardTest.php`). Üres shard hiba.
- A `phpunit --do-not-cache-result` miatt a shardok nem írnak közös eredmény-gyorsítótárat.

#### 2.1.1 A shardok száma a tesztszámmal nő (2026-12-16-tól)

A shardok számát a `plan` job számolja (`scripts/ci-plan.sh`, kimenete: `shards`), és a `lint`, `tests`, `compat` ezt használja (`FT_CI_SHARDS`):

`shards = ceil(tesztek száma / CI_TESTS_PER_SHARD)`, legalább 2, legfeljebb `CI_SHARDS_MAX`.

- A tesztek számát `grep` adja (`public function test…` és `#[Test]` a `tests/`, `modules/*/tests/`, `loadtest/tests/` `*Test.php` fájljaiban), PHP nélkül; a szám a tényleges futásnál kb. 15–20%-kal nagyobb (a nem teszt `test…` nevű segédmetódusok és a data providerek miatt), ezért az alap 800 a gyakorlatban ~600–700 tesztet jelent shardonként.
- Alapértékekkel (2026-12-16: ~3560 számolt teszt) **5 shard**; a suite 800-asával növekedve újabb shardot kap, 6-nál megáll (`CI_SHARDS_MAX`).
- A `CI_SHARDS` (pozitív egész) rögzíti a számot, a számolást kihagyva.
- A `lint` shard-lefedettségi ellenőrzése (`--verify`) ugyanazt a számot kapja, így az új shardszám is ellenőrzött.
- A GitHub-hosted 2 vCPU/7 GB VM-en 5–6 shard memóriában szűk (shardonként MariaDB + RustFS + Redis + PHP); ott `CI_SHARDS_MAX=3` vagy `CI_SHARDS=2` állítandó (lásd 2.5, 3).

### 2.2 `plan` és a docs-only kihagyás

**Docs-only az a változás, amelyben minden módosított útvonal** (a törölt és az átnevezett is, `git diff --name-only --no-renames`):

- `docs/**`, **kivéve** a tesztek által olvasott dokumentumokat: `docs/permissions.md` (jogosultsági mátrix tesztek), `docs/project-skills.md`, `docs/internal/**` (privát API útmutató tesztjei);
- a gyökér `AGENTS.md`, `CLAUDE.md`, `README.md`, `CHANGELOG.md`, a `.github/pull_request_template.md`;
- `modules/<Modul>/AGENTS.md`, `modules/<Modul>/CHANGELOG.md`, `modules/<Modul>/changelog.d/*.md`.

Minden más **kód**: `*.md` a `resources/legal/**` alatt (a termék tartalma), a `.ai/skills/**` (a tesztek olvassák), a workflow, a `composer.*`, `package*.json`, a konfiguráció, a migráció, a szkriptek. Ha a változtatott útvonalak nem állapíthatók meg (nincs diff, ismeretlen esemény), a teljes futás megy.

- **Mi fut docs-only változásnál:** `plan`, `lint` (Pint, composer audit, fordításkulcsok, **AGENTS.md mérete** (< 32 KiB), **átadási napló és fagyasztott archívumok**, shard-lefedettség), `CI Gate`. Kimarad: `static`, `tests`, `frontend`, `deploy`, `compat`.
- **Védelem a hamis kihagyás ellen:** a `tests/Unit/Ci/PhpunitShardTest::test_every_documentation_file_a_test_reads_is_excluded_from_the_documentation_only_skip` végigolvassa a tesztek forrását, és hibázik, ha egy teszt olyan `docs/...` útvonalat (vagy gyökér `*.md`-t) olvas, amelyet a szabály docs-only-nak tekintene. Új, tesztek által olvasott dokumentumot a `scripts/ci-plan.sh` `test_read_patterns` listájába kell felvenni.
- Az AI-hivatkozás ellenőrzése nincs automatizálva a CI-ben (a DoD P11 `Review`/`Kézi` pontja); ez a változtatás ezt nem módosítja.

### 2.3 A `main`-futás újrafelhasználása

A `main`-re érkező `push` (nem tag) esetén a `plan` megkeresi a beolvadt PR-t (`GET /commits/<sha>/pulls`), és megnézi:

1. a PR **head** commitjának fája megegyezik a `main` új commitjának fájával (tehát pontosan azt a tartalmat futtatta a PR, amely most a `main`-en van; a szigorú „up to date” védelem miatt ez az átlagos eset), és
2. a head commiton van **sikeres `CI Gate`** check-run a `github-actions` alkalmazástól.

Ha mindkettő igaz, `reuse=true`: a `plan` és a `CI Gate` fut, a többi job kimarad (a `main` futása ~1 perc a ~20 helyett). **Bármilyen hiba, eltérés vagy API-hiba esetén a teljes futás megy** (a keresés hibája nem hiba). Tag-push (`v*`) mindig teljes futás, a compat kikényszerítve. A `plan` job csak olvasási jogot kap a `pull-requests` és a `checks` hatókörre; a `contents: read` marad az alap.

### 2.4 Gyorsítótár

| Réteg | Állapot |
|---|---|
| Docker-rétegek | self-hosted: a dind-démon rétegtára megmarad a jobok között (az „Build image” lépés mért ideje 2–10 s); GitHub-hosted: `type=gha` (`docs/ci-runners.md`). Új munka nem kellett. |
| composer, npm | **új:** `ft-ci-cache` (külső, névvel rögzített Docker-kötet; a `ci-image` action `docker volume create`-tel hozza létre), a `compose.ci.yaml` a `ci` szolgáltatásba köti (`COMPOSER_CACHE_DIR`, `npm_config_cache`). A projekt-kötetek (`vendor`, `node_modules`) továbbra is jobonként újak; a gyorsítótár a letöltést spórolja. Helyben (`docker compose run --rm ci`) nincs hatása, mert a `compose.ci.yaml`-t csak a workflow adja hozzá (`COMPOSE_FILE`). |

A gyorsítótár takarítása a dind-ben: `docker volume rm ft-ci-cache` (a következő job újra létrehozza); a `scripts/ci-down.sh` nem nyúl hozzá.

## 2.5 GitHub-hosted futtató (`CI_RUNS_ON=["ubuntu-latest"]`, 2026-12-15-től)

A saját futtatók felfüggesztése óta a szűk keresztmetszet a **perc-keret** (privát tár, jobonként felfelé kerekített számlázás), nem a sor. Ezért:

- a shardok száma hosted módban `CI_SHARDS_MAX=3` (vagy `CI_SHARDS=2`) javasolt (a 2 vCPU/7 GB-os VM-en több shard memóriát és kerekítést kockáztat, percet alig spórol); az alap 2.1.1 szerinti automatikus szám a self-hosted futtatóra van hangolva; a shardok egy jobon belül futnak, így nem nő a számlázott jobok száma (a mátrixnál minden shard külön jobként kerekítődne);
- a docs-only PR ~4 percet fogyaszt (`plan` 1, `lint` 2, gate 1) a teljes futás ~26 perce helyett, a `main`-futás újrafelhasználással ~2 percet;
- a `concurrency` megszakítja a felülírt PR-futást;
- a Docker-réteg-gyorsítótár `type=gha`; az `ft-ci-cache` kötet hosted módban futásonként új (nem gyorsít, nem is árt), `actions/cache` nem éri meg (a composer letöltése ~10 s);
- a mért kiindulás hosted módon (régi szerkezet, `49470667524`): 26 számlázott perc, ebből tests 5, compat 7, deploy 7, lint/static/frontend 2–2–2, gate 1; a falióra-idő 6,5 perc. Az új szerkezet mérése a PR leírásában van.

## 3. Beállítások (Actions-változók)

Mind opcionális; alapértékkel a viselkedés az itt leírt.

| Változó | Alap | Hatás |
|---|---|---|
| `CI_SHARDS` | (számolt, 2.1.1) | a `tests` és a `compat` shardjainak **rögzített** száma egy jobon belül; `1` = egyetlen folyamat (mint régen, de az új szerkezetben) |
| `CI_TESTS_PER_SHARD` | `800` | az automatikus shardszám osztója (számolt tesztek / shard) |
| `CI_SHARDS_MAX` | `6` | az automatikus shardszám felső határa |
| `CI_DEPLOY_GROUPS` | `2` | a `deploy` bats-csoportjainak száma (legfeljebb 8 könyvtár van) |
| `CI_RUNS_ON` | self-hosted | minden job futtatója ([`../ci-runners.md`](../ci-runners.md)) |
| `CI_RUNS_ON_HEAVY` | `CI_RUNS_ON` | **csak** a nehéz jobok (`tests`, `compat`, `deploy`) futtatója; lásd 5. pont |

## 3.1 A „Maximum execution time of 120 seconds exceeded” hiba (2026-12-16)

**Tünet:** a `tests` job egyik shardja ismétlődően elhasalt, több teszt egymás után `Maximum execution time of 120 seconds exceeded` hibával (a shard ~93%-ánál), újraindításra néha zöld lett.

**Ok:** a `loadtest/src/Http/FeedController.php` feltétel nélkül `set_time_limit(120)`-at hívott. A `loadtest/tests/EndpointsTest.php` a végpontot a tesztfolyamaton belül hívja, a `set_time_limit` pedig **újraindítja az időzítőt és a folyamat hátralévő részére 120 másodperces korlátot állít** (a CLI alapból 0). Így az a shard, amelyikbe az `EndpointsTest` esett, a teszt után legfeljebb 120 másodpercig futhatott; amint a hátralévő tesztek ennél tovább tartottak (a suite növekedésével egyre gyakrabban, és a shard-hozzárendelés crc32-je miatt csak az egyik shardon), minden további teszt hibázott. Az újraindításkor a futásidő-ingadozás miatt néha belefért.

**Javítás és védelem:**

- a `FeedController` csak webes kérésnél állít időkorlátot (`PHP_SAPI !== 'cli'`); a végpont éles (php-fpm) viselkedése változatlan;
- a `phpunit.xml` `max_execution_time = 0`-t állít (a teszt-futtatás explicit beállítása, nem függ a php.ini-től);
- a `tests/TestCase::tearDown()` minden teszt után `set_time_limit(0)`-t hív, így egy vendor- vagy jövőbeli kód sem hagyhat korlátot a folyamaton;
- `tests/Unit/Ci/ExecutionTimeLimitTest`: hibázik, ha az `app/`, a `modules/*/src/` vagy a `loadtest/src/` `PHP_SAPI`-védelem nélkül hív `set_time_limit(`-et vagy állít `max_execution_time`-ot, és ha a `phpunit.xml`-ből kiesik a 0;
- az `EndpointsTest` feed-tesztje azt is ellenőrzi, hogy a kérés után a `max_execution_time` nem változott.

## 4. Visszalépés

- Egyetlen kapcsolóval nincs visszalépés a régi szerkezetre, de a viselkedés szinte egyetlen változóval szűkíthető: `CI_SHARDS=1` és `CI_DEPLOY_GROUPS=1` a régi egyfolyamatos futást adja (a `plan` és a kihagyások maradnak).
- A teljes visszalépés a PR visszavonása (`git revert`); a `CI Gate` neve és a `main` védelme nem változott, ezért a védelem beállításához nem kell nyúlni.

## 5. A VPS-futtató védelme (`vendolum-docker-1`)

**Mért:** a VPS gyorsabb a `b16-docker-1`-nél (`tests` 7,8 vs 13,3 perc), tehát ha a nehéz jobokat csak a B16-ra tesszük, a kapacitás egyik fele kiesik. A párhuzamos shardok a VPS-en rövid ideig (a `tests` ~2–3 perc, a `compat` hasonló) legfeljebb `CI_SHARDS` magot használnak; a VPS-futtató `cpuset`-je a `2-7` mag, a pilot-szolgáltatással osztozik rajtuk.

**Ebben a PR-ban a workflow oldalon van kész:** a nehéz jobok külön változóból (`CI_RUNS_ON_HEAVY`) kérik a futtatót, és alapból ugyanoda mennek, mint eddig. **A futtatók beállítását nem módosítottuk**; az alábbiak javaslatok a Tulajdonosnak:

1. **Külön címke a nehéz jobokhoz (javasolt, ha a VPS-t védeni kell).** A `b16-docker-1`-re (a gépen nem kell változtatni, a GitHubon a futtató címkéi állíthatók): 

   ```sh
   gh api repos/zsoltacsai/fountaintrade/actions/runners --jq '.runners[] | [.id,.name]'
   gh api -X POST repos/zsoltacsai/fountaintrade/actions/runners/<b16-id>/labels -f 'labels[]=fountaintrade-heavy'
   gh variable set CI_RUNS_ON_HEAVY --body '["self-hosted","linux","fountaintrade","fountaintrade-heavy"]' --repo zsoltacsai/fountaintrade
   ```

   Visszalépés: `gh variable delete CI_RUNS_ON_HEAVY --repo zsoltacsai/fountaintrade`. Következmény: a `lint`, `static`, `frontend` és a `plan` továbbra is mindkét futtatóra mehet, a nehéz jobok csak a B16-ra; a futás ideje a B16 sebességétől függ.
2. **Több futtató-példány a B16-on** (a gépen új `ops/ci-runner` példány, `RUNNER_NAME=b16-docker-2`, `fountaintrade-heavy` címkével, saját Compose-projektnévvel és dind-del): így a nehéz jobok párhuzamosan futnak, és a VPS-nek nem kell nehéz jobot adni. Memória: egy futó 4 shard (CI_SHARDS=4) ~3–4 GB.
3. **CPU-súly a VPS dind-jén** (a pilot elsőbbségéhez; a `ops/ci-runner/compose.vps.yaml` `docker` szolgáltatásához): `cpu_shares: 128` (az alap 1024) azt adja, hogy a CI csak a pilot által használatlan CPU-t kapja, a `cpuset` mellett. Ezt a gépen kell kipróbálni és mérni (pilot health-próbák a CI-futás alatt); itt **nincs kipróbálva**.
4. `CI_SHARDS=2` mindkét futtatón a csúcsterhelést felezi, a futásidő rovására.

## 6. Concurrency és sorban állás

- `concurrency.group: ci-<PR száma | ref>`, `cancel-in-progress` **csak PR-on**: egy új push a PR-ra megszakítja a régi futást (a `Clean up` lépések `always()` miatt a megszakításkor is lefutnak, és a `ci-shards.sh` trapje leállítja a shardokat); a `main`-en és a tageken nem szakít meg semmit. A `main`-en a sorban álló futásokból csak a legutolsó marad (GitHub-viselkedés: a függő futást az újabb váltja), tehát gyors egymás utáni beolvadásoknál nem torlódik a `main`-futás.
- A **felesleges `main`-futás** a 2.3 pont szerinti újrafelhasználással szűnik meg; a docs-only `main`-futás lint + gate.

## 7. Mérések az új CI-n

Lásd a PR leírását (a PR saját CI-jén mért idők) és a `docs/handoff/entries/2026-12-14-ci-speedup.md`-t.

## 8. Ami nincs kipróbálva

- A `main`-futás újrafelhasználása éles `push` eseményen (a PR-futás nem tudja kipróbálni; a logikát a `scripts/tests/ci-plan.bats` hamis API-val, és kézzel valós `main`-commitokra futtatott lekérdezés fedi). Az első `main`-futás beolvadás után mutatja meg.
- A `CI_RUNS_ON_HEAVY` kapcsoló a valós futtató-címkével (a címkét nem vettük fel).
- A CPU-súly a VPS-en.
- GitHub-hosted mód (`CI_RUNS_ON=["ubuntu-latest"]`) az új szerkezettel.
