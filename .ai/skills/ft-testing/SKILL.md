---
name: ft-testing
description: "FountainTrade: tesztelés. Docker-parancsok (docker compose run --rm test, docker compose run --rm ci), tesztcsoportok (s3), PHPUnit 12 minták (nem Pest), modultesztek, szerződéses teszt, HTTP-szintű teszt, bérlő-elkülönítési teszt, és az „ami nincs kipróbálva, arról nem állítjuk, hogy működik” szabály. Használd minden teszt írásakor, futtatásakor és a jelentés megírásakor."
---

# Tesztelés

A tesztkeret **PHPUnit 12** (a starter kit alapértelmezése), nem Pest. A gazdagépen nincs PHP: minden parancs Dockerben fut. Milyen teszt kell egy PR-hez, modulhoz és kiadáshoz, és hogyan bizonyítjuk az elfogadási feltételt (Adott / Amikor / Akkor): `docs/definition-of-done.md`.

## Parancsok

| Feladat | Parancs |
|---|---|
| Teljes készlet (MariaDB + RustFS) | `docker compose run --rm test` |
| Egy teszt vagy osztály | `docker compose run --rm test php artisan test --filter=CoreModuleTest` |
| Egy modul tesztjei | `docker compose run --rm test php artisan test modules/Core/tests` |
| Tesztkészlet | `... php artisan test --testsuite=Modules` (`Unit`, `Feature`, `Modules`) |
| Csak az `s3` csoport / nélküle | `... php artisan test --group=s3` / `--exclude-group=s3` |
| Helyi CI (mint a GitHub Actions) | `docker compose run --rm ci` |
| Egy CI-lépés | `docker compose run --rm --no-deps ci lint`, `... ci static`, `... ci frontend`, `docker compose run --rm ci tests` |

- A `test` szolgáltatás a `mariadb-test` (MariaDB 12.3, tmpfs, `testing` adatbázis) és a `rustfs-test` (S3, `testing` bucket) szolgáltatáson fut; a fejlesztői adatbázist nem érinti. A `phpunit.xml` SQLite-ja csak akkor él, ha a tesztet nem ezen a szolgáltatáson futtatod; ne így igazold a változást.
- A tesztek alapértelmezett lemeze `local`; az `s3` csoport (`tests/Feature/Storage/S3DiskIntegrationTest.php`) a valódi RustFS-t használja.
- Commit előtt a `docker compose run --rm ci` fusson zölden.

## Hely és névtér

- Alkalmazás: `tests/Unit`, `tests/Feature` (`Tests\...`).
- Modul: `modules/<Modul>/tests` (`FountainTrade\<Modul>\Tests\...`, a gyökér `autoload-dev` alatt), a `Modules` tesztkészletben.
- Architektúra: `tests/Architecture/ModuleBoundaries.php` (phpat, a Larastannal fut, nem PHPUnit) és `tests/Unit/Architecture`.

## PHPUnit 12 minta

```php
<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ProductListTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('catalog.products.index'))->assertRedirect(route('login'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSkus(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 65)];
    }

    #[DataProvider('invalidSkus')]
    public function test_invalid_sku_is_rejected(string $sku): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('catalog.products.store'), ['name' => 'Teszt', 'sku' => $sku])
            ->assertSessionHasErrors('sku');
    }
}
```

- `final class`, `declare(strict_types=1)`, metódusnév `test_<mit_ellenoriz>` snake_case-ben, magyarázó megjegyzés nélkül.
- Attribútumok (`#[DataProvider]`, `#[Group('s3')]`, `#[Test]`), nem docblock-annotáció (a PHPUnit 12 ezeket már nem olvassa).
- Adatbázishoz `RefreshDatabase`, modellhez factory. Külső hívás: `Http::fake()` és `Http::preventStrayRequests()`; sor, esemény, levél, fájl: `Queue::fake()`, `Event::fake()`, `Mail::fake()`, `Storage::fake()`.
- Üzleti folyamatra (eladás, visszárú, beszerzés, leltár, számlázás) HTTP-szintű teszt kell, nem csak modell-szintű (a terv 23. pontja).

## Szerződéses teszt

Minden `Contracts` interfészhez a szolgáltató modulban teszt, amely a konténerből kéri le az implementációt, és a szerződésben vállalt viselkedést ellenőrzi (nem a belső részleteket). A minta a `modules/Core/tests/CoreModuleTest.php` (a modul-leíró szerződése). Interfészre:

```php
public function test_the_container_resolves_the_contract(): void
{
    $this->assertInstanceOf(ProductLookup::class, $this->app->make(ProductLookup::class));
}

public function test_unknown_sku_returns_null(): void
{
    $this->assertNull($this->app->make(ProductLookup::class)->findBySku('missing'));
}
```

Ha a szerződés változik, a teszt ugyanabban a PR-ben változik (az Architekt ágán, `ft-module-boundaries`).

## Bérlő-elkülönítési teszt (később)

A Core bérlőkezelése után minden bérlői adatot kezelő modulban kötelező (A nem látja és nem módosítja B adatát, HTTP-n és sorfeladaton át sem). Minta: `ft-tenancy`.

## Ami nincs kipróbálva, arról nem állítjuk, hogy működik

- A jelentésben és az átadási naplóban **csak a ténylegesen lefuttatott** parancs szerepeljen, a valós eredménnyel (pl. „`docker compose run --rm test`: 77 teszt, 235 assertion, zöld”).
- Ami nem futott (nincs GitHub-futás, nincs böngészős próba, nincs éles végpont), az külön, „Nincs kipróbálva” alatt.
- Piros vagy kihagyott tesztet ne írj le zöldnek; tesztet ne kapcsolj ki, ne jelölj `markTestSkipped`-del a hiba eltüntetésére.
