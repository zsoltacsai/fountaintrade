---
name: ft-migrations
description: "FountainTrade: adatbázis-migrációk. Modulonkénti migráció a modules/<Modul>/database/migrations mappában, táblaelőtag, csak bővítő (expand–contract) migráció egy kiadáson belül, MariaDB az irányadó, utf8mb4 és egységes kolláció. Használd minden migráció, tábla, oszlop vagy index létrehozásakor és módosításakor."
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

## Csak bővítő migráció egy kiadáson belül (expand–contract)

A production-first miatt (a terv 26. pontja) minden kiadás image-csere, és a visszalépésnek működnie kell: az előző image-nek az új sémán is futnia kell.

Egy kiadáson belül **szabad** (expand): új tábla, új **nullable** vagy alapértékes oszlop, új index, új tábla-kapcsolat új oszlopon.

Egy kiadáson belül **tilos**: oszlop vagy tábla törlése, átnevezése, típusának szűkítése, `NOT NULL` alapérték nélkül meglévő táblán, olyan adatmódosítás, amelyet a régi kód nem tud kezelni.

Átnevezés vagy szerkezetváltás több kiadásban:

1. kiadás: új oszlop (nullable), a kód mindkettőt írja, adatmásolás (nagy táblán sorfeladatban, darabokban);
2. kiadás: a kód csak az újat olvassa és írja;
3. kiadás (contract): a régi oszlop törlése.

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
