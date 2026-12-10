# Visszaállítási runbook

Állapot: 2026-12-09. Forgatókönyvenkénti összefoglaló a [`../backup.md`](../backup.md) parancsaihoz; a parancsok, a kilépési kódok és a mérések ott vannak, itt csak a döntési sorrend. **A forgatókönyvek lépései valódi VPS-en és valódi külső tárhelyen nincsenek kipróbálva** (a szimulált VPS-en az A. és a C. forgatókönyv `ft-backup restore` része igen, a B. forgatókönyv 4–6. lépése és a gépcsere nem: `backup.md` 5. és 8. pont). Riasztásnál először a [`../monitoring.md`](../monitoring.md) 5. pontja.

## Alapelvek

1. Az `ft-backup restore` **mindig külön `ft-restore-<név>` példányba** ír, az élest soha nem módosítja. Az éles adat cseréje kifejezett, kézi lépés (B. forgatókönyv).
2. Először mindig friss mentés a jelenlegi (hibás) állapotról (`ft-backup full`), hogy a visszaállítás hibája ne okozzon újabb adatvesztést. Ha a mentés nem megy, a döntés a Tulajdonosé.
3. A visszaállított példányt ellenőrizni kell, mielőtt átváltasz: `ft-backup restore` lefuttatja a `ready` és `smoke` lépést; a sorszámokat és a kritikus táblákat kézzel is nézd meg.
4. A titkos kulcs, a jelszó és az `APP_KEY` sosem kerül parancssorba, naplóba, chatbe vagy PR-be.
5. Kilépési kódok: 0 siker, 1 hiba, 2 használati hiba, **3 megtagadva** (ellenőrzőösszeg, aláírás, rossz kulcs, biztonsági szabály), 4 zárolva. A 3-ast nem szabad „megkerülni”: sérült vagy hamisított mentésből nem állítunk vissza; a következő régebbi mentést kell választani (`ft-backup list`).

## Mi kell a visszaállításhoz

| Dolog | Hol van | Ha nincs |
|---|---|---|
| A mentés (archívum, manifest, aláírás, binlog) | a külső hely | nincs visszaállítás |
| age titkos kulcs (próbakulcs a VPS-en vagy az offline kulcs) | `FT_BACKUP_IDENTITY_FILE` | a mentés nem fejthető vissza (3) |
| Az aláírókulcs **nyilvános** része | `FT_BACKUP_VERIFY_KEY_FILE` (`backup-signing.key.pub`); az offline kulcs mellett is őrizendő | a manifest nem ellenőrizhető, a visszaállítás megtagad (3) |
| `app.env` az **akkori `APP_KEY`-jel**, az `APP_PREVIOUS_KEYS`, a `PASSKEYS_USER_HANDLE_SECRET` és a `BILLING_IDENTITY_KEY` értékével | **nincs a mentésben**; az őrzése Owner-döntés ([`backup-owner-decisions.md`](backup-owner-decisions.md) D2) | az adatbázis visszaáll, de a titkosított mezők olvashatatlanok ([`../app-key-rotation.md`](../app-key-rotation.md) 1. pont: bérlői titkok, számlázó- és NAV-hitelesítők, 2FA); a passkey-ek és a Billing próba-azonosítói (`BILLING_IDENTITY_KEY`) érvénytelenek |
| `backup.env` (a külső hely hozzáférése) | a VPS-en; új gépen a Tulajdonosnál újra kell kiállítani | nem érhető el a mentés |
| Az eszköz-image (`fountaintrade-backup-tools`) | a gépen; új gépen `docker build` ([`../backup.md`](../backup.md) 3. pont) | nincs |

## A. Véletlen törlés vagy hibás adatmódosítás (pont-időbeli visszaállítás)

Az éles rendszer működik; egy adat egy ismert időpontban hibásodott meg.

1. Az időpont (UTC, másodperc pontossággal) a hiba előtti utolsó jó pillanat.
2. `ft-backup restore latest --until 'YYYY-MM-DD HH:MM:SS' --target pit` (a legutóbbi mentés és a binlog az időpontig). Ha a hiba időpontja a legutóbbi mentés **előtti**, a megfelelő régebbi mentés azonosítóját add meg `latest` helyett (`ft-backup list`).
3. A `ft-restore-pit` példányban ellenőrizd az érintett adatot. A teljes példány az élest nem váltja fel: a hibás sorokat a Tulajdonos és az üzemeltető **kézzel, soronként** pótolja az éles adatbázisba, a bérlőhatár megtartásával (`tenant_id`), mentés után.
4. `ft-backup discard pit`.

A visszaállítás ideje: a mentés pontjára ~11–15 perc, a binlog lejátszásával egy napnyi forgalomnál ~25 perc (becslés a 25 GiB-os adatbázisra, `backup.md` 7. pont).

## B. Az éles adatbázis sérült, a gép él (teljes csere)

1. `ft-deploy status`; karbantartási jelzés az állapotoldalon.
2. `ft-backup restore latest --target recover` (vagy `--until`). Ellenőrzés a `ft-restore-recover` példányon.
3. Az éles `worker`, `scheduler`, `app-<szín>` és `web-<szín>` leállítása; **friss `ft-backup full`** a hibás állapotról is.
4. Az adatkötet cseréje, az éles `mariadb` indítása, azonnal `ft-backup full` (a binlog újraindul): `backup.md` 5. pont 4. lépés.
5. Objektumok, ha kell: `backup.md` 5. pont 5. lépés.
6. Az alkalmazás indítása, `/health/ready`, `ft:smoke`, `ft-backup full`, `ft-backup discard recover`.

A 4–6. lépés **nincs kipróbálva**; az első valódi használat előtt a szimulált környezetben végig kell vinni (`backup.md` 9. pont).

## C. A VPS elveszett (új gép)

Előfeltétel: megvan az offline age-kulcs, az aláírókulcs `.pub`-ja, az `app.env` az `APP_KEY`-jel (D2), a `backup.env` adatai.

1. Új gép: [`install.md`](install.md) 2–5. pont (gazdagép, projektfájlok, `ft-bootstrap`, titkok), a 6. pont mentési része: eszköz-image, `backup.env`, címzettfájl.
2. A **teljes eredeti `app.env`** a `/etc/fountaintrade/app.env` helyére (`0600`, root) **az `ft-bootstrap secrets` előtt**: az csak akkor generál titkokat, ha az `app.env` még nincs meg. Részleges visszaírás nem elég: az `APP_KEY` és az akkori `APP_PREVIOUS_KEYS` nélkül a titkosított mezők olvashatatlanok; a `PASSKEYS_USER_HANDLE_SECRET` és a `BILLING_IDENTITY_KEY` nélkül a passkey-ek és a próba-azonosítók érvénytelenek; a `DB_PASSWORD`, `DB_ROOT_PASSWORD` és `REDIS_PASSWORD` eredeti értéke kell, mert a visszaállított adatbázisban az akkori jelszavú felhasználók vannak (új jelszóval az alkalmazás nem csatlakozik).
3. Az offline kulcsot ideiglenesen a gépre (csak a visszaállítás idejére, `0600`), `FT_BACKUP_IDENTITY_FILE` az ő útvonalára; a `.pub` az `FT_BACKUP_VERIFY_KEY_FILE` helyére.
4. `ft-backup list`, majd `ft-backup restore latest --until end --target recover` (minden feltöltött binloggal).
5. Átváltás a B. forgatókönyv 3–6. lépése szerint (itt nincs „régi” éles adat, az első `ft-deploy install` helyett a visszaállított adatkötetet használja az éles `mariadb`).
6. DNS és TLS: [`tls.md`](tls.md). Az offline kulcsot töröld a gépről; új próbakulcs és új címzettfájl, új aláírókulcs-pár **új mentési előtaggal** (`FT_BACKUP_S3_PREFIX`, mert a binlog-számozás újrakezdődik: `backup.md` 8. pont).
7. Ha a VPS feltörés miatt veszett el: a régi próbakulcsot és aláírókulcsot kompromittáltnak kell tekinteni (`backup.md` 4. pont), és az `APP_KEY` vészhelyzeti rotációja ([`../app-key-rotation.md`](../app-key-rotation.md) 2. pont).

## D. A visszaállítás megtagad (3-as kilépési kód)

| Üzenet | Jelentés | Teendő |
|---|---|---|
| `checksum mismatch` | az archívum sérült vagy csonka | a következő régebbi mentés (`ft-backup list`) |
| `the manifest signature … is missing or invalid` | a manifest nem a mi aláírókulcsunkkal készült, vagy a `.pub` nem a helyes | ellenőrizd a `.pub` fájlt; ha az helyes, a mentés **gyanús**: ne használd, riasztás a Tulajdonosnak |
| `the signed manifest does not describe …` | érvényes, de más azonosítójú mentést tettek a mappa alá | gyanús, mint fent |
| `no identity matched any of the recipients` | rossz age-kulcs | a másik (offline) kulcs |
| a binlog-lánc hézagos | hiányzó binlog-fájl | `--until` nélkül a mentés pontjára; az RPO romlik |

## E. Egy bérlő adata (bérlői export, visszaállítás)

A bérlő teljes adatexportja a Backup modul feladata (4–5. PR). **Bérlői visszaállítás nincs**: az Owner-döntés D8 szerint a pilot alatt az A. forgatókönyv (a platform üzemeltetője soronként pótol) az eljárás.

## Ellenőrzőlista a visszaállítás után

- [ ] `/health/ready` és `ft:smoke` zöld, `migrate:status` függő migráció nélkül.
- [ ] Sorszámok a manifesthez és az utolsó ismert állapothoz mérve rendben.
- [ ] Egy bérlő titkosított beállítása (pl. NAV technikai felhasználó) megnyitható, egy Tulajdonos be tud lépni 2FA-val: az `APP_KEY` helyes.
- [ ] `ft-backup full` lefutott az új állapotról, `ft-backup list` mutatja; `ft-monitor` zöld.
- [ ] Az `ft-restore-*` példányok törölve (`ft-backup discard <név>`); az ideiglenesen a gépre tett offline kulcs törölve.
- [ ] A visszaállítás ideje és oka a Tulajdonos jegyzőkönyvében.
