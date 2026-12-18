# Üzemeltetési kézikönyv (VPS)

Állapot: 2026-12-07 (R8). A kézikönyv a terv 7. szakaszának „Frissítő és üzemeltetés” sorát zárja a VPS-független oldalon: lépésről lépésre leírja, hogyan lesz egy üres VPS-ből a FountainTrade (Vendolum) éles környezete, és hogyan üzemeltethető. **Valódi VPS-en egyetlen lépése sincs végigjátszva**: a szkriptek bats-tesztje, a shellcheck, az edge nginx konfigurációjának `nginx -t` és valódi kérései, valamint a VPS-t szimuláló környezet (`ops/deploy-sim`) fut helyben; ami VPS-t, DNS-t, GitHubot, GHCR-t, S3-at vagy tanúsítványkiadót igényel, **nincs kipróbálva**, és az átvételi listában ([`vps-acceptance.md`](vps-acceptance.md)) kipróbálandóként szerepel.

## Fejezetek

| Fájl | Tartalom |
|---|---|
| [`install.md`](install.md) | az első telepítés: gazdagép, projektfájlok, `ft-bootstrap`, titkok, mentés, frissítő kulcsok, `ft-deploy install` |
| [`go-live-checklist.md`](go-live-checklist.md) | az első éles indulás ütemezett ellenőrzőlistája: titkok, mentés, a második CI-futtató eltávolítása, tanúsítvány-átállás |
| [`backup-restore-runbook.md`](backup-restore-runbook.md) | a visszaállítás forgatókönyvei (véletlen törlés, sérült adatbázis, elveszett VPS, megtagadott visszaállítás), mi kell hozzá (kulcsok, `app.env`) |
| [`billing-payments-runbook.md`](billing-payments-runbook.md) | a Billing fizetések teendői: Stripe-beállítás (Product), kettős előfizetés, sikertelen szolgáltatói leállítás, kártya-hitelesítési korlát, idempotencia, élesítés előtti ellenőrzőlista |
| [`backup-gap-analysis.md`](backup-gap-analysis.md) | mentés és visszaállítás: hézagelemzés és PR-sorrend |
| [`backup-owner-decisions.md`](backup-owner-decisions.md) | a Tulajdonos döntései (külső tárhely, `APP_KEY` őrzése, offline kulcs, objektumzár, megőrzés, bérlői visszaállítás) lehetőségekkel és javaslattal |
| [`pilot-readiness-gap-analysis.md`](pilot-readiness-gap-analysis.md) | hézagelemzés: mi hiányzik ahhoz, hogy az első pilot bérlő élesben használja a rendszert (üzemeltetés, bevezetés, éles-indulási őrök, visszajelzési csatorna), és a javasolt PR-ek |
| [`../pilot/README.md`](../pilot/README.md) | a pilot bérlő bevezetése: bevezetési menet, Import átállási útmutató, „mit tegyek, ha” lap |
| [`owner-decisions.md`](owner-decisions.md) | a Tulajdonos döntései a pilothoz (S3, kulcsőrzés, SMTP, szívverés, jogi átnézés, könyvelő, támogatás, pilot bérlő stb.) lehetőségekkel és ajánlással |
| [`pilot-vps-launch-plan.md`](pilot-vps-launch-plan.md) | a pilot VPS-indulás időrendi terve az M12 (Gyártás) után: Tulajdonosi teendők időrendben, gépi lépések, a Gyártás modul bekapcsolása, automatizálási javaslatok |
| [`go-live-runbook.md`](go-live-runbook.md) | a kiadás napjának futtatókönyve: kapuk (G0–G7), visszalépési döntési rend, kitölthető jegyzőkönyv |
| [`secrets-inventory.md`](secrets-inventory.md) | titok-leltár: melyik titok hol van, mi történik az elvesztésekor, helyreállítás, kompromittálás esetén teendők (értékek nélkül) |
| [`heartbeat.md`](heartbeat.md) | a külső szívverés (dead man's switch) szolgáltató-semleges beállítása és elfogadása |
| [`channels-shadow-week.md`](channels-shadow-week.md) | a csatorna (WooCommerce) első árnyék-hete: előfeltételek, bekapcsolás, napi átnézés, az élesítés feltételei, visszalépés, jegyzőkönyv |
| [`own-invoicer-runbook.md`](own-invoicer-runbook.md) | a saját számlázó és a NAV-adatszolgáltatás futtatókönyve: NAV-kimaradás, felfüggesztett bérlő, 48 órás bejelentés, technikai érvénytelenítés, kulcs-kompromittálódás, visszapattanások, sorszám-ellenőrzés, a NAV-specifikáció követése |
| [`own-invoicer-load-test.md`](own-invoicer-load-test.md) | a saját számlázó egyidejűségi és terheléses mérése (OI20): kiállítás több bérlőn és egy bérlőn, PDF, a NAV-sor áteresztése, a kötegelés döntése és a mérés megismétlése |
| [`nav-production-plan.md`](nav-production-plan.md) | az éles NAV bekapcsolásának terve (TD31, **csak leírás**): a zárak, a kapuk, a lépések, a visszalépés |
| [`email.md`](email.md) | a levélküldés Resend API-val: működés, telepítés (kulcs, feladó-domain, SPF/DKIM/DMARC a Cloudflare-ben), próbalevél, runbook hiba esetére |
| [`tls.md`](tls.md) | DNS, TLS-lezárás az edge-en, tanúsítvány kiadása és megújítása (`ft-tls`), HSTS, visszaállás |
| [`routine.md`](routine.md) | napi, heti és havi teendők, frissítés és visszalépés, riasztás esetén teendők, kapacitás |
| [`error-reporting.md`](error-reporting.md) | az opcionális hibafigyelés (Sentry-protokoll, GlitchTip): bekapcsolás, adatvédelem, hibakeresés |
| [`app-storage-runbook.md`](app-storage-runbook.md) | az alkalmazás-fájlok S3-kompatibilis privát vödre (ideiglenesen Hetzner): változók, a mentéstől való elkülönítés, átbillentés Hostman S3-ra vagy AWS S3-ra (`ft:storage:migrate`), visszagörgetés |
| [`preflight.md`](preflight.md) | az `ft:preflight` artisan parancs: éles-indulási ellenőrzés (üzleti adatot nem módosít) (konfiguráció, levelezés, jogi állapot, számlázási mód, mentés frissessége, törzsadat), titok nélküli kimenettel |
| [`tenant-domains.md`](tenant-domains.md) | az ügyfél-domainek TLS-e: TXT-igazolás, HTTP-01, tanúsítvány-tár, megújítás, nginx-betöltés (`ft-tenant-tls`) |
| [`vps-bootstrap-2026-12-08.md`](vps-bootstrap-2026-12-08.md) | az első valódi gépen (Ubuntu 26.04) lefuttatott előkészítés jegyzőkönyve, eltérések |
| [`vps-acceptance.md`](vps-acceptance.md) | **VPS-átvételi lista**: mit kell a valódi gépen lefuttatni és milyen eredmény fogadható el |
| [`ci-speedup.md`](ci-speedup.md) | a CI gyorsítása: mért kiinduló idők, párhuzamos shardok, docs-only kihagyás, a `main`-futás újrafelhasználása, gyorsítótár, beállítható változók, a VPS-futtató védelmének javaslatai |
| [`coverage.md`](coverage.md) | a terv 7., 10. és 14. szakaszának lefedettségi táblája: terv-pont, PR, állapot, mi van még hátra a VPS-en |

## Sorrend dióhéjban

| # | Lépés | Eszköz | Részletek |
|---|---|---|---|
| 1 | döntések, fiókok, DNS | – | `install.md` 1. pont |
| 2 | gazdagép előkészítése (Docker, csomagok, tűzfal, idő) | kézi | `install.md` 2. pont |
| 3 | projektfájlok a `/opt/fountaintrade` alá | `git clone` a címkére | `install.md` 3. pont |
| 4 | előellenőrzés és telepítés: könyvtárak, egységek, időzítők | `ft-bootstrap preflight`, `ft-bootstrap install` | `install.md` 4. pont |
| 5 | titkok és beállítások | `ft-bootstrap secrets`, `ft-bootstrap check-env` | `install.md` 5–6. pont |
| 6 | mentési kulcsok, külső hely | `ft-backup keygen`, `ft-backup signing-keygen` | `install.md` 7. pont, [`../backup.md`](../backup.md) |
| 7 | frissítő kulcspár | `php artisan ft:updates:keygen` | `install.md` 8. pont |
| 8 | első telepítés | `ft-deploy install <verzió>` | `install.md` 9. pont, [`../deploy.md`](../deploy.md) |
| 9 | TLS | `ft-tls issue`, `ft-tls enable` | `tls.md` |
| 10 | figyelés és riasztás | `ft-monitor`, `ft-alert-webhook` | `install.md` 10. pont, [`../monitoring.md`](../monitoring.md) |
| 11 | átvétel | – | `vps-acceptance.md` |

## Döntések és előfeltételek (a Tulajdonosnál)

| Téma | Állapot |
|---|---|
| VPS-szolgáltató és méret | döntve: a pilot és az éles VPS szolgáltatója a **Hostman** (a terv eredetileg Contabót, 4 vCPU / 8 GB méretet jelölt, terv 17. pont, 9. döntés: ez elavult); a csomag pontos adatait (vCPU, RAM, lemez, kernel, cgroup) az átvételi jegyzőkönyvben és a terheléses teszt jegyzőkönyvében rögzíteni kell |
| Szolgáltatott S3 (alkalmazás-fájlok) | döntve: **Hostman S3** (az `AWS_*` változók); a mérés a 0.9 szeleten volt |
| Külső mentési hely | **más szolgáltató vagy más fiók**, mint az alkalmazás S3-ja ([`../backup.md`](../backup.md) 3. pont); döntve (2026-12-10): **Hetzner Object Storage** (a VPS szolgáltatójától, a Hostmantól független), az alkalmazás fájljai a Hostman S3-on; a kulcsokat az Owner adja át, valódi tárhelyen **nincs kipróbálva** ([`backup-owner-decisions.md`](backup-owner-decisions.md) D1) |
| Domain és DNS | döntve: `vendolum.com`, a DNS a Cloudflare-nél (DNS only, A-rekord, proxy nélkül); a pilot gazdanevét és a hozzáférést a Tulajdonos adja meg ([`owner-decisions.md`](owner-decisions.md) D12) |
| E-mail (SMTP vagy Resend) | a meghívó-levél szinkron megy ki, levelező nélkül a meghívó nem küldhető; döntve: SMTP vagy Resend API, a kulcsot a Tulajdonos adja telepítéskor, nem kerül a tárba ([`owner-decisions.md`](owner-decisions.md) D3); a Resend szállító kész, telepítés és hibakezelés: [`email.md`](email.md) |
| Riasztási csatorna | webhook (Slack, Mattermost vagy hasonló), az URL az `alert-webhook.url` fájlban; a csatorna nincs kiválasztva, a külső szívverést a Tulajdonos közlése szerint beállította, nincs kipróbálva ([`owner-decisions.md`](owner-decisions.md) D4) |
| GitHub-hozzáférés a VPS-hez | a tár privát: csak olvasási deploy kulcs a projektfájlokhoz és külön, lejáró, csak olvasási GHCR-token (döntve, [`owner-decisions.md`](owner-decisions.md) D14); a Tulajdonos hozza létre, nem kerül a tárba |

## Ismert hiányok és megkötések

- **A projektfájlok (`compose.prod.yaml`, `ops/`) nem részei a kiadási image-nek.** Az `ft-deploy deploy` csak az image-eket cseréli. A kiadási jegyzet „Gazdagép-fájlok” szakasza és a `release-meta.json` `host_files` mezője jelzi, ha egy kiadás ilyen fájlt módosít; ilyenkor a gazdagépen `ft-bootstrap sync X.Y.Z` (előnézet, a változó fájlok listájával), majd `ft-bootstrap sync X.Y.Z --apply` (a címke kicsekkolása, az idempotens `install`, az ügynök újraindítása; telepítés futása vagy helyi módosítás esetén megtagadja). Az admin felületen (`/admin/updates`) a „Gazdagép-fájlok frissítése” gomb ugyanezt aláírt, jelszóval megerősített kérésként küldi az ügynöknek (`sync` művelet): az ügynök `ft-bootstrap sync X.Y.Z --apply --no-restart` parancsot futtat (a telepítés zárját, a tisztaság- és címke-ellenőrzést az `ft-bootstrap` adja; fut telepítés: `busy`, 4-es kód), az eredményt kiírja, majd **maga újraindul** (a systemd `Restart=always` indítja újra az új fájlokkal). A kérésben nincs titok: csak a művelet, a verzió és a kérő. A kézi parancs ugyanúgy működik. A `compose.prod.yaml` változása a következő telepítéssel (`ft-deploy deploy`) lép életbe. **Nincs kipróbálva** valódi gazdagépen (bats-tesztek, helyi git-távoli tárral).
- **Hibafigyelés (Sentry-protokoll, GlitchTip)** opcionálisan bekapcsolható (`ERROR_REPORTING_DSN`, alapból KI), PII-szűréssel és mintavétellel: [`error-reporting.md`](error-reporting.md). Valódi szolgáltatóval **nincs kipróbálva**. A napló a Docker naplózóján át érhető el, a figyelő a kivételek számát figyeli ([`../monitoring.md`](../monitoring.md)).
- **Egyedi bérlői domainek TLS-e**: az `ft-tls` egyetlen gazdanévre (`FT_TLS_DOMAIN`) ad tanúsítványt; az ügyfél-domainekre az `ft-tenant-tls` (TXT-igazolás, HTTP-01, tanúsítvány-tár, megújítás, nginx-betöltés) adja az alapot: [`tenant-domains.md`](tenant-domains.md). Az alkalmazás oldala (domain–bérlő összerendelés, admin felület) **nincs kész**, és valódi CA-val vagy DNS-sel **nincs kipróbálva**.
- **Objektumzár vagy verziózás** a külső mentési helyen nincs kipróbálva ([`../backup.md`](../backup.md) 4. pont).
- A passkey- és kulcsrotációs szabályok: [`../app-key-rotation.md`](../app-key-rotation.md).

## Kapcsolódó dokumentumok

[`../deploy.md`](../deploy.md) (kék-zöld telepítő, ügynök, aláírt kérések), [`../release-process.md`](../release-process.md) (kiadás), [`../backup.md`](../backup.md), [`../monitoring.md`](../monitoring.md), [`../scaling.md`](../scaling.md), [`../load-test.md`](../load-test.md) (a 500 bérlős mérés; eredmény: [`load-test-result-2026-12-08.md`](load-test-result-2026-12-08.md)), [`../pilot-install-checklist.md`](../pilot-install-checklist.md) (pilot: flagek, NAV, biztonság), [`../app-key-rotation.md`](../app-key-rotation.md).
