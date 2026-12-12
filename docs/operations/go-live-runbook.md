# Go-live runbook (az első éles kiadás napja)

Állapot: 2026-12-12. A runbook a kiadás napjának **sorrendjét és kapuit** rögzíti, és egy kitölthető jegyzőkönyvet ad. A részletes feltételek más lapokon vannak, ide csak hivatkozás kerül: [`go-live-checklist.md`](go-live-checklist.md) (ellenőrzőlista), [`install.md`](install.md) (telepítés), [`vps-acceptance.md`](vps-acceptance.md) (átvételi próbák), [`preflight.md`](preflight.md) (`ft:preflight`), [`../deploy.md`](../deploy.md), [`../backup.md`](../backup.md), [`../monitoring.md`](../monitoring.md), [`secrets-inventory.md`](secrets-inventory.md), [`heartbeat.md`](heartbeat.md). **Ez a sorrend valódi VPS-en nincs végigjátszva**; a lapon szereplő parancsok a tárbeli eszközök dokumentált használatát követik, a kimenetük a jegyzőkönyvbe kerül, nem innen vett.

**A runbook nem hoz létre kiadást.** A kiadás (tag, GHCR image, `release-meta.json`, aláírás) csak a Tulajdonos kifejezett jelzésére készül ([`../release-process.md`](../release-process.md)); a rc/v2.0.0 címke létrehozása ezen a lapon nem lépés.

## 0. Szerepek és szabályok

| Szerep | Feladat |
|---|---|
| **Tulajdonos** | a GO/NO-GO döntés minden kapunál; a kulcsok, fiókok és a szolgáltatói döntések birtokosa; a kiadás jelzése |
| **Végrehajtó** | a lépések futtatása a VPS-en; a jegyzőkönyv vezetése |
| **Második szem** (ha van; D2: nincs eldöntve) | a kapuk független ellenőrzése |

- Titok **nem** kerül a jegyzőkönyvbe, a chatbe vagy a naplóba; a kimenet titokmentes részét másold be.
- Minden kapu **GO / NO-GO**; NO-GO esetén a következő kapu nem indul, az ok a jegyzőkönyvbe kerül.
- Kipipálni csak az szabad, ami ténylegesen megtörtént; a nem futtatott lépés „nincs kipróbálva”.
- Éles adatot érintő lépés előtt friss mentés van (G2).

## 1. Kapuk

### G0: előfeltételek (a nap előtt)

- [ ] [`go-live-checklist.md`](go-live-checklist.md) 1–4. pont kész, a nyitott tételek a Tulajdonos tudomásával vállaltak.
- [ ] A VPS-en nincs a második CI-futtató ([`go-live-checklist.md`](go-live-checklist.md) 2. pont), és nincs terhelésimérés-maradék (4. pont).
- [ ] A titok-leltár ([`secrets-inventory.md`](secrets-inventory.md)) ki van töltve a Tulajdonosnál, a **gépen kívüli másolat** (`APP_KEY`, mentés visszafejtő kulcsa) megvan és egy próbával olvasható.
- [ ] A szívverés beállítva, a próbariasztás **megérkezett a Tulajdonoshoz** ([`heartbeat.md`](heartbeat.md) 5. pont).
- [ ] A Tulajdonos jelezte a kiadást ([`../release-process.md`](../release-process.md)); a `CI Gate` zöld a kiadandó commiton.

### G1: a gép és a konfiguráció

- [ ] `ft-bootstrap preflight` → `preflight: 0 failed`; `ft-bootstrap check-env` rendben ([`vps-acceptance.md`](vps-acceptance.md) K2).
- [ ] `ft-tls status`: érvényes, lejárat > 30 nap ([`tls.md`](tls.md)).
- [ ] `ft-monitor` fut (`systemctl status ft-monitor.timer`), a `/status.json` elérhető.

### G2: mentés a kiadás előtt

- [ ] `ft-backup full` sikeres (a jegyzőkönyvbe: a mentés azonosítója, ideje); a `backup.log` utolsó `result` sora `success`.
- [ ] Az offline visszafejtő kulcs **megvan** ([`secrets-inventory.md`](secrets-inventory.md) 2. pont).
- [ ] A valódi restore-próba (`ft-backup drill`) státusza rögzítve: a pilotnál **vállalt halasztás** (D17: az első pilot-hetek végéig kötelező); általános indulásnál feltétel ([`backup-restore-runbook.md`](backup-restore-runbook.md)).

### G3: telepítés

- [ ] `ft-deploy install <verzió>` (első telepítés) vagy `ft-deploy deploy <verzió>` (frissítés); a kimenet kilépési kódja 0.
- [ ] `ft-deploy status` és a `/health/ready` rendben; a tanúsítvány-átállás a [`go-live-checklist.md`](go-live-checklist.md) 3. pontja szerint.
- [ ] A feature flagek alapból kikapcsolva (`ft:flag:list`), a külső rendszerek tesztmódban.

### G4: éles-indulási kapu

- [ ] `ft:preflight` → nincs `FAIL`; `ft:preflight --strict` → minden `WARN` mögött dátumozott, névvel ellátott döntés ([`go-live-checklist.md`](go-live-checklist.md) 6–7. pont; a pilot egyetlen megengedett kivétele a `legal-reviewed`, D5).
- [ ] `ft:smoke` lefutott ([`../deploy.md`](../deploy.md)).
- [ ] Az alkalmazás-fájlok próbája: a `ft:preflight` `app-files-*` ellenőrzései `OK` (`app-storage-runbook.md` (a #209-es PR)).
- [ ] Az átvételi próbák ([`vps-acceptance.md`](vps-acceptance.md)) lefutott köre; ami kimaradt, a jegyzőkönyvben „nincs kipróbálva”.

### G5: GO / NO-GO a bérlői adat előtt

A Tulajdonos írásban (a jegyzőkönyvben) dönt. **NO-GO**, ha: van `FAIL`, nincs friss mentés, nincs gépen kívüli kulcs-másolat, a riasztás nem érkezik meg, vagy a visszalépés útja nem ismert.

### G6: az első bérlő

- [ ] A pilot-bérlő felvétele és az átállás: `docs/pilot/onboarding.md` (a #211-es PR), `docs/pilot/import-switchover.md` (a #211-es PR) (a pilot bérlő azonosítóját és az átállás napját a Tulajdonos adja, D10).
- [ ] A hibabejelentés útja ismert a pilot-bérlőnek (`docs/pilot/troubleshooting.md` (a #211-es PR)).

### G7: az első 72 óra

- [ ] Naponta: `/status.json`, `monitor.log`, `failed_jobs`, a mentés friss `result` sora, a hibafigyelés ([`error-reporting.md`](error-reporting.md)), a szívverés utolsó pingje.
- [ ] A Tulajdonos napi „él-e” visszajelzése a jegyzőkönyvbe.
- [ ] Az első hét végén: az első valódi restore-próba ütemezve (D17).

## 2. Visszalépés: mit mikor

A döntési sorrend: a **legkisebb** beavatkozás, amelyik a hibát megszünteti. Visszalépés előtt a Tulajdonos értesül, az ok és az idő a jegyzőkönyvbe kerül.

| Tünet | Lépés | Állapot |
|---|---|---|
| a kiadás indulása után az alkalmazás hibás | a telepítő **automatikus** visszalépése; kézi: `ft-deploy rollback [verzió]` (a visszalépési határnál régebbire soha); 5-ös kilépési kód: **kézi beavatkozás kell** | szimulációban kipróbálva; valódi VPS-en nem |
| egy új funkció okoz hibát | `ft:flag:disable <flag> <hatókör> --reason="…"`; az útvonal 404 | kódban és tesztben igazolt; éles környezetben nincs |
| karbantartás kell | `ft-deploy maintenance on` … `off` (az egészségvégpontok elérhetők maradnak) | kódban igazolt |
| elromlott vagy törölt adat | `ft-backup restore <id\|latest> [--until '…']` **külön példányba** (sosem az éles ellen); az átváltás kézi lépéssor ([`../backup.md`](../backup.md) 5. pont) | **nincs kipróbálva** |
| kulcs- vagy titokprobléma | [`secrets-inventory.md`](secrets-inventory.md) 6. pont; [`../app-key-rotation.md`](../app-key-rotation.md) 8. pont | nincs kipróbálva |
| a gép elveszett | az utolsó ellenőrzött mentés új gépre, az offline kulcsokkal és az `APP_KEY`-jel | nincs kipróbálva |

Adatbázis-séma szempontjából a visszalépés csak akkor biztonságos, ha a migrációk bővítő jellegűek (expand–contract, [`../deploy.md`](../deploy.md)); a `compat` CI-lépés az előző kiadást az új sémán futtatja.

## 3. Jegyzőkönyv (másold egy külön fájlba; titok nem kerül bele)

```
Go-live jegyzőkönyv
Dátum, kezdés:                         Végrehajtó:                  Tulajdonos jelen: igen / nem
Kiadás (verzió, commit):               A CI Gate zöld: igen / nem  (futás azonosítója: )

G0 előfeltételek        GO / NO-GO   idő:      megjegyzés:
G1 gép és konfiguráció  GO / NO-GO   idő:      megjegyzés:
G2 mentés               GO / NO-GO   idő:      mentés azonosítója:        restore-próba: halasztva (D17) / lefutott
G3 telepítés            GO / NO-GO   idő:      ft-deploy kilépési kód:    ft-deploy status:
G4 preflight            GO / NO-GO   idő:      FAIL: db   WARN: db (mindegyik mögött döntés: igen / nem)
G5 Tulajdonos döntése   GO / NO-GO   idő:      indoklás:
G6 első bérlő           GO / NO-GO   idő:      bérlő (azonosító):         átállás napja:
G7 72 óra               nap 1: ok / baj   nap 2: ok / baj   nap 3: ok / baj

Visszalépés történt: nem / igen (idő, ok, lépés, eredmény):
Nincs kipróbálva (felsorolva):
Nyitott pontok és felelősük:
Aláírás (Tulajdonos, dátum):
```

## 4. Ami nincs eldöntve

A második szem személye (D2); a készenléti szokás és a válaszidő (D7); a pilot-bérlő azonosítója és az átállás napja (D10); a szívverés-szolgáltató (D4); a kiadás időpontja (a Tulajdonos jelzi).
