# Purchasing modul – átadási napló

A modul átadási naplója, az `AGENTS.md`-ből kiszervezve, változatlan bejegyzésekkel. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/Purchasing/AGENTS.md`](../../../modules/Purchasing/AGENTS.md). A részletek: [`details.md`](details.md).

Újabb bejegyzés kerüljön felülre.

### 2026-12-01, Claude, beszerzés mag (Day 6)
- Készült: a modul, a három tábla, a `SupplierDirectory`/`PurchaseReceiptDirectory` szerződések, a `ReceivePurchase` szolgáltatás, a beszállító- és áruátvétel-oldal, a súgó, a négy esemény és audit, a jogosultságok és a tesztek.
- Kipróbálva: fókuszált tesztek 41/159, teljes készlet 1180/5973, Pint, PHPStan + phpat, `ft:i18n:check`, frontend check/types/build, MariaDB migráció és rollback, böngészős folyamat (3 810 Ft bruttós áruátvétel).
- Nincs kipróbálva: beszerzési rendelés, devizás beszerzés, készletértékelés, angol böngészős kör, üres telepítés.
