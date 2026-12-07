# TLS és DNS

Az edge (nginx, `compose.prod.yaml` `edge` szolgáltatás) alapból csak HTTP-t szolgál (`ops/deploy/edge/nginx.conf`). A TLS-lezárás az **edge-en** történik: az `ops/deploy/edge/nginx-tls.conf` a 80-as porton csak az ACME-kihívást, a loopback állapotvégpontokat és az átirányítást szolgálja, a 443-as porton a tanúsítvánnyal, HSTS-sel és `X-Forwarded-Proto: https` fejléccel (a `$scheme` alapján) proxyzik az aktív színre. A kibocsátás és a megújítás az `ops/vps/ft-tls` szkripttel, a rögzített `certbot` image-dzsel (HTTP-01, webroot) történik; külső szolgáltatásra (Cloudflare stb.) nincs szükség.

## 1. Előfeltételek

- A `FT_TLS_DOMAIN` DNS-rekordja a VPS-re mutat, és a 80-as port kívülről elérhető az edge-re (a kibocsátás HTTP-01-gyel megy: a CA a `http://<domain>/.well-known/acme-challenge/…` címet kéri le).
- `/etc/fountaintrade/tls.env` (az `ft-bootstrap install --with-tls` a mintából hozza létre): `FT_TLS_DOMAIN`, `FT_TLS_EMAIL` (a CA kapcsolattartója), `FT_CERTBOT_IMAGE` (**rögzített** `név:címke`; a minta `certbot/certbot:v4.2.0` címkéjének létezését a helyi környezetben nem tudtam ellenőrizni: az első futás előtt egyeztesd a Docker Hubbal), opcionálisan `FT_TLS_STAGING=1`.
- Az edge fut (`ft-deploy install` után), mert az ACME-kihívást az edge szolgálja ki a `FT_ACME_DIR` (alapból `/var/lib/fountaintrade/acme`) mappából.
- Az `APP_URL` HTTPS-címre mutat (a munkamenet-süti `Secure`, `compose.prod.yaml`: `SESSION_SECURE_COOKIE=true`).

## 2. Menet

1. **Próba a CA tesztkörnyezetében:** `FT_TLS_STAGING=1`, `ft-tls issue`. A staging tanúsítványt a böngészők nem fogadják el, a cél az, hogy a DNS, a 80-as port és a webroot igazolt legyen.
2. **Éles kibocsátás:** `FT_TLS_STAGING=0` és `FT_TLS_FORCE=1` (a `certbot` egyébként a meglévő, még érvényes staging tanúsítványt megtartaná, ezért kell a `--force-renewal`), majd `ft-tls issue`. A CA kibocsátási korlátai miatt az `FT_TLS_FORCE=1` csak ebben az egy lépésben legyen bekapcsolva. A tanúsítvány és a kulcs a `FT_TLS_DIR` alá (`fullchain.pem` 0644, `privkey.pem` 0600) másolódik.
3. **Bekapcsolás:** `ft-tls enable`. A szkript megvizsgálja, hogy van-e tanúsítvány, és hogy legalább egy napig érvényes-e; beírja az `app.env`-be az `FT_EDGE_CONFIG=./ops/deploy/edge/nginx-tls.conf` sort; újraindítja az edge-et (`up --force-recreate --wait`; **néhány másodperc megszakítás**, a háttérben futó feladatok nem érintettek); végül `curl --resolve <domain>:443:127.0.0.1 https://<domain>/login` kéréssel ellenőrzi, hogy a TLS működik és a válaszban van `Strict-Transport-Security` fejléc. **Ha bármelyik lépés elbukik, visszaállítja az előző `FT_EDGE_CONFIG` értéket, és újraindítja az edge-et**; a kilépési kód 1. Siker esetén a `monitor.env` `FT_MONITOR_CERT_FILE` értéke a `fullchain.pem` lesz, így a figyelő a lejáratot is riasztja (14 nap: figyelmeztetés, 5 nap: kritikus).
4. **Megújítás:** az `ft-tls-renew.timer` naponta kétszer (03:17 és 15:17 UTC, véletlenszerű eltolással) `ft-tls renew`-t futtat: `certbot renew`, és ha a tanúsítvány ujjlenyomata változott, az új fájlt bemásolja, majd `nginx -s reload` (az edge **nem** indul újra). Kézzel is futtatható; ilyenkor, ha a tanúsítvány még nem esedékes, a kimenet: „not due for renewal”.
5. **Visszaállás HTTP-re:** `ft-tls disable` (kiveszi az `FT_EDGE_CONFIG` sort, újraindítja az edge-et). Ez nem érvényteleníti a HSTS-t: a böngészők a fejléc megjegyzett lejáratáig (1 év) csak HTTPS-t használnak az adott névre. **A HSTS-t ezért csak a staging-próba és az éles tanúsítvány ellenőrzése után szabad bekapcsolni**; `includeSubDomains` és `preload` szándékosan nincs a fejlécben.
6. **Állapot:** `ft-tls status` (az edge módja és a lejárat).

## 3. A TLS-konfiguráció tulajdonságai

- A 80-as porton: `/.well-known/acme-challenge/` (a `FT_ACME_DIR` mappából), `/_edge/health` és `/_edge/active` és `/health/` csak `127.0.0.1`-ről (a konténer healthcheckje és a figyelő így HTTP-n is eléri), minden más `301` a HTTPS-re.
- A 443-as porton: TLS 1.2 és 1.3, `http2`, munkamenet-gyorsítótár; a `/status`, `/status.json`, a karbantartási oldal (503, HSTS-sel) és a proxy az aktív színre. A `/health/` kívülről 403.
- A kék-zöld telepítő az edge-et nem érinti (csak az `active.conf`-ot írja és újratölti); ha a telepítő újra létrehozza az edge-et (`ft-deploy install`), az `app.env`-ben lévő `FT_EDGE_CONFIG` miatt a TLS-konfigurációval indul.
- **Nincs benne:** OCSP-tűzés, egyedi bérlői domainek, jogosulatlan IP-k szűrése, a HTTP/3.

## 4. Mi van kipróbálva és mi nincs

**Kipróbálva (helyben):**

- Az `nginx.conf` és az `nginx-tls.conf` `nginx -t`-vel a rögzített `nginx:1.30.8-alpine` image-en (ideiglenes önaláírt tanúsítvánnyal).
- Valódi nginx a TLS-konfigurációval: a 80-as porton `301` átirányítás, az ACME-kihívás fájl kiszolgálása (`/.well-known/acme-challenge/…` a webroot mappából), a 443-as porton `Strict-Transport-Security` fejléc (a háttérkiszolgáló hiányában `502` válaszon is), a `/health/` kívülről `403`.
- Az `ft-tls` 17 bats-esete: kibocsátás a megfelelő `certbot` argumentumokkal, staging, a nem rögzített image és a hiányzó domain elutasítása, a `enable` sikere és a **visszagörgetés** a sikertelen edge-indításnál és a HSTS hiányánál, a lejárat-közeli tanúsítvány elutasítása, a megújítás újratöltéssel és anélkül, `disable`, `status`.

**Nincs kipróbálva:** a valódi CA-val való kibocsátás (DNS, 80-as port, a `certbot` image címkéje, a CA korlátai), a valódi megújítás, a TLS-lezárás böngészővel és a kassza-PWA-val (szolgáltatás-munkás HTTPS alatt), a `ft-tls enable` közbeni megszakítás hossza, a tanúsítvány lejáratának riasztása valódi tanúsítvánnyal, az `X-Forwarded-Proto` kezelése az alkalmazásban az edge mögötti topológiában (a `TRUSTED_PROXIES` alapértéke a magánhálózatok, `config/health.php`).
