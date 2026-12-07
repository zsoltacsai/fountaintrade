# Customers modul – átadási napló

A modul átadási naplója, az `AGENTS.md`-ből kiszervezve, változatlan bejegyzésekkel. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/Customers/AGENTS.md`](../../../modules/Customers/AGENTS.md). A részletek: [`details.md`](details.md).

Újabb bejegyzés kerüljön legfelülre.

> **Archívum.** Ez a fájl változatlan archívum, új bejegyzés nem kerül ide (a CI ellenőrzi). Az új bejegyzés külön fájl: `docs/modules/Customers/handoff/<ÉÉÉÉ-HH-NN>-<téma>.md`; a szabály: [`docs/handoff/README.md`](../../handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --module Customers`.

### 2026-12-07, Claude, Hozzáférési napló a vevőlistán és a `CustomerDirectory`-n (7a. S5)
- Lásd: [`docs/handoff-log.md`](../../handoff-log.md) (7a. S5), [`docs/audit.md`](../../audit.md). Kipróbálva: a modul tesztjei. Nincs kipróbálva: teljes PHPStan/phpat helyben.

### 2026-12-05, Claude, Import I1 előfeltétel és vevő-célpont (`feat/import-i1-customers-csv`)
- Készült: `tax_number_key` bővítő migráció (nullable string(32), index `(tenant_id, tax_number_key)`), `BackfillCustomerTaxNumberKey` + `ft:customers:backfill-tax-number-key` (deploy expand-lépés), lusta `CustomerTaxKeyRepair`; `CustomerWriter` (az űrlap és az import közös írója), `CustomerInputNormalizer`, `CustomerRules`; `CustomerImportTarget` (`customers` célpont, `import.customers` flag, kulcssorrend adószám → e-mail, opcionális név/cím összetett kulcs); `CustomerCreated`/`CustomerUpdated` opcionális `importRunId`.
- Döntés: az üres string a `tax_number_key`-ben azt jelzi, hogy az adószám kulccsá nem alakítható; az e-mail-egyezés a tábla kisbetű-érzéketlen rendezésére támaszkodik (külön `email_key` oszlop csak mérés után).
- Kipróbálva: `CustomerTaxNumberKeyTest` (kulcs-normalizálás, űrlap írja a kulcsot, backfill, lusta javítás, esemény `importRunId`), az Import tesztek a vevő-célponton át; részletek az Import naplójában és a központi naplóban.
- Nincs kipróbálva: a backfill nagy táblán; az e-mail-egyezés kis/nagybetű-érzéketlensége külön teszttel; a `compat` (előző kiadás az új sémán).
- Következő: `CI Gate`; XLSX (I2).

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
