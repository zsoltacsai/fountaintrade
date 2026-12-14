# Definition of done és elfogadási feltételek (0.11)

Állapot: **Jóváhagyva (Zsolt, 2026-12-14).** Ez a dokumentum minden PR-re, modulra, funkcióra és kiadásra kötelező. Első változat: 2026-11-28; a P10g–P10j és az F10 (2026-12-14) Zsolt jóváhagyásával került be. A terv: [`fountaintrade-plan.md`](fountaintrade-plan.md) (16., 20., 25. és 26. pont).

Minden pont igen/nem alapon dönthető el. Az „Ellenőrzi” oszlop jelölései:

| Jel | Jelentés | Bizonyíték |
|---|---|---|
| **CI** | a `CI Gate` valamelyik jobja automatikusan ellenőrzi | zöld `CI Gate` a PR-en |
| **Teszt** | a szerző írja, a CI futtatja | a teszt neve a PR-leírásban |
| **Review** | a PR átnézője (a szerzőtől különböző ügynök vagy Zsolt) ellenőrzi a diffben | review-megjegyzés vagy a PR-leírás pipája |
| **Kézi** | a szerző vagy Zsolt futtatja vagy elvégzi | a parancs és a valós eredménye a PR-leírásban és az átadási naplóban |

„Nem vonatkozik” csak indoklással jelölhető (pl. „nincs bérlői adat: csak dokumentáció változott”); ez nem kivétel. Kivétel csak az 5. pont szerint lehet.

## 1. Egy PR (minden változás)

A PR-sablon ([`.github/pull_request_template.md`](../.github/pull_request_template.md)) ennek a rövid ellenőrzőlistája.

| # | Feltétel | Ellenőrzi | Mikor |
|---|---|---|---|
| P1 | A `CI Gate` zöld (`lint`, `static`, `tests`, `frontend`), és commit előtt a `docker compose run --rm ci` helyben zölden lefutott. | CI; Kézi (helyi futás a leírásban) | mindig |
| P2 | Minden új vagy megváltozott viselkedésre van teszt, amely a változás nélkül elbukna; üzleti folyamatra (eladás, visszárú, beszerzés, leltár, számlázás) HTTP-szintű teszt is (terv 23. pont, [`ft-testing`](../.ai/skills/ft-testing/SKILL.md)). Teszt nincs kikapcsolva, `markTestSkipped` nem takar hibát. | Teszt; Review | viselkedés változik |
| P3 | Bérlői adatnál bérlő-elkülönítési teszt: A bérlő nem látja és nem módosítja B adatát HTTP-n és sorfeladaton át sem; a `tenant_id` nem jön a kliensből ([`ft-tenancy`](../.ai/skills/ft-tenancy/SKILL.md)). | Teszt; Review | bérlői adat érintett (az 1.1 után) |
| P4 | A modulhatár-szabályok (phpat, `tests/Architecture/ModuleBoundaries.php`) hibátlanok; a `ModuleBoundaries.php`-t és a `phpstan.neon` szabályait csak az Architekt módosítja ([`ft-module-boundaries`](../.ai/skills/ft-module-boundaries/SKILL.md)). | CI (`static`); Review | mindig |
| P5 | A Larastan (level 7) hibátlan, új `ignoreErrors` bejegyzés vagy baseline nélkül. | CI (`static`); Review | mindig |
| P6 | A Pint hibátlan. | CI (`lint`) | mindig |
| P7 | Minden saját PHP fájl `declare(strict_types=1)`-gyel kezdődik; új kódban nincs magyarázó megjegyzés (a PHPDoc típusjelölés megengedett). | CI (`lint`, a Pint `declare_strict_types` szabálya); Review (megjegyzés) | PHP változik |
| P8 | Minden új felhasználói szöveg kulccsal, az `en` és a `hu` fordításban is szerepel, hiányzó kulcs nincs ([`ft-i18n`](../.ai/skills/ft-i18n/SKILL.md)). | Review; CI az 1.6 hiányzókulcs-ellenőrzése után | szöveg változik |
| P9 | A migráció a saját modulban van, csak bővítő (expand) a kiadáson belül, és a `down()` visszafordítja az `up()`-ot; ha nem fordítható vissza, a PR-leírás indokolja ([`ft-migrations`](../.ai/skills/ft-migrations/SKILL.md)). A `migrate`, `migrate:rollback`, `migrate` sor a fejlesztői adatbázison lefutott. **Trigger, tárolt függvény vagy más privilegizált DDL esetén** a migráció az éles beállítású MariaDB-n is lefut: bekapcsolt binlog (`--log-bin`), nem-SUPER alkalmazás-felhasználó; a különleges adatbázis-képességet a modul `module.json` fájlja jelzi (a manifest-mező bevezetéséig a PR-leírás), és a PR-leírás megnevezi a bizonyító tesztet vagy kézi futást. | Review; Kézi; Teszt (binlogos MariaDB) | migráció van |
| P10 | A biztonsági invariánsok ([`ft-security`](../.ai/skills/ft-security/SKILL.md)) teljesülnek: | | |
| P10a | – hibaválasz: 5xx-nél nincs kivételüzenet, SQL, útvonal, trace a válaszban; `->getMessage()` nincs a HTTP-rétegben | CI (`ErrorResponseTest`, `SourceHygieneTest`); Review | mindig |
| P10b | – napló: titok, jelszó, token, teljes kérés- vagy választörzs nem kerül naplóba; minden csatornán ott a szűrő | CI (`LogRedactionTest`); Review | naplózás változik |
| P10c | – CSRF: állapotváltoztató webes útvonal CSRF alatt fut, új kivétel nincs (aláírt webhook csak saját teszttel); `GET` nem változtat állapotot | CI (`CsrfProtectionTest`); Review | útvonal változik |
| P10d | – rate limit: belépés, kód, PIN, regisztráció és API jellegű új útvonalon elnevezett limiter és 429-teszt | Teszt (`RateLimitTest` mintájára); Review | ilyen útvonal van |
| P10e | – titok: környezeti változóból, `config()`-on át; nincs a tárban, a válaszban, az Inertia-propban; új titok a skill „Új titok felvétele” lépései szerint | CI (`SourceHygieneTest`: `env()`); Review | titok érintett |
| P10f | – jogosultság: minden műveletnél szerveroldali Policy vagy Gate; bemenet `FormRequest`-tel vagy `validate()`-tel; a válasz mezői engedélylistával | Teszt; Review | vezérlő vagy válasz változik |
| P10g | – kimenő kérés (SSRF): minden kimenő HTTP-hívás kizárólag az ellenőrzött célon át megy, és a feloldott IP-hez rögzített (DNS-rebinding ellen); tiltott a privát, loopback, link-local és metadata (`169.254.169.254`) tartomány, az IPv6, az IPv4-mapped és a numerikus (decimális, oktális, hexa) IP-forma; a `userinfo`, a nem `https` séma és a nem alapértelmezett port elutasított; átirányítás nincs követve; a csatlakozó nyers URL-t nem kap; teszt: hamis feloldó, amely a második lekérdezésre privát címet ad | Teszt; Review | kimenő HTTP-hívás van |
| P10h | – versenyhelyzet: a kvóta- vagy limitellenőrzés és az írás ugyanazon bérlői szintű zár alatt fut (`lockForUpdate` a bérlő soron), mindenhol azonos zárolási sorrenddel, holtpont nélkül; teszt bizonyítja a zárat és a sorrendet | Teszt; Review | limit vagy kvóta érintett |
| P10i | – felső korlát: minden bemenetnek és számított értéknek (hossz, tartomány, sorszám, feltöltési méret, időtartam, CSV-sorok) dokumentált és tesztelt felső korlátja van; a számított érték ugyanazt a korlátot kapja, mint a kézzel megadott | Teszt; Review | bemenet vagy számított érték változik |
| P10j | – adat életciklusa: az új bérlői adathoz tartozik törlő (purger), export és megőrzési szabály (a számviteli jellegű adat nem törlődik automatikusan); a titok visszavonáskor törlődik; a szolgáltatás nem ad vissza titkot tartalmazó objektumot (összegző objektum vagy DTO), a titok csak kijelölt ponton hagyja el a réteget | Teszt; Review | új bérlői adat vagy titok |
| P11 | A commit üzenetekben és a PR-leírásban nincs AI-hivatkozás (`Co-Authored-By`, „Generated with”, ügynök- vagy modellnév). | Review; Kézi (`git log origin/main..HEAD`) | mindig |
| P12 | A PR-leírás magyarul, külön szakaszokban: mi készült; mi van kipróbálva (parancs és valós eredmény); **mi nincs kipróbálva**; eltérés a DoD-tól (ha van). | Review | mindig |
| P13 | Új bejegyzés-fájl a `docs/handoff/entries/` alatt ([`ft-handoff`](../.ai/skills/ft-handoff/SKILL.md), [`docs/handoff/README.md`](handoff/README.md)); modulmunkánál a modul `handoff/` mappájában és `changelog.d/` részletében is. A közös naplófájlokat nem módosítja. | Review | mindig |
| P14 | Ha a minta vagy a szabály változott: a modul `AGENTS.md`-je (szerződések, események, beállításkulcsok), az érintett `ft-*` skill, a gyökér `AGENTS.md` és ez a dokumentum frissül; skill-módosítás után `docker compose run --rm -T boost boost:update --no-interaction` lefutott, és generált fájl nem került a tárba. | Review; Kézi | minta változik |
| P15 | A PR egy modult vagy egy témát érint (egy ügynök = egy modul = egy ág); más modul, `Contracts`, közös esemény vagy `ModuleManager` változása az Architekt ágán, vagy szerződés-igényként jelezve. **Kivétel (döntve, 2026-11-28, Zsolt):** amíg nincsenek modulonkénti csapatok, a `Contracts` a funkció saját PR-jében is változhat, ha (a) a PR-leírás külön „Szerződésváltozás” szakaszban felsorolja a változást, (b) a QA-review ezt kifejezetten átnézi, (c) a modulhatár-szabályok (`tests/Architecture/ModuleBoundaries.php`, `phpstan.neon`) nem változnak. A workflow módosítása után az `actionlint` hibátlan. | Review; Kézi (`actionlint`) | mindig |

## 2. Egy modul vagy funkció (a terv szakaszainak tételei)

Egy tétel (pl. 1.1, 3.2) akkor kész, ha az összes PR-je teljesíti az 1. pontot, és ezek is teljesülnek. A bizonyítékokat az utolsó PR leírása vagy a modul `AGENTS.md`-je sorolja fel, tételenként egy sorral.

| # | Feltétel | Ellenőrzi |
|---|---|---|
| F1 | A terv „Kész, ha” oszlopa a 4. pont formájában elfogadási feltételekre bontva szerepel, és minden feltételnél ott a bizonyíték (teszt neve vagy kézi lépés és eredménye). | Review |
| F2 | A fő folyamat végponttól végpontig ki van próbálva: Playwright-teszt (a terv 11. pontja), vagy amíg az nincs a CI-ben, böngészős próba (T3 preview) a kész builddel, a lépésekkel és az eredménnyel a naplóban. | Teszt vagy Kézi |
| F3 | Jogosultsági mátrix: a modul `AGENTS.md`-jében táblázat (szerepkör × művelet: szabad / tilos), a `module.json` `permissions` kulcsaival; minden cellára teszt (a tiltottnál 403 vagy 404). Az 1.3 előtt: a belépéshez kötöttség tesztje. | Teszt; Review |
| F4 | Audit napló: minden állapotváltoztató művelet naplózódik (ki, melyik bérlőben, mikor, mit, milyen azonosítón), titok nélkül; teszt ellenőrzi. Az 1.9 előtt: nem vonatkozik, de a művelet listája a modul `AGENTS.md`-jében. | Teszt |
| F5 | Dokumentáció: a modul `AGENTS.md`-je és `CHANGELOG.md`-je naprakész; ha a futtatás változott, a README is. Felhasználói funkciónál súgóoldal `en` és `hu` nyelven (a Core súgója után; addig tartozásként a modul „Nyitott feladatok” szakaszában). | Review |
| F6 | A QA és biztonság ügynök (a terv 20. pontja, „Ügynökszerepek”) a beolvasztás előtt átnézte: elkülönítés, jogosultság, `ft-security`, tesztek valódisága; a megállapítások és a válaszok a PR-ben. Eszköz: a `code-review` és a `security-review` skill. | Review |
| F7 | A félkész vagy bekapcsolásra váró funkció feature flag mögött van, alapból kikapcsolva (a terv 26. pontja; flag-rendszer: 0.14). A 0.14 előtt: élesben az útvonala és a menüpontja nem regisztrálódik. | Teszt; Review |
| F8 | A `Contracts` felületeken szerződéses teszt; kiadott esemény tesztelve (`Event::fake()`); a modul verziója a `module.json`-ban és a `composer.json`-ban egyezik. | Teszt; CI |
| F9 | Külső rendszer (NAV, Számlázz.hu, Billingo, WooCommerce stb.) csak tesztmódban; a tesztben `Http::fake()` és `Http::preventStrayRequests()`. | Teszt; Review |
| F10 | LLM-biztonság (az AI-csatorna, Channels C20–C28 és minden LLM-et hívó funkció): a modell kimenete nem megbízható, nem kerül SQL-be, shellbe vagy fájlútvonalba; a jogosultságot a kód érvényesíti, nem a prompt; az eszközök jogosultsága szűkített; a visszafordíthatatlan művelethez megerősítés kell; token-, ráta- és rekurziókorlát van; a kontextusban nincs titok és nincs más bérlő adata; teszt: prompt-injekciós és bérlő-elkülönítési eset | Teszt; Review |

## 3. Egy szakasz vagy kiadás

A szakasz (a terv 16. pontja) akkor kész, ha minden tétele teljesíti a 2. pontot, és ezek is teljesülnek. Kiadás csak a `main`-ről, tagből, zöld `CI Gate` után (a terv 26. pontja).

| # | Feltétel | Ellenőrzi |
|---|---|---|
| R1 | Telepítés stagingre, és ott a füstteszt (`/up`, belépés, a szakasz fő folyamata) sikeres. **Amíg nincs staging** (a terv 26. pontja szerint az első fizető ügyfél vagy a 2.0.0 előtt jön): a production-re kék-zöld telepítés (0.12) egészség-ellenőrzéssel, a belső pilot bérlőn. | Kézi |
| R2 | A telepítés előtt adatbázis- és fájlmentés készült, és a visszaállítás ki van próbálva (0.13): a visszaállított adat darabszámai egyeznek, a visszaállítás ideje rögzítve. | Kézi |
| R3 | Ha teljesítményt érintő rész változott (kassza-útvonal, keresés, riport, bérlői scope, index, nagy tábla, php-fpm, nginx vagy image), a terheléses teszt ([`load-test.md`](load-test.md)) újra lefutott, és az eredmény a dokumentumban; a jóváhagyott cél-válaszidők (a `load-test.md` 8. pontja) teljesülnek, vagy az eltérést Zsolt elfogadta. | Kézi |
| R4 | Kiadási jegyzet: a GitHub Release modulonként (a modul `CHANGELOG.md`-jéből), a migrációk listájával, a bekapcsolható feature flagekkel és az ismert hibákkal. | Review |
| R5 | Frissítési út az előző verzióról: az előző kiadás adatain az új image migrációi hibátlanul lefutnak, és az előző image az új sémán is fut (expand–contract); kötelező közbenső verzió jelölve. | Kézi |
| R6 | Visszaállítási terv: leírt lépések (előző image, mentés), az automatikus visszalépés kipróbálva egy szándékosan hibás image-dzsel. | Kézi |
| R7 | A szakasz végén futó, kipróbálható állapot, és átadási napló bejegyzés a szakasz lezárásáról (a terv 16. pontja). | Review |

## 4. Az elfogadási feltétel formája

Minden tételhez (a terv „Kész, ha” oszlopából) elfogadási feltételeket írunk, a munka kezdetén, az első PR leírásában (modulnál a modul `AGENTS.md`-jében is). Szabályok:

- Viselkedésre **Adott / Amikor / Akkor**; infrastruktúrára, dokumentációra **egyszerű ellenőrzőlista**.
- Minden feltétel igen/nem alapon dönthető el: szereplő, adat és várt eredmény konkrét. Kerülendő: „működik”, „megfelelő”, „lefedett”, „kezeli”.
- Legalább egy tiltott vagy hibás eset is (más bérlő, nincs jogosultság, hibás bemenet).
- Minden feltétel mellett: mi ellenőrzi (Teszt, CI, Review, Kézi), és később a bizonyíték (teszt neve vagy kézi eredmény).
- Ami a tervből nem dönthető el, „Feltevés” jelöléssel szerepel, és a PR-ben Zsolt döntését kéri.

### Minta: 1.1 Bérlő, `BelongsToTenant`, globális scope

Kész, ha (terv): a bérlő-elkülönítési teszt zöld (A nem látja B adatát, API-n és sorfeladaton át is).

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | A és B bérlő, B-nek egy bérlői rekordja | A felhasználója listáz | a lista nem tartalmazza B rekordját | Teszt (HTTP) |
| 2 | ugyanez | A felhasználója lekéri, módosítja vagy törli B rekordját | 404, és B rekordja változatlan | Teszt (HTTP) |
| 3 | A felhasználója belépve | létrehoz egy rekordot `tenant_id = B` értékkel a kérésben | a rekord A-hoz tartozik | Teszt (HTTP) |
| 4 | A bérlő kontextusában sorba tett feladat | a worker lefuttatja | csak A rekordjait látja és módosítja, B változatlan | Teszt (sorfeladat) |
| 5 | nincs bérlő-kontextus (Feltevés: a terv nem mondja meg a viselkedést) | bérlői modellt kérdez le a kód | kivétel, nem az összes bérlő sora | Teszt |

Ellenőrzőlista: a bérlői táblában `tenant_id` és `(tenant_id, …)` kezdetű index (Review); kézi `where('tenant_id', …)` nincs (Review); `withoutGlobalScope` csak a rendszergazdai kódban, teszttel (Review).

### Minta: kasszacsilingelés eladáskor (POS, a terv 19. pontja)

Kész, ha (terv): nincs külön oszlop; a leírásból: a sikeres eladás hangot ad, a Beállítások → Kassza alatt bérlői szinten kapcsolható, alapból ki, offline is szól, kulcs: `pos.sale_sound.enabled`.

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | új bérlő | lekéri a beállításait | `pos.sale_sound.enabled` hamis | Teszt |
| 2 | Tulajdonos vagy Vezető (Feltevés) | bekapcsolja a Beállítások → Kassza oldalon | a beállítás a bérlőre mentődik, és audit bejegyzés készül | Teszt (HTTP) |
| 3 | Pénztáros (Feltevés) | módosítaná a beállítást | 403, a beállítás változatlan | Teszt (HTTP) |
| 4 | bekapcsolt beállítás | egy eladás sikeresen lezárul | a hang egyszer szól | Teszt (Playwright) vagy Kézi |
| 5 | bekapcsolt beállítás | az eladás megszakad vagy hibás | nem szól hang | Teszt (Playwright) vagy Kézi |
| 6 | kikapcsolt beállítás | egy eladás sikeresen lezárul | nem szól hang | Teszt (Playwright) vagy Kézi |
| 7 | bekapcsolt beállítás, a PWA egyszer betöltött | hálózat nélkül lezárul egy offline eladás | a hang szól (a fájl a PWA gyorsítótárából jön) | Kézi (a 6. szakasz offline tesztjéig) |
| 8 | A bérlő bekapcsolta | B bérlő kasszáján eladás zárul | B-nél nem szól (B beállítása hamis) | Teszt |

Ellenőrzőlista: a beállítás címkéje és leírása `en` és `hu` nyelven (Review); a hangfájl licence rögzítve (Review); a súgó említi (F5).

## 5. Kivételek és döntési jog

- A DoD bármely pontjától **csak Zsolt** térhet el. Ügynök magának nem ad kivételt, és a `CI Gate`-et nem kerüli meg (a `main` védelme adminra is érvényes).
- Kérés: a PR-leírás „Eltérés a DoD-tól” szakaszában pontonként: melyik pont, miért, mi a kockázat, mikorra és melyik feladatban pótolja.
- Rögzítés: Zsolt jóváhagyása a PR-ben (megjegyzés vagy a beolvasztás a kérés tudatában); ha más csatornán (pl. T3-szál) érkezik, a szerző a dátummal és a forrással beírja a PR-be. A kivétel az átadási napló bejegyzésében is szerepel, „Döntés” pontként, és a pótló feladat a modul `AGENTS.md` „Nyitott feladatok” szakaszába kerül.
- Tartós változás (pont törlése, új pont, más ellenőrzés) nem kivétel: ennek a dokumentumnak a módosítása külön `docs:` PR-ben, Zsolt jóváhagyásával.
- A modulhatár-szabályokon (P4) csak az Architekt lazíthat, és ez is tartós változás. A P15 szerződés-kivétele (2026-11-28) ezeket a szabályokat nem érinti. A titkokra vonatkozó szabálytól (P10e) nincs kivétel.

## 6. A terv „Kész, ha” oszlopai (0–2. szakasz): javaslatok

A terv 25. pontjának B, C és D táblázatát néztem át. Itt csak javaslatok vannak; a tervet ez a PR nem módosítja. A terv kiegészítéséről Zsolt dönt, külön `docs:` commitban a terv forrásában.

Ellenőrizhető, módosítás nélkül: 0.1, 0.2, 0.4, 0.5, 0.11, 1.1, 1.6, 1.10, 1.11.

| Tétel | A mostani „Kész, ha” | Gond | Javaslat |
|---|---|---|---|
| 0.3 | `docker compose up` és `run --rm test` lefut | az „up lefut” nem mondja meg, mi a siker | minden szolgáltatás `healthy` vagy `Exited (0)`, a `/up` HTTP 200, a teszt zöld |
| 0.6 | a PR-en lefut, a runner és a GitHub kapcsolat működik | „működik” | egy PR-en a `CI Gate` zöld a self-hosted runneren, és egy szándékosan hibás commitnál piros |
| 0.7 | egy teszt-PR átmegy a sorban | a merge queue személyes fiók tárában nem érhető el (napló, 2026-11-27): így nem teljesíthető | a merge queue helyett a `strict` védelem (naprakész ág kötelező); a CODEOWNERS-re: egy modulon kívüli fájlt módosító PR-en a CODEOWNERS szerinti átnéző megjelenik |
| 0.8 | a minta szálban az ügynök a saját worktree-ben dolgozik, és a skillek betöltődnek | nem mondja, melyik szolgáltatónál; a Claude Code a fő példány skilljeit tölti be (`docs/t3-code.md`) | Claude Code és Codex szálban is: a `worktree-wait` 0, a `ft-*` skillek listázhatók, a teszt a worktree saját stackjén fut |
| 0.9 | a mérés a dokumentumban, a hosting-döntés ennek alapján | a döntés és a cél-válaszidők jóváhagyása nincs rögzítve | a hosting-döntés és a cél-válaszidők a tervben, Zsolt jóváhagyásának dátumával |
| 0.10 | minden alap teszt zöld | „alap teszt” nincs meghatározva | a `tests/Feature/Security` tesztjei, a `SourceHygieneTest` és a `SensitiveDataRedactorTest` zöld |
| 0.12–0.14 | nincs „Kész, ha” (a 26. pont csak felsorolja) | nem eldönthető | 0.12: egy szándékosan hibás image-et a telepítő automatikusan visszaléptet, a régi tovább szolgál; 0.13: a mentésből visszaállított rendszer darabszámai egyeznek, az idő rögzítve; 0.14: egy flag bérlőnként kapcsolható, alapból ki, teszttel |
| 0. szakasz | a 16. pont „kódolási szabályok” és „cél-válaszidők” tétele | a 25. B-ben nincs külön sor | a cél-válaszidők a 0.9 része (jóváhagyással), a kódolási szabályok az `AGENTS.md` és a skillek (igazolva: 0.4) |
| 1.2 | regisztrál, megerősít, belép, meghívást küld | a jelszó-visszaállítás a feladatban szerepel, a feltételben nem; a meghívott oldala hiányzik; a kötelező 2FA (4. pont) nincs benne | kiegészítés: jelszó-visszaállítás; a meghívott elfogadja és belép; a Tulajdonos 2FA nélkül nem fér a felülethez |
| 1.3 | a jogosultsági mátrix tesztekkel lefedett | a mátrix sehol nincs leírva; „lefedett” | előbb a mátrix (szerepkör × jogosultság, a 4. pont szintjeivel) a Core `AGENTS.md`-jében, Zsolt jóváhagyásával; utána minden cellára teszt |
| 1.4 | egy felhasználó két bérlőben, váltható | a váltás hatása nincs megadva | váltás után csak az új bérlő adata látszik; a bérlőt a kliens nem adhatja meg; a jogosultság kérésenként újraellenőrzött |
| 1.5 | az előtöltés működik, kézi kitöltés is | „működik”; a NAV-hívás külső rendszer | `Http::fake()`-kel tesztelt előtöltés és hibaág (NAV nem válaszol: kézi kitöltés); a NAV tesztkörnyezetében egy kézi próba; országonkénti kötelező mezők validációja |
| 1.7 | a számítások lefedettek, a kerekítés egységes | „lefedett”, „egységes” | egy rögzített kerekítési szabály; az 1.x ÁFA-számítási és -bontási eseteit (`VatCalculator`, `VatAllocation`) a 2.0 ugyanúgy adja (jellemző tesztek); lebegőpontos pénzösszeg nincs |
| 1.8 | egy modul bérlőnként be- és kikapcsolható | a kikapcsolt állapot hatása nincs megadva | kikapcsolt modulnál az útvonal 404 vagy 403, a menüpont rejtett, visszakapcsolás után az adat megvan; a csomagkorlát létrehozáskor ellenőrzött |
| 1.9 | a bejelentkezések és adatmódosítások naplózódnak | „adatmódosítások” túl tág, a mezők nincsenek megadva | a Core állapotváltoztató műveletei és a be- és kilépések (sikertelen is) naplózódnak: ki, bérlő, mikor, mit; titok nélkül; a bérlő csak a sajátját látja |
| 2.1 | a tartalom szerkeszthető, a SEO-meta és a nyelvi URL működik | ki és hol szerkeszt (fájl vagy admin)?; „működik” | rögzíteni a szerkesztés módját; minden oldal `/hu/...` és `/en/...` alatt 200, saját `title`, `description`, `hreflang` |
| 2.2 | a hozzájárulás naplózódik | a hozzájárulás előtti állapot hiányzik | hozzájárulás előtt nem szükséges süti nincs; a hozzájárulás verzióval és időbélyeggel tárolt; visszavonható |
| 2.3 | a rendszergazda kezeli a bérlőket, 2FA-val lép be | „kezeli” | lista, keresés, felfüggesztés, csomagmódosítás tesztelve; 2FA nélkül az `/admin` nem érhető el; ügyfél-felhasználó az `/admin`-on 403 vagy 404 |
| 2.4 | a végösszeg helyes minden csomagnál | az árak javaslatok (17. pont 1.) | az 5. pont példatáblázata minden csomagra, kiegészítőre és devizára teszt; az árak a végleges jóváhagyás után |
| 2.5 | a kupon beváltható, a kapcsoló működik | „működik” | a kód egyszer használatos; kód nélkül a speciális URL 404; kikapcsolva új beváltás nincs, a meglévő Barát bérlő megtartja; a beváltás rate limit alatt és auditálva |
| 2.6 | a demo bérlő létrejön és visszaáll | nincs megadva, mi tilos a demóban | a visszaállítás ütemezve fut (teszt); a külső kapcsolatok (számlázó, csatorna, e-mail) letiltva; a demo bérlő nem lát más bérlőt |
