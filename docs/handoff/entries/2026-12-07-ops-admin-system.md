### 2026-12-07, Claude, R6: admin rendszer-, modul- és mentés-nézet (`feat/ops-admin-system`)
- Kiindulás: `feat/ops-monitoring-alerts` (#123) mérőszámai és `monitor.json`-ja.
- Készült: `App\Monitoring\HostStatusReader` (a `monitor.json` szigorú, csak olvasó beolvasása, elavulás-jelzéssel), a `/admin/system` bővítése (sor-mélységek, sikertelen feladatok, ütemező-szívverés, kivételek, verzió, gazdagép-állapot, mentés-kártya), új `/admin/modules` oldal (`ModuleController`), hu/en szövegek, Dashboard-link, `docs/monitoring.md` 6. pont.
- Szerződésváltozás: nincs (az `app/` rétegben él, a Core Contracts nem változott); új konfiguráció: `monitoring.status_dir`.
- Kipróbálva: PHPUnit (`AdminPagesTest`, `HostStatusReaderTest`, `AdminAccessTest`, `MetricsEndpointTest`), Pint, `ci lint|static|frontend` (lásd a PR-t). **Nincs kipróbálva:** a nézetek böngészőben, valódi `monitor.json` a hoszton, a csak olvasható állapotmappa-csatolás valódi konténerben (#119 compose.prod).
- Következő: R7 (500 bérlős terhelési forgatókönyvek), R8 (VPS-előkészítés, kézikönyv, lefedettségi tábla).
