---
name: ft-tenancy
description: "FountainTrade: több-bérlős adatkezelés (közös adatbázis, tenant_id, BelongsToTenant trait, globális scope, sorfeladat, fájl és cache bérlő-kontextusa, kötelező bérlő-elkülönítési teszt). Használd minden olyan modell, migráció, lekérdezés, sorfeladat, fájlművelet vagy teszt írásakor, amely bérlői adatot érint."
---

# Bérlők (tenancy)

> **Állapot:** az alap bérlőkezelés (1.1) és a bérlőnkénti szerepkörök (1.3, `ft-permissions`) elkészültek; az 1.1 a Core modulban (`tenants` tábla, `Tenant` modell, `CurrentTenantContext`, `BelongsToTenant`, `TenantScope`, `MissingTenantContext`, sorfeladat- és ütemező-terjesztés). A belépés utáni munkamenet-alapú bérlőválasztás és több bérlős felhasználó (1.4) még hátravan.

## Modell (a terv 4. pontja)

- **Közös adatbázis**, minden bérlői táblában `tenant_id` oszlop. Nincs bérlőnkénti adatbázis vagy séma.
- Minden bérlői modell a `FountainTrade\Core\Contracts\Tenancy\BelongsToTenant` traitet használja: `TenantScope` globális scope (csak az aktuális bérlő sorai; aktív kontextus nélkül `MissingTenantContext` kivételt dob) és a `tenant_id` automatikus kitöltése létrehozáskor.
- **Kézi szűrés tilos** (`->where('tenant_id', ...)` a lekérdezésekben): a szűrés egy helyen, a `TenantScope`-ban történik. Egyetlen kivétel a `core_roles` (globális rendszer-szerepkörök és bérlői egyedi szerepkörök egy táblában): a `Role::visibleInCurrentTenant()` scope szűr, kontextus nélkül `MissingTenantContext`-et dob (`ft-permissions`).
- A bérlőt a **belépés** határozza meg; a kiválasztott bérlő a munkamenetben van, és kérésenként a jogosultság újraellenőrzött (1.4). A `tenant_id`-t **soha nem a kliens adja meg** (nem jöhet kérésből, útvonal-paraméterből vagy rejtett mezőből).

## Kódminta

```php
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;

final class Product extends Model
{
    use BelongsToTenant;

    protected $table = 'catalog_products';

    protected $fillable = ['name', 'sku'];
}
```

- A `tenant_id` nem kerül a `$fillable` listába; a trait tölti ki a `TenantContext::currentTenantId()` alapján.
- Platform/rendszergazdai lekérdezéshez: `Product::withoutTenantScope()` (csak tesztelt admin/platform kódban).
- Meghatározott bérlő kontextusában futtatáshoz: `Product::forTenant($tenantId, fn () => ...)` vagy `app(ManagesTenantContext::class)->runAs($tenantId, fn () => ...)`. (Nyílfüggvényből ne adj vissza `PendingDispatch`-et `runAs` alól, mert a `__destruct()` a `finally` után fut.)
- Útvonal-modellkötésnél a scope miatt a másik bérlő rekordja 404-et ad, nem 403-at.

## Migráció

```php
$table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
$table->index(['tenant_id', 'created_at']);
```

Az egyediség bérlőn belül értendő: `$table->unique(['tenant_id', 'sku']);`. Részletek: `ft-migrations`.

## Sorfeladat, ütemezett feladat, esemény

- A `CoreServiceProvider` által regisztrált `TenantQueuePropagator` és `TenantQueuePayloadHook` a `Queue::createPayloadUsing()` és a `JobProcessing` / `JobAttempted` események segítségével továbbítja és determinisztikusan kezeli a `tenant_id` kulcsot (`null`-lal felülírva, ha nincs aktív bérlő), beállítja a futás idejére, majd LIFO-sorrendben visszaállítja az előző kontextust.
- Ha a feladat bérlő-kontextuson kívülről indul egy adott bérlőre, valósítsa meg a `FountainTrade\Core\Contracts\Tenancy\TenantAware` interfészt (`tenantId(): int|string|null`).
- Ütemezett feladat bérlőnként fut: `app(ManagesTenantContext::class)->forEachTenant(function (string $tenantId): void { ... })` vagy egyedi in-process (`Schedule::call()` / `Schedule::job()`) feladatra `->forTenant($tenantId)` makró (`ScheduledEvent`); alprocesszes `Schedule::command()` eseményre a `forTenant()` `LogicException`-t dob. Bérlő nélküli lekérdezés és rekordlétrehozás (kézi `tenant_id`-val is) bérlői táblán nem futhat (`MissingTenantContext`; seeder/admin mentéshez `forTenant()` kell).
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
