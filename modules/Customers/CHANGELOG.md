# Customers – változásnapló

## 2.0.0 (fejlesztés alatt)

- Új Customers modul (`fountaintrade/module-customers` 2.0.0, `core ^2.0`): path-csomag, `module.json`, `CustomersServiceProvider`, migráció, fordítások, teszt.
- Tenant-scoped vevőtörzs (`customers_customers`): név, típus (magánszemély, belföldi cég, EU-s cég, EU-n kívüli cég), adószám, e-mail, telefon, ország, irányítószám, város, cím, megjegyzés, aktív jelző.
- Vevőkezelés: `/app/customers` lista kereséssel, létrehozás, módosítás, törlés; JSON-válasz is. A keresőkifejezés a létrehozás, szerkesztés és törlés után is megmarad; a kifejezés hossza 100 karakterre vágva.
- Az audit `subject_type` `customers_customer`.
- Nyilvános szerződés: `Contracts\CustomerDirectory`, `CustomerData`, `CustomerType`.
- Események: `CustomerCreated`, `CustomerUpdated`, `CustomerDeleted`; a modul audit naplóba írja őket.
- Jogosultság: `customers.view` és `customers.manage` (Tulajdonos, Vezető); `docs/permissions.md` mátrix és HTTP-mátrix teszt.
- `en`/`hu` fordítások.
