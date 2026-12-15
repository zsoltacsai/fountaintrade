# Hibafigyelés (Sentry-protokoll, GlitchTip-kompatibilis)

Állapot: 2026-12-08 (R14). A kezeletlen kivételeket az alkalmazás opcionálisan elküldi egy Sentry-protokollt beszélő szolgáltatásnak (a javasolt: saját üzemeltetésű GlitchTip). **Alapból KI van kapcsolva**, és DSN nélkül semmilyen hálózati hívás nem indul. Új Composer-függőség nincs: a küldő a Laravel HTTP-kliensére épülő, saját, kicsi megvalósítás (`app/ErrorReporting/`).

**Nincs kipróbálva** valódi GlitchTip-példánnyal vagy Sentry-vel. Helyben a PHPUnit-tesztek (`Http::fake()`) igazolják az üzenet formáját, az adatvédelmi szűrést, a mintavételt, az ismétlődés-szűrést és a hibatűrést; a protokoll-megfelelés a Sentry nyilvános „envelope” leírásán alapul. Az átvételi lista: [`vps-acceptance.md`](vps-acceptance.md) M9.

## Bekapcsolás

1. A szolgáltatásban projektet hozol létre, és kimásolod a DSN-t (`https://<nyilvános kulcs>@<gazdanév>/<projekt>`).
2. A DSN-t az `app.env` fájlba írod (a hibafigyelő címe nem kerül a tárba):

   | Változó | Alap | Jelentés |
   |---|---|---|
   | `ERROR_REPORTING_DSN` | üres (KI) | a projekt DSN-je; üres vagy érvénytelen érték = KI |
   | `ERROR_REPORTING_SAMPLE_RATE` | `1.0` | a küldött események aránya (`0`–`1`); `0` = KI |
   | `ERROR_REPORTING_DEDUPE_SECONDS` | `60` | ugyanaz a hiba (osztály, fájl, sor) ennyi másodpercig csak egyszer megy ki |
   | `ERROR_REPORTING_TIMEOUT` | `2` | a küldés időkorlátja másodpercben (a kapcsolódásé 1 mp) |
   | `ERROR_REPORTING_ENVIRONMENT` | `APP_ENV` | az esemény környezet-címkéje |

3. A kiadás címkéje automatikusan a futó image verziója (`FT_VERSION`).
4. A konténerek újraindítása után: `docker compose exec app php artisan error-reporting:test` – egy tesztesemény megy ki; a kimenet jelzi, ha a szolgáltatás elfogadta (HTTP 2xx), vagy ha nem. A DSN-t a parancs nem írja ki.

## DSN-szabályok

- Csak `https` (a nyilvános hibafigyelő); sima `http` csak belső címre (`localhost`, privát IP-tartomány, pont nélküli gazdanév), pl. a Docker-hálózaton belüli GlitchTip-hoz.
- A DSN nem tartalmazhat jelszót, lekérdezést vagy töredéket; a projekt azonosítója szám. Minden más érvénytelen, és a hibafigyelés KI marad.
- A küldés a `POST {séma}://{gazda}[/előtag]/api/{projekt}/envelope/` címre megy, az `X-Sentry-Auth` fejlécben a nyilvános kulccsal.

## Mi megy ki, és mi nem

| Kimegy | Nem megy ki, soha |
|---|---|
| a kivétel osztálya, a lánc (`previous`) legfeljebb 5 szintig | kérés-törzs, lekérdezési paraméterek, fejlécek, sütik |
| a kivétel üzenete **szűrve** (lásd lent), legfeljebb 1000 karakter | bejelentkezett felhasználó, e-mail-cím, IP-cím (a `user` és a `server_name` mező hiányzik) |
| a veremkövetés: tár-relatív fájl, sor, függvény (legfeljebb 40 keret) | a hívások argumentumai és a változók (a keretek nem hordoznak `vars`-t) |
| a hibahivatkozás (`error_reference`, az ügyfél által látott azonosító) | a kérés tényleges útvonala azonosítókkal |
| az útvonal neve és mintája (`/pos/receipts/{receipt}/refund`), a módszer | az ügyfél-, termék-, bizonylatadatok |
| a bérlő **HMAC-kivonata** (16 karakter, az `APP_KEY`-jel kulcsolva; ugyanaz a bérlő mindig ugyanazt kapja, visszafejteni nem lehet) | a bérlő azonosítója, neve |
| kiadás, környezet, `console`/`http` futtatási mód, PHP-verzió | |

Az üzenet szűrése: a naplózás titokszűrője (`password`, `token`, `secret`, `authorization` és a környezetből ismert titkok), majd e-mail-címek (`[EMAIL]`), IPv4/IPv6-címek (`[IP]`) és telefonszám-szerű számsorok (`[NUMBER]`) cseréje. A szűrés mintaalapú, ezért **nem garancia**: egy SQL-hiba üzenetébe kerülő szabad szöveg (név, cím) átcsúszhat. Ezért van a hibafigyelés alapból kikapcsolva, és ezért javasolt saját üzemeltetésű példány.

## Viselkedés

- **Nem blokkol és nem dob hibát.** HTTP-kérésben a küldés a válasz elküldése után (`terminating`), konzolban azonnal fut. Bármilyen hiba (időtúllépés, 5xx, hálózat) elnyelődik; a kérés ettől nem lassul érdemben és nem hibásodik.
- **Mintavétel és ismétlődés-szűrés**: a `SAMPLE_RATE` véletlenszerűen ritkít; azonos (osztály, fájl, sor) hiba a `DEDUPE_SECONDS` ablakban egyszer megy ki (a Redis `add` műveletével, a cache hibája esetén átengedi).
- **Ugyanott jelenik meg, ahol eddig**: a bejelentés a meglévő `report` horogban van, tehát csak az fut át rajta, amit a Laravel jelent (a 4xx HTTP-hibákat és a 503-at a `bootstrap/app.php` kiszűri). A napló és a `ExceptionCounter` változatlan.
- A küldő a kérésen kívül (sor, ütemező) is működik; a `runtime` címke `console`.

## Kikapcsolás és hibakeresés

- Kikapcsolás: `ERROR_REPORTING_DSN=` (üres), konténer-újraindítás. A DSN visszavonása a szolgáltatásban a kulcs törlésével történik.
- A `error-reporting:test` kimenetei: `Error reporting is off` (nincs DSN, érvénytelen DSN vagy 0 mintaarány), `not accepted (no answer)` (hálózat, DNS, TLS, időtúllépés), `not accepted (HTTP 4xx)` (rossz kulcs vagy projekt), `accepted`.
- A küldő hibáit szándékosan nem naplózza (nehogy a hibafigyelő hibája újabb hibát szüljön); a diagnózis a `error-reporting:test`.

## A pilot VPS (2026-12-14)

- A hibafigyelő a GlitchTip (app.glitchtip.com) egy projektje: a DSN az `app.env` `ERROR_REPORTING_DSN` kulcsában van (`0600`, a tárba, a naplóba és a jelentésbe nem kerül). A `error-reporting:test` az éles image-ből, a futó konténer környezetével indított egyszeri konténerben **HTTP 200**-at kapott (esemény elfogadva); a futó `app-blue` konténer ezt csak a következő telepítéstől (`2.0.0-alpha.2`) látja, mert a környezetét az indításkor kapja. Az esemény megjelenését a GlitchTip-ben a Tulajdonos igazolja.
- **Security endpoint (CSP- és más biztonsági jelentések):** a GlitchTip a projekthez külön, a DSN-től eltérő „Security” végpontot ad. Ez a VPS-en a `/etc/fountaintrade/glitchtip-security-endpoint.url` fájlban van (`0600`, egyetlen URL; az `glitchtip_key` paramétere a projekt kulcsa, ezért titokként kezeljük: nem kerül a tárba, a naplóba és a jelentésbe). **Az alkalmazás ezt most nem használja**: az `AddSecurityHeaders` middleware CSP-fejlécében nincs `report-uri` vagy `report-to`, így a böngészők nem küldenek jelentést. Bekapcsolása külön, kódos lépés (új beállítás, amely a fájl tartalmát a CSP `report-uri` direktívájába írja, tesztekkel); addig a fájl csak tárolja az URL-t. Éles bérlői adat előtt a böngészők által küldött jelentés tartalma (az oldal URL-je, a letiltott forrás) is adatkezelési kérdés.
- **Adatvédelem:** a PII-szűrés nem garancia. A pilot bérlő valódi személyes adata előtt eldöntendő a GlitchTip adatkezelési szerződése, az adatok régiója (EU), a megőrzés és az alvállalkozói lista ([`go-live-checklist.md`](go-live-checklist.md) 7. pont); addig csak tesztadat kerülhet a rendszerbe.
## Nincs kipróbálva

Valódi GlitchTip- vagy Sentry-példányon az elfogadás, a TLS-lánc, a tényleges esemény megjelenése és csoportosítása, a terhelés alatti viselkedés (időkorlát), a bérlői kivonat használhatósága a szűréshez, és az, hogy a szolgáltató megőrzési ideje megfelel-e az adatkezelési tájékoztatónak.
