# Terheléses teszt (0.9): terv és első mérés

Állapot: első mérés, 2026-11-28. **Ez a B16-os gépen (laptop), korlátozott konténer-erőforrással készült becslés, nem valódi VPS-mérés.** A valódi Contabo-gépen meg kell ismételni (lásd „Nyitott kérdések”).

## 1. Cél

- Megbecsülni, hogy az 500 bérlős első cél (a terv 1. és 14. pontja) milyen VPS-méreten fut el egy gépen (alkalmazás és MariaDB együtt), és hol a szűk keresztmetszet.
- Rögzíteni a mérés módját és a kódot úgy, hogy az 1. és 3–4. szakasz valódi moduljain (Catalog, Inventory, POS) ugyanígy újra lehessen futtatni.
- A hosting-javaslat (a terv 25. pontjának 9. tétele) erre a mérésre épül.

Ami **nem** cél ebben a körben: feed-generálás és marketplace-szinkron (a 14. pont szerint a pilot előtti teszt része, de a moduljaik még nem léteznek), sorfeladatok, objektumtár, böngészős kassza (PWA).

## 2. Feltevések

Valós adat nincs, ezért minden szám **feltevés**. A mérés ezekre érvényes; ha a pilot más képet mutat, a mérést újra kell futtatni.

| # | Feltevés | Érték |
|---|---|---|
| F1 | Bérlő-eloszlás | 70% kicsi, 25% közepes, 5% nagy (500 bérlőnél 350 / 125 / 25) |
| F2 | Termékszám | kicsi 500, közepes 5 000, nagy 50 000 (összesen 2 050 000 termék) |
| F3 | Eladás naponta | kicsi ~20, közepes ~200, nagy ~2 000; naponként ±20% szórás, szombaton ×1,2, vasárnap ×0,6 (átlag ×0,97) |
| F4 | Kasszák | kicsi 1, közepes 2, nagy 4 (500 bérlőnél 700 kassza) |
| F5 | Múlt | 1 év (365 nap) eladás, 08:00–20:00 között egyenletesen |
| F6 | Tétel eladásonként | 1–5, átlag 3; mennyiség 90%-ban 1, 10%-ban 2 |
| F7 | Termék-népszerűség | ferde: a termék indexe `floor(u² × termékszám)` (`u` egyenletes); a termékek első 10%-a adja az eladások kb. 32%-át |
| F8 | Készletmozgás | nyitó mozgás termékenként, eladási mozgás tételenként, heti beérkezés a termékek 5%-ára (hétfőn) |
| F9 | Telephely | egy telephely bérlőnként |
| F10 | Csúcsidő | a bérlők 20%-a aktív egyszerre, az aktív kasszák kasszánként 2 kérést küldenek másodpercenként |
| F11 | Alapterhelés | a bérlők 5%-a aktív, kasszánként 0,5 kérés/s |
| F12 | Kérésmix | vonalkódos keresés 60%, névkeresés 7%, eladás írása 22%, eladáslista 6%, napi riport 4%, havi riport 1% |

Megjegyzés az F10-hez: kasszánként 2 kérés/s sokkal több, mint amit egy valódi kassza átlagosan küld (egy nagy bérlő 2 000 eladása 12 órára elosztva kasszánként ~0,01 eladás/s). A csúcs-forgatókönyv tehát szándékosan szigorú: a hétvégi vagy ünnepi csúcs, a sorban álló vásárlók és a kassza újrapróbálkozásai fedezete.

A csúcsidős egyidejűség az F1, F4 és F10 alapján: aktív 70 kicsi + 25 közepes + 5 nagy bérlő, 70 + 50 + 20 = **140 kassza**, **280 kérés/s**. Az alapterhelés: 18 + 6 + 1 bérlő, 34 kassza, 17 kérés/s.

## 3. A mért rendszer

### Közelítő, eldobható séma

A termék-, készlet- és eladás-modulok még nem léteznek (az 1. és 3–4. szakasz építi őket), ezért a mérés egy közelítő sémán fut, `lt_` táblaelőtaggal, csak a `loadtest` adatbázisban:

| Tábla | Tartalom | Indexek (mind `tenant_id`-vel kezdődik) |
|---|---|---|
| `lt_tenants` | bérlő-profil (méret, termékszám, napi eladás, kasszák) | elsődleges kulcs |
| `lt_registers` | kassza és utolsó nyugtaszám (sorzárral növelt számláló) | `(tenant_id, register_no)` egyedi |
| `lt_products` | termék: cikkszám, vonalkód, név, ár (fillér), ÁFA-kulcs | `(tenant_id, sku)` és `(tenant_id, barcode)` egyedi, `(tenant_id, name)` |
| `lt_stock` | készlet termékenként és telephelyenként | `(tenant_id, product_id, location_id)` egyedi |
| `lt_sales` | eladás (nyugta): kassza, nyugtaszám, végösszeg, ÁFA, fizetési mód, időpont | `(tenant_id, created_at)` |
| `lt_sale_items` | eladási tétel | `(tenant_id, sale_id)`, `(tenant_id, product_id)` |
| `lt_stock_movements` | készletmozgás (nyitó, beérkezés, eladás) | `(tenant_id, product_id, created_at)` |

Eltérések a várható végleges sémától: nincs idegen kulcs, nincs `BelongsToTenant` globális scope és Eloquent (a végpontok a query buildert használják, a `tenant_id` szűrő minden kérdésben kézzel van), nincs audit napló, nincs jogosultság-ellenőrzés és munkamenet. A végleges modulokon ezek többletköltséget jelentenek; ezért a mérés újrafuttatása az 1. és 4. szakasz után kötelező.

### Mérő végpontok

Csak `APP_ENV=loadtest` alatt regisztrálódnak (`App\Providers\AppServiceProvider` regisztrálja a `LoadTest\LoadTestServiceProvider`-t, ha az osztály létezik); a `LoadTest\` névtér csak az `autoload-dev`-ben van, és a `.dockerignore` miatt a `loadtest/` mappa nem kerül a production image-be. A bérlőt az `X-Loadtest-Tenant` fejléc adja (csak a méréshez; élesben a bérlő a munkamenetből jön).

| Végpont | Mit csinál |
|---|---|
| `POST /loadtest/sales` | POS-eladás: tranzakció; a kassza számlálóját (`lt_registers`) és a tételek készletsorait (`lt_stock`, termékazonosító szerinti sorrendben) `SELECT … FOR UPDATE`-tel zárja, csökkenti a készletet, beírja az eladást, a tételeket és a készletmozgásokat; holtpontnál háromszor próbálkozik |
| `GET /loadtest/products/search?barcode=` | pontos vonalkód (`(tenant_id, barcode)` index) a készlettel együtt |
| `GET /loadtest/products/search?q=` | név eleje (`LIKE 'xyz%'`, `(tenant_id, name)` index), legfeljebb 20 találat |
| `GET /loadtest/sales?page=` | eladáslista, 50 soros lapok, `created_at` szerint csökkenő sorrendben (offszetes lapozás) |
| `GET /loadtest/reports/daily?date=` | napi riport: óránkénti és fizetési módonkénti összesítés, ÁFA-kulcsonkénti bontás a tételekből |
| `GET /loadtest/reports/monthly?month=` | havi riport: napi összesítés és a 10 legtöbb bevételt hozó termék (eladás × tétel × termék join) |
| `GET /loadtest/tenants` | a bérlő-profilok a forgalomgenerátornak |

### Környezet

A `loadtest/compose.yaml` külön compose-projekt (`ft-loadtest`), saját MariaDB-volume-mal; a fejlesztői és a tesztadatbázist nem érinti. A generátor és a parancsok csak `APP_ENV=loadtest` és `loadtest` nevű adatbázis mellett futnak (`LoadTest\LoadTestGuard`).

- `app`: a production image (`Dockerfile`, `prod` cél: php-fpm 8.5, OPcache `validate_timestamps=0`, JIT) a `loadtest/` kóddal kiegészítve (`loadtest/Dockerfile`), `pm = static`, `config:cache`, `route:cache`, `APP_DEBUG=false`, cache és munkamenet `array`.
- `web`: `nginx:1.30-alpine`, FastCGI keepalive nélkül (mint a `docker/nginx/default.conf`), `worker_connections 4096`, hozzáférési napló kikapcsolva; a php-fpm hozzáférési naplója is ki van kapcsolva.
- `mariadb`: `mariadb:12.3.3`, `innodb_flush_log_at_trx_commit=1` a méréskor (a generáláskor 2), redo log 1 GiB, a buffer pool szintenként.
- `k6`: `grafana/k6:1.8.3`, ugyanazon a Docker-hálózaton, a mért konténerektől elkülönített CPU-kon.

Redis nincs a mért útvonalon (a végpontok nem használnak cache-t, munkamenetet és sort).

## 4. Forgatókönyvek és a mérés módja

| Forgatókönyv | Aktív bérlők | Terhelés | Hossz |
|---|---|---|---|
| `warmup` | 20% | kasszánként 1 kérés/s (140/s) | 120 s, nem értékeljük (buffer pool melegítése az újraindítás után) |
| `baseline` (alap) | 5% | kasszánként 0,5 kérés/s (17/s) | 180 s |
| `peak` (csúcs) | 20% | kasszánként 2 kérés/s (280/s) | 300 s |
| `stress` | 20% | a csúcs 0,25-, 0,5-, 0,75-, 1-, 1,25-, 1,5-, 2-, 2,5- és 3-szorosa (70–840 kérés/s), lépcsőnként 60 s (10 s felfutás) | a töréspontig |

- Terhelési modell: k6 `constant-arrival-rate`, illetve `ramping-arrival-rate` (érkezési ütem), de legfeljebb a kasszák kétszeresének megfelelő egyidejű kéréssel (`MAX_IN_FLIGHT`, a csúcsban 280). Ha a rendszer lassul, a ki nem szolgálható iterációkat a k6 `dropped_iterations`-ként számolja; ez az elmaradt igény.
- Egy iteráció = egy kérés; a kassza (és vele a bérlő) véletlenszerű az aktív kasszák közül, a kérés típusa az F12 mix szerint, a termék az F7 szerinti ferde eloszlással.
- **Töréspont**: az a stressz-lépcső, ahol a p95 meghaladja a 3 s-ot vagy a hibaarány a 10%-ot (ekkor a k6 20 s után leáll). A „még elfogadható” szint ennél szigorúbb: p95 < 500 ms és hibaarány < 1%.
- Erőforrás: a futtató szkript (`loadtest/run.sh`) a teszt alatt folyamatosan `docker stats`-ot olvas (kb. 2,5 s-onként); a CPU-érték 100% = 1 vCPU. A MariaDB állapotváltozói (buffer pool olvasások, sorzár-várakozások, holtpontok) a forgatókönyv előtt és után.
- Az adatbázis mérete: `information_schema` (adat + index) és a volume mérete (`du`).

### Futtatás

```bash
bash loadtest/run.sh build                   # production base image + load-test image
bash loadtest/run.sh generate                # 500 bérlő, 365 nap (paraméterek: loadtest:generate --help)
bash loadtest/run.sh measure vps-4c-8g       # warmup, baseline, peak, stress
bash loadtest/run.sh measure vps-6c-12g
bash loadtest/run.sh down                    # konténerek és volume törlése
```

A szintek a `loadtest/tiers/*.env` fájlokban vannak; az eredmények a `loadtest/results/<szint>/` alá kerülnek (nincs verziózva). Kisebb, arányos minta: `generate --tenants=100 --days=90` vagy `--sales-factor`, `--products-factor`; a k6-nál `LT_TENANTS=100`.

Újrafuttatás a valódi modulokon: a k6-szkript (`loadtest/k6/pos.js`) csak az URL-eket és a kérés-törzseket ismeri; a végleges végpontokhoz ezeket és a bérlő-feloldást (belépés, munkamenet) kell átírni, az adatgenerátort pedig a végleges táblákra (vagy a modulok saját generátorára) cserélni.

## 5. Mérési környezet

A mérés a **B16G314** gépen futott, nem VPS-en.

| Elem | Érték |
|---|---|
| Gép | HP ProBook 650 G8 (laptop) |
| CPU | Intel Core i7-1165G7, 4 fizikai mag, 8 szál, 2,8 GHz alap-órajel (turbó és hőkorlát a laptop szerint) |
| RAM | 32 GB |
| Lemez | Samsung SSD 980 1 TB (NVMe) |
| OS | Windows 11 Pro (10.0.26300), Docker Desktop 29.9.3 (Compose 5.7.1), WSL2 kernel 6.18.33 |
| Docker VM | 8 vCPU, 15,25 GiB RAM (a Docker Desktop beállítása, nem módosítottam) |
| Közben futott | a fejlesztői stack (`fountaintrade`) és a CI-runner (`fountaintrade-ci-runner`), mindkettő üresjáratban; a GitHub szerint a mérések alatt (07:46 és 08:15 UTC között) nem futott CI-job |

### Szintek és korlátok

A VPS-méretet úgy közelítettem, hogy az `app`, a `web` és a `mariadb` konténer **közös `cpuset`-et** kap, vagyis ugyanazon az N vCPU-n osztoznak, mint egy VPS-en. A memóriát konténerenkénti `mem_limit` osztja szét, swap nélkül (`memswap_limit` = `mem_limit`), és kb. 0,75 GiB marad az operációs rendszernek. A korábbi (B16G314) mérésekben a k6 a mért konténerektől elkülönített vCPU-kon futott (a táblázat „k6” oszlopa, ez a `LT_K6_CPUSET` felülírásával ma is reprodukálható); a szintfájlok alapértéke viszont a valódi VPS-hez igazodik: ott nincs szabad mag, ezért a k6 ugyanazokon a vCPU-kon osztozik a mért konténerekkel (`LT_K6_CPUSET` = `LT_CPUSET`).

| Szint | Megfelel | `cpuset` | app (php-fpm) | web | MariaDB (buffer pool) | Összesen | k6 |
|---|---|---|---|---|---|---|---|
| `vps-4c-8g` | 4 vCPU / 8 GB (pl. Contabo Cloud VPS 10) | 0–3 | 2,5 GiB, 24 statikus worker | 256 MiB | 4,5 GiB (3 GiB) | 7,25 GiB | vCPU 4–7 a B16-os mérésben; a szintfájl: 0–3 |
| `vps-6c-12g` | 6 vCPU / 12 GB (pl. Contabo Cloud VPS 20) | 0–5 | 3,5 GiB, 36 statikus worker | 256 MiB | 7,5 GiB (5 GiB) | 11,25 GiB | vCPU 6–7 a B16-os mérésben; a szintfájl: 0–5 |

A Contabo-csomagok pontos adatait (vCPU, RAM, lemez, ár) a Contabo oldalán ellenőrizni kell; itt csak a méretet vettem alapul.

**A korlátok érvényesültek.** Ezt a `loadtest/run.sh` (`check_limits`) mindkét szinten a mérés előtt ellenőrizte; az eredmény a `results/<szint>/limits.txt`-ben van:

- `docker inspect`: `CpusetCpus` = `0-3`, illetve `0-5`; `Memory` = `MemorySwap` = a beállított érték (a MariaDB-nél 4 831 838 208, illetve 8 053 063 680 bájt).
- A konténereken belül: `nproc` = 4, illetve 6; `/sys/fs/cgroup/cpuset.cpus.effective` = `0-3`, illetve `0-5`; `memory.max` = a beállított érték. A MariaDB-ben `@@innodb_buffer_pool_size` = 3 GiB, illetve 5 GiB, `@@innodb_flush_log_at_trx_commit` = 1.
- `docker stats`: a memória-korlát oszlop a beállított értéket mutatta, a legnagyobb mért memória ez alatt maradt. OOM-leállítás és újraindulás nem volt (minden futás után `OOMKilled=false`, `RestartCount=0`).
- CPU: telítéskor a három konténer együttes **átlagos** CPU-használata 386% volt 4 vCPU-n, illetve 558% 6 vCPU-n, vagyis a korlát közelében, alatta. Egyes mintákban az összeg a korlát fölé megy (pl. 552%, 730%). Ez mintavételi hiba: a `docker stats --no-stream` a konténereket egymás után, eltérő időablakban méri, így a három érték nem egyidejű. A `cpuset` kemény korlát (lásd a fenti `cpuset.cpus.effective`-et).

### A becslés korlátai

- **Ez a B16-on, korlátozott erőforrással készült becslés, nem valódi VPS-mérés.** A valódi Contabo-gépen meg kell ismételni, ugyanazokkal a parancsokkal.
- A laptopnak 4 fizikai magja van. A 4, illetve 6 „vCPU” a WSL2 virtuális gép vCPU-ja, ezeket a Hyper-V a 8 hardveres szálra ütemezi. A 6 vCPU-s szint tehát hyperthreadeken osztozik a 4 fizikai magon, és ugyanezeken fut a k6 is. Ezért itt a 6c/12g szint előnye kisebb, mint ami egy valódi 6 vCPU-s VPS-en várható. Igaz, a VPS vCPU-ja is jellemzően megosztott szál, és a teljesítménye a szolgáltatótól és a szomszédoktól függ.
- A laptop turbó-órajele és hőkorlátja miatt a futások között néhány százalékos eltérés lehet. Minden forgatókönyv egyszer futott le.

## 6. A generált adat

A teljes, 500 bérlős adathalmaz készült el egy évnyi múlttal, nem arányos minta. Parancs: `bash loadtest/run.sh generate --days=365 --last-day=2026-11-27`, a `tiers/generate.env` szinttel (8 vCPU; a MariaDB-nek 10 GiB, ebből 8 GiB buffer pool, `innodb_flush_log_at_trx_commit=2`).

| Tábla | Sorok | Adat (MiB) | Index (MiB) | Összesen (MiB) |
|---|---:|---:|---:|---:|
| `lt_stock_movements` | 94 800 705 | 6 043,0 | 4 165,9 | 10 208,9 |
| `lt_sale_items` | 87 420 705 | 7 161,0 | 5 386,9 | 12 547,9 |
| `lt_sales` | 29 139 542 | 1 932,0 | 646,0 | 2 578,0 |
| `lt_stock` | 2 050 000 | 110,7 | 54,6 | 165,3 |
| `lt_products` | 2 050 000 | 197,8 | 238,3 | 436,1 |
| `lt_registers` | 700 | 0,1 | 0,0 | 0,1 |
| `lt_tenants` | 500 | 0,1 | 0,0 | 0,1 |
| **összesen** | **215 462 152** | **15 444,5** | **10 491,7** | **25 936,3 (25,3 GiB)** |

A MariaDB adatkönyvtára a redo loggal együtt (`du -sh /var/lib/mysql`): **27 GB**.

Futásidők a `loadtest:generate` kimenetéből:

| Lépés | Idő |
|---|---|
| termékek | 36,9 s |
| készlet és nyitó mozgások | 28,0 s |
| 365 nap eladásai, tételei és mozgásai | 5 105,3 s; az elején ~9 s/nap, a végén ~11 s/nap, ahogy a táblák nagyobbak lettek a buffer poolnál |
| **összesen** | **5 170,7 s (86 perc)** |

A generálás a MariaDB szekvencia-motorjával (`seq_1_to_N`), `INSERT … SELECT` utasításokkal, naponként fut. Az eladások, tételek és mozgások azonosítói **determinisztikusak** (nem a futási sorrend adja őket): az eladás azonosítója `nap × napi_kiosztás + a bérlő sávjának kezdete + sorszám`, a tételé `eladás × 8 + sor`, az eladási mozgásé `2^32 + tétel`, az átvételi mozgásé `2^33 + …`. A tartalom a bérlő, a kassza és a bizonylatszám hash-éből jön, nem az azonosítóból, így tetszőleges számú worker ugyanazt az adatot adja (a tesztek és egy 50 bérlős, 20 napos VPS-futás ellenőrizte: 6 worker és 1 worker sorai, azonosítói és ellenőrző összegei megegyeznek).

**Párhuzamos generálás:** `bash loadtest/run.sh generate --days=365 --workers=8` (a `vps-500.sh` alapból 8 workerrel fut, `LT_GEN_WORKERS`). A termékeket és a készletet egy folyamat hozza létre (folytonos azonosítók), a napi sorozatot a `loadtest:generate-days` workerek készítik, bérlő-partíciónként (a bérlők napi forgalma szerint kiegyenlítve), saját kapcsolattal, `READ COMMITTED` izolációval; a generáló szinten a MariaDB `innodb_autoinc_lock_mode=2` és `innodb_snapshot_isolation=0` (a mérési szinteken az alapértékek). A `gen-gate.sh` a naplóból ellenőrzi, hogy a napi költség a 100. napra legfeljebb 1,5-szerese az első tíz napénak; ha nem, a `vps-500.sh` megáll a mérés előtt.

**Tanulság (2026-12-08, valódi VPS):** a naponkénti `UPDATE … JOIN (SELECT … GROUP BY …)` regiszterszámláló a VPS MariaDB 12.3-án `LATERAL DERIVED` (`split_materialized`) tervet kapott: minden regiszterre újra beolvasta a bérlő teljes eladássorozatát, így a napi költség a táblával nőtt (az első tíz nap 118 s volt, a 171–180. nap 1 147 s: ~10-szeres). A számítást ezért indexhatáros, `FORCE INDEX`-es, bérlő- és napszűrt lekérdezésekre cseréltük; a tábla-statisztika a gyorsan növő táblákon elavult, ezért a terv nem bízható az optimalizálóra. Ez a generátor lekérdezése (`lt_*` táblák), nem alkalmazás-lekérdezés.

A feltevések mellett egy év adata kb. 25 GiB: naponta átlagosan ~80 000 eladás, ~240 000 tétel és ugyanennyi eladási mozgás. A forgalom ~61%-át a 25 nagy bérlő adja.

## 7. Eredmények

Jelmagyarázat a táblákhoz:

- teljesített kérés/s: a k6 által elküldött és befejezett kérések száma osztva a futásidővel;
- elmaradt: a k6 `dropped_iterations` értéke, vagyis az a terhelés, amelyet nem tudott elindítani, mert mind a 2 × kasszaszámnyi egyidejű kérés foglalt volt;
- CPU: 100% = 1 vCPU, a teljes futás átlaga;
- hiba: a nem 2xx válaszok és a 10 s-os időtúllépések aránya.

### `vps-4c-8g` (4 vCPU / 8 GB)

| Forgatókönyv | Cél kérés/s | Teljesített kérés/s | Elmaradt | p50 ms | p95 ms | p99 ms | Hiba | CPU app / db / web (átlag) | RAM app / db (max) |
|---|---:|---:|---:|---:|---:|---:|---:|---|---|
| alap | 17 | 17,0 | 0 | 11,0 | 32,5 | 79,7 | 0,00% | 16% / 13% / 1% | 100 MiB / 3,2 GiB |
| csúcs | 280 | **168,0** | 33 003 (39%) | 1 592 | 2 379 | 3 529 | 0,06% | 216% / 156% / 14% (együtt 386%) | 100 MiB / 3,6 GiB |

Stressz-lépcsők (a csúcs 0,25-, 0,5-, 0,75- és 1-szerese, lépcsőnként 60 s):

| Lépcső | Cél kérés/s | Kérések | p50 ms | p95 ms | p99 ms | Hiba |
|---|---:|---:|---:|---:|---:|---:|
| 1 | 70 | 4 199 | 12,3 | 56,4 | 176,3 | 0,00% |
| 2 | 140 | 8 049 | 20,7 | **163,9** | 300,2 | 0,02% |
| 3 | 210 | 9 675 | 1 281,7 | 2 786,7 | 3 942,0 | 0,12% |
| 4 | 280 | 2 660 | 1 739,9 | 3 263,0 | 3 552,9 | 0,11% (itt állt le, mert a p95 > 3 s) |

### `vps-6c-12g` (6 vCPU / 12 GB)

| Forgatókönyv | Cél kérés/s | Teljesített kérés/s | Elmaradt | p50 ms | p95 ms | p99 ms | Hiba | CPU app / db / web (átlag) | RAM app / db (max) |
|---|---:|---:|---:|---:|---:|---:|---:|---|---|
| alap | 17 | 17,0 | 0 | 10,2 | 23,3 | 43,4 | 0,00% | 14% / 9% / 1% | 124 MiB / 3,3 GiB |
| csúcs | 280 | **187,0** | 26 632 (32%) | 1 412 | 1 976 | 2 373 | 0,15% | 281% / 257% / 20% (együtt 558%) | 125 MiB / 4,0 GiB |

| Lépcső | Cél kérés/s | Kérések | p50 ms | p95 ms | p99 ms | Hiba |
|---|---:|---:|---:|---:|---:|---:|
| 1 | 70 | 4 199 | 12,1 | 45,6 | 115,6 | 0,00% |
| 2 | 140 | 8 050 | 18,0 | **103,7** | 242,3 | 0,00% |
| 3 | 210 | 11 172 | 166,5 | 2 116,4 | 2 444,0 | 0,06% |
| 4 | 280 | 12 074 | 1 314,6 | 1 927,9 | 2 198,8 | 0,12% |
| 5 | 350 | 3 449 | 1 541,6 | 3 043,4 | 3 350,6 | 0,12% (itt állt le, mert a p95 > 3 s) |

A `warmup` (140 kérés/s, közvetlenül az újraindítás után, hideg buffer poollal) eredményét nem értékeljük. Tájékoztatásul: p95 1 315 ms (4c/8g), illetve 776 ms (6c/12g).

### Kérésenként (alapterhelés, telítés nélkül)

| Kérés | 4c/8g p50 / p95 ms | 6c/12g p50 / p95 ms |
|---|---|---|
| vonalkódos keresés | 10,0 / 23,9 | 9,2 / 15,2 |
| névkeresés | 10,5 / 25,2 | 9,1 / 14,0 |
| POS-eladás írása | 19,4 / 48,9 | 17,4 / 33,2 |
| eladáslista | 10,3 / 28,0 | 9,4 / 15,9 |
| napi riport | 13,3 / 53,9 | 11,7 / 39,7 |
| havi riport | 33,0 / 2 803,6 | 37,3 / 1 806,0 |

A havi riport magas p95-ét a nagy bérlők okozzák. Egy nagy bérlő havi riportja (≈ 60 000 eladás és 180 000 tétel összesítése, plusz a 10 legjobb termék) terhelés nélkül, egyenként lekérve 1,7–3,4 s (4c/8g). Telítéskor a havi riportok 6–15%-a túllépte a 10 s-ot; a többi kéréstípus hibaaránya 0,00% maradt.

### Az adatbázis a mérés alatt

- Buffer pool: a csúcsban a lapolvasások 99,97%-a memóriából jött (4c/8g: 127,6 millióból 33 000 lemezről; 6c/12g: 169,9 millióból 24 800). A 25 GiB-os adatbázis forró része (termékek, készlet, az utolsó hetek eladásai) elfér a 3, illetve 5 GiB-os buffer poolban. A MariaDB legnagyobb memóriája 3,6, illetve 4,3 GiB volt.
- Sorzár: a csúcsban 5 perc alatt 163, illetve 256 várakozás (összesen 8,4, illetve 21,3 s), holtpont nem volt. A kassza-számláló és a népszerű termékek készletsora nem okozott mérhető torlódást.
- A php-fpm 100–125 MiB memóriát használt (24, illetve 36 worker), ez a MariaDB-éhez képest elhanyagolható.

### Ami a mérés közben javításra szorult (az első két kísérlet)

Az első két 4c/8g-futás eredményét elvetettem, mert mérési hibát mutatott, nem a rendszer képességét:

1. A k6 legfeljebb 3000 egyidejű kérést indíthatott. Lassuláskor ez több ezer nyitott kapcsolatot jelentett: az nginx kifogyott a `worker_connections`-ből (1024), és a kérések 83%-a időtúllépéssel bukott. 140 kassza a valóságban nem nyit 3000 kapcsolatot, ezért az egyidejű kérések számát a kasszák kétszeresére korlátoztam (`MAX_IN_FLIGHT`), az nginx kapcsolatkeretét pedig 4096-ra emeltem.
2. A FastCGI keepalive (`fastcgi_keep_conn on` + `keepalive 64`) miatt az nginx üresjáratú kapcsolatai lekötötték a 24 statikus php-fpm workert, és alacsony terhelésnél is 10 s-os akadások jöttek. A repó éles nginx-konfigurációja (`docker/nginx/default.conf`) nem használ keepalive-ot, ezért a mérés végül keepalive nélkül futott. **Tanulság az éleshez:** FastCGI keepalive csak akkor kapcsolható be, ha a php-fpm workerek száma nagyobb, mint az nginx összes megtartott kapcsolata.

A nyers eredmények (`loadtest/results/`) nincsenek verziózva. A fenti számok a `vps-4c-8g` és `vps-6c-12g` mappák `*.txt`, `*.stats.txt` és `*.db-*.txt` fájljaiból valók.

## 8. Következtetés és hosting-javaslat

### Mit mutat a mérés

1. **A szűk keresztmetszet a CPU**, nem a memória és nem a lemez. Telítéskor elfogy a gép teljes CPU-ja (386% / 400%, illetve 558% / 600%). Ennek kb. 55%-a a PHP (a Laravel kérésenkénti indítása), 40–45%-a a MariaDB. Egy átlagos kérés a 4c/8g szinten kb. 23 ms CPU-időbe kerül: 13 ms PHP és 9 ms adatbázis. A memória bőven elég: a php-fpm 0,1 GiB-ot, a MariaDB 3,6–4,3 GiB-ot használt, a buffer pool találati aránya 99,97% volt.
2. **Kapacitás ezen a gépen:**
   - 4c/8g: legfeljebb ~168 kérés/s; jó válaszidővel (p95 < 200 ms) 140 kérés/s-ig.
   - 6c/12g: legfeljebb ~187 kérés/s; jó válaszidővel szintén 140 kérés/s-ig mértem (p95 104 ms), a 210 kérés/s-os lépcső már telített volt.
   - A szigorú, 280 kérés/s-os csúcsot (F10) **egyik szint sem bírta**: a terhelés 32–39%-a elmaradt, a p95 2–2,4 s volt. Hibás válasz viszont alig volt (0,06–0,15%, szinte mind havi riport).
3. **A legdrágább kérés a nagy bérlők havi riportja**: egyenként 1,7–3,4 s, terhelés alatt 10 s fölött is. Néhány egyidejű havi riport lefoglalja a php-fpm workereket és a CPU-t, és ettől minden más is lassul, a kassza is.
4. Ekkora forgalomnál a sorzár (kassza-számláló, készletsor) és a holtpont nem jelentett gondot.
5. A laptopon a 6c/12g csak ~11%-kal teljesített többet a 4c/8g-nél, mert ugyanazon a 4 fizikai magon osztozik (lásd az 5. pontot). Egy valódi 6 vCPU-s VPS-en a különbség várhatóan nagyobb, de ezt csak a VPS-en lehet megmérni.

### A feltevések szerint valószínű forgalom

Az F1–F6 szerint az 500 bérlő naponta ~80 000 eladást rögzít. 12 órára elosztva ez **átlagosan ~1,9 eladás/s** az egész rendszerben. Eladásonként kb. 4–5 kéréssel (vonalkód, keresés, írás) ez **~10 kérés/s átlag**, ennek 5–10-szeres csúcsa (szombat délelőtt, sok bérlő egyszerre) pedig **50–100 kérés/s**. Az F10 szerinti 280 kérés/s ennek a 3–5-szöröse, vagyis szándékosan szigorú felső becslés.

### Hosting-javaslat (a 25. pont 9. tételéhez)

| Kérdés | Javaslat |
|---|---|
| Melyik VPS-méret elég az 500 bérlőhöz? | **Éles indulásra 6 vCPU / 12 GB (Contabo Cloud VPS 20 méret)**, az alkalmazás és a MariaDB egy gépen. A jó válaszidővel mért 140 kérés/s a valószínű, 50–100 kérés/s-os csúcs 1,4–2,8-szerese. Ez a 4c/8g-re is igaz, de ott nem marad tartalék a worker, az ütemező, a Redis, a feed-generálás és a marketplace-szinkron (még nem mért) terhelésére, és az évi ~25 GiB-tal növő adatbázis is hamarabb kinövi a memóriát. A belső pilotra és a stagingre a 4 vCPU / 8 GB (Cloud VPS 10 méret) elég. |
| Hol a szűk keresztmetszet? | A CPU: a kérésenkénti Laravel-indítás és a MariaDB. A legdrágább kérés a nagy bérlők havi riportja. A memória és a lemez nem volt szűk. |
| Mit érdemes javítani a gépbővítés előtt? | (1) A havi és napi riportot **előre összesített táblából** kell kiszolgálni (bérlőnkénti napi összesítő, amelyet az eladás eseménye ír), nem a nyers tételekből. (2) A riport-kérések kapjanak saját, kisebb php-fpm poolt vagy menjenek sorfeladatba, hogy ne foglalják a kassza workereit. (3) A FrankenPHP/Octane-mérés (a 25. pont 7. tétele) a kérésenkénti PHP-költséget célozza, ez a mérés szerint a CPU kb. fele. |
| Mikor kell külön adatbázisgép? | Ha bármelyik teljesül: (a) a valós csúcsban a gép CPU-ja tartósan 60–70% fölött van, és ennek legalább fele a MariaDB-é; (b) a buffer pool találati aránya 99% alá esik (most évi 25 GiB a növekedés, néhány év után az adatbázis a RAM sokszorosa); (c) a mentés, a riportok vagy a feed-generálás mérhetően rontja az éles kassza válaszidejét. Ekkor a MariaDB külön VPS-re költözik, a Docker-felépítés miatt kódváltozás nélkül (a terv 14. pontja), az alkalmazás-gép pedig vízszintesen bővíthető. A mérés szerint **az 500 bérlős induláshoz még nem kell** külön adatbázisgép. |
| Lemez | A feltevések szerint évi ~25 GiB adatbázis, plusz a mentések és a binlog. A VPS lemezméretét és a mentés helyét ehhez kell választani. A nagy táblák (eladás, tétel, mozgás) archiválási tervét (14. pont) a 2.x elején el kell készíteni. |

### Cél-válaszidők (javaslat a 0. szakaszhoz)

A mért értékek alapján, a valódi VPS-en ellenőrizendő, a valószínű csúcsban (100 kérés/s):

| Kérés | p95 |
|---|---|
| vonalkódos keresés, eladáslista | < 100 ms |
| POS-eladás írása | < 200 ms |
| napi riport | < 500 ms |
| havi riport | < 2 s |
| hibaarány | < 0,1% |

## 9. Objektumtár (S3): szempontok, mérés nélkül

Fiók nélkül nem mérhető, ezért itt csak a döntési szempontok vannak, számok nélkül. A jelöltek a terv 11. pontjából: Contabo Object Storage, Hetzner Object Storage, Backblaze B2, Cloudflare R2.

| Szempont | Mit kell megnézni |
|---|---|
| Ár | tárolási díj GB/hó, minimális díj vagy minimális tárolási idő, kérésdíjak (PUT/GET) |
| Kimenő forgalom | egress díja és kerete; a termékképek a feedekben és a webáruház-szinkronban sokszor letöltődnek (a Cloudflare R2-nek nincs egress-díja, a többinél ellenőrizni kell) |
| Régió | EU-s adatközpont (GDPR, adatfeldolgozói szerződés); ugyanabban a régióban legyen, mint a VPS |
| Késleltetés | a VPS-ről mért PUT/GET késleltetés és átbocsátás (képfeltöltés, feed-generálás, mentés) |
| Kompatibilitás | S3 API: path-style vagy virtual-host stílus, előaláírt URL-ek, multipart feltöltés, CORS (a `league/flysystem-aws-s3-v3` beállításai) |
| Mentés | a napi adatbázis-mentés is ide mehet: verziózás, objektum-zárolás (immutability), másik régió |
| CDN | a képek CDN mögött: saját CDN vagy a szolgáltatóé |

Nyitott kérdés: melyik szolgáltató; a döntéshez fiók kell, és a VPS-ről mért késleltetés és átbocsátás (képfeltöltés, feed-letöltés, mentés).

## 10. Nyitott kérdések

1. **A mérést meg kell ismételni a valódi Contabo VPS-en** (4c/8g és 6c/12g), ugyanazokkal a parancsokkal; a B16-os számok csak becslések. Különösen a 6c/12g előnye kérdéses, mert itt hyperthreadeken futott.
2. A feltevéseket (F1–F12) a belső pilot adataival kell ellenőrizni (az 1.x anonimizált exportja, 25. pont F): valós eladásszám, tételszám, kasszaszám, napi eloszlás és csúcsidő.
3. Nem mért terhelések, a valódi modulokon (1., 3–5. szakasz) újramérendők: feed-generálás és marketplace-szinkron (a 14. pont szerint a pilot előtt kötelező; a közelítő sémán az 11. szakasz forgatókönyvei fedik, a végleges moduloknál újra kell mérni), sorfeladatok (worker), ütemező, Redis-alapú cache és munkamenet, kérésenkénti belépés- és jogosultság-ellenőrzés, a `BelongsToTenant` globális scope és az Eloquent költsége, audit napló, idegen kulcsok.
4. Nem mért: a futás közbeni mentés (mysqldump vagy mariabackup) hatása a kassza válaszidejére, a visszaállítás ideje a 25 GiB-os adatbázison, a binlog mérete.
5. A riportok előre összesített táblája és külön workere (lásd a javaslatot): melyik modul felelőssége, a Reportsé vagy a POS esemény-feldolgozójáé.
6. A FrankenPHP/Octane összehasonlítás ugyanezen a mérésen (a 25. pont 7. tétele).
7. Az S3-szolgáltató (9. pont): fiók és mérés a VPS-ről.
8. A Contabo-csomagok pontos adatai a döntés napján: vCPU-típus, RAM, lemez, ár, és a fix kimenő IP az eMAG miatt.

## 11. Feed, marketplace-szinkron, méltányosság és a 500 bérlős VPS-futás (R7)

A 3. szakasz végpontjai a POS-t modellezik. A terv 14. pontja a pilot előtt a feed-generálás és a marketplace-szinkron mérését is kéri 500 bérlőre, ezek moduljai (Feeds, Channels) még nem léteznek, ezért ugyanazon a közelítő sémán két új mérő végpont és négy új forgatókönyv készült. A számok ugyanúgy feltevések, a végpontok a végleges modulok terhelés-alakját utánozzák, nem a kódjukat.

### Új mérő végpontok (csak `APP_ENV=loadtest`)

| Végpont | Mit csinál |
|---|---|
| `POST /loadtest/feeds/generate` (`format`: `csv`, `json`, `xml`) | a bérlő teljes terméklistája (termék ⨝ készlet) 1000-es kulcs szerinti lapokban, formázva, SHA-256 és gzip folyamatosan (a memória nem nő a termékszámmal); a válasz: termékszám, lapok, méret, tömörített méret, ellenőrző összeg. A nagy bérlő 50 000 termékét dolgozza fel. |
| `POST /loadtest/marketplace/sync` (`batch` ≤ 1000, `after`, `latency_ms` ≤ 2000) | egy szinkron-köteg: a termékek és készletük beolvasása a kurzor után, a külső API-hívás késleltetése (`latency_ms`, alapból 40 ms, `usleep`), majd a köteg szinkron-időbélyegének írása (`updated_at`). A válasz: a szinkronizált sorok száma, a következő kurzor. |

Mindkettő a bérlő-feloldáson (`X-Loadtest-Tenant`) megy át, és csak a saját bérlő sorait olvassa és írja (teszt: `loadtest/tests/EndpointsTest.php`).

### Új forgatókönyvek (`loadtest/k6/mixed.js`)

| Forgatókönyv | Mit mér | Alapértelmezés |
|---|---|---|
| `feeds` | egyidejű feed-generálás (a közepes bérlők 80%-a, a nagyoké 20%) | 30 feed/perc, 300 s |
| `sync` | marketplace-szinkron-kötegek | 20 köteg/s, kötegenként 200 termék, 40 ms külső késleltetés |
| `combined` | a POS-forgalom fele (140/s), a feed és a szinkron **egyszerre** | a fenti értékekkel, 300 s |
| `fairness` | zajos szomszéd: 90 s csak a kis bérlők POS-forgalma (60/s), majd 180 s alatt a nagy bérlő (1-es) folyamatosan 8 párhuzamos feedet generál, közben a kis bérlők POS-a változatlanul megy | a kis bérlők p95-je a zaj alatt / előtte ≤ 1,5 |

A küszöbök a k6 `thresholds`-ában és a `loadtest/verdict.sh`-ban azonosak, környezeti változókkal felülírhatók (`LIMIT_POS_P95_MS` 500, `LIMIT_POS_FAILED` 0,01, `LIMIT_FEED_P95_MS` 30 000, `LIMIT_SYNC_P95_MS` 5 000, `LIMIT_FAILED` 0,01, `LIMIT_VICTIM_RATIO` 1,5). A POS-küszöb a 4. szakasz „még elfogadható” szintje (p95 < 500 ms, hiba < 1%); a feed és a szinkron küszöbei **javaslatok**, a pilot után finomítandók.

A `run.sh` a `feeds`, `sync`, `combined`, `fairness` nevet a `mixed.js`-hez irányítja, a többit a `pos.js`-hez; a `POS_RATE`, `FEEDS_PER_MINUTE`, `SYNC_*`, `NOISY_*`, `DURATION` stb. változókat átadja a k6-nak. `bash loadtest/run.sh full <szint>` az összes forgatókönyvet lefuttatja.

### A 500 bérlős VPS-futás

```bash
bash loadtest/vps-500.sh vps-4c-8g            # build, 500 bérlő / 365 nap generálása, minden forgatókönyv, ítélet, takarítás
bash loadtest/vps-500.sh vps-6c-12g --skip-generate --keep
bash loadtest/vps-500.sh vps-4c-8g --dry-run  # csak a lépéseket írja ki
```

A szkript előbb ellenőrzi a gépet (docker, compose, jq, legalább 70 GiB szabad hely, a szint `LT_CPUSET` és `LT_K6_CPUSET` listája belefér a gép CPU-számába; ha nem, 75-ös kilépési kóddal és a teendővel áll meg, pl. `LT_K6_CPUSET=0-3 bash loadtest/vps-500.sh vps-4c-8g`; a hiányzó vagy hibás lista is érthető hibaüzenetet ad), a végén a `loadtest/verdict.sh` kiértékeli a `results/<szint>/*.json` fájlokat (baseline és peak: p95 és hibaarány, peak: nincs elmaradt iteráció; feeds, sync, combined: soronként; fairness: arány), és a `verdict.txt`-be írja a PASS/FAIL sorokat; a kilépési kód 1, ha bármelyik küszöb sérült **vagy bármelyik kért forgatókönyvnek nincs eredménye** (a `verdict.sh --require` a SKIP-et FAIL-lá teszi; `--scenarios` nélkül mind a nyolc kell). Az ismeretlen vagy elírt forgatókönyv-nevet a `vps-500.sh`, a `run.sh` és a `verdict.sh` is 64-es kóddal elutasítja, nem fut le semmi. A teljes futás a B16-os mérés alapján (86 perc generálás + 4 × ~10 perc mérés + az új forgatókönyvek ~20 perce) kb. 2,5–3 óra.

### Kipróbálva és nincs kipróbálva (R7)

- **Kipróbálva:** a két új végpont (`EndpointsTest`: minden formátum, bérlő-elkülönítés, kötegelés, érvénytelen bemenet), a `verdict.sh` (15 bats-teszt: határértékek, elmaradt iteráció, hiányzó sor, fairness-arány, felülírás, `--require`), a `run.sh` (3 bats-teszt: ismeretlen forgatókönyv és szint), a `vps-500.sh` (16 bats-teszt: használati hibák, `--dry-run` lépéssor, kapcsolók, a CPU-listák ellenőrzése, forgatókönyv-nevek), a `mixed.js` betöltése és a forgatókönyvek összeállítása a k6 `inspect` parancsával mind a négy forgatókönyvre, a `shellcheck`. A kis helyi futás eredménye a PR leírásában és az átadási naplóban.
- **Nincs kipróbálva:** a teljes 500 bérlős, 365 napos futás VPS-en (a terv 14. pontjának kötelező pilot előtti mérése); a `feeds`, `sync`, `combined` és `fairness` forgatókönyvek teljes hosszon és terhelésen; a küszöbök (különösen a feed 30 s és a fairness 1,5×) hangolása; a végleges Feeds- és Channels-modulokon (a mérő végpontok csak a terhelés alakját utánozzák).
- **A fairness-forgatókönyv korlátja:** a zajos szomszéd itt egy HTTP-kérésben futó feed, nem sorfeladat, ezért a `TenantFairness` middleware (R4, `docs/scaling.md`) nincs a mért útvonalon; a forgatókönyv a gép erőforrás-megosztását (CPU, adatbázis-kapcsolatok, buffer pool) méri bérlők között. A sor-szintű méltányosságot az R4 PHPUnit-tesztjei fedik.

### Kis helyi futás (B16, `smoke` szint, nem mérés)

A `loadtest/tiers/smoke.env` (4 vCPU, 1 GiB app, 1,5 GiB MariaDB) és egy 40 bérlős, 7 napos minta (`generate --tenants=40 --days=7 --sales-factor=0.05 --products-factor=0.02`) csak azt igazolja, hogy a végpontok, a k6-szkript, a `run.sh` és a `verdict.sh` végigfut; a számok nem becslések.

| Futás | pos p95 | feed p95 | sync p95 | zajos szomszéd (p95 zaj alatt / előtte) | ítélet |
|---|---:|---:|---:|---:|---|
| 1. (egymás után a négy forgatókönyv) | 88 ms | 85 ms | 133 ms | 1,27 | minden küszöb alatt |
| 2. (ugyanaz, a gép közben terheltebb) | 928 ms | 916 ms | 973 ms | 2,04 | `verdict.sh`: FAIL (pos p95 > 500 ms, fairness-arány > 1,5) |

A két futás eltérése mutatja, hogy a laptopon a k6, az app, az adatbázis és a gép többi terhelése ugyanazon a magokon osztozik; a küszöb-ítélet működik (FAIL-t ad és nem nullával lép ki), de a küszöbértékek hangolásához VPS-futás kell.

## 12. A VPS-futtatás útmutatója (R7)

A cél: az első valódi VPS-en (a pilot VPS-e a Hostingertől, a mérés tervezett ideje 2026-12-12/13 körül; a csomag adatait a futás előtt rögzítsd a sablonban) a 500 bérlős mérés **egy lépéssorral, kérdések nélkül** lefusson, és a végén egy kitöltött jegyzőkönyv legyen. A lépések helyben, a `--dry-run` kapcsolóval és a bats-tesztekkel tesztelve vannak; **valódi VPS-en egyik sincs kipróbálva**.

### 12.1. VPS-előkészítő ellenőrzőlista

A terheléses teszt a saját, eldobható Compose-projektjében (`ft-loadtest`) fut, saját MariaDB-volume-mal, **nem publikál portot**, és nem érinti az éles stacket. Az alábbi lista a mérés és az utána következő éles telepítés előfeltételeit együtt tartalmazza; a mérés csak a **Gazdagép** pontokat igényli, a többi az éles telepítés előkészítése (részletek: a [`deploy.md`](deploy.md), [`backup.md`](backup.md) és a [`pilot-install-checklist.md`](pilot-install-checklist.md) 2. és 6. pontja).

| Terület | Ellenőrzés | Parancs | Mérés előtt kell |
|---|---|---|---|
| Gazdagép | Linux, 64 bit, a vCPU- és RAM-szám a csomag szerint | `nproc`, `free -m`, `uname -a` | igen |
| Gazdagép | cgroup v2 (a `run.sh` a korlátokat ebből ellenőrzi) | `stat -fc %T /sys/fs/cgroup` (várt: `cgroup2fs`) | igen |
| Gazdagép | szabad hely legalább 70 GiB a Docker adatkönyvtárán **és** a tár fájlrendszerén (a `vps-500.sh` csak az utóbbit méri, a `df -BG --output=avail .` a `loadtest/` mappa fájlrendszerére; ha a Docker adatkönyvtára máshol van, azt kézzel kell nézni) | `df -h /var/lib/docker .` | igen |
| Gazdagép | Docker Engine és compose plugin, `git`, `jq`, `tmux` | `docker --version`, `docker compose version`, `jq --version` | igen |
| Gazdagép | nincs swap, vagy a szolgáltató a korlátot nem lépteti át (a konténerek `memswap_limit` = `mem_limit`) | `swapon --show` | ajánlott |
| Gazdagép | ismert, hogy nem fut más terhelés (az éles stack, mentés, CI) a mérés alatt | `docker ps`, `systemctl list-timers` | igen |
| Gazdagép | idő szinkronban, hogy a napló és a jegyzőkönyv időbélyegei egyezzenek | `timedatectl` | ajánlott |
| Tűzfal | a mérés nem igényel bejövő portot; éles: csak 22, 80 és 443 (a Docker a kitett portokat a gazdagép tűzfalán átnyitja, a MariaDB és a Redis ezért nem publikált) | kívülről `nmap -Pn -p 22,80,443,3306,6379 <host>` | nem |
| DNS és TLS | az éles név A rekordja a VPS-re mutat, a TLS-lezárás beállítva | `dig +short <név>`, majd a TLS lépései az üzemeltetési kézikönyvben (R8) | nem |
| Mentés | az éles telepítés előtt: a külső hely, a kulcsok, az első `ft-backup full`, `drill` ([`backup.md`](backup.md) 3. pont); a **mérés adata eldobható, mentésre nem szorul** | `ft-backup list` | nem |
| `deploy.env` | `/etc/fountaintrade/deploy.env` az `ops/deploy/deploy.env.example` alapján, az `OWNER` helyőrző cseréjével (repository, cosign-azonosság) | `grep OWNER /etc/fountaintrade/deploy.env` (nincs találat) | nem |
| Titkok | az `app.env` `0600`, a titkok nem a tárban és nem a jegyzőkönyvben | `stat -c '%a' /etc/fountaintrade/app.env` | nem |

### 12.2. Futtatás lépésről lépésre

Minden parancs a tár gyökeréből indul. A teljes futás kb. 2,5–3 óra (a 86 perces generálás, a négy POS-forgatókönyv és az új négy forgatókönyv); a generált adat kb. 50–70 GiB.

1. **A tár a gépen, egy rögzített commiton.** `git clone <tár-URL> /opt/fountaintrade-loadtest && cd /opt/fountaintrade-loadtest && git checkout <commit vagy címke>`; a commit azonosítóját írd a jegyzőkönyvbe (`git rev-parse HEAD`). A tár privát: olvasási jogú deploy kulcs vagy token kell, ezek nem kerülnek a naplóba.
2. **Gépleírás a jegyzőkönyvhöz.** `nproc; free -m; df -h /var/lib/docker .; uname -a; docker --version; docker compose version` kimenetét mentsd el.
3. **A szint a géphez méretezve.** `bash loadtest/vps-tier.sh` (alapnév: `vps-local`; `--dry-run`: csak kiírja). A `loadtest/tiers/vps-4c-8g.env` és a `vps-6c-12g.env` pontosan 4, illetve 6 vCPU-s gépre való (a k6 ugyanazokon a magokon osztozik); más méretű gépen az `vps-500.sh` előellenőrzése a szint CPU-listáit a gép magszámához méri, és 75-ös kóddal elutasítja, ami nem fér bele. A `vps-tier.sh` a pontos géphez méretez: a gép magjait **közösen** osztja az `app`, a `web`, a MariaDB és a k6 között, 1 GiB-ot az operációs rendszernek hagy, a maradékból (az operációs rendszer 1 GiB-ja után) az `app` a 30%-ot kapja, a `web` fix 256 MiB-ot, a MariaDB a többit (maradék − `app` − `web`); a buffer pool a MariaDB-memória 66%-a, és a `LT_DB_FLUSH=1` (tartós commit) értéket állítja, mint élesben. Nézd át a kiírt értékeket.
4. **Próba.** `bash loadtest/vps-500.sh vps-local --dry-run`: kiírja a lépéseket, és csak a CPU-lista ellenőrzését futtatja (a szint `LT_CPUSET` és `LT_K6_CPUSET` listája belefér-e a gép magszámába, különben 75-ös kód); a docker, a compose, a `jq` és a szabad hely ellenőrzése csak éles futáskor történik meg.
5. **A futás egy tartós munkamenetben.** `tmux new -s loadtest`, majd `bash loadtest/vps-500.sh vps-local --keep 2>&1 | tee loadtest-vps.log`. (A `--keep` megtartja a stacket és az adatot, így egy forgatókönyv újrafuttatható: `bash loadtest/run.sh measure vps-local peak`; a `--skip-generate` a meglévő adatra épít.) A szétkapcsolt munkamenetet a `tmux attach -t loadtest` hozza vissza.
6. **Ítélet.** A szkript végén a `loadtest/results/vps-local/verdict.txt` PASS/FAIL sorai és a `verdict: PASS` vagy `verdict: FAIL (N failed)`; a kilépési kód 0 vagy 1. Az ítélet a 12.3. pont küszöbeit alkalmazza; a kért forgatókönyv hiányzó eredménye FAIL (nem SKIP), az elírt forgatókönyv-név 64-es kóddal megáll.
7. **Eredmények kimentése.** `tar czf loadtest-results-$(date +%F).tgz loadtest/results/vps-local loadtest-vps.log`, majd `scp` a munkaállomásra. Az eredmények a `results/` alatt nincsenek verziózva; a tárba csak a kitöltött jegyzőkönyv kerül ([`load-test-result-template.md`](load-test-result-template.md) alapján, `docs/` alá).
8. **Takarítás.** `bash loadtest/run.sh down` (a stack és a volume törlése), `docker image prune -f`. A `--keep` nélküli futás a stack és a volume törlését (`run.sh down`) maga elvégzi, az image-ek törlését (`docker image prune -f`) nem: azt kézzel kell futtatni.
9. **Megszakadt futás.** Ha a futás közben megszakad: `bash loadtest/run.sh down`, majd újra az 5. lépéstől (a generálás újra fut), vagy `--skip-generate`-tel a meglévő adaton, ha a `generate` lépés befejeződött.

Amit **nem** szabad: a mérést az éles adatbázison vagy az éles stack futása közben indítani (a közös erőforrások torzítják a mérést és az éles forgalmat), a `loadtest` környezetet (`APP_ENV=loadtest`) éles image-ben bekapcsolni (a mérő végpontok csak ebben a környezetben léteznek, és a tesztek őrzik, hogy máshol nincsenek).

### 12.3. Mérőszámok és elfogadási küszöbök

A `loadtest/verdict.sh` az alábbi küszöböket alkalmazza (környezeti változóval felülírhatók, lásd a 11. pontot). A **POS-küszöb** a 4. szakasz „még elfogadható” szintje; a **feed**, a **szinkron** és a **fairness** küszöb javaslat, amelyet az első VPS-mérés után kell megerősíteni vagy módosítani.

| Forgatókönyv | Mérőszám | Elfogadási küszöb | Változó |
|---|---|---|---|
| `baseline` | POS p95 | ≤ 500 ms, hiba < 1% | `LIMIT_POS_P95_MS`, `LIMIT_POS_FAILED` |
| `peak` | POS p95 és hiba | ugyanaz; nincs elmaradt iteráció (a cél-forgalom elérve) | – |
| `feeds` | feed p95 (a nagy bérlő 50 000 termékével is) | ≤ 30 s, hiba < 1% | `LIMIT_FEED_P95_MS`, `LIMIT_FAILED` |
| `sync` | szinkron-köteg p95 | ≤ 5 s, hiba < 1% | `LIMIT_SYNC_P95_MS`, `LIMIT_FAILED` |
| `combined` | POS, feed és szinkron együtt, soronként | a három fenti küszöb | – |
| `fairness` | a kis bérlők POS p95-je a zajos szomszéd alatt / előtte | ≤ 1,5 | `LIMIT_VICTIM_RATIO` |
| `stress` | tájékoztató: az az átbocsátóképesség, ahol a p95 vagy a hiba a küszöböt átlépi | nincs ítélet; a jegyzőkönyvbe kerül a törési pont | – |

Az ítélet mellett a jegyzőkönyvbe a következő, a `results/<szint>/` alatt keletkező mérőszámok kerülnek, és a következő **kiegészítő elfogadási feltételek** érvényesek (a `verdict.sh` ezeket nem ítéli meg, kézzel kell ellenőrizni):

| Mérőszám | Honnan | Elfogadás |
|---|---|---|
| OOM-leállítás, újraindítás | `<forgatókönyv>.stats.txt` (`oom_killed`, `restarts`) | minden konténerre `false` és `0` |
| A korlátok érvényesültek | `limits.txt` (`cpuset`, `memory.max`, `nproc`) | megegyezik a szinttel |
| Zárolási várakozás és holtpont | `<forgatókönyv>.db-before.txt` és `.db-after.txt` különbsége (`Innodb_row_lock_waits`, `Innodb_deadlocks`) | holtpont: 0; a zárolási várakozás nem nő a forgalommal arányon felül |
| Buffer pool találati arány | `Innodb_buffer_pool_reads` / `Innodb_buffer_pool_read_requests` különbsége | a lemezről olvasás aránya < 1% a `baseline` és a `peak` alatt |
| Kapcsolatok | `Max_used_connections`, `Threads_connected` | `Max_used_connections` a `max_connections` alatt |
| Erőforrás-használat | `<forgatókönyv>.stats.txt` (`cpu_avg`, `cpu_max`, `mem_max`) | a `peak` alatt a memória a korlát alatt; a CPU-telítettség a jegyzőkönyvben (a k6 ugyanazokon a magokon fut, ezért a számok **konzervatívak**) |
| Adat mérete | `loadtest:size` kimenete | a jegyzőkönyvbe |

**Az átvétel feltétele:** `verdict: PASS` (a 12.3. táblázat szerint), és a kiegészítő feltételek teljesülnek. FAIL esetén a jegyzőkönyvben szerepel, melyik küszöb sérült, és a javasolt következő lépés (hangolás: a `LT_FPM_CHILDREN`, a MariaDB-memória és a buffer pool a `vps-tier.sh` kimenetében; sor-szintű beállítások: [`scaling.md`](scaling.md)), majd a futás ismétlése. A küszöbök módosítása csak indoklással és a Tulajdonos jóváhagyásával, a jegyzőkönyvben dokumentálva.

### 12.4. Az eredmény-sablon

A jegyzőkönyv sablonja: [`load-test-result-template.md`](load-test-result-template.md). Másold le a futás dátumával (`docs/load-test-result-YYYY-MM-DD.md`), töltsd ki a `results/<szint>/` fájlokból, és commitold; a nyers fájlok (`*.json`, `*.stats.csv`) nem kerülnek a tárba.

### 12.5. Korlátok

- A k6 és a mért stack ugyanazon a VPS-en fut; a kiadott szint nem hagy külön magot a terheléskeltőnek. A mért számok emiatt **alsó becslések** (a valódi forgalmat külső kliensek keltik). Ha a pontosabb érték kell, a k6-ot egy másik gépről kell futtatni (ehhez a `web` szolgáltatás portját és a `BASE_URL`-t kellene kitenni; ez **nincs megvalósítva**).
- A terhelés a feed és a szinkron mérő végpontokon a végleges modulok terhelés-alakját utánozza, nem a kódjukat (11. pont).
- A szolgáltató és a szomszédok hatása a futások között eltérhet; ha lehet, a `baseline` és a `peak` forgatókönyvet kétszer, különböző napszakban érdemes lefuttatni, és mindkét eredményt rögzíteni.

## 13. Bérlő-igazságosság és a nehéz kérések korlátja (2026-12-08)

A VPS-mérés (a jegyzőkönyv: [`operations/load-test-result-2026-12-08.md`](operations/load-test-result-2026-12-08.md)) két gyenge pontot mutatott: a havi riport top-termék lekérdezése (a nagy bérlőnél 1,35 s) és a zajos szomszéd (egy bérlő 8 párhuzamos feed-exportja a kis bérlők p95-jét 2,6–3×-ra emelte, a határ 1,5×).

- **`monthly`:** a `ReportController::monthly` előbb termékazonosító szerint összesít és a 10 nyertesre köti a terméknevet (nem minden tételsorra): a nagy bérlőnél 1,35 s → ~0,5 s, a csúcson a p95 2 400 → 762 ms. Az eredmény azonos (teszt: `EndpointsTest`).
- **`heavy` middleware** (`App\Http\Middleware\LimitHeavyRequests`, alias `heavy`, konfiguráció `config/heavy-requests.php`): a nehéz útvonalra (feed, export, riport) tett `->middleware('heavy')` bérlőnként `HEAVY_REQUESTS_PER_TENANT` (alap: 1) és gépenként `HEAVY_REQUESTS_GLOBAL` (alap: 6) egyidejű kérést enged, a többire `429`-et és `Retry-After`-t ad (`HEAVY_REQUESTS_RETRY_AFTER`, alap: 5 s). A zárak a gyorsítótár atomikus zárai (`HEAVY_REQUESTS_STORE`, alap: az alapértelmezett tároló; élesben Redis, a terheléses mérésben `file`, mert az `array` folyamatonként külön él); a zár a kérés végén (hiba esetén is) felszabadul, egy elakadt folyamat zárja `HEAVY_REQUESTS_LOCK_SECONDS` (150 s) után lejár. A bérlő a `heavy_request_tenant` kérés-attribútumból jön (a mérésben a `ResolveTenant` állítja), egyébként a `TenantContext`-ből, végül a kliens IP-címéből. A kapcsolódó `mixed.js` zajos klienseként a k6 a `Retry-After` szerint vár.
- **Eredmény:** a kis bérlők POS p95-je zaj alatt 19,5 ms (előtte 19,4 ms), az arány 1,01× (korlát nélkül 2,64×); a feed-bérlő feldolgozott kérése 2 105 → 653, a MariaDB CPU a fairness alatt 266% → 41%.
- **Hibakezelés (2026-12-11):** ha a zártároló (Redis) nem érhető el (`$lock->get()` kivételt dob), a korlátozó **nyitva marad (fail-open)**: a kérés zár nélkül lefut, a kivétel osztálya `warning` naplóba kerül (a riport csak olvas, a bejelentkezés és a munkamenet a kiesésnél amúgy is elbukna; a korlát a kapacitást védi, nem a hozzáférést). A zár felszabadításának hibája sem töri a választ (`warning`, a zár magától lejár). A zár élettartama (`HEAVY_REQUESTS_LOCK_SECONDS`, 150 s) nem frissül, ezért legalább akkora kell legyen, mint a webszerver leghosszabb kérése (`fastcgi_read_timeout`, 60 s): ezt a `LimitHeavyRequestsTest` ellenőrzi. A `file` tároló zárának felszabadítása nem atomikus, ezért csak a mérési környezetben használjuk; élesben Redis. A `429` üzenete fordítható (`errors.heavy_busy`, `en` és `hu`); `Accept: application/json` kérésre JSON, egyébként a hibaoldal `Retry-After` fejléccel.
- **Korlát:** a `Retry-After`-t figyelmen kívül hagyó kliens `429`-es kéréseinek költsége (bérlő-feloldás) nincs mérve; élesben él-szintű `limit_req` is kell. Új nehéz végpont csak `heavy` mögé kerülhet.
