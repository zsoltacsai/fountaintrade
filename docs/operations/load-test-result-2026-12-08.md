# 500 bérlős terheléses teszt: eredmény-jegyzőkönyv, 2026-12-08

A sablon: [`../load-test-result-template.md`](../load-test-result-template.md); a mérés módja és a küszöbök: [`../load-test.md`](../load-test.md). A nyers fájlokat (`*.json`, `*.stats.csv`) nem commitoltuk; a VPS-en vannak (`/opt/fountaintrade-loadtest/results-vps-local-2026-12-08.tgz` és `results-vps-local-run3-2026-12-08.tgz`). Titok, token és kulcs értéke nincs benne.

**Ez a mérés a `loadtest/` közelítő sémáján futott (`lt_*` táblák, query builder), nem a valódi modulokon; a számok a VPS-re és erre a sémára érvényesek.**

## 1. A futás adatai

| Mező | Érték |
|---|---|
| Dátum | 2026-12-08 (a generálás és a három mérési futás ugyanazon a napon, UTC; a pontos időket a VPS-en lévő naplók őrzik) |
| Futtatta | Claude (ügynök) a `vps-500.sh vps-local --keep` generálással, majd kézzel indított `run.sh measure` futásokkal |
| Kód | az első mérés (1–2. futás): `fix/loadtest-generator-register-update` ág (`6c7645c6`); a harmadik futás: `perf/heavy-request-limit` ág (a PR-ban); a kódot a VPS-re másolatként vittük, a futó image a másolatból épült |
| Szint | `loadtest/tiers/vps-local.env`: `cpuset` 0–7 minden konténernek (a k6 is ugyanazokon a magokon, mint a mért konténerek), app 4 488 MiB és 48 statikus php-fpm worker, web 256 MiB, MariaDB 10 218 MiB és 6 743 MiB buffer pool, `innodb_flush_log_at_trx_commit=1` |
| Futások | **1. futás** (a k6 nem tudta menteni az eredményt, elvetve); **2. futás** (`measure2`): warmup, baseline, peak, stress, feeds, sync, combined, fairness a javítás előtti kóddal; **3. futás** (`measure3`): fairness, feeds, combined, peak az új kóddal; **4. futás** (`measure4`, 2026-12-09, a `main` `4d7f502` kódjával, a CI-futtató leállítva): warmup, stress, fairness |
| Generálás | 1 503 s (25 perc), 8 worker |

## 2. A gép

| Mező | Érték |
|---|---|
| Szolgáltató és csomag | VPS `213.182.213.208` (host: `vendolum`); a csomag neve nincs rögzítve |
| vCPU, RAM, lemez | 8 vCPU (AMD EPYC-Rome, 1 szál/mag), 15 986 MiB RAM, 310 GB lemez (13% foglalt) |
| OS és kernel | Ubuntu 26.04.1, `7.0.0-48-generic` |
| Docker, compose | 29.10.1, Compose 5.8.1 |
| cgroup | v2 |
| Swap | nincs |
| Más futó terhelés | a mérés alatt nem futott CI-futtató és más szolgáltatás; a szolgáltató Zabbix ügynöke fut. A harmadik futás alatt a második CI-futtató dind démonja regisztrálva és tétlenül futott (a futtató konténer leállítva, 0 job), a CPU-használata a mérésben nem látszik |

A korlátok érvényesültek (`limits.txt`): `cpuset` 0–7 és a memória-korlát = swap-korlát mindhárom konténeren, `docker inspect` és cgroup szerint egyezik; OOM-leállítás és újraindítás sehol nem volt.

## 3. Az adat

| Mező | Érték |
|---|---|
| Generálás ideje | 1 503 s (a korábbi, egyetlen workerrel készült generálás 86 perc volt, és a napi költség a táblával nőtt; a javítás és a 8 worker: [`../load-test.md`](../load-test.md) 6. pont; a `vps-500.sh` teljes futása 4 016 s) |
| Bérlők, napok | 500, 365 |
| Táblasorok és méret | `lt_sales` 29,13 M, `lt_products` 2,05 M, `lt_stock` 2,05 M sor; összesen 28,8 GiB (adat 17,5 GiB, index 10,7 GiB); `du -sh /var/lib/mysql`: 30 GB |
| Gate | a napi költség 100 nap után legfeljebb 1,5× az első tízé: PASS (a CPU a generálás alatt ~88%) |

## 4. Ítélet (`verdict.txt`, a 2., 3. és 4. futás eredményeiből összeállítva)

```
PASS  baseline     all: p95 20.3 ms (limit 500), failed 0 (limit 0.01), 3062 requests
PASS  peak         all: p95 25.9 ms (limit 500), failed 0 (limit 0.01), 84002 requests
PASS  feeds        feed: p95 585.9 ms (limit 30000), failed 0 (limit 0.01), 151 requests
PASS  sync         sync: p95 63.4 ms (limit 5000), failed 0 (limit 0.01), 6001 requests
PASS  combined     pos: p95 19.1 ms (limit 500), failed 0 (limit 0.01), 42001 requests
PASS  combined     feed: p95 496.5 ms (limit 30000), failed 0 (limit 0.01), 150 requests
PASS  combined     sync: p95 61.6 ms (limit 5000), failed 0 (limit 0.01), 6001 requests
PASS  fairness     pos during noisy neighbour: p95 18.4 ms (limit 500), failed 0 (limit 0.01), 10801 requests
PASS  fairness     victim p95 during/before = 0.9345 (limit 1.5)
verdict: PASS
```

A `baseline` és a `sync` eredménye a 2. futásból (a javítás előtti kód), a `peak`, `feeds`, `combined` a 3. futásból, a `warmup`, `stress` és `fairness` a 4. futásból (a beolvadt kód) való; a futások ugyanazon az adaton és ugyanazon a gépen mentek. A fenti `verdict.txt` a 4. futás után is `PASS`.

| Forgatókönyv | Mérőszám | Mért érték | Küszöb | Ítélet |
|---|---|---|---|---|
| baseline (17/s) | POS p95 / hiba | 20,3 ms / 0% | 500 ms / 1% | megfelel |
| peak (280/s) | POS p95 / hiba / elmaradt iteráció | 25,9 ms / 0% / 0 (előtte: 29,9 ms) | 500 ms / 1% / 0 | megfelel |
| feeds (30/perc) | feed p95 / hiba | 585,9 ms / 0% | 30 s / 1% | megfelel |
| sync (20/s) | szinkron p95 / hiba | 63,4 ms / 0% | 5 s / 1% | megfelel |
| combined | POS / feed / szinkron p95 | 19,1 / 496,5 / 61,6 ms | a fentiek | megfelel |
| fairness | kis bérlők p95 zaj alatt / előtte | 3. futás: 19,5 / 19,4 ms = 1,01×; **4. futás: 18,4 / 19,6 ms = 0,93×** (korlát nélkül: 2,64× és 2,97×) | ≤ 1,5 | megfelel |
| stress | törési pont | **4. futás (új kód):** a p95 a **420/s-es lépcsőig 59 ms alatt marad** (70/s: 18; 140/s: 19; 210/s: 21; 280/s: 25; 350/s: 38; 420/s: 59 ms), **560/s-nél** 666 ms (telítés, innen 666–700 ms); átbocsátás 327,9/s; 33 126 elmaradt iteráció; hiba 0,00% minden lépcsőn; a `monthly` p95 989 ms. **2. futás (régi kód):** a telítés már 350/s-nál (p95 881 ms), átbocsátás 301,5/s, 47 202 elmaradt iteráció, a `monthly` kérések 1,49%-a hibás, p95 3 090 ms | tájékoztató | a töréspont a csúcs (280/s) 1,5–2-szerese (420–560/s között), korábban 1,25-szöröse (350/s) |

A feltevések szerinti csúcsot (280 kérés/s) a gép a POS-műveleteken a küszöb alatt tartja (p95 26 ms az 500 ms ellen); az átírt `monthly` lekérdezéssel a telítés 420 és 560 kérés/s között jön (előtte 350/s-nál), a tartalék a csúcshoz képest kb. 50–100%.

## 5. Kiegészítő feltételek

| Mérőszám | Érték | Elfogadva |
|---|---|---|
| OOM-leállítás, újraindítás | nincs (`oom_killed=false`, `restarts=0` mindhárom konténeren, minden forgatókönyv után) | igen |
| A korlátok érvényesültek | igen (`limits.txt`) | igen |
| Holtpont (`Innodb_deadlocks`) | 0 a csúcson és a fairness alatt | igen |
| Zárolási várakozás (`Innodb_row_lock_waits`) | 31 a csúcson (84 002 kérés, 18 387 eladás), 67 ms összes várakozás | igen |
| Buffer pool lemezről olvasás | csúcson: 45 192 lemezolvasás / 151,5 M kérés = 0,03% | igen |
| `Max_used_connections` | 14 a csúcson, 7 a fairness alatt | igen |
| CPU átlag / max (csúcs, új kód) | app 344% / 510%, MariaDB 88% / 222%, web 15% / 18%, k6 32% / 56%; összesen 447% / 660% a 800%-ból | |
| CPU átlag / max (csúcs, régi kód) | app 335% / 542%, MariaDB 152% / 386%; összesen 502% / 741% | |
| Memória maximum | app 190 MiB, MariaDB 3 670 MiB (csúcs, új kód); stresszben (4. futás) MariaDB 2 890 MiB, app 178 MiB; a 4. futás stressz-CPU-ja: app 371% átlag / 606% max, MariaDB 102% / 267%, web 15%, k6 29% | igen |

## 6. Megfigyelések

**Szűk keresztmetszet.** A kérések nagy része php-fpm CPU (app 335–360% átlag csúcson és stresszben); a MariaDB 90–160%. A gép (az átírt `monthly` lekérdezéssel) a 420/s felett telítődik: a 7. stressz-lépcsőtől (560/s) a p95 ~670–700 ms, a p50 ~510–560 ms, és a k6 az elmaradt iterációkat eldobja (a régi kóddal már a 350/s-os lépcsőtől, p95 ~800–880 ms). A k6 ugyanazokon a magokon fut, mint a mért konténerek (a VPS-en nincs külön mag), átlag ~30%, csúcson ~60% CPU-t visz el; egy külön gépről mért érték valamivel jobb lehet.

**`monthly` havi riport (a leglassabb művelet).** A top-termékek lekérdezés (eladás × tétel × termék join) a nagy bérlőnél (58 380 eladás és ~175 000 tétel a hónapban) 1,35 s volt terheletlenül, a közepesnél 75 ms. A terv indexalapú volt (`lt_sales_tenant_id_created_at_index`, `lt_sale_items_tenant_id_sale_id_index`, a termék elsődleges kulcsra), a költség tehát a tételek számával arányos: minden tételre külön termék-keresés ment. Átírtuk: előbb termékazonosító szerint összesít (a termékhez nem kötve), a 10 legjobbra köti csak a terméknevet: a nagy bérlőnél 1,35 s → ~0,5 s, a közepesnél 75 → 47 ms (azonos eredmény, teszt őrzi). A csúcson a `monthly` p95 2 400 ms → **762 ms**, p99 7 821 → 977 ms, max 9 403 → 1 426 ms. A maradék ~0,5 s a nagy bérlők 175 000 tételének beolvasása: ezen csak előaggregálás segít (napi összesítő tábla bérlő × nap × termék), ami a valódi Reports modul tervezési kérdése.

**Fontos: a valódi `Reports` modul nem így számol.** A `ReportService::sales()` az időszak összes eladását és tételét **PHP-ba tölti be** (`SaleDirectory::between` Eloquent `with('lines')`, majd PHP tömbökben összegez). Egy nagy bérlő havi riportja (58 000 eladás, 175 000 tétel) ezzel memória- és időkockázat; a loadtest nem ezt méri. A javítás (adatbázis-szintű összesítés, vagy előaggregálás) a Reports modul feladata, ez a PR nem nyúl hozzá.

**Fairness (bérlő-igazságosság).** Egy nagy bérlő 8 párhuzamos feed-exportja (korlát nélkül) 2,64–2,97×-ra emelte a kis bérlők POS p95-jét; a MariaDB átlagosan 266%, csúcson 410% CPU-t használt a fairness alatt, a feed p50 681 ms volt. Új `heavy` middleware (`App\Http\Middleware\LimitHeavyRequests`): bérlőnként 1 egyidejű nehéz kérés és gépenként 6 (`HEAVY_REQUESTS_PER_TENANT`, `HEAVY_REQUESTS_GLOBAL`), felette `429` és `Retry-After`, atomikus zárakkal (a gyorsítótár-tárolón: élesben Redis, a mérésben `file`). Eredmény: a feed-bérlő feldolgozott kérései 2 105 → 653, a MariaDB 266% → 41% CPU a fairness alatt, a kis bérlők POS p95-je zaj alatt 19,5 ms (előtte 19,4 ms), **1,01×**. A `combined` alatt a limit nem szólt bele (0 elutasított kérés).

**A feed és a sync** a feltevés szerinti ütemben (30/perc, 20/s) nem terheli a rendszert: a feed p95 0,5–0,6 s (nagy bérlő 50 000 termékkel), a sync p95 63 ms.

**Ismétlés-szórás.** A `peak` háromszor futott: POS-összes p95 28,6 ms (az elvetett 1. futás konzolja), 29,9 ms (2. futás) és 25,9 ms (3. futás, új kód); a különbség a mérési zaj nagyságrendje, a `peak` p95 javulása nem tulajdonítható biztosan a változtatásnak (a `monthly` p95 javulása 2 400 → 762 ms viszont egyértelmű).

## 7. Döntés és következő lépések

| Kérdés | Válasz |
|---|---|
| A küszöbök megerősítve vagy módosítva | megerősítve (POS p95 500 ms, hiba 1%, feed 30 s, szinkron 5 s, fairness ≤ 1,5×); a fairness-küszöböt a `heavy` limit nélkül nem teljesítette, vele igen |
| Worker-szám és sor-beállítások | `FPM_CHILDREN` 48 (statikus) 8 vCPU-n; a sorfeladatok (`QUEUE_WORKERS`) nem mértek; a `heavy` limit alapja 1/bérlő, 6/gép, csak a feed-útvonalon van bekötve |
| A hosting-csomag elegendő az első 500 bérlőre | a közelítő sémán a feltevés szerinti csúcsot (280/s) 25% tartalékkal bírja egy 8 vCPU / 16 GiB-os VPS; **a valódi modulokkal (jogosultság, munkamenet, audit napló, Eloquent, valódi Reports) ez nem igazolt**: a pilot előtt a terhelést a végleges moduloktól újra kell mérni |
| Szükséges hangolás vagy új mérés | (1) a valódi `Reports` modul havi riportja adatbázis-szintű összesítéssel, nagy bérlőn mérve; (2) a nehéz útvonalak (feed, export, riport) a `heavy` middleware mögé, ahogy elkészülnek; (3) a `baseline` és a `sync` újrafuttatása az új kóddal (a `warmup`, `stress`, `fairness` újrafutott); (4) nem figyelmeztetett kliens (a `Retry-After`-t figyelmen kívül hagyó, folyamatosan próbálkozó kliens) a `429`-es útvonal költségével: nem mértük, élesben él-szintű `limit_req` kell |
| Átvétel | Tulajdonos, dátum: _nyitott_ |

## 8. Ami nincs kipróbálva

- A `baseline` és a `sync` az új kóddal nem futott újra (a 2. futásból valók); a `stress` 560/s feletti viselkedése (dropped iterations) a k6 280 egyidejű kérésre korlátozott beállítása szerinti telítést mutatja, nem a gép valódi felső határát.
- A mérési stack a 4. futás után törölve (`run.sh down`), a nyers eredmények a VPS-en: `/opt/fountaintrade-loadtest/results-vps-local-run4-2026-12-09.tgz`.
- Minden forgatókönyv egyszer futott (a `peak` kétszer a két kóddal); szórás nem mérhető.
- A `heavy` limit a `file` gyorsítótár-tárolón ment egyetlen app konténeren; a Redis-es (élesben használt) és a több szerveres működés nincs kipróbálva. A middleware tesztje az `array` tárolón fut.
- A Retry-After-t figyelmen kívül hagyó kliens (lásd fent) és a hálózati késleltetés (a k6 ugyanazon a gépen fut) nincs mérve.
- Valódi modulok, böngészős kassza (PWA), objektumtár, sorfeladatok nincsenek a mért úton.
