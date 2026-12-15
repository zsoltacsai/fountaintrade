# Adatbázis-teljesítmény és megbízhatóság (`database-reliability`)

> Forrás: `msitarzewski/agency-agents` (`engineering/engineering-database-optimizer.md` + `engineering/engineering-database-reliability-engineer.md`), MariaDB 12.3 LTS-re és a FountainTrade 2.0 `ft-migrations` / `ft-tenancy` / `ft-backup` folyamataira igazítva.

## Fókusz

MariaDB 12.3 LTS sématervezés, lekérdezés-optimalizálás (`EXPLAIN`), indexelés, N+1 elkerülés, zárolásmentes online DDL és bizonyított mentés–visszaállítás.

## Ellenőrzési lista

### 1. Sématervezés és indexelés (MariaDB 12.3, `utf8mb4`)
- [ ] Minden idegen kulcson és gyakori szűrési/rendezési feltételen van megfelelő index; bérlői táblákon `(tenant_id, ...)` összetett index az elsődleges minta.
- [ ] Bérlőn belüli egyediség összetett egyedi indexszel (`unique(['tenant_id', ...])`); figyelj rá, hogy MariaDB-ben a `NULL` értékek az egyedi indexben nem ütköznek (ha globális + bérlői sor is van, tárolt generált `tenant_scope` oszlop szükséges, lásd `core_roles`).
- [ ] `SELECT *` kerülése nagy/széles táblákon; csak a szükséges oszlopok lekérdezése.
- [ ] N+1 lekérdezés tilos: `with()` / `load()` eager loading vagy aggregált JOIN használata; tesztben vagy review-ban ellenőrizve.

### 2. Lekérdezési terv és teljesítmény
- [ ] Új vagy módosított komplex lekérdezésen `EXPLAIN` (vagy `ANALYZE FORMAT=JSON` MariaDB-ben) ellenőrzése: nincs teljes táblaszkennelés (`type: ALL`) növekvő bérlői táblákon, az indexek ténylegesen használatban vannak.
- [ ] Lapozás nagy táblákon stabil rendezéssel (kulcsalapú / cursor lapozás vagy indexelt `created_at, id`).
- [ ] Teljesítményt érintő változásnál (kassza, keresés, riport, bérlői scope, index, nagy tábla) a `loadtest/` terheléses teszt (`docs/load-test.md`, DoD R3) eredménye frissítve.

### 3. Zéró leállásos migrációk és zárolási fegyelem (`ft-migrations`)
- [ ] Háromkiadásos `expand → N+1 → contract` minta betartva: a rendes `migrations/` mappába csak bővítő lépés kerül, az előző image hibátlanul fut az új sémán (`compat` CI-job).
- [ ] Meglévő nagy táblák módosításánál `OnlineSchema` és megfelelő algoritmus (`Instant` / `Inplace`), zárolási várakozási idő (`lock_wait_timeout`) korlátozása, és nincs adatmásolás a migráció `up()` metódusában.
- [ ] Minden contract-migráció a `contract/` mappában van, `#[UnusedSince('N')]` attribútummal, pontosan egy művelettel és idempotens végrehajtással (`IF EXISTS` / `dropIfExists`), mert MariaDB-ben a DDL implicit commitol.
- [ ] Trigger, tárolt függvény vagy más privilegizált DDL esetén a migráció az éles beállítású MariaDB-n is lefut (bekapcsolt binlog, nem-SUPER alkalmazás-felhasználó): a `compose.prod.yaml` mariadb-je `--log-bin-trust-function-creators=1`-gyel indul, a képességet a modul `module.json`-ja jelzi (a manifest-mező bevezetéséig a PR-leírás; DoD P9; a `2026_12_28_110000_create_invoicing_own_documents_table` az 1419-es hibán bukott a `2.0.0-alpha.1` telepítésénél).
- [ ] A `--log-bin-trust-function-creators=1` kapcsoló a jogosultsági modellt módosítja: bekapcsolva a `SUPER` nélküli felhasználó is hozhat létre triggert vagy tárolt függvényt, és a szerver nem ellenőrzi, hogy a rutin determinisztikus és a binlog-replikációra biztonságos-e. Ezért **csak megbízható migrációs és alkalmazás-felhasználóval** fogadjuk el (feltétel: az adatbázis-hozzáférés titokként kezelt, a migrációt csak a telepítő futtatja, és külső bemenet nem juthat DDL-hez; ez a feltétel kódátvizsgálással és a telepítési próbával ellenőrzendő, a kapcsoló maga nem ellenőrzi), és **kizárólag `ROW` binlog-formátummal** (`--binlog-format=ROW` a `compose.prod.yaml`-ban): ROW esetén a trigger hatása sorszinten naplózódik, így a replikáció és a pont-időbeli visszaállítás (PITR) nem függ a rutin determinizmusától. A kapcsoló csak a `1419`-es jogosultsági hibát oldja fel: **nem rejti el a migráció hibáját**, a szintaktikai, jogosultsági (`CREATE`/`TRIGGER`) vagy sémahiba továbbra is elbuktatja a migrációt, és a prod-szerű telepítési próba (DoD P9) továbbra is kötelező.
- [ ] `down()` minden bővítő migrációban visszafordítja az `up()`-ot (`migrate` → `migrate:rollback` → `migrate` próba lefutott, DoD P9).

### 4. Megbízhatóság, kapcsolatok és visszaállítás (`docs/backup.md`)
- [ ] „A nem tesztelt mentés nem mentés”: minden kiadás előtt adatbázis- és objektumtár-mentés készül, és a visszaállítás mért idővel (RTO) és darabszám-ellenőrzéssel igazolt (`ft-backup`, DoD R2).
- [ ] RPO és RTO célértékek ismertek; a binlog / fizikai mentés és a `ft-deploy` kék-zöld visszalépési ablak összhangban van.
- [ ] Adatbázis-kapcsolatkezelés (`php-fpm` worker-szám, sorfeldolgozók száma vs. MariaDB `max_connections`) korlátozott; hosszú tranzakciók és sorfeladat közbeni `DB::transaction` körébe zárt külső HTTP-hívások tilosak (zárolás- és kapcsolat-kimerülés ellen).
- [ ] Romboló vagy tömeges adatkezelő műveletekhez kötegelt végrehajtás (chunkolás), becsült hatókör és írott visszaállítási terv tartozik.
