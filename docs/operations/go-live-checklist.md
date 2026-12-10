# Go-live ellenőrzőlista (VPS, első éles indulás)

Ez a lista az első éles kiadás napjára készül. A `docs/pilot-install-checklist.md` a pilot telepítést, a [`vps-acceptance.md`](vps-acceptance.md) a VPS-en elvégzendő átvételi próbákat írja le; ez a lap a kettő közötti **ütemezést és a kiadás előtti takarítást** rögzíti. Kipipálni csak az szabad, ami ténylegesen megtörtént.

## 1. A kiadás előtt (bármikor elvégezhető)

- [ ] **DNS:** `vendolum.com` A-rekord a VPS címére (DNS only), CAA (`letsencrypt.org`), DMARC; nincs AAAA és nincs proxy. Ellenőrzés: `getent hosts vendolum.com`.
- [ ] **Tanúsítvány:** `ft-tls status` (érvényes, a lejárat > 30 nap); a `FT_TLS_MODE` értéke ismert (lásd 3. pont); a kapcsolattartó e-mail a CA-nál beállítva.
- [ ] **Titkok (`app.env`):** `ft-bootstrap secrets`, majd a kézi értékek: `APP_URL=https://vendolum.com`, `AWS_*` (S3), `PLATFORM_ADMINS`, levélküldő beállítások. A titok nem kerül a tárba, a naplóba vagy a jegyzőkönyvbe.
- [ ] **`APP_KEY` őrzése:** a Tulajdonos jelszókezelőjében van, a gépen kívüli másolat megvan; elvesztése az adatok olvashatatlanságát jelenti ([`../app-key-rotation.md`](../app-key-rotation.md)).
- [ ] **Külső S3 a mentéshez:** a szolgáltató kiválasztva (javaslat: Backblaze B2 vagy Cloudflare R2), a hozzáférési kulcs csak a szükséges vödörre szól, a `backup.env` és az `ft-backup` titkosítási kulcsa (`age`) a gépen kívül is megvan; a visszaállítási próba lefutott ([`../backup.md`](../backup.md)).
- [ ] **Levelezés:** SMTP-szolgáltató kiválasztva, SPF és DKIM beállítva, a DMARC `p=none` szigorítása a próbalevelek után.
- [ ] **Szívverés (`FT_MONITOR_PING_URL_FILE`) és riasztás:** a szolgáltató kiválasztva, a próbariasztás megérkezett.

## 2. A második CI-futtató eltávolítása (**kötelező, az élesítés előtt**)

A VPS-en egy második GitHub Actions futtató fut (`vendolum-docker-1`, nem root `ftci` felhasználóval, `/home/ftci/ci/ops/ci-runner`, saját Docker-in-Docker démonnal; [`../ci-runner.md`](../ci-runner.md) „Második példány a VPS-en”). A futtató a tár kódját, a privilegizált `docker:dind` konténert és a CI-jobokat futtatja, ezért éles szolgáltatás mellett a gépen **nem maradhat**.

- [ ] Leállítás és kijegyzés (a hívó gépről, bejelentkezett `gh`-val; a token nem kerül naplóba): `gh api -X POST repos/zsoltacsai/fountaintrade/actions/runners/remove-token --jq .token | ssh root@<vps> 'read -r RUNNER_TOKEN; export RUNNER_TOKEN; cd /home/ftci/ci/ops/ci-runner && sudo -u ftci docker compose -f compose.yaml -f compose.vps.yaml stop runner && sudo --preserve-env=RUNNER_TOKEN -u ftci docker compose -f compose.yaml -f compose.vps.yaml run --rm --no-deps -e RUNNER_TOKEN runner unregister'`.
- [ ] `sudo -u ftci docker compose -f compose.yaml -f compose.vps.yaml down --volumes --remove-orphans`, majd `docker image rm fountaintrade-ci-runner:2.338.2`; a dind adatai a `down --volumes`-szal törlődnek, a gazdagép Docker-démonján a CI-maradék (`docker ps -a`, `docker volume ls`, `docker image ls`) kézzel ellenőrizendő.
- [ ] A GitHubon (`Settings → Actions → Runners`) a futtató eltűnt; `gh api repos/zsoltacsai/fountaintrade/actions/runners --jq '.runners[].name'` nem mutatja a `vendolum-docker-1`-et.
- [ ] A `ftci` felhasználó és a `/home/ftci` törölve (`userdel -r ftci`); a `docker` csoportban nem marad ismeretlen tag (`getent group docker`).
## 3. A tanúsítvány megújítása (standalone → edge)

- [ ] Amíg az edge nincs, a megújítás **standalone** (`FT_TLS_MODE=standalone`): a 80-as portnak szabadnak kell lennie, a `ufw` engedi. Az `ft-tls-renew.timer` engedélyezve (`systemctl list-timers ft-tls-renew.timer`).
- [ ] **A kiadás napján, az edge indítása előtt** a standalone megújítás nem használható az edge-dzsel egy időben: az átállás: `FT_TLS_MODE=webroot`, `FT_TLS_FORCE=1 ft-tls issue`, `FT_TLS_FORCE=0`, `ft-tls enable` ([`tls.md`](tls.md) 4. pont).
- [ ] Az átállás után: `ft-tls renew` (nem esedékes), `certbot renew --dry-run` az edge-en át, `ft-tls status` mutatja a `https` módot, az `openssl s_client -connect vendolum.com:443 -servername vendolum.com` a láncot és a lejáratot.

## 4. A terheléses mérés nyomai

- [ ] A `loadtest` stack nincs a gépen (`docker ps -a` nem mutat `ft-loadtest-*` konténert, `docker volume ls` nem mutat `ft-loadtest_*` kötetet), az `/opt/fountaintrade-loadtest` törölve vagy archiválva.
- [ ] Az éles image-ben nincs `loadtest` útvonal (`APP_ENV=production`, a mappa a `.dockerignore`-ban); a nyilvános címen a `/loadtest/*` útvonalak 404-et adnak.
- [ ] A 80-as és 443-as porton csak az edge figyel (`ss -ltn`), a 3306, 6379 és a belső portok kívülről zártak.

## 5. A kiadás napja

- [ ] A kiadás (tag, GHCR image, `release-meta.json`, cosign-aláírás) a Tulajdonos jelzése után készül; előtte nem jön létre release.
- [ ] `ft-deploy install` az első kiadással, `ft-deploy status` és a `/status.json` rendben.
- [ ] A mentés lefutott a kiadás előtt, a visszaállítás igazolt.
- [ ] A feature flagek alapból kikapcsolva; a külső rendszerek (NAV, Számlázz.hu, WooCommerce) tesztmódban.
- [ ] A frissítő ügynök fut (`ft-deploy-agent.service`), a `ft-monitor.timer` és a mentési időzítők engedélyezve.

## 6. Éles-indulási kapu (`ft:preflight`)

A kapu a bérlő első fiókja előtt fut, az első telepítés és a `ft:smoke` után ([`preflight.md`](preflight.md)). Kipipálni csak az szabad, ami lefutott; mellé: dátum, ki, a (titokmentes) kimenet helye.

- [ ] `ft:preflight` lefutott, **nincs `FAIL`**.
- [ ] `ft:preflight --strict` lefutott; minden megmaradt `WARN` mögött tudatos döntés áll, dokumentálva (dátum, ki), különösen: `legal-reviewed` és `legal-placeholders` ([`owner-decisions.md`](owner-decisions.md) D5), `error-reporting` (D8), `billing-mode` (D9), `host-monitor` és a `host-*` ellenőrzések (D4), `update-signing-key`.
- [ ] A bérlőnkénti flagek külön átnézve (`ft:flag:list`): az `ft:preflight` csak a platformszintű értéket látja.
- [ ] Az `ft:preflight` és a [`vps-acceptance.md`](vps-acceptance.md) K2 (`ft-bootstrap check-env`) együtt zöld: az egyik a környezeti fájlt, a másik a futó alkalmazás tényleges konfigurációját nézi.
