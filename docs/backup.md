# Mentés, visszaállítás és visszaállítási próba (0.13)

Állapot: 2026-11-28. Az eszköz elkészült, és a **szimulált VPS-en** (`ops/deploy-sim`, a B16-on) végig lett futtatva; a „külső hely” ott egy második RustFS-példány. Valódi S3-szolgáltatón, valódi VPS-en és valódi ütemezővel **nincs kipróbálva** (8. pont).

Kapcsolódó pontok a tervben: 10. (telepítés: 2. lépés, mentés és objektumtár-pillanatkép), 14. (napi teljes és folyamatos binlog-mentés külső helyre, havi próba), 26. (2. és 8. kompenzáló intézkedés: mentés minden kiadás előtt; visszaállítási próba havonta és az első éles telepítés előtt).

## 1. Felépítés és a módszer választása

```
VPS (gazdagép)                                              külső hely (S3, másik szolgáltató vagy fiók)
  ft-backup full ──► docker compose exec mariadb mariadb-backup --stream=mbstream
                        │ (a futó éles konténerben, ugyanazzal a bináris verzióval)
                        └─► tools: zstd | age -R címzettek ──► mariadb.mbstream.zst.age ─┐
                 ──► tools: rclone sync <AWS_BUCKET> → helyi tükör, tar | zstd | age ──► objects.tar.zst.age ─┤
                 ──► manifest.json (sha256, méret, binlog-pozíció, image) ─────────────────────────┴─► full/<id>/
  ft-backup binlog ─► FLUSH BINARY LOGS, a lezárt fájlok: cat | zstd | age (+ .sha256) ──────────────► binlog/
  ft-backup restore / drill ◄── letöltés, ellenőrzőösszeg, visszafejtés, mbstream -x, --prepare,
                               külön compose-projekt: ft-restore-<név> (mariadb, redis, app-blue, web-blue)
```

- **Teljes mentés: `mariadb-backup` (Mariabackup), nem `mariadb-dump`.** Indok:
  - a load-test szerint egy év adata ~25 GiB (`docs/load-test.md` 6. pont). A dump visszatöltése soronkénti `INSERT` és indexépítés, egy szálon; a fizikai mentés visszaállítása fájlmásolás és egy `--prepare` (a redo log lejátszása). A mért arány a 6. pontban: ugyanazon az adatbázison a dump visszatöltése **~23-szor** lassabb (1,38 GiB-on 775 s, illetve 33 s), mint a Mariabackup-visszaállítás;
  - futó írás mellett is konzisztens: az InnoDB-lapokat másolja, a redo logot közben gyűjti, és csak a végén egy rövid `BACKUP STAGE BLOCK_COMMIT` alatt rögzíti a binlog-pozíciót; ez a PITR kezdőpontja (a dumpnál ehhez `--master-data` és globális olvasási zár kell);
  - a `mariadb-backup` a `mariadb:12.3.3` image része; az éles konténerben fut (`docker compose exec`), így a verzió mindig egyezik a szerverrel. A visszaállítás `--prepare` lépése az eszköz-image-ben fut, amely ugyanerre az image-re épül (`ops/backup/tools/Dockerfile`).
  - A dump előnye (szöveges, verziófüggetlen, részlegesen visszatölthető) a bérlői exportnál (8. szakasz, Backup modul) számít, nem az üzemeltetési mentésnél.
- **Folyamatos mentés: binlog.** A `compose.prod.yaml` `mariadb` szolgáltatása `--log-bin=mariadb-bin --binlog-format=ROW --sync-binlog=1 --server-id=1`, a szerver a binlogot 7 nap után törli (`DB_BINLOG_EXPIRE_SECONDS`, alapból 604 800). Az `ft-backup binlog` (5 percenként) lezárja az aktuális fájlt (`FLUSH BINARY LOGS`) és feltölti az összes lezárt, még fel nem töltött fájlt.
- **Objektumtár:** a bérlői fájlok bucketje (`AWS_BUCKET`) egy helyi tükörbe szinkronizálódik (`rclone sync`, csak a változás töltődik le), és minden teljes mentéshez egy titkosított `tar` archívum készül. Ez a mostani, kis méretre egyszerű; néhány 10 GiB fölött tartalom-címzett, inkrementális tárolásra kell váltani (9. pont).
- **Titkosítás feltöltés előtt: `age`** (X25519, ChaCha20-Poly1305, 64 KiB-os hitelesített darabok). A VPS-en csak a nyilvános kulcs (címzett) kell a mentéshez; a titkos kulcs csak a visszaállításhoz kell. Előtte `zstd -3` tömörítés (`FT_BACKUP_ZSTD_LEVEL`, `FT_BACKUP_ZSTD_THREADS`, alapból 2 szál, hogy a kassza CPU-t ne vegye el).
- **Eszköz-image** (`ops/backup/tools/Dockerfile`): `mariadb:12.3.3` + `age` 1.1.1 + `jq` + `rclone` 1.71.2 (a hivatalos image-ből másolva). A gazdagépen nem kell más, mint a 0.12 telepítőnek, plusz `jq`.

## 2. Parancsok (`ops/backup/ft-backup`)

```
ft-backup full                                 titkosított teljes mentés (adatbázis, objektumok, manifest) a külső helyre
ft-backup binlog                               binlog-forgatás és a lezárt fájlok feltöltése
ft-backup prune                                megőrzési szabály (napi, heti, havi)
ft-backup list                                 a külső helyen lévő mentések azonosítói
ft-backup restore <id|latest> [--target <név>] [--until 'YYYY-MM-DD HH:MM:SS'|end] [--replace]
ft-backup drill [--no-binlog] [--keep]         visszaállítási próba: latest → ft-restore-drill, ellenőrzés, törlés
ft-backup discard <név>                        az ft-restore-<név> példány és a visszaállítási bucket törlése
ft-backup keygen <identity-fájl>               age kulcspár; a nyilvános kulcsot írja ki
ft-backup signing-keygen <kulcsfájl>           Ed25519 aláírókulcs a manifestekhez és <kulcsfájl>.pub
ft-backup-report [--hours N] [--rto-seconds S] [--rpo-seconds S] [--full-max-hours H] [--drill-max-age-days D]  a backup.log összegzése Markdownban és ítélete (RTO, RPO, frissesség); csak olvas
```

Kilépési kódok: 0 siker, 1 hiba, 2 használati hiba, 3 megtagadva (ellenőrzőösszeg, visszafejtés, biztonsági szabály), 4 zárolva. Két zár van: `backup.lock` (`full`, `binlog`, `prune`) és `restore.lock` (`restore`, `drill`, `discard`), így egy órákig tartó próba alatt is fut a binlog-szállítás.

### Teljes mentés (`full`)

| Lépés | Mit csinál | Hiba esetén |
|---|---|---|
| `check` | az `app.env`, a `backup.env`, a címzettfájl és az eszköz-image megvan (`FT_BACKUP_PULL=1`-nél letölti) | 1 |
| `tables` | a szerver verziója és a táblák listája becsült sorszámmal (`information_schema`) | 1 |
| `database` | `mariadb-backup --backup --stream=mbstream` az éles konténerben → `zstd | age`; a kimenetben `completed OK!` és a binlog-pozíció kötelező | 1 (binlog nélkül is: PITR nélkül nincs mentés) |
| `objects` | `rclone sync` a helyi tükörbe, `tar | zstd | age` (`FT_BACKUP_OBJECTS=0`-val kihagyható) | 1 |
| `manifest` | `manifest.json`: formátum, azonosító, időpontok, ok (`deploy`, `scheduled`, `manual`), `deploy_id`, alkalmazásverzió és image-digestek (`state.env`), MariaDB-verzió, binlog-fájl, -pozíció és GTID, objektumszám és -méret, fájlonként méret és sha256, táblák | 1 |
| `sign` | a manifest Ed25519-aláírása (`manifest.json.sig`, OpenSSL az eszköz-image-ben; a kulcs `FT_BACKUP_SIGNING_KEY_FILE`, csak olvasható mountként) | 1 |
| `upload` | `rclone copy` a `full/<id>/` alá, a manifest utoljára (csak teljes mentésnek van manifestje), utána `rclone check` | 1 |
| `prune` | megőrzési szabály (ha `FT_BACKUP_PRUNE=1`); a hibája nem buktatja a mentést, csak az üzenetben látszik | – |

A helyi munkamappa (`FT_BACKUP_WORK_DIR`, alapból `/var/lib/fountaintrade/backup-work`, `0700`) a futás végén törlődik; a mentés csak a külső helyen marad meg.

### A 0.12 mentés-horga

A `ft-deploy` `backup` lépése alapból `FT_BACKUP_COMMAND="$FT_PROJECT_DIR/ops/backup/ft-backup full"`. A telepítő `FT_DEPLOY_ID`-t és `FT_FROM_VERSION`-t ad át: a mentés naplósorai ugyanazzal a `deploy_id`-vel kerülnek a `backup.log`-ba, a manifestben `reason: deploy`. **Ha a mentés elbukik (pl. elérhetetlen a külső hely), a deploy `refused` (3), az új szín el sem indul** (kipróbálva, 6. pont). A régi `hooks/backup-mariadb.sh` (helyi `mariadb-dump`) megmaradt, a 0.12 e2e-je azt használja.

### Megőrzés (`prune`)

Darabszám alapú nagyapa–apa–fiú szabály, a mentések azonosítója (UTC időbélyeg) szerint: megmarad a legutóbbi `FT_BACKUP_KEEP_DAILY` (7) nap, `FT_BACKUP_KEEP_WEEKLY` (4) ISO-hét és `FT_BACKUP_KEEP_MONTHLY` (12) hónap legutolsó mentése, és mindig a legújabb. A naptári idő nem számít: ha a mentés hetekig áll, a régiek nem törlődnek. A binlog-fájlok közül azok törlődnek, amelyek a legrégebbi megtartott mentés binlog-fájlja előttiek. Ha a lista nem olvasható, vagy a szabály semmit nem tartana meg, nem töröl. **Csak a teljes mentés számít** (van `manifest.json` és `manifest.json.sig`; a feltöltés a manifestet teszi fel utoljára): a félkész mappa nem foglal napi, heti vagy havi helyet, a `latest` átugorja, a `list` csak a hibakimeneten mutatja (`incomplete`). A félkész mappát a `prune` akkor törli, ha `FT_BACKUP_INCOMPLETE_HOURS` (24) óránál régebbi; a frissebbet békén hagyja. Ha a legrégebbi megtartott mentés manifestje nem olvasható, a binlogból semmit nem töröl (az üzenetben látszik). Egy binlog-fájl csak akkor számít feltöltöttnek, ha mindhárom fájlja (`.zst.age`, `.sha256`, `.sha256.sig`) a külső helyen van; különben a következő futás újra feltölti.

### Visszaállítás (`restore`)

A visszaállítás **mindig külön példányba** megy: `ft-restore-<név>` compose-projekt a `compose.prod.yaml` és az `ops/backup/restore.override.yaml` alapján, saját volume-mal, hálózattal, Redisszel és `<AWS_BUCKET>-restore-<név>` buckettel; az `edge`, a `worker` és a `scheduler` nem indul (nincs külső forgalom, nem futnak sorfeladatok és ütemezett feladatok a régi adaton). Megtagadja, ha a célprojekt neve az éles projekté, ha a név nem `[a-z0-9-]{1,20}`, ha a cél már létezik (`--replace` nélkül), vagy ha a visszaállítási bucket az éles bucket lenne.

| Lépés | Mit csinál | Hiba esetén |
|---|---|---|
| `target`, `resolve` | célpéldány-ellenőrzés; `latest` vagy azonosító | 3 |
| `fetch`, `authenticate` | letöltés; a `manifest.json.sig` ellenőrzése a rögzített nyilvános kulccsal (`FT_BACKUP_VERIFY_KEY_FILE`), és a manifest azonosítója egyezik a mappáéval. **A manifest egyetlen értékét sem használja ez előtt** (image, binlog-pozíció, táblák) | 3 |
| `verify` | a manifest szerinti méret és **sha256** minden fájlra | 3 |
| `binlogs` (csak `--until`) | a binlog-fájlok a mentés binlog-fájljától, hézag nélkül; sha256 a `.sha256` fájl szerint | 3 |
| `extract` | `age -d` (identity-fájl, csak olvasható mountként) → `zstd -d` → `mbstream -x` a célvolume-ba | 3, ha a kulcs rossz vagy az archívum sérült |
| `prepare`, `database` | `mariadb-backup --prepare`, a cél-MariaDB indítása (`--skip-log-bin`) | 1 |
| `replay` (csak `--until`) | `mariadb-binlog --start-position=<a mentés pozíciója> [--stop-datetime=<UTC>]` → a cél-MariaDB | 1 |
| `objects` | az objektumarchívum a visszaállítási bucketbe | 3 / 1 |
| `application` | `app-blue` (a manifestben rögzített image-digest), utána `web-blue` | 1 |
| `migrations` | `migrate:status`: nincs függő migráció | 1 |
| `ready`, `smoke` | `/health/ready` a `web-blue`-n belülről, `ft:smoke` | 1 |

Az `--until end` minden feltöltött binlogot lejátszik; az időpont UTC, másodperc pontossággal (`--stop-datetime`: az adott másodperc előtti utolsó esemény még lejátszódik).

### Visszaállítási próba (`drill`)

`ft-backup drill`: a legutóbbi mentés `ft-restore-drill`-be, **az összes feltöltött binloggal** (`--no-binlog`: csak a mentés pontja), a fenti lépésekkel; utána:

- `counts`: pontos `COUNT(*)` a manifest minden táblájára (hiányzó tábla: hiba), a `migrations` tábla nem lehet üres;
- `checks`: az `FT_BACKUP_DRILL_CHECKS` fájl soronkénti lekérdezései (mindegyik egy számot ad, `0` a jó); a szimulációban a POS-invariánsok (`ops/deploy-sim/backup/drill-checks.sql`);
- `cleanup`: a példány és a bucket törlése (`--keep`-pel megmarad);
- az eredmény a `backup.log`-ba (a deploy-napló formátuma: `ts`, `deploy_id`, `command`, `step`, `status`, `duration_ms`, `message`, plusz `backup_id`), a részletes jelentés a `FT_BACKUP_DRILL_DIR/<futás>.json`-ba (lépések és idők, táblánkénti sorszám a mentéskori becsléssel, ellenőrzések).

### Ütemezés (kész, de valódi gépen nincs beállítva)

`ops/backup/systemd/`: `ft-backup-full.timer` (naponta 02:30 UTC), `ft-backup-binlog.timer` (5 percenként), `ft-backup-drill.timer` (minden hónap 1-jén 04:00 UTC). Telepítés: a hat fájl a `/etc/systemd/system/` alá, `systemctl daemon-reload`, `systemctl enable --now ft-backup-full.timer ft-backup-binlog.timer ft-backup-drill.timer`. Cron-változat:

```
30 2 * * *  root FT_BACKUP_REASON=scheduled /opt/fountaintrade/ops/backup/ft-backup full
*/5 * * * * root /opt/fountaintrade/ops/backup/ft-backup binlog
0 4 1 * *   root /opt/fountaintrade/ops/backup/ft-backup drill
```

A hibát az `ft-monitor` jelzi (a `backup` és a `binlog` ellenőrzés a `backup.log` utolsó sikeres `result` sorát nézi, a `drill` ellenőrzés a legutóbbi próba eredményét és korát: 35 napnál régebbi vagy hiányzó próba figyelmeztetés, elbukott próba kritikus; [`monitoring.md`](monitoring.md)); a `ft-backup-report` a naplót összegzi és a próba idejét az RTO-hoz, a binlog-feltöltések közti rést az RPO-hoz méri . Kapcsolók: `--hours` (24), `--rto-seconds` (1800), `--rpo-seconds` (360), `--full-max-hours` (a teljes mentés legfeljebb ennyi órás, 26), `--drill-max-age-days` (a próba legfeljebb ennyi napos; **alapból nincs ilyen feltétel**, a próba korát a riport nem ítéli meg). Az ablak előtti utolsó sikeres feltöltés az első rés horgonya; ha nincs ilyen, az első rés az ablak (vagy a napló) elejétől számít, konzervatívan. A nem értelmezhető időbélyegű sort a riport kihagyja; a `duration_ms` nélküli próba eredménye FAIL. A `-h`/`--help` kiírja a használatot (a valódi VPS-en nincs kipróbálva).

## 3. Beállítás a VPS-en

1. Eszköz-image: `docker build -t fountaintrade-backup-tools:1 /opt/fountaintrade/ops/backup/tools` (vagy a kiadási workflow-ból, ha az elkészül).
2. `/etc/fountaintrade/backup.env` (`chmod 600`) az `ops/backup/backup.env.example` alapján: a **külső hely** S3-végpontja, bucketje, előtagja és egy csak erre a bucketre szóló kulcspár. Ez más szolgáltató vagy legalább más fiók legyen, mint az alkalmazás S3-ja. Döntés (2026-12-10): a mentés **Hetzner Object Storage**-ra megy, az alkalmazás fájljai a Hostman S3-ra; amíg a Hostman S3 késik, az alkalmazás fájljai ideiglenesen szintén Hetzneren vannak ([`operations/app-storage-runbook.md`](operations/app-storage-runbook.md)): ekkor a mentés **külön fiókban vagy projektben** legyen, különben az „más szolgáltató vagy legalább más fiók” elv nem teljesül (a mentés külön vödörrel és külön kulccsal ilyenkor is kötelező: az `ft-backup` megtagadja az egyező vödröt és kulcsot); a Hetzner-végpont és a kulcsok az Owner átadása után kerülnek a `backup.env`-be, valódi tárhelyen **nincs kipróbálva** ([`operations/backup-owner-decisions.md`](operations/backup-owner-decisions.md) D1). Az értékek idézőjel nélkül (`docker run --env-file`).
3. Kulcsok (lásd 4. pont): `ft-backup keygen /etc/fountaintrade/backup-identity.txt` és egy offline kulcs; a két nyilvános kulcs soronként a `/etc/fountaintrade/backup-recipients.txt`-be. Aláírókulcs: `ft-backup signing-keygen /etc/fountaintrade/backup-signing.key` (a `.pub` másolata az offline kulcs mellé).
4. A `deploy.env`-ben az `FT_BACKUP_*` kulcsok (`ops/deploy/deploy.env.example`).
5. Első mentés kézzel: `ft-backup full`, `ft-backup binlog`, `ft-backup drill`; mindhárom 0. Utána a timerek.

## 4. Kulcskezelés

- **Két címzett** minden mentésen (az `age` több címzettre titkosít, bármelyik titkos kulccsal visszafejthető):
  1. **próbakulcs** a VPS-en (`/etc/fountaintrade/backup-identity.txt`, root, `0600`): ezzel fut a havi próba;
  2. **offline helyreállító kulcs**: a VPS-en nincs; a tulajdonos jelszókezelőjében és egy kinyomtatott, zárt helyen tartott példányban. A szimulációban ezzel is sikeres a visszaállítás.
- A titkos kulcs nem kerül a tárba, a naplóba, a manifestbe és a parancssorba: a konténer csak olvasható mountként kapja, a `keygen` csak a nyilvános kulcsot írja ki. Kipróbálva: a naplókban nincs `AGE-SECRET-KEY` és `PRIVATE KEY` (6. pont).
- **Aláírókulcs (Ed25519) a manifestekhez és a binlog-ellenőrzőösszegekhez** (QA-review, 2. pont). Az age nem hitelesíti a küldőt: aki írni tud a bucketbe, a nyilvános címzett-kulccsal érvényes, titkosított archívumot és hozzá illő manifestet vagy binlogot tehet fel, és átírhatja az image-et vagy a binlog-pozíciót. Ezért:
  - `ft-backup signing-keygen /etc/fountaintrade/backup-signing.key`: a titkos kulcs (`0600`, csak a VPS-en, a mentés aláírásához) és a `.pub` (nyilvános);
  - a mentés aláírja a `manifest.json`-t (`manifest.json.sig`) és minden binlog `.sha256` oldalfájlját (`.sha256.sig`); a manifest az archívumok sha256-ját tartalmazza, így minden fájl hitelesített;
  - a visszaállítás a `FT_BACKUP_VERIFY_KEY_FILE` (alapból `/etc/fountaintrade/backup-signing.key.pub`) nyilvános kulccsal ellenőriz, mielőtt a manifestből bármit felhasználna; aláírás vagy kulcs nélkül megtagad (3), és azt is ellenőrzi, hogy a manifest azonosítója a mappa neve (egy régi, érvényes mentés más néven nem „legújabb”);
  - a nyilvános kulcsot az offline age-kulccsal együtt is meg kell őrizni: egy új gépen ezzel lehet ellenőrizni a mentéseket. Elvesztése nem végzetes (a `.pub` a titkos kulcsból újra előállítható, `openssl pkey -pubout`), de a titkos kulcs nélkül új mentés nem írható alá: új kulcspár kell, és a régi mentésekhez a régi `.pub` marad;
  - a korlát: aki a VPS-t (root) birtokolja, az aláírókulcsot és a próbakulcsot is megszerzi; ez ellen a szolgáltatói objektumzár és az offline ellenőrzés véd (9. pont).
- **Az `app.env` (köztük az `APP_KEY`, a `PASSKEYS_USER_HANDLE_SECRET` és a `BILLING_IDENTITY_KEY`) nincs a mentésben.** Új gépen az eredeti értékek nélkül a titkosított mezők olvashatatlanok. Az őrzés módja Owner-döntés: [`operations/backup-owner-decisions.md`](operations/backup-owner-decisions.md) D2; a visszaállítás forgatókönyvei: [`operations/backup-restore-runbook.md`](operations/backup-restore-runbook.md).
- **Ha a VPS elveszik** (vagy feltörik): a mentések a külső helyen vannak, az offline kulccsal egy új gépen visszaállíthatók. Feltörésnél: új kulcspár, a régi címzett törlése a címzettfájlból, és mivel a próbakulcs a gépen volt, a régi mentéseket kompromittáltnak kell tekinteni.
- **Ha a próbakulcs elveszik**: a havi próba elbukik (3); új kulcspár, a címzettfájl frissítése, a régi mentések az offline kulccsal továbbra is olvashatók.
- **Ha mindkét titkos kulcs elveszik, a mentések nem állíthatók vissza.** Ezért az offline kulcs meglétét évente (vagy kulcscserekor) egy `restore` próbával ellenőrizni kell (`FT_BACKUP_IDENTITY_FILE=<offline fájl> ft-backup restore latest --target offline`).
- A külső hely kulcspárja (`backup.env`) csak írni-olvasni tudjon a mentési bucketben; törlési jogot a megőrzés igényel. Ha a szolgáltató tud objektumzárat (object lock, versioning), azt be kell kapcsolni a zsarolóvírus ellen (nincs kipróbálva).

## 5. Átváltás a visszaállított példányra (kifejezett, kézi lépés)

Az eszköz **szándékosan nem** írja felül az éles adatbázist. Ha a visszaállított `ft-restore-<név>` példány a helyes állapot (pl. véletlen törlés után PITR-rel), az átváltás:

1. `ft-deploy status`; karbantartási jelzés az állapotoldalon.
2. Az éles `worker` és `scheduler` leállítása, utána az alkalmazás (`docker compose -p fountaintrade ... stop app-<szín> web-<szín>`); az edge 502-t ad.
3. Friss mentés a hibás állapotról is (`ft-backup full`), hogy semmi ne vesszen el.
4. A visszaállított példány adatának átvétele: a `ft-restore-<név>-mariadb-1` leállítása, az éles `mariadb` leállítása, a `fountaintrade_mariadb-data` volume tartalmának cseréje a `ft-restore-<név>_mariadb-data` tartalmára (pl. egy ideiglenes konténerrel, `cp -a`), az éles `mariadb` indítása (a binlog ezzel újraindul, ezért utána azonnal `ft-backup full`).
5. Az objektumok: `rclone sync` a visszaállítási bucketből az élesbe, ha kell.
6. Az alkalmazás indítása, `/health/ready`, `ft:smoke`, `ft-backup full`, `ft-backup discard <név>`.

Ez a lépéssor **nincs kipróbálva**; az első valódi használat előtt a szimulációban végig kell vinni (9. pont).

## 6. Bizonyítás a szimulált környezetben

`ops/deploy-sim/backup-e2e.sh` (a 0.12 szimulációjára épül, a `e2e.sh` függvényeit használja): `up` (VPS, registry, alkalmazás-S3 és a **külön** mentési S3: `backup-s3`, RustFS 1.0.7, 10.250.77.11), `images` (2.0.1, 2.0.2, eszköz-image), `prepare` (a telepítő, az `ops/backup`, a konfiguráció, két age-kulcs), `scenarios`, `sizing`, `down`. Eredmény: `ops/deploy-sim/results/backup/summary.jsonl`, `backup.log`, `deploy.log` (nem verziózott). Az írási forgalom: 4 párhuzamos munkamenet egy POS-szerű tárolt eljárással (`ops/deploy-sim/backup/posim.sql`: kassza-számláló sorzárral, készletcsökkentés, eladás, 2 tétel, 2 készletmozgás egy tranzakcióban).

### Esetek (2026-11-28, B16)

A QA-review javításai után (aláírás, csak teljes mentés számít) a teljes forgatókönyv-sor újra lefutott ugyanígy; az 1–2., 3a, 4–5., 7. eset eredménye ugyanaz (pl. 1c: `CHECKSUM TABLE` egyezik, 11 231 eladás; 2: 50 / 0), a 3b–3e sor az új viselkedés, a 6. eset a szintetikus manifestek aláírásával 401 → 20, az elvárt lista szerint, a 8. 0 (91 s). Az aláírás nélküli 400 szintetikus manifestet az első próbálkozásnál a `prune` félkésznek vette és törölte (ez az új takarítás; utána az e2e aláírja őket).

Futtatás: `SIM_PROJECT=ft-backup-sim SIM_NET=10.250.78 SIM_REGISTRY_PORT=5056 bash ops/deploy-sim/backup-e2e.sh up|images|prepare|scenarios|sizing` (a szimuláció compose-projektje, hálózata és image-címkéi most `SIM_PROJECT`, `SIM_NET` és `SIM_REGISTRY_PORT` szerint változtathatók; ez azért kellett, mert egy másik szál közben ugyanazon a gépen a 0.12 szimulációját futtatta az alapértelmezett `ft-deploy-sim` néven. Az előző, emiatt megszakított futás az 1–5. esetre ugyanezeket az eredményeket adta). Az adatbázis kicsi (17 tábla, ~50 000 sor), az idők ezért főleg a konténerindítást mérik; a nagyobb adatbázis a következő alpontban.

| # | Eset | Eredmény (kilépési kód, üzenet) | Számok | Idő |
|---|---|---|---|---|
| 1a | teljes mentés 4 párhuzamos POS-író mellett | 0, `success` | írás a mentés előtt ~300 tranzakció/s, a `database` lépés alatt ~207/s (−31%); archívum 4,26 MB, binlog `mariadb-bin.000002:10418718` | 11,3 s (ebből `database` 4,7 s, `upload` 1,5 s) |
| 1b | visszaállítás a mentés pontjára (`ft-restore-consist`) | 0, `success` | 5 386 eladás (a mentés kezdetén 4 079, végén 7 070 volt: a pillanatkép a kettő között van); mind a 6 ellenőrző lekérdezés 0 (tétel–eladás, mozgás–tétel, készlet = nyitó − eladott, kassza-számláló = nyugták száma, árva mozgás, nem üres `migrations`) | 45,4 s |
| 1c | visszaállítás az összes binloggal (`--until end`) | 0, `success` | 10 446 eladás, mint élesben; `CHECKSUM TABLE` mind a 6 POS-táblán egyezik; az éles projekt konténerei végig futnak | 103,1 s (ebből `replay` 41,6 s, ~5 000 tranzakció) |
| 2 | PITR: 50 sor, 2 s múlva a „véletlen törlés”, utána 20 új sor; `--until` = a törlés előtti másodperc | 0, `success` | visszaállítva: 50 törölt sor megvan, a 20 későbbi nincs (élesben 0, illetve 20) | 70,5 s |
| 3a | sérült mentés (1 bájt átírva az archívum közepén) | **3, `refused`**: `checksum mismatch: mariadb.mbstream.zst.age` a `verify` lépésben; célpéldány nem jött létre | – | 1,0 s |
| 3b | ugyanez, a manifest ellenőrzőösszegét is átírva | első futás: **3** az age hitelesítésén (`failed to decrypt and authenticate payload chunk`); a QA-javítás után már a manifest aláírásán: **3**, `the manifest signature … is missing or invalid`, célpéldány nem jött létre | – | 2,4 s |
| 3c | (QA-javítás után) a manifest `app_image`-e átírva, az archívum érintetlen | **3, `refused`**: `the manifest signature … is missing or invalid` az `authenticate` lépésben; a „gonosz” image nem indult | – | – |
| 3d | (QA-javítás után) egy érvényesen aláírt mentés más (újabb) azonosító alatt | **3, `refused`**: `the signed manifest does not describe full/20991231T235959Z` | – | – |
| 3e | (QA-javítás után) a legújabb mappa félkész (csak archívum, manifest nélkül), mellette egy régi félkész | `restore latest` a teljes mentést állítja vissza (0), a `list` a félkészt nem mutatja; a `prune` a régi félkészt törli, a frisset meghagyja (`… 1 incomplete …`) | – | – |
| 4a | rossz kulcs (nem címzett identity) | **3, `refused`**: `age: error: no identity matched any of the recipients` | titkos kulcs a naplókban: nincs | 5,2 s |
| 4b | az offline kulccsal | 0, `success` | – | 43,9 s |
| 5a | elérhetetlen külső hely (a `backup-s3` leállítva), `ft-backup full` | **1, `failed`** az `upload` lépésben (`no route to host`, 3 próbálkozás) | manifest nem került fel | 59,3 s |
| 5b | ugyanekkor `ft-deploy deploy 2.0.2` | **3, `refused`**, `backup` lépés `failed`; zöld konténer nem indult, aktív marad a `blue 2.0.1` | – | 59,2 s |
| 5c | a külső hely vissza, `ft-deploy deploy 2.0.2` | 0, `success`; a `backup` lépés üzenete `backup 20261128T125625Z uploaded (6289635 bytes, binlog mariadb-bin.000004:390)`; a manifestben `reason: deploy`, a deploy azonosítója, `app_version: 2.0.1` | – | 52,5 s (mentés 11,3 s) |
| 6 | megőrzés: 400 nap szintetikus napi mentése + a valódi, 7/4/12 | 0; 401-ből **20 maradt**, pontosan a naptár szerint számolt elvárt lista (7 nap, a 3 előző hét vasárnapja, a 11 előző hónap utolsó napja); binlog 4 → 1 (a legrégebbi megtartott mentés kezdőfájlja előttiek törlődtek) | – | 59,7 s |
| 7 | objektumtár: 256 KiB-os fájl, mentés után élesben törölve | a visszaállítási bucketben megvan, **sha256 egyezik** | 1 objektum | (az 1b része) |
| 8 | `ft-backup drill` | 0, `success`: 17 tábla, 52 465 sor, 6/6 ellenőrzés, a példány és a bucket törölve; jelentés a `drills/` alatt | `counts` 18,6 s, `checks` 4,2 s, `cleanup` 9,1 s | 82,1 s |

A visszaállítás idejének nagy része itt a konténerek indítása (`database` ~10 s, `application` ~24 s: a prod entrypoint cache-építése és a health-check `start_period`-ja).

### Méretmérés

`SIM_SYNTHETIC_SALES=… bash ops/deploy-sim/backup-e2e.sh sizing`: a load-test sémájához hasonló, kicsinyített SQL-generátor (`ops/deploy-sim/backup/synthetic.sql`: `lt_sales`, `lt_sale_items`, `lt_stock_movements`, ugyanazokkal az indexekkel, eladásonként 3 tétel és 3 mozgás, `sql_log_bin=0`). A 2 000 000 eladásos célt 1 195 000-nél leállítottam (lásd lent), a mérés ezen futott (`SIM_SYNTHETIC_SALES=0`: a meglévő adaton).

| Mért | Érték |
|---|---|
| Adatbázis | 10 625 571 sor a `synthetic` sémában; adat + index **1 414 MiB** (1,38 GiB), adatkönyvtár 1 729 MiB |
| Teljes mentés 4 író mellett | **69,4 s**; ebből `database` 44,9 s, `upload` (a szimulált hálózaton) a maradék nagy része; archívum 402 MB (zstd -3 + age; a tömörítési arány az adatkönyvtárhoz 4,3×) |
| Írás a mentés alatt | 167 tranzakció/s előtte, 75/s a `database` lépés alatt (−55%) |
| `ft-backup drill` | **125,3 s**: `fetch` 8,4 s, `verify` 1,4 s, `extract` 15,0 s, `prepare` 1,4 s, `database` 6,9 s, `replay` 23,3 s, `application` 23,8 s, `migrations`+`ready`+`smoke` 2,3 s, `counts` 28,8 s (11,0 M sor), `checks` 4,5 s, `cleanup` 2,7 s |
| Az adat visszaállítása (fetch → az adatbázis fut) | **33,1 s** |
| Összevetés: `mariadb-dump --single-transaction` + `zstd -3` | 48 s, 131 MB |
| Összevetés: a dump visszatöltése egy üres MariaDB-be | **775 s** (12,9 perc), a fizikai visszaállítás 33,1 s-ának **~23-szorosa** |

Megjegyzések:

- A generálás 1,2 M eladás fölött percenként egyre lassabb lett (egy 100 000-es batch 21 perc): az éles `compose.prod.yaml` MariaDB-je **az alapértelmezett 128 MB-os buffer poollal** fut, és a véletlen sorrendű másodlagos indexbeszúrások lemezre várnak. Ez a mentést nem érinti, de élesben a load-test szerinti 3–5 GiB-os `innodb_buffer_pool_size` hiányzik (9. pont).
- A mérés alatt egy másik szál a gépen a 0.12 szimulációját futtatta (~1 vCPU); az idők ezért inkább felső becslések.
- Becslés a load-test szerinti **25 GiB-ra** (25 936 MiB / 1 414 MiB = 18,3-szoros, lineáris skálázással; **becslés, nem mérés**, a valódi lemez és hálózat mást adhat):

| | 1,38 GiB (mért) | 25 GiB (becslés) |
|---|---|---|
| Teljes mentés | 69 s | ~21 perc (`database` ~14 perc) |
| Archívum / mentés | 402 MB | ~7,4 GB; 20 megtartott mentéssel ~150 GB a külső helyen (plusz a binlog) |
| Adat-visszaállítás (letöltés, ellenőrzés, kicsomagolás, prepare, indítás) | 33 s | ~10 perc (a letöltés a valódi sávszélességtől függ: 7,4 GB 100 MB/s-on 74 s, 20 MB/s-on 6 perc) |
| Dump visszatöltése (összevetés) | 13 perc | ~4 óra |
| `counts` a próbában | 29 s | ~9 perc |

## 7. RPO és RTO

A számok a 6. pont méréséből; a 25 GiB-os értékek **becslések**.

- **RPO (adatvesztés legfeljebb):** a binlog 5 percenként kerül ki (`ft-backup binlog`, egy futás ~4,5 s), tehát normál működésben **≤ 5 perc** + egy szállítás ideje. Ha a VPS teljesen elveszik, legfeljebb az utolsó szállítás óta írt tranzakciók vesznek el. Ha a külső hely átmenetileg nem érhető el, a binlog a szerveren marad (7 napig, `DB_BINLOG_EXPIRE_SECONDS`), és a következő sikeres futás pótolja; ez idő alatt az RPO a kiesés hossza, ezért a sikertelen futásra riasztás kell (9. pont). A napi teljes mentés nélkül is helyreállítható a binloggal, de a lejátszás hossza nő.
- **RTO (visszaállítás ideje, a döntéstől a működő, ellenőrzött példányig):**
  - a mentés pontjára: mért 45 s (kis adatbázis) és 33 s adat + ~25 s alkalmazás (1,38 GiB); **25 GiB-ra becslés: ~11–15 perc** (letöltéstől függően);
  - PITR: ehhez jön a binlog lejátszása. Mért sebesség: ~5 000 POS-tranzakció 41,6 s alatt (~120 tranzakció/s, egy szálon, `innodb_flush_log_at_trx_commit=1` a célon). A load-test szerinti ~80 000 eladás/nap mellett egy napnyi binlog **~11 perc** (becslés), így a nap végére **~25 perc**;
  - az 5. pont kézi átváltása erre még rájön (nincs mérve);
  - összevetés: dumpból ugyanez **~4 óra** (becslés a mért 23-szoros arányból).

## 8. Mi van kipróbálva és mi nincs

- Kipróbálva: a 6. pont esetei a szimulált VPS-en (dind), a bats-tesztek (`ops/backup/tests`, a CI `deploy` jobjában), shellcheck.
- **Nincs kipróbálva:**
  - valódi S3-szolgáltató (a szolgáltató még nincs kiválasztva): a hitelesítés, a régió, a sebesség, a díjak, az object lock és a verziózás, a szolgáltatói hibák (throttling, 5xx);
  - valódi VPS: a valódi lemez sebessége, a `docker` csoport jogai, a hosszú ideig futó (több órás) mentés hatása a kasszára;
  - az ütemező (systemd timer, cron) valódi gépen, és a riasztás sikertelen mentésnél vagy próbánál;
  - a 25 GiB-os adatbázis mentése és visszaállítása: **csak becslés** a 6. pont méréséből;
  - az 5. pont átváltási lépései;
  - nagy objektumtár (a teljes `tar` archívum minden mentésnél csak kis méretnél észszerű);
  - a mentés a `deploy` közben futó binlog-szállítással párhuzamosan valódi ütemezéssel (a zár miatt sorban futnak; a bats teszteli);
  - GTID-alapú lejátszás, a szerver újratelepítése utáni binlog-számozás (`RESET MASTER` után a fájlnevek újrakezdődnek: ilyenkor új mentési előtag kell, `FT_BACKUP_S3_PREFIX`).
  - a visszaállítási példány `FT_RESTORE_BUFFER_POOL_SIZE` értéke (csak a konfiguráció van meg; az éles példányon az 5 GiB a szimulációban lekérdezve);
  - az aláírókulcs cseréje (régi mentések a régi `.pub`-bal) és a `set -e` nélküli hibaágak a valódi gépen (a bats a stubbal fedi).

### Valódi VPS-en és valódi Hetzner Object Storage-on (2026-12-14, pilot VPS)

- **Kipróbálva:** `ft-backup full` (133 tábla, 3,7 MB, objektumok, aláírás, feltöltés, `rclone check`), `ft-backup binlog` (a lezárt fájlok feltöltése), `ft-backup list`, `ft-backup prune`, `ft-backup drill`: a mentés `fetch`, `authenticate` (Ed25519), `verify`, `binlogs`, `extract` (age), `prepare`, `replay`, `objects`, `application` (a manifestben rögzített image-digest), `migrations` (128, nincs függő), `ready`, `smoke`, `counts` (133 tábla, 513 sor), `checks` lépései végigmentek, **az összes idő 95,6 s** (az üres bérlői adat mellett: nem RTO-mérés nagy adatra). A systemd-időzítők (`ft-backup-full`, `-binlog`, `-drill`) engedélyezve, az `ft-monitor` `backup`, `binlog` és `drill` ellenőrzése `ok`.
- **A Hetzner Object Storage következetlenül viselkedik frissen létrehozott vödrökkel és kulcsokkal:** az újonnan kiadott mentési kulcs az első ~30 percben a kéréseinek jelentős részére `403 AccessDenied`-t adott (15 egymás utáni listázásból 5–6 sikerült), utána stabil lett (15/15). Egy frissen létrehozott vödörnél a `PutObject` `404 NoSuchBucket`-et, a listázás `403`-at vagy „directory not found”-ot adott percekig. A visszaállítási próba `objects` és `smoke` (`/health/ready` `storage: fail`) lépése ezért a `ft-restore-drill` vödör **minden futás végi `purge`-e utáni újralétrehozásán** bukott (több mint 10 futásból egy sem ment át). Megoldás: **`FT_BACKUP_RESTORE_BUCKET_KEEP=1`** (`backup.env`): az `objects-drop` a vödröt megtartja, csak kiüríti (`rclone delete --rmdirs`), így a próba a már stabil vödröt használja; a megtartott vödörrel az első futás végigment. Az első használat előtt a vödröt egyszer létre kell hozni és néhány percet várni (`rclone mkdir`, vagy az első sikertelen próba). `FT_BACKUP_S3_RETRIES=8` (alapból 2) a szolgáltatói ingadozás ellen.
- **Object Lock:** a mentési vödörben **nincs** (`ObjectLockConfigurationNotFoundError`), a verziózás is kikapcsolt. A Hetzner az object lockot csak a vödör létrehozásakor engedi; a zsarolóvírus elleni védelemhez új vödör kell (a megőrzés `prune`-ja és a zár megtartási ideje összehangolandó). Pilot alatt tudatosan elfogadott eltérés (Tulajdonos).
- **Nincs kipróbálva:** az offline helyreállító kulccsal való visszaállítás (`FT_BACKUP_IDENTITY_FILE=<offline> ft-backup restore latest --target offline`), PITR `--until` időponttal, nagy adat, a kulcsok szétválasztása (az alkalmazás- és a mentési kulcs ugyanabban a Hetzner-projektben van, lásd [`operations/go-live-checklist.md`](operations/go-live-checklist.md)).

## 9. Nyitott

- Objektumtár: inkrementális, tartalom-címzett tárolás nagy méretnél; vagy a szolgáltató saját replikációja és verziózása.
- A `compose.prod.yaml` MariaDB-je most `--innodb-buffer-pool-size=${DB_INNODB_BUFFER_POOL_SIZE:-5G}` (a load-test 6 vCPU / 12 GB-os szintje), a visszaállítási példány `${FT_RESTORE_BUFFER_POOL_SIZE:-1G}`, hogy a próba az éles mellett elférjen. A redo log mérete (a load-testben 1 GiB) még alapértelmezett; a hatást valódi gépen mérni kell.
- A binlog-lejátszás gyorsítása a célpéldányon (pl. `--innodb-flush-log-at-trx-commit=2` a `restore.override.yaml`-ban, mert a cél eldobható); nincs kipróbálva, ezért nincs bekapcsolva.
- A mentés a kassza írási sebességét a mérés alatt 31–55%-kal csökkentette (2 zstd-szál, 4 író, közös gép). Élesben ezért a napi mentés éjjel fut; a telepítés előtti mentés idejére az írás lassul. Az `ionice`/`nice` a systemd-egységben van, a hatása nincs mérve.
- Az 5. pont lépéseinek kipróbálása és egy `ft-backup promote` parancs mérlegelése (csak kifejezett megerősítéssel).
- Az eszköz-image a kiadási workflow-ba (GHCR, aláírás), a `deploy.env`-ben digestre rögzítve.
- A riasztás (`backup`, `binlog`, `drill`) és az admin rendszerállapot „Mentések” kártyája megvan; a `FT_BACKUP_DRILL_DIR` próbajelentéseit az admin felület még nem mutatja.
- A hézagok, a PR-terv és az Owner-döntések: [`operations/backup-gap-analysis.md`](operations/backup-gap-analysis.md), [`operations/backup-owner-decisions.md`](operations/backup-owner-decisions.md).
- A 0.12 telepítőben ugyanaz a versenyhelyzet lehet, mint amit a visszaállításnál láttam (a `web-<szín>` nginx-e az `app` előtt indul, és „host not found in upstream app” hibával újraindul); a telepítő e2e-je ezt nem mutatta, a visszaállítás most sorban indítja őket.

## 10. A terv 0.13-as „Kész, ha” javaslata (a definition-of-done 6. pontja szerint)

A mostani javaslat (`docs/definition-of-done.md` 6. pont): „a mentésből visszaállított rendszer darabszámai egyeznek, az idő rögzítve”. Pontosítva, elfogadási feltételekkel:

Ellenőrzőlista (infrastruktúra, a 4. pont szerint), mindegyik igen/nem:

| # | Feltétel | Ellenőrzi | Bizonyíték most |
|---|---|---|---|
| 1 | Minden telepítés előtt titkosított teljes mentés (adatbázis és objektumtár) kerül a külső helyre; ha nem sikerül, a telepítés `refused`, az új szín nem indul | Teszt (bats), Kézi (e2e) | 5b, 5c; `ft-backup.bats` |
| 2 | A binlog legfeljebb 5 percenként a külső helyre kerül, ellenőrzőösszeggel | Kézi | `binlog-ship`, 1c, 2; a timer valódi gépen: **nincs** |
| 3 | A legutóbbi mentés egy eldobható példányba visszaáll; a táblák mind megvannak, a sorszámok rögzítve, az ellenőrző lekérdezések 0-t adnak, a `/health/ready` és a `ft:smoke` sikeres; az idő a naplóban | Kézi (`ft-backup drill`) | 8 |
| 4 | A visszaállítás az élest nem módosítja (külön projekt, volume, bucket; az éles projekt nevére megtagad) | Teszt, Kézi | 1c; `restore.bats` |
| 5 | Írás közben készült mentés visszaállítva konzisztens (a tranzakciós invariánsok 0 hibát adnak), és a binlog lejátszása után az éles táblákkal ellenőrzőösszegre egyezik | Kézi | 1b, 1c |
| 6 | Egy adott UTC-időpontra visszaállítva az az előtti állapot jön vissza, a későbbi nem | Kézi | 2 |
| 7 | Sérült mentés, rossz kulcs és hézagos binlog-lánc esetén a visszaállítás megtagad (3) | Teszt, Kézi | 3a, 3b, 4a; `restore.bats` |
| 8 | A megőrzés 7 napi, 4 heti és 12 havi mentést tart meg, a többit és a már nem szükséges binlogot törli; olvashatatlan lista esetén semmit | Teszt, Kézi | 6; `retention.bats` |
| 9 | Az offline kulccsal is visszaállítható; titkos kulcs nincs a tárban és a naplóban | Kézi | 4a, 4b |
| 10 | **Az első éles telepítés előtt** a fenti 3. pont a valódi VPS-en, a valódi külső helyre lefutott, és az idő a `docs/backup.md`-ben; utána havonta (a próba eredménye a `backup.log`-ban) | Kézi | **nincs még** (nincs VPS és S3) |

Feltevés (Zsolt döntése kell): az RPO-cél ≤ 5 perc és az RTO-cél ≤ 30 perc (25 GiB-nál, PITR-rel) elfogadható-e; a próba eredménye kerüljön-e riasztásba és az admin felületre már az 1. szakaszban.
