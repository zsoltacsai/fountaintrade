# Külső szívverés (dead man's switch)

Állapot: 2026-12-12. A belső figyelő (`ft-monitor`) nem tud jelezni, ha maga a gép, a Docker vagy az időzítő áll. A külső szívverés ezt fordítva oldja meg: a figyelő **percenként „életjelet” küld** egy külső szolgáltatásnak, és **a szolgáltatás riaszt, ha az életjel elmarad**. A szolgáltatás megnevezése a Tulajdonos döntése ([`owner-decisions.md`](owner-decisions.md) D4: „felállítva”, a szolgáltató neve nincs rögzítve); ez a lap **szolgáltató-semleges**. **Valódi szolgáltatással és valódi VPS-en nincs kipróbálva**; az `ft-monitor` oldali viselkedést bats-tesztek fedik (`ops/monitor/tests/ft-monitor.bats`), az éles elfogadás a [`vps-acceptance.md`](vps-acceptance.md) M2 és M8 sora.

## 1. Mit kell a szolgáltatónak tudnia

| Követelmény | Miért |
|---|---|
| egy **titkos ping-URL** (HTTP(S) `GET`) | ezt hívja a figyelő; aki ismeri, hamis életjelet küldhet, ezért titok |
| **elmaradás-riasztás** (heartbeat / „cron monitoring” / „dead man's switch”) | a lényeg: a hiányt jelzi |
| beállítható **időkeret**: 1 perc a periódus; ajánlott türelmi idő 5–10 perc | az időzítő percenként fut ([`ops/monitor/systemd/ft-monitor.timer`](../../ops/monitor/systemd/ft-monitor.timer)); egy-két kimaradás (deploy, rövid karbantartás) ne riasszon |
| riasztás a **Tulajdonosnak** más csatornán, mint a VPS | ha a riasztás ugyanazon a gépen vagy fiókon át menne, a leállás vele együtt némulna |
| (opcionális) **hibajelzés-végpont**, pl. az URL + `/fail` | `crit` állapotnál a figyelő ide pingel, így a szolgáltatás azonnal tudja, hogy a gép él, de baj van |

A szolgáltatót, a díjcsomagot és a riasztási csatornát (e-mail, SMS, telefon) a **Tulajdonos választja**; ide nem kerül fiók, cím vagy URL.

## 2. Beállítás a VPS-en

1. A szolgáltatónál hozz létre egy ellenőrzést 1 perces periódussal és 5–10 perc türelmi idővel; a ping-URL-t **ne** írd a parancssorba, a chatbe vagy a tárba.
2. Írd az URL-t **egyetlen sorként** egy fájlba, `0600` móddal (a tulajdonos a figyelőt futtató felhasználó):

   ```sh
   install -m 0600 /dev/null /etc/fountaintrade/heartbeat.url
   $EDITOR /etc/fountaintrade/heartbeat.url
   ```

3. A `/etc/fountaintrade/monitor.env`-ben:

   ```sh
   FT_MONITOR_PING_URL_FILE=/etc/fountaintrade/heartbeat.url
   FT_MONITOR_PING_FAIL_SUFFIX=/fail
   ```

   A `FT_MONITOR_PING_FAIL_SUFFIX` csak akkor kell, ha a szolgáltatónak van hibajelző végpontja és az a `/fail` alakú; csak betű, szám, `/`, `_` és `-` lehet (másképp a ping elmarad, és a `monitor.log` jelzi). Ha nincs ilyen végpont, hagyd üresen: `crit` esetén is a normál cím kap pinget.
4. A figyelő a következő futáskor (percenként, `ft-monitor.timer`) pingel. Ellenőrzés: `systemctl status ft-monitor.timer`, a szolgáltató felületén a „last ping” frissül.

## 3. Hogyan működik (a kódból)

- A `ft-monitor run` **minden futás végén**, az ellenőrzések és a riasztás után küld egy `GET` kérést (15 mp időkorláttal) az URL-re; az URL nem kerül a parancssorba.
- A fájl hibája (nem olvasható, nem pontosan egy http(s) URL) vagy a sikertelen ping a `monitor.log`-ba kerül (`check: heartbeat`, `delivered: failed`), a kilépési kódot nem változtatja; a ping nélküli futás nem hiba a figyelőnek, ezt **a szolgáltatónak kell észrevennie**.
- Ha a fájl csoport- vagy másoknak olvasható, a figyelő a journalba figyelmeztet, de pingel; javítás: `chmod 600`.
- `crit` összesített állapotnál az URL végére kerül a `FT_MONITOR_PING_FAIL_SUFFIX`.

## 4. Mit ad és mit nem

| Esemény | Jelzi a külső szívverés? |
|---|---|
| a VPS leállt, lefagyott, elveszett a hálózata | igen (a ping elmarad) |
| a Docker vagy az `ft-monitor.timer` leállt | igen |
| az alkalmazás hibás, de a gép él (`crit`) | csak ha van hibajelző végpont; különben a **belső riasztás** (`ft-alert-webhook`) jelez |
| lassú vagy részben hibás szolgáltatás | nem; ezt a belső ellenőrzések és a hibafigyelés ([`error-reporting.md`](error-reporting.md)) fedik |
| a szolgáltató vagy a ping-URL kiszivárgott | nem; **hamis életjelet** küldhetnek: az URL-t kezeld titokként ([`secrets-inventory.md`](secrets-inventory.md) 4. pont), csere esetén új ellenőrzés |

A belső riasztás csatornája külön: `FT_ALERT_COMMAND` (alapból a mellékelt `ft-alert-webhook`, `FT_ALERT_WEBHOOK_URL_FILE` = `/etc/fountaintrade/alert-webhook.url`, `0600`); részletek: [`../monitoring.md`](../monitoring.md) „Riasztás küldése”.

## 5. Elfogadás (éles, még nincs elvégezve)

A [`vps-acceptance.md`](vps-acceptance.md) szerint, valódi szolgáltatóval és valódi VPS-en:

- **M8**: a ping megérkezik; `systemctl stop ft-monitor.timer` 10 percre → a szolgáltatás riaszt a Tulajdonosnak a kiválasztott csatornán; az időzítő visszakapcsolása után a ping folytatódik; `crit` esetén a beállított végződéssel.
- **M2**: egy kikényszerített hiba (pl. `docker stop` az aktív `scheduler-<szín>` konténerre 11 percre) → a webhook `warn`, majd `crit` üzenetet kap, a helyreállás után `ok`-t.
- A riasztás **tényleges kézbesítése** a Tulajdonoshoz (nem csak a szolgáltató felülete) bizonyítandó: kérd meg a Tulajdonost, hogy erősítse meg az értesítés megérkezését és az időpontját; az eredmény a [`go-live-runbook.md`](go-live-runbook.md) jegyzőkönyvébe kerül.

## 6. Ami nincs eldöntve

A szolgáltató neve és csomagja; a riasztási csatorna és a készenléti szokás (ki figyeli éjjel; D7: a támogatás e-mailben, válaszidő nincs rögzítve); a türelmi idő végleges értéke.
