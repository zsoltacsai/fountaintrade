# Reports modul – átadási napló

A modul átadási naplója, az `AGENTS.md`-ből kiszervezve, változatlan bejegyzésekkel. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/Reports/AGENTS.md`](../../../modules/Reports/AGENTS.md). A részletek: [`details.md`](details.md).

Újabb bejegyzés kerüljön felülre.

> **Archívum.** Ez a fájl változatlan archívum, új bejegyzés nem kerül ide (a CI ellenőrzi). Az új bejegyzés külön fájl: `docs/modules/Reports/handoff/<ÉÉÉÉ-HH-NN>-<téma>.md`; a szabály: [`docs/handoff/README.md`](../../handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --module Reports`.

### 2026-12-01, Day 3–7 QA-javítás (CSV formula injection és pénznem-átadás)
- Készült: `ReportController::sanitizeCsvCell()` minden CSV-cellára (CWE-1236) és a `$currency` átadása a `salesCsv()`/`purchasesCsv()`/`major()` láncnak; `ReportExportTest` regressziós teszt (`=cmd()`, `+1+1`, `@SUM(...)`, `\t-1+1`).
- Kipróbálva: teljes tesztkészlet (1226 teszt / 6184 assertion), `ReportExportTest` (8/26), Pint, PHPStan + phpat, `ft:i18n:check`.
- Nincs kipróbálva: böngészős letöltés újra.

### 2026-12-01, Claude, riportok és CSV-export (Day 7)
- Készült: a modul, a `ReportPeriod`/`ReportService` és a DTO-k, a `/app/reports` oldal és súgó, a CSV-export, a jogosultságok és a tesztek; a POS, Invoicing és Purchasing directory `between` bővítése.
- Kipróbálva: fókuszált tesztek 30/154, teljes készlet 1215/6143, Pint, PHPStan + phpat, `ft:i18n:check` 1107 kulcs, frontend check/types/build, böngészős folyamat (3 áruátvétel, 19.000 készlet, három CSV).
- Nincs kipróbálva: devizabontás, készletérték, kassza-riport, nagy adathalmaz, ütemezett riport.
