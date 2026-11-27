---
name: ft-tenancy
description: "FountainTrade: több-bérlős adatkezelés (közös adatbázis, tenant_id, BelongsToTenant trait, globális scope, sorfeladat, fájl és cache bérlő-kontextusa, kötelező bérlő-elkülönítési teszt). Használd minden olyan modell, migráció, lekérdezés, sorfeladat, fájlművelet vagy teszt írásakor, amely bérlői adatot érint."
---

# Bérlők (tenancy)

> **Állapot: a bérlőkezelés még NINCS megvalósítva.** A `tenants` tábla, a `BelongsToTenant` trait, a globális scope és a bérlő-kontextus a Core modul 1. szakaszában (1.1 és 1.4 feladat) készül. Ez a skill a terv 4. pontja szerinti **tervezett szabályt** írja le; az alábbi osztálynevek tervezettek, a kódban még nem léteznek. Amíg a Core el nem készül, bérlői adatot tároló modult ne indíts; ha a feladat mégis ezt kéri, jelezd szerződés-igényként (`ft-module-boundaries`).

## Modell (a terv 4. pontja)

- **Közös adatbázis**, minden bérlői táblában `tenant_id` oszlop. Nincs bérlőnkénti adatbázis vagy séma.
- Minden bérlői modell a `BelongsToTenant` traitet használja: globális scope (csak az aktuális bérlő sorai) és a `tenant_id` automatikus kitöltése létrehozáskor.
- **Kézi szűrés tilos** (`->where('tenant_id', ...)` a lekérdezésekben): a szűrés egy helyen, a scope-ban történik.
- A bérlőt a **belépés** határozza meg; a kiválasztott bérlő a munkamenetben van, és kérésenként a jogosultság újraellenőrzött. A `tenant_id`-t **soha nem a kliens adja meg** (nem jöhet kérésből, útvonal-paraméterből vagy rejtett mezőből).
- Több bérlős felhasználó (pl. könyvelő) belépés után választ bérlőt, és a felületen válthat (1.4).

## Tervezett kódminta

```php
final class Product extends Model
{
    use BelongsToTenant;

    protected $table = 'catalog_products';

    protected $fillable = ['name', 'sku'];
}
```

- A `tenant_id` nem kerül a `$fillable` listába; a trait tölti ki.
- A scope kikapcsolása (`withoutGlobalScope`) csak a platform-rendszergazdai kódban (külön guard) megengedett, és ott is teszt kell hozzá.
- Útvonal-modellkötésnél a scope miatt a másik bérlő rekordja 404-et ad, nem 403-at.

## Migráció

```php
$table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
$table->index(['tenant_id', 'created_at']);
```

Az egyediség bérlőn belül értendő: `$table->unique(['tenant_id', 'sku']);`. Részletek: `ft-migrations`.

## Sorfeladat, ütemezett feladat, esemény

- A sorfeladat a **bérlő azonosítóját** viszi magával (a felhasználó vagy a kérés nem érhető el a workerben), és a `handle()` előtt visszaállítja a bérlő-kontextust (tervezetten job-middleware-rel).
- Ütemezett feladat bérlőnként fut, minden bérlőre külön kontextussal; bérlő nélküli lekérdezés bérlői táblán nem futhat.
- A bérlői eseményekben (`Events`) legyen `tenantId` mező.

## Fájl és cache

- Fájlút: `tenants/{tenant_id}/...` az `s3` lemezen (helyben és tesztben RustFS). Felhasználói bemenet nem kerülhet a fájlútba szűrés nélkül.
- Cache-kulcs és rate-limit kulcs: bérlő-előtaggal (`tenant:{id}:...`).
- Bérlőnkénti titok (Számlázz.hu-, Billingo-, NAV-, WooCommerce-, AI-kulcs): `encrypted` cast, soha nem kerül naplóba vagy API-válaszba (`ft-security`).

## Kötelező elkülönítési teszt (minden modulban)

Minden bérlői adatot kezelő modulban kötelező teszt: **A bérlő nem látja és nem módosítja B adatát**, HTTP-n (lista, részlet, módosítás, törlés) és sorfeladaton keresztül sem. Tervezett minta (PHPUnit 12, a Core tesztsegédei még nem léteznek):

```php
final class ProductTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tenant_cannot_see_or_change_another_tenants_product(): void
    {
        [$tenantA, $userA] = $this->tenantWithUser();
        [$tenantB] = $this->tenantWithUser();
        $foreign = Product::factory()->for($tenantB)->create();

        $this->actingAsTenant($userA, $tenantA)
            ->get(route('catalog.products.index'))
            ->assertOk()
            ->assertDontSee($foreign->name);

        $this->actingAsTenant($userA, $tenantA)
            ->patch(route('catalog.products.update', $foreign), ['name' => 'x'])
            ->assertNotFound();

        $this->assertSame($foreign->name, $foreign->fresh()?->name);
    }
}
```

A sorfeladatos változat: a feladatot A bérlő kontextusában indítsd, és ellenőrizd, hogy B sorai változatlanok. Futtatás: `docker compose run --rm test` (`ft-testing`).
