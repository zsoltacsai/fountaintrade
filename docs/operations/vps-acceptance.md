# VPS-átvételi lista

Cél: a terv 7. szakasza („VPS-re telepíthető”) a valódi gépen igazolható legyen. A lista **minden olyan pontot** tartalmaz, amelyet a VPS-független munka során nem lehetett kipróbálni. Egy pont akkor „kész”, ha a parancs lefutott, az eredmény megfelel az elvártnak, és a bizonyíték (kimenet, időbélyeg, azonosító) a jegyzőkönyvbe került. A **titkok, tokenek és kulcsok értéke nem kerül a jegyzőkönyvbe**, csak a ténye.

Felelős a futtatásért: DevOps és kiadás ügynök vagy a Tulajdonos; az átvételt a Tulajdonos írja alá (a terv 20. pontja). Az 1. oszlop jelölése: **K** kötelező az éles indításhoz, **A** ajánlott, a pilot ideje alatt pótolható.

Jegyzőkönyv: dátum, gép (szolgáltató, méret, disztribúció), az `ft-deploy status` kimenete, a kiadás verziója, a futtató neve.

## H. Gazdagép

| # | | Ellenőrzés | Parancs | Elfogadott eredmény |
|---|---|---|---|---|
| H1 | K | Előellenőrzés | `ft-bootstrap preflight` | `preflight: 0 failed`; a figyelmeztetések (memória, port, disztribúció) megindokolva |
| H2 | K | Telepítés idempotens | `ft-bootstrap install --with-tls` kétszer | a második futás nem ír felül konfigurációt (`kept existing`), nincs hiba |
| H3 | K | Egységek | `ft-bootstrap status` | az ügynök, a figyelő és a három mentési időzítő `enabled` (és a TLS-időzítő, ha használt) |
| H4 | K | Kívülről csak a 80 és 443 érhető el | egy másik gépről: `nmap -Pn -p 22,80,443,3306,6379,8080,9000 <host>` | a 3306, 6379, 8080, 9000 zárt vagy szűrt; a Docker a tűzfalat megkerülheti, ezért kívülről kell mérni |
| H5 | K | Újraindulás | `reboot`, majd `docker ps`, `systemctl list-timers 'ft-*'`, `ft-deploy status` | a konténerek és az időzítők maguktól visszajönnek, az aktív szín változatlan |
| H6 | A | Idő | `timedatectl` | `System clock synchronized: yes` |

## T. Telepítés és frissítés

| # | | Ellenőrzés | Parancs | Elfogadott eredmény |
|---|---|---|---|---|
| T1 | K | A kiadás elérhető | a `vX.Y.Z` címkére a `release.yml` lefutott; `gh release view vX.Y.Z` | a Release, a `release-meta.json`, az SBOM-ok megvannak |
| T2 | K | Aláírás | `cosign verify` a `FT_COSIGN_ARGS` szerint az app és a web image-en | sikeres, az identitás a `release.yml` címkére szóló futása |
| T3 | K | Első telepítés | `ft-deploy install X.Y.Z`, `ft-deploy status` | `result: success`, az aktív szín és verzió helyes; a `deploy.log`-ban lépésenként idők |
| T4 | K | Állapotvégpontok | `docker exec fountaintrade-edge-1 wget -qO- http://127.0.0.1/health/ready` | 200, minden ellenőrzés `ok` |
| T5 | K | Kívülről a belső végpontok zártak | `curl -sk -o /dev/null -w '%{http_code}' https://<domain>/health/live` | 403 vagy 404 |
| T6 | K | Frissítés (kék-zöld) | egy újabb kiadás: `ft-deploy deploy X.Y.Z+1` forgalom alatt (egyszerű kérés-hurok: `while :; do curl -s -o /dev/null -w '%{http_code}\n' https://<domain>/login; sleep 0.5; done`) | nincs 5xx (a rövid átváltási ablakot rögzíteni), `result: success`, az inaktív szín a régi kiadás |
| T7 | K | Visszalépés | `ft-deploy rollback` | az előző kiadás aktív, `result: success` |
| T8 | K | **Automatikus visszalépés** hibás image-dzsel | egy szándékosan hibás (nem induló vagy `/health/ready`-n bukó) image-címkével `ft-deploy deploy <hibás>` | `result: rolled_back`, kilépési kód 1, az eredeti kiadás tovább kiszolgál, a kérés-hurokban nincs tartós hiba |
| T9 | K | Egy kattintásos frissítés | `/admin/updates`: ellenőrzés, majd telepítés jelszó-megerősítéssel | az oldal a folyamatot mutatja, az ügynök teljesíti, az audit-napló tartalmazza a kérést (`platform.update.deploy_requested`) |
| T10 | K | Az alkalmazás nem fér a Dockerhez | `docker exec <app-konténer> ls /var/run/docker.sock` | nincs ilyen fájl |
| T11 | K | A postaláda jogosultságai | `ls -ln /var/lib/fountaintrade/requests/inbox` és egy kérés létrejötte az admin felületről | az alkalmazás (`FT_REQUEST_OWNER`) írhat; a kérés megjelenik és feldolgozásra kerül |
| T12 | A | Elutasított kérések | egy lejárt vagy hibásan aláírt kérés kézzel a postaládába | az ügynök elutasítja, a `status/requests/<id>.json`-ban az ok, az alkalmazás nem indít telepítést |
| T13 | A | Kiadás-ellenőrzés | `ft-deploy check` és az admin oldal a közzétett kiadásokkal | a telepíthető kiadások listája egyezik a GitHub Release-ekkel |
| T14 | K | Karbantartási mód | `ft-deploy maintenance on`, majd böngészőből a főoldal és a kassza, `maintenance off` | 503 és a karbantartási oldal, `Retry-After`; a `/health/*` elérhető; a kikapcsolás után normál működés |
| T15 | K | Gazdagép-fájlok szinkronja | egy kiadás, amely a `compose.prod.yaml`-t módosítja: `ft-bootstrap sync X.Y.Z`, majd `--apply`, `ft-bootstrap status`, `ft-deploy deploy X.Y.Z` | az előnézet a változó fájlokat listázza, az `--apply` kicsekkeli a címkét (git-klónon), illetve mentéssel és ellenőrzéssel kicseréli a fájlokat a kiadási archívumból (git-klón nélkül, `docs/deploy.md` 10. pont) és idempotensen újratelepít, az ügynök újraindul és aktív, a telepítés az új `compose.prod.yaml`-lal sikeres; futó telepítés alatt az `--apply` megtagadva; sikertelen telepítés után ugyanaz a `sync X.Y.Z --apply` megismétli a telepítést (nem „nothing to apply”) |
| T16 | K | Gazdagép-fájlok szinkronja az admin felületről | `/admin/updates`, egy kiadás, amely a `compose.prod.yaml`-t módosítja: „Gazdagép-fájlok frissítése”, jelszó; közben `journalctl -u ft-deploy-agent -f` | a kérés `sync`, az eredmény `success` (vagy `busy`, ha fut telepítés), az ügynök `agent restarting` napló után újraindul és a szívverése visszatér; a gomb csak a gazdagép-fájlokat módosító kiadásnál látszik; a kérésben nincs titok (`/var/lib/fountaintrade/requests/processed/*.json`) |

## S. TLS

| # | | Ellenőrzés | Parancs | Elfogadott eredmény |
|---|---|---|---|---|
| S1 | K | Staging-kibocsátás | `FT_TLS_STAGING=1 ft-tls issue` | a `certbot` sikeres, a fájlok a `FT_TLS_DIR` alatt |
| S2 | K | Éles kibocsátás | `FT_TLS_STAGING=0 FT_TLS_FORCE=1 ft-tls issue` | a tanúsítvány a CA-tól, az `ft-tls status` a lejáratot mutatja |
| S3 | K | Bekapcsolás | `ft-tls enable` | sikeres; böngészőben `https://<domain>` tanúsítványhiba nélkül; `http://<domain>` `301` a HTTPS-re |
| S4 | K | Fejlécek | `curl -sI https://<domain>/` | `strict-transport-security: max-age=31536000` |
| S5 | K | Kassza-PWA HTTPS alatt | a kassza megnyitása, a szolgáltatás-munkás regisztrációja, egy offline eladás és szinkron | működik |
| S6 | K | A TLS-visszagörgetés | `ft-tls enable` hibás állapotban (pl. ideiglenesen elmozgatott `privkey.pem`) | a szkript visszaállítja a HTTP-konfigurációt, az oldal elérhető marad |
| S7 | K | Megújítás | `ft-tls renew` (esedékességen kívül) és `certbot renew --dry-run` a `docker run … renew --dry-run` alakban | „not due for renewal”, illetve a próbakörben a megújítás sikeres |
| S8 | A | Megújítás valóban | a lejárat előtti ablakban (vagy kikényszerítve egy tesztnévre) az `ft-tls-renew.timer` futása | új ujjlenyomat, az edge újratöltve (nem újraindítva), nincs megszakítás |
| S9 | K | Lejárat-riasztás | `FT_MONITOR_CERT_WARN_DAYS` ideiglenes megnövelése, `ft-monitor run` | a `certificate` ellenőrzés `warn`, a webhook megkapja |
| S10 | A | OCSP-cím a tanúsítványon | `openssl x509 -noout -ocsp_uri -in "$FT_TLS_DIR/fullchain.pem"` | üres kimenet: az OCSP-tűzés mellőzése helyes ([`tls.md`](tls.md) 3.2); ha van cím, a döntés újragondolandó |
| S11 | K | Párhuzamos futás és tanúsítvány nélküli megújítás | `ft-tls renew` a kibocsátás előtt; majd két `ft-tls renew` egyszerre | az első `nothing to renew`; a második vár a zárra, vagy `another ft-tls run holds` üzenettel kilép; a `current` link egyetlen lépésben vált |
| S12 | K | Ügyfél-domain igazolása | `ft-tenant-tls add <teszt-domain>`, a TXT- és A-rekord létrehozása, `ft-tenant-tls verify <teszt-domain>` | `verified`; a TXT nélküli vagy más címre mutató domain elutasítva |
| S13 | K | Ügyfél-domain kibocsátása (staging, majd éles) | `FT_TLS_STAGING=1 ft-tenant-tls issue <teszt-domain>`, majd éles | a szerverblokk betöltődik (`nginx -t`, újratöltés); `curl -sI --resolve` a domainre HTTPS 200/302 és `strict-transport-security`; az SNI az ügyfél-tanúsítványt adja, az elsődleges név az elsődlegest |
| S14 | A | Ügyfél-domain megújítása | `ft-tenant-tls-renew.timer` futása a lejárat előtti ablakban (vagy `certbot renew --force-renewal` egy tesztnévre) | új ujjlenyomat, egyetlen újratöltés; a többi domain és az elsődleges tanúsítvány érintetlen; `ft-tenant-tls check` zöld |
| S15 | K | Ügyfél-domain eltávolítása | `ft-tenant-tls remove <teszt-domain>` | a szerverblokk és a tanúsítvány eltűnt, az edge fut, az elsődleges domain nem szakadt meg |
| S16 | A | Hibás ügyfél-blokk védelme | egy tenant `.conf` kézi elrontása és `ft-tenant-tls render` | az `nginx -t` elbukik, az edge nem töltődik újra, az előző blokk marad |

## B. Mentés és visszaállítás

| # | | Ellenőrzés | Parancs | Elfogadott eredmény |
|---|---|---|---|---|
| B1 | K | Teljes mentés | `ft-backup full` | 0 a kilépési kód, a külső helyen megjelenik a mentés (`ft-backup list`); az időtartam rögzítve |
| B2 | K | Binlog-feltöltés | `ft-backup binlog` | 0; 5 percenként az időzítő is fut (`systemctl list-timers`) |
| B3 | K | Visszaállítási próba | `ft-backup drill` | 0; **az eltelt idő ≤ 30 perc** (RTO-cél), a próba-ellenőrzések 0-t adnak; az idő a jegyzőkönyvbe |
| B4 | K | Pont-időbeli visszaállítás | `ft-backup restore latest --until '<UTC idő>' --target pit`, majd `ft-backup discard pit` | a példány a kért időpontig tartalmazza az adatot; **az RPO ≤ 5 perc** igazolása: a binlog utolsó feltöltése és a mentés közti eltérés |
| B5 | K | Offline kulcs | `FT_BACKUP_IDENTITY_FILE=<offline fájl> ft-backup restore latest --target offline`, `ft-backup discard offline` | sikeres |
| B6 | K | Visszafejthetőség | a visszaállított példányon egy bérlő titkosított beállításának megnyitása (pl. NAV-beállítás) az eredeti `APP_KEY`-jel | olvasható; a `drill` a darabszámot ellenőrzi, a visszafejthetőséget nem |
| B7 | K | Időzítők | `systemctl list-timers 'ft-backup-*'`, másnap `ft-backup list` | a napi mentés megjelent, a `backup.log`-ban `success` |
| B8 | K | Hibás mentés riasztása | a külső hely kulcsának ideiglenes elrontása, `ft-backup full` | kilépési kód ≠ 0, a figyelő `backup` ellenőrzése `crit`, a webhook jelez; a kulcs visszaállítása után helyreáll |
| B9 | A | Objektumzár vagy verziózás | a szolgáltató beállítása és egy törlési kísérlet | a mentés nem törölhető a kiírt ideig |
| B10 | A | A mentés hatása a terhelésre | `ft-backup full` alatt a `loadtest` kérés-hurok vagy egy egyszerű `curl`-ciklus | a késleltetés növekedése rögzítve ([`../backup.md`](../backup.md) 8. pont: a szimulációban 31–55%) |
| B11 | K | Mérési jegyzőkönyv | a B1–B8 után, legalább egy napnyi binlog-feltöltés mellett: `ft-backup-report --hours 24` | `**Eredmény: PASS.**` (a legutóbbi teljes mentés ≤ 26 óra, a binlog-feltöltések közti rés és az utolsó feltöltés kora ≤ 360 s, a próba sikeres és ≤ 1800 s, nincs hibás futás; a próba korát a riport alapból nem ítéli meg, ehhez `--drill-max-age-days 35`); a kimenet a jegyzőkönyvbe |

## M. Monitorozás és riasztás

| # | | Ellenőrzés | Parancs | Elfogadott eredmény |
|---|---|---|---|---|
| M1 | K | A figyelő fut | `ft-monitor check`, `ft-monitor status` | minden ellenőrzés `ok`; az `updated_at` percenként frissül |
| M2 | K | Webhook | egy ellenőrzés kikényszerített hibája (pl. `docker stop` az aktív `scheduler-<szín>` konténerre 11 percre) | a webhook `warn`, majd `crit` üzenetet kap, a helyreállás után `ok`-t; az ismétlés a `FT_ALERT_REPEAT_MINUTES` szerint |
| M3 | K | Nyilvános állapotoldal | `curl -s https://<domain>/status.json` és böngészőből `/status` | az összesített állapot, belső részletek nélkül |
| M4 | K | Sorok és sikertelen jobok | az `/admin/system` oldal és `/health/metrics` | a sorok mélysége, a szívverés életszerű; az admin oldal a gazdagépi figyelő állapotát is mutatja (az R6 szelet, #128 beolvadása után) |
| M5 | K | Lemezküszöb | a küszöb ideiglenes leszorítása (`FT_MONITOR_DISK_WARN_PERCENT`) | a `disk` ellenőrzés jelez |
| M6 | A | A napló forgatása | `logrotate -d /etc/logrotate.d/fountaintrade` és hetek múlva a naplók mérete | a szabály érvényes; a naplók nem nőnek korlátlanul |
| M7 | A | Docker-napló | `docker inspect` a `LogConfig`-ra | `json-file`, `max-size` 20 MB, `max-file` 5 |
| M8 | K | Szívverés kívülről | `FT_MONITOR_PING_URL_FILE` egy külső szívverés-figyelő ping-címére (`0600`); majd `systemctl stop ft-monitor.timer` 10 percre | a szolgáltatás a ping elmaradása miatt riaszt (a belső figyelő erre képtelen); az időzítő visszakapcsolása után a ping folytatódik, `crit` esetén a beállított végződéssel |
| M9 | A | Hibafigyelés | `ERROR_REPORTING_DSN` beállítása, `docker compose exec app php artisan error-reporting:test`, majd egy kikényszerített 500-as hiba | a GlitchTip/Sentry megjeleníti az eseményt kiadással és környezettel; az eseményben nincs e-mail, IP, jelszó, token, kérés-törzs, bérlő-azonosító (csak kivonat); DSN nélkül nincs kimenő forgalom |

## L. Terhelés (500 bérlő)

A `loadtest/vps-500.sh` az R7 szelettel (#131) érkezik; előtte a lépések a [`../load-test.md`](../load-test.md) 11. pontjában lesznek.

| # | | Ellenőrzés | Parancs | Elfogadott eredmény |
|---|---|---|---|---|
| L1 | K | Teljes futás | a `loadtest/vps-500.sh` a VPS-en (**nem az éles adatbázison**: külön, eldobható séma; csak karbantartási ablakban, mert a gép erőforrásait használja) | minden forgatókönyvre PASS ítélet (`verdict.sh`) |
| L2 | K | Küszöbök hangolása | a mért értékek a küszöbökhöz képest | a feed (30 s), a szinkron (5 s) és a fairness (1,5×) küszöb a mért adatok alapján megerősítve vagy módosítva |
| L3 | K | Worker-szám | `QUEUE_WORKERS` a mérés alapján | a mért átbocsátóképességgel egyező beállítás, rögzítve |
| L4 | A | Csúcsidei kassza-forgalom a TLS-en át | a `loadtest` kérésminta a nyilvános címen | a válaszidő-célok teljesülnek (a cél-válaszidőket a terv 0. szakasza rögzíti) |

## K. Biztonság és hozzáférés

| # | | Ellenőrzés | Parancs | Elfogadott eredmény |
|---|---|---|---|---|
| K1 | K | Fájlmódok | `stat -c '%a %U %n' /etc/fountaintrade/* /var/lib/fountaintrade` | `app.env`, `backup.env`, a titkos kulcsfájlok (`backup-identity.txt`, `backup-signing.key`) és a webhook-URL fájl 600 (root), a `/var/lib/fountaintrade` 700 |
| K2 | K | `ft-bootstrap check-env` | `ft-bootstrap check-env` | `check-env: complete` |
| K3 | K | A titok nem szivárog | `grep -rE 'AGE-SECRET-KEY\|PRIVATE KEY\|password=' /var/lib/fountaintrade/*.log` | nincs találat |
| K4 | K | Admin 2FA | belépés a platform-adminnal 2FA nélkül | a fiók biztonsági oldalára irányít |
| K5 | K | `APP_KEY` és a mentési kulcsok offline | a jelszókezelő megnézése | megvan, kulcs-történettel |
| K6 | A | Kulcsrotáció próbája staging-példányon | [`../app-key-rotation.md`](../app-key-rotation.md) | a menet működik, a passkey-ek megmaradnak |

## Aláírás

| Terület | Kész (dátum) | Felelős | Megjegyzés |
|---|---|---|---|
| H, T | | DevOps | |
| S | | DevOps | |
| B | | DevOps és Tulajdonos | |
| M | | DevOps | |
| L | | DevOps | |
| K | | QA és biztonság | |
| **Átvétel** | | **Tulajdonos** | |

Az átvétel előfeltétele az összes **K** pont. Az **A** pontok pótlása határidővel a jegyzőkönyvben nyitott feladatként marad.
