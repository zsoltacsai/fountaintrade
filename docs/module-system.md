# Modulrendszer: a `module.json` mezői és új modul felvétele

A gyökér `AGENTS.md` „Modulrendszer” szakaszából kiszervezve, változatlan tartalommal (a Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, lásd [`module-docs.md`](module-docs.md)). A modulrendszer szabályai (betöltés, indulási hiba, a modulok közti hívás szabályai) a gyökér `AGENTS.md`-ben maradtak.

- A `module.json` mezői (a terv 3. pontja szerint, két kiegészítéssel):

| Kulcs | Kötelező | Tartalom |
|---|---|---|
| `name` | igen | kebab-case név (`invoicing-szamlazz`) |
| `version` | igen | szemantikus verzió (`2.0.0`), egyezik a modul `composer.json` verziójával |
| `description` | nem | rövid leírás (kiegészítés) |
| `requires` | nem | `{ "modulnév": "Composer-kényszer" }`, pl. `{ "core": "^2.0" }` |
| `provides` | nem | képességek listája (pl. `invoice-provider`, `invoice-country-profile`) |
| `permissions` | nem | jogosultságok listája vagy objektuma alapkiosztással (`ft-permissions`, 1.3) |
| `plans` | nem | csomagok, amelyekben a modul elérhető |
| `settings` | nem | a beállítás-séma fájl relatív útvonala a modulon belül (léteznie kell) |
| `navigation` | nem | a navigációs fájl relatív útvonala a modulon belül (léteznie kell) |
| `providers` | nem | a regisztrálandó `ServiceProvider` osztályok (kiegészítés) |
| `features` | nem | a modul feature flagjei: `{ "<modul>.<név>": { "description", "since"?, "hidden"? } }`, alapérték nélkül (mindig ki); a `hidden: true` flag neve nem kerül az Inertia `features` propba (rejtett funkció); lásd `ft-feature-flags` (kiegészítés, 0.14) |

- Az `invoice-country-profile` képességet az Invoicing magra épülő országmodul deklarálja (pl. `invoicing-hu`); a profilját a modul szolgáltatója az `Invoicing\Contracts\Country\InvoiceCountryProfile::TAG` címkével jelöli (`$this->app->tag([HuProfile::class], InvoiceCountryProfile::TAG)`). Országonként legfeljebb egy profil lehet; kettő indulási hiba (`DuplicateCountryProfile`). A profil tesztje az Invoicing `Contracts\Testing\AbstractCountryProfileContract` osztályt örökli (szerződéses tesztkészlet; az OI6 óta a `src/Contracts/Testing` alatt van, hogy a modulhatár-szabály ne tiltsa).
- Új modul felvétele: `modules/<Modul>/` a fenti fájlokkal, majd `docker compose run --rm --no-deps app composer require fountaintrade/module-<név>:^2.0`, és a modul teszt-névtere a gyökér `autoload-dev` alá.
