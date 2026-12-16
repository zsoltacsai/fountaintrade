---
name: ft-feature-flags
description: "FountainTrade: feature flagek (0.14, Core). A flag a kiadás és az élesítés kapcsolója, alapból kikapcsolva; a definíció a module.json features kulcsában, az érték a core_feature_flags táblában (platform, bérlő, felhasználó). Útvonal (feature: middleware, kikapcsolva 404), menü és Inertia shared props, sorfeladat (RequiresFeature), ütemező (whenFeatureActive), ft:flag:* parancsok, audit esemény, cache, tesztsegéd, a flag és a bérlői beállítás különbsége, a flag-adósság takarítása. Használd minden új vagy félkész funkciónál, flag felvételénél, bekapcsolásánál és törlésénél."
---

# Feature flagek

A forrás a terv 3. és 26. pontja és a DoD F7 pontja (`docs/definition-of-done.md`). A kód: `modules/Core/src/Features`, a nyilvános felület: `FountainTrade\Core\Contracts\Features` és `FountainTrade\Core\Events\FeatureFlagChanged`.

## Mi a flag, és mi nem

| | Feature flag | Bérlői beállítás |
|---|---|---|
| Kérdés | **Kiszállítottuk és élesítettük-e** a funkciót ennek a bérlőnek vagy felhasználónak? | **Kéri-e** a bérlő a funkciót? |
| Ki kapcsolja | a tulajdonos (Zsolt), `ft:flag:*` parancs; később az Admin modul felülete | a bérlő (Tulajdonos, Vezető) a Beállítások oldalon |
| Hol a definíció | a modul `module.json` `features` kulcsa | a modul `settings.schema.json` fájlja (a `module.json` `settings` kulcsa) |
| Hol az érték | `core_feature_flags` (platform, bérlő, felhasználó) | a beállítás-tár (később, a Core settings) |
| Látja a bérlő | **nem**; a kliens csak a rá bekapcsolt flagek nevét kapja | igen, ez a felülete |
| Élettartam | ideiglenes: a teljes bevezetés után törlendő | tartós, a termék része |
| Alapérték | mindig `false`, nem állítható | a sémában (a csilingelésnél `false`) |

Ha a kérdés „szeretné-e a bolt?”, az beállítás. Ha a kérdés „kész-e, és kinek adjuk oda?”, az flag. Egy funkciónak lehet mindkettő: a flag dönti el, hogy a beállítás egyáltalán megjelenik-e.

### Minta: kasszacsilingelés (a terv 19. pontja)

A POS még nincs meg; a minta a `tests/Fixtures/Modules/Pos` alatt van, a teszt: `tests/Feature/FeatureFlags/FeatureGatedRoutesTest`.

```json
{
    "name": "pos",
    "version": "2.0.0",
    "settings": "settings.schema.json",
    "navigation": "navigation.json",
    "features": {
        "pos.sale-sound": {
            "description": "Sale sound on the till after a successful sale.",
            "since": "2.0.0"
        }
    }
}
```

- `pos.sale-sound` (flag): amíg ki van kapcsolva, a Beállítások → Kassza alatt a kapcsoló nem jelenik meg, az útvonala 404, a menüpontja nincs a menüben, a hang nem szól. A tulajdonos bérlőnként vagy a platformra kapcsolja be: `ft:flag:enable pos.sale-sound --tenant=12 --reason="pilot"`.
- `pos.sale_sound.enabled` (bérlői beállítás, `settings.schema.json`, alapból `false`): ha a flag be van kapcsolva, a bérlő maga dönti el, kér-e hangot. A sémában a `"feature": "pos.sale-sound"` jelzi, hogy a beállítás a flag mögött van.
- A hang csak akkor szól, ha **mindkettő** igaz: `flag && beállítás`. A flag kikapcsolása a beállítás értékét nem törli.

## Új flag felvétele

1. A modul `module.json`-jába, a `features` kulcs alá (a modul saját flagje, más modulé nem):

   ```json
   "features": {
       "catalog.bulk-edit": { "description": "Bulk editing of product prices.", "since": "2.1.0" }
   }
   ```

   - Név: `<modulnév>.<kebab-case>` (pontokkal tagolható: `pos.offline.sync-v2`), a modul nevével kezdődik; különben az alkalmazás nem indul (`InvalidModuleManifest`).
   - Kötelező a `description` (angolul, belső, a bérlő nem látja); a `since` a modul verziója, amelyben a flag megjelent.
   - **Alapértéket nem lehet megadni** (a `default` kulcs hibát dob): minden új flag ki van kapcsolva minden hatókörön. Egyetlen kivétel a Tulajdonos döntése alapján a Core `features.platform_defaults` listája (`modules/Core/config/features.php`): az itt szereplő flag, ha egyik hatókörön sincs tárolt értéke, be van; bármelyik tárolt érték (a kikapcsolás is) felülírja. A tesztek `Tests\TestCase`-e ezt a listát kiüríti, a `PlatformDefaultFeatureTest` és a Cash kapu-teszt állítja vissza. Új bejegyzést csak Tulajdonosi döntéssel veszünk fel.
   - Rejtett funkciónál `"hidden": true` (logikai; más érték hibát dob): a flag neve nem kerül az Inertia `features` propba (`ModuleManager::hiddenFeatures()`), így a kliens nem látja, hogy létezik. A belépési pontok jogosulatlan hívónak ilyenkor is 404-et adjanak, és a szöveg- és forrásfájlokban se legyen utalás a funkcióra (minta: `invoicing.private-api`).
2. A funkció minden belépési pontja a flag mögé kerül (lent).
3. Teszt mindkét állapotra: kikapcsolva 404 (vagy nem fut), bekapcsolva működik. A `FeatureGatedRoutesTest` minden `feature:` middleware-es útvonalat automatikusan végigjár.
4. A modul `docs/modules/<Modul>/details.md` fájljában a „Feature flagek” sor (név, cél, bekapcsolás feltétele), a `CHANGELOG.md`-ben a bevezetés; a kiadási jegyzet felsorolja a bekapcsolható flageket (DoD R4).

## A flag mögé tett belépési pontok

| Hely | Használat | Kikapcsolva |
|---|---|---|
| Útvonal, API | `Route::middleware(['web', 'auth', 'feature:pos.sale-sound'])` (több flag: `feature:a,b`, mindnek be kell lennie) | **404** (nem 403, hogy a funkció létezése ne szivárogjon ki). A middleware a hitelesítés előtt fut, így vendégnek sem a belépő oldalra irányít. |
| Menü | a `navigation.json` vagy a Vue `NavItem` `feature` mezője; a `NavMain` a `useFeatures().visibleItems()`-szel szűr | a menüpont nem jelenik meg |
| Inertia | a `features` shared prop a bekapcsolt flagek neveit adja (`useFeatures().isActive('pos.sale-sound')`) | a név nincs a listában |
| Sorfeladat | `public function middleware(): array { return [new RequiresFeature('pos.sale-sound', $this->context)]; }` | a feladat törlődik a sorból, nem fut, `feature_flag.job_skipped` napló |
| Ütemező | `Schedule::job(new X)->whenFeatureActive('catalog.price-sync')` | nem indul; csak a **platform** értéke számít; bérlőnkénti munkánál a feladat a bérlőkön belül maga ellenőriz |
| Kód | `app(FeatureFlags::class)->active('pos.sale-sound')` (aktuális felhasználó és bérlő) vagy `->active($flag, new FeatureContext($tenantId, $userId))` | `false` |

A felület elrejtése nem védelem: a szerveroldali ellenőrzés (middleware, `active()`) mindig kell.

A sorfeladatnál a hatókört (`FeatureContext`) a feladatba tedd a sorba állításkor; a worker nem tudja, ki indította.

## Hatókörök és feloldás

- Platform (`--platform`), bérlő (`--tenant=`), felhasználó (`--user=`). A legszűkebb tárolt érték dönt: felhasználó → bérlő → platform → `false`.
  - Platformon be, egy bérlőnél ki: annál a bérlőnél ki.
  - Csak egy felhasználónak be (belső próba): neki be, mindenki másnak ki.
- A bérlő azonosítóját a `FountainTrade\Core\Contracts\Tenancy\TenantContext` adja. Most a `NoTenantContext` köti (nincs bérlő, `--tenant` hibát ad); az 1.1 (`BelongsToTenant`) ugyanezt a szerződést köti újra a valódi bérlő-feloldásra.
- Definiálatlan flag (elírás, törölt flag): mindig `false`, és kérésenként egyszer `feature_flag.undefined` figyelmeztetés a naplóban. Definiálatlan flaget bekapcsolni nem lehet (`UnknownFeatureFlag`).

## Kezelés (csak a tulajdonos kapcsol)

```bash
docker compose exec -T app php artisan ft:flag:list [--tenant=12] [--user=7]
docker compose exec -T app php artisan ft:flag:enable pos.sale-sound --tenant=12 --by=zsolt --reason="pilot" --no-interaction
docker compose exec -T app php artisan ft:flag:disable pos.sale-sound --platform --by=zsolt --no-interaction
docker compose exec -T app php artisan ft:flag:purge pos.sale-sound --tenant=12 --no-interaction    # egy hatókör értéke törlődik, onnan öröklődik
docker compose exec -T app php artisan ft:flag:purge pos.sale-sound --force --no-interaction        # minden hatókör: mindenhol ki
docker compose exec -T app php artisan ft:flag:purge --undefined --force --no-interaction           # a kódból már törölt flagek maradékai
```

- Az `enable`/`disable` hatókör nélkül **hibával leáll** (nincs véletlen platformszintű bekapcsolás): `ERROR  A scope is required: give exactly one of --platform, --tenant or --user.` Mindig adj meg pontosan egy hatókört; egyszerre csak egy adható. Helyi, saját stacken a platformra kapcsolás:

  ```bash
  docker compose exec -T app php artisan ft:flag:enable core.invitations --platform --by=zsolt --reason="local check" --no-interaction
  docker compose exec -T app php artisan ft:flag:enable receipt-data.enyugta --tenant=12 --by=zsolt --reason="pilot" --no-interaction
  docker compose exec -T app php artisan ft:flag:enable pos.sale-sound --user=7 --by=zsolt --no-interaction
  ```
- A `purge` élesben `--force` nélkül, nem interaktívan nem töröl.
- Ügynök flaget **élesben nem kapcsol be**; a bekapcsolás a tulajdonos külön lépése (a terv 26. pontja). Ügynök csak tesztben és a saját fejlesztői stackjén kapcsol.

## Audit

Minden változás (`set`, `forget`, `purge`) után `FountainTrade\Core\Events\FeatureFlagChanged` esemény: flag, hatókör, előző és új érték (`null` = nincs tárolt érték), `actor` (`--by`, alapból `os:<felhasználó>`), `source` (`console@<gép>`), `reason`, időpont. A Core `LogFeatureFlagChange` figyelője `feature_flag.changed` (notice) naplóbejegyzést ír; az 1.9 audit napló ugyanerre az eseményre köt rá. A sorban az utolsó változtató (`changed_by`, `changed_from`) is megmarad. Változatlan értékre nincs esemény.

## Teljesítmény és cache

- Kérésenként (és sorfeladatonként; a szolgáltatás `scoped`) a hatókörök értékei egyszer töltődnek be: egy `many()` a cache-ből (Redis: egy `MGET`), hiány esetén **egy** lekérdezés a hiányzó hatókörökre együtt. Mérve: hideg cache 1 lekérdezés, meleg cache 0 (`FeatureFlagCacheTest`, `FeatureGatedHttpTest`).
- Cache-kulcs hatókörönként: `<cache.prefix>core:features:<platform|tenant:id|user:id>`, TTL 300 s (`config('features.cache_ttl')`). Változáskor a szolgáltatás az érintett hatókör kulcsát törli.
- Kék-zöld: a két szín ugyanazt a Redist és ugyanazt a `cache.prefix`-et használja (`compose.prod.yaml`, közös környezet), ezért az egyik színen végzett változás a másikon a következő kérésnél látszik. A régebbi image a számára ismeretlen flageket figyelmen kívül hagyja. **A cache-ben tárolt formátum (`flag => bool`) a két szín közötti szerződés**; ha változna, új `cache_prefix` kell.
- Ismert korlát: ha egy olvasás a változás véglegesítése előtt olvasta az adatbázist, és utána írja a cache-be, a régi érték legfeljebb a TTL-ig megmaradhat.

## Tesztsegéd

A `Tests\TestCase` (a modultesztek is ezt használják):

```php
use FountainTrade\Core\Contracts\Features\FeatureScope;

$this->defineFeature('pos.sale-sound');                       // csak tesztben: definíció module.json nélkül
$this->enableFeature('pos.sale-sound');                       // platform
$this->enableFeature('pos.sale-sound', FeatureScope::tenant('1'));
$this->disableFeature('pos.sale-sound', FeatureScope::user($user->id));
```

`RefreshDatabase` kell hozzá (az érték a `core_feature_flags` táblába kerül). A modul saját flagjét a `module.json` már definiálja, a `defineFeature` csak tesztflaghez kell.

## Takarítás (flag-adósság)

- A flag ideiglenes. Ha a platformon be van kapcsolva, és nincs kikapcsolt bérlői vagy felhasználói kivétel (`ft:flag:list`: Platform `on`, `x/0`), a flag **legkésőbb két kiadáson belül** törlendő.
- Sorrend: (1) a kódból kikerül a flag-ellenőrzés, a funkció feltétel nélkül fut; (2) a `module.json`-ból kikerül a definíció; (3) a telepítés után `ft:flag:purge --undefined --force`. A régi szín a kék-zöld átváltás alatt még ismeri a flaget, ezért a purge az átváltás **után** fut.
- Kikapcsolt és elvetett funkciónál ugyanígy: a kód, a definíció, majd a purge.
- A modul `docs/modules/<Modul>/details.md` „Nyitott feladatok” szakaszában a flag mellett ott a törlés tervezett kiadása.

## Tilos

- Alapból bekapcsolt flag, „ideiglenesen true” a kódban, a flag megkerülése környezeti változóval vagy `if (app()->isLocal())`-lal.
- A flag mint bérlői beállítás (amit a bérlő kapcsol), vagy a beállítás mint flag.
- Flag a jogosultság helyett (az Policy/Gate), és flag az Entitlements helyett (a csomag szerinti modul-engedélyezés az 1.8 feladata).
- A flag nevének vagy állapotának kiírása a bérlőnek (a 404 nem árulja el, hogy a funkció létezik); kikapcsolt flagnél 403.
- Más modul flagjének definiálása vagy a `core_feature_flags` tábla közvetlen írása (csak a `ManagesFeatureFlags` szerződésen át).
- Flag bekapcsolása élesben ügynökként.
- Definíció törlése úgy, hogy a kód még ellenőrzi (a flag csendben `false` lesz, a funkció eltűnik).
