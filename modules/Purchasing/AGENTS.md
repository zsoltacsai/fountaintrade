# Purchasing modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Purchasing modulra vonatkozik.

## Felelős

- Ügynök: **Beszerzés (Purchasing)** (a terv 3. pontja: beszállítók és áruátvétel). Ág: `feature/purchasing-foundation`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

A beszerzés magja: beszállítói törzs és áruátvételek, amelyek a választott telephely készletét növelik; a beszerzési rendelés (piszkozat, megrendelés, lemondás, a `purchasing.orders` flag mögött) kész. A bevételezés rendeléshez kötése és részszállítás, a szállítólevél-egyeztetés, a devizás beszerzés, a beszállítói elszámolás és a készletértékelés későbbi szeletek.

## Szerződés-igények

- **Import (megoldva, I3):** a beszállítót csak a `Services\SupplierWriter` írja (űrlap és import egyaránt); az import a Core `ImportTarget` szerződés `Import\SupplierImportTarget` megvalósítása, a `SupplierDirectory` olvasó marad.

- **Architekt (PR3, utolsó beszerzési ár):** a beszerzési ár törzsadatként való visszaírása a Catalogba (új `Catalog\Contracts` felület vagy árszelet, pl. „utolsó beszerzési ár” a terméken) és az egységköltség átadása a `StockMovementInput`-ban; a Purchasing addig csak a saját bevételezéseiből számolt javaslatot ad (`GET /app/purchasing/orders/last-price`).
- **Architekt:** a készletértékeléshez a `StockLedger`/`StockMovementInput` kiegészítése egységköltséggel (a beszerzési ár átvezetése a készletértékbe).

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/Purchasing/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/Purchasing/details.md): Jelenlegi állapot, Elfogadási feltételek, Nyilvános szerződések, Kiadott események, Figyelt események, Táblák, Jogosultságok, Nyitott feladatok.
- [`handoff-log.md`](../../docs/modules/Purchasing/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
