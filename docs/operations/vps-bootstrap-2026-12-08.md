# VPS-bootstrap jegyzőkönyv, 2026-12-08

Ez az első valódi gépen lefuttatott gazdagép-előkészítés naplója. Titok, kulcs és jelszó nincs benne; a gép címe nyilvános IP.

## Gép

| Elem | Érték |
|---|---|
| Hostname | `vendolum` |
| Cím | `213.182.213.208` (IPv4; globális IPv6 nincs, csak link-local) |
| Disztribúció, kernel | Ubuntu 26.04.1 LTS (`resolute`), kernel 7.0.0-44, a frissítés után 7.0.0-48 |
| CPU, memória, lemez | 8 vCPU (AMD EPYC-Rome, 1 szál/mag), 15 986 MB, 310 GB `ext4` (`/`), swap nincs |
| systemd, bash, OpenSSL | 259, 5.3.9, 3.5.5 |
| cgroup | v2 (`cgroup2fs`) |
| Kiindulás | üres gép; nyitott port: 22 és a szolgáltatói Zabbix-ügynök (10050); nem volt tűzfal, Docker, fail2ban; az SSH jelszavas belépést is engedett (`50-cloud-init.conf`); a naplóban már 200 feletti sikertelen SSH-próbálkozás |

## Lépések és eredmények

| # | Lépés | Eredmény |
|---|---|---|
| 1 | Csak olvasó leltár (eszközök, sshd, időszinkron, apt-források, portok) | rendben; hiányzott: `docker`, `fail2ban`, `age`, `cosign`; megvolt: `jq`, `flock`, `dig`, `ufw`, `chrony`, `unattended-upgrades` |
| 2 | `apt-get update`, `upgrade`, alapcsomagok | sikeres, 19 frissítés |
| 3 | SSH-keményítés: `/etc/ssh/sshd_config.d/00-fountaintrade-hardening.conf` | `sshd -t` rendben, `reload`; **új kulcsos munkamenet sikeres**, jelszavas belépés `Permission denied (publickey)`; `passwordauthentication no`, `permitrootlogin prohibit-password` |
| 4 | `ufw`: bejövő tiltva, 22, 80, 443 engedve, a 10050 csak a szolgáltató Zabbix-szerveréről | aktív, rendszerindításkor is; az SSH új munkamenettel továbbra is elérhető |
| 5 | `fail2ban` `sshd` jail (`backend = systemd`) | aktív; a bekapcsoláskor már 3 címet kitiltott |
| 6 | Automatikus biztonsági frissítés | az `unattended-upgrades` eleve engedélyezett; `--dry-run` hibátlan |
| 7 | Docker: hivatalos csomagtár, ujjlenyomat-ellenőrzés (`9DC8…CD88`), `resolute` | Docker 29.10.1, Compose 5.8.1, cgroup v2, `systemd` cgroup-meghajtó, `overlayfs` tároló; `docker run hello-world` a `ufw` alatt sikeres; `docker` engedélyezett |
| 8 | Projektfájlok (`compose.prod.yaml`, `ops/`) a `main` egy rögzített commitjából `git archive`-val az `/opt/fountaintrade` alá (nincs git-tár, nincs token a gépen) | a végrehajtási jogok megmaradtak |
| 9 | `ft-bootstrap preflight` | első futás `0 failed`; a `deploy.env` létrejötte után `cosign is missing but FT_COSIGN_VERIFY=1` (várt), `cosign` 2.6.2 az Ubuntu-archívumból, utána `0 failed, 0 warnings` |
| 10 | `ft-bootstrap install --no-enable` (TLS nélkül) | könyvtárak, konfigurációk a mintákból, 9 egység, 7 parancs linkelve, logrotate; `systemd-analyze verify` az egységekre hibátlan |
| 11 | `deploy.env`: a `OWNER` helyőrző cseréje | egy túl tág `sed` a `FT_REQUEST_OWNER` kulcsot is átírta; azonnal észrevettem és javítottam, a végső fájl egyezik a minta pontos cseréjével |
| 12 | `ft-monitor check` a még nem létező stacken | a várt eredmény: `application crit`, `backup crit`, `binlog crit`, `disk ok`; a figyelő valódi gépen fut |
| 13 | `apt full-upgrade`, `autoremove`, újraindítás (kernel 7.0.0-48) | a gép ~30 s alatt visszajött; az `ssh`, `fail2ban`, `ufw`, `docker`, `chrony`, `unattended-upgrades` és a Zabbix-ügynök aktív; a `ufw` szabályai megmaradtak; preflight `0 failed` |
| 14 | Kívülről, a fejlesztői gépről TCP-kapcsolat a 22, 80, 443, 3306, 6379, 10050 portra | csak a 22 nyílt; a 80 és a 443 azért „zárt/szűrt”, mert még semmi nem figyel rajtuk (nem a tűzfal bizonyítéka) |
| 15 | DNS: `vendolum.com` A-rekord a VPS címére (DNS only, nincs proxy), a Tulajdonos vette fel | a `getent hosts vendolum.com` a VPS címét adja |
| 16 | `ft-tls issue` **standalone** módban (`FT_TLS_MODE=standalone`, certbot `--standalone --preferred-challenges http`, Docker, a 80-as port a futás idejére), először staging, majd éles Let's Encrypt; kapcsolattartó: `contact@vendolum.com` | a staging és az éles kibocsátás sikeres, `CN=vendolum.com`, a lánc `openssl verify`-jal rendben, a `privkey.pem` 0600, a `fullchain.pem` 0644, `root`; a 80-as port a futás után zárt |
| 17 | `ft-tls renew` (nem esedékes), `certbot renew --dry-run --standalone`, `ft-tls-renew.timer` engedélyezése és kézi indítás | sikeres; a timer aktív (a következő futás 03:17 UTC körül) |
| 18 | Második CI-futtató (`vendolum-docker-1`) az `ops/ci-runner` szerint, nem root `ftci` felhasználóval, cpuset `2-7`, 12 GiB (`docs/ci-runner.md`) | a terheléses mérés alatt leállítva, utána online; **a go-live előtt el kell távolítani** (`docs/operations/go-live-checklist.md` 2. pont) |

## Eltérések és tanulságok (Ubuntu 26.04)

1. **Az `sshd` az első egyező értéket használja**, és a `50-cloud-init.conf` jelszavas belépést engedett: a keményítő fájl neve `00-`-val kell kezdődjön ([`install.md`](install.md) 2.1).
2. **Van hivatalos Docker-csomag a 26.04-hez** (`resolute`), nem kellett a `noble` csomagtárra visszaesni.
3. **`cosign` az Ubuntu-archívumban van** (2.6.2; a verziósor `devel`-t jelez). Az `ft-deploy` cosign-ellenőrzése ezzel még **nincs kipróbálva**, mert nincs aláírt kiadás.
4. **Nincs `auth.log`**, a `fail2ban`-nak `backend = systemd` kell.
5. **Hiba az `ft-bootstrap status`-ban** (a valódi `systemctl is-enabled` a `disabled` állapotot kiírja és 1-es kóddal lép ki, a szkript még egyszer kiírta): javítva, bats-teszttel (`status prints a disabled unit once…`).
6. A `deploy.env` cseréjénél a `s/OWNER/…/g` veszélyes (lásd a 11. lépést); a leírás pontos mintákat kér.
7. Az `ft-bootstrap` `check_os` az `ubuntu` azonosítóra nem figyelmeztet, az új 26.04 verziószámra sem; a disztribúció-ellenőrzés nem verziófüggő.

## Ami nem történt meg, és miért

- **`ft-bootstrap secrets`, a kulcspárok, a mentés** nem fut: az `APP_KEY` őrzési helye (jelszókezelő) és a külső S3 nincs eldöntve; a `secrets` az értékeket sehol sem írja ki, ezért a Tulajdonosnak kell biztonságosan kimásolnia.
- **Időzítők és ügynök nincs engedélyezve** (`--no-enable`): stack és konfiguráció nélkül csak hibát jeleznének.
- **TLS az edge-en át**: a tanúsítvány megvan (15–17. lépés), de az `ft-tls enable` és a webroot mód valódi edge-dzsel nincs kipróbálva (az edge a kiadással jön); az átállás menete a go-live ellenőrzőlistában.
- **Szívverés-ping** (`FT_MONITOR_PING_URL_FILE`): a szolgáltató nincs kiválasztva.
- **A szolgáltatói Zabbix-ügynök** érintetlen, és a 10050 csak a szervere felől érhető el.
- **Nem hajtottam végre destruktív műveletet** (a gép üres volt, nem formáztam, nem töröltem adatot).

## Terheléses teszt

A mérés eredménye külön jegyzőkönyvben van: [`load-test-result-2026-12-08.md`](load-test-result-2026-12-08.md) (a `perf/heavy-request-limit` PR-ban); ez a lap csak a bootstrapet rögzíti.
