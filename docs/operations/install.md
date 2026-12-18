# Első telepítés (VPS)

Az eszközök a `ops/vps/` alatt vannak (`ft-bootstrap`, `ft-tls`); a mögöttük álló telepítő, mentő és figyelő leírása a [`deploy.md`](../deploy.md), a [`backup.md`](../backup.md) és a [`monitoring.md`](../monitoring.md). **A 2., 4. és 6. pont egy része 2026-12-08-án egy valódi Ubuntu 26.04 VPS-en le lett futtatva** (2.1 pont, [`vps-bootstrap-2026-12-08.md`](vps-bootstrap-2026-12-08.md)); a többi lépés (titkok, mentés, `ft-deploy install`, TLS, riasztás) **nincs valódi VPS-en kipróbálva**. A kipróbálandó eredményeket a [`vps-acceptance.md`](vps-acceptance.md) listázza.

## 1. Előkészület (még nem a VPS-en)

- [ ] A VPS megrendelve (4 vCPU / 8 GB a belső pilotra), root vagy sudo-hozzáféréssel, SSH-kulccsal.
- [ ] A DNS-név (pl. `app.<domain>`) A (és ha van, AAAA) rekordja a VPS címére mutat; a TLS kiadásához kell (`tls.md`).
- [ ] A szolgáltatott S3 (alkalmazás-fájlok): bucket, hozzáférési kulcspár, végpont, régió.
- [ ] A külső mentési hely: **más szolgáltató vagy más fiók**, saját bucket, csak arra szóló kulcspár.
- [ ] A GitHub: olvasási jogú deploy kulcs vagy token a tárhoz és egy olvasási jogú token a GHCR-hez (`read:packages`). A tokenek nem kerülnek a tárba, a naplóba vagy a jelentésbe.
- [ ] A kiadás elkészült: a `vX.Y.Z` címke, a GHCR-ben az image-ek, a GitHub Release ([`release-process.md`](../release-process.md)). Az első kiadás a `release.yml` első valódi futása: a GitHubon még nem futott.
- [ ] SMTP-hozzáférés és a riasztási webhook URL-je (nem kötelező az indításhoz, de a pilothoz kell).

## 2. Gazdagép

A kézikönyv Debian vagy Ubuntu LTS rendszert feltételez; más disztribúció nincs kipróbálva (az `ft-bootstrap preflight` figyelmeztet).

1. Frissítés és csomagok: `apt-get update && apt-get -y upgrade`, majd `apt-get install -y git jq util-linux gzip openssl curl ca-certificates iproute2`.
2. Docker Engine és a compose plugin a Docker hivatalos csomagtárából (a kiadás és a verzió a jelentésben rögzítve). A `docker compose version` és a `docker info` legyen sikeres.
3. Ha a telepítő a cosign-ellenőrzést használja (`FT_COSIGN_VERIFY=1`, az alapérték): a `cosign` telepítése rögzített verzióval, a letöltés ellenőrzésével.
4. Idő: `timedatectl set-ntp true`; az aláírt frissítési kérések és a TLS az órára támaszkodik.
5. SSH: csak kulcsos belépés, root-jelszó tiltva.
6. Tűzfal: bejövő 22, 80 és 443. **A Docker a kitett portokat a gazdagép tűzfalszabályai mellett közvetlenül nyitja**: a `compose.prod.yaml` csak az edge 80-as és 443-as portját teszi ki, a MariaDB és a Redis nem érhető el kívülről. Ezt az átvételnél kívülről ellenőrizni kell (`vps-acceptance.md` H4).
7. Lemez: a `/var/lib/docker` és a `/var/lib/fountaintrade` ugyanazon a köteten van; legalább 20 GB szabad hely kell az induláshoz (a `preflight` ezt ellenőrzi), a mentések és a binlog a külső helyre mennek, de a helyi átmeneti másolat és az image-ek is helyet foglalnak.

### 2.1. Ubuntu 26.04 LTS: a valódi gépen kipróbált menet (2026-12-08)

Az alábbi parancsokat egy valódi VPS-en futtattuk (hostname `vendolum`, Ubuntu 26.04.1 LTS, kernel 7.0, 8 vCPU, 16 GB, 310 GB, cgroup v2, systemd 259, bash 5.3, OpenSSL 3.5); a részletes jegyzőkönyv: [`vps-bootstrap-2026-12-08.md`](vps-bootstrap-2026-12-08.md). Minden parancs rootként fut. A meglévő SSH-hozzáférést nem szabad elveszíteni: a kulcsos belépést **új munkamenettel** ellenőrizd, mielőtt a régit bezárod.

1. Csomagok: `export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a`, `apt-get update`, `apt-get -y -o Dpkg::Options::=--force-confold full-upgrade`, majd `apt-get install -y git jq util-linux gzip openssl curl ca-certificates iproute2 fail2ban bind9-dnsutils gnupg cosign tmux`. A `cosign` az Ubuntu-archívumban van (2.6.2), így az `apt` aláírása védi a letöltést. Ha a `/var/run/reboot-required` létezik: `systemctl reboot`, majd az SSH és a szolgáltatások ellenőrzése.
2. SSH: a drop-in fájl neve **`00-`-val kezdődjön**. Az Ubuntu 26.04 `/etc/ssh/sshd_config.d/50-cloud-init.conf` fájlja `PasswordAuthentication yes`-t állít, és az `sshd` az **első** egyező értéket használja, ezért egy később rendezett fájl hatástalan. A `/etc/ssh/sshd_config.d/00-fountaintrade-hardening.conf` tartalma: `PasswordAuthentication no`, `KbdInteractiveAuthentication no`, `PermitRootLogin prohibit-password`, `PubkeyAuthentication yes`, `MaxAuthTries 3`, `LoginGraceTime 30`, `X11Forwarding no`. Ellenőrzés: `sshd -t`, `systemctl reload ssh` (a unit neve `ssh`; a `ssh.socket` maszkolt), `sshd -T | grep -Ei 'passwordauthentication|permitrootlogin'`, majd egy **új** kulcsos munkamenet és egy jelszavas próba, amelynek vége `Permission denied (publickey)`.
3. Tűzfal (`ufw`, az Ubuntu-n telepítve, alapból inaktív): `ufw default deny incoming`, `ufw default allow outgoing`, `ufw allow 22/tcp`, `ufw allow 80/tcp`, `ufw allow 443/tcp`, `ufw --force enable`. Ha a szolgáltató Zabbix-ügynököt telepített (itt a 10050-es porton), ne töröld, hanem csak a szervere előtt nyisd: `ufw allow from <a szolgáltató Zabbix-szervere> to any port 10050 proto tcp` (a cím az ügynök `Server=` sorából olvasható). A konténerekből kifelé a Docker a `ufw` mellett is elér (kipróbálva). A Docker a publikált portokat a `ufw`-t megkerülve nyitja, ezért a `compose.prod.yaml` csak a 80-at és a 443-at publikálja.
4. `fail2ban`: `/etc/fail2ban/jail.d/fountaintrade.local` (`[DEFAULT]` alatt `backend = systemd`, `bantime = 1h`, `findtime = 10m`, `maxretry = 5`; `[sshd]` alatt `enabled = true`), `systemctl enable --now fail2ban`. Az Ubuntu 26.04-en nincs `auth.log`, ezért kell a `backend = systemd`.
5. Automatikus biztonsági frissítés: az `unattended-upgrades` telepítve és engedélyezve jön (`/etc/apt/apt.conf.d/20auto-upgrades`); a `unattended-upgrade --dry-run` ellenőrzi. A Docker saját csomagtára nincs az engedélyezett eredetek között, ezért a Docker frissítése szándékosan kézi (nincs váratlan démon-újraindítás).
6. Docker Engine a hivatalos csomagtárból: a kulcs a `https://download.docker.com/linux/ubuntu/gpg` címről az `/etc/apt/keyrings/docker.asc` fájlba, **az ujjlenyomat ellenőrzése** (`gpg --show-keys --with-colons`, várt: `9DC858229FC7DD38854AE2D88D81803C0EBFCD88`), `/etc/apt/sources.list.d/docker.sources` (`Types: deb`, `URIs: https://download.docker.com/linux/ubuntu`, `Suites: resolute`, `Components: stable`, `Signed-By: /etc/apt/keyrings/docker.asc`), majd `apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin` (itt: Docker 29.10.1, Compose 5.8.1). A 26.04-hez (`resolute`) van hivatalos csomag.
7. Projektfájlok, ha még nincs kiadási címke és nincs GitHub-hozzáférés a gépen: a fejlesztői gépről `git archive --format=tar <commit> compose.prod.yaml ops | ssh root@<gép> 'mkdir -p /opt/fountaintrade && tar -x -C /opt/fountaintrade'`. Ez **nem git-tár**; az `ft-bootstrap sync` ilyen mappán a GitHub-kiadás forrásarchívumából dolgozik (ellenőrzött commit és cosign-aláírás, mentés, módmegőrző csere; [`../deploy.md`](../deploy.md) 10. pont), `git clone` nem kell hozzá. A `.source-ref` és a `.source-commit` jelölőfájlt a sync írja; a legelső átálláshoz a 10. pont kézi lépései valók, amíg a gépen régi `ft-bootstrap` van.
8. `ft-bootstrap preflight` (várt: `preflight: 0 failed`), majd `ft-bootstrap install --no-enable` (a TLS-egységek nélkül, amíg a domain nincs meg). A `deploy.env`-ben az `OWNER` helyőrzőt **csak a pontos mintákban** cseréld (`ghcr.io/OWNER/`, `github.com/OWNER/`, `OWNER/fountaintrade`): egy mindent cserélő `s/OWNER/…/g` a `FT_REQUEST_OWNER` kulcsot is elrontja (ez meg is történt, és javítva lett).

## 3. Projektfájlok

A `compose.prod.yaml` és az `ops/` mappa kell a gazdagépen (az image-ek a GHCR-ből jönnek). Az `/opt/fountaintrade` alá, a kiadási címkére:

```
git clone --depth 1 --branch vX.Y.Z <tár-URL> /opt/fountaintrade
```

A tár privát, ezért az URL deploy kulcsot vagy tokent igényel (a token nem kerül a shell-előzménybe vagy a naplóba). Az alkalmazás kódja ettől még az image-ben van; a gazdagépen nem fut PHP, Composer vagy Node.

## 4. `ft-bootstrap`: előellenőrzés és telepítés

```
/opt/fountaintrade/ops/vps/ft-bootstrap preflight
/opt/fountaintrade/ops/vps/ft-bootstrap install --with-tls --dry-run
/opt/fountaintrade/ops/vps/ft-bootstrap install --with-tls
```

- `preflight` csak olvas: root, Linux és disztribúció, systemd, bash 5, a szükséges parancsok (`docker`, `jq`, `flock`, `gzip`, `openssl` 3.0+, `curl`, `sha256sum`), a compose plugin és a démon, a memória (figyelmeztet 7000 MB alatt), a szabad hely, a 80-as és 443-as port, az óra szinkronja, a projektfájlok. A hibás elem kilépési kódja 1; a figyelmeztetés nem állítja meg.
- `install` létrehozza a könyvtárakat (`/etc/fountaintrade` 0750, `/var/lib/fountaintrade` és `backups/` 0700), a hiányzó konfigurációs fájlokat a mintákból másolja (`deploy.env`, `backup.env`, `monitor.env`, `--with-tls` mellett `tls.env`; **meglévő fájlt soha nem ír felül**), a systemd-egységeket a `/etc/systemd/system/` alá teszi (a projekt útvonalát a `--project-dir` szerint átírva), a logrotate-szabályt a `/etc/logrotate.d/` alá, az `ft-*` parancsokat a `/usr/local/bin/` alá linkeli, majd `daemon-reload` és `enable --now`.
- Engedélyezett egységek: `ft-deploy-agent.service` (frissítő ügynök), `ft-monitor.timer` (percenként), `ft-backup-full.timer` (naponta 02:30 UTC), `ft-backup-binlog.timer` (5 percenként), `ft-backup-drill.timer` (minden hónap 1-jén 04:00 UTC), `--with-tls` mellett `ft-tls-renew.timer` (naponta kétszer).
- `--no-enable`: az egységeket telepíti, de nem indítja. Érdemes az első futásnál használni, és a 6. pont után `systemctl enable --now …` vagy az `install` újrafuttatása (idempotens). **A frissítő ügynök (`ft-deploy-agent.service`) is csak telepítve marad**: amíg nem indítod, a figyelő `no update agent heartbeat` figyelmeztet; az `ft-bootstrap status` és a `check-env` jelzi (`update agent: NOT RUNNING`), de semmit nem kapcsol be. A bekapcsolás lépései: [`../deploy.md`](../deploy.md) „A frissítő ügynök bekapcsolása”.
- Az indított mentési és figyelő egységek a 6–7. pont beállításáig hibával futnak; ez várt. Ha ez zavar, használd a `--no-enable` kapcsolót.
- Állapot: `ft-bootstrap status`.
- Frissítés egy kiadáshoz, amely a `compose.prod.yaml`-t vagy az `ops/`-t módosítja: `ft-bootstrap sync X.Y.Z` (előnézet), `ft-bootstrap sync X.Y.Z --apply` ([`routine.md`](routine.md) 4. pont). Git-klónon a címkét csekkeli ki (`--no-fetch` kihagyja a `git fetch --tags`-et, `--verify-tag` aláírt címkét követel; a címke-aláírás nincs bevezetve, ezért alapból ki van kapcsolva), egyébként a GitHub-kiadás forrásarchívumából dolgozik (`--source git|release`, `--diff`; [`../deploy.md`](../deploy.md) 10. pont).

## 5. Titkok

```
ft-bootstrap secrets
```

Létrehozza az `/etc/fountaintrade/app.env` fájlt (`0600`, root), és **csak ha még nincs ilyen**: `APP_KEY`, `PASSKEYS_USER_HANDLE_SECRET` (az induló `APP_KEY` értéke, hogy a későbbi kulcsrotáció ne érvénytelenítse a passkey-eket), `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD`, `HEALTH_TOKEN`, `BILLING_IDENTITY_KEY` véletlen értéke. Az értékek **nem íródnak ki**. A fizetési szolgáltatóhoz (`BILLING_PAYMENT_PROVIDER`, `BILLING_MODE`, `STRIPE_SECRET_KEY`, `BILLING_WEBHOOK_SECRETS`, `STRIPE_API_VERSION`) az `app.env`-be az owner írja az értékeket; hiányukban a Checkout zárva marad, a beállítás ellenőrzése: `php artisan ft:billing:payments:check` ([`../modules/Billing/details.md`](../modules/Billing/details.md) „Stripe adapter”). Az `APP_KEY`-t azonnal tedd a jelszókezelőbe: nélküle a titkosított adatok nem olvashatók, és a mentés nem tartalmazza ([`../app-key-rotation.md`](../app-key-rotation.md)).

Ezután add meg kézzel az üres változókat: `APP_URL` (a nyilvános HTTPS cím), `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT`, `PLATFORM_ADMINS`, és ha kell: `MAIL_*` (Resend esetén `MAIL_MAILER=resend` és `RESEND_API_KEY`, lásd [`email.md`](email.md)), `AWS_USE_PATH_STYLE_ENDPOINT` (az alkalmazás-fájlok vödre privát és külön kulccsal van, nem a mentés kulcsával: [`app-storage-runbook.md`](app-storage-runbook.md)). A teljes lista és a magyarázat: [`../pilot-install-checklist.md`](../pilot-install-checklist.md) 2. pont. Ellenőrzés:

```
ft-bootstrap check-env
```

Csak a **változó nevét** írja ki (érték soha), és hibával áll le, ha egy kötelező változó üres, az `app.env` nem `0600`, vagy a `deploy.env`-ben még az `OWNER` helyőrző áll.

## 6. `deploy.env`, mentés

1. `/etc/fountaintrade/deploy.env`: az `OWNER` cseréje a GitHub-tulajdonosra (`FT_APP_REPOSITORY`, `FT_WEB_REPOSITORY`, `FT_GITHUB_REPOSITORY`, `FT_COSIGN_ARGS`); a cosign-azonosság a `release.yml` címkére szóló útvonala ([`../release-process.md`](../release-process.md)). A GitHub-token fájlja: `FT_GITHUB_TOKEN_FILE` (`0600`; a kiadás-ellenőrzéshez).
2. A mentés ([`../backup.md`](../backup.md) 3. pont): a mentő-eszköz image (`docker build -t fountaintrade-backup-tools:1 /opt/fountaintrade/ops/backup/tools`), a `backup.env` kitöltése (külső hely, csak arra a bucketre szóló kulcspár), a kulcsok (`ft-backup keygen /etc/fountaintrade/backup-identity.txt`, egy offline kulcs, a két nyilvános kulcs a `backup-recipients.txt`-be; `ft-backup signing-keygen /etc/fountaintrade/backup-signing.key`), majd kézzel `ft-backup full`, `ft-backup binlog`, `ft-backup drill`: mindhárom 0 legyen, **mielőtt** az ütemezés élesedik.
3. Privát registrynél a GHCR olvasási tokenje a `/etc/fountaintrade/ghcr-read.token` fájlba (`0600`, root; az `ft-deploy` ebből maga jelentkezik be, kézi `docker login` nem kell), és a kiadás-ellenőrzéshez a `github-releases.token` (nyilvános tárnál nem kell): létrehozásuk és jogaik [`../deploy.md`](../deploy.md) „Tokenek a gazdagépen”.

## 7. A frissítő kulcspár

Az admin felület az aláírt kéréseit a titkos kulccsal írja alá, az ügynök a nyilvános kulccsal ellenőrzi ([`../deploy.md`](../deploy.md) 9. pont): a `php artisan ft:updates:keygen --public-key-file=…` a titkos kulcsot `UPDATE_REQUEST_SIGNING_KEY=…` alakban egyszer írja ki, a nyilvános PEM-et fájlba. A titkos kulcs az `app.env`-be kerül (a jelentésbe és a naplóba nem), a nyilvános PEM az `/etc/fountaintrade/update-request.pub` (`0644`). A pontos parancsot a gazdagépen, a futtatott image-ből kell kiadni; a gazdagépen nincs PHP. **A parancs alakja a valódi gépen nincs kipróbálva**; kulcs nélkül az egy kattintásos frissítés kikapcsolva marad, az `ft-deploy` parancssora ettől függetlenül működik.

## 8. Első telepítés

```
ft-deploy install X.Y.Z
ft-deploy status
```

Az `install` egyszer fut, az expand fázisú migrációkat és a törzsadat-szinkront is lefuttatja (a részletek: [`../deploy.md`](../deploy.md) 3. pont és [`../pilot-install-checklist.md`](../pilot-install-checklist.md) 3. pont; a `ft:reference:seed` a `2.0.0-alpha.2`-től a telepítő expand lépései közt van, az `alpha.1`-nél kézzel kellett). A művelet eredménye a `/var/lib/fountaintrade/deploy.log` `result` sora (`success`, `rolled_back`, `refused`, `failed`, `rollback_failed`).

Az első fiók, a Tulajdonos 2FA-ja, a bérlő és a flagek: [`../pilot-install-checklist.md`](../pilot-install-checklist.md) 3–4. pont.

## 9. TLS

[`tls.md`](tls.md). Az első kiadásnál az edge csak HTTP-t szolgál, amíg az `ft-tls enable` nem fut le.

## 10. Figyelés és riasztás

1. A webhook URL-je az `/etc/fountaintrade/alert-webhook.url` fájlba (`0600`).
2. Az `/etc/fountaintrade/monitor.env`: a `FT_ALERT_COMMAND` alapból az `ft-alert-webhook`; az `FT_MONITOR_HEALTH_TOKEN_FILE` a `HEALTH_TOKEN` tartalmú fájl (`0600`), ha az alkalmazás tokent kér; a tanúsítvány-ellenőrzést (`FT_MONITOR_CERT_FILE`) az `ft-tls enable` beállítja.
3. `ft-monitor check` (csak kiírás), majd a timer élesít: `systemctl enable --now ft-monitor.timer`. Az állapot: `ft-monitor status`, a nyilvános `/status` és `/status.json` a figyelő által írt fájlból jön.

A küszöbök és a riasztási szabályok: [`../monitoring.md`](../monitoring.md).

## 11. Átvétel

[`vps-acceptance.md`](vps-acceptance.md). Az üzemeltetés innentől: [`routine.md`](routine.md).

## Mi van kipróbálva és mi nincs

**Kipróbálva (helyben, Docker):** az `ft-bootstrap` és az `ft-tls` 45 bats-esete (`ops/vps/tests`; a `docker`, `systemctl` és `curl` csonkokkal, ideiglenes gyökérkönyvtárral), shellcheck; a `compose.prod.yaml` `docker compose config`-ja az új edge-mountokkal és az `APP_PREVIOUS_KEYS` / `PASSKEYS_USER_HANDLE_SECRET` átadással.

**Kipróbálva valódi gépen (2026-12-08, Ubuntu 26.04):** a `preflight` (0 hiba), az `install --no-enable`, az egységek `systemd-analyze verify`-ja, az `ft-monitor check`, az SSH-keményítés, a `ufw`, a `fail2ban`, a Docker telepítése és a `docker run`, az újraindítás utáni visszatérés.

**Nincs kipróbálva:** a `systemctl enable` és az egységek tényleges indulása valódi systemd-vel, az `ft-deploy install` a GHCR-ből, a `git clone` privát tárból, a kulcspár generálása a VPS-en, a `secrets`, a mentés, a TLS, a riasztás.
