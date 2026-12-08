# Első telepítés (VPS)

Az eszközök a `ops/vps/` alatt vannak (`ft-bootstrap`, `ft-tls`); a mögöttük álló telepítő, mentő és figyelő leírása a [`deploy.md`](../deploy.md), a [`backup.md`](../backup.md) és a [`monitoring.md`](../monitoring.md). **Egyik lépés sincs valódi VPS-en kipróbálva**; a kipróbálandó eredményeket a [`vps-acceptance.md`](vps-acceptance.md) listázza.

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
- `--no-enable`: az egységeket telepíti, de nem indítja. Érdemes az első futásnál használni, és a 6. pont után `systemctl enable --now …` vagy az `install` újrafuttatása (idempotens).
- Az indított mentési és figyelő egységek a 6–7. pont beállításáig hibával futnak; ez várt. Ha ez zavar, használd a `--no-enable` kapcsolót.
- Állapot: `ft-bootstrap status`.
- Frissítés egy kiadáshoz, amely a `compose.prod.yaml`-t vagy az `ops/`-t módosítja: `ft-bootstrap sync X.Y.Z` (előnézet), `ft-bootstrap sync X.Y.Z --apply` ([`routine.md`](routine.md) 4. pont). `--no-fetch` kihagyja a `git fetch --tags`-et, `--verify-tag` aláírt címkét követel (a címke-aláírás nincs bevezetve, ezért alapból ki van kapcsolva).

## 5. Titkok

```
ft-bootstrap secrets
```

Létrehozza az `/etc/fountaintrade/app.env` fájlt (`0600`, root), és **csak ha még nincs ilyen**: `APP_KEY`, `PASSKEYS_USER_HANDLE_SECRET` (az induló `APP_KEY` értéke, hogy a későbbi kulcsrotáció ne érvénytelenítse a passkey-eket), `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD`, `HEALTH_TOKEN`, `BILLING_IDENTITY_KEY` véletlen értéke. Az értékek **nem íródnak ki**. Az `APP_KEY`-t azonnal tedd a jelszókezelőbe: nélküle a titkosított adatok nem olvashatók, és a mentés nem tartalmazza ([`../app-key-rotation.md`](../app-key-rotation.md)).

Ezután add meg kézzel az üres változókat: `APP_URL` (a nyilvános HTTPS cím), `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT`, `PLATFORM_ADMINS`, és ha kell: `MAIL_*`, `AWS_USE_PATH_STYLE_ENDPOINT`. A teljes lista és a magyarázat: [`../pilot-install-checklist.md`](../pilot-install-checklist.md) 2. pont. Ellenőrzés:

```
ft-bootstrap check-env
```

Csak a **változó nevét** írja ki (érték soha), és hibával áll le, ha egy kötelező változó üres, az `app.env` nem `0600`, vagy a `deploy.env`-ben még az `OWNER` helyőrző áll.

## 6. `deploy.env`, mentés

1. `/etc/fountaintrade/deploy.env`: az `OWNER` cseréje a GitHub-tulajdonosra (`FT_APP_REPOSITORY`, `FT_WEB_REPOSITORY`, `FT_GITHUB_REPOSITORY`, `FT_COSIGN_ARGS`); a cosign-azonosság a `release.yml` címkére szóló útvonala ([`../release-process.md`](../release-process.md)). A GitHub-token fájlja: `FT_GITHUB_TOKEN_FILE` (`0600`; a kiadás-ellenőrzéshez).
2. A mentés ([`../backup.md`](../backup.md) 3. pont): a mentő-eszköz image (`docker build -t fountaintrade-backup-tools:1 /opt/fountaintrade/ops/backup/tools`), a `backup.env` kitöltése (külső hely, csak arra a bucketre szóló kulcspár), a kulcsok (`ft-backup keygen /etc/fountaintrade/backup-identity.txt`, egy offline kulcs, a két nyilvános kulcs a `backup-recipients.txt`-be; `ft-backup signing-keygen /etc/fountaintrade/backup-signing.key`), majd kézzel `ft-backup full`, `ft-backup binlog`, `ft-backup drill`: mindhárom 0 legyen, **mielőtt** az ütemezés élesedik.
3. Privát registrynél `docker login ghcr.io` olvasási jogú tokennel.

## 7. A frissítő kulcspár

Az admin felület az aláírt kéréseit a titkos kulccsal írja alá, az ügynök a nyilvános kulccsal ellenőrzi ([`../deploy.md`](../deploy.md) 9. pont): a `php artisan ft:updates:keygen --public-key-file=…` a titkos kulcsot `UPDATE_REQUEST_SIGNING_KEY=…` alakban egyszer írja ki, a nyilvános PEM-et fájlba. A titkos kulcs az `app.env`-be kerül (a jelentésbe és a naplóba nem), a nyilvános PEM az `/etc/fountaintrade/update-request.pub` (`0644`). A pontos parancsot a gazdagépen, a futtatott image-ből kell kiadni; a gazdagépen nincs PHP. **A parancs alakja a valódi gépen nincs kipróbálva**; kulcs nélkül az egy kattintásos frissítés kikapcsolva marad, az `ft-deploy` parancssora ettől függetlenül működik.

## 8. Első telepítés

```
ft-deploy install X.Y.Z
ft-deploy status
```

Az `install` egyszer fut, az expand fázisú migrációkat és a törzsadat-szinkront is lefuttatja (a részletek: [`../deploy.md`](../deploy.md) 3. pont és [`../pilot-install-checklist.md`](../pilot-install-checklist.md) 3. pont; a `ft:reference:seed` nincs a telepítő lépései közt, lásd ott). A művelet eredménye a `/var/lib/fountaintrade/deploy.log` `result` sora (`success`, `rolled_back`, `refused`, `failed`, `rollback_failed`).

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

**Nincs kipróbálva:** minden, ami valódi gépen vagy külső szolgáltatónál fut: a `preflight` Debian/Ubuntu gépen, a `systemctl enable` valódi systemd-vel, az egységek indulása és újraindulása, az `ft-deploy install` a GHCR-ből, a `git clone` privát tárból, a kulcspár generálása a VPS-en.
