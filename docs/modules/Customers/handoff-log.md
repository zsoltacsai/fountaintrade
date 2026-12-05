# Customers modul – átadási napló

A modul átadási naplója, az `AGENTS.md`-ből kiszervezve, változatlan bejegyzésekkel. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/Customers/AGENTS.md`](../../../modules/Customers/AGENTS.md). A részletek: [`details.md`](details.md).

Újabb bejegyzés kerüljön legfelülre.

### 2026-12-01, Claude, QA-átnézés
- Készült: az audit `subject_type` `customers_customer`; a keresőszűrő a létrehozás/szerkesztés után is megmarad (Wayfinder query); a `q` 100 karakterre vágva; a dokumentáció pontosítva (nincs külön adatlap; a céges adószám nem kötelező; a lista/keresés inaktív vevőket is mutat).
- Kipróbálva: fókuszált Customers tesztek 46/157; teljes készlet 965/5183; Pint, PHPStan + phpat, `vp check`, `vue-tsc`, build; böngészős folyamat újra zöld.
- Nincs kipróbálva: a GitHub `CI Gate` a push után; angol nyelvű böngésző, nagy adathalmaz, éles telepítés.
- Következő: a frissített PR `CI Gate`-je és a review.

### 2026-11-30, Claude, vevőtörzs (első szelet)
- Készült: az új `fountaintrade/module-customers` path-csomag és `module.json`; `customers_customers` tábla; `Models\Customer` (`BelongsToTenant`); `Contracts\CustomerDirectory`, `CustomerData`, `CustomerType`; `CustomerCreated`/`Updated`/`Deleted` események és `RecordCustomerAudit`; `CustomerDeletion` (sorzárolás, commit utáni esemény); `/app/customers` Inertia oldal kereséssel és CRUD-dal; `customers.view`/`customers.manage`; `docs/permissions.md` `## customers`; en/hu fordítások; a gyökér `composer.json`, `autoload-dev` és modul-összesítő.
- Döntés: a tábla neve `customers_customers` (modul-előtag + entitás); a cím egy szabad szöveges sor, a strukturált bontás a számlázási szeleté; az e-mail nem egyedi; nincs feature flag, mert a funkció a Tulajdonos/Vezető számára teljes.
- Kipróbálva: fókuszált Customers tesztek, teljes helyi CI, MariaDB migrációs kör (fresh → rollback 1 → migrate), frontend build/check/types, böngészős végigjátszás (létrehozás, szerkesztés, keresés, törlés; a részletek a központi naplóban).
- Nincs kipróbálva: GitHub `CI Gate` a push után; angol nyelvű böngészős kör; nagy adathalmaz (nincs lapozás); valódi kék-zöld telepítés.
- Következő: a PR `CI Gate`-je és QA-review; utána a Customers következő szeletei (NAV adószám, GDPR, POS/Loyalty) és az Inventory.
