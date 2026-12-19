# Pilot telepítési ellenőrzőlista (belső pilot, production-first)

Állapot: 2026-12-05, dokumentáció. A lista a repóban **ténylegesen létező** parancsokra és szkriptekre épül (neveik ellenőrizve a kódban, a skillekben és a `docs/` alatt). Amit nem tudtam igazolni, az **ellenőrizendő**. A lista **valódi VPS-en nincs végigjátszva**; a telepítő és a mentés eddig csak a helyi, VPS-t szimuláló környezetben futott (`deploy.md` 6. pont, `backup.md` 8. pont).

Forrás: a terv 26. pontja (production-first, kompenzáló intézkedések), a Definition of done ([`definition-of-done.md`](definition-of-done.md), 3. pont: kiadás), [`deploy.md`](deploy.md), [`backup.md`](backup.md), [`app-key-rotation.md`](app-key-rotation.md), az `ft-feature-flags` és az `ft-security` skill. Az első éles telepítés után minden változás image-csere, soha nem újratelepítés (terv 26. pont, 1. intézkedés).

## 0. Felelősök (a terv 20. pontja és a DoD szerint)

| Terület | Felelős |
|---|---|
| Döntések és jóváhagyások: hosting és S3-szolgáltató, flag bekapcsolása, NAV-lépések, DoD-eltérés, offline kulcsok | **Tulajdonos (Zsolt)** |
| Telepítő, mentés, CI, runner, monitoring, `compose.prod.yaml` | **DevOps és kiadás** ügynök |
| Szerződések, `ModuleManager`, Core (flag-rendszer, jogosultság), `compose.prod.yaml` változása a modulhatárokat érintően | **Architekt** / **Core** ügynök |
| NAV (Online Számla, eNyugta), Invoicing | **Invoicing** ügynök |
| Átnézés beolvasztás és kiadás előtt: elkülönítés, jogosultság, `ft-security`, valódi tesztek | **QA és biztonság** ügynök (nem az, amelyik a változást írta; `code-review` és `security-review` skill) |

## 1. Kiadás előtt (a DoD 3. pontja)

- [ ] **R1** A kiadandó commit `CI Gate`-je zöld, a kiadás `main`-ről, taggal készül (a belső pilotnak `2.0.0-alpha.N`, a terv 25. G pontja szerint); `docker compose run --rm ci` helyben zöld.
- [ ] **R4** Kiadási jegyzet: modulonként a `CHANGELOG.md`-ből, a migrációk listájával, a bekapcsolható flagekkel (4. pont) és az ismert hibákkal.
- [ ] **R5** A kiadás szerepel a manifestben: `php artisan ft:release:manifest <X.Y.Z> --check`. Az előző kiadás az új sémán fut (`compat` job; worktree-ben `bash scripts/ci-compat.sh`).
- [ ] **R6** Visszaállítási terv megvan (8. pont); az automatikus visszalépés szándékosan hibás image-dzsel ki van próbálva (a szimulációban igen, valódi VPS-en nem).
- [ ] **R3** Ha teljesítményt érintő rész változott: terheléses teszt ([`load-test.md`](load-test.md)); a belső pilot méretén a mérést a valódi VPS-en meg kell ismételni (terv 11. pont, `load-test.md`).
- [ ] QA és biztonság átnézés megtörtént, a megállapítások a PR-ben vannak.
- [ ] **Image-kiadás.** A `.github/workflows/release.yml` (GHCR-re töltés, cosign-aláírás, SBOM, GitHub Release) elkészült, de **GitHubon még nem futott** (`release-process.md` 9. pont). Az első kiadás (`v2.0.0`) a `release-process.md` 5. pontjának ellenőrzőlistája szerint megy; a modulok changelogjaiban a „fejlesztés alatt” jelölést a kiadási PR-nak el kell távolítania. **Ellenőrizendő** a kiadás után: Release, `cosign verify`, image-címkék.

## 2. Gazdagép és környezet

- [ ] VPS: Hostman (döntve, [`operations/owner-decisions.md`](operations/owner-decisions.md) D11; a terv Contabót írt), a csomag méretét az átvételi jegyzőkönyv rögzíti (a terv javaslata a belső pilotra és stagingre 4 vCPU / 8 GB, 17. pont, 9. döntés); Docker Engine és compose plugin, bash 5, `jq`, `flock`, `gzip` (`deploy.md` 3. pont).
- [ ] A tár `compose.prod.yaml`-ja és `ops/deploy` mappája a `FT_PROJECT_DIR`-ben (alapból `/opt/fountaintrade`).
- [ ] `/etc/fountaintrade/deploy.env` az `ops/deploy/deploy.env.example` alapján (repository, cosign, időzítések, `FT_BACKUP_*`).
- [ ] `/etc/fountaintrade/app.env`, `chmod 600`, root tulajdon. **Csak a változó neve szerepel itt, érték soha a tárban, a naplóban vagy a jelentésben.**

| Kötelező (a `compose.prod.yaml` hibával áll meg nélküle) | Megjegyzés |
|---|---|
| `APP_KEY`, `APP_URL` | a kulcs offline példánya a jelszókezelőben (`app-key-rotation.md` 3. pont) |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD` | |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT` | a szolgáltatott S3 (a szolgáltató még nincs kiválasztva); `AWS_USE_PATH_STYLE_ENDPOINT`, `AWS_URL` opcionális; az alkalmazás-fájlok vödre **privát** és **külön kulccsal** van, nem a mentés vödre és kulcsa; ideiglenesen Hetzner, átbillentés és visszagörgetés: [`operations/app-storage-runbook.md`](operations/app-storage-runbook.md) |

| Opcionális, de a pilothoz döntendő | Megjegyzés |
|---|---|
| `PLATFORM_ADMINS` | az `/admin` felület e-mail-címei; megerősített e-mail és 2FA kell |
| `BILLING_IDENTITY_KEY` | a próba egyszeri használatát védő HMAC kulcsa (véletlen, hosszú; **nem** az `APP_KEY`, nem forgatható próba-adat elvesztése nélkül); a `billing.trial` bekapcsolása előtt kötelező, kulcs nélkül nem indul próba |
| `MAIL_MAILER` (alapból `smtp`), `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | a meghívó-levél szinkron megy ki: SMTP nélkül a meghívó nem küldhető (4. pont) |
| `MAIL_MAILER=resend`, `RESEND_API_KEY` (titok), `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` (alapból `Vendolum`) | a Resend API-s levélküldés; a kulcsot a Tulajdonos adja, az `app.env`-be (`0600`) kerül; a feladó-domain DNS-e és a hibakezelés: [`operations/email.md`](operations/email.md) |
| `HEALTH_TOKEN`, `HTTP_PORT`, `LOG_LEVEL` (alapból `warning`), `DEPLOY_CRITICAL_QUEUES`, `QUEUE_WORKERS` (worker-folyamatok), `QUEUE_WORKER_TRIES`/`MAX_TIME`/`TIMEOUT`/`SLEEP`, `REDIS_QUEUE_RETRY_AFTER` (alap 3900, a leghosszabb feladat-időkorlát fölött kell maradjon; az `ft:preflight` ellenőrzi)/`RESPAWN_DELAY`/`MIN_UPTIME`/`MAX_FAST_FAILURES` és `QUEUE_FAIRNESS_*` (bérlőnkénti korlátok; a teljes lista és az alapértékek: `docs/scaling.md`), `DB_INNODB_BUFFER_POOL_SIZE`, `DB_BINLOG_EXPIRE_SECONDS` | |
| `NAV_BASE_URL` (alapból a NAV teszt), `NAV_LOGIN`, `NAV_PASSWORD`, `NAV_SIGNING_KEY`, `NAV_TAX_NUMBER` | platformszintű NAV-adatok; **élesre nem állítandó** (5. pont) |
| `INVOICING_BILLINGO_ISSUANCE_ENABLED` (alapból `false`) | a Billingo-számlakiállítás kapcsolója; a pilot számlakiállítás nélkül indul, **a pilotban nem állítandó BE**; bekapcsolni csak a Tulajdonos tudja a [`operations/go-live-checklist.md`](operations/go-live-checklist.md) 6b. pontja szerint |

- [x] **Átadva a `compose.prod.yaml`-ban** (R8): `APP_PREVIOUS_KEYS` (alapból üres) és `PASSKEYS_USER_HANDLE_SECRET` (alapból az `APP_KEY`). Az `ft-bootstrap secrets` az induló `APP_KEY` értékére rögzíti a passkey-titkot, így a későbbi kulcsrotáció nem érvényteleníti a passkey-eket. A `TRUSTED_PROXIES` és a `HEALTH_ALLOWED_NETWORKS` továbbra sincs átadva; az alapértékük a magánhálózatok (`config/health.php`). **Ellenőrizendő**, hogy az edge mögötti topológiában ez elég-e.
- [ ] `mkdir -p /var/lib/fountaintrade/backups && chmod 700 /var/lib/fountaintrade`.
- [ ] Privát registrynél a GHCR olvasási tokenje (`read:packages`) a `/etc/fountaintrade/ghcr-read.token` fájlban (`0600`, root): az `ft-deploy` ebből jelentkezik be (`docs/deploy.md`, „Tokenek a gazdagépen”).
- [ ] **TLS és DNS:** az edge alapból csak HTTP-t szolgál (`ops/deploy/edge/nginx.conf`); a TLS-lezárás (`nginx-tls.conf`), a kibocsátás és megújítás (`ops/vps/ft-tls`), a HSTS és a visszagörgetés elkészült és helyben tesztelt, **valódi CA-val, DNS-sel és böngészővel nincs kipróbálva** ([`operations/tls.md`](operations/tls.md), átvétel: S1–S9). A telepítés teljes menete: [`operations/install.md`](operations/install.md); az átvételi lista: [`operations/vps-acceptance.md`](operations/vps-acceptance.md).

## 3. Telepítés, migrációk

- [ ] `ft-deploy install <verzió>` (egyszer fut; a második megtagad, `deploy.md` 2. pont). Utána `ft-deploy status`.
- [ ] Az install az `ft:migrate` expand fázisát futtatja (csak bővítő migráció; destruktív változásnál megtagad, kilépési kód 3). Üres adatbázison a jelölt contract-migrációk is lefutnak. A `ft:migrate` az expand lépései közt futtatja a `ft:plans:seed` és a `ft:permissions:sync` parancsot (Core, `deploy.expand_commands`). A `ft:reference:seed` (országok, ÁFA-kulcsok) a Core `deploy.expand_commands` listáján van, így az install és minden frissítés lefuttatja (idempotens, `updateOrCreate`); a `2.0.0-alpha.1`-ben még nem volt rajta, ott kézzel kellett: `php artisan ft:reference:seed --no-interaction` az aktív szín konténerében. Ellenőrzés: a `ft:preflight` `reference-data` sora.
- [ ] Frissítés: `ft-deploy deploy <verzió>` (előellenőrzés, mentés, kék-zöld átváltás, megfigyelés, contract fázis a `deploy.md` 7. pontja szerint; automatikus visszalépés). Destruktív változás csak a contract mappában, `#[UnusedSince]` jelöléssel, két kiadás után (`ft-migrations` skill).
- [ ] Az első telepítés után: `/health/live` és `/health/ready` 200 az edge-en belülről; `ft:smoke` (a telepítő futtatja). A `/health/*` kívülről 403/404.
- [ ] Az első fiók: regisztráció, e-mail megerősítése, a Tulajdonos 2FA bekapcsolása (kötelező). A platform-admin e-mail a `PLATFORM_ADMINS`-ben; az `/admin` 2FA nélkül a fiók biztonsági oldalára irányít. A pilot bérlő csomagja és modulengedélyei az `/admin` felületen: hogy a pilot által használt modulok engedélyezettek-e, **ellenőrizendő**.

## 4. Feature flagek

A flag alapból **ki** van, az értéke futásidejű és környezetenkénti (az adatbázisban, `core_feature_flags`); a kód nem ad alapértéket (`ft-feature-flags`). A bekapcsolás a Tulajdonos külön döntése. Definiált flagek: `core.invitations`, `core.members`, `core.tenant-settings`, `core.audit-log`, `core.notifications`, `invoicing-billingo.provider`, `receipt-data.enyugta`, `receipt-data.enyugta-submission` (a `module.json` `features` kulcsai).

Parancs (az aktív szín `app` konténerében; a `<szín>` a `ft-deploy status` szerint): `docker compose -p fountaintrade -f compose.prod.yaml exec -T app-<szín> php artisan ft:flag:enable <flag> <hatókör> --by=<név> --reason="<ok>" --no-interaction`. A compose-hívás pontos alakja (profil, `--env-file`) **ellenőrizendő** a valódi VPS-en.

- A hatókör **kötelező**, pontosan egy: `--platform`, `--tenant=<id>` vagy `--user=<id>`; hatókör nélkül a parancs hibával áll le. A legszűkebb tárolt érték dönt: felhasználó → bérlő → platform → ki.
- **Kassza-munkamenetek (`cash-management.sessions`):** a Tulajdonos döntése szerint platformszinten alapból be van kapcsolva (a `features.platform_defaults` konfiguráció, Core): kézi lépés nincs. Ha nincs tárolt érték, a flag be van; a tárolt érték (`ft:flag:disable cash-management.sessions --platform`, vagy bérlői hatókörön) felülírja. A belépési pontokon a flag mellett a csomag (`cash-management` modul és `cash-management.sessions` jellemző) és a jogosultság is kell; a Cash modul (`cash-management`) csak az Üzlet és annál magasabb csomagban van (Kezdő, Start: nincs).
- **POS vevőkereső (`pos.customer-search`):** a Tulajdonos döntése szerint platformszinten alapból be van kapcsolva (`features.platform_defaults`): kézi lépés nincs. Kikapcsolás: `ft:flag:disable pos.customer-search --platform` (vagy bérlői hatókörön); ekkor az eladási oldal a korábbi, gombos vevőkeresésre esik vissza.
- **Beállítás-varázsló (`core.onboarding`):** alapból **ki** van kapcsolva; a platformszintű bekapcsolás tulajdonosi döntés (külön kérés, nincs a `features.platform_defaults` listán). Bekapcsolás: `ft:flag:enable core.onboarding <hatókör> --by=<név> --reason="…"` (a pilot bérlőn bérlői hatókörrel kezdve). Bekapcsolva minden munkaterületen, amelynek még vannak hátralévő lépései (a meglévőkön is), a beállításokat kezelni jogosult tag az első `/app` látogatásakor egyszer a `/app/setup` oldalra kerül (cégadatok, ország és időzóna, blokk vagy nyugta, számlázó-mód, első telephely); minden lépés kihagyható, később a Beállításokban módosítható, a varázsló sosem blokkol, az áttekintőn kártya mutatja a hátralévő lépéseket. A blokk/nyugta választás csak a felirat: a NAV felé semmit nem kapcsol be. Bekapcsolás előtt a varázsló böngészős végigjátszása szükséges új bérlővel (billentyűzet, mobil nézet), ami **még nem történt meg**.
- Lista: `php artisan ft:flag:list`. Kikapcsolás: `ft:flag:disable <flag> <hatókör>`. Minden változás `feature_flag.changed` naplóbejegyzést és audit eseményt ad.

### 4.1. `core.invitations` (a bekapcsolás a böngészős végigkattintás **után**)

A DoD szerint a meghívó felületet böngészőben végig kell játszani, mielőtt a flag platformszinten bekapcsol (`Core` nyitott feladat, döntve 2026-12-04). A helyi végigjátszás 2026-12-04/05-én megtörtént (a meghívók küldése, elfogadása, mobil nézet rendben; lásd az átadási naplót). Az éles pilot-környezetben, a valódi SMTP-vel ezt meg kell ismételni, a legszűkebb hatókörrel:

1. Előtte: a `/app/invitations` kikapcsolt flagnél 404 (a menüben nincs „Meghívók”).
2. `ft:flag:enable core.invitations --user=<a Tulajdonos azonosítója> --by=<név> --reason="pilot végigkattintás"`.
3. A Tulajdonos (2FA-val belépve, bérlő kiválasztva) megnyitja a **Meghívók** menüpontot (`/app/invitations`).
4. Meghívót küld egy próba-e-mail-címre, nem Tulajdonos szerepkörrel (az `owner` nem adható meghívóval, 422): **Meghívó küldése** → „Meghívó elküldve.”, a lista „Függőben” állapottal és lejárati dátummal mutatja.
5. A levél megérkezik (tárgy: „Meghívást kaptál a(z) … munkaterületre”, gomb: „Meghívó elfogadása”). Ha nem érkezik meg, a `MAIL_*` hibás: állj meg, ne kapcsold tovább.
6. Inkognitó ablakban a link (`/invitations/{token}`): új e-mail-címnél **Fiók létrehozása és csatlakozás**, meglévő fióknál **Bejelentkezés és elfogadás**. Elfogadás után a tag a bérlőben a megadott szerepkörrel van; a lista „Elfogadva”.
7. Tiltott esetek: másik fiókkal elfogadva a meghívó hibaoldalt ad (403, „másik e-mail-címre szól”); az már felhasznált link 410-et ad; a visszavont meghívó linkje sem fogadható el (**Visszavonás** gomb a listán). A lejárt meghívó (410) időállítás nélkül nem hívható elő: **ellenőrizendő**.
8. Jogosultság: a Pénztáros és a Könyvelő nem kapja meg a menüpontot, az útvonal 403 (`core.invitations.manage` csak a Tulajdonosnak és a Vezetőnek, `permissions.md`).
9. Mobil nézet (kb. 390 px): a lista és az űrlap használható.
10. Ha minden rendben: `ft:flag:enable core.invitations --platform --by=<név> --reason="pilot: meghívók engedélyezve (Zsolt, 2026-12-04)"`, majd `ft:flag:list` ellenőrzés. Ha bármi elbukik: `ft:flag:disable core.invitations --user=<id> --by=<név> --reason="…"`, és a hiba külön javítás.
11. A `core.members` és a `core.tenant-settings` bekapcsolása a felületük böngészős végigjátszása után, ugyanígy; utána a flagek törlése a `ft-feature-flags` „flag-adósság” lépései szerint (legkésőbb két kiadáson belül).

### 4.2. Egyéb flagek

- `receipt-data.enyugta`: bérlőnként, csak a NAV sandbox-lépésekhez (5. pont).
- `receipt-data.enyugta-submission`: bérlőnként, csak a kézi NAV sandbox-beküldési próbához (`docs/modules/ReceiptData/details.md`, „Kézi sandbox-próba”); a kimenő hívás csak a sandbox hosztra mehet.
- `invoicing-billingo.provider`: csak ha a pilot Billingót használ; a számlakiállítás itt fail-closed, a Billingo-teszt után kapcsolható (`docs/modules/InvoicingBillingo/`). **Ellenőrizendő**, hogy a pilot ezt igényli-e.

## 5. NAV: sandbox, az éles váltás feltételei, szoftverregisztráció

**Az eNyugta éles végpontja előkészített, de alapból tiltott** (2026-12-07): a `RECEIPT_DATA_PRODUCTION_ENABLED` (alapból `false`) és a `receipt-data.enyugta-production` flag együtt nyitja, külön éles hitelesítővel; a bekapcsolás külön tulajdonosi döntés, a lépések és a nyitott könyvelői kérdések: [`modules/ReceiptData/production-checklist.md`](modules/ReceiptData/production-checklist.md). A pilot ettől függetlenül sandboxban fut. Az eNyugta alap-URL-je a modulkonfigurációban sandbox (`modules/ReceiptData/config/receipt-data.php`: `sandbox_base_url`), az Online Számla token-cseréje a NAV tesztre mutat (`NAV_INCOMING_SANDBOX_URL`), a platformszintű `NAV_BASE_URL` alapértéke a NAV teszt. Éles nyugtaadat- és számlaadat-beküldés a NAV felé **nincs engedélyezve**; a nyugtaadat-beküldés kizárólag a sandboxba és a `receipt-data.enyugta-submission` flag mögött működik (`ReceiptData` szabályai). A pilot ezért **kizárólag sandboxban** fut (terv 26. pont, 6. intézkedés).

Az éles váltás feltételei (a terv, a DoD és a modulszabályok szerint; a lista nem végleges, a váltás **nincs megvalósítva**):

- [ ] a terv 5. és 9. szakaszának NAV-tesztjei zöldek, az átjárás igazolt (terv 26. pont, 6. intézkedés: „éles számla csak ezután”);
- [ ] az éles beküldés engedélyezve (a sandbox-beküldés, a bizonylatsorszám, az idempotens újrapróbálás és az éles végpont előkészítése kész, de kikapcsolt; a módosító adatszolgáltatás `/receipt/modify` még nincs; a POS-oldali készpénz-kerekítés megvalósítandó, `ReceiptData` szabályok);
- [ ] a Tulajdonos külön, dokumentált jóváhagyása (nem ügynöki döntés);
- [ ] bérlői éles NAV technikai felhasználó: `ft:receipt-data:production-credentials <tenant-id>` (külön, titkosított tár; a sandbox felhasználó éles kérésben nem használható);
- [ ] éles szoftverregisztráció a NAV éles oldalán: a mostani gomb csak a sandboxot éri el, **az éles regisztráció útja nincs megvalósítva**;
- [ ] a bekapcsolás flaggel, alapból kikapcsolva, külön lépésként (`ft-feature-flags`), a kulcsrotáció (`app-key-rotation.md`) és a hitelesítők cseréje utáni állapotban.

### 5.1. `register-software` (egyszeri sandbox-lépés)

Előfeltétel: a `receipt-data.enyugta` flag a pilot bérlőre be van kapcsolva (`ft:flag:enable receipt-data.enyugta --tenant=<id> …`), a bérlő magyar, a NAV technikai felhasználó mentve van, a felhasználónak megvan az `invoicing.invoices.manage` joga, és a Tulajdonos jóváhagyta a regisztrációt (az `ReceiptData` modul nyitott lépése: „a tulajdonos által jóváhagyott sandbox szoftverregisztráció”).

1. Az **NAV eNyugta** menüpontban (Invoicing oldalról is elérhető) **Referenciaadatok lekérése**: a sandbox ÁFA-kategóriái és a regisztrált szoftverek listája.
2. Ha a lista üres: **Vendolum regisztrálása a NAV sandboxban** (`settings/register-software`; a gomb előbb lekéri a listát, így nem küld duplikált `create` kérést). Siker: „A Vendolum nyugtakiállító szoftver regisztrálva van a NAV sandboxban.”, a lista egy elemet mutat.
3. A regisztráció írási művelet, a sandboxban valószínűleg **nem törölhető**; egyszer futtasd. A négy NAV-hívás `throttle:nav-sandbox` mögött van (felhasználónként 10 kérés/perc).
4. A bérlői ÁFA-megfeleltetés mentése (a lekért kategóriákhoz) ugyanitt; a napi összesítő előnézet nem küld adatot.
5. Hogy a regisztráció adószámonként vagy a szoftvernévre egyszer szükséges-e, **ellenőrizendő** (a 2026-12-05-i helyi kipróbálás: a regisztráció után 1 szoftver, `Vendolum`).

## 6. Mentés és visszaállítási próba (a 0.13, az első éles telepítés feltétele)

A részletek: [`backup.md`](backup.md) 3. pont. A lista:

- [ ] Eszköz-image: `docker build -t fountaintrade-backup-tools:1 /opt/fountaintrade/ops/backup/tools`.
- [ ] `/etc/fountaintrade/backup.env` (`chmod 600`) az `ops/backup/backup.env.example` alapján; a külső hely **más szolgáltató vagy más fiók**, mint az alkalmazás S3-ja.
- [ ] Kulcsok: `ft-backup keygen /etc/fountaintrade/backup-identity.txt`, egy offline kulcs, a két nyilvános kulcs a `/etc/fountaintrade/backup-recipients.txt`-be; aláírókulcs: `ft-backup signing-keygen /etc/fountaintrade/backup-signing.key`. A titkos kulcsok nem kerülnek a tárba vagy a naplóba.
- [ ] `ft-backup full`, `ft-backup binlog`, `ft-backup drill`: mindhárom 0; a `drill` ideje rögzítve (a terv RTO-célja ≤ 30 perc, RPO ≤ 5 perc; valódi VPS-en igazolatlan).
- [ ] Az offline kulccsal is sikeres a visszaállítás: `FT_BACKUP_IDENTITY_FILE=<offline fájl> ft-backup restore latest --target offline`.
- [ ] Az ütemezés (systemd timer vagy cron, `backup.md` 2. pont) bekapcsolva: napi `full` (02:30 UTC), 5 percenkénti `binlog`, havi `drill`; sikertelen futás **riasztása nincs bekötve** (lásd 7. pont).
- [ ] **Az `APP_KEY` és az `APP_PREVIOUS_KEYS` nincs a mentésben**: a kulcs-történet a jelszókezelőben a mentési kulcsokkal azonos gondossággal (`app-key-rotation.md` 9. pont). A `drill` a darabszámot ellenőrzi, a titkosított mezők visszafejthetőségét nem: a visszaállított példányon egy bérlő NAV-beállításának megnyitása kézi ellenőrzés.
- [ ] Objektumzár vagy verziózás a szolgáltatónál (zsarolóvírus ellen): **nincs kipróbálva** (`backup.md` 4. pont).

## 7. Monitoring és napló

- [ ] Alkalmazásnapló: `LOG_CHANNEL=stderr`, `LOG_LEVEL=warning`; a konténernaplók a Docker naplózóján át (a forgatás beállítása a gazdagépen: **ellenőrizendő**). A naplószűrő a `PASSWORD`, `SECRET`, `TOKEN`, `KEY`, `CREDENTIAL`, `DSN` nevű környezeti változók értékét kitakarja (`ft-security`).
- [ ] Telepítési napló: `/var/lib/fountaintrade/deploy.log` (soronként JSON; `result` sor: `success`, `rolled_back`, `refused`, `failed`, `rollback_failed`); mentési napló: `backup.log`.
- [ ] Állapot: `/health/live`, `/health/ready` (adatbázis, Redis, tároló, migrációk, sor); `ft:queue:idle`; `ft-deploy status`.
- [ ] **Nincs bekötve (nyitott):** riasztás sikertelen telepítésre és mentésre (`deploy.md` 3. pont, `backup.md` 9. pont), az admin felület „Mentések” oldala, a nyilvános állapotoldal, a hibafigyelés (Sentry vagy GlitchTip: a terv 11. pontjában szerepel, a repóban nincs bekötve). A belső pilot ideje alatt kézi, napi ellenőrzés kell: `ft-deploy status`, `ft-backup list`, a `deploy.log` és `backup.log` utolsó sora.

## 8. Biztonsági alapok (terv 0.10, `ft-security`, DoD P10)

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true` (a `compose.prod.yaml` rögzíti); production alatt a `ProductionConfigurationGuard` megakadályozza az indulást bekapcsolt debug módnál vagy nem biztonságos, illetve cross-site munkamenet-sütinél (`ProductionConfigurationGuardTest`).
- [ ] A titkok csak az `app.env`-ben és a jelszókezelőben vannak; a tárban, a naplóban, a PR-ben és az API-válaszban nincs (CI: `SourceHygieneTest`, `LogRedactionTest`).
- [ ] Hibaválasz: 5xx-nél nincs kivételüzenet, SQL vagy nyomkövetés (közös hibaoldal, `ErrorResponseTest`).
- [ ] CSRF, rate limit a belépésen, a kódon, a regisztráción és a meghívón (`CsrfProtectionTest`, `RateLimitTest`).
- [ ] A `/health/*` és az `/_edge/*` kívülről nem érhető el (`HEALTH_ALLOWED_NETWORKS`, `HEALTH_TOKEN`; az edge csak `127.0.0.1`-ről engedi).
- [ ] 2FA kötelező a Tulajdonosnak és a platform-adminnak.
- [ ] A bérlő-elkülönítés teszt zöld a kiadandó commiton (`CI Gate`); a külső rendszerek (NAV, Számlázz.hu, Billingo) tesztmódban (DoD F9).
- [ ] **Passkey azonosító rögzítése** és a kulcsrotáció előfeltételei: `app-key-rotation.md` 3. pont.
- [ ] Függőségi és image-biztonság: cosign-ellenőrzés (`FT_COSIGN_VERIFY=1`), SBOM; a kiadási workflow hiányában **nincs kipróbálva** (`deploy.md` 4. pont).

## 9. Visszaállási terv

| Helyzet | Lépés | Állapot |
|---|---|---|
| Hibás kiadás | automatikus visszalépés a telepítőben; kézi: `ft-deploy rollback [verzió]` (a visszalépési határnál régebbire soha) | szimulációban kipróbálva; valódi VPS-en nem |
| Hibás flag | `ft:flag:disable <flag> <hatókör> --reason="…"` (azonnali, a funkció útvonala 404) | kódban és tesztben igazolt; éles környezetben nincs |
| Elromlott adat | `ft-backup restore <id\|latest> [--until '…']` külön példányba; az átváltás kézi lépéssor (`backup.md` 5. pont) | a 5. pont lépései **nincsenek kipróbálva** |
| Kulcsprobléma | `app-key-rotation.md` 8. pont | nincs kipróbálva |
| Teljes leállás | az utolsó ellenőrzött mentés új gépre, az offline kulcsokkal és az `APP_KEY`-jel | nincs kipróbálva |

Az 1.x-es bolt a belső pilot ideje alatt az 1.x-en marad, amíg a 2.0 nem éri el a funkcióparitást; a két rendszer nem fut ugyanazon az adaton (terv 25. G pont).

## 10. Átadás

- [ ] A telepítés eredménye, az idők, a flagek állapota és a nyitott pontok az átadási naplóban (`ft-handoff`), a PR-leírás „mi nincs kipróbálva” szakaszával.
- [ ] A Tulajdonos jóváhagyása a 4. és 5. pont lépéseihez a PR-ben vagy az átadási naplóban, dátummal.
