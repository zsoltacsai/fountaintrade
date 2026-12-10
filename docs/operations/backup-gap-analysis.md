# Mentés és visszaállítás: hézagelemzés és PR-terv

Állapot: 2026-12-09. A kiindulás: a terv 14. és 26. pontja (RPO ≤ 5 perc, RTO ≤ 30 perc; mentés minden kiadás előtt; visszaállítási próba havonta és az első éles telepítés előtt), a [`../backup.md`](../backup.md), a [`../monitoring.md`](../monitoring.md), a [`../app-key-rotation.md`](../app-key-rotation.md), a `ops/backup`, `ops/monitor`, `ops/deploy-sim` kód és tesztjei. A táblában „kész” csak azt jelenti, hogy a szimulált VPS-en vagy bats-tesztben le lett futtatva; a valódi VPS-en és a valódi külső tárhelyen **semmi nincs kipróbálva** ([`../backup.md`](../backup.md) 8. pont).

## Mi van meg

Az üzemeltetési mentés (nem modul, infrastruktúra) az `ops/backup/ft-backup` parancs: napi teljes Mariabackup-mentés és az objektumtár archívuma `zstd | age` titkosítással a külső helyre, 5 percenkénti binlog-szállítás, aláírt manifest (Ed25519), 7 napi / 4 heti / 12 havi megőrzés, visszaállítás külön `ft-restore-<név>` példányba (mentés pontjára vagy `--until` időpontra), havi automatikus próba (`ft-backup drill`), `ft-backup-report`, systemd-időzítők, a telepítő mentés-horga (sikertelen mentésnél a telepítés `refused`). A `ft-monitor` a `backup` és a `binlog` ellenőrzéssel, az admin `/admin/system` oldal „Mentések” kártyával jelzi az állapotot.

## Hézagok

| # | Követelmény | Állapot | Hézag | Hol zárul |
|---|---|---|---|---|
| H1 | Havi visszaállítási próba (terv 26. pont, 8. intézkedés) | a próba megvan, az időzítő is | a próba **kora és eredménye nem riaszt**: elmaradó vagy elbukó próbát a `ft-monitor` nem jelez, az admin kártya sem mutatja (a `ft-backup-report --drill-max-age-days` alapból nem ítél) | 1. PR (ez) |
| H2 | Célhely absztrakt, „most helyi/lemez, később S3 csak konfigurációval” | a külső hely S3-kompatibilis, csak konfiguráció (Backblaze B2, Cloudflare R2 is mehet) | **helyi lemez célhely nincs**. A D1 döntés (2026-12-10) a Hetzner Object Storage, ami csak konfiguráció, ezért a helyi lemez csak átmenet (a kulcsok megérkezéséig, tesztelésre), alacsonyabb prioritású | 2. PR |
| H3 | Integritás-ellenőrzés a próbában | darabszámok, migrációs tábla, ellenőrző lekérdezések, `/health/ready`, `ft:smoke` | a titkosított mezők **visszafejthetősége nincs ellenőrizve** (`app-key-rotation.md` 104. sor, `vps-acceptance.md` B6: kézi lépés) | 3. PR |
| H4 | Bérlő-szintű teljes export (terv 7. szakasz „Bármikori teljes adatexport”, Backup modul, 8. szakasz) | az S8 személyesadat-export megvan (`core_privacy`); a `docs/data-protection.md` 8. pontja szerint a teljes üzleti export a Backup modulra marad | **nincs Backup modul**: számla-, készlet-, termék-, eladásadat export nincs | 4–5. PR |
| H5 | Bérlő-szintű visszaállítás | a terv csak az exportot írja elő (633. sor); a 90. sor „export/import” az 1.x `BackupManager` megfelelője | nincs terv a bérlői visszaállításra (azonosítók, bérlőhatár, számviteli megőrzés) | **Owner-döntés** (D8), kód csak döntés után |
| H6 | Titkosítási kulcsok és az `APP_KEY` kezelése | az age-kulcsok és az aláírókulcs leírva (`backup.md` 4. pont); az `APP_KEY` rotációja leírva | az **`app.env` nincs a mentésben**, az őrzési módja nincs döntve; új gépen a mentés `APP_KEY` nélkül a titkosított mezőket (bérlői titkok, számlázó- és NAV-kulcsok, 2FA) olvashatatlanul hagyja; ugyanígy a `PASSKEYS_USER_HANDLE_SECRET` és a `BILLING_IDENTITY_KEY` (a `backup.md` 4. pontja csak az age-kulcsokról szól) | 1. PR (dokumentáció, runbook) és **Owner-döntés** (D2, D3) |
| H7 | Megbízható visszaállítási runbook | a parancsok és a lépések a `backup.md`-ben szétszórva; az átváltás (5. pont) **nincs kipróbálva** | forgatókönyvenkénti, egy helyen álló runbook | 1. PR ([`backup-restore-runbook.md`](backup-restore-runbook.md)) |
| H8 | Valódi környezet | – | valódi VPS, külső tárhely, ütemező, riasztás, objektumzár: **nincs kipróbálva** | VPS-átvétel ([`vps-acceptance.md`](vps-acceptance.md) B1–B11) |

## PR-sorrend

Egyszerre egy PR nyitott; mindegyik önállóan beolvasztható.

| # | Ág (javaslat) | Tartalom |
|---|---|---|
| 1 | `feat/backup-restore` | H1 (`ft-monitor` `drill` ellenőrzés, admin kártya), H6 és H7 (dokumentáció), a hézagelemzés és az Owner-döntések listája |
| 2 | `feat/backup-local-destination` | H2: `FT_BACKUP_DEST=local`, a titkosítás, aláírás, megőrzés és visszaállítás változatlanul; a monitor lemezfigyelése a helyi célra |
| 3 | `feat/backup-drill-decrypt-check` | H3: a visszaállított példányon futó, értéket nem naplózó parancs a titkosított oszlopok mintavételes visszafejtésére; a próba része |
| 4 | `feat/backup-tenant-export-engine` | H4: új `Backup` modul, sorfeladat, `Contracts` a forrásoknak, Laravel filesystem lemez (`backup.export_disk`), bérlőhatár-teszt |
| 5 | `feat/backup-tenant-export-ui` | H4: felület (hu/en), értesítés, jogosultság, feature flag (alapból ki), audit |
| – | (döntés után) | H5; a D2 (c) szerinti `app.env` pillanatkép |

## Szabályok, amelyeket minden PR tart

Bővítő migráció (a Backup modul első táblája új tábla, nincs contract); bérlőhatár és `tenant_id` a bérlői adatnál; titok (kulcs, jelszó, hozzáférési kulcs, az `APP_KEY`) nem kerül naplóba, válaszba, tárba; a hibaágak tesztelve; felületi szöveg hu és en; PR-onként saját átadási bejegyzés; az archív naplók és a Boost-blokk érintetlen.
