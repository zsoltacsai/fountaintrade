# Lefedettségi tábla: terv 7., 10. és 14. szakasz

Állapot: 2026-12-07. A tábla a terv 7. szakaszának „Frissítő és üzemeltetés” sorát (image-kiadás, frissítő ügynök, egy kattintásos frissítés, mentés és visszaállítási próba, monitorozás, terheléses teszt 500 bérlőre), a 10. szakaszt (egy kattintásos frissítés GitHubról) és a 14. szakaszt (méretezés) bontja pontokra: mi készült el, melyik PR-ban, és mi van **még hátra a VPS-en**. A „VPS-en hátra” oszlop a [`vps-acceptance.md`](vps-acceptance.md) azonosítóira hivatkozik; ami ott szerepel, az **nincs kipróbálva**.

PR-állapotok a tábla keltekor: „beolvadt” = a `main`-ben; „nyitott” = a PR megnyitva, a `CI Gate` zöld vagy folyamatban, a beolvasztás a Tulajdonosra vár.

| Terv-pont | Mi készült (VPS-független) | PR | Állapot | Még hátra a VPS-en |
|---|---|---|---|---|
| 7. **Image-kiadás** | `release.yml` (címke, GHCR, cosign-aláírás, SBOM, GitHub Release), `release.json`, `ft-release check`, kiadási jegyzet, kiadási manifest | [#117](https://github.com/zsoltacsai/fountaintrade/pull/117) (R1) | beolvadt | A `release.yml` első valódi futása GitHubon, GHCR-feltöltés, cosign-aláírás és `cosign verify` (T1, T2) |
| 10. **Kiadás** (verziócímke, image, aláírás, SBOM, Release, modulonkénti jegyzet, migrációk listája) | ugyanaz, plusz a `release-meta.json` gépi leírása | #117 | beolvadt | T1, T2 |
| 10. **Telepítés: kék-zöld, egészség-ellenőrzés, automatikus visszalépés** | `ft-deploy` (install, deploy, rollback, status, maintenance), füstteszt, megfigyelés, visszalépési határ | [#9](https://github.com/zsoltacsai/fountaintrade/pull/9) (0.12) | beolvadt | Valódi VPS-en nincs végigjátszva; csak a szimuláció: T3, T6, T7, **T8** (hibás image, automatikus visszalépés), T14 |
| 10. **Expand/contract migrációk** | `ft:migrate`, contract mappa, `#[UnusedSince]`, kiadási szabály, CI-kompatibilitási próba (`compat`) | [#11](https://github.com/zsoltacsai/fountaintrade/pull/11) (0.15) | beolvadt | A contract fázis valódi sémaváltozással, a `rollback_failed` ág (T6, T7 kiadási sorozata) |
| 10. **Frissítő ügynök a gazdagépen** (aláírt kérés, nincs Docker-socket az alkalmazásban) | `ft-deploy agent`, Ed25519 aláírt kérések, postaláda, kiadás-ellenőrzés (`check`), karbantartási mód, állapot-export, systemd-egység | [#118](https://github.com/zsoltacsai/fountaintrade/pull/118) (R2) | beolvadt | A systemd-egység valódi gépen, az ügynök hosszú futása, a GitHub API és token (H3, T10, T11, T12, T13, T14) |
| 10. **Az admin felület gombja** (ellenőrzés, telepítés, visszagörgetés) | `/admin/updates`, aláírt kérés, jelszó-megerősítés, zár, audit, értesítések | [#119](https://github.com/zsoltacsai/fountaintrade/pull/119) (R3) | beolvadt | A teljes kör valódi konténerrel és hoszt-felhasználóval, e-mail-értesítés, böngészős oldal (T9, T11) |
| 10. **Eredmény, napló, időtartam az admin felületen** | az oldal az ügynök állapotát, a kérések eredményét és a naplót mutatja; rendszer-, modul- és gazdagép-nézet | #119, [#128](https://github.com/zsoltacsai/fountaintrade/pull/128) (R6) | #119 beolvadt, #128 nyitott | Az admin oldalak valódi gazdagépi állapottal (M4) |
| 7. **Mentés** (napi teljes, folyamatos binlog, külső hely, titkosítás) | `ft-backup` (full, binlog, prune, list), age-titkosítás két címzettel, Ed25519-aláírás, megőrzés | [#12](https://github.com/zsoltacsai/fountaintrade/pull/12) (0.13) | beolvadt | Valódi külső S3, a napi és az 5 perces időzítő, az időzítők éjszakai futása (B1, B2, B7, B8) |
| 7. **Visszaállítási próba** (havi), 14. **RPO ≤ 5 perc, RTO ≤ 30 perc** | `ft-backup restore`, `drill`, pont-időbeli visszaállítás, ellenőrző lekérdezések; a szimulációban mért idők ([`../backup.md`](../backup.md) 7. pont) | #12 | beolvadt | **A valódi VPS-en igazolatlan**: az RTO és az RPO mérése, offline kulcsos visszaállítás, visszafejthetőség, objektumzár (B3, B4, B5, B6, B9) |
| 7. **Monitorozás** (állapotvégpontok, riasztás, állapotoldal, naplókorlát) | `/health/*`, `/health/metrics`, `ft-monitor` (percenként), riasztási szabályok, `ft-alert-webhook`, `/status`, naplóforgatás | [#123](https://github.com/zsoltacsai/fountaintrade/pull/123) (R5) | beolvadt | A systemd-időzítő, a valódi webhook, a küszöbök hangolása (M1, M2, M3, M5, M6, M7) |
| 7. **Admin rendszerállapot** | `/admin/system` (metrikák, gazdagépi állapot), `/admin/modules` | #128 (R6) | nyitott | M4 |
| 14. **Sorok típusonként, bérlőnkénti méltányos ütemezés** | `QueueName`, `TenantFairness`, `ft-worker`, a `QUEUE_*` változók, bérlői indexek tesztje | [#122](https://github.com/zsoltacsai/fountaintrade/pull/122) (R4) | beolvadt | Valódi Redis és több worker-folyamat, a worker-szám hangolása (L3) |
| 14. **Bérlői indexek, archiválás terve** | `(tenant_id, …)` indexek MariaDB-teszttel, az archiválási terv ([`../scaling.md`](../scaling.md)) | #122 | beolvadt | A particionálás a 2.x-ben, a 500 bérlős adatkészleten mért lekérdezés-tervek alapján |
| 14. **Terheléses teszt 500 bérlőre** (csúcsidei kassza, feed-generálás, marketplace-szinkron) | a `loadtest/` séma és k6-forgatókönyvek (0.9), feed-, szinkron- és méltányossági forgatókönyvek, `verdict.sh`, `vps-500.sh` | [#6](https://github.com/zsoltacsai/fountaintrade/pull/6) (0.9), [#131](https://github.com/zsoltacsai/fountaintrade/pull/131) (R7) | #6 beolvadt, #131 nyitott | A teljes 500 bérlős, 365 napos futás a VPS-en, a küszöbök (feed 30 s, szinkron 5 s, fairness 1,5×) hangolása, az újramérés a végleges Feeds/Channels moduloknál (L1–L4) |
| 7. **VPS-re telepíthető: gazdagép-előkészítés** | `ft-bootstrap` (preflight, install, secrets, check-env, status), systemd-egységek telepítése és engedélyezése, a konfigurációs minták, a parancsok linkelése | ez a PR (R8) | nyitott | H1–H6 |
| 7. **TLS-lezárás, DNS** | az edge TLS-konfigurációja (`nginx-tls.conf`), `ft-tls` (issue, enable, renew, disable, status), megújító időzítő, HSTS, visszagörgetés | ez a PR (R8) | nyitott | S1–S9: a CA-val való kibocsátás, megújítás, böngészős és PWA-próba |
| 7. **Kézikönyv és átvétel** | [`README.md`](README.md), [`install.md`](install.md), [`tls.md`](tls.md), [`routine.md`](routine.md), [`vps-acceptance.md`](vps-acceptance.md), ez a tábla | ez a PR (R8) | nyitott | A teljes átvételi lista végigjátszása és a Tulajdonos aláírása |
| 7. **Éles indítás előfeltétele: a kulcsrotáció átadása** | `compose.prod.yaml`: `APP_PREVIOUS_KEYS`, `PASSKEYS_USER_HANDLE_SECRET`; az `ft-bootstrap secrets` a passkey-titkot az induló `APP_KEY`-re rögzíti | ez a PR (R8) | nyitott | A rotáció próbája staging-példányon (K6) |

## Ami a tervhez képest nincs (és nem VPS-függő)

- A projektfájlok (`compose.prod.yaml`, `ops/`) gazdagépre juttatása és frissítése kiadásonként ([`README.md`](README.md), „Ismert hiányok”).
- Hibafigyelés (Sentry vagy GlitchTip).
- Az egyedi bérlői domainek TLS-e.

## Kipróbálva és nincs kipróbálva (az egész szelet)

**Kipróbálva helyben (Docker, a VPS-t szimuláló környezet, bats, shellcheck, PHPUnit, `nginx -t`):** lásd a PR-ok leírásait és az átadási naplókat (`docs/handoff/entries/`). Az R8-ban: az `ft-bootstrap` és az `ft-tls` 45 bats-esete, shellcheck, az `nginx.conf` és az `nginx-tls.conf` `nginx -t`-je, valódi nginx a TLS-konfigurációval (átirányítás, ACME-kihívás, HSTS), a `compose.prod.yaml` `docker compose config`-ja.

**Nincs kipróbálva:** minden, ami a [`vps-acceptance.md`](vps-acceptance.md) táblázataiban szerepel: valódi VPS, DNS, GitHub Actions és GHCR, cosign, külső S3, tanúsítványkiadó, valódi webhook, valódi systemd, a 500 bérlős mérés.
