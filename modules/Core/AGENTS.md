# Core modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Core modulra vonatkozik.

## Felelős

- Ügynök: **Core** (a `Contracts`, a közös események és a modul-leíró változtatása az **Architekt** feladata, lásd a terv 20. pontját).
- Ág: `module/core/<feladat>`, saját worktree-ben.

## Cél

A rendszer magja: bérlő, felhasználó, szerepkör és jogosultság, belépés (kasszán gyors PIN), Entitlements (csomag szerinti modul- és korlát-engedélyezés), audit, értesítés, Money. Minden más modul erre épül (a terv 4. és 25. C pontja).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- Csak a váz létezik: `module.json`, `composer.json` (`fountaintrade/module-core`, path-csomag), `src/Providers/CoreServiceProvider.php` (üres), `tests/CoreModuleTest.php`.
- A modult az `App\Modules\ModuleManager` olvassa fel a `module.json`-ból, ellenőrzi, és regisztrálja a `providers` listában szereplő szolgáltatót.

## Nyilvános szerződések (`src/Contracts`)

- Még nincs. Az első szerződések (bérlő-feloldás, aktuális felhasználó, Entitlements, Money) az 1. szakaszban készülnek, az Architekt ágán.

## Kiadott események

- Még nincs. Tervezett: `TenantCreated`, `PlanChanged` (a terv 3. pontja).

## Figyelt események

- Nincs.

## Beállításkulcsok

- Nincs. A `settings` kulcs (beállítás-séma) akkor kerül a `module.json`-ba, amikor az első beállítás megjelenik.

## Táblák

- Előtag: `core_`. Még nincs saját migráció (a starter kit `users`, `sessions` stb. táblái az alkalmazás `database/migrations` mappájában vannak; ezek áthelyezése az 1. szakasz döntése).

## Nyitott feladatok

- Bérlőkezelés (`tenant_id`, globális szűrő), szerepkörök és jogosultságok (1. szakasz).
- A `module.json` `provides`, `permissions`, `plans` mezőinek kitöltése, amikor az első funkció elkészül.
- Feature flag rendszer (a terv 26. pontja, 0.14).

## Szerződés-igények

- Nincs.

## Átadási napló

Újabb bejegyzés kerüljön legfelülre.

### 2026-11-27, Claude (Claude Code), modulváz (0.5)
- Készült: a Core modul váza és a `CoreServiceProvider`; a modul a gyökér `composer.json` path-repositoryjából (`modules/*`, symlink) töltődik be.
- Kipróbálva: `docker compose run --rm test` – a `CoreModuleTest` 3 tesztje zöld (a modul felderítése, a szolgáltató regisztrálása, a `module.json` és a `composer.json` verziójának egyezése).
- Következő: az 1. szakasz Core-feladatai (bérlő, felhasználó, Money, szerződések).
