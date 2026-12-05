# InvoicingNavIncoming modul – átadási napló

A modul átadási naplója, az `AGENTS.md`-ből kiszervezve, változatlan bejegyzésekkel. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/InvoicingNavIncoming/AGENTS.md`](../../../modules/InvoicingNavIncoming/AGENTS.md). A részletek: [`details.md`](details.md).

Újabb bejegyzés kerüljön felülre.

### 2026-12-04, Claude, QA javítások a #74-en
- Készült: `AGENTS.md` és `CHANGELOG.md` pótolva; a sandbox alap URL a konfigurációból jön; a `test-connection` útvonal `throttle:nav-sandbox` mögé került.
- Kipróbálva: a modul tesztjei és a teljes helyi CI (lásd `docs/handoff-log.md`). NAV sandbox hívás nem történt, a sandbox kapcsolat éles NAV-felhasználóval nincs kipróbálva.
- Következő: a mentés audit eseménye és az `APP_KEY` rotáció dokumentálása külön döntés után.
