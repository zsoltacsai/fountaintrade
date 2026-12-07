# Core modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Core modulra vonatkozik.

## Felelős

- Ügynök: **Core** (a `Contracts`, a közös események és a modul-leíró változtatása az **Architekt** feladata, lásd a terv 20. pontját).
- Ág: `module/core/<feladat>`, saját worktree-ben.

## Cél

A rendszer magja: bérlő, felhasználó, szerepkör és jogosultság, belépés (kasszán gyors PIN), Entitlements (csomag szerinti modul- és korlát-engedélyezés), audit, értesítés, Money. Minden más modul erre épül (a terv 4. és 25. C pontja).

## Adatvédelmi profil

- A `PrivacyRegimes::forTenant(int)` tetszőleges bérlőre (törölt bérlőre is) feloldja a profilt, bérlői kontextus nélkül: csak platform-szintű és rendszerfeladatnál használd; kérés közben a `forCurrentTenant()` az irányadó.

## Szerződés-igények

- **Architekt:** a `FeatureCatalog` és (1.3-tól) a `PermissionCatalog` közvetlenül az `App\Modules\ModuleManager` és az `App\Modules\ModuleFeature`/`ModulePermission` osztályokra függ (a `tests/Architecture/ModuleBoundaries.php` jelenlegi phpat-szabályai csak az `App\Http` névteret tiltják a modulokból, az `App\Modules`-t nem). A modulrendszer következő érintésekor érdemes egy szerződés (`Contracts`) mögé tenni, vagy a phpat-szabályokat kiterjeszteni rá.

- **Személyes adat hozzáférési napló (7a. S5, #124):** a Core `PersonalDataAccessLog` szerződését a Customers (`CustomerController`, `EloquentCustomerDirectory`) és az Invoicing (`InvoiceController`, `PrivateApiController`) használja; a több modult érintő módosítást a tulajdonos nevében jóváhagyták (QA, 2026-12-07). Új fogyasztó modul a saját kontrollerében hívja, a szerződés bővítést nem igényel.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Core/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Core/details.md): Jelenlegi állapot, Nyilvános szerződések, Kiadott események, Figyelt események, Beállításkulcsok, Jogosultságok, Feature flagek, Táblák, Nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/Core/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
