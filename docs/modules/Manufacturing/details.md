# Manufacturing modul – részletek

A modul váza az M1-gyel létezik (`modules/Manufacturing/`); ez a fájl a többi modul `details.md` szerkezetét követi, és a megvalósítás szeleteivel töltődik fel. A teljes terv: [`design.md`](design.md). A napló: [`handoff/`](handoff/) (PR-onként külön fájl, szabály: [`docs/handoff/README.md`](../../handoff/README.md)). A modul `AGENTS.md`-je a modulvázzal (M1) készül.

## Jelenlegi állapot (2.0.0, terv)

- **M1 (modulváz) kész:** `module.json` (`requires`: core, catalog, inventory, purchasing; hét jogosultság a `permissions.md` szerint; hat flag), provider, `/app/manufacturing` (áttekintő), `/app/manufacturing/settings` (`GET`/`PUT`, `manufacturing.settings.manage`) és `/app/manufacturing/help`; minden végpont `auth`, `verified`, `tenant`, `entitlement:manufacturing` és a `manufacturing.boms` flag mögött (kikapcsolva 404; az M1 oldalai ezt a flaget használják, mert külön modul-flag nincs). A beállítások a saját `manufacturing_settings` táblában vannak (bérlőnként egy sor; a Core beállítás-tára még nem létezik): `mode` (`simple` alapból, `full`), `default_location_id` (aktív telephely, a `LocationDirectory` ellenőrzi), `over_completion_basis_points` (0–5000, alapból 0). `ManufacturingSettingsChanged` esemény és `manufacturing.settings.updated` audit. Navigáció: a `manufacturing.boms` flag és az `manufacturing.orders.view` jog mögött. A terv szerinti anyagjegyzék és rendelés még nincs. (Eredetileg: csak terv, 2026-12-10.) A forrás a terv ([`fountaintrade-plan.md`](../../fountaintrade-plan.md)) 24. pontja és a 16. pont „8a. Manufacturing” sora.
- A modul tervezett tartalma: anyagjegyzék (receptúra) verziókkal, gyártási rendelés állapotgéppel, készrejelentés (anyagfogyás és késztermék-bevételezés az Inventory `StockLedger` szerződésén át), önköltség, hiánylista és beszerzési javaslat, riportok; két munkamód (egyszerű összeszerelés, valódi gyártás). Részletek: [`design.md`](design.md) 4–10. pont.
- A megvalósítás szeletei: M0…M12 ([`design.md`](design.md) 20. pont). **Az M0 elkészült** (Inventory: `ProductionConsumption`, `ProductionOutput`, `ProductionReversal` ok és opcionális forráshivatkozás a mozgáson; Core: a `manufacturing` modul az `business`, `premium` és `friend` csomag alapértelmezett moduljai közt, adatmigrációval a már telepített csomagsorokra); a többi nem indult el. A modul mappája (`modules/Manufacturing/`) és a jogosultság-deklaráció az M1-ben jön.

## Elfogadási feltételek

Minta nyolc feltétellel: [`design.md`](design.md) 17.3 pont. A teljes tábla szeletenként ide kerül (Adott / Amikor / Akkor, [`definition-of-done.md`](../../definition-of-done.md) 4. pont).

## Nyilvános szerződések (tervezett)

`BomDirectory`, `ProductionOrderDirectory`, `MaterialRequirements`, `AssemblableQuantity`, `SaleComponentResolver`, `ManufacturingReportSource`, `InvalidProduction`: [`design.md`](design.md) 13.2 pont. Egyik sem létezik még.

## Szerződés-igények (tervezett, Architekt)

A1–A8 ([`design.md`](design.md) 13.3 pont): az Inventory új mozgás-okai és forráshivatkozása, készletértékelés, a Purchasing piszkozat-rendelés szerződése és olvasó szerződései, a POS eladáskori komponens-fogyasztása, a Core csomag- és jogosultság-alapvonala, a Reports riportjai. A modul `AGENTS.md`-jébe a modulvázzal (M1) kerülnek át.

## Kiadott események (tervezett)

`BomChanged`, `ProductionOrderChanged`, `ProductionCompleted`, `ProductionReversed`, `MaterialShortageDetected`: [`design.md`](design.md) 13.4 pont.

## Figyelt események (tervezett)

`Catalog\Events\ProductArchived`, `ProductDeleted`; a saját eseményeit a `RecordManufacturingAudit` naplózza ([`design.md`](design.md) 13.6 pont).

## Beállításkulcsok (tervezett)

`manufacturing.mode`, `manufacturing.default_location_id`, `manufacturing.labor_rate_per_hour`, `manufacturing.overhead_rate_per_hour`, `manufacturing.over_completion_percent` ([`design.md`](design.md) 12. pont; a tárolás módja ellenőrizendő).

## Feature flagek (tervezett, mind alapból kikapcsolva)

| Flag | Cél | Szelet |
|---|---|---|
| `manufacturing.boms` | anyagjegyzék-kezelés | M2 |
| `manufacturing.orders` | gyártási rendelés, készrejelentés, egyszerű összeszerelés, visszavonás | M3–M5 |
| `manufacturing.costing` | önköltség | M6 |
| `manufacturing.purchase-suggestions` | hiánylista és beszerzési javaslat | M7 |
| `manufacturing.sale-consumption` | eladáskori komponens-fogyasztás | M9 |
| `manufacturing.routing` | műveletek, minőségellenőrzés | M10 |
| `import.boms` | anyagjegyzék-import | M11 |

## Táblák

Kész (M1): `manufacturing_settings` (`tenant_id` egyedi, `mode`, `default_location_id`, `over_completion_basis_points`, `actor_id`, időbélyegek). A többi tervezett:

Előtag: `manufacturing_`. `manufacturing_boms`, `_bom_lines`, `_bom_line_substitutes`, `_bom_outputs`, `_orders`, `_order_components`, `_order_sequences`, `_completions`, `_completion_lines`, `_completion_line_lots`; oszlopok, kulcsok és indexek: [`design.md`](design.md) 12. pont.

## Jogosultságok (javaslat)

`manufacturing.boms.view` / `.manage`, `manufacturing.orders.view` / `.manage` / `.complete`, `manufacturing.costs.view`, `manufacturing.settings.manage`; a szerepkör-mátrix: [`design.md`](design.md) 14.1 pont. A [`permissions.md`](../../permissions.md) `## manufacturing` szakasza a modulvázzal (M1) készül, mert az a fájl a jogosultsági teszt forrása.

## Döntések

- A terv 24. pontjának 2026-11-27-i döntései érvényesek (2.0.0-ban; önköltség = komponensek + munkabér + rezsi; eladáskori fogyasztás automatikus, termékenkénti kivétellel; két munkamód közös adatmodellel).
- **Nyitott tulajdonosi döntések: T1–T17**, javaslattal: [`design.md`](design.md) 18. pont. Ügynök nem dönti el őket.

## Nyitott feladatok

- A T1–T17 döntések a Tulajdonosnál; a megvalósítás előtt legalább: T1 (csomag), T3 (negatív készlet), T4 (eladáskori fogyasztás pontosítása), T10 (ütemezés), T17 (pilot bérlők és mód).
- M0 kész (A1, A2, A7 csomag-része). Maradt: a jogosultságok deklarálása és Core-címkéi, a `permissions.md` szakasz és a beállítás-séma az M1-ben (a `module.json` a forrásuk); a T1 (csomag) javaslata szerint mentünk, a Tulajdonos döntése után igazítható.
- Az „Ellenőrizendő” lista ([`design.md`](design.md) 19. pont) a megfelelő szelet elején.
- A készletértékelés (Inventory, Purchasing, Architekt) hiánya miatt az önköltség az első lépcsőben becsült; a könyvelői kérdések a D6 körben.
