---
name: ft-module-boundaries
description: "FountainTrade: modulhatárok. Mit hívhat egy modul a másikból (csak Contracts és Events), mit nem, hogyan ellenőrzik a phpat-szabályok (tests/Architecture/ModuleBoundaries.php), és hogyan kell szerződés-igényt jelezni. Használd, ha egy modulból másik modul kódját, az App réteget vagy közös eseményt érintenéd."
---

# Modulhatárok

Alapelv (a terv 3. és 20. pontja): **egy ügynök = egy modul = egy ág**. A modulok csak a nyilvános felületükön keresztül érintkeznek, így párhuzamosan fejleszthetők.

## Szabad

- A saját modul bármely osztálya (`FountainTrade\<Modul>\...`).
- Másik modulból **csak** a `FountainTrade\<Másik>\Contracts\...` (interfészek, DTO-k, enumok) és a `FountainTrade\<Másik>\Events\...` névtér.
- Laravel és a Composer-függőségek.
- Kommunikáció eseményekkel: a kiadó modul az `Events` alatt definiálja az eseményt, a figyelő modul a saját providerében iratkozik fel (`Event::listen(StockChanged::class, ...)`).
- Szolgáltatás kérése szerződésen át: a hívó a `Contracts` interfészt kéri a konténerből, az implementációt a szolgáltató modul köti be a saját providerében.

```php
public function __construct(private readonly \FountainTrade\Core\Contracts\Money\CurrencyConverter $converter) {}
```

(A példa interfésze még nem létezik; a Core szerződései az 1. szakaszban készülnek.)

## Tilos

- Másik modul `Models`, `Services`, `Http`, `Policies` stb. osztályainak használata, példányosítása, öröklése.
- Másik modul táblájának olvasása vagy írása (`DB::table('catalog_products')` az Inventory modulból), join más modul táblájára, idegen kulcs más modul táblájára a modul saját döntése nélkül.
- Modulból hivatkozás az `App\Http` alá (vezérlők, middleware-osztályok, kérések). Middleware-t aliasnévvel (`'auth'`, `'verified'`) adj meg.
- Az `App` és a `Database` réteg modulból csak `Contracts`-ot és `Events`-et használhat.
- Fájl módosítása a saját modul mappáján kívül (más modul, `app/`, `config/`, gyökér-fájlok), kivéve, ha a feladat kifejezetten ezt kéri (pl. új modul felvétele, `ft-module-scaffold`).

## Ellenőrzés

A szabályokat a phpat ellenőrzi a Larastannal együtt (`tests/Architecture/ModuleBoundaries.php`, `phpstan.neon` `phpat.test` szolgáltatás):

| Szabály | Tartalom |
|---|---|
| `modules_use_only_their_own_code_and_public_surfaces_of_other_modules` | modulonként (a `modules/*` mappákból felderítve): más modulból csak `Contracts`/`Events` |
| `application_uses_only_public_surfaces_of_modules` | `App` és `Database` modulból csak `Contracts`/`Events` |
| `modules_do_not_use_the_application_http_layer` | modul nem függ az `App\Http`-tól |

Futtatás: `docker compose run --rm --no-deps ci static` (vagy `docker compose run --rm --no-deps app vendor/bin/phpstan analyse --memory-limit=1G`). Hibánál a kimenet a szabály nevét mutatja (`show_rule_names`).

A `tests/Unit/Architecture/ModulePackageConventionTest.php` azt ellenőrzi, hogy minden modul a `FountainTrade\<mappanév>\` névteret tölti a `src/`-ből; erre épülnek a fenti szabályok.

**Ezek a szabályok az Architekt hatáskörébe tartoznak.** Más ügynök nem lazíthat rajtuk: nem módosítja a `ModuleBoundaries.php`-t, nem tesz bele kivételt, nem vesz fel `ignoreErrors` bejegyzést a `phpstan.neon`-ba, és nem kerüli meg a szabályt reflexióval vagy szöveges osztálynévvel.

## Szerződés-igény

Ha a feladathoz másik modul (vagy a Core) új vagy módosított `Contracts` felülete, új közös esemény, a `ModuleManager` vagy a modul-leíró változása kell:

1. Ne írd meg magad, és ne nyúlj a másik modul mappájához.
2. Írd be a **saját** modulod `AGENTS.md`-jébe (ez a szakasz a rövid, kötelező részben marad), a „Szerződés-igények” alá; ha a másik modul `AGENTS.md`-jében is van „Szerződés-igények” szakasz, oda is vegyél fel egy hivatkozást (ez az egyetlen megengedett módosítás más modul mappájában, és csak ha a feladat engedi):

```markdown
- 2026-11-28, Inventory → Catalog: `FountainTrade\Catalog\Contracts\ProductLookup::findBySku(string $sku): ?ProductData`; ok: a készletmozgás SKU alapján keres terméket. Esemény: `ProductUpdated` (`productId`, `tenantId`, `changedFields`). Állapot: nyitott.
```

3. A saját kódban addig a hiányzó részt ne helyettesítsd belső osztály használatával; ha a munka így elakad, ezt írd a jelentésbe és az átadási naplóba.
4. A `Contracts` változtatása az Architekt külön ágán, szerződéses teszttel készül (`ft-testing`).
