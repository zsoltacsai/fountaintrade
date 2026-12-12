# Pilot-felkészültség: hézagelemzés

Állapot: 2026-12-09 (a `main` a `9550e49b` után). A kérdés: **mi hiányzik ahhoz, hogy az első pilot bérlő élesben használja a rendszert**. Az elemzés a gyökér `AGENTS.md`, a terv (1., 25., 26. pont), a [`go-live-checklist.md`](go-live-checklist.md), a `docs/operations/**`, az `ops/**`, a [`../legal-review-questions.md`](../legal-review-questions.md), a [`../pilot-install-checklist.md`](../pilot-install-checklist.md) és a friss átadási bejegyzések olvasásán alapul. Kódot és dokumentumot olvastam; **valódi VPS-en, GitHubon, GHCR-ben, külső S3-on vagy levelezőszolgáltatónál semmit nem próbáltam ki**, és ezt az elemzés nem is állítja.

A döntéseket, amelyek a Tulajdonosé, nem én hozom meg: azokat az [`owner-decisions.md`](owner-decisions.md) gyűjti lehetőségekkel és ajánlással.

## 1. Összkép

Az üzemeltetési réteg (kék-zöld telepítő, mentés, figyelő, TLS, hibafigyelés, gazdagép-előkészítés) **kódban és helyi tesztben kész**, a leírások részletesek ([`README.md`](README.md), [`install.md`](install.md), [`routine.md`](routine.md), [`vps-acceptance.md`](vps-acceptance.md)); valódi gépen csak az Ubuntu-előkészítés futott le ([`vps-bootstrap-2026-12-08.md`](vps-bootstrap-2026-12-08.md)). A hézag ezért nem elsősorban újabb szkript, hanem:

1. **Döntések, amelyek nélkül a kész eszközök nem élesíthetők** (S3, SMTP, szívverés, jogi átnézés, könyvelői válaszok, pilot bérlő): [`owner-decisions.md`](owner-decisions.md).
2. **A pilot bérlő bevezetésének teljes hiánya dokumentumban**: nincs onboarding-menet, nincs átállási útmutató az Import átállási riportjához, nincs tanítási és hibaelhárítási anyag.
3. **Nincs alkalmazásszintű éles-indulási őr**: az `ft-bootstrap check-env` csak a gazdagép környezeti fájlját nézi; azt, hogy a `BILLING_MODE`, a `legal.reviewed`, a levelezés, a platform-adminok, a hibafigyelés és a mentés ténylegesen rendben van-e, semmi nem jelzi.
4. **Nincs visszajelzési és hibabejelentési csatorna** a pilot bérlőnek (a hibaoldal hibahivatkozást ad, de nincs hová írni vele, és nincs feldolgozási rend).
5. **Néhány apró ellentmondás és hiányzó útmutató** (levelezés, titok-leltár, a hosting-szolgáltató neve).

## 2. Jelölések

| Jel | Jelentés |
|---|---|
| **Kész** | kódban és helyi tesztben megvan, leírása is |
| **Leírva, nincs kipróbálva** | a leírás és az eszköz megvan, valódi gépen/szolgáltatónál nem futott |
| **Hézag, megvalósítható** | kódban vagy dokumentumban megvalósítható, külön PR-ban (3. pont) |
| **Owner-döntés** | a Tulajdonosé; lehetőségek és ajánlás: [`owner-decisions.md`](owner-decisions.md) |

## 3. Hézagok területenként

### (a) Üzemeltetési ellenőrzőlista és runbook

| # | Téma | Ami van | Hézag | Jelölés | PR |
|---|---|---|---|---|---|
| a1 | Deploy | `ft-deploy install/deploy`, [`install.md`](install.md) 8. pont, [`vps-acceptance.md`](vps-acceptance.md) T1–T16 | A kiadás napjának lépései három helyen vannak ([`go-live-checklist.md`](go-live-checklist.md) 5., [`../pilot-install-checklist.md`](../pilot-install-checklist.md) 3., [`install.md`](install.md) 8.); nincs időrendi, kapukkal ellátott, **bizonyítékot kérő** (dátum, ki, kimenet) futtatókönyv, amely az `ft:preflight`-ot is behívja | Kész: [`go-live-runbook.md`](go-live-runbook.md) (kapuk, jegyzőkönyv; valódi gépen nincs végigjátszva) | PR4 |
| a2 | Rollback | `ft-deploy rollback`, automatikus visszalépés, T7–T8, [`../pilot-install-checklist.md`](../pilot-install-checklist.md) 9. | A döntési rend (visszalépés, flag kikapcsolása vagy visszaállítás: melyiket mikor) nincs egy helyen a pilot-ügyfél szemszögéből; valódi gépen nincs kipróbálva | Döntési rend kész: [`go-live-runbook.md`](go-live-runbook.md) 2. pont; valódi gépen nincs kipróbálva | PR4 |
| a3 | Mentés és visszaállítási próba | `ft-backup`, `ft-backup-report`, [`../backup.md`](../backup.md), B1–B11 | A külső tároló szolgáltatója és a titkosítási kulcsok őrzése nincs eldöntve; nincs kitölthető **jegyzőkönyv-sablon** a próbához (idő, RTO/RPO, a visszafejthetőség kézi ellenőrzése, B6) | Owner-döntés (D1, D2); a sablon: Hézag, megvalósítható | PR4 |
| a4 | Monitoring, szívverés | `ft-monitor`, `ft-alert-webhook`, `FT_MONITOR_PING_URL_FILE`, [`../monitoring.md`](../monitoring.md) | A szívverés- és riasztási szolgáltató nincs kiválasztva; a beállítás lépései szolgáltatófüggetlenül nincsenek leírva; a próbariasztás (M2, M8) nincs lefuttatva | Útmutató kész: [`heartbeat.md`](heartbeat.md); a szolgáltató: Owner-döntés (D4); a próbariasztás (M2, M8) nincs lefuttatva | PR4 |
| a5 | Hibafigyelés | opcionális, alapból KI ([`error-reporting.md`](error-reporting.md)) | Döntés kell, hogy a pilot alatt bekapcsolják-e, és hol fut a fogadó | Owner-döntés (D8) | – |
| a6 | Titkok és `APP_KEY` őrzése | [`../app-key-rotation.md`](../app-key-rotation.md), [`install.md`](install.md) 5. pont, `ft-bootstrap secrets` | Nincs **titok-leltár** (melyik titok hol van, ki fér hozzá, mi történik az elvesztésekor, hogyan állítható helyre, ki a második kulcsőrző); az őrzés módja nincs eldöntve | Leltár kész: [`secrets-inventory.md`](secrets-inventory.md); a második kulcsőrző és az offline másolat: Owner-döntés (D2) | PR4 |
| a7 | E-mail: SMTP, SPF, DKIM, DMARC | a [`go-live-checklist.md`](go-live-checklist.md) egyetlen sora; a `MAIL_*` lista a pilot-ellenőrzőlistában | **Nincs beállítási útmutató**: DNS-rekordok, a küldő cím, próbalevél, a meghívó végpontok közti próbája, hibák. A `compose.prod.yaml` a `MAIL_SCHEME`-et és a `MAIL_FROM_NAME`-et nem adja át, a `MAIL_FROM_ADDRESS` alapértéke üres: ellenőrizendő, hogy ez éles küldéshez elég-e | Útmutató kész egy korábbi PR-ban: [`email.md`](email.md) (Resend; a szolgáltató: D3) | – |
| a8 | Domain és TLS | `ft-tls`, [`tls.md`](tls.md), S1–S16 | Valódi CA-val és DNS-sel nincs kipróbálva; a DNS-szolgáltatót és a gazdanevet a Tulajdonos adja | Leírva, nincs kipróbálva; Owner-döntés (D12) | – |
| a9 | A `go-live-checklist.md` ellentmondásai | | (i) a hosting-szolgáltató: a [`README.md`](README.md) és a [`../load-test.md`](../load-test.md) a Hostingert írja, a terv, a [`../pilot-install-checklist.md`](../pilot-install-checklist.md) és a `config/legal.php` (`hosting.provider`) a Contabót; ez a jogi szövegekbe (adatfeldolgozók) is kerül. (ii) a 2. pont (a második CI-futtató eltávolítása, `down --volumes`) **kiadás-napi, Tulajdonos által jelzett lépés**; ebben a munkában tilos | Owner-döntés (D11); (i) javítása a döntés után | – |

### (b) A pilot bérlő bevezetése

| # | Téma | Ami van | Hézag | Jelölés | PR |
|---|---|---|---|---|---|
| b1 | A pilot bérlő és az átállás idővonala | a terv 25. F és 26. pontja: belső pilot, az 1.x-en marad a bolt a paritásig | Nincs kijelölt bérlő, időpont, felelős és „mikor megy a bolt a 2.0-ra” mérföldkő | Owner-döntés (D10) | – |
| b2 | Onboarding-menet | a regisztráció, a Barát kód és a comped hozzárendelés kódban megvan ([`../modules/Billing/details.md`](../modules/Billing/details.md)); a flagek: [`../pilot-install-checklist.md`](../pilot-install-checklist.md) 4. | **Nincs bevezetési dokumentum**: ki, mit, milyen sorrendben csinál egy új bérlőnél (fiók, 2FA, csomag, modulok, flagek, cégadatok, NAV/számlázó, szerepkörök, meghívók, törzsadat, kassza, első nap, lezárás) | Hézag, megvalósítható | PR3 (kész: [`../pilot/`](../pilot/README.md)) |
| b3 | Import átállási riport használata | az áttekintő és a CSV-jelentés kész ([`../modules/Import/details.md`](../modules/Import/details.md), a 2026-12-09-i bejegyzés) | Nincs **átállási útmutató**: a sorrend, a szárazfutás, a hibajelentés olvasása, a visszavonás (`import.undo` flag, a pilot-telepítés lépése), a jelentés mentése átállási bizonyítékként. A nyitó számlák és ügyfélegyenlegek **nincs célmodell**: ezt a pilot ügyfélnek előre jelezni kell. Az Axel `Csoport` → kategória megfeleltetés és a mintafájlok a Tulajdonosnál | Hézag, megvalósítható; a mintafájlok és a leképezés: Owner-döntés (D10) | PR3 (kész: [`../pilot/`](../pilot/README.md)) |
| b4 | Tanítási és hibaelhárítási anyag | a jogi sablonok (S10) és a modulleírások fejlesztőknek | **Nincs végfelhasználói tanítási anyag és nincs „mit tegyek, ha” lap a bérlőnek** (meghívó nem érkezik meg, 2FA-kizárás, offline kassza ütközés, import-hiba, NAV-hiba, a hibahivatkozás használata) | Hézag, megvalósítható | PR3 (kész: [`../pilot/`](../pilot/README.md)) |
| b5 | Szerződéses és jogi keret | az ÁSZF, a tájékoztató és a DPA tervezetként ([`../legal-review-questions.md`](../legal-review-questions.md)), `legal.reviewed = false` | Jogi átnézés nincs; a `config/legal.php` helyőrzői (`[A szolgáltató teljes neve]` stb.) kitöltetlenek; a `reviewed` kapcsoló **fájlértékű** (nem környezeti változó), a váltás kiadást jelent | Owner-döntés (D5) | PR2 jelzi |

### (c) Éles-indulási őrök kódban

| # | Téma | Ami van | Hézag | Jelölés | PR |
|---|---|---|---|---|---|
| c1 | Gazdagép-szintű env | `ft-bootstrap check-env` (kötelező változók nevei, fájlmód, `OWNER` helyőrző) | Az alkalmazás **tényleges konfigurációját** nem látja | Kész (a saját feladatára) | – |
| c2 | Indulás-őr | `ProductionConfigurationGuard` (debug, cookie) | Csak biztonsági minimum; a go-live feltételeit (levelezés, jogi állapot, számlázási mód, platform-adminok, hibafigyelés, mentés frissessége, kulcsok) nem ellenőrzi | Hézag, megvalósítható | PR2 |
| c3 | `ft:preflight` | – (nincs ilyen parancs) | Egy **csak olvasó** artisan parancs: ellenőrzésenként `OK` / `WARN` / `FAIL` és magyarázat, titkot soha nem ír ki, `--json`, `--strict`, kilépési kód; lefedi a `BILLING_MODE` / szolgáltató / kulcs együttállását, a `legal.reviewed` kapcsolót és a helyőrzőket, a levelező és a platform-adminok beállítását, az S3-írást/olvasást, a hibafigyelést, a mentés frissességét a figyelő állapotfájljából, az ütemező szívverését és a törzsadat-szinkront (`ft:reference:seed`) | Hézag, megvalósítható | PR2 |
| c4 | Telepítőbe kötés | a telepítő `ft:smoke`-ot futtat | A `ft:preflight` **nem kerül automatikusan a telepítőbe** ebben a munkában: a telepítő a DevOps/Architekt hatásköre, és a preflight nem blokkolhatja a visszalépést. A futtatókönyv kézi, kapuként hívja (`--strict`); a telepítőbe kötés a pilot után, külön döntéssel | Javaslat | PR4 (futtatókönyv) |

### (d) Pilot visszajelzési és hibabejelentési csatorna

| # | Téma | Ami van | Hézag | Jelölés | PR |
|---|---|---|---|---|---|
| d1 | Hibahivatkozás | az 5xx oldalon és a naplóban ugyanaz az azonosító ([`error-reporting.md`](error-reporting.md), `ErrorReference`) | A felhasználó nem tudja, **hová küldje**; a hibaoldalon nincs támogatási cím | Kész: `SUPPORT_EMAIL`, alapból rejtett, [`../pilot/feedback.md`](../pilot/feedback.md); a cím és a postafiók: Owner-döntés (D7) | PR5 |
| d2 | Visszajelzés, kérés | – | Nincs csatorna, nincs sablon, nincs kategorizálás. A terv 25. G pontja négy hibakategóriát ír (adatvesztés, számlázási hiba, eladási hiba, kozmetikai), de nincs súlyosság, válaszidő-cél és felelős | Kész: [`../pilot/feedback.md`](../pilot/feedback.md) (kategóriák, súlyosság, feldolgozás, sablonok); a vállalt válaszidő: Owner-döntés (D7) | PR5 |
| d3 | Alkalmazáson belüli űrlap | – | Új tábla, jogosultság, megőrzési szabály (adatvédelmi nyilvántartás), audit, i18n, bérlő-elkülönítési teszt kellene: a Core hatásköre és adatvédelmi hatás. **Nem a pilot indulásához kell**; a csatorna egyszerű változata (cím + feldolgozási rend) elég | Javaslat: a pilot visszajelzése után | – |

## 4. Javasolt PR-ek (egyszerre egy nyitott, a CI lassú)

| PR | Téma | Tartalom | Függ |
|---|---|---|---|
| **PR1** (ez) | Hézagelemzés és owner-döntések | ez a lap, [`owner-decisions.md`](owner-decisions.md), a [`README.md`](README.md) hivatkozásai, átadási bejegyzés | – |
| PR2 | `ft:preflight` | az artisan parancs és tesztjei, a [`go-live-checklist.md`](go-live-checklist.md) kapuja | PR1 |
| PR3 | Pilot-bevezetés | `docs/pilot/`: onboarding-menet, Import átállási útmutató, tanítási és hibaelhárítási lap | PR1 (az Import és a Billing leírása a kódból ellenőrizve) |
| PR4 | Üzemeltetési kiegészítések | futtatókönyv kapukkal és jegyzőkönyv-sablonnal, e-mail útmutató (SMTP, SPF, DKIM, DMARC), titok-leltár, szívverés-útmutató | PR2 (a futtatókönyv hívja), D3/D4/D2 döntései a konkrét szolgáltatóhoz |
| PR5 | Visszajelzési csatorna | támogatási cím a hibaoldalon (konfigurációból, alapból rejtve), feldolgozási rend, súlyosság és válaszidő-keret, bejelentés-sablon | PR1; D7 |

A PR-ek sorrendje csak javaslat; a Tulajdonos módosíthatja. Egy PR csak a saját fájljait érinti, az archív naplókat nem.

## 5. Amit ez a munka szándékosan nem tesz

- Nem távolítja el a VPS-en lévő CI-futtatót (`vendolum-docker-1`), nem töröl Docker-adatot, nem futtat `down -v`-t vagy `prune`-t.
- Nem készít kiadást, címkét (`rc`, `v2.0.0`) vagy élesítést.
- Nem hoz létre és nem talál ki külső szolgáltatói fiókot, kulcsot vagy URL-t; a szolgáltatókról csak a lehetőségeket és az ajánlást írja le, azok **ellenőrizendők** a döntés előtt (ár, régió, funkciók változhatnak).
- Nem módosítja az archív naplókat, a gyökér `AGENTS.md` Boost-blokkját és a Core `Contracts`-ot.

## 6. Mi van kipróbálva

Ebben az elemzésben **semmi nem lett futtatva az éles környezeten**; a táblák állításai a repo fájljainak olvasásán alapulnak (hivatkozva). Ahol a „nincs kipróbálva” szerepel, azt a forrásdokumentum maga írja.
