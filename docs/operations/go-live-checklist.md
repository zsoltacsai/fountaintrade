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

A VPS-re a terheléses mérés után egy második GitHub Actions futtató kerülhet (`ops/ci-runner`, saját Docker-in-Docker démonnal). A futtató a tár kódját, a privilegizált `docker:dind` konténert és a CI-jobokat futtatja, ezért éles szolgáltatás mellett a gépen **nem maradhat**.

- [ ] `RUNNER_TOKEN=$(gh api -X POST repos/zsoltacsai/fountaintrade/actions/runners/remove-token --jq .token) docker compose run --rm -e RUNNER_TOKEN runner unregister` (az `ops/ci-runner` mappából; a token nem kerül naplóba).
- [ ] `docker compose down --volumes --remove-orphans`, majd `docker image prune -af` és `docker builder prune -af` (csak a futtató projekt után; az éles stack képeit ne érintse: a `compose.prod.yaml` szolgáltatásai még ne fussanak, vagy a prune csak a nem használt képeket törölje).
- [ ] A GitHubon (`Settings → Actions → Runners`) a futtató eltűnt; `gh api repos/zsoltacsai/fountaintrade/actions/runners --jq '.runners[].name'` nem mutatja.
- [ ] A futtató rendszerfelhasználója és könyvtára törölve; `docker ps -a` és `docker volume ls` nem mutat CI-maradékot.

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
