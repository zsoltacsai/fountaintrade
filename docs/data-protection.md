# Adatvédelmi alapok (7a. szakasz): lefedettség és szeletterv

Állapot: 2026-12-09 (az S10 után; a záró lefedettségi tábla a 11. pontban van). A terv 7a. sora: „adatfeldolgozói szerződés sablon, sütikezelés, hozzájárulás-nyilvántartás, adatmegőrzési szabályok (EU, UK és USA-beli bérlőknek is)”; kész, ha az éles használat jogszerűen indulhat. A 21. pont szerint az Adatvédelmi alapok a Core és a Website rétegbe kerülnek, az országonkénti eltérések jelzése pedig az országmodulok helyett (amíg azok nincsenek) a Core-ba.

**Tervezet-szabály.** Minden jogi szöveg és sablon (adatfeldolgozói szerződés, adatvédelmi tájékoztató, süti-tájékoztató, a bérlőknek szóló sablonok) sablon, jogászi jóváhagyásig „tervezet”: a felületen sáv jelzi (`config/legal.php` → `reviewed: false`), a letöltött fájlban vízjel-sor áll, és ez a doksi is így tartja nyilván (5. pont). Jogi tanácsnak nem tekinthető; a jóváhagyás a tulajdonos (jogász) feladata, a lista a [`legal-todo.md`](legal-todo.md)-ban él, az ügyvédnek továbbítható kérdéslista a [`legal-review-questions.md`](legal-review-questions.md)-ben.

## 1. A 7a. szakasz pontjai

| Jel | Tétel | A feladat szövege szerint |
|---|---|---|
| D1 | Adatfeldolgozói szerződés (DPA) sablon | bérlő mint adatkezelő, platform mint adatfeldolgozó; magyar és angol; elfogadás nyilvántartással |
| D2 | Sütikezelés és hozzájárulás-nyilvántartás | nyilvános oldalak és alkalmazás |
| D3 | Adatmegőrzési szabályok | megőrzés, törlés, anonimizálás; számviteli megőrzési kivétel; bérlői export és törlés kérés kezelése |
| D4 | Adatalany-jogok | hozzáférés, helyesbítés, törlés, hordozhatóság |
| D5 | Adatvédelmi tájékoztató és adatkezelési leírás sablonok | a platformé és a bérlőknek (az ő vásárlóik felé) |
| D6 | EU, UK és USA bérlők eltérései | országfüggő kezelés |
| D7 | Audit-naplózás a személyes adat hozzáféréseire | ki, mikor, mihez fért hozzá |

## 2. Ami a repóban már megvan (2026-12-07, `main` `1e5aba5`)

**Core**
- Jogi dokumentumok: `Contracts\Legal\LegalDocuments`, `Legal\MarkdownLegalDocuments`, `config/legal.php`; három magyar szöveg (`resources/legal/hu/`: ÁSZF, adatkezelési tájékoztató, adatfeldolgozói szerződés; az S9 óta a DPA angol szövege és az EU/UK/US melléklet is megvan, az S10 óta az adatkezelési tájékoztatónak is van angol szövege); `/terms`, `/privacy`, `/dpa` (és `/{locale}/…`); „tervezet” sáv; angol felületen az ÁSZF magyar szövege „tájékoztató fordítás” jelzéssel (az ÁSZF-nek nincs angol szövege; az adatkezelési tájékoztatónak az S10, a DPA-nak az S9 óta van).
- Regisztráció: az ÁSZF és az adatkezelési tájékoztató elfogadása verzióval és időbélyeggel a `users`-ben (`terms_*`, `privacy_*`), hírlevél-hozzájárulás; a DPA elfogadása az S9 óta a regisztrációnál és a beállításokban (`core_dpa_acceptances`) történik.
- Hozzájárulás-napló: `core_consent_logs`, `Contracts\Privacy\ConsentLog` (csak `record`), `DatabaseConsentLog` (IP HMAC-hash, user agent, házirend-verzió, forrás), `ft:consent:prune` (730 nap).
- Audit: `core_audit_logs`, `AuditLog`/`AuditLogReader`, `/app/audit` (`core.audit.view`), `ft:audit:prune` (365 nap); **csak írási és hitelesítési események**, a személyes adat olvasásáról nincs bejegyzés.
- Bérlő: soft delete a modellen; a platform admin csak a státuszt állítja (`Active`, `Trial`, `Suspended`); törlési folyamat, export és késleltetés **nincs**.
- Egy `ProfileController::destroy` a felhasználót azonnal törli, ellenőrzés nélkül (nincs tulajdonos-ellenőrzés, nincs adatexport).

**Website (`app/` és `resources/js`)**
- Süti-sáv (`CookieConsent.vue`, `useConsent.ts`): az S4 óta minden oldalon megjelenik (nyilvános, bejelentkezési és alkalmazás-oldalak); a szerver a döntést a `vendolum_consent` sütiből is ismeri, és a sáv ebből tudja, hogy már döntöttél (új böngészőben nem kér újra). A süti-tájékoztató a `/cookies` oldalon, a saját döntés és az előzmény a `/app/settings/privacy` oldalon érhető el; a jogrendszer szerinti alapérték (USA: opt-out) csak bérlő-kontextusban él, a nyilvános oldalon szigorú opt-in.
- A süti-nyilvántartás (S3) és a süti-tájékoztató oldal (`/cookies`, S4) megvan; a süti-táblázat a nyilvántartásból generálódik. A Global Privacy Control jelzést (`Sec-GPC: 1`) a szerver az S3 óta kezeli.

**Customers**
- Vevőtörzs (név, e-mail, telefon, cím, adószám, megjegyzés); a vevő törlése végleges, de az S7 óta az érintetti kérelem (export, anonimizálás) a 7. szakasz szerint kezelhető; a POS (`customer_id`) és az Invoicing (vevő-pillanatkép a számlán) a vevőre hivatkozik, a törlés viselkedése nincs rögzítve (a `details.md` nyitott feladata).

**Egyéb**
- Mentés: `ops/backup` üzemeltetési mentés; a bérlői (üzleti) export a Backup modul feladata (8. szakasz), az még nincs meg.
- Az `Import` adatmegőrzése (`PruneImports`) és a hitelesítési naplók takarítása működik; más adatra megőrzési szabály nincs.

## 3. Hiányzó szeletek (egy szelet egy PR; sorrend)

Minden szelet az előzőnek a `main`-be olvadása után indul az `origin/main`-ről. Mindegyik tesztet, `en`/`hu` szöveget és a „tervezet” jelzést tartalmaz, ahol jogi szöveg van.

| # | Ág | Tartalom | Érinti | Kész, ha |
|---|---|---|---|---|
| S1 | `feat/data-protection-basics` | Ez a doksi, a szeletlista, a napló | docs | a lista a naplóban és itt rögzítve van |
| S2 | `feat/data-protection-regimes` | **D6**: jogrendszer-profilok (`eu`, `uk`, `us`, `other`) országkód szerint: jogszabály, felügyeleti hatóság, határidők (érintetti kérelem, incidens-bejelentés), hozzájárulási modell (opt-in/opt-out, GPC), adattovábbítási eszköz, számviteli megőrzési idő (ellenőrzendő jelzéssel), amerikai állam-jelző; `Contracts\Privacy\PrivacyRegimes`; a bérlő jogrendszere a profiljából | Core | egy bérlő országa alapján lekérdezhető a jogrendszer és annak szabályai; a szabályok forrása és „ellenőrzendő” jelzése látszik |
| S3 | `feat/data-protection-consent-state` | **D2 (háttér)**: süti-nyilvántartás (név, kategória, cél, élettartam, szolgáltató) egy helyen; a döntés szerveroldalon is olvasható (`ConsentState`, a `vendolum_consent` süti), GPC (marketing és elemzés tiltott); az alapérték egyelőre minden jogrendszerben szigorú opt-in, a jogrendszer szerinti alapérték az S4-ben készül; `ConsentLog::history`; visszavonás naplózása; a tájékoztató süti-táblázata a nyilvántartásból generálódik | Core, app | a szerver tudja, mit engedett a látogató; GPC esetén a marketing/elemzés tiltott; teszt |
| S4 | `feat/data-protection-consent-ui` | **D2 (felület)**: süti-sáv minden oldalon (nyilvános, auth, alkalmazás), `/cookies` süti-tájékoztató oldal (tervezet), `/app/settings/privacy`: saját hozzájárulások és előzmény, visszavonás; a jogrendszer szerinti alapérték (`ConsentState`: az `PrivacyRegimes` hozzájárulási modellje szerint, USA-bérlőnél opt-out alapérték, GPC esetén tiltás; a nyilvános oldalon marad a szigorú opt-in) | app, resources | a sáv az alkalmazásban is megjelenik és módosítható; a hozzájárulás naplózódik |
| S5 | `feat/data-protection-access-audit` | **D7**: `Contracts\Privacy\PersonalDataAccessLog`; `privacy.access.*` műveletek az audit naplóban (tárgy, darabszám, cél; érték soha); alkalmazva: Customers lista, Core tagok és bérlői adatlap, audit-megjelenítő, admin bérlő-adatlap, Invoicing számla, a későbbi export és adatalany-műveletek; külön megőrzési idő; szűrő az audit oldalon | Core, Customers, Invoicing, app | a felsorolt olvasások naplót írnak, a napló nem tartalmaz személyes adat értéket |
| S6 | `feat/data-protection-retention` | **D3 (szabályok)**: megőrzési nyilvántartás (adatkör, idő, jogalap, művelet: törlés/anonimizálás, számviteli kivétel), `Contracts\Privacy\RetentionPolicy`, jelentés-parancs, a hiányzó takarítások (lejárt meghívó, olvasott értesítés, lejárt export); `docs/data-retention.md` | Core, docs | minden adatkörnek van szabálya; a számviteli adat nem törlődik; a jelentés listázza |
| S7 | `feat/data-protection-data-subject-rights` | **D4**: kérelem-nyilvántartás (`core_privacy_requests`: típus, állapot, határidő a jogrendszer szerint, kezelő, napló); `PersonalDataSource` és `PersonalDataEraser` szerződések (címkézve, a modulok regisztrálják); megvalósítás: Customers (hozzáférés, helyesbítés, törlés/anonimizálás, hordozhatóság JSON/CSV), POS és Invoicing (hivatkozó adatok: a számviteli rész marad, a hivatkozás anonimizálódik), Purchasing (beszállítói kapcsolattartó); felület a Customers oldalon és az alkalmazás beállításai közt; a saját fiók exportja és törlése (tulajdonos-ellenőrzéssel) | Core, Customers, Pos, Invoicing, Purchasing, app | egy vevő adata exportálható és anonimizálható, a kérelem határidővel nyilvántartott |
| S8 | `feat/data-protection-tenant-lifecycle` | **D3 (bérlő)**: bérlői export-kérés (sorfeladat, letöltés, értesítés) és törlés-kérés (tulajdonos, jelszó-megerősítés, haladékidő `core_retention.tenant_delete_grace_days`, visszavonható, a platform admin látja); a haladékidő után törlés/anonimizálás a megőrzési szabályok szerint, a számviteli adat korlátozott hozzáféréssel marad; teljes üzleti export a Backup modul (8. szakasz) marad | Core, app, modulok (tag) | a törlés-kérés végigfut, a számlák megmaradnak, a személyes adat törlődik/anonimizálódik |
| S9 | `feat/data-protection-dpa` | **D1**: az adatfeldolgozói szerződés angol és magyar szövege jogrendszer-mellékletekkel (EU: SCC hivatkozás; UK: Addendum; US: szolgáltatói feltételek), 1–3. melléklet (a feldolgozás részletei, technikai intézkedések, al-adatfeldolgozók); az elfogadás nyilvántartása (`core_dpa_acceptances`: bérlő, elfogadó, verzió, időbélyeg, jogrendszer, IP-hash); regisztrációkor az elfogadás, verzióváltáskor újraelfogadás a tulajdonosnak; letölthető példány | Core, app, docs | minden bérlőnek van elfogadott DPA-rekordja, a verzióváltás újraelfogadást kér |
| S10 | `feat/data-protection-templates` | **D5**: adatvédelmi tájékoztató angol szöveg; a bérlőknek szóló sablonok (adatvédelmi tájékoztató a vásárlóik felé, adatkezelési nyilvántartás a 30. cikk szerint), a bérlő adataival és jogrendszerével kitöltve, letölthetően; az utolsó PR leírásában a lefedettségi tábla | Core, app, docs | a tulajdonos kitöltött sablont tölt le; a lefedettségi tábla a PR-ban |

Az S2 azért előz meg mindent, mert a határidők, a hozzájárulási modell, a megőrzési idő és a DPA-melléklet is a jogrendszertől függ.

## 4. Alapdöntések (a szeletek ezekre épülnek)

- **Szerepek.** A bérlő a vásárlói, munkatársai és kapcsolattartói adatainak **adatkezelője**, a platform (Fountainbridge, márka: Vendolum) **adatfeldolgozó**. A platform a regisztráló, a kapcsolattartó és a webhely-látogató adataira **saját adatkezelő**. Az adatkezelési tájékoztató (platform) és az adatfeldolgozói szerződés ezt a két szerepet külön tárgyalja; a bérlőknek szóló sablonok a bérlő adatkezelői szerepét szolgálják (S10).
- **Bővítés szerződéssel és címkével.** A modulok az adatalany-műveletekben a Core `Contracts\Privacy` szerződésein át vesznek részt (`PersonalDataSource`, `PersonalDataEraser`, `RetentionRule`), a container címkéjével, ahogy az `ImportTarget`. Modul modult nem hív; a szerződések additívak. Az `Architekt`-hatáskör miatt a szerződésváltozást minden PR leírásának „Szerződésváltozás” szakasza felsorolja.
- **Törlés vagy anonimizálás.** Ahol a számviteli törvény megőrzést ír elő (Magyarországon az Sztv. 169. §-a szerint a bizonylatok 8 évig), ott a személyes adat nem törölhető; ilyenkor a nyilvántartás korlátozott hozzáférésű marad, a nem kötelező mezők (megjegyzés, telefon, e-mail) törlődnek vagy anonimizálódnak. Ahol nincs ilyen kötelezettség, törlés. A hivatkozó rekord (`customer_id`) anonimizáláskor megmarad, a vevő adatai ürülnek: a statisztika és a számlalánc érintetlen. A külföldi megőrzési idők az S2-ben „ellenőrzendő” jelzéssel szerepelnek (könyvelő).
- **Határidők.** Érintetti kérelem: EU és UK egy hónap (meghosszabbítható), USA-ban állam szerint (Kaliforniában 45 nap, meghosszabbítható); az S2 jogrendszer-profilja tartja, a kérelem-nyilvántartás ebből számol határidőt. A pontos szabályokat jogász hagyja jóvá.
- **Hozzájárulási modell.** EU/UK: opt-in (elemzés és marketing alapból tiltott). USA: a követő sütik az „eladás/megosztás” tiltására vonatkozó jelzésig (GPC) engedhetők a bérlő-jogrend szerint; a nyilvános látogató országát nem ismerjük (nincs geo-IP), ezért a nyilvános oldalon a szigorúbb (opt-in) a mérvadó, a GPC mindenhol tiszteletben tartott.
- **Napló, nem adat.** A hozzáférési napló (S5) és a kérelem-nyilvántartás (S7) azonosítót, darabszámot és célt tárol, személyes adat értéket soha.
- **Nincs új függőség és nincs külső szolgáltatás.** A sablonok Markdownból (a meglévő `MarkdownLegalDocuments`), az export a meglévő sorfeladat-infrastruktúrából készül.

## 5. Jogászi jóváhagyásra váró szövegek

A szövegek forrása a megadott fájl; a „tervezet” jelzés a `config/legal.php` `reviewed` kapcsolójáig érvényes. A lista szeletenként bővül; az utolsó PR leírása a végleges lefedettségi táblát tartalmazza.

| Szöveg | Fájl | Állapot |
|---|---|---|
| Adatfeldolgozói szerződés (hu) | `resources/legal/hu/adatfeldolgozoi-szerzodes.md` | tervezet; S9: 1–3. melléklettel (feldolgozás részletei, technikai intézkedések, al-adatfeldolgozók), verzió `2026-12-07` |
| Adatfeldolgozói szerződés (en) | `resources/legal/en/adatfeldolgozoi-szerzodes.md` | tervezet (S9), a magyar szöveg fordítása |
| Adatkezelési tájékoztató (hu) | `resources/legal/hu/adatkezelesi-tajekoztato.md` | megvan, tervezet; S3 a süti-táblázatot generálja |
| Adatkezelési tájékoztató (en) | `resources/legal/en/adatkezelesi-tajekoztato.md` | tervezet (S10), a magyar szöveg fordítása; a verziója a `legal.version` (egyezik a magyarral) |
| Süti-tájékoztató (hu, en) | `resources/legal/{hu,en}/suti-tajekoztato.md` | tervezet (S4); a süti-táblázat a nyilvántartásból generálódik; a verziója egyezik a `core_privacy.policy_version` értékkel |
| Jogrendszer-melléklet (EU/UK/US, hu és en) | `resources/legal/{hu,en}/adatfeldolgozoi-szerzodes-melleklet-{eu,uk,us}.md` | tervezet (S9); az SCC-, UK Addendum- és CCPA-hivatkozások jogi ellenőrzésre várnak |
| Bérlői adatvédelmi tájékoztató sablon (vásárlók felé), adatkezelési nyilvántartás sablon (GDPR 30. cikk) | `resources/legal/{hu,en}/templates/ugyfel-adatkezelesi-tajekoztato.md`, `adatkezelesi-nyilvantartas.md` | tervezet (S10), verzió `2026-12-09`; a jogrendszer-függő bekezdések a `core::templates` fordításban vannak |
| Az érintetti kérelmekre adott válasz-sablonok (visszaigazolás, hozzáférés, helyesbítés, törlés, hordozhatóság, tiltakozás, meghosszabbítás, elutasítás) | `resources/legal/{hu,en}/templates/erintetti-kerelmek-valaszai.md` | tervezet (S10), verzió `2026-12-09` |

## 6. Nyitott kérdések a tulajdonosnak és a jogásznak

1. A tényleges adatfeldolgozók (e-mail-kézbesítő, fizetési és számlázási szolgáltató, tárhely helye) a `config/legal.php`-ban helyőrzők; a DPA 3. mellékletébe az igaziak kerülnek.
2. Az adattovábbítási eszköz az EGT-n kívülre (SCC-modul, UK Addendum, az USA-ban az adatvédelmi keret): jogász döntése.
3. A számviteli megőrzési idő és a bizonylat-megőrzés országonként (S2 jelzése alapján könyvelő).
4. Az USA-beli bérlők állami jogszabályai (Kalifornia mellett más államok): az S2 az állam-jelzőt tárolja, a részletes szabályok jogász jóváhagyásig csak tájékoztató jellegűek.
5. A 48 órás incidens-bejelentés a DPA-ban (a GDPR 33. cikke az adatfeldolgozótól „indokolatlan késedelem nélkül”-t kér; a 48 óra szerződéses vállalás): jogász hagyja jóvá.
6. Az angol ÁSZF nem része a 7a. szakasznak; az angol adatvédelmi szövegek (DPA: S9, adatkezelési tájékoztató: S10) elkészültek, jogi ellenőrzésre várnak.
7. A bérlői sablonok (S10) tartalmi helyessége: az adatkörök, a jogalapok és a megőrzési idők a `config/legal.php` és a megőrzési beállítások szerint töltődnek, de azt, hogy a bérlő tényleges adatkezelésére igaz-e, a bérlőnek és a jogásznak kell ellenőriznie; a nyilvántartás-sablon a rendszeren kívüli adatkezelést (bér, kamera, webshop) nem fedi.

## 7. Az érintetti jogok (S7)

Az S7 a hozzáférés, a helyesbítés, a törlés és az adathordozhatóság gyakorlati oldalát adja a bérlő adatkezelői szerepében (vevők, beszállítók), és a saját fiókra.

**Kérelem-nyilvántartás** (`core_privacy_requests`, `Contracts\Privacy\PrivacyRequests`). Egy sor = egy kérelem: típus (`access`, `rectification`, `erasure`, `portability`, `objection`), állapot (`open`, `completed`, `rejected`), tárgy típusa és azonosítója (`customer`, `supplier`, `user`), a bérlő jogrendszere, a beérkezés csatornája, a beérkezés, a határidő és az esetleges hosszabbítás, a kezelő. A határidőt a bérlő jogrendszere adja (`PrivacyRegime::requestDeadlineDays`, egyszeri hosszabbítás: `requestExtensionDays`); a nyilvántartás **személyes adat értéket nem tárol**, csak azonosítót és darabszámot. A műveletek (felvétel, lezárás, elutasítás, hosszabbítás) audit bejegyzést írnak (`privacy.request.*`).

**Adatforrások és törlők** (`PersonalDataSource`, `PersonalDataEraser`, címkézve, a modulok regisztrálják; a `TaggedPersonalDataSubjectRights` fogja össze). A tárgy típusa szerint:

| Tárgy | Modul | Hozzáférés/hordozhatóság | Törlés |
|---|---|---|---|
| `customer` | Customers | a vevő rekordja | anonimizálás: név `[anonymized #id]`, e-mail, telefon, adószám, cím, megjegyzés ürül, a vevő inaktív; a rekord és az azonosító marad |
| `customer` | Pos | a vevőhöz kötött eladások (azonosító, idő, összeg, megjegyzés) | az eladás marad (számviteli bizonylat), a szabad szövegű megjegyzés ürül; a `customer_id` hivatkozás marad |
| `customer` | Invoicing | a számlák, amelyek vevő-pillanatképének adószáma egyezik a vevő adószámával | semmi nem törlődik: a számla a törvényi megőrzési ideig érintetlen (`retained`, jogalap: `accounting_records`) |
| `supplier` | Purchasing | a beszállító rekordja | anonimizálás (mint a vevőnél), a bevételezések szabad szövegű megjegyzése is ürül (és az exportban szerepel); a bevételezések maradnak (`retained`) |
| `user` | app | a fiók adatai, a tagságok, a hozzájárulási döntések (JSON) | a fiók törlése tulajdonos-ellenőrzéssel |

A törlők sorrendje a `priority()` szerint: a vevő rekordját a Customers törlő utoljára anonimizálja, hogy az Invoicing a vevő adószámát még olvashassa. A törlés egy tranzakcióban fut; az eredmény (`anonymized`, `deleted`, `retained`, jogalap) a kérelem kimenetébe és egy `privacy.erased` audit bejegyzésbe kerül, érték nélkül.

**Idempotens felvétel, lapozás, hibakezelés.** Ha ugyanarra a személyre (tárgy típusa és azonosítója) azonos típusú **nyitott** kérelem van, a felvétel azt adja vissza (HTTP 200, `PrivacyRequests::findOpen`, a nyilvántartás tranzakcióban, zárolva ellenőrzi), másodikat nem hoz létre; lezárás után új felvehető. A lista lapozott (25/oldal, `PrivacyRequests::paginateForTenant`, `?page=`). Lezárt kérelem lezárása, elutasítása vagy hosszabbítása `PrivacyRequestClosed`-et dob, amit a vezérlő 409-re fordít (nem 500).

**Felület.** A Vevők oldalon soronként kérelmet lehet felvenni (típus és beérkezési csatorna); a `/app/privacy/requests` oldal (`core.privacy-requests` flag, `core.privacy.manage` jogosultság, alapból csak a Tulajdonos) a nyitott kérelmeket határidővel mutatja, a hozzáférési és hordozhatósági kérelemhez JSON vagy CSV letöltést ad, a törlési kérelemhez anonimizálást, és a kérelmet le lehet zárni, elutasítani (okkal) vagy egyszer meghosszabbítani. Az export a hozzáférési naplóba kerül (`privacy.access.exported`, cél: `data_subject_request`). A CSV exportban a képlet-kezdő karakterek (`=`, `+`, `-`, `@`) idézőjellel kezdődnek (táblázatkezelő-injekció ellen).

**Saját fiók** (`/app/settings/privacy`): „Adataim letöltése” (JSON: fiók, tagságok, hozzájárulások; titkos adat nélkül) és a fiók törlése. A törlés **elutasított**, ha a felhasználó valamelyik munkaterület egyetlen **aktív** tulajdonosa, a felfüggesztett tagság is számít (előbb másik tulajdonos kell, vagy a munkaterület törlése, lásd a 8. pontot); egyébként a törlés bejegyződik a nyilvántartásba, és lefut.

**Korlátok és nyitott pontok.**
- Az Invoicing-egyezés a vevő adószámán alapul (pontos egyezés); adószám nélküli vevőhöz nem talál számlát, mert a számla nem hivatkozik a vevő rekordjára. A számlák vevő-pillanatképe törvényi okból nem módosítható.
- A saját fiók exportja a hozzájárulási előzményből azt adja, amit a `ConsentLog::history` az aktuális munkaterületre és a fiókra visszaad.
- A beszállítói oldalon (Purchasing) még nincs külön gomb a kérelem felvételére; az API (`POST /app/privacy/requests`, `subject_type=supplier`) és a törlő megvan.
- Az audit naplóban korábban rögzített vevőnevek (`customers.customer.*`) nem íródnak át; a megőrzésüket az S6 szabályai kezelik.
- A válaszlevél-sablonok az S10 óta megvannak (10. pont); a jogi szövegek jogász jóváhagyásig tervezetek.

## 8. A bérlő életciklusa: export és törlés (S8)

A munkaterület tulajdonosa a `/app/privacy/workspace` oldalon (`core.tenant-lifecycle` flag, `core.privacy.manage` jogosultság, alapból csak a Tulajdonos) kérhet teljes személyesadat-exportot és a munkaterület törlését. A kérelmek a `core_tenant_lifecycle_requests` táblában vannak (`Contracts\Privacy\TenantLifecycle`); a tábla személyes adat értéket nem tárol.

**Export.** A kérés sorfeladatot indít (`BuildTenantExport`), amely a címkézett `TenantPersonalDataSource` forrásokból (`core.privacy.tenant-sources`: Core tagok és cégadatok, Customers, Purchasing) JSON fájlt ír a `core_privacy.export_disk` lemezre (alapból a `filesystems.default`), `tenant-exports/<bérlő>/<kérelem>-<véletlen>.json` útvonalra. A fájl `core_retention.tenant_export_days` (7) napig tölthető le; a letöltés a hozzáférési naplóba kerül (`privacy.access.exported`, cél: `tenant_export`, érték nélkül), a lejárt fájlt az `ft:tenant-exports:prune` törli. A kérelmezőt értesítés tájékoztatja. Ha egy export `core_retention.tenant_export_stale_hours` (2) óránál tovább `pending` marad (például elveszett sorfeladat miatt), a következő kérésnél `failed` állapotra kerül (`tenant.export.failed`, ok: `stale`), és új export indul; a késve befutó régi sorfeladat már nem ír. A teljes üzleti export (számlák, készlet) a Backup modul feladata marad.

**Törlés.** Csak a Tulajdonos kérheti, jelszó-megerősítéssel. A kérelem `core_retention.tenant_delete_grace_days` (30) napra van ütemezve; addig a Tulajdonos visszavonhatja, a tulajdonosok értesítést kapnak, a platform admin a bérlő oldalán látja az ütemezett törlést. A haladékidő után az `ft:tenants:purge` (naponta, `--dry-run` támogatott) lefuttatja a címkézett `TenantDataEraser` törlőket (`core.privacy.tenant-erasers`), a `priority()` szerint, a bérlő kontextusában, egy tranzakcióban; hiba esetén a kérelem `pending` marad az újrapróbálásig (`tenant.deletion.failed` audit). A kérés, a visszavonás és a végrehajtás a `tenants` sor zárolása (`lockForUpdate`) alatt, tranzakcióban fut, ezért két egyidejű kérés nem hoz létre két kérelmet, a visszavont vagy már lefutott kérelmet a végrehajtás nem futtatja újra (a kérelem sorát a végrehajtás zárolva újraolvassa), és a `tenant.deletion.executed` audit kérelmenként egyszer készül. A törlők csak a ténylegesen módosított sort számolják (a már anonimizált sor nem számít újra). A bejelentés dátuma az értesítés címzettjének nyelvén jelenik meg.

| Modul | Törlő | Mit tesz |
|---|---|---|
| Customers | `CustomerTenantData` | minden vevő anonimizálása (mint az S7-ben) |
| Purchasing | `SupplierTenantData` | minden beszállító anonimizálása, a bevételezések megjegyzése ürül; a bevételezések maradnak (`retained`) |
| Pos | `SaleTenantData` | az eladások szabad szövegű megjegyzése ürül; az eladás marad (`retained`) |
| Invoicing | `InvoicingTenantData` | a számlázó szolgáltatók és a NAV technikai felhasználó titkos adatai, az API tokenek, hozzáférések és a hívásnapló (`invoicing_api_calls`) törlődik; a számlák és az API-kérés-nyilvántartás (`invoicing_api_requests`: ügyfélkulcs, idempotencia-kulcs, külső hivatkozás, kérés-lenyomat, a számlához kötve) marad, a kettő összege a `retained` értéke (jogalap `accounting_records`) |
| Core | `CoreTenantData` | értesítések, meghívók, szerepkör-hozzárendelések és tagságok törlése; a cégadat kapcsolattartója anonimizálva (`[deleted]`), a bérlő titkai (`tenants.secrets`) törölve |

**A bérlő sora puha törléssel (`SoftDeletes`) marad.** A számviteli rekordok (számlák, eladások, bevételezések, pénztár, készletmozgás) a törvényi megőrzési ideig (Sztv. 169. §, 8 év) megmaradnak, ezért a `tenants` sor fizikai törlése nem lehetséges: a külső kulcsok miatt a gyerek-sorok is törlődnének. Emiatt az S8 egyetlen modulból sem töröl terméket, készletszintet vagy mozgást. A Katalógus és a Készlet fizikai törlését a Core `TenantDataPurge` (#138, `TenantDataPurger` címke: Készlet a Katalógus előtt, FK-biztos sorrendben) adja; ezt **csak a megőrzési idő letelte után** szabad hívni, ezért nem az S8 haladékidős törlése, hanem a megőrzés utáni végrehajtó hívja (9. pont).

**Korlátok és nyitott pontok.**
- **A DPA-elfogadások (`core_dpa_acceptances`) a munkaterület törlésekor megmaradnak:** az adatfeldolgozói szerződés elfogadásának időpontja, verziója, szövegének lenyomata, az elfogadó felhasználó azonosítója (a felhasználó törlésekor `NULL`) és a lenyomatolt IP és a böngészőazonosító a szerződés fennállásának és tartalmának bizonyítékai (GDPR 5. cikk (2) és 28. cikk; jogos érdek, jogi igények érvényesítése). A sor a munkaterülethez kötött (`tenant_id`, `cascadeOnDelete`), ezért a munkaterület végleges eltávolításakor törlődik; addig a törlés nem érinti. A megőrzési idő és a jogalap jogászi jóváhagyásra vár (6. pont).
- A felhasználói fiókok (`users`) nem törlődnek a munkaterület törlésekor: a fiók más munkaterületen is tag lehet; a saját fiók törlése külön jog (7. pont).
- Az Import modul (feltöltött fájlok és sorok naplója) és a Billing (`billing_trial_claims` ujjlenyomatok, előfizetési események) nem regisztrál `TenantDataEraser`-t: az Import AGENTS-láncához és a Billinghez ebben a szeletben nem nyúltunk. Az Import fájljait az `ft:import:prune` a lejárati ideje után törli; a Billing modul tulajdonosának feladata a törlő felvétele.
- A fizikai törlés a számviteli megőrzési idő után (a bérlő összes számviteli sorának lejártakor) a 9. pontban leírt `ft:tenants:finalize`; a `tenants` sor `deleted_at` értéke jelzi, mikor kezdődött a megőrzés.
- A meglévő mentések (backup) a saját megőrzési idejük szerint tartalmazhatják a törölt adatot; ezt a Backup modul dokumentációja és az adatkezelési tájékoztató írja le.

## 9. Határidő-emlékeztető és a megőrzés utáni végrehajtó

Három ütemezett parancs (naponta, `withoutOverlapping`) zárja le az S6 és az S8 nyitott pontjait. A modulok nem kerülnek a Core-ba: a Core a címkézett szerződéseken keresztül hívja őket.

**Határidő-emlékeztető (`ft:privacy:remind-deadlines`, `--dry-run`).** A nyitott érintetti kérelmek (7. pont) hatályos határideje `COALESCE(extended_until, due_at)`; a törvényi egy hónap a rendszerben `PrivacyRegime::requestDeadlineDays` (30 nap), a meghosszabbítás `requestExtensionDays`. A parancs a munkaterület tulajdonosainak (`TenantOwners`) egyszer `due_soon` értesítést küld, ha a határidő `core_retention.request_reminder_days` (7) napon belül van, és egyszer `overdue` értesítést, ha lejárt (`PrivacyDeadlineNotification`, adatbázis csatorna). Az értesítés csak a kérelem típusát és a dátumot tartalmazza, az érintett azonosítóját és adatát nem. A jelölés a `core_privacy_request_reminders` tábla (`request_id`, `kind` = `due_soon`/`overdue`, `sent_at`; egyedi `(request_id, kind)`; új tábla, hogy a `core_privacy_requests` sémája ne változzon és a compat-próba az előző kiadás tesztjével fusson); a jelölés az értesítés **előtt**, feltételesen készül (`INSERT IGNORE` az egyedi kulcsra), és csak a sikeres beszúrás küld értesítést, így két egyidejű futás nem duplázza; a meghosszabbítás (`extend`) a kérelem jelölőit törli, így a hosszabbított határidő előtt újra jön emlékeztető. Lezárt kérelemre, platform-szintű (bérlő nélküli) kérelemre és törölt munkaterületre nem küld.

**Lejárt számviteli rekordok anonimizálása (`ft:retention:anonymize-expired`, `--dry-run`).** A Core `Contracts\Privacy\ExpiredRecordRetention` minden munkaterületre (a törölteket is) kiszámolja a határnapot: `now − accountingRetentionYears` éve január 1-je (a jogrend szerinti számviteli idő, HU 8 év), és csak olyan szabályra, amelynek `accounting` kivétele van és az időszaka `accounting` (`cutoffFor`, a `RetentionPolicy::mayDelete` is jóváhagyja). A modulok `ExpiredRecordAnonymizer`-t (`core.privacy.expired-record-anonymizers` címke) regisztrálnak; a számla, az eladás és a bevételezés **nem törlődik**, csak a személyes pillanatkép ürül, az összegek és a dátumok maradnak:

| Modul | Szabály | Mi ürül a határnap előtti rekordokon |
|---|---|---|
| Invoicing | `invoicing.invoices` (számla dátuma, `invoice_date` vagy a létrehozás napja) | a vevő neve (`[anonymized]`), adószáma, címe, a megjegyzés, a készítő azonosítója; az ország marad |
| Pos | `pos.sales`: az eladás (`completed_at`) és sorai, a visszáru (`returned_at`) és sorai, a napi zárás (`closing_date`) | eladás: vevő-hivatkozás, megjegyzés, pénztáros; sorok (eladás és visszáru): a leírás `[anonymized]`; visszáru: ok, pénztáros; napi zárás: megjegyzés, készítő |
| Purchasing | `purchasing.receipts`: a bevételezés (`received_at`) és sorai | a beszállító hivatkozása és neve, a megjegyzés, a készítő azonosítója; a sorok leírása `[anonymized]` |

A lépés ismételhető (csak a még nem anonimizált sorokat érinti, 1000-es darabokban), egy munkaterületen és szabályon belüli hiba nem akasztja meg a többit (`report`). Ha volt változás, `privacy.retention.anonymized` audit bejegyzés készül (szabály, határnap, darabszám, érték nélkül). A Cash, az Inventory, a ReceiptData és a Billing számviteli rekordjaihoz még nincs anonimizáló (nyitott pont), a számlák sorai szabad szöveget (`description`) tartalmazhatnak, ezt a szelet nem vizsgálja.

**Csak ellenőrzött számviteli idejű jogrendre fut.** A határnapot (`cutoffFor`) a végrehajtó és a végleges eltávolítás is csak akkor számolja, ha a bérlő országának számviteli ideje ellenőrzött (`PrivacyRegime::accountingRetentionVerified`, jelenleg csak HU: `core_privacy_regimes.verified_retention_countries`), és az évek száma pozitív. A nem ellenőrzött országú munkaterületet kihagyja, és `retention.unverified_accounting_period_skipped` figyelmeztetést naplóz (szabály, ország). A kihagyás a `core_retention.allow_unverified_accounting_retention` (alapból `false`, a telepítés konfigurációjában állítható) beállítással felülírható, a jogrend alapértelmezett idejét használva; ezt csak a könyvelői jóváhagyás után szabad bekapcsolni. A `cutoffFor` hibája (például ismeretlen szabály vagy ország) nem szakítja meg a futást: `report` és kihagyás.

**A munkaterület végleges eltávolítása (`ft:tenants:finalize`, `--dry-run`).** Az S8 törlés után puha törléssel maradt munkaterület akkor kerül végleges eltávolításra (`Contracts\Privacy\TenantFinalization::finalizeDue`), ha a törlési kérelme `completed`, és **minden** számviteli szabályra a határnap (`cutoffFor`) későbbi, mint a `tenants.deleted_at`, azaz a törlés napja utáni számviteli idő lejárt (HU: a törlés évét követő 8. év elején). Ekkor egy tranzakcióban lefut a Core `TenantDataPurge` (a Készlet a Katalógus előtt, a Billing és a többi `TenantDataPurger`), majd a `tenants` sor fizikai törlése (a külső kulcsok a többi sort is törlik), utána az export fájlok könyvtára (`tenant-exports/<bérlő>`). Hiba esetén a tranzakció visszaáll, és a munkaterület a következő futásig megmarad. Az audit napló bejegyzései (`tenant.finalized`, érték nélkül) a saját megőrzési idejük szerint maradnak (`ft:audit:prune`). Az export fájlok könyvtárának törlése a tranzakció **után**, külön fut: a hibája nem dob, `report` készül, és a `tenant.finalized` audit `exports_removed: false` értékkel marad (a könyvtárat ilyenkor kézzel kell eltávolítani). A parancs csak a `completed` törlési kérelemmel rendelkező munkaterületekre hat, a többi puhán törölt munkaterületet nem érinti.

A Billing ebben a szeletben kapott `TenantDataPurger`-t (előfizetések, események, kupon-beváltások, próba-igénylések és értesítési napló): az `restrictOnDelete` külső kulcsok miatt enélkül a munkaterület fizikai törlése nem lett volna lehetséges. A `billing_trial_claims` lejárt sorait a Billing életciklus-futtatója (`ft:billing:lifecycle:run`, `TrialClaims::prune`) már törli (`billing.claim_retention_months`, 24 hónap); a futtató ütemezése a Billing flagjeitől függ (`docs/data-retention.md`).

**Nyitott pontok.** Cash, Inventory, ReceiptData és Billing számviteli rekordjainak anonimizálója; a számlasorok szabad szövege; a Pos offline ütközések (`pos_offline_conflicts`: `detail`, `resolution_note`, a tárolt `payload` az eladás képét tartalmazhatja), amelyeket az anonimizáló nem érint, csak a munkaterülettel együtt törlődnek; az Import fájljainak törlése a munkaterület eltávolításakor (az `ft:import:prune` a saját lejárata szerint törli); a mentések megőrzése. A határnap a naptári év elejére kerekít (óvatos: legfeljebb egy évvel később anonimizál, mint a törvényi határ); a pontos kezdőnap a könyvelő jóváhagyására vár (5. és 6. pont).

## 10. Sablonok a bérlőknek és az angol tájékoztató (S10)

Az S10 a D5 tétel: a platform angol adatkezelési tájékoztatóját (`resources/legal/en/adatkezelesi-tajekoztato.md`, a magyar fordítása, `/privacy` angol felületen már nem „tájékoztató fordítás”), és három letölthető sablont ad a bérlőnek, aki a saját vásárlói, beszállítói és munkatársai adatainak **adatkezelője**.

| Sablon | Kulcs (`TenantPrivacyTemplates`) | Fájl | Mire való |
|---|---|---|---|
| Adatkezelési tájékoztató a vásárlók felé | `customer_privacy_notice` | `templates/ugyfel-adatkezelesi-tajekoztato.md` | amit a bérlő a boltban és a weboldalán kitesz: adatkörök, jogalapok, megőrzés, címzettek, jogok, panasz |
| Adatkezelési tevékenységek nyilvántartása (GDPR 30. cikk) | `processing_record` | `templates/adatkezelesi-nyilvantartas.md` | a bérlő nyilvántartása: adatkezelő, adatfeldolgozó, tevékenységek, címzettek, harmadik országbeli továbbítás, törlési határidők, intézkedések |
| Válaszlevelek az érintetti kérelmekre | `request_responses` | `templates/erintetti-kerelmek-valaszai.md` | visszaigazolás, hozzáférés, helyesbítés, törlés (számviteli kivétellel), hordozhatóság, tiltakozás, határidő-hosszabbítás, elutasítás |

- **Kitöltés.** A `Contracts\Legal\TenantPrivacyTemplates::forTenant(bérlő, kulcs, nyelv, ?kérelem)` a `MarkdownLegalDocuments`-szel (a DPA-val azonos motor) tölti ki a sablont: a bérlő cégadatai (`controller.*`: név, székhely, adószám, e-mail, telefon, a `core_tenant_profiles`-ból, `Legal\TenantLegalDetails`), a bérlő jogrendszere (`PrivacyRegimes::forTenant`: jogszabály, felügyeleti hatóság, a kérelmek határideje és meghosszabbítása, az incidens-bejelentés ideje, hozzájárulási modell, adattovábbítási eszköz, számviteli megőrzési év) és a megőrzési beállítások (`core_audit.retention_days`, `core_retention.tenant_delete_grace_days`, `tenant_export_days`). A jogrendszer-függő bekezdések (jogok, jogalapok, továbbítás, hozzájárulás) a `core::templates` fordításból jönnek: EU és UK a GDPR jogai, USA az állami jogok és a „sale/share” leiratkozás, egyéb ország általános szöveg. Ha a számviteli idő nincs könyvelővel megerősítve, a sablonban figyelmeztetés áll.
- **Hiányzó adat.** Ha a bérlő profiljából egy adat hiányzik, a sablonban `[szögletes zárójeles]` helyőrző marad (`config/legal.php` `controller.*`, `request.*`), nem üres hely vagy `{{…}}`.
- **Kérelemhez kötött levelek.** A `GET /app/privacy/requests/{id}/response-letters` a levelek csomagját a kérelem ügyszámával (`#id`), típusával, beérkezési, hatályos határidejével és meghosszabbított határidejével tölti ki. Az érintett azonosítóját (`subject_id`) és adatát soha nem tartalmazza (teszt őrzi). A kérelem-nyilvántartás minden során megjelenik a link (nyitott, lezárt és elutasított kérelemnél is).
- **Felület.** `GET /app/settings/tenant/privacy-templates` (Munkaterület-beállítások, „Adatvédelmi sablonok”): a három sablon előnézete és letöltése Markdown fájlként (`GET …/privacy-templates/{kulcs}`). Jogosultság: `core.privacy.manage` (tulajdonos), kapcsoló: `core.tenant-settings` (a kérelemhez kötött levél: `core.privacy-requests`).
- **Tervezet.** Amíg a `config/legal.php` `reviewed` értéke `false`, a felületen sáv jelzi, a letöltött fájl első sora „tervezet” megjegyzés (`core::templates.download.draft_line`). A sablonok verziója `legal.documents.<kulcs>.version` (`2026-12-09`).
- **Nem rész.** A sablonok nem jogi tanácsok; a nyilvántartás-sablon csak a FountainTrade által kezelt adatokat sorolja (vevők, számlák, POS, beszerzés, felhasználók, kérelmek), a bérlő rendszeren kívüli adatkezelését (bér, kamera, webshop) a bérlőnek kell kiegészítenie. A megőrzési nyilvántartás (`docs/data-retention.md`) és a sablonok szövege külön karbantartott; a megőrzési idők a sablonban a konfigurációból, az adatkörök felsorolása kézzel írt.

## 11. Záró lefedettségi tábla (7a. szakasz, S1–S10)

A terv 7a. sora: „adatfeldolgozói szerződés sablon, sütikezelés, hozzájárulás-nyilvántartás, adatmegőrzési szabályok (EU, UK és USA-beli bérlőknek is)”. Az „Állapot” a kód állapota; a jogi szövegek (és a sablonok) minden sorban **jogászi jóváhagyásra várnak**, a jóváhagyásig „tervezet” jelzéssel jelennek meg (5. pont).

| Szelet | PR | Tétel (D) | Állapot | Jóváhagyásra váró szöveg |
|---|---|---|---|---|
| S1 | #112 | Szeletterv, a doksi (D1–D7 keret) | kész, beolvadt | – |
| S2 | #116 | D6: jogrendszer-profilok (EU, UK, US, egyéb), határidők, hozzájárulási modell, adattovábbítási eszköz, számviteli idő „ellenőrzendő” jelzéssel | kész, beolvadt | a jogszabály- és határidő-adatok, a számviteli megőrzési idők (könyvelő/jogász) |
| S3 | #120 | D2 háttér: süti-nyilvántartás, szerveroldali döntés, GPC, visszavonás naplózása | kész, beolvadt | – |
| S4 | #129 | D2 felület: süti-sáv, `/cookies`, `/app/settings/privacy`, jogrendszer szerinti alapérték | kész, beolvadt | süti-tájékoztató (hu, en) |
| S5 | #124 | D7: hozzáférési naplózás (`privacy.access.*`), külön megőrzés, szűrő | kész, beolvadt | – |
| S6 | #125, #147 | D3: megőrzési nyilvántartás és jelentés, takarítások (#125); határidő-emlékeztető, megőrzés utáni anonimizálás, végleges eltávolítás (#147) | kész, beolvadt | a megőrzési idők és a számviteli kerekítés (könyvelő) |
| S7 | #140 | D4: kérelem-nyilvántartás, hozzáférés, helyesbítés, törlés/anonimizálás, hordozhatóság (vevő, beszállító, saját fiók) | kész, beolvadt | – |
| S8 | #144 | D3 bérlő: export- és törlés-kérés, haladékidő, végrehajtás | kész, beolvadt | – (az értesítő szövegek felületi fordítások) |
| S9 | #126 | D1: adatfeldolgozói szerződés (hu, en), EU/UK/US melléklet, elfogadás-nyilvántartás, újraelfogadás | kész, beolvadt | DPA (hu, en) és a három jogrendszer-melléklet |
| S10 | ez a PR | D5: angol adatkezelési tájékoztató; bérlői sablonok (vásárlói tájékoztató, 30. cikk nyilvántartás, válaszlevelek) kitöltve és letölthetően; a sablonok az elektronikus nyugta (#161) vevő-e-mail-címét is tartalmazzák | kész, a PR-ban (ellenőrzés: lent) | adatkezelési tájékoztató (en), a három bérlői sablon (hu, en) |

**A 7a. tételei szelet szerint:** D1 → S9; D2 → S3, S4; D3 → S6, S8 (és az #147 végrehajtó); D4 → S7; D5 → S1 (platform hu), S10 (platform en, bérlői sablonok, válaszlevelek); D6 → S2 (és az S4, S9, S10 a jogrendszerből dolgozik); D7 → S5.

**Szándékosan nyitva maradt (nem blokkolja a 7a. tételeit):** Cash, Inventory, ReceiptData és Billing számviteli rekordjainak anonimizálója; a számlasorok szabad szövege; a `pos_offline_conflicts` (a függő ütközésben tárolt vevő-e-mail-címet a `pos.offline_conflict_email` szabály már törli; a többi tartalma nem); az Import fájljainak törlése a munkaterület eltávolításakor; a beszállítói oldal kérelem-gombja; a privát API `show` hozzáférés-naplózása; a mentések megőrzése (`docs/data-protection.md` 9. pont, `docs/data-retention.md`).

**Ami nincs kipróbálva:** valódi S3 (RustFS-sel tesztelt); a letöltött Markdown szövegek jogi tartalma; a külföldi (EU-n kívüli) számviteli megőrzési idők; a teljes helyi `docker compose run --rm ci` és a GitHub `CI Gate` az S10-re (lásd a PR-t).
