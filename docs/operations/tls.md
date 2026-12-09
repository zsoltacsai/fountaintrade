# TLS és DNS

Az edge (nginx, `compose.prod.yaml` `edge` szolgáltatás) alapból csak HTTP-t szolgál (`ops/deploy/edge/nginx.conf`). A TLS-lezárás az **edge-en** történik: az `ops/deploy/edge/nginx-tls.conf` a 80-as porton csak az ACME-kihívást, a loopback állapotvégpontokat és az átirányítást szolgálja, a 443-as porton a tanúsítvánnyal, HSTS-sel és `X-Forwarded-Proto: https` fejléccel (a `$scheme` alapján) proxyzik az aktív színre. A kibocsátás és a megújítás az `ops/vps/ft-tls` szkripttel, a rögzített `certbot` image-dzsel (HTTP-01, webroot) történik; külső szolgáltatásra (Cloudflare stb.) nincs szükség.

## 1. Előfeltételek

- A `FT_TLS_DOMAIN` DNS-rekordja a VPS-re mutat, és a 80-as port kívülről elérhető az edge-re (a kibocsátás HTTP-01-gyel megy: a CA a `http://<domain>/.well-known/acme-challenge/…` címet kéri le).
- `/etc/fountaintrade/tls.env` (az `ft-bootstrap install --with-tls` a mintából hozza létre): `FT_TLS_DOMAIN`, `FT_TLS_EMAIL` (a CA kapcsolattartója), `FT_CERTBOT_IMAGE` (**rögzített** `név:címke`; a minta `certbot/certbot:v4.2.0` címkéjének létezését a helyi környezetben nem tudtam ellenőrizni: az első futás előtt egyeztesd a Docker Hubbal), opcionálisan `FT_TLS_STAGING=1`.
- Az edge fut (`ft-deploy install` után), mert az ACME-kihívást az edge szolgálja ki a `FT_ACME_DIR` (alapból `/var/lib/fountaintrade/acme`) mappából.
- Az `APP_URL` HTTPS-címre mutat (a munkamenet-süti `Secure`, `compose.prod.yaml`: `SESSION_SECURE_COOKIE=true`).

## 2. Menet

1. **Próba a CA tesztkörnyezetében:** `FT_TLS_STAGING=1`, `ft-tls issue`. A staging tanúsítványt a böngészők nem fogadják el, a cél az, hogy a DNS, a 80-as port és a webroot igazolt legyen.
2. **Éles kibocsátás:** `FT_TLS_STAGING=0` és `FT_TLS_FORCE=1` (a `certbot` egyébként a meglévő, még érvényes staging tanúsítványt megtartaná, ezért kell a `--force-renewal`), majd `ft-tls issue`. A CA kibocsátási korlátai miatt az `FT_TLS_FORCE=1` csak ebben az egy lépésben legyen bekapcsolva. A tanúsítvány és a kulcs a `FT_TLS_DIR` alá (`fullchain.pem` 0644, `privkey.pem` 0600, a 3.1 pont szerinti verziózott elrendezésben) kerül.
3. **Bekapcsolás:** `ft-tls enable`. A szkript megvizsgálja, hogy van-e tanúsítvány, és hogy legalább egy napig érvényes-e; beírja az `app.env`-be az `FT_EDGE_CONFIG=./ops/deploy/edge/nginx-tls.conf` sort; újraindítja az edge-et (`up --force-recreate --wait`; **néhány másodperc megszakítás**, a háttérben futó feladatok nem érintettek); végül `curl --resolve <domain>:443:127.0.0.1 https://<domain>/login` kéréssel ellenőrzi, hogy a TLS működik és a válaszban van `Strict-Transport-Security` fejléc. **Ha bármelyik lépés elbukik, visszaállítja az előző `FT_EDGE_CONFIG` értéket, és újraindítja az edge-et**; a kilépési kód 1. Siker esetén a `monitor.env` `FT_MONITOR_CERT_FILE` értéke a `fullchain.pem` lesz, így a figyelő a lejáratot is riasztja (14 nap: figyelmeztetés, 5 nap: kritikus).
4. **Megújítás:** az `ft-tls-renew.timer` naponta kétszer (03:17 és 15:17 UTC, véletlenszerű eltolással) `ft-tls renew`-t futtat: `certbot renew`, és ha a tanúsítvány ujjlenyomata változott, az új verziót atomi váltással (3.1 pont) telepíti, majd `nginx -s reload` (az edge **nem** indul újra). Kézzel is futtatható; ilyenkor, ha a tanúsítvány még nem esedékes, a kimenet: „not due for renewal”.
5. **Visszaállás HTTP-re:** `ft-tls disable` (kiveszi az `FT_EDGE_CONFIG` sort, újraindítja az edge-et). Ez nem érvényteleníti a HSTS-t: a böngészők a fejléc megjegyzett lejáratáig (1 év) csak HTTPS-t használnak az adott névre. **A HSTS-t ezért csak a staging-próba és az éles tanúsítvány ellenőrzése után szabad bekapcsolni**; `includeSubDomains` és `preload` szándékosan nincs a fejlécben.
6. **Állapot:** `ft-tls status` (az edge módja és a lejárat).

## 3. A TLS-konfiguráció tulajdonságai

- A 80-as porton: `/.well-known/acme-challenge/` (a `FT_ACME_DIR` mappából), `/_edge/health` és `/_edge/active` és `/health/` csak `127.0.0.1`-ről (a konténer healthcheckje és a figyelő így HTTP-n is eléri), minden más `301` a HTTPS-re.
- A 443-as porton: TLS 1.2 és 1.3, `http2`, munkamenet-gyorsítótár; a `/status`, `/status.json`, a karbantartási oldal (503, HSTS-sel) és a proxy az aktív színre. A `/health/` kívülről 403.
- A kék-zöld telepítő az edge-et nem érinti (csak az `active.conf`-ot írja és újratölti); ha a telepítő újra létrehozza az edge-et (`ft-deploy install`), az `app.env`-ben lévő `FT_EDGE_CONFIG` miatt a TLS-konfigurációval indul.
- **Nincs benne:** egyedi bérlői domainek, jogosulatlan IP-k szűrése, a HTTP/3; az OCSP-tűzésről lásd a 3.2 pontot.

### 3.1. A tanúsítvány és a kulcs cseréje, zár

- A `FT_TLS_DIR` alatt a tanúsítvány és a kulcs **verziózott mappában** van (`versions/<időbélyeg>/fullchain.pem` és `privkey.pem`), a `current` szimbolikus link a legutóbbira mutat, a `fullchain.pem` és a `privkey.pem` pedig relatív linkek a `current/` alá. Egy csere egyetlen atomi `current`-váltás, így az nginx a tanúsítványt és a kulcsot soha nem látja különböző kiadásból. A telepítés előtt a szkript ellenőrzi, hogy a tanúsítvány és a kulcs összetartozik-e (nyilvános kulcs egyezik), és ha nem, nem cserél. A három legutóbbi verzió marad meg, a `current` célját a törlés soha nem érinti (jövőbeli időbélyeg vagy visszaállított óra esetén sem). Az R8 lapos elrendezése (két sima fájl) az első cserénél linkekre áll át.
- `issue`, `enable`, `renew` és `disable` egymást kizárja: `FT_STATE_DIR/tls.lock` (`flock`), a várakozás `FT_TLS_LOCK_WAIT` másodperc (alapból 300); ha letelik, a szkript „another ft-tls run holds …” üzenettel kilép. A `status` nem zárol.
- `renew` telepített tanúsítvány nélkül **nem csinál semmit** (0-s kilépési kód, „nothing to renew”), így az `ft-bootstrap install --with-tls` után az időzítő hibátlanul fut a kibocsátás előtt is.

### 3.2. OCSP-tűzés: nincs bekapcsolva (döntés)

- **Döntés:** az `nginx-tls.conf` nem tartalmaz `ssl_stapling` direktívát.
- **Indok:** a tervezett CA a Let's Encrypt (`certbot`); a közleménye szerint (2025) a kibocsátott tanúsítványok az OCSP-címet már nem tartalmazzák, a visszavonás ellenőrzése CRL-lel történik, az OCSP-szolgáltatást leállították. OCSP-cím nélküli tanúsítványon a tűzés nem tud mit tűzni (az nginx figyelmeztet: „no OCSP responder URL”), ezért a bekapcsolása csak zajt és egy `resolver` függőséget adna.
- **Ellenőrzés a VPS-en (S10):** `openssl x509 -noout -ocsp_uri -in "$FT_TLS_DIR/fullchain.pem"`: üres kimenet esetén a döntés érvényes. **Nincs kipróbálva** valódi tanúsítványon; a CA közleménye a kibocsátás napján újraolvasandó.
- **Mikor kell újragondolni:** ha másik CA-ra váltunk, amelynek a tanúsítványa OCSP-címet tartalmaz. Akkor: `ssl_stapling on; ssl_stapling_verify on; ssl_trusted_certificate /etc/nginx/tls/fullchain.pem;` és egy `resolver` a konténer DNS-ére, majd `nginx -t` és az `openssl s_client -connect <host>:443 -status` próba.

Az ügyfelek saját domainjeinek tanúsítványa külön eszközzel készül: [`tenant-domains.md`](tenant-domains.md) (`ft-tenant-tls`).

## 4. Standalone mód: tanúsítvány az edge előtt (`FT_TLS_MODE=standalone`)

Az első kiadás előtt nincs edge, ami a kihívást kiszolgálná. A DNS élesedése után a tanúsítvány ilyenkor is kiadható:

- **Mit csinál:** az `ft-tls issue` egy eldobható `certbot` konténert indít `--publish 80:80`-nal (`certonly --standalone --preferred-challenges http`). A 80-as portnak szabadnak kell lennie (az `ft-tls` ellenőrzi, és elbukik, ha valami figyel rajta). A konténer a kibocsátás végén kilép; a port újra zárt (a `ufw` a 80-ast engedi, de semmi nem figyel rajta).
- **Tanúsítványtár:** ugyanaz, mint a webroot módban (`FT_TLS_DIR`, verziózott mappák, `current` link), így az éles edge később ugyanazt használja.
- **Staging először:** `FT_TLS_STAGING=1`, `ft-tls issue`; ha rendben, `FT_TLS_STAGING=0` és `FT_TLS_FORCE=1`, `ft-tls issue`, majd `FT_TLS_FORCE=0` (a staging tanúsítványt a `certbot` egyébként megtartaná).
- **Megújítás:** az `ft-tls-renew.timer` (naponta kétszer) `ft-tls renew`-t futtat; esedékességkor ugyanígy a 80-as portot használja. Ha az edge nem fut, a megújított tanúsítvány telepítése után nincs mit újratölteni (a kimenet: „the edge is not running, nothing to reload”). Ha az edge már a 80-as porton fut, a standalone megújítás **elbukik** („port 80 is in use”): ilyenkor át kell állni.
- **Átállás az edge-re (az első kiadás után):** `FT_TLS_MODE=webroot` a `tls.env`-ben, majd `FT_TLS_FORCE=1 ft-tls issue` (a megújítási beállítást webrootra írja át; egy új tanúsítvány), `FT_TLS_FORCE=0`, `ft-tls enable`, végül `ft-tls renew` és `certbot renew --dry-run` az edge-en át. Amíg ez nem történt meg, a kiadás napján a standalone megújítás nem használható.
- **Kapcsolattartó e-mail:** `FT_TLS_EMAIL` üresen is lehet: ilyenkor a regisztráció e-mail nélkül (`--register-unsafely-without-email`) történik, és a CA nem küld lejárati értesítést (a kimenet jelzi). Utólag pótolható: `docker run --rm --volume "$FT_LETSENCRYPT_DIR:/etc/letsencrypt" <FT_CERTBOT_IMAGE> update_account --email cím --non-interactive`.

## 5. Mi van kipróbálva és mi nincs

**Kipróbálva (helyben):**

- Az `nginx.conf` és az `nginx-tls.conf` `nginx -t`-vel a rögzített `nginx:1.30.8-alpine` image-en (ideiglenes önaláírt tanúsítvánnyal).
- Valódi nginx a TLS-konfigurációval: a 80-as porton `301` átirányítás, az ACME-kihívás fájl kiszolgálása (`/.well-known/acme-challenge/…` a webroot mappából), a 443-as porton `Strict-Transport-Security` fejléc (a háttérkiszolgáló hiányában `502` válaszon is), a `/health/` kívülről `403`.
- Az `ft-tls` 32 bats-esete (a standalone módot és az e-mail nélküli regisztrációt is): kibocsátás a megfelelő `certbot` argumentumokkal, staging, a nem rögzített image és a hiányzó domain elutasítása, a `enable` sikere és a **visszagörgetés** a sikertelen edge-indításnál és a HSTS hiányánál, a lejárat-közeli tanúsítvány elutasítása, a megújítás újratöltéssel és anélkül, `disable`, `status`, valamint a verziózott elrendezés (atomi `current`-váltás, változatlan tanúsítvány, három verzió, a `current` célja soha nem törlődik, lapos elrendezés átállása), a nem összetartozó és a korrupt kulcs elutasítása, a zár és az érvénytelen `FT_TLS_LOCK_WAIT`.

**Nincs kipróbálva:** a szimbolikus linkes elrendezés (`current`, `fullchain.pem` → `current/fullchain.pem`) valódi nginx-szel és Docker bind mounttal (a mounton belüli relatív linkeknek fel kell oldódniuk; S3), a valódi CA-val való kibocsátás (DNS, 80-as port, a `certbot` image címkéje, a CA korlátai), a valódi megújítás, a TLS-lezárás böngészővel és a kassza-PWA-val (szolgáltatás-munkás HTTPS alatt), a `ft-tls enable` közbeni megszakítás hossza, a tanúsítvány lejáratának riasztása valódi tanúsítvánnyal, az `X-Forwarded-Proto` kezelése az alkalmazásban az edge mögötti topológiában (a `TRUSTED_PROXIES` alapértéke a magánhálózatok, `config/health.php`).

**Kipróbálva valódi gépen és valódi CA-val (2026-12-08, `vendolum.com`, Ubuntu 26.04, Docker 29, `certbot/certbot:v4.2.0`):** a standalone kibocsátás a staging CA-val, majd az éles Let's Encrypt CA-val (`CN=vendolum.com`, a lánc `openssl verify`-jal rendben, SAN: `vendolum.com`); a `privkey.pem` 0600, a `fullchain.pem` 0644, `root`; `ft-tls renew` (nem esedékes), `certbot renew --dry-run --standalone` (sikeres), az `ft-tls-renew.timer` engedélyezése és a szolgáltatás kézi indítása valódi systemd-vel; a 80-as port a futások között zárt. Jegyzőkönyv: [`vps-bootstrap-2026-12-08.md`](vps-bootstrap-2026-12-08.md) 15–17. lépés. **Nincs kipróbálva:** a webroot mód valódi CA-val, az átállás standalone-ról webrootra, a megújítás tényleges esedékességkor, az `ft-tls enable` valódi edge-dzsel.
