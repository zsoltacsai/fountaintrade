---
name: ft-migrations
description: "FountainTrade: adatbázis-migrációk. Modulonkénti migráció a modules/<Modul>/database/migrations mappában, táblaelőtag, háromkiadásos expand–contract (contract mappa, #[UnusedSince], ft:make:contract-migration), átnevezés, törlés, típusváltás, nagy tábla online DDL-lel (OnlineSchema) és Backfill sorfeladattal, MariaDB az irányadó, utf8mb4. Használd minden migráció, tábla, oszlop vagy index létrehozásakor, módosításakor és törlésekor."
---

# Migrációk

A szabályok forrása a terv 3., 23. és 26. pontja (`docs/fountaintrade-plan.md`).

## Hely és név

- Migráció **csak a saját modulban**: `modules/<Modul>/database/migrations/`, a modul providere tölti be (`$this->loadMigrationsFrom(...)`, lásd `ft-module-scaffold`). Az `database/migrations` mappa a starter kit tábláit tartja (`users`, `sessions`, `cache`, `jobs`, `passkeys`); új migráció oda nem kerül.
- Fájlnév időbélyeggel: `2026_11_28_120000_create_catalog_products_table.php`. Két ág nem kezd migrációt ugyanabban a modulban egyszerre.
- **Táblaelőtag** a modul neve alapján: `catalog_products`, `pos_sales`, `invoicing_invoices`. Más modul táblájára nem hivatkozol (`ft-module-boundaries`).
- Létrehozás: `docker compose run --rm --no-deps app php artisan make:migration create_catalog_products_table --path=modules/Catalog/database/migrations`.

## Minta

```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('sku', 64);
            $table->string('name');
            $table->unsignedBigInteger('price_minor');
            $table->char('currency', 3);
            $table->timestamps();

            $table->unique(['tenant_id', 'sku']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_products');
    }
};
```

- Bérlői táblában `tenant_id` és bérlőn belüli egyediség (`ft-tenancy`; a `tenants` tábla még nem létezik).
- Pénzösszeg egész számként, a legkisebb egységben, mellette ISO 4217 devizakód (a terv 20. pontja, a részletes `ft-money` skill később készül).

## Expand és contract: három kiadás (a terv 10. pontja)

A production-first miatt (a terv 26. pontja) minden kiadás image-csere, és a visszalépésnek működnie kell: az előző image-nek az új sémán is futnia kell. Részletek és a telepítő lépései: `docs/deploy.md` 7. pont.

Egy kiadáson belül **szabad** (expand, a rendes mappában): új tábla, új **nullable** vagy alapértékes oszlop, új index, nem egyedi index dobása, `->change()` csak ugyanarra a típusra: `NOT NULL` → `NULL` lazítás vagy hosszabb `varchar`, új tábla-kapcsolat új oszlopon.

**Tilos** a rendes mappában (a `ft:migrate` 3-mal megtagadja, a `MigrationPlacementTest` pirosra fut; az osztályozó a meglévő sémával veti össze, `docs/deploy.md` 7. pont):
- tábla vagy oszlop eldobása, `RENAME` (oszlop és tábla is, közvetlen átnevezés soha), `CHANGE`, `TRUNCATE`;
- `->change()`-dzsel típusváltás, pontosság- vagy hosszszűkítés, `NULL` → `NOT NULL`, alapérték hozzáadása vagy elvétele, eltérő kolláció;
- egyedi index (`dropUnique`), elsődleges kulcs, idegen kulcs, `CHECK`, `CONSTRAINT` dobása (ez a contract dolga);
- adatmásolás a migrációban; `#[UnusedSince]` jelölés.

| Kiadás | Kód | Migráció |
|---|---|---|
| N (expand) | mindkét helyre ír, az újat olvassa (átmenetben `coalesce(új, régi)`) | új nullable oszlop; a régi `NOT NULL` oszlop nullable; az átmásoló sorfeladat a kódban |
| N+1 | a régi elembe sem ír | – |
| N+2 (contract) | – | a `contract` mappában, `#[UnusedSince('N')]` |

- `UnusedSince` = N: az első kiadás, amely a régi elemet már **nem olvassa** (egyszerű törlésnél: sehol nem használja). A contract legkorábban két kiadással később fut (a `release-manifest.json` listájában számolva, nem a verziószámból), és csak ha a visszalépési cél már N-nél későbbi. Utána a visszalépési határ N+1.
- **Egy contract-migráció = egy elem, egy utasítás, idempotensen** (a contract fázis és a `MigrationPlacementTest` ellenőrzi): oszlopot, indexet, idegen kulcsot `OnlineSchema::table()`-lel dobj (`IF EXISTS`-szel adja ki), táblát `Schema::dropIfExists()`-szel. Két oszlop: két contract-migráció. A MariaDB DDL-je automatikusan commitol, a több utasításos migráció félúton elakadna.
- A kiadásnak szerepelnie kell a `release-manifest.json`-ban (`php artisan ft:release:manifest X.Y.Z` a kiadási commitban, a CI tagnél ellenőrzi); hiányos manifestnél a contract fázis semmit nem futtat (4), a telepítő `manifest_incomplete` állapotot ír.
- A contract-migráció abban a kiadásban kerül a kódba, amelyben futnia kell (N+2): a CI `compat` jobja az előző kiadás tesztjeit a contract utáni sémán is lefuttatja, a korábban betett contract ezt pirosra viszi.
- A tesztek a végső (contract utáni) sémán futnak. Fejlesztői adatbázison: `docker compose exec app php artisan ft:migrate --contract --all`; a `php artisan migrate` a contract mappát nem futtatja, a `migrate --path=…/contract`-ot a kapu megállítja.

### Létrehozás

```
docker compose exec -T app php artisan ft:make:contract-migration drop_title_from_catalog_products --unused-since=2.3.0 --table=catalog_products --column=title --module=Catalog --no-interaction
```

### Átnevezés (`catalog_products.title` → `name`)

N (expand), `modules/Catalog/database/migrations/2026_12_01_100000_add_name_to_catalog_products.php`:

```php
return new class extends Migration
{
    public function up(): void
    {
        OnlineSchema::table('catalog_products', fn (Blueprint $table) => $table->string('name')->nullable(), OnlineAlgorithm::Instant);
        OnlineSchema::table('catalog_products', fn (Blueprint $table) => $table->string('title')->nullable()->change(), OnlineAlgorithm::Inplace);
    }

    public function down(): void
    {
        OnlineSchema::table('catalog_products', fn (Blueprint $table) => $table->dropColumn('name'), OnlineAlgorithm::Instant);
    }
};
```

N kódja: `'title' => $label, 'name' => $label` írás, `coalesce(name, title)` olvasás, és az átmásolás:

```php
final class CopyProductTitleToName extends Backfill
{
    protected function table(): string
    {
        return 'catalog_products';
    }

    protected function pending(Builder $query): void
    {
        $query->whereNull('name');
    }

    protected function copy(Builder $batch): int
    {
        return $batch->update(['name' => DB::raw('title')]);
    }
}

CopyProductTitleToName::dispatchForTenants();
```

N+1 kódja csak a `name`-et írja és olvassa (a `title` nullable, ezért az insert nem bukik). N+2, `modules/Catalog/database/migrations/contract/…_drop_title_from_catalog_products.php`:

```php
return new #[UnusedSince('2.3.0')] class extends Migration
{
    public function up(): void
    {
        OnlineSchema::table('catalog_products', fn (Blueprint $table) => $table->dropColumn('title'), OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('catalog_products', fn (Blueprint $table) => $table->string('title')->nullable(), OnlineAlgorithm::Instant);
    }
};
```

### Oszlop és tábla törlése

- N: a kód sehol nem használja (a modellből, a `$fillable`-ből, a validációból, a riportból is kikerül); ha `NOT NULL` alapérték nélkül, az N expand-migrációja nullable-lé teszi. N+1: semmi. N+2: contract `dropColumn` vagy `Schema::dropIfExists`, `#[UnusedSince('N')]`.
- Tábla: idegen kulcsot előbb a hivatkozó oldalon kell megszüntetni (N-ben a kód; N+2-ben két contract-migráció: előbb az idegen kulcs, utána a tábla).

### Típusváltás (pl. `int` → `bigint`, `string` → `decimal`)

MariaDB-n online nem megy (`int` → `bigint`: 1846 `INSTANT`-tal és `INPLACE`-szel is). Ezért átnevezésként: N-ben új oszlop az új típussal, kettős írás, átmásolás; N+1 csak az újat használja; N+2 contract a régit dobja. Ha a régi nevet kell megtartani, az egy újabb átnevezési kör.

### Egyedi index meglévő adatra, amit az előző kiadás még duplikálhat

Az egyedi index az előző kiadás kódját is köti: ha az még duplikátumot ír (és a kompatibilitási próba tesztje ezt elvárja), az új sémán elbukna. Ezért a meglévő oszlopra nem teszel egyedi indexet; helyette (minta: `customers_customers.tax_number_claim`):

- N (expand): új nullable „claim” oszlop és rajta egyedi index (`OnlineAlgorithm::Instant`, majd `Inplace`); az előző kód a claimet nem írja (`NULL`), az index a `NULL`-okat nem veszi figyelembe, a meglévő duplikátum nem akadály.
- Az új kód minden íráskor tölti a claimet, előbb ellenőriz (barátságos hiba), az index a verseny végső őre; ütközésnél 4xx, nem 500. A törlés, az anonimizálás és az érték törlése `NULL`-ra állítja a claimet. Az előző kiadás által hagyott elavult claimet (érték és claim eltér) a következő író felszabadítja.
- A meglévő sorok claimelése `Backfill` sorfeladattal (a legrégebbi sor kapja, a többi claim nélkül marad), a maradék duplikátumot jelentő parancs és naplósor jelzi; törlés vagy összevonás automatikusan nincs.
- A versenyt tranzakción kívüli, külön kapcsolatokkal, bekapcsolt `innodb_snapshot_isolation` mellett kell tesztelni; a zárolt olvasás a már pillanatképpel rendelkező tranzakcióban 1020-as hibát adhat, ezért az ütközés utáni vizsgálat nem zároló olvasás.

### Nagy tábla (eladás, tétel, készletmozgás)

- Minden DDL az `App\Database\OnlineSchema`-n át, `OnlineAlgorithm::Instant` vagy `OnlineAlgorithm::Inplace` (`LOCK=NONE`): ha a szerver zárolna, `OnlineDdlUnavailable` kivétel jön, a tábla változatlan.
- Elsősorban `OnlineSchema::table()` a Blueprinttel. A nyers `OnlineSchema::alter('tábla', '…')` csak **literál** specifikációt fogad (`literal-string`, a Larastan ellenőrzi): soha ne fűzz bele változót vagy felhasználói bemenetet. Futáskor is elutasítja a `;`-t, a megjegyzést, a visszapert, a saját `algorithm`/`lock` záradékot és a páratlan backticket. Ilyenkor a változást a fenti mintára kell bontani, vagy karbantartási ablakot kérni (a kiadás előre jelzi).
- MariaDB 12.3-on: `INSTANT` megy új nullable/alapértékes oszlopra, oszlop eldobására és átnevezésére, `varchar` bővítésére; `INPLACE, LOCK=NONE` kell új indexhez és `NOT NULL` → `NULL`-hoz; fulltext indexhez zár kell.
- Adatmásolás csak `Backfill` sorfeladattal: kötegelt, bérlőnkénti, folytatható; a migrációban soha.

A `down()` a saját `up()`-ját fordítja vissza; meglévő adatot nem töröl.

## MariaDB az irányadó

- Élesben és tesztben **MariaDB 12.3** fut; a migrációt a `docker compose run --rm test` MariaDB-n próbálja ki. SQLite csak gyors egységteszthez való, a migráció helyességét nem igazolja.
- Adatbázis-specifikus SQL-t (`DB::statement`) kerülj; ha mégis kell, MariaDB-n tesztelve, és a PR-ben jelezve.
- **Karakterkészlet és kolláció:** `utf8mb4` és `utf8mb4_unicode_ci`, a `config/database.php` kapcsolatbeállításából. Táblára vagy oszlopra ne állíts eltérő `charset`/`collation` értéket (az 1.x-ben a SQLite/MySQL kolláció-eltérés hibát okozott, a terv 23. pontja).
- Tervezett (a terv 23. pontja): a migrációs lánc és a friss telepítés sémájának automatikus összehasonlítása.

## Futtatás

- Fejlesztői adatbázison: `docker compose exec app php artisan migrate`, állapot: `docker compose exec app php artisan migrate:status`.
- Teszt: `docker compose run --rm test` (a `RefreshDatabase` a teljes migrációs láncot lefuttatja a `mariadb-test` szolgáltatáson).
- A migráció a modul `CHANGELOG.md`-jébe és az átadási naplóba is bekerül (`ft-handoff`).
