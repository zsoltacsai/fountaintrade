# Ügyfél-domainek TLS-e (egyedi bérlői domain)

Állapot: 2026-12-08 (R15). Ez a VPS-oldali **alap**: egy ügyfél a saját domainjét (pl. `bolt.ugyfel.hu`) a FountainTrade/Vendolum telepítésre irányíthatja, és arra a domainre külön Let's Encrypt tanúsítvány készül. Az eszköz: `ops/vps/ft-tenant-tls`, a megújító időzítő: `ft-tenant-tls-renew.timer`.

**Mi nincs ebben a szeletben:** az alkalmazás oldala. A terv szerint a bérlőt a belépés határozza meg, nincs aldomain és nincs domain-alapú bérlő-feloldás (terv 1. és 3. pont); ez a szelet **nem** köti a domaint bérlőhöz, nem ad bérlőnkénti arculatot, és az admin felületen nincs domain-kezelés. A domain csak egy további név, amelyen ugyanaz az alkalmazás és ugyanaz a belépés érhető el. A bérlőhöz kötés, a felület és a számlázás (extra domain díja) külön döntést és külön PR-t igényel.

**Nincs kipróbálva valódi CA-val, DNS-sel vagy VPS-en.** Lásd a 7. pontot.

## 1. Menet

Előfeltétel: az `ft-tls enable` lefutott (az edge TLS-módban van), a `tls.env`-ben `FT_TLS_EMAIL`, `FT_CERTBOT_IMAGE` és ajánlottan `FT_TENANT_TLS_HOST_IPS` (a VPS nyilvános címe(i)); a gazdagépen van `dig` (`apt install bind9-dnsutils`; az `ft-bootstrap preflight` figyelmeztet, ha hiányzik).

1. `ft-tenant-tls add bolt.ugyfel.hu`: regisztrálja a domaint, és kiírja a TXT-rekordot (`_vendolum-challenge.bolt.ugyfel.hu` = `vendolum-verify=<véletlen token>`) és a címet, amelyre a domainnek mutatnia kell.
2. Az ügyfél (vagy a DNS-ét kezelő) létrehozza a TXT-rekordot és az A/AAAA-rekordot (a VPS címére; CNAME a VPS nevére is jó, ha az a megadott címekre oldódik fel).
3. `ft-tenant-tls verify bolt.ugyfel.hu`: ellenőrzi a TXT-rekordot (a token egyezik) és, ha `FT_TENANT_TLS_HOST_IPS` meg van adva, hogy a domain **csak** a megadott címekre oldódik fel (A és AAAA is). Siker: a regisztráció `verified` lesz.
4. `ft-tenant-tls issue bolt.ugyfel.hu`: újra ellenőrzi a DNS-t, majd HTTP-01-gyel (webroot, az edge szolgálja ki a 80-as porton) kér tanúsítványt pontosan erre az egy névre (`--cert-name` és `--domain` a domain), telepíti, kiírja az edge szerverblokkját, `nginx -t`, majd `nginx -s reload`. Siker: `issued`.
5. Megújítás: `ft-tenant-tls-renew.timer` naponta kétszer (04:37 és 16:37 UTC, véletlenszerű eltolással) `ft-tenant-tls renew`; a kibocsátott domainenként `certbot renew --cert-name`, új verzió atomi váltással, **egyetlen** edge-újratöltés a végén. Egy domain hibája nem állítja meg a többit; a kilépési kód ilyenkor 1 (az időzítő sikertelen futása látszik a `systemctl`-ben).
6. Eltávolítás: `ft-tenant-tls remove bolt.ugyfel.hu` (szerverblokk ki, `nginx -t` és újratöltés, `certbot delete`, tanúsítvány és regisztráció törlése). Ha az edge elutasítja az újratöltést, semmi nem változik.
7. Segédparancsok: `list` (domain, állapot, lejárat), `status <domain>` (részletek, a token nem látszik), `check` (1-es kilépés, ha egy kibocsátott tanúsítvány `FT_TENANT_TLS_WARN_DAYS` napon belül lejár), `render` (a szerverblokkok újraírása a kibocsátott domainekből, pl. ha a sablon változott).

## 2. Hol mi van

| Mi | Hol |
|---|---|
| regisztráció (állapot, token, időpontok) | `FT_TENANT_TLS_DIR` (`/var/lib/fountaintrade/tenant-domains/<domain>/state.env`, 0600, a könyvtár 0700) |
| tanúsítvány és kulcs | `FT_TLS_DIR/tenants/<domain>/versions/<azonosító>/` és a `current` link (a kulcs 0600); legfeljebb három verzió marad, az aktív soha nem törlődik |
| edge szerverblokk | `/var/lib/fountaintrade/edge/tenants/<domain>.conf` (a sablon: `ops/deploy/edge/tenant-server.conf.tmpl`; az `nginx-tls.conf` `include /etc/nginx/ft/tenants/*.conf`-ot tölt be) |
| a CA-fiók és a `certbot` állapota | a meglévő `FT_LETSENCRYPT_DIR` (közös az elsődleges domainnel; a tanúsítványok neve a domain) |
| zár | a `tls.lock` közös az `ft-tls`-szel, így a két eszköz nem fut egyszerre |

## 3. Biztonsági szabályok

- **Tulajdonjog-igazolás**: tanúsítvány csak akkor készül, ha a domain TXT-rekordja a regisztrációkor kapott, véletlen (128 bites) tokent tartalmazza, és ez a kibocsátás pillanatában is fennáll. Ez akadályozza, hogy valaki idegen domainre kérjen tanúsítványt az ügyfél nevében.
- **A domain ténylegesen ide mutat**: `FT_TENANT_TLS_HOST_IPS` megadásakor a kibocsátás és a megújítás csak akkor fut, ha az A és az AAAA is kizárólag a megadott címekre mutat (nem égetjük a CA kibocsátási korlátját olyan névre, amely máshová mutat). A megújítás kihagyja azt a domaint, amely már nem ide mutat, és ezt kiírja.
- **A név szigorúan ellenőrzött**: kis- és nagybetű egységesítve, csak betű-szám-kötőjel címkék, legalább egy pont, nincs helyettesítő (`*`), alsóvonás, IP-cím vagy belső végződés (`local`, `localhost`, `internal`, `lan`, `home`, `corp`, `intranet`, `invalid`, `example`); az elsődleges domain (`FT_TLS_DOMAIN`) nem regisztrálható. A név kerül a fájlnevekbe és az nginx-konfigurációba, ezért csak ellenőrzött érték jut oda.
- **Egy hibás blokk nem viheti le az edge-et**: minden írás után `nginx -t`; ha elbukik, az új szerverblokk eltűnik (vagy a régi áll vissza), és az edge-et nem töltjük újra.
- **Korlát**: `FT_TENANT_TLS_MAX_DOMAINS` (alapból 200) domain regisztrálható; a Let's Encrypt korlátai (kibocsátás regisztrált domainenként és hetente, hibás próbák óránként) miatt a staging (`FT_TLS_STAGING=1`) a próbára való.
- Az ügyfél-domain **HSTS-t** kap (`max-age=31536000`, `includeSubDomains` és `preload` nélkül), mint az elsődleges. Az ügyfél a saját domainjén ezzel egy évre csak HTTPS-t kap: tájékoztatni kell.
- A tanúsítvány-kulcs bérlőnként külön fájl (0600); az edge csak olvasható csatolással éri el.
- A `/health/` kívülről tiltott, a `/status` és a `/status.json` az ügyfél-domainen **nincs** kiszolgálva (csak az elsődleges domainen).

## 4. Mit nem old meg

- **Az alkalmazás nem tud a domainről**: nincs domain-bérlő összerendelés, és a munkamenet-süti a domain szerint külön él (az ügyfél a saját domainjén külön lép be). A `APP_URL` az elsődleges domain; az alkalmazás által generált abszolút hivatkozások (e-mail, meghívó) az elsődleges domainre mutatnak.
- **Nincs admin felület és nincs önkiszolgáló regisztráció**: a lépések üzemeltetői parancsok.
- **Nincs helyettesítő (wildcard) tanúsítvány**, nincs DNS-01, nincs `www`-változat automatikusan (a `www.ugyfel.hu` külön domainként regisztrálható).
- **Nincs lejárat-riasztás a figyelőben az ügyfél-tanúsítványokra** (a `ft-monitor` egyetlen fájlt figyel, `FT_MONITOR_CERT_FILE`); az `ft-tenant-tls check` kilépési kódja ide köthető (pl. a `ft-monitor` külső parancsként), ez nincs bekötve.
- **A CA korlátai és a kapacitás** (200+ név egy `server` blokkonként az nginxben, az újratöltés ideje nagy számnál) nincs mérve.

## 5. Visszaállás

- Egy domain kivétele: `ft-tenant-tls remove <domain>`; az ügyfél DNS-e innentől a VPS-re mutathat, de a tanúsítvány nélküli névre az edge az elsődleges tanúsítványt adja (böngészőhiba), ezért a DNS-t is vissza kell venni.
- Az összes ügyfél-domain kikapcsolása az edge-en: a `/var/lib/fountaintrade/edge/tenants/*.conf` fájlok törlése és `docker compose exec edge nginx -s reload`; az `ft-tls disable` (HTTP-mód) az `nginx.conf`-ra áll vissza, ahol nincs betöltés.

## 6. Kipróbálva (helyben)

- `ops/vps/tests/tenant-tls.bats` (40 eset, Docker, a CI-kép, `dig`-, `docker`- és certbot-csonkokkal): a regisztráció és az idempotencia, a név ellenőrzése (helyettesítő, belső végződés, IP, alsóvonás, elsődleges domain), a határ, a TXT-ellenőrzés (hiányzik, más token, más cím, több cím, CNAME-lánc, nincs `FT_TENANT_TLS_HOST_IPS`, a feloldó nem válaszol), a kibocsátás megtagadása ellenőrzés nélkül és a TXT eltűnése után, a pontos `certbot` argumentumok (`--cert-name`, `--domain`, webroot, staging), a verziózott tárolás és a jogosultságok, a tanúsítvány nem fedi a domaint / a kulcs nem tartozik hozzá, a szerverblokk kiírása és visszagörgetése `nginx -t` hibánál (új és meglévő blokk), TLS-edge nélkül nincs újratöltés, a megújítás (csak az esedékes, egyetlen újratöltés, hibás domain mellett a többi, nem ide mutató domain kihagyása, három verzió), az eltávolítás (és a visszagörgetése), `render`, `list`, `status`, `check`, a használati hibák, a rögzítetlen image, a közös zár, és hogy az elsődleges tanúsítvány érintetlen marad.
- `shellcheck` az új szkripten és a csonkokon; az `ft-bootstrap` tesztjei (116 esetes `ops/vps/tests`).
- **Valódi nginx** (`nginx:1.30.8-alpine`, az `nginx-tls.conf` és a sablonból írt szerverblokk, önaláírt tanúsítványokkal, Dockerben): `nginx -t` sikeres tenant-blokkal és anélkül; az SNI szerint az ügyfél-domain a saját tanúsítványát kapja (`CN=shop.customer.example.com`), az elsődleges és az ismeretlen név az elsődlegest; az ügyfél-domainen HSTS és az aktív színre proxyzás (502 a halott háttéren); a 80-as porton az ACME-kihívás kiszolgálása az ügyfél `Host`-jával és a 301 átirányítás; egy hibás tenant-blokk (hiányzó tanúsítvány) `nginx -t`-vel elbukik. Ez **kézi** futtatás volt, nem része a CI-nek.

## 7. Nincs kipróbálva

- Valódi Let's Encrypt (vagy staging) kibocsátás és megújítás ügyfél-domainre; a `certbot` image címkéje; a CA korlátai.
- Valódi DNS: a `dig` kimenete valódi feloldón (a csonk a `+short` formát utánozza), a CNAME-láncok, a rövid TTL, az AAAA nélküli domain (ilyenkor csak az A számít), a split-horizon DNS.
- A `FT_TENANT_TLS_HOST_IPS` helyes értéke a valódi VPS-en (IPv6 is).
- A szimbolikus linkes elrendezés valódi Docker bind mounttal a tenant-könyvtárakra (a primernél is nyitott pont, [`tls.md`](tls.md) 4.).
- Az `X-Forwarded-Host`/`Host` kezelése az alkalmazásban idegen domainnel (a `TRUSTED_PROXIES`, az URL-generálás, a süti-tartomány).
- Sok (több tíz, száz) domain az nginxben: indulási és újratöltési idő, a `ssl_session_cache` mérete.
- A megújító időzítő valódi systemd-vel.
