# Méretezés: sorok, méltányos ütemezés, indexek, archiválás (terv 14. pont)

Az első cél kb. 500 bérlő egy VPS-en. Ez a leírás a terv 14. pontjának üzemeltetési oldalát rögzíti; a terheléses teszt: [`load-test.md`](load-test.md).

## 1. Sorok típusonként

A sorok nevei a `FountainTrade\Core\Contracts\Queue\QueueName` felsorolásban vannak (a modulok csak ezt használhatják: `Contracts`), a lista a `config/queues.php` `names` kulcsában tükröződik (teszt őrzi az egyezést).

| Sor | Mire való | Példa |
|---|---|---|
| `critical` | a telepítés és az üzemeltetés által megvárt rövid feladatok | – |
| `default` | minden, aminek nincs külön sora | importfuttatás |
| `invoicing` | számla- és nyugtaadat-küldés a külső szolgáltatók felé | `ArchiveInvoicePdf`, `SubmitReceiptData` |
| `channels` | marketplace és webáruház szinkron | WooCommerce, eMAG, Allegro |
| `feeds` | feed-generálás | Árukereső, Pepita |
| `ai` | AI-feladatok | – |
| `mail` | e-mail és SMS | értesítések |

Új feladat a saját sorát a konstruktorban adja meg (`$this->onQueue(QueueName::Channels->value)`).

## 2. Worker-folyamatok

- A `worker-<szín>` szolgáltatás (a telepítő ezt cseréli kék-zölden) az image `ft-worker` felügyelőjét futtatja (`docker/php/ft-worker`). A `QUEUE_WORKERS` környezeti változó csoportokat ír le: `sorok[:folyamatok]`, pontosvesszővel elválasztva. Alapérték: `critical,default,mail:2;invoicing:2;channels,feeds,ai:2`, azaz hat folyamat, három csoport; így egy bérlő marketplace-szinkronja nem foglalja le a számlázó folyamatokat.
- Egy folyamat a `--max-time` (alap 3600 s) után kilép, a felügyelő újraindítja; `TERM` jelre minden folyamat befejezi a futó feladatot, majd a felügyelő kilép (a `stop_grace_period: 120s` ehhez igazodik). Ha egy folyamat-hely váratlanul megszűnik, az egész konténer leáll és a Docker újraindítja.
- Hangolás: `QUEUE_WORKER_TRIES` (3), `QUEUE_WORKER_MAX_TIME` (3600), `QUEUE_WORKER_TIMEOUT` (60), `QUEUE_WORKER_SLEEP` (3). Ha egy `queue:work` folyamat nem nulla kilépési kóddal és `QUEUE_WORKER_MIN_UPTIME` (10 s) alatt újra meg újra kilép, a felügyelet exponenciális várakozással (`QUEUE_WORKER_RESPAWN_DELAY` × 2^n, legfeljebb 30 s) indítja újra, `QUEUE_WORKER_MAX_FAST_FAILURES` (5) egymás utáni gyors hiba után feladja: a konténer kilép, a Docker újraindítja (a saját visszatartásával), a hiba így a `docker ps`-ben és a figyelőben látszik, nem pörög hiba nélkül. A folyamatok száma a VPS magjaihoz igazítandó: a terheléses teszt (`docs/load-test.md`) mondja meg, hány kell; a számok itt nem mérések, hanem induló javaslatok.
- **Időkorlátok és újrakiadás.** A Redis-sor `retry_after` értéke (`REDIS_QUEUE_RETRY_AFTER`, alap 3900 s) **nagyobb kell legyen a leghosszabb feladat időkorlátjánál** (ma az import `ProcessImportRun`, 3600 s), különben a még futó feladatot a sor egy másik workernek is kiadja. A worker `--timeout` értéke explicit (`QUEUE_WORKER_TIMEOUT`, alap 60 s), a feladat saját `$timeout` tulajdonsága ezt felülírja. Szabály: minden `ShouldQueue` osztály `$timeout` értéke (ha nincs, a worker-timeout) kisebb a `retry_after`-nél; ezt a `tests/Feature/Queue/QueuedJobTimeoutsTest` és az `ft:preflight` `queue-retry-after` ellenőrzése is kikényszeríti (`App\Queue\QueuedJobTimeouts`). Hozadék: egy kemény összeomlás (OOM, `kill -9`) után az elveszett feladat legfeljebb `retry_after` múlva kerül újra sorra; a normális időtúllépést és a hibát a worker azonnal kezeli. Ha a hosszú feladatok miatt ez túl lassú, külön connection kell a hosszú feladatoknak (nyitott feladat). Az import `Apply` fázisa `WithoutOverlapping` zárat (`import-run:<id>`, lejárat = a feladat időkorlátja) kap: a második másolat eldobódik, nem fut párhuzamosan. A `BuildTenantExport` időkorlátja 900 s, egy próbálkozás (az időtúllépés után a kérelem a 2 órás elévülésig `pending`, utána újra kérhető).
- A telepítés `ft:queue:idle` ellenőrzése a `DEPLOY_CRITICAL_QUEUES` sorokat várja meg (alap: `critical,invoicing`, hogy a külső szolgáltatónak éppen küldött számla ne szakadjon meg).
- Helyi fejlesztésben (`compose.yaml`) egy worker kezeli az összes sort.

## 3. Bérlőnkénti méltányos ütemezés

`FountainTrade\Core\Contracts\Queue\TenantFairness` feladat-middleware (`TenantAware` feladatokra): sorra és bérlőre egyszerre legfeljebb `concurrency` feladat fut, és percenként legfeljebb `per_minute` indulhat. A korlát átlépésekor a feladat `release`-elődik (`release_delay` másodperc, alap 15), a többi bérlő feladata addig tovább fut. A korlátok a `config/queues.php` `tenant_fairness` kulcsában vannak (sorra és alapértelmezettként; környezeti változóval is: `QUEUE_FAIRNESS_*`); a számok induló javaslatok.

Használat egy feladatban:

```php
public function middleware(): array
{
    return [new TenantFairness];
}
```

**Kötelező kiegészítés:** a `release` minden alkalommal új próbálkozásnak számít, ezért a feladat `$tries` értéke nem lehet kicsi. A méltányossági feladatok `public int $tries = 0;` (korlátlan próbálkozás), `public int $maxExceptions = <n>;` (a valódi hibák száma) és `retryUntil()` (pl. 6 óra) beállítást kapnak. A middleware-t jelenleg a `ProcessLinkWizardPage` használja (`$tries = 0`, `$maxExceptions = 3`, `retryUntil()` 6 óra); a `tests/Feature/Queue/TenantFairnessJobsTest.php` minden, a `config/queues.php` `jobs` listájában szereplő és a middleware-t használó feladatra ellenőrzi ezt a hármast. A szigorú `$tries` értéke miatt a `ArchiveInvoicePdf`, `SubmitReceiptData` és `ProcessImportRun` egyelőre **nem** használja a middleware-t; a Feeds- és AI-feladatok (11., 12. szakasz) kötelesek a fenti beállítással.

A korlát a gyorsítótár atomi műveleteire épül (Redis élesben): a párhuzamossági hely `add` (SET NX), a percenkénti számláló `increment` (INCR) egy percnyi, óra-percre igazított ablakban; az ellenőrzés és a számolás egyetlen atomi lépés, ezért több worker-folyamat sem lövi túl a korlátot, és az elutasított próbálkozás nem számít bele. A hely felszabadítása `finally`-ban történik (a percenkénti korlát miatti elhalasztásnál és kivételnél is). A hely élettartama legalább a feladat `$timeout` + 60 s, de legalább `slot_ttl` (alap 900 s): egy összeomlott folyamat helye ennyi idő után szabadul fel; ha a hely a feladat vége előtt lejárt, a middleware figyelmeztetést naplóz (`The tenant fairness slot expired…`). A `sync` sorban futó feladatot a middleware nem korlátozza és nem halasztja el (a `release` ott a feladatot elveszítené), egyszerűen lefuttatja.

Az összes hangolási változó (`QUEUE_WORKERS`, `QUEUE_WORKER_*`, `QUEUE_FAIRNESS_*`) a `compose.prod.yaml` közös környezetében szerepel, alapértékekkel; az `/etc/fountaintrade/app.env`-ben felülírhatók.

## 4. Bérlői indexek

Minden `tenant_id` oszlopos tábla rendelkezik legalább egy `tenant_id`-val **kezdődő** indexszel; ezt a `tests/Feature/Database/TenantIndexesTest.php` MariaDB-n ellenőrzi az összes modul migrációja után. Kivétel nincs; ha egy táblának indokoltan nem kell, a teszt módosítása külön döntés (Architekt). Új táblánál a lekérdezési minta szerinti összetett index (`tenant_id`, majd a szűrő- vagy rendezőoszlop) a migrációban szerepel (lásd `ft-migrations`).

## 5. A nagy táblák archiválási terve (2.x)

A 2.0 nem archivál; a terv a bevezetés előtti döntésekhez:

| Tábla | Várható méret | Terv |
|---|---|---|
| `pos_sales`, `pos_sale_lines` | a legnagyobb; napi több ezer sor bérlőnként | dátum szerinti (havi) particionálás a `created_at`-re vagy archív tábla 24 hónap után; a NAV és a könyvelési megőrzés (8 év) miatt törlés nincs, csak hideg tárolás |
| `inventory_stock_movements` | nagy; minden eladás és beérkezés | havi particionálás; a készlet-egyenleg a `inventory_*` összesítőből jön, a mozgás-előzmény archívból is olvasható |
| `core_audit_logs` | nagy, de már van megőrzési szabály (`PruneAuditLogs`) | a meglévő napi törlés marad; hosszabb megőrzés esetén külön archív |
| `core_consent_logs`, `billing_notice_logs` | közepes | a meglévő megőrzési szabály |
| `invoicing_invoices`, `invoicing_invoice_lines` | közepes, jogi megőrzés | nincs törlés; a PDF az objektumtárban van |
| `receipt_data_submissions` | közepes | beküldés utáni 18 hónap után archív |

A particionálás csak MariaDB-n működik és az elsődleges kulcsot érinti (a partíciókulcs része kell legyen); ezért a bevezetés külön, mérésre épülő szelet (a terheléses teszt 500 bérlős adatán a lekérdezés-tervek és a méret alapján), `ft-migrations` szerinti online DDL-lel.

## 6. Mi van kipróbálva és mi nincs

- Kipróbálva: a `TenantFairness` viselkedése (konkurencia-korlát, percenkénti korlát, bérlők és sorok függetlensége, slot felszabadulás kivétel után), a sor-nevek egyezése a konfigurációval, a két meglévő feladat sora, az `ft-worker` felügyelő (csoportok, jelátadás, újraindítás, hangolás, hibás specifikáció; stub `artisan`-nal), a bérlői indexek MariaDB-n.
- **Nincs kipróbálva:** a `TenantFairness` valódi Redis-en és több worker-folyamattal, az `ft-worker` valódi `queue:work` folyamatokkal és `docker stop`-pal, a worker-folyamatok számának helyes mérete 500 bérlőnél (a VPS-en mérendő), a particionálás.
