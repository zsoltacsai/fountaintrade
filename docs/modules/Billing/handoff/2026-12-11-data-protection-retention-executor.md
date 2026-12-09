### 2026-12-11, Claude, Billing: munkaterület-adatok eltávolítója (`feat/data-protection-retention-executor`)
- Készült: `Lifecycle\BillingDataPurger` (`TenantDataPurger`, modul `billing`): értesítési napló, előfizetés-események, kupon-beváltások, próba-igénylések, előfizetések törlése a bérlőre; a Core `TenantDataPurge` hívja a munkaterület végleges eltávolításakor (`ft:tenants:finalize`), csak a számviteli megőrzési idő után. Az `restrictOnDelete` külső kulcsok miatt enélkül a `tenants` sor nem lenne törölhető.
- Szerződésváltozás: csak a saját `Lifecycle` névtér és a szolgáltató regisztrációja.
- Kipróbálva: `tests/Feature/Privacy/RetentionExecutorTest.php` (a végleges eltávolítás teszt előfizetéssel, eseménnyel és értesítési naplóval). Nincs kipróbálva: a próba-igénylések 24 hónapos tisztítása (továbbra is nyitott).
- Következő: S10.
