# Üzemeltetési rutin

Az alábbi teendők a belső pilot ideje alatt kézzel végzendők. **Valódi VPS-en egyik sincs kipróbálva**; a parancsok a repóban létező eszközökre épülnek ([`../deploy.md`](../deploy.md), [`../backup.md`](../backup.md), [`../monitoring.md`](../monitoring.md)).

## 1. Naponta (és riasztáskor)

| Mit | Parancs | Mit várunk |
|---|---|---|
| Összesített állapot | `ft-monitor status` | minden ellenőrzés `ok`; a nyilvános `/status` is ezt mutatja |
| Aktív kiadás és az utolsó művelet | `ft-deploy status` | az aktív szín és verzió; az utolsó `result` `success` |
| A mentés friss | `ft-backup list` | a legutóbbi `full` 26 óránál fiatalabb |
| A systemd-egységek | `systemctl list-timers 'ft-*'` és `systemctl status ft-deploy-agent` | az időzítők futnak, az ügynök aktív |
| Napló | `tail -n 20 /var/lib/fountaintrade/deploy.log /var/lib/fountaintrade/backup.log /var/lib/fountaintrade/monitor.log` | nincs `failed`, `refused`, `rolled_back` |

A figyelő csak állapotváltozáskor riaszt (webhook), de a kézi napi ellenőrzés a belső pilot alatt kötelező, mert a riasztás útja valódi gépen nincs kipróbálva ([`../pilot-install-checklist.md`](../pilot-install-checklist.md) 7. pont).

## 2. Hetente

- `docker system df`, a lemezhasználat (`df -h /var/lib/fountaintrade /var/lib/docker`); a régi image-ek takarítása: `docker image prune` (az aktív és az inaktív szín image-ét ne töröld; a prune csak a használaton kívülit viszi).
- A `ft-backup list`: a megőrzési szabály szerint (7 napi, 4 heti, 12 havi: `FT_BACKUP_KEEP_*`).
- `apt-get update && apt-get -s upgrade`: biztonsági frissítések tervezett újraindítással; a Docker démon újraindítása a konténereket a `restart: unless-stopped` szerint visszahozza (**nincs kipróbálva**).
- A függőben lévő tervezett frissítés: az `/admin/updates` oldal vagy `ft-deploy check`.

## 3. Havonta

- A visszaállítási próba (`ft-backup drill`) eredménye: `ft-backup-report --hours 24` (a próba ideje az RTO-hoz, a binlog-rés az RPO-hoz mérve) és a jelentés a `FT_BACKUP_DRILL_DIR` alatt; az eltelt idő összevetése az RTO-céllal (≤ 30 perc). A timer minden hónap 1-jén 04:00 UTC-kor fut; az elmaradt vagy elbukott próbát a `ft-monitor` `drill` ellenőrzése jelzi ([`../monitoring.md`](../monitoring.md)).
- Az offline helyreállító kulcs próbája: `FT_BACKUP_IDENTITY_FILE=<offline fájl> ft-backup restore latest --target offline`, majd `ft-backup discard offline` ([`../backup.md`](../backup.md) 4. pont).
- A tanúsítvány lejárata: `ft-tls status` (a figyelő is jelzi).
- Az `APP_KEY` és a mentési kulcsok offline példányának megléte (a kulcs-történet naprakész: [`../app-key-rotation.md`](../app-key-rotation.md)).

## 4. Frissítés

- **Egy kattintással:** `/admin/updates` (platform admin, 2FA, jelszó-megerősítés): az oldal csak az ügynök által ellenőrzött, telepíthető kiadást kínálja fel; a kérés aláírt és egyszer használható. Előfeltétel: a frissítő kulcspár és az ügynök fut ([`install.md`](install.md) 7. pont).
- **Parancssorból:** `ft-deploy check` (a közzétett kiadások), `ft-deploy deploy X.Y.Z`. A telepítő a mentést, a kék-zöld átváltást, a megfigyelést és szükség esetén az automatikus visszalépést elvégzi; a kilépési kódok: 0 siker, 1 hiba és visszalépés, 3 megtagadva, 4 másik futás zárja, 5 a visszalépés sem sikerült (kézi beavatkozás kell).
- **Kiadás előtt:** a kiadási jegyzet (modulok, migrációk, flagek, ismert hibák; [`../release-process.md`](../release-process.md)), a friss mentés, és a jegyzet „Gazdagép-fájlok” szakasza. Ha a `compose.prod.yaml`-t vagy az `ops/` alatt módosít, előbb: `ft-bootstrap sync X.Y.Z` (előnézet; git-klón nélküli gépen a GitHub-kiadás archívumából, [`../deploy.md`](../deploy.md) 10. pont), majd `ft-bootstrap sync X.Y.Z --apply`, vagy az admin felületen (`/admin/updates`) a „Gazdagép-fájlok frissítése” gomb ([`README.md`](README.md), „Ismert hiányok”).
- **Visszalépés:** `ft-deploy rollback [verzió]` (alapból az inaktív szín rögzített kiadására; a visszalépési határnál régebbire soha). Az admin felületen a „Visszagörgetés” gomb ugyanezt kéri.
- **Karbantartás:** `ft-deploy maintenance on|off`; a figyelő 30 perc után kritikusat jelez, ha bekapcsolva maradt.

## 5. Mit tegyek, ha…

| Helyzet | Első lépés |
|---|---|
| a figyelő riaszt | a riasztási tábla ([`../monitoring.md`](../monitoring.md) 5. pont) az ellenőrzés nevéhez a lépést adja |
| az oldal nem érhető el | `ft-deploy status`; `docker compose -p fountaintrade -f /opt/fountaintrade/compose.prod.yaml --env-file /etc/fountaintrade/app.env --profile blue --profile green ps`; az edge naplója (`docker logs fountaintrade-edge-1`); ha a legutóbbi frissítés után kezdődött: `ft-deploy rollback` |
| a TLS-tanúsítvány lejárt vagy hibás | `ft-tls status`, `systemctl status ft-tls-renew.timer`, `ft-tls renew`; végszükségben `ft-tls disable` (HTTP-re vált; a HSTS miatt a böngészők nem fogják használni, csak hibaelhárításhoz) |
| hibás kiadás | `ft-deploy rollback`; ha a séma contract fázisa már lefutott, a visszalépési határ a `deploy.log`-ban van |
| elromlott adat | `ft-backup restore <id\|latest> [--until '…']` külön példányba, majd kézi átváltás ([`../backup.md`](../backup.md) 5. pont) |
| hibás flag | `ft:flag:disable <flag> <hatókör> --reason="…"` ([`../pilot-install-checklist.md`](../pilot-install-checklist.md) 4. pont) |
| kulcsprobléma | [`../app-key-rotation.md`](../app-key-rotation.md) 8. pont |
| a gép elveszett | az utolsó ellenőrzött mentés új gépre, az offline kulcsokkal és az `APP_KEY`-jel; előtte [`install.md`](install.md) 2–5. pont |
| lemez betelt | `docker system df`, `docker image prune`, a binlog-megőrzés (`DB_BINLOG_EXPIRE_SECONDS`), a naplók mérete |

## 6. Kapacitás és méretezés

- Az első cél kb. 500 bérlő egy VPS-en: a sorok, a bérlőnkénti korlátok és a worker-folyamatok hangolása [`../scaling.md`](../scaling.md) (`QUEUE_WORKERS`, `QUEUE_FAIRNESS_*` az `app.env`-ben; a változás a következő kiadással lép életbe, [`../app-key-rotation.md`](../app-key-rotation.md) 3. pont e) megjegyzése).
- A MariaDB és a Redis a hálózaton és a konténer-szolgáltatáson át külön gépre költöztethető; ennek a lépéseit a terv 14. pontja írja, a költöztetés nincs kipróbálva.
- Az 500 bérlős terheléses mérést a valódi VPS-en meg kell ismételni ([`../load-test.md`](../load-test.md), és az átvételi lista L pontja): a küszöbök (feed 30 s, szinkron 5 s, fairness 1,5×) és a worker-szám a mért adatból hangolandó.
