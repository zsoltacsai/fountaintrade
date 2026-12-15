# Pilot VPS-indulás a Gyártás (M12) után: időrendi terv és Tulajdonosi teendők

Állapot: 2026-12-14. **A Gyártás M0–M12 a `main`-en van** (az M12, #248, beolvadt); a pilot VPS telepítése a Tulajdonosi előfeltételek (2. pont) teljesülése után indulhat. **A pilot bérlő megnyitása előtt a Gyártás-átvizsgálás javításainak is be kell olvadniuk** (az átvizsgálás külön szálon folyik), és **éles flag addig nem kapcsolható be**. A Tulajdonos döntése (2026-12-13) (az üzemeltetői szálon át közölve): a pilot VPS-re telepítése **az M12 (Gyártás záró szelet) merge-e után azonnal induljon**; a többi fejlesztés (WooCommerce, saját számlázó, D29) közben párhuzamosan megy, **nem blokkolja** az indulást, és a hozzájuk tartozó flagek alapból KI maradnak. A lap egy **időrendi tervet** ad (mit, mikor, ki), felsorolja, mit kell előre elintéznie a Tulajdonosnak, és jelzi, mi automatizálható. Részletek mindig a hivatkozott lapokon vannak: [`install.md`](install.md), [`go-live-checklist.md`](go-live-checklist.md), [`go-live-runbook.md`](go-live-runbook.md), [`vps-acceptance.md`](vps-acceptance.md), [`app-storage-runbook.md`](app-storage-runbook.md), [`secrets-inventory.md`](secrets-inventory.md), [`heartbeat.md`](heartbeat.md), [`../pilot/onboarding.md`](../pilot/onboarding.md). **Valódi VPS-en az itt leírt sorrend végig nincs játszva**; ami a Hetzner tárolóra vonatkozik, 2026-12-13-án mérve lett ([`app-storage-runbook.md`](app-storage-runbook.md) „Mért tapasztalatok”).

**Szabályok, amelyek az egész tervre vonatkoznak:** titok csak a titokkérő felületen vagy közvetlenül a szerveren kerül át (nem chaten, nem a tárba, nem a naplóba); kiadás, címke és élesítés csak a Tulajdonos jelzésére készül (D13); a második CI-futtató eltávolítása és Docker-adat törlése csak a Tulajdonos kifejezett jelzésére ([`go-live-checklist.md`](go-live-checklist.md) 2. pont); minden külső rendszer (NAV, Billingo, Stripe) tesztmódban, a flagek alapból KI.

## 1. Ami az indulás előtt kész van, és ami nem

| Terület | Állapot |
|---|---|
| kód, CI, `ft:preflight`, mentés, figyelő, telepítő, TLS-eszköz | kész, szimulációban és tesztben igazolt; valódi VPS-en csak a gép-előkészítés (2026-12-08) futott le |
| alkalmazás-fájl tároló (Hetzner, nbg1) | **2026-12-13-án valós vödrön mérve**: privát, íráson-olvasáson, presigned URL-en, többrészes feltöltésen átment; Object Lock és verziózás nincs; a kulcs projekt-szintű |
| mentési vödör (külön kulcs, külön vödör, lehetőleg külön projekt) | **nincs létrehozva / nincs kipróbálva** |
| terheléses mérés a VPS-en (R7) | **nincs lefuttatva** ([`../load-test.md`](../load-test.md) 12. pont) |
| levelezés (Resend), szívverés, `contact@vendolum.com` postafiók | **a Tulajdonosnál**: kulcs, feladó-domain, szolgáltató, postafiók nincs átadva/ellenőrizve |
| pilot bérlő, átállás napja, mintafájlok | **nincs megadva** (D10) |
| jogi átnézés | nyitott (D5); a pilot tervezetként, tudomásul vétellel mehet |
| valódi visszaállítási próba (K-5) | D17: a pilot után, az első pilot-hetek végéig kötelező |

## 2. Mit kell a Tulajdonosnak elintéznie, időrendben

**A. Most (nem függ az M12-től; ezek nélkül az indulás megakad)**

| # | Teendő | Mire kell | Hogyan adja át |
|---|---|---|---|
| 1 | ~~A VPS megerősítése és a hozzáférés (D11)~~ **Lezárva (2026-12-14, a Tulajdonos jelzése):** a gép 8 vCPU / 16 GB / 310 GB, Ubuntu 26.04 (élőben ellenőrizve 2026-12-14-én, egyezik a [`vps-bootstrap-2026-12-08.md`](vps-bootstrap-2026-12-08.md)-vel; a terv 4 vCPU / 8 GB értéke elavult, a méret a terheléses szintek fölött van); a kulcsos SSH az üzemeltetői környezetből működik | – | – |
| 2 | ~~Cloudflare/DNS (D12)~~ **Részben lezárva (2026-12-14):** a `vendolum.com` A-rekordja a VPS címére mutat (`213.182.213.208`), nincs AAAA, a CAA tartalmazza a `letsencrypt.org`-ot, a Let's Encrypt tanúsítvány kibocsátva (lejár: 2027-03-08). **Hátra:** a Resendhez szükséges SPF/DKIM/DMARC rekordok (a 4. tétellel együtt) | Resend | a Tulajdonos állítja be |
| 3 | **`contact@vendolum.com` postafiók** (D7) létrehozása és figyelése; a vállalt válaszidő és a munkaidő jóváhagyása ([`../pilot/feedback.md`](../pilot/feedback.md) 4. pont) | a hibaoldal támogatási címe, a bérlők ide írnak | a Tulajdonos; a kézbesítést valós levéllel ellenőrizzük |
| 4 | **Resend (e-mail, D3)**: fiók, a feladó-domain `Verified`, korlátozott API-kulcs | a meghívó- és regisztrációs levél (nélküle a bérlő nem tud regisztrálni) | kulcs: titokkérő felület ([`email.md`](email.md)) |
| 5 | **Hetzner, mentés**: **külön projekt, külön vödör, külön kulcspár** a mentésnek (a mostani kulcs projekt-szintű: 3 vödröt lát); az alkalmazás-fájl vödörre **új kulcspár élesítéskor**, a próba kulcsának visszavonása; ha a D28 platformszámla-zár kell, **új, Object Lockkal létrehozott vödör** (a Hetzner támogatása előbb ellenőrzendő) | mentés, K-5, D28 | kulcsok: titokkérő felület; a vödrök és projektek a konzolon a Tulajdonosnál |
| 6 | **Kulcsőrzés (D2)**: jelszókezelő 2FA-val, **második kulcsőrző** személye, a nyomtatott vagy hordozható másolat helye, a mentés offline visszafejtő kulcsának külön tárolása | az `APP_KEY` és a mentési kulcsok elvesztése adatvesztés ([`secrets-inventory.md`](secrets-inventory.md)) | a Tulajdonos dönt és tárol; az `APP_KEY` a telepítéskor keletkezik, azonnal át kell adni a tárolásra |
| 7 | **Szívverés és riasztás (D4)**: a szolgáltató neve, a ping-URL és a webhook-cím, a riasztás telefonos csatornája | a gép kiesésének jelzése ([`heartbeat.md`](heartbeat.md)) | URL-ek: titokkérő felület; a próbariasztás a Tulajdonoshoz megérkezése |
| 8 | **GitHub-hozzáférés a VPS-hez (D14)**: csak olvasási deploy kulcs a tárhoz, külön lejáró, csak olvasási GHCR-token (naptári emlékeztetővel) | projektfájlok és image-ek letöltése | a Tulajdonos hozza létre; titokkérő felület vagy közvetlenül a szerveren |
| 9 | **Pilot bérlő (D10)**: a bérlő(k) neve és felelőse, az átállás napja, az 1.x visszalépési feltétele, az anonimizált mintafájlok, az Axel-leképezés | onboarding és import ([`../pilot/import-switchover.md`](../pilot/import-switchover.md)) | a Tulajdonos |
| 10 | **Jogi (D5)**: a jogi átnézés, vagy a tervezetként indulás tudomásul vétele; a szolgáltató cégadatai a `config/legal.php` helyőrzőihez (név, cím, adószám, cégjegyzékszám, telefon) | `ft:preflight --strict` zöld | a Tulajdonos adja az adatokat; a kitöltés kódváltozás, külön PR |
| 11 | **Stripe tesztkulcsok (D9, D16)**, ha a Barát kódon túl a fizetési folyamatot is tesztelni kell; a pilot `BILLING_MODE=test` | a `billing-*` preflight ellenőrzések | titokkérő felület; élesben nem |

**B. Az indulás napjára (az M12 merge-ével)**

| # | Teendő |
|---|---|
| 12 | **A kiadás jelzése (D13)**: a Tulajdonos jelzésére készül a címke és a kiadás; **megtörtént: `2.0.0-alpha.1` (2026-12-14) és `2.0.0-alpha.2` (2026-12-15)**; `rc` és `v2.0.0` címke továbbra is csak külön jelzésre; ezen a lapon nincs kiadás-létrehozó lépés |
| 13 | **A második CI-futtató eltávolításának engedélye** ([`go-live-checklist.md`](go-live-checklist.md) 2. pont): csak kifejezett jelzésre; addig a gépen marad, és a terheléses mérés nem futhat vele egy időben |
| 14 | **Jelenlét a G5 kapunál** ([`go-live-runbook.md`](go-live-runbook.md)): GO/NO-GO a bérlői adat előtt |
| 15 | **A pilot napi visszajelzése** az első 72 órában (G7) |

## 3. Időrendi terv (üzemeltető és ügynök)

A lépések a **M12 merge előtt is elvégezhetők** (a kiadás nélküli gépi előkészítés), kivéve ahol a kiadás kell; a „kiadás kell” jelzés ott áll.

| # | Lépés | Hivatkozás | Kiadás kell? |
|---|---|---|---|
| P1 | Gép-előkészítés: OS, csomagok, Docker Engine és compose, idő (NTP), SSH csak kulccsal, tűzfal (bejövő 22, 80, 443), `ft-bootstrap preflight` | [`install.md`](install.md) 2. pont, [`vps-bootstrap-2026-12-08.md`](vps-bootstrap-2026-12-08.md) | nem |
| P2 | Projektfájlok (`compose.prod.yaml`, `ops/`) a `/opt/fountaintrade` alá (deploy kulccsal); `ft-bootstrap install` | [`install.md`](install.md) 3–4. pont | nem (a címke később) |
| P3 | Titkok: `ft-bootstrap secrets`, a kézi értékek (`APP_URL`, `AWS_*`, `PLATFORM_ADMINS`, `MAIL_*`/`RESEND_API_KEY`, `SUPPORT_EMAIL`, `BILLING_*`), `ft-bootstrap check-env`; a **kulcsok azonnali átadása a jelszókezelőbe** (D2) | [`install.md`](install.md) 5–6. pont, [`secrets-inventory.md`](secrets-inventory.md) | nem |
| P4 | **Terheléses mérés a VPS-en (R7)**: az éles stack indítása **előtt** (a mérés alatt más terhelés nem futhat), eldobható adaton, kb. 2,5–3 óra és 50–70 GiB; jegyzőkönyv | [`../load-test.md`](../load-test.md) 12. pont | nem |
| P5 | Mentés: külső hely (külön Hetzner-projekt/vödör/kulcs), `ft-backup keygen`, `signing-keygen`, `backup.env`, első `ft-backup full`; az elkülönítés ellenőrzése (az `ft-backup` megtagadja az azonos vödröt és kulcsot) | [`install.md`](install.md) 7. pont, [`../backup.md`](../backup.md), [`app-storage-runbook.md`](app-storage-runbook.md) 6. pont | nem |
| P6 | Alkalmazás-fájl tároló: az `AWS_*` az `app.env`-ben (**`https://` sémás endpoint**, `use_path_style=false`), `ft:preflight` tárolási szakasza `OK` a futó konténerben | [`app-storage-runbook.md`](app-storage-runbook.md) | igen (futó `app`) |
| P7 | TLS: DNS-ellenőrzés, `ft-tls issue`, `ft-tls enable`, az edge-átállás | [`tls.md`](tls.md), [`go-live-checklist.md`](go-live-checklist.md) 3. pont | nem |
| P8 | Figyelés: `ft-monitor`, `ft-alert-webhook`, szívverés; próbariasztás (M2, M8) | [`heartbeat.md`](heartbeat.md), [`../monitoring.md`](../monitoring.md) | nem |
| P9 | **A kiadás (Tulajdonos jelzésére)** és az első telepítés: `ft-deploy install <verzió>`, `ft-deploy status`, `ft:smoke`, `ft:preflight`, `ft:preflight --strict` | [`go-live-runbook.md`](go-live-runbook.md) G3–G4 | **igen** |
| P10 | E-mail próba: Resend próbalevél és a meghívó végpontok közti próbája; a hibaoldal támogatási címének valós levéllel próbája | [`email.md`](email.md), [`../pilot/feedback.md`](../pilot/feedback.md) | igen |
| P11 | Átvételi próbák (K, B, T, M, H sorok), az eredmények a jegyzőkönyvbe | [`vps-acceptance.md`](vps-acceptance.md) | igen |
| P12 | G5: a Tulajdonos GO/NO-GO döntése; a pilot bérlő felvétele, onboarding, Import átállás | [`../pilot/onboarding.md`](../pilot/onboarding.md) | igen |
| P13 | **A Gyártás modul bekapcsolása a pilot bérlőn**, flag mögött (4. pont) | lent | igen |
| P14 | K-5: valódi `ft-backup drill` a valódi külső tárolón; **az első pilot-hetek végéig kötelező (D17)**; a bérlői adat előtti első próbát a Tulajdonos kérheti | [`backup-restore-runbook.md`](backup-restore-runbook.md), [`vps-acceptance.md`](vps-acceptance.md) B1–B11 | igen |

A P4 (terheléses mérés) és a P1–P3 az **M12 kiadása előtt elvégezhető**, így a kiadás napján a P5–P13 marad. Ha az idő szűkös, a P4 a pilot első napjai után is pótolható (D17-hez hasonló vállalt kockázat), de ezt a Tulajdonosnak kell elfogadnia; a méretezési állítások addig mérés nélkül állnak.

## 4. A Gyártás modul bekapcsolása a pilot bérlőn

- A modul a fizetős csomagokban van (Core csomag-felvétel, M0); a funkciók **hat flag mögött** vannak, alapból KI: `manufacturing.boms`, `manufacturing.orders`, `manufacturing.costing`, `manufacturing.purchase-suggestions`, `manufacturing.sale-consumption`, `manufacturing.routing` ([`../modules/Manufacturing/details.md`](../modules/Manufacturing/details.md)).
- **Csak bérlőszinten, a pilot bérlőre**, a Tulajdonos döntésével: `ft:flag:enable <flag> --tenant=<id> --by=<név> --reason="…"` ([`../pilot-install-checklist.md`](../pilot-install-checklist.md) 4. pont). Platformszinten nem.
- **Sorrend (az M12 kiadási jegyzete szerint, [`details.md`](../modules/Manufacturing/details.md) M12):** 1. `manufacturing.boms` (anyagjegyzék, áttekintő, beállítások); 2. `manufacturing.orders` (rendelés, készrejelentés, visszavonás, riportok); 3. szükség szerint `manufacturing.costing` és `manufacturing.purchase-suggestions`. A `manufacturing.sale-consumption` az A6 POS-bekötésig **hatástalan** (az eladás nem hívja a resolvert), ezért addig nem hoz semmit; a `manufacturing.routing` **csak API, felület nélkül**, ezért a pilotra **nem javasolt**. Külön, nem Gyártás-flag: `import.boms` (az Import modul flagje), csak ha a pilot táblázatból viszi be a recepteket. A bekapcsolást a Tulajdonos jelzi, és csak a Gyártás-átvizsgálás javításainak beolvadása után.
- Minden flag után: a bérlő jogosultságai ([`../permissions.md`](../permissions.md); `manufacturing.settings.manage` alapból senkié), egy próba-gyártási rendelés végigvitele, a készletmozgások ellenőrzése, a mentés ezt követően fut. Visszalépés: `ft:flag:disable <flag> --tenant=<id> --by=<név> --reason="…"` (azonnali, az útvonal 404).
- A Gyártás modul a pilotban az éles bérlői adaton fut (D10): az első gyártási rendelés előtt friss `ft-backup full` kell.

## 5. Mi automatizálható a telepítő-szkriptekkel

Ma a `ft-bootstrap` (előellenőrzés, telepítés, titkok, `check-env`, `sync`), az `ft-deploy` (telepítés, visszalépés, karbantartás), az `ft-backup`, az `ft-tls` és az `ft-monitor` fedi a gépi lépéseket. A kézi maradék és az automatizálási **javaslatok** (nincsenek megvalósítva; a telepítő és az `ops/` a DevOps/Architekt hatásköre, külön PR és jóváhagyás kell):

| Ma kézi | Javaslat | Haszon |
|---|---|---|
| Docker Engine, csomagok, NTP, SSH-keményítés, tűzfal ([`install.md`](install.md) 2. pont) | egy `ft-bootstrap host` alparancs (előnézet + `--apply`), ugyanazokkal a lépésekkel | a P1 ismételhető, kevesebb elírás |
| a DNS-rekordok ellenőrzése | `ft-bootstrap check-dns` (A, CAA, SPF/DKIM/DMARC, nincs AAAA) | a P2/P7 előfeltétel gyors ellenőrzése |
| a szívverés és a webhook URL fájlba írása | `ft-bootstrap heartbeat` (az URL stdin-ről vagy fájlból, `0600`, a `monitor.env` kitöltése) | nincs URL a parancssorban és a naplóban |
| az `app.env` kézi értékei | `ft-bootstrap check-env` kimenete a `ft:preflight` ellenőrzéseivel összekötve (már van részben) | egy „mi hiányzik” lista |
| a P4–P11 sorrend végigvitele | egy `ft-bootstrap launch` kapuvezérlő, amely a [`go-live-runbook.md`](go-live-runbook.md) G0–G4 ellenőrzéseit futtatja és a jegyzőkönyvet kitölti (titok nélkül) | a kapuk bizonyítéka gépi |
| a mentési elkülönítés | az `ft-backup` már megtagadja az azonos vödröt és kulcsot; a külön **projekt** (kulcs-hatókör) szolgáltatónként ellenőrizendő | a „külön kulcs” hamis biztonsága ellen |

Ami **nem** automatizálható: a Tulajdonosi döntések és fiókok (1. pont tábla), a kulcsok átadása és őrzése, a domain/DNS jogosultságok, a kiadás jelzése, a GO/NO-GO.

## 6. Nincs kipróbálva

A lap sorrendje, a P1–P14 lépések összessége és az automatizálási javaslatok valódi VPS-en nincsenek végigjátszva; az M12 kiadása és a Gyártás modul éles bérlői használata nincs kipróbálva; a mentési vödör (külön projekt) és a K-5 nincs kipróbálva; a terheléses mérés a valódi VPS-en nincs lefuttatva.

## 7. A VPS állapota (2026-12-14, élő ellenőrzés)

| Lépés | Állapot |
|---|---|
| P1 gép-előkészítés | **kész és élőben ellenőrizve**: SSH kulccsal, `ft-bootstrap preflight` `0 failed, 0 warnings`, Docker 29.10.1, 8 vCPU / 15 986 MB / 310 GB (7% használt), a gép 5 napja fut |
| P2 projektfájlok | **frissítve** a `main` `7230c151` commitjára (`git archive`, az előző állapot mentve: `/root/fountaintrade-opt-before-20261214.tgz`); `ft-bootstrap install --no-enable` újrafutott, a meglévő konfigurációkat (`deploy.env`, `backup.env`, `monitor.env`) megtartotta |
| P3 titkok | az `app.env` kész (`0600`): a generált kulcsok, `APP_URL=https://vendolum.com`, `AWS_*` (Hetzner, vödör `vendolum`, `nbg1`), `RESEND_API_KEY`, `MAIL_MAILER=resend`, `MAIL_FROM_ADDRESS=noreply@vendolum.com`, `PLATFORM_ADMINS`, `SUPPORT_EMAIL`, `NAV_SOFTWARE_ID=VENDOLUM-INV-00001`. **Az `APP_KEY` csak a szerveren van**: a jelszókezelőbe tétele (D2) bérlői adat előtt a Tulajdonos dolga. `check-env`: tiszta (egy `UPDATE_REQUEST_SIGNING_KEY` figyelmeztetés) |
| P7 TLS | **kész (2026-12-14)**: webroot módra átállva, új Let's Encrypt tanúsítvány (lejár: 2027-03-14), `ft-tls enable`: az edge HTTPS, a HTTP 301-gyel átirányít, HSTS; `ft-tls renew` és `certbot renew --dry-run` az edge-en át rendben. A `tls.env` előző állapota: `/root/tls.env.before-webroot` |
| P8 figyelés | az `ft-monitor.timer` **engedélyezve** (2026-12-14, 60 s), a státusz publikálva. **Külső jelzés (D4): healthchecks.io szívverés-ping** bekötve (`/etc/fountaintrade/healthchecks-ping.url` `0600`, `FT_MONITOR_PING_FAIL_SUFFIX=/fail`; a `/fail` hívás 200-at ad); crit állapotban `/fail` megy, ez ismert állapot, amíg a `scheduler` szívverés (alpha.1 hiba) crit volt. **Az alpha.2 telepítése (2026-12-15) óta a `scheduler` ok.** Értesítő webhook nincs. Az `ft-monitor check`: `application`, `scheduler`, `queues`, `backup`, `binlog`, `drill`, `deploy`, `certificate` **ok**, `agent` warn (az `ft-deploy-agent` nincs engedélyezve). A healthchecks.io felületén a sima (OK) ping fogadását a Tulajdonos igazolja |
| P5 mentés | **kész (2026-12-14), a pilot idejére elfogadott eltéréssel**: backup-tools image (a kiadásból, cosign-nal ellenőrzött digest), `age` kulcspár + offline helyreállító kulcs (a Tulajdonosnál), Ed25519 aláírókulcs, `backup.env` (Hetzner `vendolum-backup-eu`, `nbg1`), `ft-backup full` + `binlog` + `drill` zöld (95,6 s), időzítők engedélyezve. **Nincs külön Hetzner-projekt**: a két kulcs egymás vödrét is eléri (Tulajdonos, 2026-12-14); Object Lock nincs. A frissen létrehozott Hetzner-vödrök és -kulcsok az első percekben következetlenek (403/404): a próbavödör megtartása (`FT_BACKUP_RESTORE_BUCKET_KEEP=1`) a megoldás ([`../backup.md`](../backup.md) 8. pont). Az offline kulcsos visszaállítás nincs kipróbálva |
| P9 első telepítés | **kész (2026-12-14)**: `ft-deploy install 2.0.0-alpha.1`, `active: blue`, `observe` 26/26, smoke rendben, a flagek KI. Út: a trigger-es migráció az első kísérletnél az `ERROR 1419`-en bukott (binlog, nem-SUPER felhasználó; javítás: `--log-bin-trust-function-creators=1`); a második az `observe` lépésen a CI-futtatóval közös terhelés miatt; a harmadik tiszta. Részletek: [`../handoff/entries/2026-12-14-prod-db-trigger-and-heartbeat-fix.md`](../handoff/entries/2026-12-14-prod-db-trigger-and-heartbeat-fix.md). Az `ft:reference:seed` kézzel futott (a javító kiadástól az install futtatja) |
| a második CI-futtató | a gépen fut (`fountaintrade-ci-runner-*`, a `docker` démon egy CI-feladatot futtat); **érintetlen**, eltávolítása csak kifejezett engedéllyel |
| P3/P10 kiegészítés (2026-12-14) | `UPDATE_REQUEST_SIGNING_KEY` generálva (`ft:updates:keygen`, a titkos az `app.env`-ben, a publikus PEM `/etc/fountaintrade/update-request.pub`), `ERROR_REPORTING_DSN` (GlitchTip) beírva, `error-reporting:test` HTTP 200 (egyszeri konténerben); mindkettő a futó konténerben az alpha.2 telepítése (2026-12-15) óta él (`update-signing-key` és `error-reporting` preflight `OK`, a teszt-esemény HTTP 200). Resend DNS rendben, `mail-*` preflight `OK`, egy belső próbalevél ment `contact@vendolum.com`-ra (a beérkezést a Tulajdonos igazolja) |
