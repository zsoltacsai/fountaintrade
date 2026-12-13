# Manufacturing modul – részletek

A modul váza az M1-gyel létezik (`modules/Manufacturing/`); ez a fájl a többi modul `details.md` szerkezetét követi, és a megvalósítás szeleteivel töltődik fel. A teljes terv: [`design.md`](design.md). A napló: [`handoff/`](handoff/) (PR-onként külön fájl, szabály: [`docs/handoff/README.md`](../../handoff/README.md)). A modul `AGENTS.md`-je a modulvázzal (M1) készül.

## Jelenlegi állapot (2.0.0, terv)

- **M1 (modulváz) kész:** `module.json` (`requires`: core, catalog, inventory, purchasing; hét jogosultság a `permissions.md` szerint; hat flag), provider, `/app/manufacturing` (áttekintő), `/app/manufacturing/settings` (`GET`/`PUT`, `manufacturing.settings.manage`) és `/app/manufacturing/help`; minden végpont `auth`, `verified`, `tenant`, `entitlement:manufacturing` és a `manufacturing.boms` flag mögött (kikapcsolva 404; az M1 oldalai ezt a flaget használják, mert külön modul-flag nincs). A beállítások a saját `manufacturing_settings` táblában vannak (bérlőnként egy sor; a Core beállítás-tára még nem létezik): `mode` (`simple` alapból, `full`), `default_location_id` (aktív telephely, a `LocationDirectory` ellenőrzi), `over_completion_basis_points` (0–5000, alapból 0). `ManufacturingSettingsChanged` esemény és `manufacturing.settings.updated` audit. Navigáció: a `manufacturing.boms` flag és az `manufacturing.orders.view` jog mögött. **M2 (anyagjegyzék) kész** (a `manufacturing.boms` flag mögött): `Contracts\BomDirectory` (`activeFor(productId, on)`, `find`, `whereUsed`, a komponens és a helyettesítő szerint), `BomData`, `BomLineData`, `BomSubstituteData`, `BomStatus` (`draft`, `active`, `archived`), `BomFulfilment` (`make_to_stock`, `assemble_on_sale`; a T4 javaslata szerint, a működése az M9-ben), `InvalidProduction` (`reason`); `Services\BomWriter` (piszkozat létrehozása és módosítása, új verzió másolatból, aktiválás, archiválás, piszkozat törlése; minden írás tranzakcióban, a termék verzióinak zárolásával). Szabályok: egy komponens soronként egyszer; a kimenő termék nem lehet komponens; mennyiség és tételméret ezredre pontos (`Support\Quantity`, vesszős és pontos tizedesjel), veszteség 0–99,99%; aktív verzió nem módosítható (`bom_not_editable`); egy termékhez egyszerre egy piszkozat (`draft_exists`; a létrehozás és az új verzió is a termék verzióinak zárolásában ellenőrzi, a `(tenant_id, product_id, version)` egyedi kulcs a verseny ellen véd); a helyettesítő egysége egyezzen a komponenséval (`substitute_unit_mismatch`, a szakasz szerinti átváltási szorzó csak azonos egységen belüli arányt jelent, egységátváltás nincs); az aktív gráf legfeljebb 50 000 komponens-kapcsolatot tölt be a körkörösség-ellenőrzéshez, felette `bom_graph_too_large`; a `BomWriter` és a `BomDirectory` a `manufacturing.boms` flaget és a `manufacturing` modul jogosultságát a szolgáltatás szintjén is érvényesíti (az író `feature_disabled` kivételt dob, a könyvtár `null`/üres választ ad, bérlő nélkül `MissingTenantContext`); aktiváláskor legalább egy sor, használható (nem archivált) termékek, körkörösség és legfeljebb 10 szint (`Support\BomGraph`, a helyettesítők is élek), az érvényesség: az új verzió `valid_from` mezője (alapból ma) szigorúan későbbi, mint a már aktív verzióké, és az előző `valid_to` mezőjét az előző napra zárja. Az archivált komponens figyelmeztetése a lista lekérdezésidejű számításából jön (a Catalog `ProductArchived` eseményére nem épül). `BomChanged` esemény (`created`, `updated`, `activated`, `archived`, `deleted`) és `manufacturing.bom.*` audit. HTTP: `GET/POST /app/manufacturing/boms`, `GET /boms/create`, `GET/PUT /boms/{id}`, `POST /boms/{id}/versions|activate|archive`, `DELETE /boms/{id}`, `GET /boms/where-used?sku=`; a kérés cikkszámokkal dolgozik. `ManufacturingDataPurger`, `ManufacturingTenantData` (export és anonimizálás: megjegyzések, név), `BomReferenceGuard` (az import visszavonásához). A rendelés még nincs. (Eredetileg: csak terv, 2026-12-10.) A forrás a terv ([`fountaintrade-plan.md`](../../fountaintrade-plan.md)) 24. pontja és a 16. pont „8a. Manufacturing” sora.
- A modul tervezett tartalma: anyagjegyzék (receptúra) verziókkal, gyártási rendelés állapotgéppel, készrejelentés (anyagfogyás és késztermék-bevételezés az Inventory `StockLedger` szerződésén át), önköltség, hiánylista és beszerzési javaslat, riportok; két munkamód (egyszerű összeszerelés, valódi gyártás). Részletek: [`design.md`](design.md) 4–10. pont.
- A megvalósítás szeletei: M0…M12 ([`design.md`](design.md) 20. pont). **Az M0 elkészült** (Inventory: `ProductionConsumption`, `ProductionOutput`, `ProductionReversal` ok és opcionális forráshivatkozás a mozgáson; Core: a `manufacturing` modul az `business`, `premium` és `friend` csomag alapértelmezett moduljai közt, adatmigrációval a már telepített csomagsorokra); a többi nem indult el. A modul mappája (`modules/Manufacturing/`) és a jogosultság-deklaráció az M1-ben jön.

## Elfogadási feltételek

Minta nyolc feltétellel: [`design.md`](design.md) 17.3 pont. A teljes tábla szeletenként ide kerül (Adott / Amikor / Akkor, [`definition-of-done.md`](../../definition-of-done.md) 4. pont).

## Nyilvános szerződések (tervezett)

`BomDirectory`, `ProductionOrderDirectory`, `AssemblableQuantity`, `SaleComponentResolver`, `ManufacturingReportSource`, `InvalidProduction`: [`design.md`](design.md) 13.2 pont. Egyik sem létezik még (a `MaterialRequirements` az M7-ben elkészült).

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

Kész (M1): `manufacturing_settings` (`tenant_id` egyedi, `mode`, `default_location_id`, `over_completion_basis_points`, `actor_id`, időbélyegek). Kész (M2): `manufacturing_boms`, `manufacturing_bom_lines`, `manufacturing_bom_line_substitutes` (a költség- és pénznem-oszlopok az M6-ban, a melléktermék tábla az M5-ben jön; a gyerektáblák kompozit bérlői kulccsal, törléskor kaszkád). Kész (M3): `manufacturing_orders`, `manufacturing_order_components`, `manufacturing_order_sequences` (bérlőnkénti sorszám, megjelenítés `GY-000001`). Kész (M4): `manufacturing_completions`, `_completion_lines`, `_completion_line_lots` (változhatatlanok; a `type` és `reverses_id` oszlop az M5 visszavonásához már megvan). A többi tervezett:

Előtag: `manufacturing_`. `manufacturing_boms`, `_bom_lines`, `_bom_line_substitutes`, `_bom_outputs`, `_orders`, `_order_components`, `_order_sequences`, `_completions`, `_completion_lines`, `_completion_line_lots`; oszlopok, kulcsok és indexek: [`design.md`](design.md) 12. pont.

## Gyártási rendelés (M3, `manufacturing.orders` flag)

- Állapotok: `planned`, `released`, `in_progress`, `partially_completed`, `closed`, `cancelled`; az M3-ban a `planned → released → cancelled` átmenetek élnek, a többi az M4-ben jön. Minden átmenet tranzakció `lockForUpdate`-tel és idempotens: ismételt kiadás vagy visszavonás nem ír új eseményt, audit-sort vagy időbélyeget; érvénytelen átmenet `invalid_order_transition` (422).
- Kiadáskor pillanatkép készül az aznapra érvényes aktív anyagjegyzékről (`bom_id`, `bom_version`) és a komponensekről; a bruttó szükséglet `ceil(sormennyiség × terv / kimenet × (1 + veszteség))` ezred pontossággal, bcmath-tal számolva (nincs int64 túlcsordulás), 999 999 999,999 felett `amount_too_large`. Későbbi BOM-verzió a kiadott rendelést nem módosítja. A pillanatkép a komponenseket tartalmazza (termék, bruttó szükséglet, veszteség, `bom_line_id`); a helyettesítőket nem másolja külön: az aktív anyagjegyzék sorai nem szerkeszthetők (módosítás új verzióval történik), ezért a `bom_line_id`-n át a kiadáskori helyettesítő-lista változatlanul elérhető, a tényleges helyettesítő-választás a készrejelentéskor (M5) történik. A helyettesítő a szükségletet nem módosítja. A kiadás és a lezárás a rendelés sorát zárolja (`lockForUpdate`), és az `OrderAvailability` is csak bekapcsolt `manufacturing.orders` flaggel és modul-jogosultsággal ad adatot. Aktív anyagjegyzék nélkül `no_active_bom`; a termék, a komponensek és a telephely aktív kell legyen; a készletet a kiadás nem ellenőrzi.
- Visszavonáshoz indoklás kell (`close_reason_required`); csak tervezett vagy kiadott (még nem fogyasztott) rendelés vonható vissza.
- A részletező nézet komponensenként: szükséges, felhasznált, készleten (`StockLedger::levelsAt`), lejárt (`StockLots::forProduct`, csak ha van készlet), máshoz foglalt (ugyanazon telephely többi nyitott rendelésének fennmaradó szükséglete), szabad és hiány. Foglalás nincs tárolva, mindig számolt.
- Szerződés: `ProductionOrderDirectory` (`find`, `open`, `between`), `ProductionOrderStatus`, `ProductionOrderData`; esemény: `ProductionOrderChanged` (`created`, `updated`, `released`, `cancelled`), audit `manufacturing.order.*`.
- Ismert kompromisszum: a „máshoz foglalt” számítás a nyitott rendelések komponenssorait olvassa, nagy rendelésszámnál az M7-ben érdemes lehet külön foglalási táblára váltani.

## Készrejelentés (M4, `manufacturing.orders` flag)

- Egy készrejelentés egy tranzakció: a rendelés és komponenseinek zárolása, készlet-előellenőrzés (az összes hiányzó komponens egyben listázva), `ProductionConsumption` mozgások termékazonosító szerint rendezve, majd egy `ProductionOutput` mozgás a jó mennyiségre; minden mozgás `sourceType = manufacturing.completion`, `sourceId = készrejelentés`. Bármely hiba mindent visszagörget (422, `insufficient_components`).
- A fogyás visszavezetéses (backflush) és halmozott: komponensenként `ceil(bruttó szükséglet × (eddigi kész + selejt + most) / terv)` mínusz az eddig felhasznált, így a teljes terv elérésekor pontosan a szükséglet fogy el, részleges készrejelentéseknél sem csúszik el. A selejt anyagot fogyaszt, késztermék-bevételezés nélkül.
- Idempotencia: a kliens `operation_key` kulcsa (8–64 karakter) bérlőnként egyedi; ugyanaz a kulcs ugyanarra a rendelésre az első eredményt adja vissza (200), másik rendelésre 422 (`operation_key_reused`).
- Túlgyártás: a kész és selejt összege legfeljebb `terv × (1 + over_completion_basis_points)`; különben `over_completion`. Ha a kész mennyiség eléri a tervet, a rendelés `closed`; különben `partially_completed` (jó mennyiség van) vagy `in_progress` (csak selejt). Lezárás hiánnyal: `orders.manage`, kötelező indok, idempotens. Indítás (`released → in_progress`) idempotens.
- Tétel: a komponens tételeit az Inventory FEFO szerint osztja ki (lejárt tételből nem vesz); a kimenet opcionális tételszámot és lejáratot kap. A kiosztott tételek a `manufacturing_completion_line_lots` sorokba kerülnek (tételkövetés).
- Egyszerű összeszerelés: `POST orders/assemble` egy tranzakcióban létrehoz, kiad, készre jelent és lezár (`orders.manage` és `orders.complete`); az `operation_key` védi a dupla beküldést.
- Esemény és audit: `ProductionCompleted` (`manufacturing.completion.created`), mellette a rendelés eseménye (`started`, `updated`, `closed`).
- Ismert kompromisszumok (M5-re halasztva): soronkénti felülírás és helyettesítő választása nincs, a fogyás mindig a rendelés pillanatképéből jön; visszavonás (`reversal`) még nincs; költség nincs (M6).

## Visszavonás, helyettesítő, melléktermék (M5, `manufacturing.orders` flag)

- Melléktermék az anyagjegyzéken: `manufacturing_bom_outputs` (termék, mennyiség a BOM kimeneti mennyiségére, költségmegosztás százalék, legfeljebb 20 sor, összeg legfeljebb 100%; a fő termék és az ismétlés tiltott; új verzióba másolódik). A készrejelentés a mellékterméket `ProductionOutput` mozgással, `by_product` típusú sorral veszi be, mennyiség `floor(BOM-mennyiség × kész / BOM-kimenet)`; soronként felülírható (`by_products`), de csak a BOM mellékterméke lehet (`invalid_by_product`).
- Helyettesítő: a készrejelentés `substitutions` listájában komponensenként választható a BOM-sor helyettesítője (`invalid_substitute` más esetén); a helyettesítő mennyisége `ceil(egyenértékű mennyiség × arány / 10000)`, a komponens `consumed_quantity`-je az egyenértékű mennyiséggel nő, a sor `substitute` és `equivalent_quantity` oszlopot kap.
- Visszavonás: `POST orders/{order}/completions/{completion}/reverse` (`orders.manage`, kötelező `reason` és `operation_key`). Új, `type = reversal` készrejelentést ír `reverses_id`-val, minden tételre fordított előjelű `ProductionReversal` mozgással és az eredeti tételekkel; a rendelés kész és selejt összesítője, a komponensek felhasznált mennyisége csökken. Készrejelentés csak egyszer vonható vissza (`already_reversed`), a visszavonás nem vonható vissza (`not_reversible`); ha a kimeneti készlet már elfogyott, `insufficient_components`, és semmi nem íródik. Lezárt rendelés lezárt marad (T16); a részleges rendelés a nulla kész után `in_progress`. Esemény: `ProductionReversed` (`manufacturing.completion.reversed`).
- Ismert kompromisszumok: a visszavonás a rendelés pillanatképét nem állítja vissza lezárt rendelésnél; a költség (M6) még nincs; a mellékterméknek nincs külön tétel- vagy lejárat-megadása.

## Önköltség (M6, `manufacturing.costing` flag)

- Első lépcső: **becsült önköltség**, nem készletértékelés (T2 nyitott). Az árforrás a `ComponentCostSource` felület mögött van; a `CatalogComponentCostSource` a saját gyártású komponensnél a legutóbbi, nem visszavont készrejelentés egységköltségét, egyébként a Catalog `purchasePriceNet` árát adja. Ár nélküli vagy más pénznemű komponens: a költség `cost_incomplete`, a komponens nem nulla áron, hanem kihagyva számít. A 2. lépcső (Inventory-értékelés) külön PR az A3 után.
- Összegek a bérlő pénznemének legkisebb egységében, egészként; az egységköltség `decimal(18,4)`. Az anyagköltség soronként kerekít (HalfUp), a komponens a ténylegesen fogyasztott (helyettesítő esetén a helyettesítő) termék ára × mennyiség.
- Munka és rezsi: az anyagjegyzék `labor_minutes`, `labor_cost_fixed`, `overhead_cost_fixed` mezői és a bérlő `labor_rate_per_hour`, `overhead_rate_per_hour` beállítása (egész, legkisebb egység); `(perc × óradíj / 60 + fix) × (jó + selejt) / BOM-kimenet`, a kerekítés kumulatív (a rendelés eddigi kész+selejt mennyiségére számolt összeg mínusz az eddig könyvelt), így részleges készrejelentések összege megegyezik az egy lépésben számolttal; a melléktermék-jóváírás is kumulatív. Az anyagköltség mozgásonként kerekít. A költségszámítás szabályverziót hordoz (`cost_rule_version`, jelenleg 1), a pillanatképen tárolva. A becslés olvasási belépési pontja a `CostEstimator` (flag és `manufacturing.costs.view` ellenőrzéssel, a melléktermék-mennyiséget a készrejelentéssel közös `ByProductQuantity` számolja, nulla mennyiségnél nincs jóváírás); a `CostCalculator::forCompletion` belső, a költséget nem látó felhasználó készrejelentése is használja, de az eredményt nem adja vissza neki. A rendelés `cost_incomplete` jelzője az aktív, vissza nem vont készrejelentésekből számolódik újra. A `CostCalculator` belépési pontjai (`forCompletion`, `estimate`) is a `manufacturing.costing` flaghez kötöttek (`feature_disabled`).
- Melléktermék-jóváírás: a készrejelentett melléktermékek BOM-megosztásainak összege (legfeljebb a teljes költség) csökkenti a fő termék költségét; selejt költsége a jó darabokat terheli (T5). Az egységköltség = (összköltség − jóváírás) / jó mennyiség; selejt-only készrejelentésnél nincs egységköltség, de a költség a rendelés összesítőjében szerepel.
- A költség a készrejelentésen pillanatkép (a készrejelentés változhatatlan); a visszavonás az eredeti összegeket megfordítja, és a rendelés összesítőjét (`material_cost`, `labor_cost`, `overhead_cost`, `by_product_credit`, `cost_incomplete`) frissíti.
- Láthatóság: a költség és a BOM munka-/rezsimezői csak `manufacturing.costs.view` jogosultsággal és bekapcsolt flaggel jelennek meg (rendelés-részlet `costs`, `planned_costs`, készrejelentés `costs`, `GET boms/{bom}/cost`); a BOM mentése e jogosultság nélkül nem írja felül a tárolt költségmezőket. Flag nélkül nem keletkezik költségadat (`cost_source = none`).
- Nincs: a gyártott termék katalógusárának automatikus frissítése (T13), a rezsi mérlegértékbe vonása (T6), tényleges munkaidő a készrejelentésen, költségriport és CSV (M8).

## Hiánylista (M7, `manufacturing.purchase-suggestions` flag)

- `GET shortages` (JSON vagy oldal) és `GET shortages/export` (CSV), `manufacturing.orders.view` jogosultsággal; a flag és a `manufacturing.orders` flag nélkül 404, a szolgáltatás üres listát ad. Az `expand=1` a félkész hiányt az aktív anyagjegyzékén át alapanyag-szükségletté bontja (legfeljebb 10 menet; a szabad félkész készlet előbb fogy).
- Számítás lekérdezéskor: a nyitott rendelések komponensenként hátralévő mennyisége telephely × termék szerint összegezve, mínusz a szabad készlet (a lejárt tételek nélkül); a legkorábbi határidő és az érintett rendelések. A terv „szabad / lekötött / hiány” hármasából a szerződés a **`requiredQuantity`** (a nyitott rendelések összesített, még fel nem használt szükséglete = a lekötött mennyiség), a **`freeQuantity`** és a **`shortageQuantity`** mezőt adja; külön „lekötött” mező nincs, mert a rendelések közti lekötés egy összegben jelenik meg, nem rendelésenként (a rendelésenkénti foglalás az M3 részletező nézetében van).
- `Contracts\MaterialRequirements` (`shortages(bool $expandToRawMaterials)` → `MaterialShortageLine`) a Purchasing felé szóló szerződés. `MaterialShortageDetected` esemény **rendelés kiadásakor** (a kiadás a hiány ellenére sikeres) és **sikertelen készrejelentéskor** (`insufficient_components`; a visszagördült tranzakción kívül, komponensenként, minden sikertelen próbálkozásra egyszer), a kiadás megismétlése (idempotens, 200) nem ad újat; értesítés és audit-bejegyzés nincs rá kötve.
- A szolgáltatás belépési pontja (`MaterialRequirements::shortages`) a flaget és a `manufacturing.orders.view` jogosultságot is ellenőrzi (jogosultság nélkül `AuthorizationException`). A CSV UTF-8 BOM-mal kezdődik; a képletként értelmezhető cellákat aposztróffal kezdi akkor is, ha az `=`, `+`, `-`, `@` előtt szóköz, tabulátor, vezérlőkarakter, nem törő szóköz vagy nulla szélességű karakter áll. A CSV legfeljebb 10 000 sor (`ShortageController::MAX_EXPORT_ROWS`), fölötte 422 (`export_too_large`); a sorok 500-asával oldódnak fel és íródnak ki. Az áttekintő `can_view_shortages` jelzője a `manufacturing.orders.view` jogosultságot is figyeli.
- **Nem része (blokkolt):** beszerzési rendelés piszkozat a hiánylistáról. A Purchasing `PurchaseOrderDrafting` szerződése (A4) nem létezik, a szerződést az Architekt adja; a „már megrendelve” oszlop és a rendelési pont az A5-től (Purchasing PR2) függ. A gomb addig nincs a felületen.

## Riportok, tételkövetés, megőrzés (M8, `manufacturing.orders` flag)

- Oldalak és végpontok (`manufacturing.orders.view` jog): `GET reports` (lista), `GET reports/{report}` (JSON vagy oldal) és `GET reports/{report}/export` (CSV); `report`: `log` (gyártási napló), `yield` (kihozatal és selejt), `consumption` (komponens-fogyás), `open-orders`, `cost`, `trace`. Az időszak `from` / `to` (ÉÉÉÉ-HH-NN, alapból az utolsó 30 nap, legfeljebb 366 nap), hibás időszak: 422 a `from` mezőn. Egy riport legfeljebb 10 000 sor (`ManufacturingReports::MAX_ROWS`), fölötte 422 (`report_too_large`).
- Számítás: a visszavonás levonódik (a `reversal` sorok negatív előjellel számolnak), a riport lekérdezéskor fut, nincs külön összesítő tábla. A kihozatal „tervezett” oszlopa az érintett rendelések teljes tervezett mennyisége (nem az időszakra arányosítva); a fogyás a tényleges, helyettesítőként könyvelt mennyiséggel; a terv–tény összevetés rendelésenként a rendelés részletezőjében van.
- `cost`: csak `manufacturing.costs.view` joggal és bekapcsolt `manufacturing.costing` flaggel (flag nélkül 404, jog nélkül 403); a rendelés összesítőjéből dolgozik, „becsült” jelöléssel. A napló költségoszlopai ugyanezzel a feltétellel jelennek meg.
- `trace` (tételkövetés): többlépcsős (iteratív, látogatott-halmazzal a ciklus ellen, legfeljebb 10 gyártási lépés mélységig; ha a mélység elérésekor van folytatás, a válasz `truncated: true`, a felületen figyelmeztetés; konzervatív jelzés: pontosan 10 lépésnél is megjelenhet), a kibocsátott sorokra is a 10 000-es korlát érvényes (`report_too_large`, 422); `lot` és `direction` (`forward`: egy alapanyag-tétel mely késztermék- és melléktermék-tételekbe került; `backward`: egy késztermék-tétel mely alapanyag-tételekből készült), a `completion_line_lots` alapján; a visszavont készrejelentések és maguk a visszavonások kimaradnak.
- CSV: pontosvessző, UTF-8 BOM, a cellák képlet-semlegesítése a közös `Support\CsvCell`-lel (a hiánylista ugyanezt használja).
- `Contracts\ManufacturingReportSource::completions(from, to)` → `CompletionReportRow` (a Reports modulnak, A8): a belépési pont a `manufacturing.orders` flaget és az `orders.view` jogot ellenőrzi, a költségmezők (`totalCost`, `unitCost`, `costIncomplete`, `currencyCode`) csak költségjoggal és költség-flaggel töltődnek, különben `null`.
- Megőrzés (`Privacy\ManufacturingRetentionRules`, a Core `RetentionRuleSource` címkéjével): `manufacturing.completions` (számviteli idő, jogi kötelezettség, anonimizálás; az `ExpiredCompletionAnonymizer` a lejárt készrejelentésekről törli a rögzítőt és a szabad szöveges okot: `ft:retention:anonymize-expired`), `manufacturing.orders` (a munkaterület fennállásáig) és `manufacturing.boms` (a munkaterület fennállásáig).
- Nincs: a Reports modul oldala és a gyártott/beszerzett készletérték-bontás (A8, A3 után), a riportok időzített küldése. A Playwright E2E fő folyamat az M12 záró szeletbe került (Tulajdonosi koordinátori döntés, 2026-12-13), ott fut egyben a teljes anyagjegyzék → rendelés → készrejelentés → költség → hiánylista → riport → visszavonás folyamat.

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
