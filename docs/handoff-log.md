### 2026-12-07, Claude, Catalog és Inventory kiegészítés az Import I1–I7 alá (`feat/catalog-inventory-completion`)
- Kiindulás: `main` (`16c3b65`, #107 után); megbízás: a terv Catalog és Inventory pontjainak hiányai, az Import igényei szerint. Részletek és döntések: [`modules/Catalog/details.md`](modules/Catalog/details.md) (C1–C7), [`modules/Inventory/details.md`](modules/Inventory/details.md) (L1–L3); modul-naplók: [`modules/Catalog/handoff-log.md`](modules/Catalog/handoff-log.md), [`modules/Inventory/handoff-log.md`](modules/Inventory/handoff-log.md).
- Készült (egy PR, két commit modulonként):
  - **Catalog:** márkák (`catalog_brands`, `brand_id`, kezelőfelület), ártörténet (`catalog_price_history`, `ProductPriceChanged`, végpont), terméklista keresés/szűrés/lapozás, `ProductCatalog::findMany` és `search`, belső EAN-13 generálás (`catalog_barcode_sequences`), címkenyomtatás (EAN-13/EAN-8/UPC-A SVG), import `brand` mező és `create_missing` opció.
  - **Inventory:** alacsony készlet küszöbök és `LowStockReached` (átlépéskor), telephelyek közötti azonnali átvezetés (`TransferOut`/`TransferIn`), leltár (nyitás, számolás, lezárás `Adjustment` mozgásokkal), a készletlista `findMany`-vel.
- Szerződésváltozás: **additív**, breaking nincs. Catalog: `ProductCatalog::findMany`/`search` (új metódusok a szerződésen: a külső megvalósítás nincs, csak az `EloquentProductCatalog`), `ProductData::$brandId` (záró, alapértékes), `ProductPriceHistory`, `PriceChangeData`, `PriceChangeSource`, `ProductPriceChanged`. Inventory: `LowStockMonitor`, `StockTransfers`, `StockTakes` és adat/hiba típusaik, `StockMovementReason::TransferOut|TransferIn`, események (`LowStockReached`, `StockThresholdChanged`, `StockTransferred`, `StockTakeStatusChanged`). Új táblák és az `catalog_products.brand_id` oszlop bővítő migrációk. Új route-ok, hu+en szövegek, új audit-akciók (`inventory.stock.threshold_changed`, `inventory.stock.transferred`, `inventory.stocktake.open|completed|cancelled`). Core, `ModuleBoundaries.php`, throttle-értékek és NAV-hívás nem változott.
- Döntések és eltérések: a leltári különbség a számoláskori várt készlethez mért (a későbbi mozgások megmaradnak, nem abszolút átírás); az átvezetés azonnali (nincs „úton lévő” állapot); a `LowStockReached` csak esemény, nincs értesítő; a `create_missing` által létrehozott kategória/márka a sor későbbi hibája esetén is megmarad, a visszavonás nem törli; a termék `state()`-je a `brand_id`-t is tartalmazza, ezért a bevezetés előtt készült, még visszavonható import-futások ujjlenyomata nem egyezik. Nem készült: kép, soft delete, a `products` csomagkorlát a kézi űrlapon, lot/FEFO, készletlista keresése és lapozása, bérlő-purge törlési sorrend.
- Kipróbálva (Docker, helyben): `modules/Catalog/tests` és `modules/Inventory/tests`: 336 teszt zöld (1473 assertion), ezen belül az új `ProductSearchTest`, `ProductBrandTest`, `ProductPriceHistoryTest`, `ProductBarcodeGenerationTest`, `LinearBarcodeTest`, `LowStockTest`, `StockTransferTest`, `StockTakeTest`; Pint (modulok), PHPStan a `modules/Catalog` és `modules/Inventory` fájlokon (hiba nélkül), `ft:i18n:check` (2462 kulcs, en+hu), `check-agents-size` (gyökér 30087 / 32768 bájt), `vp check` (hiba nélkül), `vue-tsc` (generált Wayfinder-útvonalakkal).
- Nincs kipróbálva: a teljes tesztkészlet, a teljes PHPStan és a `compat` (a GitHub `CI Gate` futtatja); az Import-modul tesztjei ezen az ágon; böngészős végigjátszás (új oldalak, címke nyomtatás); párhuzamos átvezetés két valódi kapcsolattal; nagy terméklista teljesítménye.
- Következő: `CI Gate` és merge (orchestrátor); az Import termék- és készlet-profiljai használhatják a `brand`/`create_missing` mezőt; kép és soft delete külön döntés; értesítő csatorna a `LowStockReached` eseményre.

### 2026-12-07, Claude, Core UI 2 QA-maradék, Billing Wayfinder, privát API A3 CI-ellenőrzés (`chore/core-ui2-followups`)
- Kiindulás: `main` a #107 után. Kis, igazolt tételek egy PR-ban; a Core UI 2 QA (PR #90, független QA-jelentés) alacsony súlyú észrevételei, a Billing-oldalak keménykódolt URL-jei (a Billing napló „Következő” pontja) és az A3 (Invoicing napló: a Wayfinder/build-grep CI-ellenőrzés halasztva).
- Készült:
  - **Core UI 2 QA:** (1) `AuditLog.vue`: a lapozás az **alkalmazott** szűrőkből (`props.filters`) épít lekérdezést, nem a szerkesztett piszkozatból (`buildQuery`/`goToPage`); az „Alkalmaz” és a „Törlés” a piszkozatot használja. (2) Docs: az `unreadNotifications` closure-prop minden teljes oldallátogatáskor kiértékelődik (nem „lusta”), a `docs/audit.md` ezt mondja; a `docs/permissions.md` sora pontosítva (a jelenlegi tag neve az aktorként megjelenik). (3) Új tesztek: DST-határnap (Europe/Budapest, 2026-10-25, 25 órás nap) az audit nap-szűrőjén; nem-UUID azonosító 404; a csengő-számláló frissessége az olvasottnak jelölés átirányítása után; `unreadNotifications = 0` bérlő-kontextus nélküli oldalon.
  - **Nem hiba / nem változott:** a QA „elavuló csengő-számláló” észrevétele nem reprodukálható: az olvasottnak jelölés `back()` átirányítása a teljes oldalt újra lekéri az Inertiával, így a megosztott prop is frissül (új teszt rögzíti); a prop-számítás költsége (egy `COUNT` oldalanként) tudatos, a gyorsítótárazott számláló nem része ennek a PR-nak.
  - **Billing Wayfinder:** a `billing/Overview`, `billing/Plans`, `BillingBanner`, az `admin/billing/*` oldalak, az `admin/Dashboard` billing-hivatkozása és az `AppSidebar` két billing-eleme a generált függvényeket használja (`@/routes/billing`, `@/routes/admin/billing[/coupons|/prices|/settings]`); a szerver által adott lapozó URL-ek (`prev_page_url`, `next_page_url`) változatlanok. Más modulok keménykódolt oldalsáv-hivatkozásai (`/app/pos/closings`, `/app/cash` stb.) nem részei ennek a PR-nak.
  - **A3:** `scripts/check-private-api-concealment.sh` (+ bats): a `docker/ci/run.sh` `frontend` lépésének végén (a build után) a `public/build` nem tartalmazhat `api/private` és `invoicing.private-api` szöveget; hiányzó vagy üres `public/build` hiba. **A terv feltevése téves volt**: a Wayfinder a generált fájlokba (`resources/js/routes/private-api`, `resources/js/actions/…/PrivateApiController.ts`) beírja a privát útvonalakat, és nem tud kizárni; ezek gitignore-ban vannak és nem kerülnek az image-be, ezért az ellenőrzés az image-be kerülő `public/build`-re fut (az importált privát függvény a bundle-be kerülne és megbukna). A shellcheck-lista bővült. Terv és Invoicing `details.md` javítva.
  - **Elavult docs:** `docs/private-invoicing-api-design.md` állapotsora („kód nincs”), a Wayfinder-kizárás „ellenőrizendő” pontjai; `docs/modules/Billing/details.md` („Wayfinder külön PR”).
- Szerződésváltozás: nincs (Core, Billing és Invoicing `Contracts`, események, útvonalak, jogosultságok, flagek, táblák, throttle-értékek változatlanok; csak frontend, teszt, CI-szkript és docs). NAV-hívás nincs.
- Kipróbálva (Docker, helyben): `vue-tsc --noEmit` hibátlan a generált Wayfinder-függvényekkel; `vp check --fix` tiszta; `npm run build` lefutott, utána `scripts/check-private-api-concealment.sh` zöld (a build tiszta); a generált fájlokon az ellenőrzés piros (igazolja a fenti megállapítást); shellcheck és bats (8 teszt) zöld; `ft:i18n:check` (2353 kulcs); `check-agents-size.sh` (gyökér 30087 / 32768 bájt); Pint a módosított teszteken; PHPUnit: `NotificationCenterPageTest` (13) és `AuditLogPageTest` (az új DST-teszttel) zöld.
- Nincs kipróbálva: böngészős végigjátszás (a lapozás a piszkozat-szűrővel, a Billing oldalak kattintásos működése: a `vue-tsc` és a build igen); a teljes tesztkészlet, a teljes PHPStan és a `compat` (a `CI Gate` futtatja); az új CI-lépés a GitHub futtatóján.
- Következő: `CI Gate` és merge (orchestrátor); a többi modul keménykódolt oldalsáv-URL-jei Wayfinderre (külön, ha kell); a csengő-számláló gyorsítótárazása, ha a `COUNT` mérhető terhelés lesz.

### 2026-12-07, Claude, Import I5 (visszavonás), I6 (mentett sablonok), I7 (API-felmérés) (`feat/import-i5-i7`)
- Kiindulás: `main` az I4 (#103) után; terv: [`import-module-design.md`](import-module-design.md) (I5–I7), részletek és döntések (D24–D27): [`modules/Import/details.md`](modules/Import/details.md); I7: [`import-api-survey.md`](import-api-survey.md).
- Készült:
  - **I5, Core szerződés:** `ImportTarget::revert(ImportChange, ImportContext): RevertResult`, `ImportChange` (művelet, entitás, korábbi állapot, HMAC-ujjlenyomat), `RevertResult`/`RevertOutcome`, `ImportResult::$change`, `ImportMode::Revert`, `ImportRevertGuard` (`core.import.revert_guards` tag) és az `ImportRevertGuards` összefogó.
  - **I5, célpontok:** Customers (törlés `CustomerDeletion`-nel, módosításnál a módosult mezők visszaírása), Purchasing (új `SupplierDeletion`, a vezérlő is ezt használja; `PurchaseReferenceGuard`), Catalog (`ProductDeletion`, `ProductWriter::restore`, teljes korábbi állapot), Inventory (**ellenmozgás**, negatívba nem megy; `StockReferenceGuard`), Pos (`SaleReferenceGuard`).
  - **I5, Import motor:** `import_run_changes` tábla (a korábbi állapot titkosítva), `import_runs` új oszlopai és állapotai (`reverting`, `reverted`, `partially_reverted`), `RunReverter` (fordított sorrend, soronként tranzakció, újraindítható), `RunWorkflow::revert`, `POST runs/{run}/revert`, `GET runs/{run}/revert-report.csv`, értesítés és audit, `ft:import:prune` a lejárt változásokra, `Run.vue` visszavonás-szakasz. `import.undo` flag (alapból ki) és jogosultság (Tulajdonos, Vezető); a változás-rögzítés csak aktív flagnél történik.
  - **I6:** mentett hozzárendelés-sablonok (`import_templates`, fejléc-alapú feloldás, bérlői, célpontonként legfeljebb 50, `GET/POST templates`, `DELETE templates/{id}`), sablon-választás és mentés a `Run.vue`-n. Profil és profil-feltöltés nincs (D18, minta nélkül nem készül); az `AJT`/`KAH` ÁFA-jelölés **nincs** hozzárendelve.
  - **I7:** csak felmérés (`docs/import-api-survey.md`): Billingo v3 (ígéretes, nem igazolt részletekkel), Számlázz.hu Agent (törzsadat-lekérdezést nem találtunk). Kód nincs.
- Szerződésváltozás: Core `Contracts\Import` bővült (lásd fent, az `ImportTarget` új metódusa **breaking** minden célpontra: Customers, Catalog, Inventory, Purchasing megvalósítja); új jogosultság és flag `import.undo`; új táblák (`import_run_changes`, `import_templates`) és oszlopok (`import_runs`), mind bővítő migráció; új audit-események (`import.run.revert_started|reverted|revert_failed`, `import.template.saved|deleted`); új publikus szolgáltatás a Purchasingban (`SupplierDeletion`); `ProductWriter::restore`; új route-ok. Throttle-érték és NAV-hívás nem változott.
- Kipróbálva (Docker, helyben): `modules/Import` + `modules/Core/tests/Import`: 317 teszt zöld egy teljes futásban (az egyetlen hiba, a hivatkozás-őrök tesztje tenant-kontextus nélkül, javítva, `modules/Core/tests/Import` újrafuttatva: 10 zöld); a merge után (`origin/main`) célzottan `modules/Customers`, `modules/Purchasing`, `modules/Catalog/tests/Import`, `modules/Inventory/tests/Import`, `modules/Pos`, az `ImportRevertFlowTest` (12 teszt), az `ImportTemplatesFlowTest` és `modules/Import/tests/Authorization` (`import.undo` a jogosultsági mátrixban): 343 teszt zöld (1695 assertion); Pint (érintett fájlok), `ft:i18n:check` (2139 kulcs, en+hu), `scripts/check-agents-size.sh` (gyökér 30087 / 32768 bájt), `vp check` (hiba nélkül), PHPStan az érintett modulfájlokon (39 fájl, hiba nélkül).
- QA-javítások (független QA, nincs kritikus hiba): (M1) az elakadt `reverting` futást az `isStalled()` jelzi, a `POST runs/{run}/resume` (`import.undo` jogosultsággal) a függő változásokon idempotensen folytatja (`import.run.revert_resumed` audit); (M2) a `Run.vue` lekérdezése a `revert` propot is frissíti; (M3) a termék visszavonása végleges törlés, csak hivatkozás nélküli rekordra: D12 eltérésként rögzítve a `import-module-design.md`-ben és a tervben, soft delete bevezetésekor felülvizsgálandó; (m1) a `SaleReferenceGuard` a visszáru-sorokat (`pos_return_lines.product_id`) is nézi; (m2, m3) a sablonnév levágva és nem lehet üres, az egyediségi ütközés nem 500-as hiba; (m4) a `revert.available` és a `revert` engedélyezése azonos feltétel, dokumentálva; (m6) `details.md` pontosítva (`canRevert()` a `failed`/`cancelled` állapotot is engedi, nincs visszavonható sor: 422, minden sor kimarad: `partially_reverted`); (m7) új tesztek: beszállító-módosítás visszavonása, ügyfél `key_conflict`, termék `key_conflict` és `previous_value_invalid`, visszáru-sor őr, elakadt visszavonás folytatása, sablonnév. Az m5 (holt ág) nem azonosítható egyértelműen, nem változott. Kipróbálva: `ImportRevertFlowTest` és `ImportTemplatesFlowTest` zöld, `vp check`, `vue-tsc` (generált Wayfinder-útvonalakkal), PHPStan az összes módosított fájlon, Pint, `ft:i18n:check`.
- Javítás a CI-n (06b9c9e): a `SpreadsheetFile` memóriaőre az abszolút `memory_get_usage(true)` helyett a beolvasás kezdetéhez mért növekedést vizsgálja (a teljes suite folyamata már nagy volt, a `SpreadsheetReadingTest` esetei `spreadsheet_too_large` hibával buktak); új teszt mindkét irányra (nagy baseline mellett a kis fájl átmegy, olvasás közbeni nagy növekedés elutasítva). Más abszolút memória-őr nincs a kódban.
- Nincs kipróbálva: böngészős végigjátszás (a `vue-tsc` a generált Wayfinder-útvonalakkal helyben lefutott, hibátlan); nagy futás (10 000+ változás) visszavonásának ideje; a teljes tesztkészlet, a teljes PHPStan és a `compat` (a GitHub `CI Gate` futtatja); valódi ügyfélfájl; a Billingo és Számlázz.hu API tényleges viselkedése (csak felmérés).
- Következő: `CI Gate` és merge (orchestrátor); az `import.undo` flag bekapcsolása a pilotnál; mintafájlok a további profilokhoz; I7 hivatalos dokumentáció- és tesztfiókos ellenőrzés a döntés előtt.


### 2026-12-07, Claude, ReceiptData: valódi sandbox-próba eredménye és a #105 QA alacsony tételei (`fix/enyugta-sandbox-results`)
- Kiindulás: `main` (`656769a`, #105 után). Részletek: [`modules/ReceiptData/details.md`](modules/ReceiptData/details.md) „Sandbox-próba eredménye (2026-12-06/07)”, modul-napló: [`modules/ReceiptData/handoff-log.md`](modules/ReceiptData/handoff-log.md).
- Rögzítve (a felhasználó valódi sandbox-hívásai a `656769a` kódjával; én NAV-hívást nem végeztem, titkot nem olvastam): a hitelesítés és a referenciaadat (ÁFA-kategóriák `0%`, `5%`, `18%`, `27%`, `Alanyi adómentes`, `Egyéb`; szoftver `Vendolum`), a `receipt/create` elfogadás (`<adószám 8>_<YYYYMMDD>_<n>`) és a `receipt/list` egyeztetés; a `total` tűrése 0 (±1 → `EPGP9001`; `total` = eladás + módosító, a módosító negatív is lehet, az eladás − módosító elutasított); a nullás kategóriasor elfogadott (a kód változatlanul beküldi); `FT-000001` és `A/2026/000001` elfogadott; `99%` kategória `EPGP0017`; a `requestId` UUID (`Str::uuid()` megfelel). A tervben (`docs/fountaintrade-plan.md`, eNyugta mérföldkő és 5a. sor) a sandbox-beküldés megvalósultként (flag mögött, éles nélkül) szerepel.
- Nem igazolható a sandboxban, nyitva marad: az 5 forintos készpénz-kerekítés (a kód a bizonylat bruttóját küldi; könyvelői kérdés), a módosító bizonylat napja (a NAV mindkettőt elfogadja), az Áfa tv. szerinti tételenkénti kerekítés (POS oldal).
- Kód (a #105 QA alacsony tételei): (1) `NavReceiptClient`: a `/receipt/list` `totalAmount` szigorú, lebegőpont nélküli egész összegként hasonlítódik (`N`, `N.0`, `N.00`; más alak nem egyezik, `conflict`); (2) a `create` és a `list` csak `ConnectionException` (`connection`) és `HttpClientException` (`request_failed` / `list_unavailable`) esetén ad ismeretlen/ideiglenes kimenetet, a programhiba továbbmegy (a futtató `internal_error`-ként, egyeztetéssel ütemez újra); (3) `ReceiptSubmissionRunner::LEASE_SECONDS` 120 → 300 (a legrosszabb kísérlet ≈ 120 s); (4) a kézi újrapróbálás megőrzi az eredeti `--open-day` engedélyt: új `receipt_data_submissions.allow_open_day` oszlop (bővítő migráció, alapérték `false`); (5) `Settings.vue` `knownErrorCodes` és `error_codes` hu+en: `EPGP0010`, `EPGP9000`, `http_404`, `http_503`, `request_failed`, `list_unavailable` (az `EPGP0017` és `EPGP9001` már szerepelt).
- Szerződésváltozás: nincs (a `Contracts` nem változott; új oszlop csak a ReceiptData saját táblájában). Core, Invoicing, POS, `ModuleBoundaries.php`, throttle-értékek és függőségek nem változtak; NAV-hívás a tesztekben nincs (`Http::fake`).
- Kipróbálva (Docker, helyben): Pint; `modules/ReceiptData/tests` 90 teszt zöld (új: szigorú összeg-elemzés, `request_failed`, programhiba továbbmegy `create`/`list`, `--open-day` megőrzése újrapróbálásnál, bérlet 300 s); PHPStan a modulra, `ft:i18n:check`, `check-agents-size` (eredmény a PR-en).
- Nincs kipróbálva: teljes tesztkészlet, `compat` és teljes PHPStan (a `CI Gate` futtatja); `vp check` eredménye a PR-en; új sandbox-hívás a módosított kóddal.
- Következő: `CI Gate` és merge (orchestrátor); könyvelői válasz az 5 forintos kerekítésről; `/receipt/modify` és `/receipt/invalidate`; sorszámhézag-jelzés; éles NAV csak külön tulajdonosi döntéssel.
### 2026-12-07, Claude, Billing B2–B5: árjegyzék, kuponok, próba, türelmi idő és csak olvasható mód (`feat/billing-b2-b5`)
- Kiindulás: `main` a Billing B1 (#102) után; terv: [`billing-module-design.md`](billing-module-design.md) 5., 13.2, 14. pont (a szeletszámozás a terv 14. pontja szerint: B2 árjegyzék, B3 kuponok, B4 próba, B5 türelmi idő és csak olvasható mód). Részletek és döntések: [`modules/Billing/details.md`](modules/Billing/details.md) „B2–B5” szakasz, napló: [`modules/Billing/handoff-log.md`](modules/Billing/handoff-log.md).
- Készült (egy PR, szeletenként commit; a B4 és B5 a közös állapotgép miatt egy commitban):
  - **B1 QA-javítások:** a múltbeli `comped_until` elutasítása auditált, ismeretlen csomag az űrlapon 422, a terv B1 sora a `billing_mode` modellhez igazítva, `docs/audit.md` névtér-javítás.
  - **B2:** `billing_prices` (verziózott), `PriceCalculator`, `PublicPriceCatalog`, admin árverzió-piszkozat, csomagválasztó `/app/billing/plans`, `ft:billing:prices:seed` (deploy expand lépés, explicit éves árak).
  - **B3:** `plan_grant` kuponok és Barát kódok (hash, egyszeri megjelenítés + CSV), `CouponRedemption`, Tulajdonos-jogosultság `billing.subscription.manage`, `billing-coupons` rate limit, egységes elutasítás, „Barát regisztráció engedélyezve” kapcsoló, admin oldalak.
  - **B4:** `billing.trial`: 14 napos Üzlet próba `TenantCreated`-re, `billing_trial_claims` (kulcsos HMAC, `BILLING_IDENTITY_KEY`), óránkénti `ft:billing:lifecycle:run`, tulajdonosi értesítések, tenant sáv (`billing_banner`).
  - **B5:** türelmi idő (7 nap), `suspended`/`past_due` átmenetek, admin felfüggesztés/visszaaktiválás, `billing.enforcement`; **SZ1 a Core-ban** (`TenantAccess`, `TenantOwners`, `core_tenant_access_modes`, `tenant` middleware érvényesítés), külön commitokban.
- Szerződésváltozás: **Core** (additív): `Contracts\Tenancy\TenantAccess`, `TenantAccessMode`, `TenantOwners`, `Events\TenantAccessModeChanged`, új tábla; a `tenant` middleware viselkedése a `billing.enforcement` mögött. **Billing** (additív): `PublicPriceCatalog` és társai, `CouponRedemption`/`CouponRejected`, `SubscriptionAdministration::suspend/reactivate`, új `SubscriptionStatus`/`BillingMode` értékek, `SubscriptionData` új záró mezői. Új jogosultság `billing.subscription.manage` (csak Tulajdonos), új flagek `billing.coupons`, `billing.trial`, `billing.enforcement`, új limiter `billing-coupons`; meglévő throttle-érték nem változott; új env: `BILLING_IDENTITY_KEY`.
- Döntések: a lejárt próba/comped azonnal `suspended` (nincs külön `expired`); csak `plan_grant` kupon, minden kód egyszer használható; a százalékos/fix kupon B7/B8; a POS offline 72 órás kivétel nincs (nincs offline szinkron végpont); a hozzáférési módot a Billing mindig rögzíti, az érvényesítés a flag mögött van.
- Kipróbálva (Docker, helyben): Pint, `ft:i18n:check`, AGENTS-méret, PHPStan (`modules/Billing`, `modules/Core`, tiszta); `vp check --fix` tiszta; PHPUnit: `modules/Billing/tests` 183 teszt zöld (árjegyzék, kuponok, próba, türelmi idő, állapotgép, admin, jogosultság-mátrix, bérlő-elkülönítés) és a Core `TenantAccessTest`/`TenantSelectionTest` zöld.
- Nincs kipróbálva: a teljes tesztkészlet, `vue-tsc` és `compat` helyben (a `CI Gate` futtatja); böngészős végigjátszás (banner, kupon- és admin oldalak, CSV-letöltés); valódi levelek/értesítések éles nyelven; fizetési szolgáltató és webhook (B6+); a POS offline szinkron kivétele.
- Következő: B6 (fizetési absztrakció, Fake adapter, webhook; a `failPayment`/`recoverPayment` ezt várja); `BILLING_IDENTITY_KEY` felvétele a pilot telepítésbe a `billing.trial` bekapcsolása előtt; Wayfinder-függvények az új Vue-oldalakon; az értesítések nyelve a Tulajdonosé legyen.

### 2026-12-06, Claude, ReceiptData: NAV eNyugta beküldés a sandboxba (`feat/nav-enyugta-submission`)
- Kiindulás: `main` (`75b1672`, #102 után). A `docs/modules/ReceiptData/details.md` és a napló nyitott pontjai: beküldő, 5 forintos kerekítés, a `total` tűrése, Áfa tv. kerekítés. Részletek: [`modules/ReceiptData/details.md`](modules/ReceiptData/details.md) („Beküldés a NAV sandboxba”), napló: [`modules/ReceiptData/handoff-log.md`](modules/ReceiptData/handoff-log.md).
- Készült: `receipt-data.enyugta-submission` flag mögött (alapból ki) napi nyugtaadat-beküldés **csak a NAV sandboxba**: `BuildReceiptDataReport` (NAV-kategória szerinti összevonás, `N.00`, pontos `total`, kezdő sorszám a POS `FT-` sorszámokból, csak lezárt nap), `NavReceiptClient` (`/receipt/create`, `/receipt/list`; kimenet-osztályozás elfogadva / elutasítva / ideiglenes / ismeretlen), idempotens `receipt_data_submissions` sor naponként (új tábla, bővítő migráció), sorfeladat atomi foglalással, 6 kísérletes újrapróbálás, **ismeretlen kimenetel után egyeztetés a `/receipt/list`-tel az újraküldés előtt**, állapotkövetés és kézi újrapróbálás a beállítási oldalon (hu+en), `ft:receipt-data:submit` (kézi sandbox-próba, `--dry-run`) és `ft:receipt-data:process-due` parancs, kimenő hívás csak a `bv-receipt-if.enyugta.nav.gov.hu` hosztra (`NavReceiptEndpoint`, az auth és a referenciaadat-hívásokra is).
- Döntések: bruttó = a bizonylat értéke (nem az 5 Ft-ra kerekített fizetés); `total` tűrése 0; a beküldés nem számol ÁFÁ-t (a törvény szerinti kerekítés a POS oldala marad, nem igazolt); egy tárgynap egy adatszolgáltatás; elfogadott nap megváltozott adattal blokkol (`/receipt/modify` nincs).
- Szerződésváltozás (additív, csak a ReceiptData-ban): új `Contracts\ReceiptDataSubmissions`, `ReceiptSubmissionData`, `ReceiptSubmissionStatus`, `ReceiptSubmissionBlocked`; `ReceiptDataPreview` új záró, alapértékes `startSerialNumber` mező; az előnézet blokkolói közül az `issuing_software_registration` megszűnt, a `receipt_serial_mapping` / `modifying_document_serials` csak tényleges sorszámhiánynál jelenik meg; új flag, tábla, útvonalak (`throttle:nav-sandbox`), parancsok. Core, Invoicing, POS, `ModuleBoundaries.php`, throttle-értékek és függőségek nem változtak.
- Kipróbálva (Docker, helyben): Pint; `modules/ReceiptData/tests` 73 teszt zöld az első teljes futásban (a 3 hiba javítva: `/receipt/list` XML névtér-hiba, elutasítás utáni „bizonytalan” jelző, tesztidő), a javítás utáni célzott futás (`NavReceiptClientTest`, `ReceiptSubmissionTest`, `ReceiptDataModuleTest`) 48 teszt zöld; minden NAV-hívás `Http::fake`.
- Nincs kipróbálva: valódi NAV sandbox-hívás (a hozzáférést a felhasználó adja; lépések a `details.md`-ben), PHPStan/phpat, `vp check`/`vue-tsc`, teljes tesztkészlet és `compat` (a `CI Gate` futtatja); böngészős végigjátszás; a NAV tényleges tűrése és kerekítési viselkedése; sorfeladat-worker éles futása.
- Következő: a kézi sandbox-próba eredményének rögzítése (tűrés, kerekítés, sorszámformátum); `/receipt/modify` és `/receipt/invalidate`; sorszámhézag-jelzés; éles NAV csak külön tulajdonosi döntéssel.
### 2026-12-06, Claude, Import I4: profil-motor, JutaSoft és Axel Pro profil (`feat/import-i4-profiles-jutasoft-axelpro`)
- Kiindulás: `main` a #98 (I2 XLSX/XLS olvasó) és #99 (Catalog vonalkód/ár/ÁFA) után; terv: [`import-module-design.md`](import-module-design.md) (I4, 6.2, D18). Részletek és döntések (P1–P10): [`modules/Import/details.md`](modules/Import/details.md) „Profilok”; modul-napló: [`modules/Import/handoff-log.md`](modules/Import/handoff-log.md).
- Készült:
  - **Profil-motor** (`modules/Import/src/Profiles/`, `modules/Import/profiles/*.json`): szigorú betöltő (`ProfileLoader`; a hibás profilt a lusta betöltés naplózza és kihagyja, az Import oldalai tovább működnek, a CI profil-tesztje megfogja), ujjlenyomat-alapú felismerés fejlécből (`ProfileDetector`/`ProfileAdvisor`, felajánlás megerősítéssel), sorszabályok a nyers cellákon (összesítő, helyőrző, pénznem), rekordszabályok az épített rekordon (rövid vonalkód eldobása, nulla mennyiség kihagyása, ÁFA-levezetés), `leading_zero_lengths`. A profil nem mellékcsatorna: a hozzárendelés szerkeszthető, a célpont ugyanazokat az ellenőrzéseket futtatja.
  - **Két profil**, termék- és induló készlet-célpontra: `jutasoft_stock_list` (XLSX; előszó-sorok, fejléc a 10. sorban, összesítő sorok, bruttó `Egys.ár`, nettó `Besz.ár`, bizomány nem importálódik, `AJT`/`KAH` változatlanul `unknown_vat_rate`) és `axelpro_product_export` (XLS/XLSX, `Munka2` lap, ÁFA a bruttó/nettó hányadosból, vonalkód-azonosító üres cikkszámnál, csak HUF).
  - **Pénzügyi szabály:** `VatDerivation` lebegőpont nélkül (skálázott egészek), jelöltek 27/18/5, tűrés 1 pénzegység; eltérés `vat_ratio_mismatch` sorhiba, két nulla ár `vat_rate_underivable` figyelmeztetés.
  - **Futás és felület:** `import_runs.profile` és `profile_version` (bővítő migráció), profil a `mapping_hash`-ben, `profile_mismatch`/`profile_unavailable`/`profile_outdated`; kimaradt sorok számlálója a `file_issues`-ban (nem hiba); `Index.vue`: profilválasztó a feltöltésnél; `Run.vue`: profilválasztó, felismert profil felajánlása, eltérés-figyelmeztetés; hu+en.
  - **Inventory `StockImportTarget` (additív):** `barcode` mező, a cikkszám már nem önmagában kötelező, természetes kulcs `(barcode, location)`, új `default_location` opció (a raktár feltöltési paraméter, nem oszlop); `ProductCatalog::findByBarcode`-ot használja.
- QA-javítások (független QA, nincs blokkoló; a P5 „soha nem találgat” irányadó): (1) a `vat_rate_ambiguous` **sorhiba** (a több kulcshoz is illő ár nem kerülhet ÁFA nélkül be; a nulla–nulla ár továbbra is csak figyelmeztetés); (2) a betöltő ellenőrzi a célpont-opció értékét a deklarált értékekkel, a `leading_zero_lengths` mezőit a hozzárendelt mezőkkel, és a levezetett mező nem lehet oszlopból hozzárendelt; az `ImportProfile::declaredBy()` a valódi célpont mezőihez és opcióihoz köti a profilt (feltöltés, mentés, feldolgozás); (3) a hibás profilfájl naplózva kimarad (nem 500), az `assertValid()` és a profil-tesztek a CI-ben megfogják; (4) ismétlődő opcióérték/-kulcs `InvalidProfile`, a verzió felső korlátja 65 535; (5) a feltöltő a fájl formátumához illő profilokat kínálja, a `profile_*` hibák a `profile` mező alatt jelennek meg; (6) új `import_runs.rows_profile_skipped` számláló és összegzés-kártya; (7) az Inventory `details.md` backslash-javítás.
- Szerződésváltozás: Core szerződés, jogosultság, feature flag, throttle és audit-esemény **nem** változott (a `import.run.started` audit új opcionális `profile` és `profile_version` kontextust visz); Inventory `StockImportTarget` additív bővítés (fent); Import: új migráció, profilfájlok; NAV hívás nincs.
- Kipróbálva (Docker, helyben): `ImportProfilesFlowTest` (13, a két program mintaszerkezetével: profil-felismerés, termék- és készletimport JutaSoft XLSX-ből és Axel Pro XLS-ből, szerkesztett hozzárendelés, eltérő/elavult profil, bérlő-elkülönítés, audit), a profil egységtesztjei (`VatDerivationTest`, `ProfileLoaderTest`, `ProfileRuntimeTest`, `ProfileDetectorTest`), `StockImportTargetTest` (29, az új vonalkód- és raktár-esetekkel), `ci lint` (Pint, composer, i18n), PHPStan + phpat; 5000 soros mérés (`ImportProfilesPerformanceTest`, alapból kihagyva): JutaSoft XLSX ellenőrzés 76,9 s + írás 109,4 s, Axel Pro XLS 71,2 s + 118,4 s, profil nélküli CSV 73,3 s + 103,2 s (190–196 MB csúcs; a profil rétege nem látszik, a mérés alatt PHPStan is futott).
- Nincs kipróbálva: **valódi ügyfélfájl** (a profilok a tulajdonostól kapott szerkezetleírásra és szintetikus fixture-ökre épülnek); böngészős végigjátszás; a teljes tesztkészlet és a `compat` helyben (a GitHub `CI Gate` futtatja); az `AJT`/`KAH` ÁFA-jelölés megfeleltetése (nincs találgatva, sorhiba); nem HUF pénznem; CSV export profillal.
- Következő: `CI Gate` és merge (orchestrátor); az első valódi JutaSoft/Axel Pro fájllal a profilok finomítása (`version` emelés); `AJT`/`KAH` döntés a tulajdonostól; további profilok (I6); profilfeltöltő felület (D18, Admin 2.3 után).


### 2026-12-06, Claude, Billing B1: modulváz, előfizetés-életciklus alapja, entitlement-leképezés (`feat/billing-b1`)
- Kiindulás: `main` (`410a701`); a [`billing-module-design.md`](billing-module-design.md) 14. pontja szerinti első szelet. Részletek: [`modules/Billing/details.md`](modules/Billing/details.md), napló: [`modules/Billing/handoff-log.md`](modules/Billing/handoff-log.md).
- Készült: új `modules/Billing` modul (`billing.subscriptions` flag, alapból ki): két bővítő migráció (`billing_subscriptions`, `billing_subscription_events`), táblázatvezérelt állapotgép (`active`/`canceled`), `SubscriptionManager`, az `Entitlements`-hez csak commit után, idempotensen kapcsolódó `SubscriptionEntitlementSync`, drift-jelzés, platform-admin felület (`/admin/billing`, `platform` + `platform.2fa`, indoklás kötelező), bérlői csak olvasható áttekintés (`/app/billing`, `billing.subscription.view`), audit, Core jogosultság- és audit-címkék hu+en, `ft-billing` skill.
- Szerződésváltozás (additív, új modul-szerződések): `SubscriptionSummary`, `SubscriptionAdministration`, `SubscriptionData`, `SubscriptionStatus`, `BillingMode`, `InvalidSubscriptionTransition`, `SubscriptionTenantNotFound`; események `SubscriptionGranted`, `SubscriptionCanceled`. Core, Invoicing, `Contracts`, `ModuleBoundaries.php`, throttle-értékek és függőségek nem változtak; NAV- és Stripe-hívás nincs.
- Döntések: a szolgáltató-absztrakció, a fake provider és a webhook a terv szerint B6, ezért nincsenek; a lemondás nem szűkíti a jogosultságot (B5); a `comped_until` csak adat.
- Kipróbálva (Docker, helyben): Pint, PHPStan + phpat, `ft:i18n:check`, AGENTS-méret tiszta; PHPUnit (`modules/Billing/tests`, Core Authorization és I18n, FeatureFlags, `tests/Unit`) 333 teszt zöld; `vite build` zöld; `vp check` és `vue-tsc` eredménye a PR-en.
- Nincs kipróbálva: teljes tesztkészlet és `compat` (a `CI Gate` futtatja); böngészős végigjátszás; Stripe; comped lejárat ütemezése.
- Következő: `CI Gate`; B2 árjegyzék, B3 kuponok és Barát kódok, B4 próbaidő, B5 türelmi idő és csak olvasható mód, B6 fizetési absztrakció.
### 2026-12-06, Claude, CI: kapcsolható futtató (`chore/ci-switchable-runner`)
- Kiindulás: `main` (#98 után). Cél: a CI futtatója kód és PR nélkül váltható a self-hosted Docker runner és a GitHub-hosted (`ubuntu-latest`) között, mert a tulajdonos ideiglenesen a GitHub ingyenes perceit (~3000) használná. Leírás: [`ci-runners.md`](ci-runners.md).
- Készült:
  - Minden job (`lint`, `static`, `tests`, `frontend`, `deploy`, `compat`, `CI Gate`) `runs-on` értéke: `${{ fromJSON(vars.CI_RUNS_ON || '["self-hosted","linux","fountaintrade"]') }}`. Változó nélkül (alapértelmezés) a self-hosted futtató marad. Váltás: `gh variable set CI_RUNS_ON --body '["ubuntu-latest"]'`, vissza: `gh variable delete CI_RUNS_ON`.
  - Új összetett action: `.github/actions/ci-image` (self-hosted: `docker compose build ci`, mint eddig; hosted: `docker/setup-buildx-action@v4` + `docker/build-push-action@v7`, `type=gha` réteg-gyorsítótár, a `lint` job írja vissza, a többi csak olvassa; az image a job `APP_IMAGE` címkéjével töltődik be, a `docker compose run` ezt használja). A `Clean up` lépés csak self-hosted módban fut (`runner.environment`).
  - A `CI Gate` logikája, a jobnevek (kötelező ellenőrzések), a `concurrency`, a `permissions: contents: read` és a `persist-credentials: false` változatlan; új titok nincs. A `docker/ci/run.sh` és a `compose.yaml` változatlan. A gyökér `AGENTS.md` nem változott.
- Szerződésváltozás: nincs.
- Kipróbálva: `actionlint` 1.7.12 (`rhysd/actionlint`) hibátlan, negatív kontrollal (a kifejezés szintaxisát ellenőrzi: az elrontott függvénynevet jelzi; a változó értékét nem, a `fromJSON`-ba kerülő érvénytelen JSON futásidejű hiba); a PR saját CI-ja a változó nélkül, self-hosted módban (állapot a PR-en). **GitHub-hosted mód éles próbája:** eldobható próbaágon (alapértelmezés `["ubuntu-latest"]`, draft PR #100, utána bezárva és az ág törölve; a tár változóját nem állítottam) két futás zöld volt, a másodikban a `compat` próba is lefutott (`FT_COMPAT_FORCE=1`): hideg gyorsítótárral 25, meleg gyorsítótárral 16 számlázott perc futásonként (részletes táblázat: `ci-runners.md`), ez ~150–200 futás 3000 percből.
- Nincs kipróbálva: a hosted mód tényleges bekapcsolása a `CI_RUNS_ON` repo-változóval (azt az orchestrátor állítja a merge után; a próbaág ugyanazt a kifejezést a beégetett alapértékkel használta); Docker Hub letöltési korlát (`toomanyrequests`) hosted módban nagyobb terhelésnél; a tag-futás (`v*`) hosted módban; a gyorsítótár viselkedése a `main` push-futás után a PR-okon (a PR-ok onnan olvasnak).
- Következő: a `CI_RUNS_ON` beállítása a merge után; ha a percek szűkülnek, Composer/npm gyorsítótár és a `compat` futtatása csak migrációváltozásnál (már most kimarad); visszatéréskor `gh variable delete CI_RUNS_ON`.

### 2026-12-06, Claude, Catalog: vonalkód, mértékegység, ár és ÁFA (`feat/catalog-barcode-price-vat-fields`)
- Kiindulás: `main` (`b438a23`, a #95 termék-import után); az I4 (JutaSoft, Axel Pro profilok) előfeltétele. Részletes napló: [`modules/Catalog/handoff-log.md`](modules/Catalog/handoff-log.md); döntések (K1–K8): [`modules/Catalog/details.md`](modules/Catalog/details.md). A profilok maguk nem részei.
- Készült (Catalog, minden új oszlop nullable, bővítő migráció):
  - **Vonalkód:** új `catalog_product_barcodes` tábla (egy termék több kódja, egy elsődleges), kanonikus számjegy-érték (vezető nullák megmaradnak, `.0` lebegőpontos maradék levágva), egyedi `(tenant_id, barcode_key)` kulcs GTIN-kitöltéssel (UPC-A = nullával kezdődő EAN-13), GS1 ellenőrzőszám csak figyelmeztetés. Új tábla: **backfill nincs**.
  - **Mértékegység:** `unit` (szabad szöveg, beépített alapértékekre normalizálva, `Contracts\ProductUnit`, hu+en); a bérlői, kezelhető lista nincs bevezetve (nincs ilyen fogalom a Core-ban/Invoicingban; K2).
  - **Ár és ÁFA:** `sale_price_net/gross`, `purchase_price_net` (a pénznem legkisebb egysége, `price_currency`), `vat_rate_code` a Core `VatRateResolver` kulcsaival (27/18/5/0, AAM, TAM); a hiányzó párt a Core `VatCalculator` számolja; nettó–bruttó eltérés `max(1 főegység, 0,5%)` fölött `price_vat_mismatch`; HUF egész forintra kerekítve.
  - **Írás és szabály:** `ProductWriter`, `ProductRules`, `ProductInputNormalizer` bővítve; közös `ProductAttributeChecks`/`ProductPricing` az űrlapnak és az importnak; hiányzó kulcs = változatlan (a régi PUT-kliens nem töröl); űrlap (`Products.vue`) és JSON hu+en; `findByBarcode`.
  - **Import:** a `ProductImportTarget` mezői: `barcode`, `secondary_barcodes`, `unit`, `sale_price_net`, `sale_price_gross`, `purchase_price_net`, `vat_rate` (szöveges ÁFA: `27%`, `AAM`, `TAM`, ...); sorhibák `invalid_barcode`, `duplicate_barcode`, `duplicate_barcode_in_file`, `negative_price`, `invalid_price`, `unknown_vat_rate`, `price_vat_mismatch`; figyelmeztetés `barcode_checksum`; új opció `sku_from_barcode`.
- Szerződésváltozás (additív): Catalog `ProductCatalog::findByBarcode`; `ProductData` új, alapértékes záró mezői (`unit`, `primaryBarcode`, `secondaryBarcodes`, `salePriceNet`, `salePriceGross`, `purchasePriceNet`, `vatRateCode`, `vatRateBasisPoints`, `vatTreatment`); új `Contracts\ProductUnit`; két új migráció. Core szerződés, jogosultság, entitlement (`products` korlát), audit-események és throttle-értékek nem változtak; NAV hívás nincs.
- QA-javítások (független QA): (1) a `ProductCatalog` és az Inventory `StockLedger` kötése `scoped` (singletonban az előző bérlő ÁFA-kulcsa/pénzneme szivároghatott workerben), regressziós teszt; (2) a `completeSale` nem ír át nettó/bruttó párt, ha a sor egyik eladási árat sem adja (csak beszerzési ár vagy ÁFA), K5/K6 rögzítve, tesztek; (3) a lebegőpontos vonalkód `invalid_barcode` hibát ad csendes null helyett; a `naturalKeys()` viselkedése a `details.md` K9-ben (új kódba nem kerül magyarázó megjegyzés). `AJT`: továbbra sincs leképezés.
- Tudatos döntések: (1) az `AJT` és a `KAH` ÁFA-státusz jelentése nem ismert: nincs leképezés, `unknown_vat_rate` hiba, amíg a tulajdonos nem erősíti meg; (2) nincs csendes ÁFA-kulcs-következtetés a hányadosból (Axel Pro): nettó+bruttó pár ÁFA nélkül változatlanul tárolódik; (3) az üres/csupa nulla placeholder sorok szűrése a profil dolga (a 0 ár érvényes); (4) a duplikált vonalkód a fájlban előnézetben/próbafuttatásban memóriában, élesben az egyedi index jelzi.
- Kipróbálva (Docker, helyben): lásd a Catalog-napló és a PR leírás pontos eredményeit (Pint, PHPStan + phpat, i18n, frontend, Catalog + Import PHPUnit).
- Nincs kipróbálva: a teljes tesztkészlet és a `compat` helyben (a GitHub `CI Gate` futtatja); böngészős végigjátszás; valódi JutaSoft/Axel Pro mintafájl; 100 000 soros terhelés (a vonalkód-keresés indexelt, nincs mérve); XLSX.
- Következő: `CI Gate`; I4 profilok (JutaSoft, Axel Pro: `AJT`/`KAH` jelentése, hányados-alapú ÁFA, placeholder sorok), a bérlői mértékegység-lista, ár-audit/ártörténet, címke- és vonalkód-generálás (Labels).

### 2026-12-06, Claude, I2: XLSX és XLS olvasó (`feat/import-i2-xlsx-xls-reader`)
- Kiindulás: `main` (az I1 #92 után), a [`import-module-design.md`](import-module-design.md) 8.4, D7 és I2 pontja szerint. Részletek: [`docs/modules/Import/details.md`](modules/Import/details.md), napló: [`docs/modules/Import/handoff-log.md`](modules/Import/handoff-log.md).
- Készült:
  - **D7 (könyvtár):** `phpoffice/phpspreadsheet` `~5.12.0` (zárolva 5.12.0), MIT, PHP ^8.2 (a 8.5-ön fut), `composer audit` tiszta; új tranzitív csomagok: `composer/pcre`, `maennchen/zipstream-php`, `markbaker/complex`, `markbaker/matrix`, `phpoffice/wmf`. Az `ext-gd`/`ext-zip`/`ext-xmlreader` az image-ben megvan. A `composer.json`-ban `~5.12.0` van, mert a pontos verzió a `composer validate`-en (CI `lint`) elbukik; a pontos verziót a lock rögzíti. A Composer a `composer.lock`-ot újraformázta (a korábbi széles behúzású formátum helyett az alapértelmezettel), ezért nagy a diff; tartalmilag csak az 5 új csomag és két átrendezett modulsor változott.
  - **Olvasó:** `Reading\TabularFile` (közös felület), `SourceRow` (cellák + szám/képlet jelölés + dátumrendszer), `CsvFile` és az új `SpreadsheetFile` valósítja meg; `Services\SourceFiles` választja a formátumot; a `PreviewReader`, `RunProcessor`, `ErrorReport` már ezen át olvas. A munkafüzet ablakos (cellaszám-alapú ablak), csak olvasás (`setReadDataOnly(true)`), a képlet nem értékelődik ki (gyorsítótárazott eredmény + `formula_cell` figyelmeztetés), a lebegőpontos szám cella egész/szöveg alakra normalizálódik, a 11–12 jegyű szám cella szöveg mezőben `possible_lost_leading_zeros` figyelmeztetést kap (nincs kitöltés), a `Decimal` és `Date` mező a szám cellát típusosan értelmezi (pont = tizedesjel; 1900/1904 sorszám → dátum).
  - **Biztonság:** `FileSniffer::workbook()` (XLSX = ZIP + `[Content_Types].xml` + `xl/workbook.xml`; XLS = OLE2 `Workbook`/`Book`; jelszavas és makrós felismerés), `ArchiveGuard` (zip-bomba: bejegyzésszám, méret, összes méret, arány, valódi kicsomagolt bájtok, útvonal-bejárás, titkosított bejegyzés), `OleGuard` (az OLE2 fejléc és láncok ellenőrzése), idő- és memóriaplafon, `max_cells`, rejtett lap nem választható; minden olvasói hiba `ImportRunException` kód.
  - **Felület:** a feltöltő `.xlsx`/`.xls` fájlt is elfogad; a hozzárendelő lépésben lap-választó (csak ha munkafüzet), a kódolás és az elválasztó csak CSV-nél látszik; a lapváltás újra előnézetet és javaslatot ad, és újra-ellenőrzést kér (`mapping_hash`).
  - Új bővítő migráció: `import_runs.sheet`, `import_runs.sheets` (nullable). Új hu/en szövegek (`import::issues.*`).
- Szerződésváltozás: nincs szerződés- és Core-változás. Az Import belső bővítése: `import_runs` két új nullable oszlop; új config-kulcsok (`max_cells`, `archive.*`, `spreadsheet.*`); a `ValueParser::parse()` és a `RecordBuilder::build()` aláírása bővült (modulon belüli); `ColumnMapper::hash()` a CSV-nél azonos hash-t ad (a lap csak munkafüzetnél kerül bele). A throttle-értékek változatlanok, NAV-hívás nincs.
- Tudatos döntések és eltérések: (1) a `setReadDataOnly(true)` miatt a dátum formátumú cella sorszámként látszik az előnézetben (a stílus nincs betöltve); dátum mezőnek hozzárendelve helyes dátum lesz; (2) a terv 8.3 általános „szám cella szöveg mezőben” figyelmeztetése helyett csak a 11–12 jegyű eset kap figyelmeztetést (különben minden irányítószám-sor figyelmeztetne); (3) a PhpSpreadsheet nem streamel, ezért az olvasás ablakos, és a nagy munkafüzet lassabb a CSV-nél; a `max_cells` (5 000 000) és az idő-/memóriaplafon védi a futást; (4) az XLS-hez nincs streamelő alternatíva, ezért mindkét formátum ugyanazzal a könyvtárral megy; (5) a `.xlsm` kiterjesztés `macro_enabled`, a `.xlsb` `unsupported_format`.
- Kipróbálva (Docker, helyben): `modules/Import` teljes tesztkészlete 137 teszt zöld (köztük az új `SpreadsheetReadingTest` 21, `SpreadsheetSecurityTest` 18, `ImportSpreadsheetFlowTest` 21 és a bővített `ValueParserTest`); a fuzz-teszt egy valódi hibát talált (a PhpSpreadsheet OLE-olvasója sérült fejlécnél több GB-ot próbált lefoglalni) → `OleGuard`. A `ci lint`, `ci static`, `ci frontend` eredménye a PR-en.
- Nincs kipróbálva: a valódi Axel Pro `.xls` export (ügyféladat, nincs a tárban; csak a szerkezetét utánzó szintetikus fixture, `BuildsWorkbooks`); jelszóval védett valódi Excel-fájl (csak szintetikus OLE/ZIP jelek); valódi 20 MB-os / 100 000 soros munkafüzet teljesítménye és memóriája; Excelben készült dátum/1904-es fájl (a PhpSpreadsheet-tel írt fixture igen); LibreOffice/Google Sheets exportok; böngészős végigjátszás (a Vue csak build- és típusellenőrzésen); a teljes helyi tesztkészlet és a `compat` (a GitHub `CI Gate` futtatja).
- Biztonsági QA-javítások (független QA az `eb762d2` fején, nincs High/Critical): (L1) az `ArchiveGuard`/`OleGuard` ítélete futásonként egyszer fut, a sikeres ítélet a gyorsítótárban van (`import:archive-verdict:{futás}:{source_sha256}`), így a `GET import.runs.show` nem futtatja újra; (L2) a `possible_lost_leading_zeros` sáv 11–14 jegy (EAN-13, GTIN-14 is), az irányítószám és a rövid számok nem érintettek; (L3) a `Date::setExcelCalendar()` globális állapota korlátként dokumentálva (`details.md`: Octane/RoadRunner alatt nem biztonságos); (L4) célzott `OleGuardTest` (ciklikus FAT- és DIFAT-lánc, hazudó FAT/DIFAT-darabszám, mini-lánc korlát) és `LeadingZeroWarningTest`, `SpreadsheetSecurityTest` gyorsítótár-teszt.
- Következő: `CI Gate`; I3 (sablonok, profilok), I4 (termék-célpont; ott lesz a vonalkód/cikkszám mező), I5; valódi minta kipróbálása a pilotban; a munkafüzet-olvasás mérése nagy fájlon (R3).

### 2026-12-06, Claude, Import I3: beszállító-CSV import (`feat/import-suppliers-csv`)
- Kiindulás: `main` (`b03c88b`, az I1 után); a [`import-module-design.md`](import-module-design.md) 6.2 és I3 szelete, az I1 mintájára. Részletek: [`modules/Purchasing/handoff-log.md`](modules/Purchasing/handoff-log.md), [`modules/Import/handoff-log.md`](modules/Import/handoff-log.md).
- Készült:
  - **Purchasing:** `SupplierWriter` / `SupplierInputNormalizer` / `SupplierRules` (az űrlap és az import közös írási útja és szabályai; a vezérlő és a `Http\Requests` ezeket hívja), `tax_number_key` bővítő migráció + `(tenant_id, tax_number_key)` index, `BackfillSupplierTaxNumberKey` sorfeladat + `ft:purchasing:backfill-supplier-tax-number-key` (`deploy.expand_commands`) + lusta `SupplierTaxKeyRepair`, `SupplierImportTarget` (kulcsok: adószám, majd normalizált név; jelöltek lapozva, `ambiguous_match`), `SupplierCreated`/`SupplierUpdated` opcionális `importRunId`, hu+en fordítás.
  - **Import:** `import.suppliers` flag (alapból ki); az útvonalak és a menü akkor aktívak, ha bármelyik célpont-flag aktív (a termék-PR `import.available` middleware-e; ebben a PR-ben csak a menü `feature` listája és a `module.json` bővült); a célpont-választó a látható célpontokat adja.
  - Dokumentáció: `docs/audit.md` (beszállító- és vevő-audit `import_run_id`), `docs/permissions.md`, modul-összesítő, modul `details.md`/`CHANGELOG`/`AGENTS`.
- Az I1 QA-tanulságai alkalmazva: a név-jelöltek keresése lapozott (nincs csendes vágás, teszt: 50 + 1 jelölt); a folytatás zára és a szigorú kódolás-kezelés a (közös) motorban az I1-ben javítva, a beszállító-célpont erre épül; az `docs/audit.md` bővítve; a Core permission-címkék nem változnak (nincs új jog: `import.run` + `purchasing.manage`).
- Szerződésváltozás: Purchasing `Events\SupplierCreated` és `SupplierUpdated` új, opcionális záró `?int $importRunId = null` paramétere (visszafelé kompatibilis); új, bővítő migráció (`purchasing_suppliers.tax_number_key` + index); új `ft:purchasing:backfill-supplier-tax-number-key` parancs a telepítés expand-lépésében; Import `module.json`: új `import.suppliers` flag. A Core `Contracts`, a `ModuleBoundaries.php` és a throttle-értékek változatlanok.
- Döntések (konzervatív): D22 (kulcs: adószám, majd név; név-egyezésnél a név nem íródik át; `key_conflict` és tartalék kulcs nincs, mert a beszállítónevek ismétlődhetnek és a név kötelező), D23 (flagek célpontonként). Halasztva: beszerzési ár és cikk–beszállító kapcsolat import (nincs ilyen modell), XLSX/XLS, visszavonás.
- Kipróbálva (Docker, helyben): `ci lint` (Pint, composer audit, i18n, AGENTS-méret 30 087 bájt) zöld; PHPStan + phpat zöld; `vp check` és `vue-tsc` zöld (a `vite build` a `ci frontend` első lépése, a formázási hiba javítása előtt lefutott); a Purchasing és Import modulok teljes tesztkészlete (`modules/Purchasing/tests`, `modules/Import/tests`): 135 teszt zöld, benne az új `ImportSuppliersFlowTest` (13), `SupplierTaxNumberKeyTest` (11) és a bővített `PermissionMatrixTest`.
- Nincs kipróbálva: teljes helyi tesztkészlet és `compat` (a `CI Gate` futtatja); böngészős végigjátszás; nagy (100 000 soros) futás; a régi, belső dupla szóközt tartalmazó beszállítónevek név-alapú egyezése (dokumentált korlát).
- Merge a `main`-nel (#95, a termék-célpont után): az ütközéseknél mindkét oldal megmaradt; az `import.available` middleware (`EnsureAnyImportTargetIsActive::ALIAS`), a `readonly string[]` típusú `feature` a #95-é, a `module.json` és a menü mindhárom flaget (`import.customers`, `import.products`, `import.suppliers`) tartalmazza. Az `import.suppliers` flaget csak a beszállító-tesztek kapcsolják be (a közös `prepareImports` nem), hogy a #95 „egyetlen flag sincs bekapcsolva” tesztje változatlanul érvényes maradjon. Az `docs/audit.md` aktora: a futás létrehozója (feltöltő).
- Kipróbálva a merge után: `ci lint` (AGENTS-méret 30 087 bájt), PHPStan + phpat, `ci frontend`, valamint `modules/Import|Purchasing|Catalog/tests` + Core import-szerződési teszt: 255 teszt zöld; a `compat` helyben zöld volt (a CI-s piros a runner megszakadása volt).
- Merge a `main`-nel (#96, az induló készlet célpont után): minden ütközésnél mindkét oldal megmaradt (`docs/audit.md` beszállító-, vevő- és készletmozgás-sor; `docs/permissions.md` és `details.md` négy célpontra; a `details.md` elfogadási sorai 24–27 (beszállító) és 28–32 (készlet); `module.json` négy flag: `import.customers`, `import.products`, `import.suppliers`, `import.stock`; a menü `feature` listája négy kulccsal; modul-összesítő, CHANGELOG, AGENTS). A tesztsegédek (`InteractsWithImports`) és a célpont-választó változatlanul kezelik mind a négy célpontot.
- Következő: `CI Gate`; I2 (XLSX), I5 (visszavonás).
### 2026-12-06, Claude, POS: a napi zárás határa a bérlői időzónában (`feat/pos-daily-closing-tenant-timezone`)
- Kiindulás: `main` (#90 után), a Core `TenantTimezone` szerződésre (#86) építve. Eddig a zárás határa szándékosan UTC volt.
- Készült:
  - `ClosingWindow` / `ClosingWindowResolver`: a zárás napja a bérlő helyi naptári napja, az ablak `[nap 00:00, következő nap 00:00)` helyi időben, UTC-re váltva, félig nyitva kérdezve (DST-nap 23/25 óra). A „mai nap” (záráslista és zárás dátum-alapértéke) a bérlői időzóna szerinti. A bérlőt a `TenantContext` adja (`forTenant`), így kérésen és sorfeladaton kívül is ugyanaz.
  - A `DailyClosingService` az eladást (`completed_at`), a visszárút (`returned_at`) és a kasszát az ablakkal kérdezi; a Cash új `CashBook::windowSummary(startsAt, endsAt, locationId)` szerződést kapott (additív), a `rangeSummary` ezt hívja és a hívó időzónájában értelmezi a napot (UTC hívónál változatlan).
  - Expand migráció: `pos_daily_closings.timezone`, `window_starts_at`, `window_ends_at` (nullable, `OnlineSchema` `INSTANT`). Az új zárás elmenti a tényleges ablakát; a régi zárásoknál a NULL a „régi UTC határ” jelentés (olvasáskor számolt ablak, `legacy_utc_boundary`), adatmásolás nincs, contract nincs. Átmeneti szabályok (a `details.md` „Napi zárás időzónája és átállás”): a legutóbbi régi zárás napjáig visszamenőleges zárás a régi UTC-határt kapja; az átállás utáni első zárás a régi zárás végén indul (nincs átfedés/hézag); ütköző ablak 422 (`window_overlaps_existing`); időzóna-váltásnál ugyanígy vágva.
  - Ismételhetőség: az ismételt zárás továbbra is 422 (`already_closed`); lezárt napra az előnézet a mentett ablakot használja, ezért az időzóna későbbi váltása nem módosítja a lezárt nap eredményét.
  - `DailyClosingData` additív mezői: `timezone`, `windowStartsAt`, `windowEndsAt`, `legacyBoundary`; a zárás és az előnézet JSON-ja `window` blokkot kap; a két zárás-oldal kiírja az ablakot (hu/en).
  - Kasszával és ReceiptData-val: a zárás kasszaösszesítője ugyanazt az ablakot használja; a ReceiptData napi előnézete Budapest-naphoz kötött (NAV-szemantika) és változatlan, magyar bérlőnél alapértelmezett időzónával a napja egyezik a zárásével (teszt). NAV-hívás nem történt.
- QA-javítások (#94 független QA): (1) az egynapos előnézet ütköző ablaknál üres ablakot és `warning`-ot ad, nem a vágatlan ablakot; (2) az előnézet `legacy_utc_boundary` jelölője a régi UTC-szabályú napokra igaz; (3) a mentés `Cache::lock('pos:closing:{tenant}:{scope}')` zár alatt fut, a zár foglaltsága 422 (`closing_in_progress`); (4) `ClosingWindow::legacyDay` explicit `UTC`; (5) évhatár és szökőnap tesztek Budapest/Bucharest zónában; (6) a bevezetés flag nélkül, minden bérlőre egyszerre (tulajdonosi döntés; a POS kiadatlan, az átmeneti szabályok nem destruktívak).
- Szerződésváltozás: Pos `DailyClosingData` (additív mezők), `InvalidDailyClosing` (új ok: `window_overlaps_existing`), zárás JSON (`window` blokk, additív), `StoreDailyClosingRequest` (a `date` elhagyható, alapértéke a bérlői mai nap); Cash `CashBook::windowSummary` (új, additív) és a `rangeSummary` időzóna-értelmezése (UTC hívónál változatlan). Throttle, jogosultság, tábla-egyediség nem változott.
- Kipróbálva: `DailyClosingTimezoneTest` (20 teszt a `DailyClosing*` szűrőben együtt): hu és ro zóna, nyári és téli éjfél, DST 25 és 23 órás nap, éjfél körüli eladás (23:30 UTC = 00:30 Budapest), visszárú és kasszamozgás az ablakon, tenant-izoláció két zónával, kérésen kívüli szolgáltatás-hívás tenant-kontextusból, a „mai nap” bérlőnként, ismételt zárás és az időzóna-váltás utáni mentett ablak, régi zárás utáni első zárás, visszamenőleges zárás régi határral, időzóna-váltás átfedésvágása, teljesen fedett ablak 422, a zárás és az eladás-lista egyező napja; a POS + Cash + ReceiptData PHPUnit körök (151 teszt, 1354 assertion) zöldek a `mariadb-test` szolgáltatáson; Pint a `modules/Pos` és `modules/Cash` alatt; Larastan + phpat az első futás egyetlen típushibájával (a teszt `actingAs` paramétere), javítva.
- Nincs kipróbálva: böngésző; élő adat átállása; a Cash saját UI-ja (a „mai nap” ott még UTC); a ReceiptData átállítása nem része a munkának.
- Következő: Cash UI „mai nap” a bérlői időzónára; opcionális `Backfill` a régi zárások ablakához; a ReceiptData/NAV nap és a bérlői időzóna viszonya külön döntés.

### 2026-12-06, Claude, Import I6: induló készlet CSV célpont (`feat/import-opening-stock-csv`)
- Kiindulás: `main` (`b03c88b`, az I1 merge után); a [`import-module-design.md`](import-module-design.md) 6.2 és D13 pontja szerint. Részletek és döntések: [`docs/modules/Inventory/details.md`](modules/Inventory/details.md) „Import: induló készlet”, napló: [`modules/Inventory/handoff-log.md`](modules/Inventory/handoff-log.md).
- Készült:
  - **Inventory:** `Import\StockImportTarget` (`stock` célpont, csak CSV; mezők: cikkszám, telephely, mennyiség), `Import\QuantityParser`, `import.php` fordítások (en, hu). A termék a meglévő `Catalog\Contracts\ProductCatalog::findBySku` szerződésen át oldódik fel (új Catalog-szerződés nincs; vonalkód ma nincs a Catalogban, ezért vonalkód szerinti feloldás sincs), az írás kizárólag a `StockLedger::record()` szerződésen át, `Adjustment` mozgásként.
  - **Idempotencia (döntés):** állapot-alapú, de alapból csak az első indulásra ír: azonos mennyiség = változatlan; ha a (telephely, termék) párnak már van készlettörténete és a mennyiség eltér, a sor kimarad (`stock_already_present`), így egy régi fájl sosem írja vissza az eladott készletet. Opcionális `existing_stock=reconcile` a különbözetet könyveli korrekcióként (hibás induló import javítására). Indoklás az Inventory `details.md`-ben.
  - **Mennyiség:** nemnegatív, legfeljebb 3 tizedes, nincs kerekítés; hibák soronként (`quantity_negative`, `quantity_precision`, `quantity_too_large`, `invalid_value`); az egyetlen elválasztó + 3 számjegy (`1,500`) tizedes, figyelmeztetéssel; a motor általános tizedes-értelmezője ezt ezresnek venné (1000-szeres hiba), ezért a mező `Text` típusú és a célpont maga értelmezi.
  - **Import motor/felület:** új `import.stock` feature flag (alapból ki); az útvonalakat a main-ből érkezett `import.available` middleware kapuzza (bármely célpont-flag aktív), a menüpont a `feature` listába felveszi az `import.stock` flaget; a célpont-választó a regisztrált, hozzáférhető célpontokból épül (általános). Jogosultság: `import.run` + `inventory.stock.manage` (új jog nincs, így a Core jogosultság-címkékhez nem kellett nyúlni).
  - **Audit:** `StockMovementInput` és `StockChanged` opcionális `importRunId` (az audit kontextusban `import_run_id`, csak nem null értéknél); `docs/audit.md` bővítve (`inventory.stock.changed`).
- Szerződésváltozás: Inventory, kizárólag bővítés, visszafelé kompatibilis: `StockMovementInput::$importRunId` és `StockChanged::$importRunId` (opcionális záró paraméter, alapértelmezett `null`); új `Import\StockImportTarget` (Core `Contracts\Import\ImportTarget` megvalósítás, `core.import.targets` tag). Import: új `import.stock` flag. Catalog és Core szerződés nem változott; a throttle-értékek változatlanok; migráció nincs.
- I1 QA-tanulságok alkalmazva: a futtatás és folytatás zárát a motor adja (célpontonként, változatlan); a célpontban nincs csendes vágás (a `limit(2)` csak a többértelműség felismerésére van, a telephely-egyezés ezt hibaként jelzi); a CSV-kódolás a motoré (változatlan); `docs/audit.md` bővítve; új jogosultság nincs, ezért nincs új Core címke.
- Kipróbálva (Docker, helyben): `ci lint` (Pint, `composer validate`, AGENTS-méret, `ft:i18n:check`: 1935 kulcs hu+en), `ci static` (PHPStan + phpat, 0 hiba), `vite build`, `vp check`, `vue-tsc` zöld; szűrt PHPUnit (`modules/Import`, `modules/Inventory`, `modules/Core/tests/Authorization`): 310 teszt zöld, köztük az új `ImportStockFlowTest` (10: javaslat és hozzárendelés, ellenőrzés és próbafuttatás könyvelés nélkül, könyvelés és audit `import_run_id`-val, ismételt fájl, régi fájl mozgás után és `reconcile`, soronkénti hibák és hibajelentés, egyetlen aktív telephely, jogosultság, flag, bérlő-izoláció), `StockImportTargetTest` és `QuantityParserTest`. Egyetlen futás közben a `core_feature_flags` upsert deadlockot dobott az `ImportCustomersFlowTest`-ben (infrastruktúra-flake), a fájl újrafuttatva 18/18 zöld. A `CI Gate` állapota a PR-en.
- Nincs kipróbálva: teljes helyi tesztkészlet és `compat`; böngészős végigjátszás; 100 000 soros terhelés; XLSX/XLS (I2); valódi magyar készletexport-fájlok; vonalkód és beszerzési egységár (nincs a modellben).
- QA-javítások (független QA az `5244b43` fején, nincs blokkoló): (1) a `quantity_separator_ambiguous` nem jelez egyértelmű értékre (`0,125`, `0.500`: a `0` kezdetű egész rész nem lehet ezres csoportosítás); (2) `error_policy=require_clean` mellett a `require_clean_blocking_warnings` (`config/import.php`, ma: `quantity_separator_ambiguous`) kódjai is tiltják az indítást (`blocking_warnings_present`, 422), `skip_invalid` mellett marad figyelmeztetés; a docs rögzíti (Inventory és Import `details.md`). Új tesztek: `QuantityParserTest` kiegészítése és `ImportStockFlowTest` (figyelmeztetés alapból, blokkolás `require_clean` alatt).
- Következő: `CI Gate`; I4 (termék-célpont) vonalkóddal, utána a vonalkód szerinti készlet-feloldás és a beszerzési ár mező; visszavonás (I5).

### 2026-12-06, Claude, dokumentáció: a Billing alap terv QA-javításai és az ütközésfeloldás (`docs/billing-base-design`)
- Kiindulás: `main` `b03c88b` (a #91 privát számlázó-API és a #92 Import I1 után), a `docs/billing-base-design` ág egyesítve vele; a `docs/handoff-log.md` ütközésénél mindkét oldal megmaradt. Csak dokumentáció; a gyökér `AGENTS.md` nem változott.
- Javítva a [`docs/billing-module-design.md`](billing-module-design.md)-ben (a független QA és az orchestrátor észrevételei alapján): (M1) forrás-pontosítás a `main` aktuális állapotán: az Invoicing modul és a privát API első szelete a `main`-en van (`modules/Invoicing/src/PrivateApi`, `Contracts\PrivateApi` a hozzáférés-kezelésé, nem számlakérésé, ezért a SZ5 marad), a Core-állítások forrása a `modules/Core/AGENTS.md` által hivatkozott `docs/modules/Core/details.md`, a modul-összesítő a `docs/module-overview.md` (megvan, a gyökér `AGENTS.md` változtatása nem kell); (M2) az 5.2 állapotgép kiegészítve: 30 napon túli új előfizetés ugyanazon a soron, `SubscriptionAdministration::suspend/reactivate`, lemondás `past_due` és `trialing` állapotban, az árgarancia (`price_locked_until`) sorsa megszűnéskor és devizaváltáskor; (M3) a B12 besorolása egységes (2.0.0 utáni bővítés, nem a 10a. és nem a 13. sor) a 14. pontban és a terv 10a./13. sorában; (M4) a 16. pontba felkerült a nyugtaadási kötelezettség a fizetés és a számla kiállítása között, és a Stripe-oldali kupon-kerekítés vs. helyi `PriceCalculator` (`amount_mismatch` hamis riasztás); (M5) a SZ4 (Inertia megosztott prop) a B4-hez rendelve; (K1) a webhook-újrapróbálás mintája és a saját `7200` mp-es lépés elkülönítve; (K4) a devizaváltás és az árzárolás kimondva. (K5) a handoff-log hivatkozása a `docs/billing-module-design.md` fájlra eleve helyes volt, változatlan.
- Nincs kezelve: a K2, K3, K6 opcionális észrevételek (a megbízásban nincs a tartalmuk).
- Kipróbálva: `bash scripts/check-agents-size.sh`; a hivatkozott fájlok és szerződések újraellenőrzése a `main` fején.
- Nincs kipróbálva: semmi a megvalósításból (nincs kód); a Stripe- és jogi/adózási tételek továbbra is „ellenőrizendő” (16. pont).

### 2026-12-06, Claude, dokumentáció: Billing alap terv (`docs/billing-base-design`)
- Kiindulás: `main` (`d27d76f`, a #90 után). Csak dokumentáció, kód nem készült; a gyökér `AGENTS.md` nem változott. Megbízás: az orchestrátor szál (a tulajdonos nevében), a nyitott döntéseknél konzervatív, indokolt javaslattal.
- Készült: új [`docs/billing-module-design.md`](billing-module-design.md): cél és határok (bérlői előfizetés a platformhoz, nem a bérlő számlái; a Core `Entitlements` a jogosultságé, a Billing az áré és az előfizetésé), a tár ellenőrzött kiindulása (Core entitlement-táblák és szerződés, `PlanSeeder`, `TenantStatus`, HUF 0 tizedes, az Invoicing kiállítási képessége még nincs élesítve), csomagok és entitlement-leképezés (állapot → csomag/hozzáférési mód, a csomag nem zsugorodik felfüggesztéskor, rendszergazdai felülírás érintetlen, drift-jelzés), előfizetés-életciklus (próba, aktiválás, türelmi idő, csak olvasható, lemondás, váltás; átmenet-táblázat), `PaymentProvider` absztrakció (Stripe első, közvetlen SDK; webhook HMAC, tartós beérkezés, idempotencia, újrapróbálás, egyeztetés; három rétegű pénzmozgás nélküli teszt-mód és éles kapu), a platform számlái (Invoicing a platform bérlőjében, először piszkozat, kézi export átmenetileg; ÁFA/EU/deviza: első fizetős kör csak HU/HUF/AAM), használat-mérés (2.0-ban csak olvasó), adatmodell (`billing_*`, csak bővítő migráció, nincs kaszkád a számviteli táblákon), szerződések, események, jogosultságok, flagek, biztonság (PCI SAQ A, titkok, audit, GDPR), admin és bérlői felület, tesztterv és 16 soros elfogadási táblázat, szeletek B1…B12 (az első mérhető szelet B1), 21 nyitott döntés (D1–D21) javasolt alapértelmezéssel, valamint az „ellenőrizendő” lista.
- Fontos megállapítások a tervben: (1) két javaslat eltér a terv szövegétől: nincs Laravel Cashier (D1: a Cashier táblái és `Billable` modellje a modulhatárok és az előtagos táblák ellen mennének), és az előfizetési kupon nem a `Discounts` modulra épül (D21; a terv 5. és 6. pontja ellentmond egymásnak, a `Discounts` modul pedig nincs meg); a terv módosítása külön `docs:` commit; (2) a `TenantStatus::Suspended` nem „csak olvasható” mód (a felfüggesztett bérlő nem választható), ezért a Billing 5. szelete Core-szerződést (hozzáférési mód, SZ1) igényel; (3) a Core entitlement-táblái `cascadeOnDelete`-et használnak, a számviteli Billing-táblák nem kaszkádolhatnak; (4) az Invoicing mai szerződései nem engedik, hogy más modul számlát kérjen (SZ5); (5) a Core HUF-ja 0 tizedes, a Stripe-é kétszámjegyes: az adapterben egyetlen, tesztelt konverziós pont kell.
- Terv: a `docs/fountaintrade-plan.md` Ütemtervébe új sor (10a, Billing alap), hivatkozás a 13. sorban és az 5. pont „Közös Billing modul” sorában.
- Szerződésváltozás: nincs (a terv szerződés-igényeket sorol, SZ1–SZ7, de egyet sem módosít).
- Kipróbálva: `bash scripts/check-agents-size.sh`; a hivatkozott tárbeli fájlok és szerződések utánanézése (a dokumentum 3. pontja).
- Nincs kipróbálva: semmi a megvalósításból (nincs kód); a Stripe-tényezők (aláírás-séma, tolerancia, HUF-kezelés, Checkout/portál beállítások, korlátozott kulcs jogai), a PHP 8.5/Laravel 13 kompatibilitás, a navigáció és az Inertia megosztott prop bővítési pontja, a `tenant` middleware csak olvasható hookja, az Invoicing folyamaton belüli hívása, a WP CareGrid-tények újraellenőrzése (a privát API terv 5.1 pontjából vettem át, a tárat nem olvastam újra), a jogi és adózási kérdések (mind „ellenőrizendő” a dokumentum 16. pontjában).
- Következő: a tulajdonos és az Architekt megerősítése a D1 (Cashier), D3–D5 (platform számla, első fizetős kör, ÁFA) és D21 (kupon) döntésről; utána B1 (modulváz, kézi előfizetés, Entitlements-vezérlés) és az Architekt SZ1 ága egy időben.

### 2026-12-06, Claude, Import: termék-CSV célpont a Catalogban (`feat/import-products-csv`)
- Kiindulás: `main` (`b03c88b`, az I1 PR #92 után); a [`import-module-design.md`](import-module-design.md) 6.2 és I4 pontja szerint, az I1 mintájára. Részletes napló: [`modules/Catalog/handoff-log.md`](modules/Catalog/handoff-log.md), [`modules/Import/handoff-log.md`](modules/Import/handoff-log.md); döntések: [`modules/Catalog/details.md`](modules/Catalog/details.md).
- Készült:
  - **Catalog:** `Services\ProductWriter`, `ProductRules`, `ProductInputNormalizer` kivonva a vezérlőből és a kérésekből; az űrlap és az import ugyanazt a szabályt és normalizálást használja, az események a commit után mennek ki (mint a `CustomerWriter`). `ProductCreated`/`ProductUpdated` opcionális záró `importRunId` (audit: `import_run_id`). `Import\ProductImportTarget` (`products`, `core.import.targets` tag): mezők cikkszám (kulcs), név, terméktípus, kategória (név szerint), leírás, aktív; upsert a cikkszámon, `on_existing`, `empty_value`, `default_type` opció, próbafuttatás, `products` csomagkorlát, hu+en szövegek.
  - **Import:** `import.products` flag (alapból ki); az útvonalak `feature:import.customers` kapuja `import.available` middleware-re cserélve (bármelyik célpont-flag elég, így a célpontok flagjei függetlenek); a menüpont (`useFeatures`) több flaget is elfogad.
- Döntések a nyitott pontokra: (1) csak a Catalog meglévő mezői; vonalkód, mértékegység, ár, ÁFA-kulcs, márka nincs (nem találtunk ki mezőt), a `fields()` listába kerülnek, ha a Catalog felveszi. (2) Normalizált kulcs-oszlop, migráció és backfill **nincs**: a cikkszám már trimmelve tárolt, és a `(tenant_id, sku)` egyedi index (`utf8mb4_unicode_ci`) adja az azonosságot, a keresés ugyanazon az egyenlőségen megy (sargable); a fájlon belüli duplikációt kisbetűsített, ékezetmentesített kulcs jelzi. A D20 szerinti számjegyes kulcs a vonalkód bevezetésével jön. (3) A meglévő termék cikkszáma import közben nem íródik át. (4) A `default_type` (alapból `finished_good`) csak új termékre; üres típus- és aktív-cella nem töröl. (5) Ismeretlen kategória `unknown_category` hiba, automatikus létrehozás nincs. (6) A `products` korlát az importban érvényesül (az előnézet és a próbafuttatás a futáson belül halmoz, az indítás a határnál újraszámol, módosítást nem blokkol); a kézi űrlapra nincs bevezetve (külön döntés). (7) Jogosultság: `catalog.products.manage` + `import.run` (a `catalog.manage` kulcs nem létezik); új jogosultság nincs, ezért Core címke nem kellett.
- Szerződésváltozás: Catalog `ProductCreated`/`ProductUpdated` új, opcionális záró `importRunId` paramétere (visszafelé kompatibilis); új `Services` osztályok (nem szerződés); Import: új `import.products` flag és `import.available` útvonal-middleware; frontend `NavItem.feature` `string | string[]`. Core szerződés, migráció, jogosultság és throttle-érték nem változott; NAV hívás nincs.
- QA-tanulságok az I1-ből beépítve: a `plan()`/`apply()` ugyanazt a feloldást használja; a cikkszám-keresés a unique indexen, találat nem vágódik le; nem tárolt kódolás-kezelés itt nincs új (az Import motoré, I1-ben szigorú); `docs/audit.md` bővítve (`import_run_id` célmodul-sorokon); a resume zárja a motorban már közös.
- Kipróbálva (Docker, helyben): `ci lint` (Pint, `composer validate`, `ft:i18n:check`, AGENTS-méret 30 087 bájt) zöld; `ci static` (PHPStan level 7 + phpat) zöld a két PHPStan-javítás után; `ci frontend` (vite build, `vp check`, `vue-tsc`) zöld a `vp check --fix` után; új tesztek 31 zöld: `ProductImportTargetTest` (az űrlap és a célpont azonos mezőn utasítja el ugyanazt a bemenetet, plan/apply egyezés, változatlan sor mellékhatás nélkül, visszagörgetett próbafuttatás esemény nélkül, `importRunId` az eseményen) és `ImportProductsFlowTest` (feltöltés, hozzárendelés, ellenőrzés, próbafuttatás, indítás, idempotens újrafuttatás, cikkszám-egyeztetés kis/nagybetű és ékezet nélkül, `on_existing=skip`, `default_type`, hibakódok, `empty_value=clear`, `products` korlát az előnézetben és indításkor, bérlő-izoláció, flag és jogosultság, az Import oldalai csak a termék-flaggel, cellaérték nincs a főkönyvben és az auditban).
- Nincs kipróbálva: teljes helyi tesztkészlet és `compat` (a GitHub `CI Gate` futtatja); böngészős végigjátszás; 100 000 soros terhelés (a cikkszám-keresés indexelt, a kategória- és a darabszám-lekérdezés futásonként gyorsítótárazott, de nincs mérve); valódi termékexport-fájlok; MariaDB-n az ékezet-érzéketlen egyezés a tesztben igazolt, más rendezési szabályú telepítésen nem; XLSX/XLS.
- Következő: `CI Gate`; a Catalog vonalkód/ár/ÁFA/márka/mértékegység szeletei (a mezők a `fields()`-be, vonalkód-kulcs oszloppal a D20 szerint); a kézi űrlap `products` korlátja; I2–I3, I5.

### 2026-12-05, Claude, Import modul I1: ügyfél-CSV import (`feat/import-i1-customers-csv`)
- Kiindulás: `main` (`0b0a74c`); a [`import-module-design.md`](import-module-design.md) szerint, egy PR-ben. Részletes napló: [`modules/Import/handoff-log.md`](modules/Import/handoff-log.md), döntések: [`modules/Import/details.md`](modules/Import/details.md).
- Készült:
  - **D20 előfeltétel:** `customers_customers.tax_number_key` + index, bővítő migráció, `Backfill` sorfeladat és `ft:customers:backfill-tax-number-key` (a `deploy.expand_commands` része), lusta bérlőnkénti javítás.
  - **Core:** `Contracts\Import` (`ImportTarget` és értékobjektumok), szerződéses teszt.
  - **Customers:** `CustomerWriter`/`CustomerInputNormalizer`/`CustomerRules` (közös az űrlappal), `CustomerImportTarget`, `importRunId` az eseményeken.
  - **Import:** új modul: feltöltés-biztonság (méret, sor, oszlop, tartalom–kiterjesztés), kódolás- és elválasztófelismerés, hozzárendelés, előnézet, ellenőrzés, próbafuttatás (visszagörgetve, esemény/audit nélkül), szakaszos, folytatható, megszakítható futás, idempotencia, képletsemlegesített hibajelentés, `import.run.*` audit, értesítés, prune; `/app/import` felület hu+en; `import.view`/`import.run`, `import.customers` flag (alapból ki); limiterek.
- Szerződésváltozás: Core `Contracts\Import` (bővítés); Customers `CustomerCreated`/`CustomerUpdated` új, opcionális záró paramétere; új migráció (bővítő). A meglévő throttle-értékek változatlanok, új limiterek: `import-upload`, `import-start`, `import-process`, `import-download`.
- Kipróbálva (Docker, helyben): `ci lint` (Pint, `composer validate`, AGENTS-méret 30 087 bájt, i18n), `ci static` (PHPStan + phpat), `vite build`, `vp check`, `vue-tsc` zöld; szűrt PHPUnit (Customer, Import, PermissionMatrix, RateLimit, modul- és architektúratesztek) 372 teszt zöld. A `CI Gate` állapota a PR-en.
- Nincs kipróbálva: teljes helyi tesztkészlet és `compat`; böngészős végigjátszás; 100 000 soros terhelés; valódi magyar exportfájlok; XLSX/XLS.
- Merge a `main`-nel (#90 után): a dokumentációs ütközéseknél mindkét oldal megmaradt. A #90 kötelező címke-tesztje miatt a Core `permissions.labels` (en+hu) kapta az `import.view` és `import.run` címkét és az `import` csoportnevet; `MembersAndRolesPagesTest` (17 teszt) és `ft:i18n:check` helyben zöld.
- QA-javítások (független QA a `b53c35a` fején, nincs blokkoló): (1) `RunWorkflow::resume()` is a bérlő/célpont zár alatt futtatja a „foglalt” ellenőrzést, mint a `start()` (közös `withExclusiveTarget`); (2) az ügyfél címalapú tartalék-egyeztetés lapozva keresi a találatokat (nincs csendes 50-es vágás); (3) `docs/audit.md`: `import.*` műveletek; (6) Windows-1250/ISO-8859-2 ágon szigorú konverzió, érvénytelen bájt `encoding_unreadable`; (7) `docs/module-overview.md` elírás. Új tesztek: resume elutasítás aktív futás mellett, 51 azonos nevű vevő, érvénytelen bájt.
- Elfogadva/halasztva (QA 4., 5., 8., 9. pont, az orchestrátor jelölése szerint): nincs kipróbálva és nincs javítva ebben a PR-ben; a felvett döntések a `docs/modules/Import/details.md`-ben.
- Következő: `CI Gate`; I2–I5 szeletek.

### 2026-12-05, Claude, privát (rejtett) számlázó-API első szelet (`feat/private-invoicing-api-slice-1`)
- Kiindulás: `main` (a #89 utáni állapot), a mergelt `docs/private-invoicing-api-design.md` S0 és S1 szeletének első eleme. Döntések (Zsolt, véglegesek): saját hash-elt, jogosultság-szűkített token (nem Sanctum); WooCommerce webhook/REST-alapú első szelet (nincs WP-bővítmény), a WP CareGrid ugyanezt a közös végpontot használja; hozzáférés csak platform ADMIN által, felhasználónként; rejtett feature; a számlakiállítási kapuk megmaradnak.
- Készült:
  - Architekt-szint (App/Core): `hidden` kulcs a `module.json` `features` bejegyzésein (`ModuleFeature::$hidden`, `ModuleManifest` logikai ellenőrzés, `ModuleManager::hiddenFeatures()`); az Inertia `features` prop a rejtett flageket kiszűri (`HandleInertiaRequests`); `platform.concealed` middleware alias (`EnsureConcealedPlatformAdministrator`: guest és nem-admin is a keretrendszer szokásos 404-ét kapja); üres `config/cors.php` (nincs CORS a `/api/private` alatt).
  - Invoicing: `Contracts\PrivateApi` (hozzáférés-szerződés), négy új tábla (`invoicing_api_grants`, `_tokens`, `_requests`, `_calls`; csak bővítő migráció), `PrivateApi` szolgáltatások (TokenCodec, GrantEligibility, hitelesítő, idempotens számlalétrehozás és kiállítás, bemenet-ellenőrző allowlisttel, limiterek, audit), `routes/private-api.php` (`/api/private/v1`: `self`, `invoices` GET/POST, `invoices/{id}` GET, `invoices/{id}/issue` POST, minden más 404), `ft:private-api:prune-calls` (naponta).
  - Admin felület: `/admin/integrations` (lista, jelölt-keresés e-mail alapján jogosultság-ellenőrzéssel, hozzáférés adása/visszavonása, token létrehozás/forgatás/visszavonás jelszó-megerősítéssel, hívásnapló); a nyers token csak a JSON-válaszban (`no-store`), propban és session-ben soha. hu és en fordítás (`admin.integrations.*`), semleges megfogalmazással.
  - Dokumentáció: `docs/internal/private-invoicing-api-integration.md` (a megvalósult részre), `docs/modules/Invoicing/details.md`, `docs/audit.md`, `docs/module-system.md` (`hidden`), `ft-feature-flags` skill, állapotjegyzet a tervben.
- Eltérések a tervtől (tudatos döntések): (1) a WooCommerce webhook-fogadó (HMAC) és a WP-bővítmény a következő szeletre marad; ebben a szeletben a közös JSON végpontot hívja bármely kliens; (2) a limiterek a belépő middleware-ben élnek (nem a named limiterek között), így a 429 csak érvényes tokennek jár, az érvénytelen tokenek IP-nként számolódnak, de 404-et kapnak; (3) nincs sandbox/éles mód és nincs PDF-végpont; (4) hitelesített, de rossz metódusú hívás is 404; (5) minden válasz `{"data": ...}` burkolóban; (6) egy törölt tervezet FK-cascade-dal felszabadítja az `external_reference`-t.
- Szerződésváltozás: Core/App, bővítő: új `hidden` kulcs a manifestben (hiányzó = `false`, a meglévő modulokra nincs hatás), új `platform.concealed` alias, `config/cors.php`; Invoicing: új `Contracts\PrivateApi` névtér és négy új tábla, új `invoicing.private-api` flag. Meglévő szerződés aláírása nem változott.
- Független QA utáni javítások (alacsony súly): (A1) az idempotencia-kulcs keresése és az egyedi index a `client_key`-re is szűkít (`(tenant_id, client_key, operation, idempotency_key)`; a migráció még nem mergelt, ezért szerkesztve), így két kliens azonos bérlőben, azonos kulccsal és törzzsel sem látja egymás számláját (regressziós teszt); (A2) a tervezet-létrehozás elutasításának 422-je nem ad vissza belső okkódot (`validation_failed`, `details` nélkül; teszt). (A3) a Wayfinder/build-grep CI-ellenőrzés halasztva: a rejtett útvonalak nincsenek a generált frontend-fájlokban, de nincs rá automatikus CI-lépés.
- Kipróbálva (helyben, Docker): célzott PHPUnit: `PrivateApiConcealmentTest` (egységes 404, süti/CORS/X-Request-Id hiánya, kikapcsolt és bérlői hatókörű flag, lejárt/visszavont/inaktív állapotok, elvesztett jogosultság, IP-engedélylista, 429 nélküli tokenlöket), `PrivateApiInvoiceTest` (26: létrehozás, idempotencia és konfliktusok, jogosultság- és bérlő-izoláció, kapuk, bizonytalan eredmény 202 és nincs újraküldés, napi plafon, törzs nélküli hívásnapló), `PrivateApiAccessTest` (12: jogosultsági problémák, hash-tárolás, forgatás átfedéssel, visszavonás, 3 aktív token, audit platformszinten titok nélkül, prune), `PrivateApiAdminTest` (9), `PrivateApiHygieneTest` (5: az Inertia propban nincs flag, a szótárban és a frontend forrásaiban nincs utalás), `ModuleManagerTest` (a `hidden` ágak); Pint, `ci static` (PHPStan level 7 + phpat), `ci lint`, `ci frontend` (lásd a PR-t a pontos eredményekkel).
- Nincs kipróbálva: a teljes tesztkészlet helyben (a GitHub `CI Gate` futtatja); valódi párhuzamos kérések versenye (a terv 12. tesztje: az egyedi kulcsok adatbázis-szinten védenek, de két kapcsolaton futó terheléspróba nincs); a böngészős admin felület kézzel (a Vue oldalak csak build- és típusellenőrzésen estek át, a végpontok PHPUnit-tal tesztelve); valódi szolgáltatói kiállítás (a tesztek `FakeInvoiceProvider`-rel futnak, NAV vagy szolgáltatói hívás nem történt); WooCommerce és CareGrid kliens.
- Következő: S2 (WooCommerce webhook-fogadó HMAC-aláírással, a WP-bővítmény), S4 (CareGrid), PDF-végpont, sandbox/éles szétválasztás, a terv 18.5 átvételi tesztje; a párhuzamos terheléspróba; a flag platformszintű bekapcsolása csak a szolgáltatói kiállítás engedélyezése után.

### 2026-12-05, Claude, Core UI második szelet: audit-megjelenítő, értesítési központ, jogosultság-mátrix (`feat/core-ui-slice-2`)
- Kiindulás: `main` (a #89 után). Egy PR, három felület; új tábla és migráció nincs. Előzetes ellenőrzés: az egyedi szerepkör szerkesztő (létrehozás, szerkesztés, törlés, `core.custom-roles` kapu) a #89-ben már elkészült a `Roles.vue`-ban, ezért a 3. pont a jogosultság-mátrix kijelölőre és a beépített szerepkörök olvasható mátrixára korlátozódik, a szerkesztő háttere (`CustomRoleService`) nem változott.
- Készült:
  - Audit-megjelenítő: `GET /app/audit` (`core.audit.index`, `core/AuditLog.vue`, `core.audit-log` flag, `Gate::authorize('core.audit.view')`). **Az „audit-olvasási jog” nem létezett**, ezért új `core.audit.view` jogosultság (alapból csak Tulajdonos; `docs/permissions.md`, `core::permissions` címkék, mátrix-teszt). Új additív `Contracts\Audit\AuditLogReader` (`search`, `actions`), `AuditFilter`, `AuditPage`; az `AuditLogger` valósítja meg, az `AuditLog` szerződés változatlan. Szűrők: művelet, végrehajtó, nap (a bérlő időzónájában), 25/oldal lapozás („van-e következő” jelzéssel, összesítés nélkül). A bérlő a `TenantContext`-ből jön; platformszintű és idegen bérlői sor nem látszik. Személyes adat: az `AuditEntryPresenter` engedélyezőlistából ad részleteket (a vevő- és vevőnév, `email_hash`, `actor` szöveg, `reason`, `reference` stb. nem), IP és user agent nincs a válaszban, a végrehajtó neve csak a bérlő tagjánál látszik; export nincs.
  - Értesítési központ: `/app/notifications` (`core/Notifications.vue`, `core.notifications` flag): lista (összes/olvasatlan, 20/oldal), `PATCH …/{uuid}/read`, `POST …/read-all`; csak a belépett felhasználó saját, aktuális bérlőbeli értesítései (idegen azonosító 404). Új additív `Contracts\Notifications\NotificationInbox`, `NotificationItem`, `NotificationPage`, `DatabaseNotificationInbox`. Csengő (`NotificationBell`) a fejlécben és az Inertia `unreadNotifications` megosztott prop (lusta, flag nélkül 0). A `data.url` csak belső útvonal lehet. A `TenantWelcomeNotification` szövege Vendolum névre változott (a régi tárolt sorok nem íródnak át).
  - Jogosultság-mátrix: `PermissionMatrix.vue` (csoportonkénti kijelölés/törlés, számláló, csak olvasható mód a beépített és a nem szerkesztett egyedi szerepköröknek), `Roles.vue` ezt használja; új `core::roles.matrix.*` szövegek.
  - Menü: „Tevékenységnapló” (flag + jogosultság szerint); hu és en fordítás (`core::audit`, bővített `core::notifications`, `core::roles`).
- Szerződésváltozás: Core, kizárólag bővítés, visszafelé kompatibilis: új jogosultság `core.audit.view`; új feature flagek `core.audit-log`, `core.notifications` (alapból ki); új szerződések `AuditLogReader` (+ `AuditFilter`, `AuditPage`) és `NotificationInbox` (+ `NotificationItem`, `NotificationPage`); új útvonalak `core.audit.index`, `core.notifications.{index,read,read-all}`; új Inertia megosztott prop `unreadNotifications`. Nincs tábla-, migráció-, throttle- vagy más szerződés-változás; NAV hívás nem történt.
- Kipróbálva (helyben, Dockerben, időkorláttal):
  - Célzott PHPUnit: `AuditLogPageTest` (11 teszt: sorrend és névfeloldás, szűrők művelet/végrehajtó/bérlői időzónás nap, lapozás, idegen bérlő és platformszintű sor nem látszik, tárolt személyes adat/IP/user agent/e-mail-hash nem kerül a válaszba, tag nélküli aktor neve nem látszik, jogosultság: Vezető/Pénztáros/Könyvelő tiltott, egyedi szerepkörrel engedett, flag ki: 404, érvénytelen szűrő 422, nincs export-végpont), `NotificationCenterPageTest` (10 teszt: csak saját és csak aktuális bérlő, szűrő és lapozás, olvasottnak jelölés csak a tulajdonosnak, idegen bérlő 404, mind olvasott hatóköre, a csengő-számláló, kontextus nélkül üres, belső útvonal-szűrés, Vendolum szöveg, flag ki), `MembersAndRolesPagesTest` (új mátrix-teszt: rendszerszerep nem módosítható/törölhető az oldalról), `PermissionMatrixTest` (a `core.audit.view` cellái), `CustomRoleTest`, `AuditTenantActivityTest`, `AuditIsolationTest`, `NotificationCenterTest`, `FeatureFlagCommandsTest`: 193 teszt zöld, egy (a régi `FountainTrade` üdvözlő szöveg elvárása) javítva és újrafuttatva.
  - Helyi CI lépések: Pint tiszta; `ci static` (PHPStan + phpat) zöld a PHPStan-javítások után; `ci lint` (Pint, `composer audit`, `ft:i18n:check`, AGENTS.md méret) zöld a dinamikus kulcsok javítása után (a `t()` hívásnak a sablon-kulcsot közvetlenül kell tartalmaznia, különben a nem használt kulcs ellenőrzés elbukik); `vite build` (Wayfinder útvonalak generálva) lefutott, `vp check --fix` után a formázás és a lint tiszta, `vue-tsc --noEmit` tiszta.
- Nincs kipróbálva: a teljes tesztkészlet helyben (a GitHub `CI Gate` futtatja); a `compat` lépés (worktree); böngészőben egyik új oldal (audit, értesítések, csengő, mátrix) sem lett végigkattintva, ezért a megjelenés, a 390 px-es nézet és a szűrők/lapozás kattintásos működése nem igazolt (a szerveroldal és a típus-/build-ellenőrzés igen); a `core.audit-log` és `core.notifications` flag éles bekapcsolása; az `e-mail` csatorna és az értesítés törlése nincs.
- Következő: böngészős végigjátszás a két új oldalra és a mátrixra (Tulajdonos és egyedi „Auditor” szerepkör), utána a két flag bekapcsolása (Zsolt döntése); az audit tárgy szerinti szűrése; az admin/platform audit nézet a 2.3 Admin modulban; az értesítések beállításai (csatornák) és törlése.

### 2026-12-05, Claude, Core UI első szelet: csapattagok, szerepkörök, bérlőprofil és időzóna (`feat/core-members-roles-profile-ui`)
- Kiindulás: `main` (a #86 utáni állapot). A meglévő szolgáltatásokra és jogosultságokra épül; új tábla és migráció nincs. A meghívó-felület (`core.invitations`) érintetlen, csak egy hivatkozás mutat rá a Csapat oldalról.
- Készült:
  - Csapattagok (`/app/members`, `core/Members.vue`): lista szerepkör-címkékkel, szerepkör módosítása, eltávolítás, tulajdonjog átadása (jelszó-megerősítéssel, `password.confirm`). A vezérlő JSON-t ad, ha nem Inertia a kérés (a JSON additívan bővült: a `/app/roles` válaszában új `label` és `members_count` mező, a `/app/members` JSON-ja változatlan; a meglévő mezők és kulcsok nem változtak), egyébként oldalt vagy visszairányítást és toastot.
  - Szerepkörök (`/app/roles`, `core/Roles.vue`): beépített és egyedi szerepkörök, jogosultságok csoportosítva (`core::permissions.*` címkék, `PermissionPresenter`), egyedi szerepkör létrehozása/szerkesztése/törlése.
  - Egyedi szerepkör kapuzása: a `CustomRoleService` az Entitlements `core.custom-roles` képességét ellenőrzi (`create`, `update`; a törlés nem kapuzott). Indok: a `canUseFeature` bérlőnként, regisztrációkori csomag-hozzárendelés nélkül is működik (az Admin Prémium/Barát csomagot rendelhet), ezért a szerkesztő elkészült; csomag nélküli bérlőnél zárolt értesítés látszik, és a szerver is 403-at ad (`RoleAssignmentException::customRolesNotEntitled()`).
  - Bérlőprofil és időzóna (`/app/settings/tenant`, `core/TenantSettings.vue`): általános beállítások (név, nyelv) és profil (rövid név, kapcsolattartó, számla-értesítő e-mail, fizetési mód és határidő, időzóna). Új végpont: `PATCH /app/settings/tenant/profile` (`core.tenant-settings.profile.update`), `UpdateTenantProfileRequest` (az időzóna `TenantTimezone::isValid()`-dal), `TenantProfileService`.
  - Audit (a #81 mintája): új `TenantProfileUpdated` esemény → `tenant.profile.updated` (`RecordAuditEvent`); a naplóba csak a módosított mezők nevei kerülnek, az értékek közül csak az időzóna régi/új értéke (személyes adat és titok nincs).
  - Oldalsáv: Csapat, Szerepkörök, Munkaterület menüpontok (feature + jogosultság szerint). hu és en fordítás (`members`, `permissions`, `roles`, `tenant-settings`), minden aktív jogosultságnak van címkéje (teszt).
- Szerződésváltozás: Core, kizárólag bővítés, visszafelé kompatibilis: új `Events\TenantProfileUpdated`; új `PATCH /app/settings/tenant/profile`; a `CustomRoleService` új `Entitlements` függőséget és `isEntitled()`-et kapott (a `create`/`update` csomag nélkül 403); `RoleAssignmentException::customRolesNotEntitled()`. A tagok/szerepkörök/beállítások JSON-válaszai változatlanok (Inertia nélkül). Nincs tábla-, migráció- vagy throttle-változás; a Pos napi zárás határa nem változott; NAV hívás nem történt.
- QA-javítások (PR #89 független QA, alacsony súly): (a) `TenantRoleManager::changeRole()` és `removeMember()` önvédelmi őrzés (`RoleAssignmentException::selfManagement()`, 422, `core::roles.errors.self_management`); az utolsó tulajdonos védelme (`last_owner`) előbb érvényesül; a „tulajdonos lelépése másik tulajdonos mellett” teszt átíródott (most másik tulajdonos fokozza le), új teszt a saját módosítás/eltávolítás tiltására; (b) a `/app/roles` JSON additívan bővült (`label`, `members_count`), a napló és a CHANGELOG szövege ennek megfelelően javítva; (c) `Members.vue`: a meghívó-hivatkozás csak a `core.invitations` flag mellett látszik (`invitationsEnabled` prop, teszttel). Kipróbálva: `RoleAssignmentTest`, `MembersAndRolesPagesTest`, `TenantInvitationTest` (53 zöld), Core Authorization + Audit (145 zöld), helyi `ci lint` (i18n, AGENTS-méret), `ci static`, `ci frontend` zöld.
- Kipróbálva:
  - Helyi `ci lint`, `ci static` (PHPStan + phpat), `ci frontend` (vite build, `vp check`, `vue-tsc`) zöld; `ft:i18n:check` és `scripts/check-agents-size.sh` rendben.
  - Célzott Core PHPUnit: Authorization, Audit és a két új teszt (`MembersAndRolesPagesTest`, `TenantProfileSettingsTest`: oldal-propok, jogosultság, bérlői elkülönítés, audit tartalom, érvénytelen időzónák, csomagonkénti kapuzás, tulajdonjog-átadás jelszóval, címkelefedettség).
  - Böngésző (helyi stack, demo bérlő, tulajdonos fiók): a három oldal betöltődik, a menüpontok látszanak; szerepkörváltás (pénztáros → vezető) működik; tulajdonjog-átadás rossz jelszóra inline hibát ad, jó jelszóval átadja; a Szerepkörök oldalon a zárolt egyedi szerepkör-értesítés és a magyar jogosultság-címkék látszanak; az időzóna mentése (Budapest → London) az adatbázisban és a `tenant.profile.updated` audit sorban is megjelent; 390 px szélességen nincs vízszintes görgetés.
  - A böngészős próba hibát talált és javítottunk: a jelszó-megerősítés 422-je nem dob kivételt (`useHttp`), ezért rossz jelszónál a kód tovább ment az átadásra, és a megerősítő oldalra irányított; most a `hasErrors` vizsgálat megáll és kiírja a hibát.
- Nincs kipróbálva: a teljes tesztkészlet helyben (a GitHub `CI Gate` futtatja); a `compat` lépés (worktree); böngészőben: vezető (csak olvasás) és pénztáros (tiltott) szerepkör, az egyedi szerepkör szerkesztő Prémium csomaggal, tag eltávolítása, a profil validációs hibái az űrlapon (ezeket PHPUnit fedi); a feature flagek éles bekapcsolása.
- Következő: audit-olvasó felület; értesítési központ; a számlázási adatok (jogi név, adószám, cím) módosítása; regisztrációkori alapértelmezett csomag (ezzel az egyedi szerepkör szerkesztő csomag nélkül is eldönthető); a `core.members`, `core.tenant-settings` flagek bekapcsolásáról a tulajdonos dönt.

### 2026-12-05, Claude, dokumentáció: privát (rejtett) számlázó-API terv (`docs/private-invoicing-api-design`)
- Kiindulás: `main` (`aa6ffe0`, #86 után). Csak dokumentáció, kód nem készült. Új igény Zsolttól: az Invoicing nem nyilvános, rejtett API-hozzáférése saját szolgáltatásoknak (WooCommerce rendelés → számla, WP CareGrid Stripe fizetés → számla), amelyet csak a platform adminban lehet felhasználónként és bérlőnként kiosztani, jogosulatlan hívónak 404.
- Készült: új [`docs/private-invoicing-api-design.md`](private-invoicing-api-design.md): cél és nem-célok (nem azonos a terv 19. pontjának nyilvános API-jával), a tár ellenőrzött kiindulása, a WooCommerce-változatok összevetése és a Channels nélküli minimális első szelet (közös végpont + vékony WooCommerce-bővítmény, piszkozat-móddal), a WP CareGrid második használati eset (a tár `b0275eac` fejéből: Stripe webhook → `InvoiceIntent` → `InvoiceSubmissionProvider`; illesztési vázlat a meglévő minták szerint), közös bemenet és mezőleképezés (hiányokkal), hozzáférési modell (grant-tábla + platform flag; a `--user` flag értékelve és elvetve), láthatatlanság, egyedi token (Sanctum nincs a projektben), végpontok, idempotencia és hibamodell, biztonság, admin felület, szerződés-igények, migrációk, teszt- és elfogadási terv, szeletek (≈ 21–28 ügynök-munkanap, az S7 szelettel), 20 nyitott döntés (D1–D20) javasolt alapértelmezéssel, valamint a 18. pont: a belső integrációs útmutató (hely és forma: `docs/modules/Invoicing/private-api-integration.md` + vékony `ft-private-invoicing-api` skill, tartalom-vázlat, útmutató–útvonal egyezés-teszt, DoD-javaslat, egy másik ügynök átvételi tesztje); az útmutató és a skill még nem készült el, csak a terv rögzíti.
- Fontos megállapítások a tervben: (1) az Inertia `features` prop minden bekapcsolt flag nevét elküldi, ezért platform szinten kapcsolt flagnél „rejtett flag” szerződés-igény kell; (2) a `vite-i18n.ts` a modulok minden `lang` szövegét a frontend szótárba fordítja, ezért az API hibái nem kapnak fordítókulcsot; (3) a `platform` middleware nem adminnak 403-at ad, ezért az új admin útvonalakon 404-et adó alias kell; (4) a piszkozat-létrehozás ma nem idempotens, ezért külön idempotencia-tábla kell; (5) egyik szolgáltatói adapter issue-képessége sincs engedélyezve, így az API addig piszkozatot készít; (6) a keretrendszer alapértelmezett CORS-konfigja `api/*`-ra engedékeny lehet (ellenőrizendő).
- Terv: a `docs/fountaintrade-plan.md` Ütemtervébe új sor (9c), hivatkozással az új dokumentumra. Ezzel a terv tári példánya eltér a `stock-manager-app` `docs/fountaintrade-2-plan` ágán lévőtől; ezért (Zsolt jóváhagyott kivételeként az „AGENTS.md ne változzon” szabály alól, a PR #88 QA-ja után) a gyökér `AGENTS.md` „A terv” szakaszának első sora egyetlen sorban megváltozott: a tárbeli `docs/fountaintrade-plan.md` a mérvadó munkapéldány, az eredeti a `stock-manager-app` `docs/fountaintrade-2-plan` ágán van a `37a1ac0`-ig, azt a 2.0 munka alatt nem módosítjuk, a változások külön `docs:` commitban mennek. Az `AGENTS.md` ezzel 30 052-ről 30 087 bájtra nőtt (határ: 32 768). Az Invoicing `details.md` „Nyitott feladatok” szakasza hivatkozást kapott; a modul naplójába is került bejegyzés.
- Kipróbálva: `bash scripts/check-agents-size.sh` (gyökér 30 087 / 32 768 bájt, 0 lánc-figyelmeztetés, az `AGENTS.md`-módosítás után); `docker compose run --rm -T ci lint` (időkorláttal, a háttérben): „CI passed” (composer validate, Pint, `composer audit`, `ft:i18n:check`, AGENTS.md méret). A `main` (`f131e3a`, a #87 Import terv) egyesítve: a `docs/handoff-log.md` ütközése feloldva (a #88 bejegyzése felül, a #87-é alatta, semmi nem törölve), a `docs/fountaintrade-plan.md` automatikusan egyesült (a 9c sor és a #87 hivatkozásai is megvannak). A PR-szálban nem volt több konkrét QA-megjegyzés. A WP CareGrid tár csak olvasva (`gh api`), semmi nem lett klónozva vagy módosítva.
- Nincs kipróbálva: semmi a megvalósításból (nincs kód); a WooCommerce REST/webhook mezői és fejlécei, a keretrendszer alap `cors` konfigja, az `ft:i18n:check` viselkedése API-üzenetekre, a Wayfinder kizárása, a `password.confirm` az adminban, a Billingo dátumkapu pontos hibaoka, a WP CareGrid kibocsátója és AAM-kódjai (mind „ellenőrizendő” a 17. pontban); a becslés tájékoztató.
- Következő: Zsolt és az Architekt döntése a terv 16. pontjának nyitott kérdéseiről (különösen D1–D4, D9–D10); utána S0 (Architekt: rejtett flag, tagság-szerződés, `platform.concealed`, útvonal/CORS/limiter váz), majd S1 az Invoicingban.

### 2026-12-05, Claude, dokumentáció: az Import modul megvalósítási terve (`docs/import-module-design`)
- Kiindulás: `main` (`aa6ffe0`, #86 után). Kód nem változott; csak dokumentáció. Az Import modul még nem létezik (`modules/` alatt nincs).
- Készült:
  - Új: [`docs/import-module-design.md`](import-module-design.md): hatókör és szeletelés (I0–I7), architektúra, folyamat (állapotok, előnézet, próbaimport, sorfeladat, idempotencia, visszavonás, hibajelentés), szerződés-igények (Architekt), saját táblák, biztonság és adatvédelem, jogosultságok, csomag és feature flag, felület, teszt- és elfogadási terv (az I1 szeletre 29 feltétel), becslés és függőségek, 21 nyitott döntés javasolt alapértékkel.
  - Hivatkozás az új dokumentumra: a terv 19. pontjában (ügyfél- és beszállító-import, hely az ütemtervben) két rövid sor, külön `docs:` commitban; a Catalog, Customers és Purchasing `details.md` „Nyitott feladatok” egy-egy tétele.
- Főbb megállapítások és javaslatok (jóváhagyásra):
  - Az első szelet javaslata az **ügyfélimport CSV-ből**: a Customers adatmodellje teljes a terv mezőihez (a pont és az összes költés a Loyalty/POS hiánya miatt kimarad), a Catalog termékmodellje viszont ma csak cikkszámot, nevet, leírást, aktív jelzőt és kategóriát tárol (vonalkód, ár, ÁFA, márka, mértékegység nincs), így a termékimport alig lenne használható.
  - A célmodulok írási útja ma a vezérlőben és a `Http\Requests` osztályokban él (a `Services` alatt csak a törlés van), ezért a „validáció ugyanaz, mint a kézi felületen” csak úgy teljesül, ha minden célmodul kivonja egy saját szolgáltatásba (`CustomerWriter`, `SupplierWriter`, `ProductWriter`).
  - Szerződés: közös `ImportTarget` a Core `Contracts\Import` alatt, tag-alapú regisztrációval, amelyet a célmodulok valósítanak meg; az Import így nem függ egyik célmodultól sem (nincs modul-ciklus, új célpont az Import módosítása nélkül). Alternatíva (modulonkénti írási szerződés) a 6.1 pontban, döntés az Architektnél (D2).
  - Egyik célmodul sem egyedi a természetes kulcson (a termék cikkszáma kivétel); a kétértelmű találat hiba (`ambiguous_match`), nem találgatás. A `products` csomagkorlátot ma egyetlen modul sem ellenőrzi létrehozáskor.
  - A terv nem mondja meg, melyik forrásprogram melyik formátumot adja; ezt a tulajdonostól érkező mintafájl dönti el, a dokumentum ezt nem találja ki.
  - QA-javítások (PR #87 review): a kulcs-normalizálás tárolása új döntésként (D20, az I1 indulása előtti feltétel: normalizált, indexelt `tax_number_key` ügyfélnél és beszállítónál, a név- és cikkszám-egyezés indexjelöltekre és a DB azonosságára épül), az ügyfélkulcs-sorrend indoklása (D21), forrás-lista és Inventory-megjegyzés pontosítva, a naplózó osztály neve (`App\Logging\SensitiveDataRedactor`), ISO-8859-2 az I1 hatókörben, az elfogadási feltételek #9, #10 (hibás sor), új #28 és #29.
- Eltérés a megszokottól: a `docs/fountaintrade-plan.md` az `AGENTS.md` szerint a `stock-manager-app` terv-ágának változatlan másolata; a két hivatkozás-sor ott nincs, a tár másolata ezzel eltér (a megrendelő kérése; külön `docs:` commit, hogy a terv forrásába szükség esetén átvihető vagy visszaállítható legyen).
- Kipróbálva: `docker compose run --rm -T ci lint` zöld (Pint, `composer audit`, `ft:i18n:check`: 1403 kulcs, `scripts/check-agents-size.sh`: gyökér 30 052 bájt a 32 768-ból, 0 lánc-figyelmeztetés); a gyökér `AGENTS.md` nem változott. Mojibake- és CRLF-ellenőrzés az új fájlon: nincs. A dokumentum relatív hivatkozásai és a benne hivatkozott fájlok léte ellenőrizve.
- Nincs kipróbálva / nem igazolt: a `static`, `tests`, `frontend`, `deploy` lépés helyben nem futott (docs-only; a GitHub `CI Gate` futtatja). Az XLSX/XLS-könyvtárak PHP 8.5-kompatibilitása, licence, XXE- és memóriaviselkedése; a Windows-1250 és ISO-8859-2 felismerés valódi fájlokon; az egyes programok exportformátuma; az 1.x `ImportProfiles.php`, `SpreadsheetNumber` és `ProductRowNormalizer` tényleges viselkedése (az 1.x tár nem volt elérhető); a becslések.
- Következő: Zsolt és az Architekt döntése a 13. pont szerint (különösen D1 az első szeletről, D2 a szerződés alakjáról); utána az I0 (Core `Contracts\Import`, Architekt), majd az I1 két ágon (Import motor, Customers célpont).

### 2026-12-05, Claude, bérlői időzóna Core-szerződés és POS időpontok (`feat/tenant-timezone-contract`)
- Kiindulás: `main` (`90a6e48`), a #80 utáni állapot. A Pos „Szerződés-igény” (bérlői időzóna) lezárva.
- Már megvolt (nem építettem újra): `core_tenant_profiles.timezone` (`string(64)`, alapérték `Europe/Budapest`; a regisztráció a kért vagy az ország `default_timezone` értékét tölti). Új oszlop, migráció és beállításkulcs ezért nincs; a `tenants.settings` csak a `locale`-t tartalmazza, a `core.tenant-settings` flag mögötti végpont ezt írja, időzónát nem.
- Készült:
  - Core: `Contracts\Tenancy\TenantTimezone` (`current()`, `forTenant(int)`, `isValid()`, `DEFAULT`) és `Tenancy\ProfileTenantTimezone` (`scoped` kötés: a `TenantContext`-et befogó példány a worker-reset – `forgetScopedInstances()` – után újra épül, így a sorfeladatok között nem szivárog bérlői időzóna; a QA találata, `test_a_scoped_context_reset_between_jobs_never_leaks_the_previous_tenant_timezone`, a javítás előtti kódon bukott). Érvényesség: pontos egyezés a `DateTimeZone::ALL` listával; hiányzó profil, érvénytelen érték vagy bérlő-kontextus nélkül `Europe/Budapest`, kivétel nélkül. A `forTenant` a nyilvános nyugtához kell (a kontextus a `ReceiptService::byToken` után már nincs beállítva).
  - POS: `SaleController`, `ReceiptController` (nyilvános és nyomtatási nézet), `DailyClosingController`: az `IntlFormatter::formatDateTime` a bérlői időzónát kapja; csak megjelenítés, a nyers `*_at` érték és a tárolás UTC. Az `IntlFormatter` maga nem változott.
  - Napi zárás és „mai nap” vizsgálata: a `DailyClosingService`, a `between` lekérdezések, a `StoreDailyClosingRequest` és az `index` az alkalmazás időzónáját (UTC) használja, a `Checkout` ÁFA-napja magyar bérlőnél Budapest. **Szándékosan nem változtattam**: az átállítás a mentett zárásokat (`closing_date`, UTC határral számolt összegek), a duplikált-zárás ellenőrzést, a `CashBook::dailySummary`-t és a ReceiptData napi előnézetét is érinti. Következmény: egy 00:30-kor (Budapest) rögzített eladás a nyugtán a Budapest szerinti napon látszik, a napi zárásban az UTC nap alatt; a záráslistán a `closing_date` (UTC-nap) és a `closed_at_formatted` (bérlői zóna) ezért eltérhet; dokumentálva a Pos `details.md`-ben.
  - Viselkedésváltozás: bérlői profil nélküli bérlőnél az eddigi UTC helyett `Europe/Budapest` látszik (a `PosDisplayTest` várt ideje 15:30 → 16:30).
  - Bérlőbeállítás-felület nem készült: nincs meglévő tenant-settings Vue oldal és időzóna-végpont, a módosítás a bérlőprofil-szerkesztővel együtt kerül sorra.
- Szerződésváltozás: Core: új `TenantTimezone` szerződés (kizárólag bővítés, visszafelé kompatibilis; Architekt-hatáskör, a megrendelő jóváhagyta). Nincs esemény-, tábla- vagy migrációváltozás; throttle-értékek változatlanok. Dokumentálva: `docs/modules/Core/details.md`, `docs/modules/Pos/details.md`, a két modul `CHANGELOG.md` és `handoff-log.md` fájlja, `ft-i18n` skill.
- Kipróbálva: `TenantTimezoneTest` (érvényes, hiányzó, érvénytelen, kontextus nélkül, két bérlő két időzónával, Budapest nyári/téli idő és az átállások, magyar újév UTC-ben még az előző nap) és `TenantTimezoneDisplayTest` (POS: más időzóna + UTC tárolás, profil nélkül Budapest, két bérlő, nyilvános nyugta munkamenet nélkül, zárásidő): 23 teszt zöld. POS + ReceiptData + Core Tenancy tesztkészlet: egy bukás (a fent jelzett UTC→Budapest várt idő), javítva. `scripts/check-agents-size.sh` OK, Pint tiszta. Teljes helyi CI (`docker compose run --rm -T ci`, a merge előtti fejen): zöld – Pint, `ft:i18n:check`, PHPStan + phpat, PHPUnit 1490 teszt / 8512 assertion, `composer audit`, AGENTS.md méret, `vite build`, `vp check`, `vue-tsc`, shellcheck + bats, compat. Az `origin/main` (#85, csak dokumentáció) egyesítése után csak az AGENTS.md méret-ellenőrzés futott újra. A szál átvétele után a végső fejen újra futott (időkorláttal, lépésenként): `ci lint` (Pint, `composer audit`, `ft:i18n:check`, AGENTS.md méret), `ci static` (PHPStan + phpat: nincs hiba), `ci frontend` (`vite build`, `vp check`, `vue-tsc`) és a releváns PHPUnit-kör (Pos, ReceiptData, Core Tenancy és Audit): 213 teszt / 1919 assertion zöld. A teljes tesztkészletet a GitHub `CI Gate` futtatja a PR-on.
- A „beragadt” CI valószínű oka (az eredeti futás naplója nem volt meg, az átvételkor nem maradt beragadt konténer): nem végtelen ciklus vagy blokkoló teszt, a releváns tesztek lefutnak. A Windows bind mount (9p) miatt a lépések nagyon lassúak (a `composer install` autoload-generálása több perc és lemez-I/O-ra vár, a `vite build` ~2 perc 43 mp, a 213 tesztes kör 438 mp), így a teljes `ci` futás órákig tarthat, és egy 10 perces eszköz-időkorlát „beragadásnak” látszik. Javaslat: a CI-t mindig időkorláttal, lépésenként futtatni.
- QA-javítás (PR #86 review): a `TenantTimezone` kötése `singleton` helyett `scoped` (a singleton az első feloldáskor befogta volna a scoped `TenantContext`-et, és a worker-reset után a következő job a régi bérlő időzónáját olvasta volna). Új teszt: `test_a_scoped_context_reset_between_jobs_never_leaks_the_previous_tenant_timezone` (feloldás A bérlőnél, `forgetScopedInstances()`, B bérlő kontextus, `current()` B zónája); a javítás előtti kódon bukott (`Asia/Tokyo` az elvárt `Europe/Berlin` helyett), a javítás után zöld. A QA-javítás után újra: `ci lint`, `ci static` zöld, a releváns PHPUnit-kör (Pos, ReceiptData, Core Tenancy és Audit) 214 teszt / 1921 assertion zöld.
- Nincs kipróbálva: böngészőben; a `compat` lépés (git worktree miatt kimarad, a GitHub `CI Gate` futtatja); NAV hívás nem történt; nem Budapest időzónájú bérlő kézi végigjátszása.
- Következő: a bérlőprofil módosító végpontja és felülete az időzóna szerkesztésével (`TenantTimezone::isValid()`, audit); a napi zárás határa és a „mai nap” a bérlői időzónában (zárások, Cash, ReceiptData egyeztetése, adatátvezetési terv); a Cash, Reports és ReceiptData időpont-megjelenítése használhatja a szerződést.

### 2026-12-05, Claude, dokumentáció: NAV eNyugta kerekítési szabály igazolása és a handoff-napló sérült karakterei (`docs/nav-rounding-and-mojibake`)
- Kiindulás: `main` (`90a6e48`, #81 és #82 után). Kód nem változott; csak dokumentáció.
- Készült:
  - A) A #82 kerekítési döntésének spec-szintű ellenőrzése. Új szakasz: `docs/modules/ReceiptData/details.md`, „NAV kerekítési szabály – igazolás” (források, kérdésenkénti igazolt állítások, összevetés a ReceiptData és a POS `VatCalculatorService` megvalósításával, nyitott pontok, a beküldő építésének kötései). Fő eredmény: a NAV nyugta-adatszolgáltatás (`/receipt/create`, leírás v1.3, 2026-08-31) ÁFA-kategóriánként **csak bruttó** összeget kér (`saleDocument` ≥ 0, `modifyingDocument` előjeles, max. 2 tizedes), nettó és ÁFA mező nincs; ezért a #82 „nincs újrakerekítés” döntése a NAV felé nem hordoz kerekítési kockázatot. **Egyezik, eltérés nem található, kód nem változott.** A modul `AGENTS.md` kerekítési szabály sora és a `details.md` „Döntések” szakasza igazodott (a „nincs igazolva” mondat helyett a tényleges eredmény).
  - B) A „Billingo statikus CI-javítások” (2026-12-02) bejegyzés (5 sor, 40 karakter) nem duplán kódolt (cp1250→UTF-8) volt, hanem **U+FFFD helyettesítő karakterekre cserélt** (az eredeti bájtok már az f0669e9 commitban is elvesztek). A keresőszkript (a scratchpadben, a tárba nem került) az összes `docs/**/*.md` és `modules/**/*.md` fájlra: cp1250-visszafordítással javítható sor 0; U+FFFD-t csak ez az 5 sor tartalmaz. Ezért a visszafordítás nem alkalmazható; a 40 karaktert a magyar szövegkörnyezetből állítottam vissza kézzel (pl. `jav_t_sok` → `javítások`, `ellen_rz_s` → `ellenőrzés`), a bejegyzés többi része változatlan.
- Kipróbálva:
  - NAV-források (csak publikus, NAV-API hívás nélkül): a `nav-gov-hu/eRECEIPT` tár leírása (v1.3 PDF, szövegkinyerés `pdftotext`-tel), a `receipt-if-schema-v1.1.1.xsd` és `v1.1.xsd` (`xs:assert` 0 db, „kerek” szótő a leírásban és a sémában 0 találat), a NAV hivatalos GYIK-ja (1–2. oldal), a tár README-je és a #74, #89 vita oldalszövege.
  - Mojibake-ellenőrzés: minden `docs/**/*.md` és `modules/**/*.md` fájl soronként; a javítás utáni állapotban egyetlen U+FFFD sincs. A diff a `docs/handoff-log.md`-ben pontosan az 5 sort érinti, a fájl mérete 333 640 → 333 600 bájt (−40: 40 hárombájtos U+FFFD helyett 40 kétbájtos magyar betű); a gyökér `AGENTS.md` változatlan (30 052 bájt).
  - Helyi CI (`docker compose run --rm -T ci`): zöld – Pint, `composer audit`, `ft:i18n:check`, `AGENTS.md` méret-ellenőrzés, PHPStan + phpat, PHPUnit 1467 teszt / 8465 assertion, `vite build`, `vp check`, `vue-tsc`, shellcheck + bats; a `compat` lépés a git worktree miatt kimaradt.
- Nincs kipróbálva / nem igazolt:
  - Az 5 forintos készpénz-kerekítés kezelése az adatszolgáltatásban; hogy a NAV a `total` és a kategóriák összegét, a darabszámokat és a tűrést ellenőrzi-e; az Áfa tv. ÁFA-kerekítési szabálya (a törvényszöveg nem lett lekérve); hogy a v1.3 leírás a `v1.1.1` sémát használja-e. Mindez a `details.md`-ben „nem igazolt”-ként szerepel.
  - A visszaállított 40 karakter nem gépi visszafordítás eredménye, hanem szövegkörnyezetből következtetett (a szöveg egyértelmű magyar, de az eredeti bájtok nem hozzáférhetők).
  - NAV sandbox hívás nem történt; a `compat` lépés a git worktree miatt a helyi CI-ban kimarad (a GitHub `CI Gate` futtatja).
- Következő: a NAV-beküldő építésekor a kategóriasorokat NAV-kategórianév szerint össze kell vonni (`EPGP0020`: egy kategória egyszer szerepelhet), a `saleDocument` nem lehet negatív, az összeg egész minor unitból (`N.00`) készüljön; az 5 forintos kerekítés és a `total`-ellenőrzés tűrése a NAV sandboxban igazolandó, vagy a NAV-tól (`enyugta@nav.gov.hu`, GitHub-vita) kérdezendő.

### 2026-12-05, Claude, audit: meghívó újraküldés/visszavonás és NAV hitelesítő mentés (`feat/audit-invitations-nav-credentials`)
- Kiindulás: `main` (`85d1521`). A meglévő audit mechanizmust használja (`Core\Contracts\Audit\AuditLog`, `core_audit_logs`, `RecordAuditEvent`, `docs/audit.md`); új infrastruktúra nem készült.
- Készült:
  - A) Meghívó: a létrehozás (`tenant.invitation.created`) és a visszavonás (`tenant.invitation.revoked`) már naplózódott; az újraküldés (azonos címre újabb meghívó, a régi csendben lecserélődött) nem. Új `Core\Events\TenantInvitationResent` és `tenant.invitation.resent` bejegyzés (új meghívó azonosítója, `replaced_invitation_ids`, aktor, bérlő, szerep, idő). A `Created`/`Resent`/`Revoked` kontextus `email_hash`-t (SHA-256, kisbetűsített cím) kapott a visszakereshetőségért; token és nyers e-mail nincs a naplóban. A bejegyzés a meghívó bérlőjéhez tartozik.
  - B) NAV hitelesítő: a mentési pont az Invoicing `EloquentNavTechnicalUserSettingsDirectory::save()` (a mentés egyetlen útja a NAV Incoming beállítási űrlapja az Invoicing tárán át; a ReceiptData csak olvassa a hitelesítő adatokat, a kódja nem változott). Új `Invoicing\Events\NavTechnicalUserCredentialsChanged` és `RecordNavCredentialsAudit`: `invoicing.nav_credentials.changed`, a `set` / `changed` / `removed` listákban csak mezőnevek (`login`, `password`, `tax_number`, `signing_key`, `exchange_key`), érték, hash vagy részlet soha; a nem változtató mentés nem naplózódik.
  - Log-redakció átnézve: a Monolog `redaction.keys` a `password`, `signing_key`, `exchange_key` kulcsot takarja (`LogRedactionTest` rögzíti); a `login` szándékosan nem takart (meglévő teszt). QA-javításként a `tax_number` is bekerült a kulcslistába (az audit sanitizer már takarta), a `LogRedactionTest` ezt is rögzíti.
  - QA-javítások (PR #81 review): (a) a `TenantInvitationService::create()` az audit eseményeket a levélküldés előtt adja ki, így levélhiba esetén is van `created` sor (a levélhiba kivétele változatlan; teszt: `test_an_invitation_is_audited_even_when_the_mail_cannot_be_sent`); (b) a ReceiptData csak olvassa a hitelesítő adatokat, a mentés egyetlen útja a NAV Incoming űrlap: a dokumentáció pontosítva; (c) a meghívó-teszt a log fájlban is keres nyers tokenre és e-mailre (hibás audit mellett); (d) `tax_number` a Monolog kulcslistán; (e) a mezők körét a `NavTechnicalUserCredentials::FIELDS` állandó adja (`configured()`, audit, űrlap), teszt zárja, hogy az állandón kívüli kulcs nem kerül az auditba. A `docs/modules/<Modul>/` szerkezetre (#83) átvezetve: a részletek a `details.md`-ben, a modulnaplók a `handoff-log.md`-ben vannak, a modul `AGENTS.md` fájlokat nem bővítettem.
  - Szerződésváltozás: Core: új `TenantInvitationResent` esemény; `TenantInvitationCreated` és `TenantInvitationRevoked` opcionális, utolsó `emailHash` paramétert kapott (visszafelé kompatibilis); `TenantInvitation::hashEmail()`. Invoicing: új esemény, a `NavTechnicalUserSettingsDirectory` aláírása nem változott. Nincs migráció, új tábla vagy beállításkulcs.
- Kipróbálva:
  - Helyi CI (`docker compose run --rm -T ci`): zöld – Pint, `ft:i18n:check`, PHPStan + phpat, PHPUnit 1459 teszt / 8161 assertion, `composer audit`, `AGENTS.md` méret-ellenőrzés, `vite build`, `vp check`, `vue-tsc`, shellcheck + bats; az utolsó (#83 és #84 utáni) merge-fejen futtatva. (Korábbi futások elbuktak: PHPStan egy rossz helyre került docblock miatt, majd egy log-teszt, mert a már feloldott `stack`/`single` csatorna nem vette át a teszt log útvonalát; `Log::forgetChannel()`-lel javítva.)
  - Új tesztek: `AuditTenantActivityTest` (újraküldés, visszavonás, bérlői elkülönítés `AuditLog::recent()`-tel, token és nyers e-mail nincs a naplótáblában és a log fájlban sem, levélhiba esetén is van `created` sor), `LogRedactionTest` (`tax_number` takart, `login` nem), `NavTechnicalUserCredentialsAuditTest` (első mentés, csak a módosult mező, változatlan mentés nem naplózódik, üres érték `removed`, aktor nélküli mentés, két bérlő elkülönítése, hibás audit nem töri a mentést és a log fájlban nincs nyers érték), `NavIncomingSettingsTest` (HTTP mentés audit sorral, üres mezők nem naplózódnak).
- Nincs kipróbálva: a `compat` lépés (git worktree miatt kimaradt a konténerben; a GitHub `CI Gate` futtatja); böngészős ellenőrzés (nincs felületi változás); NAV hívás nem történt; törlés művelet a NAV hitelesítőn nem létezik, ezért csak az üres értékre állítás (`removed`) tesztelt; audit-olvasó felület nincs (a napló írása kész).
- Következő: audit-olvasó felület (Admin modul); ha a NAV hitelesítő törlése bekerül, ugyanezt az eseményt kell használnia.

### 2026-12-05, Claude, eNyugta: nettó / ÁFA / bruttó bontás az előnézeten (`feat/receipt-net-vat-breakdown`)
- Kiindulás: `main` (`85d1521`, #80 után). A #74 QA-ból halasztott pont: a nyugta tételeinek nettó / ÁFA / bruttó bontása ÁFA-kategóriánként.
- Már megvolt (nem építettem újra): a POS tételenként tárolja a nettót, az ÁFÁ-t és a bruttót (HUF, egész forint, `net + vat = gross`; a `Checkout` a `VatCalculator::fromNet`-tel, fél felfelé kerekítve számol, a `ProcessReturn` az utolsó darabnál a maradékot adja); a `Money` minor unit egész szám; a mentett NAV ÁFA-megfeleltetés és a `BuildReceiptDataPreview` kategóriába sorolása. Hiányzott: az előnézet csak bruttót összegzett, nettó és ÁFA nem volt benne, és nem ellenőrizte, hogy a tételek összege egyezik-e a bizonylat végösszegével.
- Készült: kategóriánként és összesen nettó / ÁFA / bruttó (eladás, módosító bizonylat, összes), egész számokkal (`VatAmounts`), a bucket a forrás szerint (nem az előjel szerint); új `amount_inconsistency` blokkoló (tétel `net + vat ≠ gross` vagy tételösszeg ≠ bizonylat-végösszeg); a hiányzó megfeleltetés a meglévő blokkolóval, kivétel nélkül jelenik meg; az előnézeti táblázat és az összesítő nettó / ÁFA / bruttó oszlopokat kapott (hu/en, szerveroldali `Money::format`, ezres tagolás); a három már nem használt fordítókulcs (`sales`, `modifications`, `total`) törölve.
- Kerekítési döntés: nincs újrakerekítés; a kategória-összeg a kiállított bizonylatok tételenként kerekített értékeinek egész számú összege (a kiállított nyugta az irányadó, így a NAV ugyanazt látja, mint a vevő). Az ÁFA a kategória-nettóból újraszámolva eltérhetne (3 × 101 Ft, 27%: 81 vs. 82). Részletek: `modules/ReceiptData/AGENTS.md`.
- Szerződésváltozás: `ReceiptDataPreview` (modulon belüli, additív) – lásd `docs/modules/ReceiptData/details.md`; más modul nem használja.
- Kipróbálva: ReceiptData tesztek 32 teszt / 565 assertion (új `ReceiptDataVatBreakdownTest`: vegyes 27% / 5%, a kategória-ÁFA nem számolódik újra, darabokban visszavett tétel nullára kerekedik, üres nap és nulla összegű tétel, hiányzó megfeleltetés, ellentmondó tárolt összegek, hu/en formázás, bérlő-elkülönítés); teljes helyi CI (`docker compose run --rm -T ci`) zöld: Pint, `ft:i18n:check`, PHPStan + phpat, PHPUnit 1454 teszt / 8293 assertion, `vite build`, `vp check`, `vue-tsc`, shellcheck + bats (a `compat` a worktree miatt kimaradt). A CI két korábbi futása hibát jelzett (három, már nem használt fordítókulcs; egy hiányzó `TestResponse` generikus típus a tesztben), mindkettő javítva. NAV hívás nem történt.
- Nincs kipróbálva: NAV sandbox hívás; tényleges beküldés (nincs beküldő osztály); a `compat` lépés a git worktree miatt a helyi CI-ban kimarad (a CI Gate a GitHubon futtatja); böngészős kép az új táblázatról.
- QA-javítások (a main-nel való egyesítés után): a modul-`AGENTS.md` tömör (a kerekítési szabály és a bontás a `docs/modules/ReceiptData/details.md`-ben, a modulnapló a `docs/modules/ReceiptData/handoff-log.md`-ben); a táblázat sorkulcsa egyedi (sorszámot is tartalmaz); a Vue props a teljes payloadot deklarálja; az oszlopfejlécek jelzik, hogy az érték eladás − visszáru. A nulla összegű tételsor továbbra is megjelenik kategóriasorként (szándékosan hagyva: a NAV-payload még nem tisztázta, kell-e nulla értékű sor; a kihagyása döntés a payload-építéskor).
- Következő: bizonylatsorszám és eredeti/módosító kapcsolat bevonása (`receipt_serial_mapping`, `modifying_document_serials`), NAV-payload építés és sandbox-validálás; a nulla összegű tételsor kezelése a NAV elvárása szerint; a NAV elvárt kerekítési módjának igazolása a hivatalos specifikációból beküldés előtt.

### 2026-12-05, Claude, `laravel/framework` minimum `^13.44.1` (GHSA-c25c-x5r7-2v5m / CVE-2026-142610) és `composer audit` a CI-ben
- Kiindulás: `main` (`85d1521`), ág: `fix/laravel-ghsa-c25c-x5r7-2v5m`. A `composer.lock` már `laravel/framework` v13.44.1-en volt (javított), a `composer.json` megkötése viszont `^13.17`: friss lock nélküli telepítés sérülékeny verziót húzhatott volna. A hiba: a `multiple_of`, valamint a más numerikus mezőhöz hasonlító `gt/gte/lt/lte` szabályok korlátlan kitevőjű számbemenetre (pl. `1e999999`) memóriát/CPU-t fogyaszthatnak; javítva a 13.x ágon a 13.44.1-től.
- Készült:
  - `composer.json`: `laravel/framework` `^13.44.1`. A `composer.lock`-ban **csak a `content-hash` változott** (`e67674190c2854bd68eb47275ffc5623` → `29cdccf1971b4cec43f949466776f948`); a telepített verzió és az összes csomag változatlan. A `composer update --lock` a lock-fájlt teljesen újraformázta (a tárban lévő lock nem Composer-formátumú: `'`/`>` escape-ek, extra szóközök, más csomagsorrend), ezért a friss lockból csak a `content-hash` került át; a két lock csomagnév szerint összevetve, a `content-hash` nélkül, 163 csomagon (122 + 41 dev) azonos.
  - Kód-audit: a `app/`, `modules/*/src`, `routes/`, `database/`, `config/` és `tests/` alatt **nincs** `multiple_of`, `gt`, `gte`, `lt`, `lte` szabály (sem string, sem tömb, sem `Rule::` formában; az egyetlen találat egy `'lt'` országkód a `CountryVatSeeder`-ben). Ezért nem került védelmi korlát vagy új teszt a kódba; a framework-javítás a megkötéssel biztosított.
  - `composer audit --locked --no-interaction` a `lint` CI-lépésben (`docker/ci/run.sh`, a Pint után; a workflow ezt hívja, a lépés neve frissült, a `README.md` lépéslistája is). Jelenleg „No security vulnerability advisories found”, tehát ismert, nem javítható tanács nem töri el. Következmény: a jövőben egy újonnan közzétett tanács a zárolt csomagra a `lint` jobot (és így a `CI Gate`-et) pirosra váltja addig, amíg a csomag frissül, vagy a tanács tudatosan ki nem kerül a `composer.json` `config.audit.ignore` listájára (indoklással).
- Kipróbálva: `composer validate --strict --no-check-publish` zöld; `composer show laravel/framework` v13.44.1; `composer audit` és `composer audit --locked` „No security vulnerability advisories found”; a teljes helyi CI eredménye alább, a PR-ben.
- Nincs kipróbálva: a `compat` lépés a worktree miatt kimarad a helyi CI-ban (a GitHub `CI Gate` futtatja); a `1e999999`-es bemenet viselkedése nem lett tesztelve, mert nincs érintett szabály a kódban.
- Következő: ha valaha `multiple_of` vagy numerikus mezőt összehasonlító `gt/gte/lt/lte` kerül a kódba, előtte `bail|numeric|min|max` korlát és `1e999999`-es teszt (422) kell; a Dependabot/Renovate-szerű automatikus frissítés még nincs (javaslat).

### 2026-12-05, Claude, dokumentáció: `APP_KEY` rotáció, pilot ellenőrzőlista, modul-`AGENTS.md` méret (`docs/app-key-pilot-agents-size`)
- Kiindulás: `main` (`85d1521`), ág: `docs/app-key-pilot-agents-size`. Kód nem változott; egy kis ellenőrző szkript és a CI-bekötése készült.
- Készült:
  - `docs/app-key-rotation.md`: mit titkosít az `APP_KEY` (három `encrypted:array` mező: `tenants.secrets`, `invoicing_provider_settings.credentials_by_provider`, `invoicing_nav_technical_user_settings.credentials`; a Fortify 2FA-mezői; sütik és CSRF; aláírt URL-ek), mi **nem** követi az előző kulcsokat (passkey-azonosító: `PASSKEYS_USER_HANDLE_SECRET`, alapértéke az `APP_KEY`; a Billingo eladói és vevő ujjlenyomata; a hozzájárulási napló IP-hash-e), a rotáció esetei, előfeltételek, kétfázisú (`APP_KEY` + `APP_PREVIOUS_KEYS`), egyfázisú és vészhelyzeti eljárás, hatások, ellenőrző lista, visszaállítás, kapcsolat a mentéssel (az `APP_KEY` nincs a mentésben), RPO ≤ 5 perc és RTO ≤ 30 perc.
  - `docs/pilot-install-checklist.md`: felelősök, kiadás előtti (DoD R1–R6), gazdagép és környezeti változók (értékek nélkül), telepítés és migrációk (expand/contract), feature flagek (`ft:flag:enable <flag> --platform|--tenant=|--user= --reason=…`; a `core.invitations` lépésenkénti böngészős végigkattintása, szűk hatókörrel, utána `--platform`), NAV sandbox és az éles váltás feltételei, `register-software`, mentés és visszaállítási próba, monitoring, biztonsági alapok, visszaállási terv.
  - Modul-`AGENTS.md` méret: a Codex a láncot (gyökér + modul) 32 KiB-ig olvassa; a gyökér 30 974 bájt volt, így a modulfájlból 1 794 bájt jutott el (Core 3%, Invoicing 5%; a ReceiptData „Szabályok” szakasza a fájl végén soha). A modulfájlok hosszú részei a `docs/modules/<Modul>/details.md` és `handoff-log.md` alá kerültek, **változatlan tartalommal** (a nem üres sorok halmaza egyezik, kivéve az „Átadási napló” fejléceket és négy Core-sor relatív hivatkozását); a modulfájl most 0,9–2,0 KiB (cím, felelős, cél, szabályok, szerződés-igények, hivatkozás). A gyökérből a `module.json`-tábla a `docs/module-system.md`-be került (30 974 → 30 052 bájt). Leírás, mérés és a régi hivatkozások fordítása: `docs/module-docs.md`.
  - `scripts/check-agents-size.sh` (+ `scripts/tests/check-agents-size.bats`, 6 eset): hiba, ha a gyökér > 32 768 bájt; figyelmeztetés, ha egy modul lánca túllépi (`--strict`: hiba). A `docker/ci/run.sh` `lint` lépése futtatja (így a GitHub `lint` job is), a shellcheck és a bats a `deploy` lépésben.
  - Skillek: `ft-handoff`, `ft-module-scaffold` (a sablon a tömör modulfájlt és a `docs/modules/<Modul>/` szerkezetet írja le), `ft-module-boundaries`, `ft-feature-flags`, `ft-security` (hivatkozás a rotációs runbookra); a gyökér `AGENTS.md` rövid hivatkozásai.
- Kipróbálva:
  - Eldobható kulcsokkal, helyi konténerben: `APP_KEY=<új>` + `APP_PREVIOUS_KEYS=<régi>` mellett a régi kulccsal titkosított érték olvasható; az új kulccsal titkosított érték a csak régi kulcsos titkosítóval nem; `APP_PREVIOUS_KEYS` nélkül `DecryptException`.
  - `docker compose run --rm --no-deps -T ci deploy` (shellcheck + bats, benne a 6 új eset): zöld. A szkript kézzel is: `--limit` és `--strict` ágak, a gyökér-túllépés kilépési kódja 1.
  - A módosítás előtti és utáni modulfájlok sor-összevetése (szkripttel), és az összes módosított és új `.md` relatív hivatkozásának feloldása.
  - Helyi CI (`docker compose run --rm -T ci lint static tests frontend deploy`): Pint, `ft:i18n:check` (1397 kulcs), az új méretellenőrzés (gyökér 30 052 bájt, 0 lánc-figyelmeztetés), PHPStan + phpat, PHPUnit 1446 teszt / 7989 assertion, vite build, `vp check`, `vue-tsc` és a shellcheck zöld. A futást a háttérfeladat időkorlátja a bats 70. esetén megszakította, ezért a `deploy` lépés (shellcheck + bats, 95 eset) külön lefutott: zöld.
- Nincs kipróbálva:
  - A kulcsrotáció a `ft-deploy` kék-zöld telepítővel, valódi VPS-en, böngészős munkamenet-megtartással, passkey-vel, 2FA-val és NAV sandboxszal; az `key:generate --show` az éles image-en.
  - A pilot lista lépései valódi VPS-en; a `docker compose … exec` pontos alakja az éles projektben; a `ft:reference:seed` az első telepítés után; a TLS (az edge csak HTTP-t szolgál).
  - Futó Codex: a `codex debug prompt-input` nem futott, a láncméretek bájtszámításból valók.
  - A `compat` lépés a git worktree miatt a helyi CI-ban kimaradt (a `CI Gate` a GitHubon futtatja).
- Következő (új funkció, ebben a PR-ban nem készült):
  - Újratitkosító parancs (javasolt név: `ft:crypto:reencrypt`, még nem létezik): a három `encrypted:array` mező és a 2FA-mezők olvasása és visszaírása az aktuális kulccsal, bérlőnként, idempotensen; ennek hiányában az előző kulcsok az `APP_PREVIOUS_KEYS`-ben örökre maradnak.
  - `compose.prod.yaml` (`x-app-environment`) és `.env.example`: `APP_PREVIOUS_KEYS` és `PASSKEYS_USER_HANDLE_SECRET` átadása (Architekt/DevOps). Nélkülük az éles rotáció előző kulccsal nem hajtható végre, és a rotáció a passkey-eket érvényteleníti. Az első éles telepítés előtt `PASSKEYS_USER_HANDLE_SECRET` rögzítendő.
  - A `ft-deploy` csak újabb verziót telepít: a környezetváltozás-only módosítás élesítésének módja (rotációhoz) eldöntendő.
  - Az image-kiadási workflow (GHCR, cosign, SBOM), a TLS-lezárás az edge-en, a riasztás sikertelen telepítésre és mentésre, a hibafigyelés bekötése.
  - Ha egy modul lánca a 32 KiB-ot közelíti (a `Customers` 710, az `Inventory` 744 bájt szabad), a modulfájlból a hosszabb szabályokat a `details.md`-be kell vinni; a Boost-blokk bővülése a gyökérből veszi el a helyet.

### 2026-12-05, Claude, közös javító PR: hibaoldalak és felület-csiszolás (`fix/error-pages-and-ui-polish`)
- Kiindulás: `main`, ág: `fix/error-pages-and-ui-polish`. A forrás a két helyi böngészős kipróbálás (2026-12-04/05) hibalistája.
- Kipróbálások eredménye (2026-12-04/05):
  - Boost-frissítés: az `AGENTS.md`-t nem módosítja.
  - Meghívók: flag, küldés, elfogadás rendben; mobilon is rendben.
  - ReceiptData: eladás, visszáru, sztornó, napi előnézet és a blokkolók rendben.
  - NAV sandbox: az Online Számla token-csere sikerült; az eNyugta `/auth/token` a #79 után HTTP 200; a `/vat-category/list` 6 kategóriát adott; az `/issuing-software/list` 0-t, a `register-software` után 1-et (`Vendolum`, a sandboxban valószínűleg nem törölhető).
  - Titokszivárgás: 0 találat a naplókban, az adatbázisban, a Redisben és a felületen.
- Készült:
  - A1–A3 hibaoldalak: nem volt közös minta, ezért egy egységes oldal készült a 401, 403, 404, 410, 419, 429, 500 és 503 állapotra (`app/Exceptions/ErrorPage`, `RenderClientErrors`, `resources/views/errors/page.blade.php`; en/hu tegező szöveg a `lang/*.json` `errors.page.*` kulcsain, Vendolum arculat, nyelv a kérés nyelvéből). A 429 oldal a `Retry-After` alapján írja ki a várakozást („Próbáld újra X másodperc múlva.”). Inertia-kérésnél a 429 átirányít vissza és fordított toastot ad a nyers párbeszédablak helyett. Szivárgás nincs: az 5xx oldal csak a hivatkozási azonosítót mutatja; a 403/410 saját üzenete csak akkor jelenik meg, ha az `abort()` kapott üzenetet. A lejárt/felhasznált meghívó (410) debug módban is kis oldal (nem ~1 MB Symfony-oldal), a rossz fiókkal elfogadott meghívó (403) ugyanezt kapja. JSON/API kérés változatlan.
  - B: a `NavTaxpayerId` közös segéd (első 8 számjegy) a `NavReceiptAuthToken`, a `vat-category/list` és az `issuing-software/*` hívásokban; a formázott adószám már nem ad `EPGP9001`-et.
  - C: a beállítási oldal a mentett ÁFA-megfeleltetést NAV-hívás nélkül, a DB-ből listázza (kis, tiszta változtatás); a cserekulcs-megjegyzés csak a `modules/ReceiptData/AGENTS.md`-ben van (az eNyugta token-kérés nem használja a cserekulcsot), felületen nem.
  - D: a meghívólista állapotot (függőben / lejárt / elfogadva) és üres állapotot kapott, en/hu.
  - E1: `attributes` fordítások (hu, en), csillagos kulcsokkal (`lines.*.unit_price`). E2: a POS időpontjai az `IntlFormatter`-rel formázottak az **alkalmazás időzónájában** (a Core nem ad szerződésen át bérlői időzónát; Szerződés-igény a Pos `AGENTS.md`-ben). E3: a napi előnézet összegei szerveroldalon, `Money::format`-tal formázottak (a böngésző `Intl` a magyar négyjegyű számot ezres tagolás nélkül írja); a számítási logika nem változott.
  - F: az `ft-feature-flags` skill leírja, hogy a `ft:flag:enable|disable` `--platform` / `--tenant=` / `--user=` nélkül hibával áll le (példaparancsokkal); az `ft-security` skill a hibaoldal-leírást kapta.
- Throttle-megfigyelés: tiszta futásban a 11. kérés kapott 429-et, két ablakhatár-kísérletben egyszer a 13. A limiter (`nav-sandbox`, `Limit::perMinute(10)` felhasználónként) a gyorsítótárban az első találattól számolt ablakkal működik, nem percre igazítottal; a 13. találat ezért valószínűleg az ablak lejárta/újraindulása a kísérlet közben. A beállításon nem változtattam, és a konfiguráció nem mond ellent ennek.
- Kipróbálva:
  - Helyi CI (`docker compose run --rm -T ci`): Pint, `ft:i18n:check`, PHPStan + phpat, PHPUnit 1446 teszt / 7989 assertion mind zöld; a teljes futás a `vp check` formázási hibájánál állt meg (`Settings.vue`), ezt `vp check --fix` javította, majd a `frontend` lépés (vite build, `vp check`, `vue-tsc`) és a `deploy` lépés (shellcheck, bats) külön zölden lefutott, a PHPStan egy korábbi tesztbeli `collect()` sablonhiba javítása után szintén külön újra. A `compat` a worktree miatt kimaradt.
  - Új és módosított tesztek: `ClientErrorPagesTest` (hu/en 401, 403, 404, 410, 419, 503, 429 `Retry-After`-del és egyes számmal, Inertia-toast, JSON változatlan, nincs szivárgás), `TenantInvitationTest` (állapot, üres lista, 410/403 debug módban), `NavReceiptAuthTokenTest` (formázott és sima adószám → 8 számjegy), `ReceiptDataPreviewTest` (formázott összeg, mentett megfeleltetés NAV nélkül), `PosDisplayTest` (mezőnevek, dátumformátum).
  - Böngészőben (T3 előnézet, 390 px, helyi verem): a meghívólista három állapota; magyar 410 oldal; a 429 Inertia-toast magyarul a ReceiptData gombján („Túl sok kérés. Próbáld újra 16 másodperc múlva.” — kapcsolat nélkül, NAV-hívás nélkül kiváltva); a mentett ÁFA-megfeleltetés és az ezres tagolású összeg (`13 970 Ft`) az előnézeten; a POS-lista időpontja (`2026. dec. 5. 1:14`). A böngészős kipróbálás során derült ki, hogy a 429 toast angolul jelent meg magyar felületen (a nyelv nem a kérés nyelvére állt); ezt javítottam (`ErrorPage::throttleNotice` a kérés nyelvét használja), és újra kipróbáltam.
- Nincs kipróbálva: NAV sandbox hívás nem történt (a feladat tiltotta); a 429 és a 403 teljes oldal böngészős képe nem lett átnézve (tesztek fedik); a `compat` lépés a git worktree miatt a helyi CI-ban kimarad (a CI Gate a GitHubon futtatja); Codex-oldali skill-betöltés.
- Következő: a meghívó visszavonásának és újraküldésének auditja (az azonos címre újraküldött meghívó csendben lecseréli a régit; külön döntés); a bérlői időzóna Core-szerződés (Architekt) a POS időpontokhoz; QA átnézés a PR-en.

### 2026-12-04, Claude, ReceiptData: eNyugta `/auth/token` kérés javítása
- Kiindulás: `origin/main` (`47f2d63`), ág: `fix/receipt-data-auth-token-request`. A kipróbáló szál szerint a NAV eNyugta sandbox az `/auth/token` kérést HTTP 400 `INVALID_REQUEST` válasszal elutasította („a fejlécből hiányzik a `requestVersion`”), pedig az Invoicing oldali token-csere ugyanazokkal az adatokkal sikeres volt.
- Ok: a `NavReceiptAuthToken::requestXml()` a `requestVersion` és a `headerVersion` elemet `srv:` (`http://schemas.nav.gov.hu/NTCA/2.0/common/service`) névtérben írta. A NAV hivatalos eRECEIPT dokumentációja (a `nav-gov-hu/eRECEIPT` tár, `NAV_Nyugta_adatszolgaltatas_IF_specifikacio_v1.3.pdf` 2.1.1.1 és 5.1 pont; `receipt-if-schema-v1.0.xsd` és a `common-2.0.0-rc.2` `authservice.xsd`/`service.xsd`) szerint ezek az `auth:` (`http://schemas.nav.gov.hu/NTCA/2.0/common/authservice`) névtér elemei, a `srv:context` és az `auth:auth` után.
- Készült: a két elem `auth:` előtagra váltott (`modules/ReceiptData/src/Services/NavReceiptAuthToken.php`); új szerkezeti teszt a generált kérés-XML-re (`NavReceiptAuthTokenTest`), valódi titok nélkül. A többi eNyugta kérés (`vat-category/list`, `issuing-software/list`, `issuing-software/create`) átnézve: a spec 5. pontjának példáival egyezik (`srv:context` UUID `requestId`-vel, nincs verziómező), nem változott. A dokumentáció és a sandbox nem tért el egymástól.
- Kipróbálva:
  - A régi kódon az új teszt elbukik, a javítottal átmegy; a `NavReceipt` szűrésű tesztek (7 teszt) zöldek.
  - NAV SANDBOX (csak `bv-receipt-if.enyugta.nav.gov.hu`; az éles és az Online Számla végpont nem): a technikai felhasználót az alkalmazás saját `NavTechnicalUserSettingsDirectory` szolgáltatásán át mentettem egy helyi HU tesztbérlőnél (titkosítva). Token-csere: HTTP 200, siker; `vat-category/list`: HTTP 200, 6 kategória (0%, 5%, 18%, 27%, Alanyi adómentes, Egyéb); `issuing-software/list`: HTTP 200, 0 regisztrált szoftver; a megfeleltetés mentése (27% → `standard`) a friss katalógusból sikerült. A helyi DB-be a `CountryVatSeeder`-t futtattam az ÁFA-kulcsokhoz.
  - Titokszivárgás: a login, a jelszó, az aláíró- és a cserekulcs értékére 0 találat a `storage/logs`-ban, a compose-konténerek naplójában és az adatbázis érintett tábláiban (`invoicing_nav_technical_user_settings`, `tenants`, audit napló, sor, session, cache). A titokfájlokat a konténerből és a gazdagépről töröltem, a tesztbérlő hitelesítő adatait és megfeleltetéseit töröltem.
  - Helyi CI (`docker compose run --rm -T ci`): zöld – Pint, `ft:i18n:check`, PHPStan + phpat, PHPUnit 1394 teszt / 7340 assertion, `vite build`, `vp check`, `vue-tsc`, shellcheck + bats; a `compat` a git worktree miatt kimaradt (a konténerben a git-előzmény nem érhető el), a GitHub `CI Gate` futtatja.
- Nincs kipróbálva: `register-software` / `issuing-software/create` (írási művelet a NAV sandboxban, nem futott); a böngészős felület (a gombokat a vezérlő szolgáltatásain át, nem a felületen kattintva próbáltam); az `Invoicing` oldali token-csere ebben a körben nem futott.
- Következő: a QA a PR-t átnézi; a szoftverregisztrációhoz külön jóváhagyás kell.

### 2026-12-04, Claude, `AGENTS.md` kódolás és méret javítása
- Készült: a gyökér `AGENTS.md` duplán kódolt volt (az UTF-8 bájtokat cp1250-ként olvasták be, majd újra UTF-8-ban mentették: `Ă©` az `é` helyén, BOM-mal). Soronként visszafordítva (147 sor), a már helyes sor (Invoicing.Szamlazz) és a generált Boost-blokk szó szerint megmaradt (a blokk bájtra egyezik a visszafordított eredetivel). A BOM kikerült. A fájl 40 334 bájtról 30 974 bájtra csökkent (a Codex 32 KiB-os határa alatt, 1,8 KiB tartalékkal): a „Modul-összesítő” táblázat a `docs/module-overview.md` fájlba, a „Projekt-skillek” táblázat és a szerepkör-hivatkozás a `docs/project-skills.md` fájlba, a Boost szakasz részletei (telepítés, generált mappák, MCP, Codex) a `docs/boost.md` fájlba került, változatlan szöveggel; az `AGENTS.md`-ben rövid hivatkozás maradt, a Boost-blokk szabályai (kézzel nem szerkeszthető, a nyitó címke nem írható le szó szerint) és a frissítési parancs benne maradt. Az `ft-handoff` és `ft-module-scaffold` skill a `docs/module-overview.md` fájlra hivatkozik.
- Kipróbálva: a visszafordítás után nincs mojibake-jelölő karakter a fájlban; a Boost-blokk azonos az eredetivel; a gyökér `AGENTS.md`-ben pontosan egy Boost nyitó címke van. Csak dokumentáció és skill-szöveg változott, kód, teszt és migráció nem; a teljes helyi CI nem futott, a GitHub `CI Gate` döntött.
- Nincs kipróbálva: a `docker compose run --rm boost` futtatása a javított fájlon (a blokkot nem kellene módosítania, de nem néztem meg); futó Codexszel a 32 KiB-os határ viselkedése.
- Következő: a modul-`AGENTS.md` fájlok többsége is a 32 KiB-os határ fölött lehet (pl. `modules/Core/AGENTS.md` 46 KB); a Codex a lánc összegét olvassa, ezért ez külön megnézendő; a pilot-telepítés ellenőrzőlistája.

### 2026-12-04, Claude, Rust-próbaszelet lezárása és a `core.invitations` döntés rögzítése
- Készült: (1) a Laravel for Rust próbaszelet lezárva, a döntés „marad a PHP 8.5 / Laravel 13” (a PHP PDO tranzakciós teszt gyorsabb volt, a HTTP-mérés a hoszt terhelése miatt nem értékelhető, a keretrendszer béta, a hideg release build kb. 43 perc). Új `docs/laravel-rust-migration-spike.md` a mérésekkel és az újraértékelés feltételeivel; a `docs/fountaintrade-plan.md` 1. pontjában új „Döntés (2026-12-04, Rust-próbaszelet lezárva)” szakasz. A Rust-kód az `archive/laravel-rust-spike` ágon van megőrizve (`7d44295`), a terv Rust-központú átírása és a gyökér `AGENTS.md` „migrációs irány” szakasza nem került a `main`-be. (2) A `core.invitations` döntés: Zsolt döntése, hogy a meghívók engedélyezettek; a flag futásidejű és környezetenkénti (a kódban nincs alapérték), ezért a bekapcsolás (`ft:flag:enable core.invitations --reason="..."`) a pilot-telepítés lépése, a böngészős végigjátszás után. Rögzítve: `modules/Core/AGENTS.md` Nyitott feladatok.
- Kipróbálva: csak dokumentáció változott, kód, teszt és migráció nem. A mérési számok a spike dokumentum archív ágon lévő változatából vannak átvéve; újra nem mértem. A `core.invitations` flag semmilyen környezetben nincs bekapcsolva (nincs élő környezet), a meghívó felület csak HTTP-tesztekkel van kipróbálva, böngészőben nem.
- Következő: az `archive/laravel-rust-spike` ág pusholása (jelenleg csak helyi, külön jóváhagyás kell); a gyökér `AGENTS.md` kódolási hibájának és méretének (40 334 bájt, a határ 32 KiB) külön javítása; a pilot-telepítés ellenőrzőlistájának megírása (benne a `core.invitations` bekapcsolás és a böngészős végigjátszás).

### 2026-12-04, Claude, PR #74 QA javítások
- Készült: (1) a ReceiptData mind az 5 útvonala a `receipt-data.enyugta` feature flag mögé került (kikapcsolva 404), az Invoicing oldal hivatkozása is (`receiptDataSettingsUrl` null, amíg a flag ki van kapcsolva). (2) A log-redakció kulcslistája a `signing_key` és `exchange_key` kulccsal bővült. (3) `modules/InvoicingNavIncoming/AGENTS.md` és `CHANGELOG.md` pótolva. (4) `modules/Invoicing/AGENTS.md`: `NavTechnicalUserCredentials`, `NavTechnicalUserSettingsDirectory`, `invoicing_nav_technical_user_settings`. (6) A `EloquentVatRateResolver` változatlan (egy meglévő teszt rögzíti, hogy a kapott időpontot az alkalmazás időzónájára váltja, és az `app.timezone` UTC), ezért a hívók adnak Budapest szerinti naptári napot: `Checkout` (HU bérlő), `BuildReceiptDataPreview`, `ReceiptDataSettingsController` a `BudapestCalendarDay` segéddel. A vizsgálat közben kiderült, hogy a `SaleDirectory::between` / `ReturnDirectory::between` a nem UTC időzónájú határokat időzóna nélkül kötötte a lekérdezéshez, ezért a Budapest napi előnézet eltolt időszakot kapott; a két directory most az alkalmazás időzónájára váltja a határokat (UTC hívóknál nincs változás). (7) Új `nav-sandbox` rate limiter (10/perc felhasználónként) a ReceiptData négy POST útvonalán és a NAV Incoming `test-connection` útvonalán. (10) A NAV Incoming beállítási oldal a sandbox alap URL-t a konfigurációból (`sandbox_url`) származtatja.
- Tesztek: ReceiptData flag be/ki (útvonalak, Invoicing hivatkozás), limiter beállítás és 429 a 11. kérésre, 00:30 Budapest / 23:30 UTC eladás és napi előnézet (2800-as kulcs, a bizonylat a Jan 1. napi előnézetben), redaktor mindkét kulccsal beágyazva és szabad szövegben, NAV Incoming sandbox URL.
- Kipróbálva: teljes helyi CI (`docker compose run --rm -T ci`) zöld: 1392 teszt / 7309 assertion (a sandbox URL teszt ezután lett hozzáadva, célzottan zöld: NAV Incoming 7 teszt); compat ebben a körben nem futott újra (nincs új vagy módosított migráció). NAV sandbox hívás nem történt.
- Nincs kezelve: a `SaleController` ÁFA-opciólistája (UI) ma az alkalmazás időzónája szerinti napra szűr, ezért Budapest 00:00–01:00 körül a Jan 1-jén induló kulcs még nem jelenik meg az űrlapon; a tenant időzónájának (Core profil) használata külön döntés.
- Következő (külön döntés, nem része ennek a körnek): 5. a NAV hitelesítő mentés audit eseménye (új viselkedés), 8. APP_KEY-rotáció dokumentálása, 9. nettó/ÁFA bontás a beküldési mérföldkőnél; a ReceiptData napi összesítő használja a bizonylatsorszámot és az eredeti/módosító kapcsolatot.

### 2026-12-04, Claude, PR #74 összeolvasztása a main-nel (#76)
- Készült: az `origin/main` (`6ffdb0f`, benne a #76 tenant bizonylatsorszám és módosító lánc) merge-commitként bekerült a #74 ágába. Ütközés négy fájlban volt: `docs/handoff-log.md` és `modules/Pos/AGENTS.md` (mindkét ág bejegyzése megmaradt, a legújabb legfelül), `modules/Pos/CHANGELOG.md`, `modules/Pos/src/Sales/Checkout.php` (a konstruktorban a #74 `VatRateResolver` és a #76 `ReceiptNumberSequence` is). A `pos_sale_lines` / `pos_return_lines` táblaleírás a `receipt_number` és az ÁFA-azonosító mezőket is tartalmazza. A többi POS-fájl (kontrollerek, `ProcessReturn`, `Index.vue`, DTO-k, modellek) ütközés nélkül egyesült, a #76 és #74 viselkedése nem változott. A ReceiptData mapping migrációja `2026_12_04_100000`-ra lett átnevezve, mert az időbélyege megegyezett a POS `2026_12_03_180000_add_receipt_number_series` migrációjáéval.
- Új tesztek: `modules/Pos/tests/Receipts/ReceiptIdentifiersTest.php` (eladás, részleges visszáru és sztornó egyszerre hordozza az `FT-` sorszámot, a sorok ÁFA-azonosítóját és az eredeti eladás kapcsolatát; tenantonkénti független sorozat), `modules/ReceiptData/tests/ReceiptDataPreviewTest.php` (a napi összesítő eladásból, visszáruból és sztornóból helyesen számol; a régi, ÁFA-azonosító nélküli sorokat tiltja).
- Kipróbálva: a merge után a POS és ReceiptData modulok 78 tesztje zöld (505 assertion); az új tesztekkel a két célzott könyvtár 12 tesztje zöld (137 assertion). Teljes helyi CI (`docker compose run --rm -T ci`) zöld: 1387 teszt / 7216 assertion, Pint, i18n, Larastan+phpat, Vite build, `vp check`, `vue-tsc`, shellcheck, bats; a konténeren belüli compat a worktree miatt kimaradt, ezért `bash scripts/ci-compat.sh` a gazdán: az előző kiadás (`b5f484c`) átmegy az új sémán (1357 teszt / 6986 assertion), nincs új contract migráció.
- Nincs kipróbálva: NAV sandbox hívás (nem is történt); böngészős kézi ellenőrzés.
- Következő: a ReceiptData napi összesítő használja a bizonylatsorszámot és az eredeti/módosító kapcsolatot (jelenleg a `receipt_serial_mapping` és `modifying_document_serials` blokkolók változatlanok); QA átvétel.

### 2026-12-04, Codex, POS bizonylatsorszám és módosító lánc
- Készült: új `feature/pos-receipt-identifiers` ág az `origin/main` `b5f484c` állapotából. Új, tenantonkénti tranzakciós `FT-000001` sorozat ad sorszámot az új eladásoknak és visszáru/sztornó dokumentumoknak; az eredeti eladáshoz a meglévő `sale_id` kapcsolat marad. A szám megjelenik a nyugtán, POS listán, részletnézeten és válaszokban. Korábbi rekordoknál null marad, nincs belső ID-alapú visszamenőleges számozás. A NAV eNyugta beküldése nincs bekapcsolva.
- Kipróbálva: Pint az érintett PHP-fájlokon, `php -l` 11 PHP-fájlon, `vp check` az érintett 3 Vue-fájlon és `git diff --check` sikeres. PHPUnit és teljes CI nem futott.
- Következő: külön POS PR CI; zöld CI után a ReceiptData napi összesítő bővítése a bizonylatsorszámmal és az eredeti/módosító dokumentum kapcsolattal, NAV beküldés nélkül.

### 2026-12-03, Codex, PR #74 frontend formázási javítás
- Készült: a frontend CI a ReceiptData `Settings.vue` fájlban jelzett formázási eltérést; a `vp check --fix` rendezte a fájlt.
- Kipróbálva: célzott `vp check` sikeres (format és lint), `git diff --check` sikeres.
- Következő: a javítást PR #74-re pusholni és a friss frontend eredményt megvárni.

### 2026-12-03, Codex, PR #74 Pint formázási javítás
- Készült: a CI lint két érintett ReceiptData PHP-fájlban Pint stíluseltérést talált; a projekt Pintje célzottan formázta a fájlokat.
- Kipróbálva: `vendor/bin/pint` a két érintett fájlon sikeres; `git diff --check` sikeres.
- Következő: a javítást PR #74-re pusholni, majd a friss lint/static eredményt megvárni.

### 2026-12-03, Codex, PR #74 list shape PHPStan javítás
- Készült: a javított CI megerősítette a két másik static hiba eltűnését, de a Laravel Collection `values()->all()` PHPStan szerint továbbra sem garantál listát. Az eredmény most `array_values()`-szal normalizálódik.
- Kipróbálva: CI static log igazolta az egy megmaradt hibát; `git diff --check` sikeres. Helyi PHPStan és tesztek nem futottak.
- Következő: a listaalak javítását PR #74-re pusholni, majd az új static eredményre várni.

### 2026-12-03, Codex, PR #74 tenant VAT mapping static javítás
- Készült: a PHPStan három hibát jelzett az eNyugta mappingben: nullsafe `completedAt` elérés, redundáns VAT rate null-ellenőrzés és a lekérdezés map-eredményének nem garantált lista alakja. A hozzáférés és a lista-normalizálás javítva.
- Kipróbálva: a hibát a PR static CI logja igazolta; a javítás utáni `git diff --check` sikeres. Helyi PHPStan/Pint/teszt ebben a körben nem futott.
- Következő: a javítást PR #74-re pusholni és megvárni az új static eredményt.

### 2026-12-03, Codex, NAV eNyugta tenant VAT mapping
- Készült: ReceiptData kézi, tenant-scoped NAV ÁFA-kategória mappinggel bővült. A mentés csak a friss NAV sandbox katalógus pontos név/érvényességi párját fogadja el, és a Core rate + NAV kategória érvényességi időszakának metszetét tárolja. A napi preview Core rate code és canonical VAT treatment alapján, eladásnál az eladás napján, visszárunál az eredeti eladás napján keresi a megfeleltetést; régi/eltérő VAT-identitásnál vagy hiányzó mappingnél blokkol. Ez nem küld NAV-adatot és nem oldja fel a többi beküldési kaput.
- Kipróbálva: `git diff --check` sikeres. PHPUnit, Pint, Larastan és frontend check nem futott; teljes GitHub CI szükséges.
- Következő: a változást PR #74-re pusholni és CI-t ellenőrizni; ezután a POS nyugtasorszám és visszáru-módosító azonosítók következnek.

### 2026-12-03, Codex, PR #74 Cash teszt-fixture VAT kód
- Készült: a PR CI 1376 sikeres és 3 sikertelen tesztje után a Cash tenant teszt-segéd ugyanazt a Core VAT referencia-seedert használja a teszttranzakción belül, mint a POS tesztek; az eladási fixture a már támogatott `standard` `vat_rate_code`-ot küldi a korábbi `vat_rate_bp` helyett.
- Kipróbálva: Pint és `git diff --check` sikeres. A Cash tesztfájl lokális PHPUnit futása mind a 12 teszt előtt elbukott, mert SQLite nem támogatja a Core migráció MariaDB `ALGORITHM=INSTANT` szintaxisát; ezért ez a futás nem igazolja a fixture viselkedését.
- Következő: a változást a PR #74 ágára pusholni, majd a MariaDB-alapú CI `tests` eredményét ellenőrizni.

### 2026-12-03, Codex, PR #74 POS teszt referenciaadat a teszttranzakcióban
- Az előző CI után kiderült, hogy a közös induló seedingből a POS tesztek tranzakciójában nem voltak elérhetők az ÁFA-sorok: 34 eladás `VatRateNotFound` miatt 422-t adott, és az opciólista üres volt. A fixture most a közös `Tests\Concerns\SeedsCoreVatReferenceData` segédet használja, közvetlenül a POS teszt tenant létrehozása előtt; ez a hivatalos Core seederrel, a teszt tranzakciójában tölti be az ország- és ÁFA-törzset. A globális tesztindítást visszaállítottam.
- Kipróbálva: Pint/PHPStan és új MariaDB tesztfutás még szükséges.
- Következő: push a PR #74-re és ellenőrizni az új tests futást.

### 2026-12-03, Codex, PR #74 korábbi seeding javítási kísérlet
- A közös `tests/TestCase` előkészítéséhez hozzáadott referenciaadat-seeding nem tette elérhetővé a Core ÁFA-törzset a POS teszttranzakcióiban; ezért ezt a megoldást elvetettem. A helyes javítás a következő bejegyzésben szerepel.
- Kipróbálva: a CI 1345 tesztet sikeresnek, 34-et hibásnak jelzett; a POS oldali eladás 422-t adott, a VAT-opciólista üres volt.
- Következő: a POS fixture seeding a teszt tranzakciójába kerüljön.

### 2026-12-03, Codex, POS Core ÁFA-azonosító az eNyugta előkészítéséhez
- Készült: a POS többé nem fogad el szabadon megadott százalékot: a kiválasztott rate code-ot a szerver a bérlő országának Core ÁFA-törzséből oldja fel, és a Core `VatRateResolver` által visszaadott kulccsal számít. Az eladási és visszárú sorok a rate code-ot és canonical `VatTreatment`-et is megőrzik. A régi sorok értékei null-ok maradnak; nincs százalékból visszakövetkeztetett kategória. Ez az adatmodell még nem aktivál NAV beküldést.
- Kipróbálva: Pint, Larastan (0 hiba), `vp check` a POS Vue oldalon, PHP syntax és `git diff --check` sikeres. A 33 célzott PHPUnit eset az SQLite migrációnál, a `users.locale ... ALGORITHM=INSTANT` SQL-nél állt meg, egyetlen teszt sem futott le. A Docker CI nem indult, mert a gép nem fér hozzá a Docker sockethez. GitHub CI még nincs az új commiton.
- Következő: push a PR #74-re és MariaDB CI megvárása; utána a ReceiptData tenant mapping a mentett rate code és kezelés alapján választhassa a NAV VAT-kategóriát. Hiányzó/ambivalens mappingnál a beküldés marad tiltva.

### 2026-12-03, Codex, NAV eNyugta sandbox referenciaadatok
- Készült: a NAV eNyugta aktuális 1.2 specifikációja alapján HU-only sandbox kliens a VAT-kategóriák lekéréséhez és a nyugtakiállító szoftver listázásához/regisztrálásához. Token kizárólag Authorization fejlécben marad, a Vendolum szoftver regisztrációja előbb meglévő listát ellenőriz, és csak gombnyomásra küld create kérést. Az éles URL-ek egyelőre nem kerültek a konfigurációba.
- Kipróbálva: 45 célzott teszt / 117 assertion; Pint, Larastan (0 hiba), Vite+ ellenőrzés és `vue-tsc` sikeres. A típusellenőrzés előtt lefutott a Wayfinder route-generálás `--with-form` kapcsolóval; a generált fájlok gitignore-oltak. HU-only adatbázisos feature teszt és teljes GitHub CI még nincs az új kódra. NAV sandbox hívást nem végeztem.
- Következő: commit/push a #74 ágra, friss CI megvárása; utána tesztkörnyezetes VAT-katalógus és szoftverregisztráció, majd bérlői kategóriamapping, POS nyugtaszám- és módosító-bizonylat lánc.

### 2026-12-03, Codex, PR #74 static és teszt hibák javítása
- Készült: a korábbi CI static futásból kapott DTO iterable-típus hiányt pótoltam; a NAV Incoming és ReceiptData tesztek a másik modul teszttrait-je helyett közös `Tests\Concerns` segédet használnak. A redundáns nullsafe hívást eltávolítottam. A NAV HTTP fake tesztek rögzített válaszokat használnak, a kéréseket külön `Http::assertSent()` vizsgálja. Az `env()`-használatot és az eredeti fake callback hibákat az előző, `a37f405` commit már javította.
- Kipróbálva: Pint az érintett PHP-fájlokon, Composer validálás, PHP syntax lint és `git diff --check` sikeres; 43 célzott PHPUnit teszt 116 assertionnel zöld. A teljes PHPStan helyi indítása a production konfigurációs guard miatt először meghiúsult; `APP_ENV=local` módban elindult, de 90 másodpercig nem adott kimenetet, ezért megszakítottam. A teljes static CI és a MariaDB-s module tesztek eredménye még nincs meg.
- Következő: a javítást PR #74-re pusholni, majd a friss static, tests és CI Gate eredményét ellenőrizni.

### 2026-12-03, Codex, PR #74 hitelesítési tesztek és env-higiénia
- Készült: a CI két NAV-hitelesítési tesztje azért nem küldte ki a fake kérést, mert a `Http::fake()` callback `Illuminate\Http\Client\Response` típust deklarált, miközben a helper `FulfilledPromise`-t ad vissza; a tesztek most a kérést a callbackon kívül ellenőrzik. A NAV Online Számla konfigurációból az `env()`-hívások a gyökér `config/` alá kerültek, a modul csak alapértékeket tartalmaz.
- Kipróbálva: a NAV Incoming auth teszt 2/2 (10 assertion), az eNyugta auth teszt 2/2 (13 assertion), a SourceHygiene 12/12 zöld; Pint és PHP syntax zöld; Composer validálás és `git diff --check` sikeres. A modul teljes feature tesztje helyben SQLite-on elakad a MariaDB `ALGORITHM=INSTANT` migráció miatt; a projekt CI-ja MariaDB-n fut.
- Következő: a javítást pusholni PR #74-re, majd megvárni a friss PHP 8.5 MariaDB CI-t.

### 2026-12-03, Codex, PR #74 frontend formázási javítás
- Készült: a frontend job a NAV Incoming és ReceiptData beállítási Vue-oldalain jelzett formázási eltérést. Mindkét fájl a Vite+ formázóval javítva.
- Kipróbálva: `npm ci` sikeres; a célzott `npx vp check` mindkét fájlon sikeres, lintfigyelmeztetés nélkül. Teljes frontend CI a javított commiton még nem futott.
- Következő: a javítás `ffb4714` pusholva a PR #74-re; várni a friss CI-t, majd a teszt/static eredmények szerint folytatni.

### 2026-12-03, Codex, NAV eNyugta külön HU mérföldkő
- Döntés: a NAV eNyugta a számlázástól különálló 5a mérföldkő, csak magyar (`countryCode=HU`) bérlőknek látható; minden végpont szerveroldalon is ellenőrzi az országot. Az eNyugta nem azonos a NAV Online Számlával.
- Készült: külön `ReceiptData` modul és sandbox hitelesítés; a Beállítások oldalon dátumra szűrhető napi HUF eladás/visszáru előnézet ÁFA-mértékenként. Az előnézet nem küld NAV-adatot, nem tekinti a POS belső ID-t NAV nyugtasorszámnak, és feltünteti a beküldést blokkoló hiányokat. A terv külön mérföldkővel, HU-korláttal és fokozatos beküldési kapukkal frissítve.
- Kipróbálva: kódellenőrzés és tesztek még nem futottak; NAV-hívás nem történt.
- Következő: a NAV eNyugta specifikáció alapján a regisztrációs és VAT-katalógus lekérést, POS nyugtasorszám/modifikáció azonosítókat, majd a sandboxos napi payloadot és egyeztetést befejezni, minden lépésben HU-only jogosultsággal.

### 2026-12-03, Codex, PR #73 Pint lint javítás
- Készült: a lint 2 Pint-hibát jelzett a `BillingoConfigurationCatalog.php` és `BillingoInvoiceProviderTest.php` fájlban. Helyben Pinttel javítva a PHPDoc igazítás és a metódus kapcsos zárójel-formátuma; a Billingo kiállítási kapu változatlanul fail-closed.
- Kipróbálva: Pint `--test` mindkét PHP-fájlon sikeres; `php -l` mindkettőn és `git diff --check` sikeres. A helyi `composer install` függőségeket telepített, de az `artisan package:discover` post-autoload hook a projekt production konfigurációjában `SESSION_SECURE_COOKIE must be true` miatt hibázott. PHPUnit és teljes CI nem futott.
- Következő: commit és push a PR #73 ágra, majd a friss lint és kötelező CI-ellenőrzések megvárása.

### 2026-12-03, Codex, PR #73 frontend formázási javítás
- Készült: a 278c4f1 commit frontend jobja a `resources/js/pages/invoicing/billingo/Settings.vue` formázását jelezte. A Vue-fájlt a Vite+ konfigurációjával egyező Oxfmt 0.79.0 beállításokkal újraformáztam.
- Kipróbálva: az Oxfmt `--check` az érintett Vue-fájlon és `git diff --check` sikeres. A teljes `vp check` helyben nem futott: a Docker daemon socketje jogosultsághiány miatt nem érhető el, a Node-függőségek nincsenek telepítve.
- Következő: a javítás commit/push, majd a friss frontend és kötelező CI ellenőrzések követése.

### 2026-12-03, Codex, NAV sandbox hozzáférések mentése
- Készült: a felhasználó által megadott NAV Online Számla sandbox felhasználónév, XML aláírókulcs és XML cserekulcs a helyi T3 titoktárba került, külön fájlokba, 0600 jogosultsággal; a helyi `nav-online-szamla-sandbox.json` csak a titokfájlok hivatkozásait tartalmazza. Titok nem került a repóba, `.env`-be vagy naplóba.
- Kipróbálva: a három titokfájl és a hivatkozásjegyzék létezése, 0600 fájljogosultság. NAV API-hívás nem történt, a titkokat nem ellenőriztem.
- Nincs beállítva: a repó jelenlegi NAV konfigurációja `NAV_PASSWORD` és `NAV_TAX_NUMBER` értéket is vár; ezek nem kerültek bekérésre vagy beállításra. A NAV Online Számla integráció még nincs implementálva.
- Következő: a Billingo PR CI-zárása után NAV integrációs specifikáció; a további szükséges sandbox adatok bekérése a tesztelés előtt.

### 2026-12-03, Codex, Billingo v3 seller verification és aznapi issuance gate
- Készült: tenant számlázási profil összevetése a Billingo v3 `organization-settings/profile` válaszával, a kiválasztott számlatömb és bankszámla ellenőrzése, beállítási UI és jogosultságvédett ellenőrzési végpont. Nyers kibocsátói profil/API-kulcs nem tárolódik; csak app-key HMAC és időbélyeg. A megváltozott beállítás invalidálja az igazolást.
- Készült: v3 `POST /documents`, rövid tenant-scoped determinisztikus `vendor_id`, ugyanazzal a hivatkozással reconciliation, strict provider-result/date egyeztetés és Europe/Budapest szerinti aznapi számladátum kapu. A kiállítás konfigurációs flagje alapból `false`; provider nincs kiválasztva/regisztrálva, módosítás/sztornó tiltott.
- NAV státusz: csak a Core regisztrációs `queryTaxpayer` tesztkonfiguráció van; NAV számlakiállító nincs beállítva. A felhasználó sorrendje szerint NAV lesz a következő számlázási mérföldkő a Billingo után.
- Kipróbálva: `git diff --check`, PHP syntax lint és a Billingo tesztkulcs read-only GET-jei. A `organization-settings/profile`, a `bank-accounts` lista, egy `bank-accounts/{id}` rekord és a `document-blocks?type=invoice` mind HTTP 200-at adott; az anonimizált mezőszerkezetek egyeztek az implementáció elvárásaival, értékeket/azonosítókat nem írtam ki. PHPUnit, Pint, Larastan, frontend és teljes CI nem futott; Billingo POST-tal számla nem készült.
- Következő: a konfigurációs/profile és issue/reconcile kód CI-ellenőrzése, majd a Billingo tesztfiókos mező-egyezés és számlajogi feltételek áttekintése a feature flag feloldása előtt. Utána NAV számlázási mérföldkő.

### 2026-12-03, Codex, Számlázz.hu Agent teszt és számlaszám-előtag
- Készült: a Számlázz adapter tenant-konfigurációja kötelező `invoice_prefix` mezőt kapott; a mapper `<szamlaszamElotag>`-ot küld, a preflight csak 1–5 nagybetű/szám értéket fogad el. Teszt került a HTTP 200-as providerhiba-válasz biztonságos elutasítására.
- Kipróbálva: Pint és `git diff --check` sikeres; PHP 8.6.0 syntax lint sikeres; célzott PHPUnit 18/18 teszt, 68 assertion. A kiállítási XML hivatalos helyi XSD-validálása sikeres. A Számlázz tesztfiókban `A` előtaggal `A-2026-2` mintaszámla jött létre; operation key alapján egyeztetve `teszt=true`, típus `SZ`, dátum `2026-12-03`, összegek 1000/270/1270 HUF; PDF-lekérés 19 882 bájtot adott. Nem volt e-mail-cím megadva. A teljes Docker CI nem futott. Az első közvetlen tesztsegéd string mezőként küldte az XML-t, ezért az Agent 53-as hibát adott; a helyes fájl-multipart küldésre javítva a teszt sikerült.
- Korlát: a teszt XML seller snapshotja helykitöltő volt; a tényleges fiók kibocsátóadatait nem vetettem össze a tenant snapshot-tal, ezért a provider issue/választás/módosítás/sztornó továbbra is fail-closed. A korábbi téves éles kulccsal létrejött számlát nem érintettem. A tesztkulcsot és minden ideiglenes fájlt eltávolítottam.
- Következő: a tesztfiók seller adatait tenant snapshothoz illeszteni, a magyar jogi számlatartalmat ellenőrizni, majd teljes PHP 8.5 CI után újraértékelni a Számlázz kiállítás engedélyezését. Billingo későbbi mérföldkő.

### 2026-12-03, Codex, PR #71 Pint javítás
- Készült: a CI Pint ellenőrzése egyetlen hibát jelzett az S3 PDF-integrációs tesztben; az importok rendezésével és a teljes típusnév rövidítésével javítottam.
- Kipróbálva: Pint 1.32.3 `--test` az érintett fájlon sikeres. Teljes CI és S3/PHPUnit futtatás nem történt ebben a javításban.
- Következő: megvárni a PR #71 friss CI-eredményét.

### 2026-12-03, Codex, Invoicing PDF RustFS integrációs teszt
- Készült: külön ág az `origin/main` `baa9d4e` commitjából; új, `s3` csoportba tartozó teszt valós RustFS/S3 lemezzel ellenőrzi a privát láthatóságot, a hitelesített PDF-letöltést és a másik bérlőtől kapott 404-et.
- Kipróbálva: `git diff --check` sikeres. Helyi teszt és CI nem futott: a helyi Docker socket nem elérhető, a B16 Docker-pool kimerült, és az útvonalak alapján nem állapítható meg biztonságos szabad alhálózat.
- Nincs kipróbálva: RustFS/S3 viselkedés, PHPUnit, Pint, Larastan és teljes CI. Külső számlázói API-t nem hívtam.
- Következő: a változást PR-ba tenni és a GitHub `CI Gate`-en futtatni, ahol a self-hosted runner külön DinD-t használ. Az issue, módosítás és sztornó fail-closed marad.

### 2026-12-03, Codex, Invoicing PR CI és merge-konfliktus
- Készült: a #69 docs PR 7/7 ellenőrzéssel, benne kötelező `CI Gate`, beolvasztva. A #70 Számlázz preflight PR eredeti commitja szintén 7/7 CI-t kapott, de a #69 merge után a merge konfliktusba futott a közös átadási naplóban; a #69 és #70 bejegyzéseinek megtartásával feloldottam.
- Kipróbálva: `git diff --check` sikeres a konfliktusfeloldás után. A feloldás új commitja és CI-ja még nincs kész.
- Következő: a #70 merge-commitot pusholni, új CI Gate-t megvárni, majd zöld esetén beolvasztani. Az issue capability továbbra is fail-closed; tesztfiókos és jogi/adatmező-igazolás még kell.

### 2026-12-02, Codex, Számlázz helyi preflight
- Készült: a Számlázz adapter implementálja az `InvoiceProviderPreflight` szerződést; a hálózat nélküli kapu csak teljes normál piszkozatnál, megfelelő HU seller snapshotnál, Agent-kulcsnál és mapper-validációnál jelez készültséget. A kiállítási `issue()` és az operation capability változatlanul fail-closed. A #61 és #67 CI-je a felhasználó jelzése, valamint a GitHub-ellenőrzés szerint 7/7 zöld.
- Kipróbálva: PHP 8.6.0 `php -l` az adapteren és teszten, `git diff --check` sikeres. A worktree setup a `composer install` lépés előtt Docker socket jogosultsághiány miatt megállt; Pint, Larastan, PHPUnit és teljes CI nem futott helyben. Élő szolgáltatói API-hívás nem történt.
- Következő: PR GitHub CI-ja; tesztfiókban a provider-fiók eladóadataival egyezés, számladátum és jogi kötelezőmezők igazolása, mielőtt bármilyen issue capability engedélyezve lenne.
### 2026-12-02, Codex, Invoicing adapter státusz pontosítása
- Készült: a #61 és #67 PR-ről kapott jelzés szerint mindkét CI zöld; a #69 kézi ellenőrzése során pontosítottam a Billingo és a Számlázz adapter preflight-készültségét a központi és modulnaplóban. Billingónál létezik helyi preflight, Számlázznál még nincs; mindkét issuance fail-closed.
- Kipróbálva: `git diff --check` sikeres. A #69 saját CI-ja a módosítás előtt még függőben volt; a docs-only módosítás új ellenőrzése szükséges. Provider API-t nem hívtam.
- Következő: a friss #69 CI ellenőrzése, majd a két adapter hivatalos tesztkörnyezetes adat-/dátumszerződésének tisztázása kiállítás engedélyezése nélkül.

### 2026-12-02, Codex, Invoicing integrációs kör lezárása és Architekt-döntések
- Készült: a #61–#68 Invoicing PR-sorozat mind merge-elve van: Core VAT és seller snapshot szerződések, provider-választás és titkos tenant-beállítások, bizonytalan műveleti folyamat és PDF privát S3-archívum, Számlázz.hu XML-egyeztetés, Billingo tenant mapping/preflight és a provider által igazolt számladátum. Mindegyik PR kötelező `CI Gate` ellenőrzése zöld.
- Architekt-döntés: bérlőnként egy aktív provider; a partner-/számlatömb-azonosítók és provider VAT-kódok adapter-tenant beállítások; az üzleti VAT treatment és számlaadatok Core/Invoicing szerződésben maradnak; az `issued_at` csak megerősített szolgáltatói eredménynél áll be; bizonytalan művelet nem küldhető újra egyeztetés nélkül; PDF csak tenant-szűrt privát S3 útvonalról szolgálható ki.
- Biztonsági döntés: a Számlázz.hu és Billingo kiállítás, provider-választás, módosítás és sztornó fail-closed marad. A Billingo adapterben már van hálózat nélküli `InvoiceProviderPreflight`, amely a tenant konfigurációt, mappingeket és VAT-kezelést ellenőrzi, de maga az `issue()` továbbra is tiltott: a `DocumentInsert` nem fogad tervezett számlakelte mezőt, az organization végpont pedig nem igazolja a teljes eladó-pillanatképet. A Számlázz adapter `issue()`-a szintén tiltott, és jelenleg nem implementálja az `InvoiceProviderPreflight`-et. Élő szolgáltatói API-hívás nem történt, ezért a működés vagy jogi megfelelés nincs igazolva.
- Kipróbálva: `docker compose -p ft-pr67-merged-ci-retry run --rm ci` a `1c3a771bfd517512271bb4092cb0c888f2fb605a` commiton kilépési kód 0-val zárult: Pint 829 fájl; i18n 1268 kulcs; PHPStan 0 hiba; PHPUnit 1351 teszt / 6959 assertion; Vite build, `vp check` (135 formázott fájl, 122 lintelt fájl), `vue-tsc`, ShellCheck és Bats 89/89 sikeres. A konténeres `compat` a worktree Git-előzménye miatt kihagyódott; a GitHub CI ugyanazon commiton 7/7, benne `compat` és kötelező `CI Gate`, zöld. A CI-projekt konténerei és volume-jai eltávolítva.
- Következő: a Számlázz.hu és Billingo hivatalos tesztkörnyezetében adapterenként igazolni a dátum-, eladó-, VAT-, műveletkulcs- és egyeztetési szerződést, majd saját `InvoiceProviderPreflight` implementációval és tesztekkel, csak ezt követően feloldani a capability-ket. A saját PDF-renderer és országonkénti jogi készültség külön marad.

### 2026-12-02, Codex, Billingo ág main-szinkron a #61 merge után
- Készült: a PR #67 tiszta worktree-jébe beolvasztottam az aktuális `origin/main` (`2d33e4f`) változásait, köztük a már merge-elt #61 Számlázz adaptert. A kézi ütközés a közös átadási naplóban és Invoicing `AGENTS.md`-ben volt; mindkét ág bejegyzéseit megtartottam. Az importált hivatalos XSD fixture-ökből eltávolítottam a záró whitespace-t.
- Kipróbálva: a merge-elt fájlokra `git diff --cached --check` sikeres. A #61 GitHub CI-ja 7/7, a #67 korábbi SHA-jának CI-ja 7/7 zöld; a #67 új main-szinkron utáni GitHub CI még szükséges. A lokális #67 CI a merge közben indult, ezért nem tekintem az új állapot teljes ellenőrzésének.
- Következő: a szinkron commit pusholása, majd a friss #67 CI megvárása és csak zöld `CI Gate` után merge.

### 2026-12-02, Codex, Billingo reconcile provider-dátum
- Készült: a reconcile a hivatalos Billingo `Document.invoice_date` mezőből olvassa a keltezést; csak ISO `Y-m-d` dátum és egyező számlatípus mellett zár `Issued` státuszba. Hiányzó/érvénytelen dátumnál az állapot `Uncertain` marad.
- Kipróbálva: PHP 8.5 Dockerben Pint 2 fájlon sikeres; PHP syntax sikeres; célzott PHPUnit 14 teszt / 55 assertion zöld MariaDB 12.3.3 tesztadatbázison; célzott Larastan 0 hiba; `git diff --check` sikeres. Élő Billingo API-hívás nem történt.
- Következő: a friss javítás pusholása PR #67-re, majd az új teljes CI megvárása; Billingo issuance továbbra is fail-closed.

### 2026-12-02, Codex, #67 main-szinkron és provider invoice date
- Készült: a PR #67 Billingo ágába integráltam az aktuális `main` változásait; a handoffnapló ütközésénél mindkét ág bejegyzése megmaradt. A közös provider eredményszerződés immár opcionálisan tárolja a szolgáltató által igazolt számladátumot.
- Kipróbálva: `git diff --cached --check`, a módosított 5 PHP-fájl célzott Pint- és `php -l` ellenőrzése sikeres PHP 8.5 Dockerben. Teljes GitHub CI még szükséges.
- Korlát: Billingo issue, provider kiválasztás, módosítás és sztornó fail-closed marad, mert az API nem tudja előre igazolni a szükséges számladátumot és teljes eladói snapshotot.
- Következő: a merge commit pusholása és új CI megvárása.

### 2026-12-02, Codex, Billingo Pint lint javítás
- Készült: a PR #67 lint futásában jelzett két Pint-formázási hiba javítva: a provider osztályzárásánál fölösleges üres sor törölve, a mapper importjai rendezve és a `continue` elé előírt üres sor bekerült. A Billingo issuance, provider selection, módosítás és sztornó továbbra is fail-closed.
- Kipróbálva: PHP 8.5 Docker-konténerben a két érintett fájl célzott `pint --test` ellenőrzése sikeres; mindkét fájl PHP szintaxisellenőrzése, `git diff --check` sikeres. Teljes CI és élő API nem futott.
- Következő: push után PR #67 lint- és kötelező `CI Gate` eredményt megvárni; kiállítás engedélyezése továbbra is blokkolt a hiányzó Core számladátum és eladó-snapshot támogatás miatt.

### 2026-12-02, Codex, Billingo dokumentummapper regressziós teszt
- Készült: célzott teszt ellenőrzi, hogy a mapper az explicit tenant mappingeket használja a partnerhez, számlatömbhöz, bankszámlához és VAT-kódhoz, az operation key-t adja át, és nem állít elő nem támogatott `invoice_date` mezőt. Az issue útvonal továbbra is fail-closed, külső HTTP nélkül.
- Kipróbálva: `php -l` és `git diff --check` sikeres PHP 8.6 alatt. PHPUnit/Pint/Larastan nem futott; élő Billingo API-hívás nem történt.
- Következő: a regressziós teszt CI-futtatása PR #67-en; az issuance engedélyezése továbbra is blokkolt a számladátum és seller snapshot API-korlátai miatt.

### 2026-12-02, Codex, Billingo preflight és friss main integráció
- Készült: a közvetlen Billingo `issue()` fail-closed, külső GET/POST nem indulhat; a tenant-mappingeken alapuló helyi mapper és Core VAT preflight előkészítve, tenant-scoped service életciklussal. A `main` (`46584e0`) merge commitja `e79f842`, csak a handoffnaplóban kellett mindkét ág bejegyzéseit megőrizni.
- Korlát: a hivatalos `DocumentInsert` nem ad `invoice_date` bemenetet, ezért a provider kiválasztása és issue capability false marad.
- Kipróbálva: `php -l` 7 PHP-fájlon, `git show --check` a fejlesztői commiton sikeres. PHPUnit/Pint/Larastan nem futott; élő API-hívás nincs.
- Következő: a külön Billingo PR megnyitása és teljes CI; a kiállítás feloldásához előbb számladátum-contract szükséges.

### 2026-12-02, Codex, Billingo közvetlen kiállítási kapu
- Készült: a korábban előkészített Billingo `issue()` közvetlenül küldhetett GET/POST kérést, noha a provider capability és a kiválaszthatóság false. A metódus most azonnal fail-closed kivételt ad, az el nem érhető seller/partner ellenőrző hívások és a POST kliens metódus törölve; a teszt tiltást és nulla HTTP-kérést vár.
- Korlát: az API hivatalos `DocumentInsert` sémája nem tartalmaz `invoice_date` bemeneti mezőt, ezért a szerződés és a szolgáltatói dátum nem egyeztethető össze biztonságosan.
- Kipróbálva: `php -l` hét módosított PHP-fájlon, `git diff --check` és `git diff --cached --check` sikeres PHP 8.6.0-val. PHPUnit, Pint és Larastan nem futott; élő Billingo API-hívás nem történt.
- Következő: a friss `main` integrálása, majd külön PR teljes CI-val; a Billingo issue capability marad false.

### 2026-12-02, Codex, Billingo helyi issue preflight
- Készült: a külön Billingo issue worktree módosításai átkerültek a friss #66 preflight-alapra, a kézi naplókonfliktus mindkét bejegyzése megmaradt. A normál `DocumentInsert` mapper mellett a provider most a Core dátum szerinti VAT treatmentet és a tenant mappingeket ellenőrzi a számlafoglalás előtt, hálózati hívás nélkül. A tenant-contextet hordozó mapper, directory és provider scoped életciklusra váltott. A `supportsOperation()` és adapter-regisztráció változatlanul kikapcsolt.
- Korlát: a [Billingo hivatalos OpenAPI 3.0.15](https://api.swaggerhub.com/apis/Billingo/Billingo/3.0.15/swagger.json) `DocumentInsert` sémájában nincs `invoice_date` kérésmező, és a `GET /organization` csak az adószámot adja vissza; így a számladátumot és a teljes eladó-pillanatképet nem lehet előre igazolni. Az issue kapu emiatt fail-closed marad. Deviza továbbra is fail-closed a Core árfolyam snapshot hiánya miatt.
- Kipróbálva: `git diff --check` és a hét érintett PHP-fájl `php -l` sikeres PHP 8.6.0-val. PHP 8.5 Docker CI, Pint, Larastan és PHPUnit még nem futott; élő Billingo API-hívás nem történt.
- Következő: a B16-on friss worktree-ben teljes `docker compose run --rm ci`; utána a dátumkorlát és a provider dispatch döntése, majd PR.

### 2026-12-02, Codex, Számlázz hivatalos reconciliation XML
- Készült: a reconcile parser most a hivatalos `szamla/alap` választ kezeli, a normál/helyesbítő/sztornó dokumentumtípus egyezését és az ISO számladátumot ellenőrzi. Csak egyező típusú, érvényes dátumú számla zárható `Issued` státuszba; eltérő vagy hibás válasz `Uncertain` marad. A két teszt notice-t adó üres PHPUnit mock stubra váltott.
- Kipróbálva: PHP 8.5 Dockerben Pint 2 fájlon sikeres; célzott PHPUnit 15 teszt / 57 assertion zöld notice nélkül; célzott Larastan 0 hiba; `php -l` és `git diff --check` sikeres. Nincs élő provider API-hívás.
- Következő: a friss javítás pusholása PR #61-re, majd az új teljes CI megvárása; issuance capability továbbra is fail-closed.

### 2026-12-02, Codex, #61 main-szinkron és provider invoice date
- Készült: a PR #61 ágba beolvasztottam az aktuális `main` változásait; a handoffnapló ütközésénél mindkét ág bejegyzéseit megtartottam. Az új provider contract mező a szolgáltató által megerősített számladátumot menti szinkron és aszinkron sikeres kiállításnál.
- Kipróbálva: Pint 5 érintett PHP-fájlra sikeres PHP 8.5 Dockerben; mind az 5 `php -l` sikeres; `git diff --cached --check` sikeres. PHPUnit és teljes CI még nem futott.
- Következő: a merge commit pusholása, majd PR #61 friss CI-jának ellenőrzése; a szolgáltatói kiállítás továbbra is fail-closed.

### 2026-12-02, Codex, Számlázz mapper Pint CI-javítás
- Készült: a PR #61 friss lint naplója az `AgentXmlMapper.php` egy Pint-hibáját jelezte; a Dockerben futtatott Pint több formázási eltérést rendezett a konstruktoron, tagadó operátorokon, `match` kifejezéseken és `return` előtti sorokon. A mapper üzleti logikája nem változott, a szolgáltatói műveletek fail-closed állapotban maradtak.
- Kipróbálva: PHP 8.5 Docker-konténerben a célzott `pint --test` és `php -l` sikeres; `git diff --check` sikeres. PHPUnit és teljes CI nem futott.
- Következő: a friss #61 CI-ja; siker esetén a kötelező `CI Gate` megvárása.

### 2026-12-02, Codex, #61 Pint CI-jelzések javítása
- Készült: a #61 `lint` workflow hibalogja két Pint eltérést jelzett: az XML mapper konstruktorának kapcsos zárójelét és a Számlázz provider teszt tagadó függvényhívásának szóközét. Mindkettő javítva; a module changelog és napló frissítve.
- Kipróbálva: `php -l` mindkét módosított PHP-fájlon és `git diff --check` sikeres; Pint és teljes CI csak a push utáni GitHub-futásban lesz megerősítve.
- Következő: commit/push a #61 ágra, majd a CI Gate megvárása; a #68 B16-konténer eredménye a B16-hozzáférés helyreállásáig nem ellenőrizhető.

### 2026-12-02, Codex, Invoicing preflight merge és #61 kiállítási kapu
- Készült: a PR #66 `6f397a2` headje mind a hét ellenőrzéssel, köztük a `CI Gate`-tel zölden merge-elve; a #61 `issue()` közvetlen hálózati útját fail-closed guard zárja le, az ehhez tartozó regressziós teszt nem enged HTTP-kérést. A #61 ágba a friss `main` (`46584e0`) merge-elve; csak a handoffnapló ütközött, mindkét oldal bejegyzései megmaradtak.
- Kipróbálva: `php -l` a közvetlen issue-fájlon és teszten, `git diff --check`; a #66 teljes CI 7/7 zöld. A #61 `d151091` fején nem volt workflow, ezért a frissített ágon új CI szükséges.
- Következő: a friss #61 push CI-ja; siker esetén adapter szerződés/preflight lezárása, addig kiállítás és kiválasztás kikapcsolva.

### 2026-12-02, Codex, Számlázz közvetlen kiállítási regresszió lezárása
- Készült: a PR #61 friss `issue()` útja ismét külső Agent XML hívást végezhetett, noha a provider capability és a preflight nincs engedélyezve. A közvetlen kiállítás fail-closed guardot kapott; a hálózati kiállítást feltételező tesztek helyett a tiltást és a nulla HTTP-kérést ellenőrizzük. A mapper XML/XSD tesztek külön megmaradtak.
- Kipróbálva: `php -l` mindkét módosított PHP-fájlon és `git diff --check` sikeres PHP 8.6.0-val. PHPUnit/Pint/Larastan nem futott; a friss #61 SHA-n még nincs GitHub workflow.
- Következő: a #61 teljes CI friss SHA-n; kiállítás engedélyezése csak teljes preflight, contract és CI után.

### 2026-12-02, Codex, #61 PR reviewable állapot és CI indítás
- Készült: a PR #61 reviewable állapotba került, a leírás frissült a `f383c3869d381dd815f91b33abf4477f3d36498a` fejre és a korábbi CI pontos eredményére.
- Kipróbálva: a GitHub nem indított új workflow-t a draft PR-re pusholt `5b11f14` és `f383c38` commitokra; a korábbi, `92250164` SHA CI-ja lezárult, a lint kivételével zöld.
- Következő: a reviewable PR-re új commitot pusholni, hogy a legfrissebb SHA-t a kötelező teljes CI ellenőrizze; #66 kapuja is vár.

### 2026-12-02, Codex, Számlázz CI második Pint-kör
- Készült: a `92250164` commit CI Pint logja két megmaradt hibát mutatott: üres konstruktor `braces_position`, és használatlan `InvoiceType` import. A javítás a `5b11f140d2ea376e6cd41a05afe08fcfa5719e9b` commitban fent van.
- Kipróbálva: `92250164` SHA-n a teljes PHPUnit, `deploy` és `compat` zöld; Pint és CI Gate piros. A `5b11f14` commiton még nem jelent meg workflow ellenőrzés.
- Következő: a friss SHA teljes CI-ja, utána a #66 teszt/static újbóli eredménye; merge csak minden kötelező ellenőrzés zöld állapotában.

### 2026-12-02, Codex, Számlázz Pint ellenőrzés második köre
- Készült: a PR #61 friss lintje megerősítette a korábbi két szabályt, de az üres konstruktor maradt; a `no_unused_import` a már nem használt `InvoiceType` importot jelezte. Ezeket a Pint kimenetnek megfelelően igazítottam.
- Kipróbálva: Pintet CI futtatott, az első javító commit után 827 fájlból 2 hiba maradt (`braces_position`, `no_unused_import`). A teszt, deploy és compat job zöld. A második javítás után teljes lint és statikus ellenőrzés még nincs.
- Következő: a második javító commit pusha, a friss #61 CI ellenőrzése és a #66 teszt/static eredmény tisztázása; merge csak teljes CI Gate után.

### 2026-12-02, Codex, Számlázz Pint lint javítás
- Készült: a PR #61 lint logjában jelzett két Pint-formázást javítottam az XML mapper konstruktorában és a provider tesztek tagadó függvényhívásainál.
- Kipróbálva: `git diff --check` és mindkét módosított fájl `php -l` ellenőrzése sikeres PHP 8.6.0-val. Pintet, PHPUnitot és Docker CI-t még nem futtattam; a push utáni GitHub CI szükséges.
- Következő: a javítást pusholni, majd a #61 teljes CI-ját és a #66 kötelező CI-ját megvárni; provider capability továbbra is kikapcsolva.

### 2026-12-02, Codex, #62 Billingo konfiguráció merge és #61 main-szinkron
- Készült: a #62 Billingo tenant konfigurációs API merge-elve; a friss `main` rámerge-elve a #61 adapterágra, a kézi konfliktusfeloldás minden közös átadási naplóbejegyzést megőrzött.
- Kipróbálva: a #62 hét ellenőrzése és kötelező `CI Gate` zöld; az összevont PHP fájlok `php -l` és `git diff --cached --check` sikeres. A #61 friss teljes CI push után fut.
- Következő: a szinkron merge pusholása, majd a #61 friss teljes CI és a #66 preflight CI eredményének követése.

### 2026-12-02, Codex, Számlázz issue-válasz feldolgozás előkészítése
- Készült: adapter-szintű issue útvonal kezeli a Core által előre bizonytalanná foglalt normál számlát, ellenőrzi az operation key formátumát, XML-ben küldi az issue payloadot, és csak igazolt `sikeres=true` + számlaszám esetén ad Issued eredményt. Ismeretlen vagy negatív válasz Uncertain marad. Provider capability, módosítás/sztornó és kiválasztás továbbra is letiltva.
- Kipróbálva: `php -l` mindkét módosított PHP-fájlon és `git diff --check` sikeres PHP 8.6.0-val. PHPUnit, Pint és Larastan nem futott: vendor nincs, a Docker socket nem hozzáférhető. Nincs élő számlázói API-hívás.
- Következő: a friss CI-val ellenőrizni a válaszkezelést és XSD-t; preflight-integráció és teljes tesztzöldség előtt provider nem választható.

### 2026-12-02, Codex, Számlázz CI TypeError javítása
- Készült: a PR #61 tests job 143606289451 két hibájában a `VatRateData` konstruktor a kötelező `VatTreatment` paramétert kapja a kezdődátum előtt; a teszt fixture-ök `VatTreatment::Standard` értékkel frissültek.
- Kipróbálva: `php -l modules/InvoicingSzamlazz/tests/SzamlazzProviderTest.php` és `git diff --check` sikeres PHP 8.6.0-val. A PHPUnit és Pint még nem futott a helyi Docker/vendor hiánya miatt.
- Következő: a javítást PR #61-re pusholni, majd a teljes friss CI-t ellenőrizni; a provider továbbra fail-closed.

### 2026-12-02, Codex, Core VAT treatment merge a #61 adapterágba
- Készült: a merge-elt #64 explicit VAT-treatment katalógus, számlasor snapshot és issue guard bekerült a Számlázz adapterágba; a naplóütközés mindkét oldalának bejegyzései megmaradtak.
- Kipróbálva: `git diff --cached --check` és az összes módosult PHP-fájl `php -l` ellenőrzése sikeres; a friss Docker CI push után fut.
- Következő: a friss #61 lint/static/tests/compat eredmény ellenőrzése; provider marad fail-closed.

### 2026-12-02, Codex, #61 Számlázz PHPUnit CI-hibák
- Készült: a tesztek a tényleges fail-closed issue viselkedést, a zero VAT-kód lookup nélküli elutasítását és a két mapper-validációs resolver-hívást rögzítik.
- Kipróbálva: `git diff --check` és `php -l modules/InvoicingSzamlazz/tests/SzamlazzProviderTest.php` sikeres; a PHPUnit nem futott helyben Docker socket jogosultság miatt.
- Következő: push utáni GitHub CI ellenőrzése; számlakiállító művelet továbbra sem engedélyezett.

### 2026-12-02, Codex, Számlázz PHPUnit mock típusjelölés
- Készült: eltávolítottam a `createMock()` eredményére tett hibás `@var VatRateResolver` felülírást; a Larastan így a PHPUnit mock metódusait és a resolver-szerződést egyszerre ellenőrizheti.
- Kipróbálva: `git diff --check` és `php -l modules/InvoicingSzamlazz/tests/SzamlazzProviderTest.php` sikeres PHP 8.6.0-val. A Larastan javítás utáni eredménye még nincs.
- Következő: a friss #61 CI ellenőrzése.

### 2026-12-02, Codex, Számlázz adapter Larastan/Pint CI-javítás
- Készült: a DOM XML-mapper típusleírása és védekező típusellenőrzése pontosítva; a VatRateResolver tesztduplái PHPUnit-mockra cserélve; a DOMNodeList callback típusa javítva; a Pint által jelzett import- és try/catch-formázás rendezve. A provider műveletek továbbra is fail-closed állapotúak.
- Kipróbálva: `git diff --check` és mindkét módosított PHP-fájl `php -l` ellenőrzése sikeres PHP 8.6.0-val. PHPUnit, Pint és Larastan helyben nem futott; GitHub CI szükséges.
- Következő: a friss #61 CI eredményének ellenőrzése.

### 2026-12-02, Codex, provider által igazolt számladátum szerződés
- Készült: az `InvoiceProviderResult` opcionális `invoiceDate` mezőt kapott; a szinkron issue és az aszinkron eredményrögzítő sikeres, teljes provider-eredménynél menti a ténylegesen visszaadott dátumot. Bizonytalan/hiányos eredmény nem módosítja a korábban rögzített dátumot. Regressziós teszt lefedi az aszinkron rögzítést és a szinkron issue választ.
- Kipróbálva: az öt módosított PHP-fájl `php -l` és `git diff --check` sikeres PHP 8.6 alatt. PHPUnit/Pint/Larastan nem futott: a helyi Docker démon socketje elérhető, de a felhasználó nem jogosult rá; `docker ps` permission denied. Éles provider-hívás nem történt.
- Következő: a branch PR-je és B16G314 Docker CI; utána az adaptereknek a provider válaszából ki kell olvasniuk a számladátumot, ha azt az API visszaadja. A provider-választás/kiállítás addig fail-closed marad, amíg az adapterek teljes mezőellenőrzése és CI-ja zöld.

### 2026-12-02, Codex, #66 PDF retry teszt izolálása
- Készült: a `InvoiceProviderLifecycleTest::provider_preflight_receives_operation_from_locked_invoice` tesztben a queue fake-eli a sikeres providereredmény után ütemezett PDF-archiválást, és ellenőrzi az egyetlen job dispatchét. A teszt nem futtatja inline a külső PDF-letöltést.
- Kipróbálva: B16 PHP 8.5 Dockerben az `ArchiveInvoicePdfJobTest` 2 tesztje/7 assertion zöld; javítás után az `InvoiceProviderLifecycleTest` 6 tesztje/52 assertion zöld. A módosított PHP-fájl `php -l` és a teljes diff `git diff --check` ellenőrzése sikeres. A teljes Pint/Larastan/CI még hátravan.
- Következő: PR #66 teljes CI-ja, majd zöld kapunál merge.

### 2026-12-02, Codex, #62 Billingo konfiguráció merge és #66 szinkron
- Készült: a #62 Billingo tenant konfigurációs API merge-elve, majd a `main` rámerge-elve a #66 preflight ágra; a két naplóütközésben mindkét ág bejegyzéseit megőriztem.
- Kipróbálva: a #62 hét ellenőrzése, köztük a kötelező `CI Gate`, zöld; a #66 összevont PHP fájlok `php -l` és `git diff --cached --check` ellenőrzése sikeres. A #66 új CI még nem indult el a szinkron merge után.
- Következő: a merge commitot pusholni, majd a #66 lint/static/tests teljes CI eredményt megvárni.

### 2026-12-02, Codex, Core VAT treatment merge a #66 preflight ágba
- Készült: a merge-elt #64 VAT-treatment katalógus, számlasor snapshot és issue guard bekerült a preflight ágba; a közös napló- és Invoicing CHANGELOG/AGENTS bejegyzéseket megőriztem.
- Kipróbálva: `git diff --cached --check` és az összes módosult PHP-fájl `php -l` ellenőrzése sikeres; a friss CI push után fut.
- Következő: a friss #66 PHPUnit/static eredmény ellenőrzése.

### 2026-12-02, Codex, Architekt: provider issuance preflight
- Kiegészítés: a művelettípus a zárolt, aktuális számlarekordból származik; az adapter capability/preflight ellenőrzés és a későbbi provider-hívás ugyanazt a típust használja. Módosító számlára regressziós teszt került be.
- Kipróbálva: `git diff --check` és az érintett három PHP-fájl `php -l` ellenőrzése sikeres; PHPUnit nem futott, mert nincs `vendor/bin/phpunit`, a helyi Docker socket pedig nem érhető el.
- Következő: a friss PR #66 CI-ban igazolni ezt a módosító számla útját.
- Döntés: provider-specifikus konfiguráció, mapping és kötelező adatok ellenőrzése helyi preflight szerződésen keresztül, az uncertain művelet-foglalás előtt történik; a preflight nem végezhet külső HTTP-hívást. Hiányzó preflight implementáció vagy false eredmény esetén a kiállítás fail-closed marad.
- Készült: `InvoiceProviderPreflight` Contracts interfész; a kiállítási állapotgép a foglalási tranzakcióban, minden állapotírás előtt hívja. A preflight a teljes számla-snapshotot, műveletet, eredeti számlát és tenant credentialt kapja.
- Kipróbálva: `git diff --check` és az öt módosított PHP-fájl `php -l` ellenőrzése sikeres. A `bash scripts/worktree-setup.sh` az `.env` létrehozása után Composer telepítésnél elakadt, mert a Docker socket nem érhető el; PHPUnit és CI nem futott.
- Nincs kipróbálva: a valódi Billingo és Számlázz mapping-előkészítés, élő API.
- Következő: célzott teszt/CI, majd a két adapter preflight megvalósítása; kiállítás továbbra is letiltott.

### 2026-12-02, Codex, Billingo normál számlakérés leképezése
- Készült: külön, a #62 Billingo tenant mapping ágára épülő worktree-ben létrejött a Billingo `DocumentInsert` mapper és POST kliens. A kiállítás a tenant beállításából veszi a számlatömböt és bankszámlát, a snapshot HMAC alapján kiválasztott partnerre, explicit VAT mappingra és operation-key `vendor_id`-re támaszkodik. A partner adatait a POST előtt Billingo API GET-tel összeveti a vevő snapshotjával. A provider selection/capability továbbra is ki van kapcsolva; módosítás/sztornó nem változott. Devizás issue a hiányzó Core árfolyam-snapshot miatt fail-closed (csak HUF). A natív provider ID konverzió túlcsordulása is elutasításra kerül.
- Kipróbálva: `php -l` a hét módosított PHP-fájlon, `git diff --check` sikeres PHP 8.6.0-val. PHPUnit/Pint/Larastan nem futott: vendor nincs és a helyi Docker socket nem hozzáférhető. Nincs Billingo API-hívás.
- Következő: a konfigurációs PR (#62) és provider preflight PR (#66) CI/merge állapotát ellenőrizni; az issue útvonal CI-val ellenőrizendő, és preflight bekötés előtt nem engedélyezhető.

### 2026-12-02, Codex, Core VAT treatment merge a #62 Billingo ágba
- Készült: a merge-elt #64 explicit VAT-treatment katalógus, számlasor snapshot és issue guard bekerült a Billingo konfigurációs ágba; a közös napló- és Invoicing AGENTS-ütközések mindkét oldalát megőriztem.
- Kipróbálva: `git diff --cached --check` és az összes módosult PHP-fájl `php -l` ellenőrzése sikeres; friss CI push után fut.
- Következő: a friss #62 CI static/lint eredményének ellenőrzése és a tenant VAT-mapping preflight folytatása.

### 2026-12-02, Codex, Billingo settings UI és inputvalidáció CI-javítás
- Készült: a settings oldali Inertia hívás a `Inertia\Inertia` facade-ot használja; a partner mapping API explicit tiltja a vevő PII/fingerprint mezőket.
- Kipróbálva: `git diff --check` és a controller `php -l` sikeres; a korábbi CI #46883360251 1321 tesztet sikeresen, kettőt sikertelenül futtatott, az új CI még hátravan.
- Következő: a friss #62 CI-ban ellenőrizni a PHPUnit és static lépéseket.

### 2026-12-02, Codex, Billingo frontend Pint javítása
- Készült: a PR #62 CI `46875717169`, frontend job `143446481757` alapján a `Settings.vue` formázása javítva.
- Kipróbálva: CI-ban a frontend build és lint sikeres volt; a `vp check` kizárólag ennél az egy fájlnál jelzett formázási hibát. A helyi `npm run check -- --fix`, utána `npm run check`, valamint `git diff --check` sikeres.
- Korlát: helyi `npm run build` és `npm run types:check` nem futott végig, mert a worktree-ben nincs Composer `vendor` és Wayfinder generált fájl. A Docker PHP 8.5 teljes CI a commit után fut.
- Következő: push, majd az új CI eredmény ellenőrzése.

### 2026-12-02, Codex, Billingo PR main-konflikt feloldása
- Készült: a PR #62 docs/handoff-log.md konfliktusát a branch és a main naplóbejegyzéseinek megtartásával oldottam fel; a main NAV-reporting döntésének terv- és Invoicing modulmódosításai is bekerültek.
- Kipróbálva: git merge-tree origin/main origin/feature/invoicing-billingo-config-api a konfliktust kizárólag a handoff naplóra jelezte; git diff --check sikeres.
- Következő: a merge commit pusholása az PR-ágra, majd az új CI eredményének ellenőrzése.

### 2026-12-02, Codex, Billingo Pint utókövetés
- Készült: a CI #232 run 46861413096 egyetlen lint hibája alapján a konfigurációs controller üres konstruktorának Pint formátuma javítva; a partner mapping API változatlanul fail-closed, az issue nincs aktiválva.
- Kipróbálva: Pint módosítás előtti ellenőrzésben ezt az egy hibát jelezte a CI; az új formátum és a git diff --check lokális ellenőrzése sikeres. Éles Billingo API-hívás nem történt.
- Következő: a Pint és diff-check eredményének rögzítése, majd push után az új CI futás figyelése.

### 2026-12-02, Codex, Billingo partner mapping API
- Keszult: jogosultsagvedett, tenant-scoped partner mapping GET/PUT/DELETE, szerveroldali invoice lookup, partner_id-validacio, HMAC-alapu torles es celzott feature tesztek. A provider fail-closed es nincs regisztralva.
- Kiprobalva: git diff --check sikeres. PHP lint es fokuszalt PHPUnit nem futott a Docker subnet pool kimerulese miatt.
- Kovetkezo: a PR CI eredmenyenek ellenorzese.

### 2026-12-02, Codex, Billingo statikus CI-javítások
- Készült: explicit `list<BillingoVatMapping>` típusannotáció a mapping directoryben; a Billingo konfigurációs API teszt saját Billingo tenant teszt concernre váltott, megszüntetve a tiltott Invoicing teszt-importot.
- Kipróbálva: `docker compose run --rm test php artisan test modules/InvoicingBillingo/tests/BillingoConfigurationApiTest.php` nem jutott el a tesztekig: Docker hálózat létrehozása sikertelen, `all predefined address pools have been fully subnetted`. A `git diff --check` és az elérhető PHP syntax ellenőrzés eredményét a commit előtt rögzítem.
- Nincs kipróbálva: PHPUnit futtatás a Docker subnet hiba miatt; provider API hívás nem történt.
- Következő: a PR CI-ben ellenőrizni a javításokat.

### 2026-12-02, Codex, Invoicing VAT Larastan javítás
- Készült: a `DraftInvoices::prepareLines()` PHPDoc-ja most tartalmazza a létrehozott `vat_treatment` kulcsot; a VAT snapshot teszt Core seeder helyett a publikus `VatRateResolver` szerződést mockolja, így nem sérti a modulszabályt.
- Kipróbálva: `git diff --check` és mindkét érintett PHP-fájl `php -l` ellenőrzése sikeres; PHPUnit/Pint/Larastan nem futott helyben.
- Következő: a friss PR #64 CI-ban ellenőrizni a static és teszt lépéseket.

### 2026-12-02, Codex, #64 VAT snapshot tesztadat CI-javítás
- Készült: a round-trip teszt seederrel tölti be az országos ÁFA-katalógust; korábban üres katalógus mellett `Unclassified` treatmentet kapott a `standard` kulcs.
- Kipróbálva: `git diff --check` és `php -l modules/Invoicing/tests/Invoices/InvoiceManagementTest.php` sikeres; PHPUnit nem futott helyi Docker socket-hozzáférés hiányában.
- Következő: push utáni PR #64 CI teszt eredménye.

### 2026-12-02, Codex, Core VAT treatment CI-javítás
- Készült: CI #242 (`46877001877`) static és tests hibák alapján javítva a számlasor VAT treatment snapshot típusleírása és enum összehasonlítása, a migrációteszt ország-előfeltétele, valamint a provider mock tesztek.
- Kipróbálva: a B16 CI-ban 1319 teszt ment át, 5 bukott; az 5 okát a log azonosította. Larastan 4 hibát jelzett, ezek a módosított VAT treatment szerződés és egy új teszt assertion köré estek. Javítás lokális ellenőrzés alatt; új CI futás szükséges.
- Következő: a Docker CI újrafuttatása, majd az adapter és a számlakiállítás fail-closed audit folytatása.

### 2026-12-02, Codex, Invoicing Core VAT CI-javítás
- Készült: a PR #64 CI-ben jelzett Pint import- és teljesen minősített névhibái javítva.
- Kipróbálva: `git diff --check` és a két módosított PHP-fájl `php -l` ellenőrzése sikeres PHP 8.6.0-val. Pint és PHPUnit nem futott; GitHub CI szükséges.
- Következő: a friss #64 CI eredményének ellenőrzése, majd a nyitott PDF-archiválási hibák kezelése.

### 2026-12-02, Codex, Core VAT treatment és számlasor snapshot
- Készült: Core treatment katalógus és migrációs backfill, számlasor treatment snapshot és mismatch issue guard; regressziós tesztek a migrációra, DB/DTO round-tripre és provider-hívás tiltására.
- Kipróbálva: `git diff --check` sikeres. PHPUnit, Pint és statikus ellenőrzés még nem futott.
- Következő: a Docker CI hálózatán célzott tesztek, Pint, Larastan/phpat és teljes CI.

### 2026-12-02, Codex, Invoicing PDF job Larastan javítás
- Készült: a `ArchiveInvoicePdf::tenantId()` visszatérési típusa a tényleges `int` értékre szűkítve, mert a PR #65 static jobja két `return.unusedType` hibát jelzett az el nem érhető `null|string` ágak miatt.
- Kipróbálva: `php -l` és `git diff --check` sikeres; PHPUnit/Pint/Larastan még nem futott a javítás után.
- Következő: a friss PR #65 CI-ban megerősíteni, hogy a static ellenőrzés és a teljes kapu zöld.

### 2026-12-02, Codex, Invoicing PDF-archiválás retry
- Készült: provider-issued PDF letöltése külön tenant-aware queue jobba került, 5 próbálkozással és növekvő várakozással; storage/provider hiba most retryzható, a sikeres archíválás idempotens. Sikertelen állapotnál nincs hamis letöltési hivatkozás.
- Kipróbálva: `git diff --check` és az hat módosított/új PHP-fájl `php -l` ellenőrzése sikeres PHP 8.6.0-val. Worktree setup Composer lépése Docker socket jogosultsághiány miatt megállt; PHPUnit/Pint/Larastan nem futott.
- Következő: a külön PR Docker CI-ja ellenőrizze a queue retryt és S3-archívumot; nincs provider API-hívás.

### 2026-12-02, Codex, Invoicing Architekt-review döntés egységesítése
- Készült: a 8. fejezet közvetlen NAV Online Számla-kibocsátó adapterét eltávolítottam, és a már rögzített Architekt-döntéssel egyezően külön `Invoicing.NavReporting` adatszolgáltatási integrációra cseréltem.
- Kipróbálva: a módosított tervszakasz és az 1. fejezet 2026-12-01-i Architekt-döntése összevetve; nincs kód- vagy külső API-változás.
- Következő: a PR CI-ját ellenőrizni, majd folytatni a közös számla-szerződés és provider workflow hiányait.

### 2026-12-02, Codex, Billingo tenant mapping tárolás

- Készült: Billingo saját tenant-beállítás, partner- és explicit ÁFA-mapping táblák/modellek, tenant-scoped repository és buyer-snapshot HMAC fingerprint. Az issue/módosítás/sztornó és az adapter kiválaszthatósága változatlanul fail-closed.
- Kipróbálva: automatizált tesztek kerültek a PR-be, futtatási eredmény még nincs; éles API-hívás nem történt.
- Következő: a CI eredmény javításai, majd konfigurációs UI/API és a Billingo request-mezők, egyeztetés és PDF-archiválás integrációja.

# Átadási napló

### 2026-12-02, Codex, #61 Számlázz Pint javítás
- Készült: a constructor nyitó kapcsos zárójele a Pint Laravel preset szerinti külön sorra került; az üres `DOMDocument` példányokból eltávolítottam a zárójeleket.
- Kipróbálva: `git diff --check` és mindkét módosított PHP-fájl `php -l` ellenőrzése sikeres; a CI Pint két stílushibát jelzett.
- Következő: a helyi ellenőrzések után commit/push és friss CI a #61 ágon.

### 2026-12-02, Codex, Számlázz Agent lekérdezési XML és XSD
- Készült: a hivatalos XSD-dokumentáció ellenőrzése feltárta, hogy az uncertain XML-lekérdezés hibás `<beallitasok>` gyereket és a query sémában nem definiált `valaszVerzio` mezőt küldött. A PDF-lekérdezés szintén hibás gyökérelemet és struktúrát használt. Mindkét mapper javítva; az issue marad tiltva. Hozzáadtam a hivatalos query, PDF-query és issue XSD snapshotokat, valamint a három mapper-kimenet lokális XSD-validáló tesztjeit.
- Kipróbálva: `git diff --check` és két módosított PHP-fájl `php -l` sikeres. PHPUnit/Pint/Larastan nem futott, mert a worktree-ben nincs vendor és helyi Docker daemon nincs elérhető.
- Következő: PR #61 CI-jával ellenőrizni az XSD-validálást és a teljes PHP/static teszteket; live API-kérés nincs.

### 2026-12-02, Codex, Számlázz közvetlen kiállítási guard sorrendje
- Készült: a PR #61 CI-je egy tesztet jelzett, mert a letiltott közvetlen `issue()` előbb a mapper validációját futtatta. A `SzamlazzInvoiceProvider::issue()` most azonnal a letiltott művelet hibájával áll le, adatvalidáció és hálózati hívás előtt. Commit: `1f4b093`.
- Kipróbálva: `php -l modules/InvoicingSzamlazz/src/Providers/SzamlazzInvoiceProvider.php` (PHP 8.6.0) és `git diff --check` sikeres. A #61 előző CI-futása 1317 tesztet sikeresnek, egyet sikertelennek jelzett; a javítás utáni CI eredménye még nincs.
- Következő: a friss #61 CI eredmény ellenőrzése; a szolgáltató marad fail-closed.

### 2026-12-02, Codex, Szamlazz static es Pint javitas
- Keszult: 0db02c0 javitja a mapper tiouskezeleset es a teszt formatum/statisztikai hibait; PR #61-re pusholva.
- Kiprobalva: git diff --check sikeres; Pint/Larastan/PHPUnit lokalisan nem futott Docker subnet hiba miatt. CI #226 pending.
- Kovetkezo: CI eredmeny ellenorzese; provider tovabbra fail-closed.


### 2026-12-02, Codex, Szamlazz issue/reconcile adapter szelet
- Keszult: DOM-alapu issue XML mapper, operation-key azonosito es HU VAT explicit rate-code/bps allowlist; uncertain reconcile XML query kulcs alapjan, automatikus ujrakuldes nelkul; modositas/sztorno tovabbra tiltva.
- Kiprobalva: git diff --check; host php -l 8.4.25-on, csak reszleges syntax check; hivatalos Agent XML es query XSD leirasok atnezve.
- Nem futott: PHPUnit, Pint, relevans Docker CI (address pool kimerult); fixture XSD validacio es live API.
- Kovetkezo: PHP 8.5 Docker CI zold ellenorzese; addig provider selectability es supportsOperation fail-closed.

### 2026-12-02, Codex, #66 Pint stílushiba
- Készült: eltávolítottam a `InvoiceProviderLifecycleTest` két metódusa közötti fölösleges üres sort; a GitHub lint naplója ezt az egyetlen Pint hibát jelezte a 822 fájlból.
- Kipróbálva: `php -l` és `git diff --check` sikeres. Pintet és PHPUnit-t helyben nem futtattam, mert a worktree-ben nincs telepített vendor, a B16G314 ebben a körben nem elérhető.
- Következő: a javítást commit/push után a PR #66 CI-jával ellenőrizni.

### 2026-12-02, Codex, #66 provider preflight Larastan javítás
- Készült: a Larastan által jelzett két duplikált `InvoiceData` named argument eltávolítva, és a tesztben a nullable preflight snapshot explicit típusellenőrzéssel szűkítve. Provider-működés nem változott.
- Kipróbálva: `git diff --check` és mindkét módosított PHP-fájl `php -l` ellenőrzése sikeres; a korábbi CI static job négy diagnosztikával bukott.
- Következő: commit/push után a friss #66 CI ellenőrzése.

### 2026-12-02, Codex, Billingo tenant konfigurációs felület
- Készült: a tenant settings oldal kezeli a számlatömböt és bankszámlát, a VAT mapping CRUD-ot, valamint a számlánkénti Billingo partner hozzárendelést. A Billingo beállítási link csak akkor jelenik meg az Invoicing oldalon, ha az adapter útvonala be van töltve. Az API JSON-válaszai megmaradtak, az Inertia mentések visszairányítanak.
- Kipróbálva: `git diff --check` és az öt módosított PHP-fájl `php -l` ellenőrzése sikeres a PHP 8.6.0 hoston; ez nem helyettesíti a PHP 8.5 Docker CI-t. Pint, frontend check és PHPUnit még nincs lefuttatva. Külső Billingo API-hívás nem történt.
- Következő: a PHP 8.5 self-hosted CI teljes eredménye, szükséges javítások, majd a nyitva maradt issue adapter-mezőleképezés.

### 2026-12-02, Codex, Invoicing VAT snapshot korrekció
- Készült: a VAT treatment feloldása most a számladátum szerinti Core-kulcsot használja; a sztornó sorok átveszik az eredeti számlasor kezelését. Regressziós teszt a dátumparaméterre és a sztornó öröklésére.
- Kipróbálva: `git diff --check` és a két módosított PHP-fájl `php -l` ellenőrzése sikeres PHP 8.6.0-val. A projekt minimuma PHP 8.5; ez a host ellenőrzés nem helyettesíti a Docker CI-t. PHPUnit/Pint/Larastan még nem futott.
- Következő: a friss commit teljes CI-ja a self-hosted runneren; hiba esetén javítás, zöld eredménynél a VAT contract PR lezárása és a számlázó adapterek folytatása.

### 2026-12-02, Codex, Invoicing későn elkészülő PDF retry
- Készült: a PDF-et még nem visszaadó provider-válasz többé nem zárja sikeresen az archiváló jobot; retryzható hibát ad, különösen a Billingo HTTP 202 feldolgozásához. Regressziós teszt készült.
- Kipróbálva: `git diff --check` és a két módosított PHP-fájl `php -l` ellenőrzése sikeres. PHPUnit/Pint/Larastan nem futott; a PHP 8.5 CI még hátravan.
- Következő: a PR #65 friss CI-jában igazolni a queue retryt és a teljes PHP/static/frontend ellenőrzéseket.


### 2026-12-02, Codex, Invoicing/Billingo lezárás és átadási napló
- Készült: a Billingo PR #54 merge commitja `327ab66e97e0ed3ab6411edb662ecfcd8cd7a0b0`; a Composer-függőségek és mindkét provider modulja megmaradt. Az issue/módosítás/sztornó műveletek fail-closed állapotban maradtak. A handoff-log UTF-8 javítása a #58 PR-rel merge-elve (`c790f1a9974fcd3a2f96ad37e1a2bd824e261d9a)); a #56 és Billingo bejegyzések helyreállítva.
- Kipróbálva: PR #54 CI #204 és post-merge main #205 zöld; handoff PR #58 CI #206 és post-merge main #207 zöld. Composer manifest/lock validálás, JSON-parse és diff-ellenőrzés zöld. Éles Billingo API-hívás nem történt.
- Nyitott: a korábban kért B16 QA-futás a `2b815a05b805b509d662be562b67b1f81fde0cf8` SHA-n nem adott ellenőrizhető teljes CI-kimenetet vagy exit code-ot; a QA konténereket ebben a körben nem érintettem. Billingo provider engedélyezése előtt tenant partner-/blokk-konfiguráció és adóleképezés szükséges.
- Következő: tiszta, elkülönített B16 checkoutban újra ellenőrizni az exact SHA CI-t, majd a Billingo tenant mapping tervét és tesztjeit elkészíteni, provider hívás nélkül.

### 2026-12-02, Codex, Billingo és Számlázz merge
- Készült: PR #54 merge commit 327ab66e97e0ed3ab6411edb662ecfcd8cd7a0b0; a Billingo és Számlázz modulok Composer-függősége és modul-összesítő bejegyzése megmaradt. Az eredeti provider-számla hivatkozás provider-kódja és invoice ID-ja ellenőrzött; issue/módosítás/sztornó fail-closed marad.
- Kipróbálva: PR #54 CI run #204 minden jobja sikeres; merge utáni main CI run #205 minden jobja és a CI Gate sikeres. A Composer manifest és lock valid, JSON-parse és diff-ellenőrzés sikeres. Nem történt éles szolgáltatói API-hívás.
- Következő: a Billingo tenant partner/blokk és alkalmazandó adóleképezés megtervezése és tesztelése, mielőtt bármely dokumentumművelet engedélyezetté válik.

### 2026-12-02, Codex, Billingo eredeti számla referenciájának ellenőrzése
- Készült: a módosító/sztornó művelet megköveteli a meglévő eredeti DTO `providerInvoiceId` mezőjét, és ellenőrzi az eredeti invoice ID-t és provider-kódot; új általános mezőt nem vezet be.
- Kipróbálva: regressziós teszt ellenőrzi a hiányzó vagy más szolgáltatótól származó eredeti hivatkozás fail-closed kezelését; a #54 teljes CI run #204 sikeres.
- Következő: provider-kiállítás engedélyezése előtt tenant-szintű partner-/blokk-konfiguráció és adóleképezés szükséges.

### 2026-12-02, Codex, Billingo adapter első szelet
- Készült: külön `Invoicing.Billingo` modul API v3 klienssel, titokmentes hibákkal, tenant-hitelesítőadat használatával, hálózati kapcsolatpróbával, vendor ID alapú egyeztetéssel, PDF- és Online Számla státusz-lekérdezéssel. A dokumentumkiállítás, módosítás és sztornó fail-closed marad.
- Kipróbálva: a hivatalos Billingo OpenAPI 3.0.15 specifikáció alapján ellenőrzött végpontok és mezők; a PR #54 CI run #204 teljesen zöld. Éles Billingo API-hívás nem történt.
- Következő: tenant partner-/blokk-konfiguráció és adóleképezés; addig a provider nem választható ki és művelet nem hajtható végre.

### 2026-12-02, Codex, Invoicing frontend formatter check
- Készült: a #56 PR `vp check` által jelzett `resources/js/pages/invoicing/Index.vue` formázási hibája javítva; formatter commit `8141091fa8f1f14eaf99203b3e2a6cdce8ed8b87` pusholva a PR ágára.
- Kipróbálva: `docker compose run --rm --no-deps app npm ci` sikeres (237 csomag); `npm run check` előtte csak az `Index.vue` fájlt jelezte; `npm run check:fix` sikeres; az ismételt `npm run check` sikeres (134 fájl formázása, 121 fájl lintje tiszta). GitHub Actions run 197 (`46805354503`) a naplózáskor pending. A `ci frontend` helyi futása Composer archívumhibán megállt, frontend lépésig nem jutott.
- Következő: a #56 CI run eredményének ellenőrzése.

### 2026-12-02, Codex, Invoicing contract CI-javítások
- Készült: #56 PR `cf601c7` javítja az elhagyott számlaadatok öröklését, a Laravel-validált vevő/tétel tömbök PHPStan-típusait és az Invoicing teszt Core-seeder függését. A számlakiállítás továbbra is fail-closed. A #55 Számlázz.hu adapter teljes CI után merge-ölve: `ca2b847b64a9b1e5c61bc24e0c34bee644e4cd81`.
- Kipróbálva: `php -l` az érintett PHP fájlokon és `git diff --check` sikeres. A #56 korábbi run `46796952992` static hibáit pontosan javítottam; a friss run `46800367303` még pending. A #57 run `46796160825` is pending.
- Következő: a friss CI-k bevárása; #56/#57 branch-ek frissítése merge után, majd #54 Billingo CI újraellenőrzése. Provider ÁFA-kód mapping és Billingo partner-/blokk konfiguráció hiányában az adapterek nem aktiválhatók.

### 2026-12-02, Codex, számlakiállítás előtti ÁFA-ellenőrzés
- Készült: provideres kiállítás előtt az Invoicing a seller snapshot országkódjával, a számla dátumával, az explicit ÁFA-kóddal és a rögzített kulccsal ellenőrzi a Core `VatRateResolver` katalógusát. Hiányzó dátum/kód, ismeretlen vagy eltérő kulcs esetén 422-vel, adatbázis-foglalás nélkül leáll. EN/HU hibaüzenet és regressziós teszt került hozzá.
- Kipróbálva: `git diff --check` sikeres. A `docker compose run --rm ci` a Docker socket `permission denied` hibájával elindulni sem tudott; de91a7 CI GitHubon függőben van.
- Kiegészítés: a #55 lint-javítás b6bbf21 commitja a PR ága helyett csak külön `fix/...` ágra került; leszármazási ellenőrzés után fast-forwardként a `feature/invoicing-szamlazz-clean` PR-ágra is feltoltam. A CI újraindult b6bbf21-en.
- Következő: #56, #55 és #54 friss CI eredményeit ellenőrizni; a Core katalógus csak kulcsot validál, provider-adókezelési megfeleltetés továbbra is adapterenként szükséges és fail-closed.

### 2026-12-02, Codex, Invoicing CI formázási javítás
- Készült: a #56 PR `vp check` hibája alapján az új vevőcím-, dátum- és soradatmezők Vue-sablonformázása javítva; commit `afbbcc8` pusholva a `module/invoicing/business-data-contract` ágra.
- Kipróbálva: `git diff --check` sikeres. A `46788358831` run `frontend` jobja `resources/js/pages/invoicing/Index.vue` formázási hibáján bukott; az új `afbbcc8` fejen a CI még nem fejeződött be.
- Külön B16 Billingo QA: a `C:\work\qa-billingo-b16-ci` checkout `qa/billingo-b16-ci`, SHA `2b815a05b805b509d662be562b67b1f81fde0cf8`, tiszta. Két korábbi `docker compose run --rm ci` konténer továbbra is fut, PHPStan elemzéssel és kilépési kód nélkül; Pint (802 fájl) és i18n (1235 kulcs) zöld, static és teszteredmény nincs. A teljes napló eszközkimenet-korlát miatt nem hozzáférhető.
- Következő: a #56 friss CI eredményével igazolni a formázásjavítást, aztán a Core/business contract beolvasztása után a Billingo és Számlázz adapterek rebase-e és végleges CI-je; az explicit országos ÁFA-kezelési katalógus továbbra is nyitott.

### 2026-12-02, Codex, Invoicing üzleti mezők és kezelőfelület
- Készült: külön számlakelte a DTO-ban, migrációban, API-ban és a módosító bizonylat saját dátumaként; piszkozat UI mezők a számlakelte, teljesítés, határidő, fizetési mód, nyelv, mértékegység és explicit ÁFA-kód rögzítésére. A buyer snapshot az ország/irányítószám/város mellett külön utcát és házszámot is tárol.
- Kipróbálva: `git diff --check`; a korábbi head frontend CI-je a most javított `Index.vue` formázásán bukott.
- Nyitott: országonként validált tax treatment katalógus és adapter mapping; PR #54/#55 CI; a B16 Billingo ellenőrzés két PHPStan-konténerre vár, eredményük még nincs.
- Következő: a friss #56 CI után adapterek rebase-e, hiányzó VAT mapping tervezése és a provider guardok feloldásának újraértékelése.

### 2026-12-02, Codex, Invoicing Architekt-review és üzleti szerződés
- Döntések: provider partner-/számlatömb-azonosító adapter tenant-beállításban marad; a teljesítési/fizetési határidő, fizetési mód, nyelv, mértékegység és explicit ÁFA-kód a számla üzleti adata. ÁFA-százalékból nem következtetünk provider-kódra. A próbálkozási idő külön `issue_attempted_at`, az `issued_at` csak megerősített provider-eredménynél áll be; a DTO átveszi a provider által adott időpontot.
- Készült: Invoicing DTO, MariaDB expand migráció, validáció, mentés, sztornó-öröklés, API-kimenet és regressziós teszt bővítése; EN/HU határidő-hibaüzenet.
- Kipróbálva: `git diff --check` sikeres. PHP/Pint/PHPUnit és Docker CI nem futott ezen a checkouton. A kért B16 QA ág aktuális SHA-ja `d8bfb3e8f59aca66715755ba3d96608cf0cb5682`, nem a várt `2b815a0`; a külön T3 QA thread nem kapott B16 shell/Docker hozzáférést, így azon checkout és CI nem készült.
- Nyitott: országonkénti VAT katalógus-validáció; Számlázz.hu `uncertain` egyeztetésnek operation key alapján kell keresnie; Billingo reconciliation ellenőrizze a művelettípust. Ezek adapter-munkák külön modulágon.
- Következő: a PHP-szerződés- és migrációteszteket B16 `docker compose run --rm ci`-vel ellenőrizni; a kért QA-futást csak elérhető B16 terminálon végezni. Utána külön adapter PR-ok és CI.

### 2026-12-02, Codex, Számlázz.hu reconcile CI lint-fix
- Készült: a PR CI-ben Pint-hibát okozó teljesen kvalifikált `InvoiceOperation` név lecserélve importált névre a Számlázz.hu regression tesztben.
- Kipróbálva: `git diff --check`; a `46788271007` lint job 802 fájlon egy Pint `fully_qualified_*` stílushibát talált. A javítás CI-ellenőrzése még nem futott.
- Következő: push után a friss lint/static/tests eredményének bevárása.

### 2026-12-02, Codex, Számlázz.hu adapter előkészítése PR-re
- Készült: külön `InvoicingSzamlazz` modul Agent XML/multipart klienssel, operation key alapú egyeztetéssel, XML-státusz ellenőrzéssel, PDF-lekérdezéssel, maszkolt hitelesítőadattal és fail-closed kiállítással. A globális modul-összesítő frissítve.
- Kipróbálva: célzott teszt 5 teszt / 11 assertion; Pint és PHPStan/phpat zöld. A teljes B16 `docker compose run --rm ci` futás elindult azután, hogy 9 csatlakozatlan Docker-hálózatot biztonságosan eltávolítottunk; a teljes eredmény még nincs meg.
- Nyitott: a DTO-ból hiányzó teljesítési dátum, vevői címrészek, tétel-mennyiségi egység, számlanyelv és provider ÁFA-kód miatt a jogi számla küldése továbbra is tiltott.
- Következő: a teljes Docker CI kimenetének rögzítése, tiszta `origin/main` alapú PR és az ellenőrzések lezárása.

### 2026-12-01, Codex, Invoicing Architekt-review folytatása és Számlázz.hu adapter
- Döntés: a NAV Online Számla API adatszolgáltatást végez, nem számlakibocsátó; a `NAV` ezért nem `invoice-provider`. A tervben a NAV-kapcsolat külön `Invoicing.NavReporting` integráció, amely már kiállított számlaadatot küld. Számlakibocsátóként Számlázz.hu vagy Billingo választható; a NAV Online Számlázó külön termék, API-ját nem feltételezzük az Online Számla API alapján.
- Készült: a `docs/fountaintrade-plan.md` modul- és számlázói döntése ennek megfelelően pontosítva. B16-on GPT-6 Luna/full-access worktree-ben elindult a Számlázz.hu adapter; a megosztott DTO-ból hiányzó jogi/szolgáltatói adatokat fail-closed módon kezeli, Core contract gapet dokumentál.
- Kipróbálva: `fed691b` CI, run `46755632718`: PHPUnit 1282 teszt / 6631 assertion sikeres; static, compat, deploy és frontend zöld. Pint két Invoicing-stílushibát talált. `c5bcf8a` a két hibát javítja; a Pint-ellenőrzés a B16 Docker-konténerben és a `git diff --check` sikeres. Ez a javítás és ez a bejegyzés pusholva lett a #53 PR-ágra; az új CI még fut.
- Következő: a friss CI-t megvárni, majd zöld ellenőrzés után merge. A Számlázz.hu adapter külön ágon készül; valós szolgáltatói API-teszt nincs, mert nincs tesztfiók vagy kulcs.

### 2026-12-01, Codex, Invoicing provider-kiállítási folyamat
- Készült: a tenant aktív providerével működő, idempotens issue/módosítás/sztornó út; a külső hívás előtti `uncertain` foglalás megakadályozza a dupla küldést. Async provider-feladatoknak tenant-scope-olt `RecordInvoiceProviderResult` kapu írja vissza az eredményt, audit-eseményt és opcionális privát PDF-archiválást. Új regressziós teszt a bizonytalan állapot és az egyszeri lezárás ellenőrzésére.
- Kipróbálva: `npm run check` (134 fájl formázott, 121 fájl lint hibátlan), `git diff --check`. PHPUnit/migráció nem futtatható: nincs helyi PHP/Composer, a Docker socket `permission denied` hibát ad.
- Következő: a friss PHP CI megfigyelése; operátori bizonytalan-állapot/reconcile felület, PDF-renderer és valós provider adapterek. Adapterfejlesztéshez a hivatalos API-kat kell ellenőrizni, éles hitelesítő adat nélkül.

### 2026-12-01, Codex, Invoicing bizonytalan állapot egyeztetése
- Készült: provider szerződésbe került a művelet-lekérdezés; `uncertain` számlához manager-only reconcile végpont és UI-gomb. A szolgáltatás lekérdezési eredményt vesz át, nem küld új számlát. A webes toast külön jelzi a függő szolgáltatói választ, és kifejezetten tiltja az ismételt kiállítást.
- Kipróbálva: `npm run check` (134 fájl formázva, 121 lint), `git diff --check`. PHPUnit nem futott; Docker socket engedélyezése nincs.
- Következő: PR CI eredménye, majd hivatalos Számlázz.hu adapter és PDF-renderer. A Számla Agent dokumentáció megerősíti, hogy a kérések HTTPS POST multipart XML-lel mennek az egyetlen agent URL-re, a válasz lehet XML/PDF, a siker pedig számlaszámot ad; hiba esetén nem szabad ciklikusan ismételni.

A FountainTrade 2.0 teljes rendszert érintő átadási naplója. A Claude és a Codex is olvassa és írja; a szabályok az [`AGENTS.md`](../AGENTS.md) „Átadási napló” szakaszában és az [`ft-handoff`](../.ai/skills/ft-handoff/SKILL.md) skillben vannak.

Újabb bejegyzés kerüljön legfelülre. Formátum: dátum, ki (Claude vagy Codex), mi készült, mi van kipróbálva, mi a következő lépés.

### 2026-11-29, 1.9: audit napló és értesítési alap (utólagos bejegyzés, 2026-12-03)
- Készült (PR #23, merge `e6b4470`; commitok `4281f5f`, `858ecb7`, `3d92b5c`, `d6f8134`; részletek: `modules/Core/AGENTS.md`, [`docs/audit.md`](audit.md)):
  - `core_audit_logs` (bővítő migráció `2026_11_29_140000`; `tenant_id` nullable a platformeseményekhez, `actor_id`/`actor_type`, `action`, `subject_type`/`subject_id`, `context`, `ip`, `user_agent`, `occurred_at`; indexek a bérlő+idő, a művelet+idő és a tárgy párosra) és `core_notifications` (`2026_11_29_140100`, bérlőnkénti database notification).
  - `Contracts\Audit\AuditLog` (`record`, `recent`), `AuditEntry`, `AuditRecord`, `AuditLogger`, `AuditContextSanitizer`; a naplózás hiba esetén csak naplóz, kivételt nem dob, a `context`-ből kulcs szerint takarítja a titkokat (jelszó, token, API-kulcs, adószám, IBAN, stb.).
  - `RecordAuditEvent` és `RecordAuthenticationEvent`: `auth.login`, `auth.logout`, `auth.failed` (csak e-mail-hash), `auth.two_factor.failed`, `tenant.created`, `tenant.switched`, meghívó-, szerep-, csomag-, modul-, entitlement- és feature flag-események; a bérlőbeállítás, az egyedi szerepkör és a bérlőprofil létrehozása közvetlenül naplózódik.
  - `Contracts\Notifications\NotificationCenter`, `NotificationService`, `CoreNotification` (`BelongsToTenant`), a `User::notifications()` a bérlői táblára mutat; működő példa a `TenantCreated` utáni `TenantWelcomeNotification` a tulajdonosnak (`core::notifications.welcome.*`, en/hu).
  - Megőrzés: `core_audit.retention_days` (365) és `ft:audit:prune` (`--days`, `--dry-run`, naponta ütemezve a `routes/console.php`-ban).
  - Döntés: nincs külön `core_system_events` tábla; a platformszintű események `tenant_id = NULL` sorok a `core_audit_logs`-ban (indoklás: `docs/audit.md`).
- Kipróbálva:
  - GitHub CI (run `46271275535`) a PR #23 headjén (`d6f8134`): `lint`, `static`, `tests`, `frontend`, `deploy`, `compat` és a `CI Gate` egyaránt zöld; a `tests` job 751 tesztet (3747 assertion) futtatott.
  - Helyben: `docker compose run --rm --no-deps ci lint` zöld (Pint 413 fájl, `ft:i18n:check` 486 kulcs); `php artisan test` 751 teszt / 3748 assertion (a végső, csak tesztet érintő commit előtt). A teljes helyi `docker compose run --rm ci` a sudo-jogosultság hiánya miatt nem futott le.
- Nincs kipróbálva: a teljes helyi CI a végső headen; MariaDB `migrate`/`migrate:rollback` a két új migrációval helyben; a `ft:audit:prune` valódi adaton, éles ütemezéssel; e-mail értesítési csatorna (csak database).
- Szerződésváltozás (DoD P15 kivétel): új `Contracts\Audit\{AuditLog, AuditEntry, AuditRecord}` és `Contracts\Notifications\NotificationCenter`; a `TenantInvitationCreated/Accepted/Revoked` események `occurredAt` és `toAuditContext()` mezőt kaptak; a `CustomRoleService::delete()` aktor paramétert vár; a `User::notifications()` a bérlői táblára mutat. A `ModuleBoundaries.php` és a `phpstan.neon` változatlan.
- Következő: az audit- és értesítési központ felülete; a platformszintű napló admin nézete; a `core_system_events` külön tábla csak akkor, ha a rendszeresemények más olvasási jogot kapnak.
- Megjegyzés: ez a bejegyzés a PR #23-ból kimaradt (a PR P13 pipája ellenére); a központi napló pótlása.

### 2026-12-01, Codex, tenant provider-választás és titkos beállítás
- Készült: adaptermodulokból konfigurálható `InvoiceProviderRegistry`; tenantonként egy aktív provider, a korábbi provider-kulcsok megőrzésével; `encrypted:array` hitelesítőadat-tárolás, titokmentes JSON/debug szerializáció; provider-beállítás GET/PUT útvonalak, dinamikus mező-validáció, jogosultság és audit; Invoicing provider interface konfigurációs szerződése; migráció és tenant/secret regressziós tesztek.
- Kipróbálva: `npm run check` (134 fájl formázva, 121 lint), `git diff --check`. PHPUnit és migráció ezen a változtatáson még nem futott. A `da4365c` fej CI-jában a compat/static/deploy/frontend zöld, a teszt job aktív volt a megfigyeléskor; az új providerbeállítás változása még nincs feltöltve.
- Következő: a providerbeállítást bekötni a kiállítási állapotgépbe; szinkron/async provider-válaszok, bizonytalan eredmény egyeztetése és PDF-archiválás, majd adapterek.

### 2026-12-01, Codex, Invoicing Architekt-review és snapshot/PDF alap
- Döntések: a Core `TenantDetail` nem bővül érzékeny számlázási adatokkal; a Core külön tenant-kontextusos számlázási profil-szerződést ad. A kiállított számla az eladó adatait pillanatképként rögzíti, módosító/sztornó az eredeti pillanatképet és szolgáltatót örökli. Az FT számozás fejlesztői, nem jogi számozás. A külső szolgáltatónál ismeretlen eredmény nem indítható újra vakon. PDF privát, tenant/id-prefixű S3 objektumban marad.
- Készült: Core `TenantInvoiceProfileDirectory` + DTO és Invoicing `InvoiceSellerSnapshot`; a seller snapshot kiállításkor rögzül; módosító/sztornó-öröklés; PDF privát S3 archívum, tenant ellenőrzésű letöltési végponttal; a belső útvonal nem kerül az API-válaszba; biztonsági és adatkezelési tesztek.
- Kipróbálva: `npm run check` (134 fájl formázva, 121 lint), `git diff --check`. A helyi PHP/Composer nincs telepítve és a Docker socket nem elérhető. GitHub CI a `0c4c99c` commiton 1271 tesztet sikeresnek jelzett, 3 assertion bukott (a provider nélküli számsor rekord helyett `null`; Cache-Control direktívák sorrendje). A javítások `6f832ca`-ra felkerültek, ezen a fejen az új CI még nem indult el.
- Nyitott: nincs számlázó adapter, tenant-szintű szolgáltatóválasztó, PDF-renderer vagy háttérsor; a jelenlegi belső `FT-...` issue-flow fejlesztői és nem jogi kiállítás. A privát S3 viselkedést a GitHub CI teszteli, valódi S3 nincs bekötve.
- Következő: a friss CI ellenőrzése, majd a provider-feloldás/kiállítás határának biztonságos lezárása; utána adapter és háttérfolyamat külön moduláris lépésben.

### 2026-12-01, Codex, Invoicing bővítése (kiállítási mag)
- Kiindulás: `origin/main` (`a61b36a`, a #52 POS-merge után); ág: `feature/invoicing-expansion`.
- Készült: számlaállapotok és -típusok bővítése; idempotens kiállítási szolgáltatás tenant/év szerinti zárolt számsorral; kiállítási audit-esemény; kiállított számla szerkesztésének/törlésének tiltása; módosító és negatív sztornó piszkozatok; `InvoiceProvider` szerződés; Könyvelő csak olvasó jogosultsága; Invoicing oldal műveletei, fordítások, migráció és regressziós tesztek. A kód tartalmazza a fejlesztői `FT-{tenant}-{év}` számozást, ez nem tekinthető jogilag validált vagy külső szolgáltatónál kiállított számlának.
- Kipróbálva: `npm run check` zöld (134 fájl formázva, 121 lint); `git diff --check` hibátlan. A `npm run types:check` nem futtatható teljesen, mert a Wayfinder által generált `routes` és `actions` típusok hiányoznak; a `npm run build` PHP hiányában a `php artisan wayfinder:generate` lépésnél áll meg. A helyi PHP/PHPUnit és Docker CI nem futott: PHP/Composer nincs telepítve, a Docker sockethez nincs jogosultság. A PR első GitHub CI-futása a Pint és PHPStan ellenőrzésnél elbukott; a model enum-import javítva, a Pint formátumjavítás pusholva, az új CI-futás eredménye még függőben van.
- Nincs kipróbálva: migráció és tesztkészlet MariaDB-n, párhuzamos számozás; szolgáltatói integráció, PDF-renderelés/tárolás és böngészős folyamat; CI a GitHubon.
- Nyitott: a teljes kiállítói pillanatképhez a Core `TenantDetail` szerződésből hiányoznak cím/adózási mezők; a `InvoiceProvider` szerződés és a kiállítási mezők Architekt-reviewt igényelnek. A jelen szelet nem állít ki külső szolgáltatón keresztül, és nem készít PDF-et; a módosító dokumentum tényleges tartalmát a szolgáltatói szabályok szerint kell majd feloldani.
- Következő: Invoicing/Architekt review, majd teljes Docker CI; a szolgáltatói adapterek és PDF-következő szelet külön feladat.

### 2026-12-01, POS nyugta QR-tokennel, részleges visszárú/sztornó és napi zárás
- Kiindulás: `origin/main` (`87c895d`, a #51 QA-javítás után); ág: `feature/pos-receipts-returns-closing`.
- Készült:
  - **Nyugta és titkos `receipt_token` (`pos_sales.receipt_token`, `ReceiptService`, `ReceiptController`, `pos/Receipt.vue`):** minden eladásnál `bin2hex(random_bytes(32))` token generálódik; a token **soha** nem kerül a lista- (`SaleController::index`) vagy részlet- (`SaleController::show`) válaszokba, kizárólag a `store` JSON nyugta-válaszában, az autentikált nyomtatáson (`GET /app/pos/sales/{sale}/receipt`) és a nyilvános `GET /receipt/{token}` (`throttle:receipt`, érvénytelen/ismeretlen tokenre 404) végponton jelenik meg; `@media print` stílus és szerveroldalon (`BaconQrCode`) generált SVG QR-kód (`data:image/svg+xml;base64,...`).
  - **Részleges visszárú és sztornó (`pos_returns`, `pos_return_lines`, `ProcessReturn`, `ReturnController`, `pos/Show.vue`):** tranzakcióban `lockForUpdate()` az eladáson és a tételeken, egész számú `Money` + `VatCalculator` arányos számítás (`net + vat === gross`), készlet-visszavételezés a `StockLedger`-en (`Receipt`), készpénzes visszatérítés a `CashBook::recordRefund`-on át (elégtelen egyenlegnél / zárt kasszánál `CashOperationRejected` teljes tranzakció-visszagördüléssel és fordított hibaüzenettel), `SaleReturned` esemény és `pos.sale.returned` audit.
  - **Napi zárás (`pos_daily_closings`, `DailyClosingService`, `DailyClosingController`, `pos/Closings.vue`, `pos/ClosingShow.vue`):** időszaki/napi előnézet és zárás mentése ÁFA-kulcsonkénti (nettó, ÁFA, bruttó) és fizetési módonkénti (készpénz, kártya) bontással (visszárúkkal csökkentve), összekapcsolva a `CashBook::dailySummary` napi kasszaállapotával; `DailyClosingCreated` esemény és `pos.closing.created` audit.
  - **Jogosultságok és Cash-szerződésbővítés:** `pos.returns.manage`, `pos.closings.view` (Könyvelő is), `pos.closings.manage` a `modules/Pos/module.json`-ban, `docs/permissions.md` és 20 cellás `PermissionMatrixTest`; `CustomRoleTest` a `PermissionCatalog`-ra állítva; `CashBook::recordRefund`, `CashBook::dailySummary` és `CashBook::rangeSummary` (`CashDailySummaryData`, `CashSessionSummaryData`).
  - **QA-review javítások:**
    - `CashBook::rangeSummary($from, $to, $locationId)` és `EloquentCashBook::rangeSummary()` a többnapos `DailyClosingService::preview()` kassza-összesítéséhez (`opening_float_total` az időszak legkorábbi nyitása, mozgások összegezve, `expected_cash_total` az időszak végi egyenleg).
    - `DailyClosingService::close()` elkapja a párhuzamos `UniqueConstraintViolationException` kivételt és `InvalidDailyClosing::alreadyClosed()` (422) választ ad 500 helyett.
    - A publikus és nyomtatási nyugtáról (`ReceiptData`, `ReceiptService`, `Receipt.vue`) eltávolítva a kereskedő személyes e-mail-címe és telefonszáma (csak név, cégnév, adószám, telephely/cím és tételek maradnak).
    - `modules/Cash/AGENTS.md` dokumentálja a `no_active_register` (figyelmeztetés + `null`) és a `no_open_session` (`CashOperationRejected::noOpenSession()` visszagördülés) közötti szándékos különbséget `recordRefund`-nál.
- Kipróbálva:
  - `docker compose run --rm ci` – **1260 teszt / 6501 assertion** zöld (MariaDB + RustFS), Pint (768 fájl), `ft:i18n:check` (1213 kulcs `en`, `hu`), Larastan + phpat (0 hiba), `vite build`, `vp check` (134 fájl formázva, 121 lint), `vue-tsc`, shellcheck és 89 bats teszt mind zöld.
  - `bash scripts/ci-compat.sh` – `87c895d` (**1226 teszt / 6184 assertion**) zöld az új sémán.
  - MariaDB migrációs lánc: `migrate:fresh`, `migrate:rollback --step=5`, `migrate` hibátlan.
- Nincs kipróbálva: böngészős kézi nyomtatási és QR-próba; éles kék-zöld telepítés; a GitHub `CI Gate` a push után.
- Következő: a PR (`feature/pos-receipts-returns-closing` → `main`) `CI Gate` zöld jelzésének megvárása.

### 2026-12-01, Day 3–7 QA-javítás (Reports, POS, Cash)
- Kiindulás: `origin/main` (`494490d`, a #50 napló-merge után); ág: `fix/qa-day3-7-critical`.
- Készült:
  - **Reports (`ReportController`):** központi `sanitizeCsvCell(string $value): string` segéd minden CSV-export cellára (CWE-1236 védelem: vezető vagy whitespace utáni `=`, `+`, `-`, `@`, `\t`, `\r` elé `'` előtag kerül); a `export()` egyszer kérdezi le a `$currency`-t és átadja a `salesCsv()`/`purchasesCsv()`-nek a `major()`-hoz. Regressziós teszt a `ReportExportTest`-ben (`=cmd()`, `+1+1`, `@SUM(...)`, `\t-1+1`).
  - **POS (`StoreSaleRequest`):** a `'lines.*.vat_rate_bp'` szabály szűkítve a támogatott magyar ÁFA-kulcsokra (`Rule::in([0, 500, 1800, 2700])`). Regressziós teszt a `SaleManagementTest`-ben (érvénytelen `1234`, `9999`, `-1` → 422; engedélyezett kulcsok → 201).
  - **Cash (`EloquentCashBook`, `CashOperationRejected`, `CashController`, `CashServiceProvider`, `cash.php` en/hu):** a `recordSale()` strukturált `warning` naplót (`cash.sale_movement_skipped`: `tenant_id`, `location_id`, `sale_id`, `reason`: `no_active_register` / `no_open_session`) ír, ha a készpénzes eladás nem kerül kasszakönyvbe; a `recordMovement()` elutasítja a negatív `expected_cash` egyenleget okozó `out` mozgást (`CashOperationRejected::insufficientCash()`, en/hu fordítással); a `CashBook` kötés `bind`-ra állítva, hogy a `Log::spy()` bármikor működjön. Regressziós tesztek a `CashManagementTest`-ben.
- Kipróbálva:
  - `docker compose run --rm test php artisan test --compact` – **1226 teszt / 6184 assertion** zöld (MariaDB + RustFS).
  - `docker compose run --rm test php artisan test modules/Reports/tests/Reports/ReportExportTest.php --compact` – **8 teszt / 26 assertion** zöld.
  - `docker compose run --rm --no-deps ci lint` – Pint (728 fájl) és `ft:i18n:check` (1108 kulcs `en`, `hu`) zöld.
  - `docker compose run --rm --no-deps ci static` – Larastan + phpat 0 hiba.
  - `docker compose run --rm --no-deps ci frontend deploy compat` – `vite build`, `vp check` (130 fájl formázva, 117 lint), `vue-tsc`, `shellcheck` és 89 `bats` teszt zöld; a `compat` worktree-ben átugorva (nincs migrációs/telepítői változás).
- Nincs kipróbálva: az országos ÁFA-törzs dinamikus bekötése a POS-ba (későbbi szelet); böngészős kézi kör; éles kék-zöld telepítés; a `compat` próba külön host futtatása (migráció nem változott).
- Következő: a PR (`fix/qa-day3-7-critical` → `main`) `CI Gate`-jének megvárása és a review.

### 2026-12-01, Claude, Reports riportok és CSV-export (Day 7)
- Kiindulás: `origin/main` (`2962b67`, a #48 Purchasing merge után); ág: `feature/reports-foundation`, ugyanaz a worktree.
- Merge: #49, head `b5e7612`, merge commit `c10af6f` (2026-12-01); a `CI Gate` mind a 7 jobja zöld.
- Készült:
  - **Reports modul** (`fountaintrade/module-reports` 2.0.0; requires core, catalog, inventory, pos, purchasing, invoicing): saját tábla és migráció nélkül, kizárólag a modulok `Contracts` felületein.
  - `ReportPeriod` (zárt időszak, legfeljebb 366 nap), `ReportService` (napi eladások, top termékek, áruátvételek, piszkozat-számlák, készlet), DTO-k; az összegek a bérlő pénznemében, a Core `Money`-val formázva.
  - `/app/reports` oldal időszakválasztóval, összesítő kártyákkal, napi/top/áruátvétel/készlet táblákkal, `/app/reports/help` súgó en/hu; JSON-válasz is.
  - CSV-export: `/app/reports/export/sales|purchases|stock`, pontosvesszős elválasztóval, UTF-8 BOM-mal, `text/csv` fejléccel.
  - **Szerződésbővítés (P15):** `Pos\Contracts\SaleDirectory::between`, `Invoicing\Contracts\InvoiceDirectory::between`, `Purchasing\Contracts\PurchaseReceiptDirectory::between` (zárt időszak, bérlőre szűrve), a modulok AGENTS/CHANGELOG és szerződéses tesztjeik frissítve.
  - `reports.view` / `reports.export` (Tulajdonos, Vezető, Könyvelő); a gyökér `composer.json`/lock, `autoload-dev`, modul-összesítő, `docs/permissions.md` `## reports`, sidebar, modul-`AGENTS.md`/`CHANGELOG`.
  - **Core-alapvonal:** a Könyvelő új `reports.*` jogosultságai miatt a `CustomRoleTest`, a `TenantPermissionIsolationTest` és a `TenantSelectionTest` egy-egy elvárt jogosultságlistája a `PermissionCatalog`-ra állítva.
- Döntés: csak olvasható szelet, nincs esemény és audit; nincs feature flag (Tulajdonos/Vezető/Könyvelő). Minden összeg a bérlő alapdevizájában; a devizánkénti bontás, a készletérték és a kassza-riport későbbi szeletek.
- Kipróbálva:
  - Fókuszált: `modules/Reports/tests` – **30 teszt / 154 assertion**; a három érintett Core teszt – **29 / 316**; a szerződéses és mátrix tesztekkel együtt **73 / 260** zöld.
  - Teljes készlet: **1215 teszt / 6143 assertion** zöld.
  - Pint, PHPStan + phpat 0 hiba, `ft:i18n:check` 1107 kulcs, `vp check`, `vue-tsc`, `vite build` zöld; migráció nincs (a modulnak nincs táblája).
  - Böngésző (headless Chromium, Playwright-konténer): a 2026-12-01–2026-12-31 időszakra a riport 3 áruátvételt (11 430 Ft bruttó) és 19.000 Coffee 500g készletet mutatott; a három CSV (sales/purchases/stock) 200-zal, `text/csv` fejléccel, helyes fej- és törzsorokkal jött le; a súgó betöltött. Képek: `reports-01-default.png` … `reports-03-help.png` (nem kerültek a tárba).
- Nincs kipróbálva: devizánkénti bontás, készletérték, kassza- és zárási riport, előrejelzés (nincsenek); angol nyelvű böngészős kör; nagy adathalmaz (a szerződések teljes időszakos listáját tölti be); éles kék-zöld telepítés; a GitHub `CI Gate` a push után.
- Következő: a független QA-review; a Day 6–7 zárójelentés a főszálnak elkészült.

### 2026-12-01, Claude, Purchasing beszállító és áruátvétel (Day 6)
- Kiindulás: `origin/main` (`4ed68cb`, a #47 Invoicing merge után); ág: `feature/purchasing-foundation`, ugyanaz a worktree.
- Merge: #48, head `e5e41f6`, merge commit `2962b67` (2026-12-01); a `CI Gate` mind a 7 jobja zöld.
- Készült:
  - **Purchasing modul** (`fountaintrade/module-purchasing` 2.0.0; requires core, catalog, inventory): `purchasing_suppliers` / `purchasing_receipts` / `purchasing_receipt_lines`; `Contracts\SupplierDirectory`, `PurchaseReceiptDirectory`, `SupplierData`, `PurchaseReceiptData`, `PurchaseReceiptLineData`, `InvalidPurchase`; `ReceivePurchase` szolgáltatás (bérlői pénznem, katalógus-tétel cikkszám alapján, ÁFA a Core `VatCalculator`-ral, készletbevétel az Inventory `StockLedger`-en, teljes visszagördülés hiba esetén).
  - Beszállítói törzs CRUD és áruátvétel a `/app/purchasing` oldalon és `/app/purchasing/help` súgó, en/hu; JSON-válasz is. A beszállító neve pillanatképként a bizonylaton marad törlés után is.
  - `SupplierCreated` / `SupplierUpdated` / `SupplierDeleted` / `PurchaseReceived` események és `purchasing.supplier.*` / `purchasing.receipt.received` audit; `purchasing.view` / `.manage` (Tulajdonos, Vezető).
  - Gyökér `composer.json`/lock, `autoload-dev`, modul-összesítő, `docs/permissions.md` `## purchasing`, modul-`AGENTS.md`/`CHANGELOG`, sidebar.
- Döntés: beszállító + áruátvétel szelet; nincs beszerzési rendelés, szállítólevél-egyeztetés, devizaárfolyam, beszállítói elszámolás és készletértékelés (későbbi szeletek). Nincs feature flag: a Tulajdonos/Vezető számára teljes szelet. A készletértékeléshez a `StockLedger` egységköltség-bővítése szerződés-igény az Architekt felé.
- Kipróbálva:
  - Fókuszált: `modules/Purchasing/tests` – **41 teszt / 159 assertion** zöld.
  - Teljes készlet: **1180 teszt / 5973 assertion** zöld.
  - Pint, PHPStan + phpat 0 hiba, `ft:i18n:check` 1064 kulcs, `vp check`, `vue-tsc`, `vite build` zöld.
  - MariaDB: `migrate` az új táblákkal, `migrate:rollback --step=1`, majd `migrate` hibátlan; a fejlesztői adatbázison `ft:permissions:sync` lefutott (2 új jogosultság, 4 kiosztás).
  - Böngésző (headless Chromium, Playwright-konténer): beszállító létrehozása → áruátvétel 3 × Coffee 500g, 1 000 Ft nettó egységköltség, 27% → 3 000 Ft nettó / 810 Ft ÁFA / 3 810 Ft bruttó, a bizonylat a listán megjelenik; zöld. Képek: `purchasing-01-empty.png` … `purchasing-03-receipt.png` (nem kerültek a tárba).
- Nincs kipróbálva: beszerzési rendelés, szállítólevél, deviza, készletértékelés (nincsenek); angol nyelvű böngészős kör; nagy adathalmaz (nincs lapozás); éles kék-zöld telepítés; a GitHub `CI Gate` a push után.
- Következő: a Day 7 (Reports) követte a friss mainről; a független QA-review nyitott.

### 2026-12-01, Claude, Invoicing piszkozat-számla mag (Day 5)
- Kiindulás: `origin/main` (`58ce24d`, a #46 POS/Cash merge után); ág: `feature/invoicing-mvp`. A Day 4 (#46) integrálva.
- Készült:
  - **Invoicing modul** (`fountaintrade/module-invoicing` 2.0.0; requires core): `invoicing_invoices` / `invoicing_invoice_lines`; `Contracts\InvoiceDirectory`, `InvoiceData`, `InvoiceLineData`, `InvoiceStatus` (`draft`); `DraftInvoices` szolgáltatás (létrehozás, szerkesztés, törlés, ÁFA a Core `VatCalculator`-ral, bérlői pénznem); `InvoiceDrafted` / `InvoiceUpdated` / `InvoiceDeleted` és `invoicing.invoice.*` audit; `/app/invoicing` oldal és súgó; `invoicing.invoices.view` / `.manage` (Tulajdonos, Vezető).
  - A vevő adatai (név, adószám, ország, irsz., város, cím) a számlára másolt **pillanatkép**; a modul nem függ a Customers modelltől.
  - Gyökér `composer.json`/lock, `autoload-dev`, modul-összesítő, `docs/permissions.md` `## invoicing`, modul-`AGENTS.md`/`CHANGELOG`, sidebar.
- Döntés: piszkozat-only szelet; nincs kiállítás, számlaszám/sorozat, PDF, szolgáltató, sztornó/módosító, devizaárfolyam; ezek későbbi szeletek. A Könyvelő olvasási joga szintén később jön (a Core-alapvonal nem változott).
- Kipróbálva:
  - Fókuszált: `modules/Invoicing/tests` – **32 teszt / 110 assertion** zöld.
  - Teljes készlet: **1135 teszt / 5797 assertion** zöld.
  - Pint, PHPStan + phpat 0 hiba, `ft:i18n:check` 1004 kulcs, `vp check`, `vue-tsc`, `vite build` zöld.
  - MariaDB: `migrate` az új táblákkal, `migrate:rollback --step=1`, majd `migrate` hibátlan.
  - Böngésző (headless Chromium, Playwright-konténer): piszkozat létrehozása (vevő + 1 000 Ft nettó, 27% → 1 270 Ft bruttó) → szerkesztés (1 200 Ft → 1 524 Ft) → törlés; zöld. Képek: `invoicing-01-empty.png` … `invoicing-04-deleted.png` (nem kerültek a tárba).
- Nincs kipróbálva: kiállítás, számlaszámozás, PDF, szolgáltatók, sztornó/módosító (nincsenek); angol nyelvű böngészős kör; nagy adathalmaz; éles kék-zöld telepítés; a GitHub `CI Gate` a push után.
- Következő: a PR `CI Gate`-je és QA-review, majd merge; utána a következő napok (Billing/ExchangeRates/Reports) a friss mainről.

### 2026-12-01, Claude, POS és CashManagement (Day 4)
- Kiindulás: `origin/main` (`ad377d8`, a #43 Inventory és a #44 Customers merge után); ág: `feature/pos-cash-management`, ugyanaz a worktree. A #39 lokalizációs PR érintetlen.
- Készült:
  - **POS modul** (`fountaintrade/module-pos` 2.0.0; requires core, catalog, customers, inventory): `pos_sales` / `pos_sale_lines`; `Contracts\SaleDirectory`, `SaleData`, `SaleLineData`, `PaymentMethod`; `Checkout` szolgáltatás (bérlői pénznem, katalógus- vagy kézi tétel, ÁFA a Core `VatCalculator`-ral, készletkiadás a `StockLedger`-en, készpénz/kártya, visszajáró); `SaleCompleted` esemény és `pos.sale.completed` audit; `/app/pos` oldal és súgó; `pos.sales.view` / `pos.sales.sell` (Tulajdonos, Vezető, Pénztáros).
  - **Cash modul** (`fountaintrade/module-cash` 2.0.0; requires core, inventory, pos): `cash_registers` / `cash_sessions` / `cash_movements`; `Contracts\CashBook` és DTO-k; nyitás/zárás várt–megszámolt–eltérés számítással; négy esemény és audit; `/app/cash` oldal és súgó; `cash.view` / `cash.manage` (Tulajdonos, Vezető, Pénztáros). A készpénzes POS-eladás a `SaleCompleted` listeneren át mozgást kap a telephely nyitott kasszájában.
  - A gyökér `composer.json`/lock, `autoload-dev`, a modul-összesítő, a `docs/permissions.md` `## pos` és `## cash` szakasza, a modul-`AGENTS.md`/`CHANGELOG`; a sidebar két új menüpontja.
  - **Core-alapvonal:** a Pénztáros most kap `pos.*` és `cash.*` jogosultságot; a Core `RoleAssignmentTest` és `TenantPermissionIsolationTest` három, korábban üres pénztáros-jogosultságot váró állítását a `PermissionCatalog::grantsFor(Cashier)`-re állítottam (az Inventory AGENTS.md által előre jelzett frissítés).
- Döntés: a POS commit után a Cash listener külön tranzakcióban rögzíti a készpénzmozgást (hiba esetén naplóz, az eladás megmarad); egy telephelyen egy pénztár és egy nyitott kassza; az ÁFA-kulcs a felületről jön (27/18/5/0, bázispontban), a Core ÁFA-törzs bekötése későbbi szelet; nincs nyugta/visszárú/offline/fiskalizáció.
- Kipróbálva:
  - Fókuszált: `modules/Pos/tests` + `modules/Cash/tests` – **54 teszt / 212 assertion**; a Core mátrixszal együtt **85 / 277** zöld.
  - Teljes készlet: **1099 teszt / 5671 assertion** zöld (a Core-alapvonal javítása után; az első futás 3 Core-állításon bukott, ezek a pénztáros új jogosultságaira vonatkoztak).
  - Pint, PHPStan + phpat 0 hiba, `ft:i18n:check` 961 kulcs, `vp check`, `vue-tsc`, `vite build` zöld.
  - MariaDB: `migrate` az új táblákkal, `migrate:rollback --step=2`, majd `migrate` hibátlan.
  - Böngésző (headless Chromium, Playwright-konténer): pénztár létrehozása → kassza nyitása 10 000 Ft-tal → POS készpénzes eladás (1 000 Ft nettó, 27% → 1 270 Ft bruttó, 730 Ft visszajáró) → a kasszában automatikus 1 270 Ft-os eladás-mozgás, várt 11 270 Ft → zárás 11 270 Ft-tal, eltérés 0. A képek: `pos-cash-01-register.png` … `pos-cash-05-closed.png`; a szkript nem került a tárba.
- Nincs kipróbálva: nyugta, visszárú/sztornó, offline PWA, fiskalizáció, banki letét (nincsenek); angol nyelvű böngészős kör; nagy adathalmaz (nincs lapozás); éles kék-zöld telepítés; a GitHub `CI Gate` a push után.
- Következő: a PR `CI Gate`-je és QA-review, majd merge; utána a Day 5 (Invoicing mag) a friss mainről.

### 2026-12-01, Claude, Inventory: a main beolvasztása (#44) és az F2 lezárása
- Kiindulás: a #43 PR `ca3f5ec` headje, `feature/inventory-foundation` worktree. Közben a #44 (Customers) beolvadt a mainbe (`6f98015`), ezért a #43 konfliktusba került; a `C:\work\fountaintrade` checkout érintetlen maradt.
- Készült:
  - **Konfliktus feloldása:** `origin/main` (`6f98015`) beolvasztva a branchbe (`835be56` merge commit). Ütköző fájlok: `AGENTS.md` (modul-összesítő Customers sora), `composer.json` (`module-customers` require), `composer.lock` (a Customers csomag), `docs/handoff-log.md` (mindkét fél új bejegyzései), `docs/permissions.md` (`## customers` szakasz), `resources/js/components/AppSidebar.vue` (Customers menüpont). Mindkét fél változása megmaradt: a main-oldali 39 fájl / 2788 sor hiánytalanul bejött (`git diff ca3f5ec HEAD` a main diffje), a mainhez mért diff csak az Inventory-szelet (64 fájl). Force-push és reset nem történt.
  - **F2 lezárása:** a Playwright E2E a mergelt kódon (benne a main `tenantSelection.ts` javítása) chromiumon és firefoxon zöld. A korábbi megszakadás oka a teszt oldalán volt: a POST utáni 4 s várakozás rövidebb volt a terhelt gépen mért 2–10 s válaszidőnél, a reload megszakította a kérést (nginx `499`), az újrapróbáló hurok pedig újra elküldte ugyanazt a mozgást (az 5-ből 3 helyett 1 lett). A spec most egyszer küld, majd reloaddal pollozza a szerver állapotát (20 × 3 s), és naplózza, hányadik pollra látszik a változás; így nincs dupla alkalmazás, és a lassú környezet nem ad hamis hibát.
- Kipróbálva:
  - `docker compose run --rm ci` a mergelt fán: zöld – Pint, `ft:i18n:check` **850 kulcs** (en, hu), PHPStan + phpat 0 hiba, PHPUnit **1037 teszt / 5428 assertion**, `vite build`, `vp check` (120 fájl formázva, 107 lint), `vue-tsc`, shellcheck + 89 bats; a `compat` lépés a worktree miatt kimaradt (kézzel futott, lásd lent).
  - `bash scripts/ci-compat.sh`: zöld – nincs új contract-migráció, az előző kiadás (`6f98015`) **965 teszt / 5183 assertion** az új sémán.
  - GitHub `CI Gate` a `835be56` headen: **7/7 zöld** (lint, static, tests, frontend, deploy, compat, CI Gate).
  - Playwright E2E (`npx playwright test --config=e2e/playwright.config.ts`, helyi stack `http://localhost:23430`, demo manager): **2/2 zöld – chromium 2,6 perc, firefox 1,8 perc**; a lépések a poll 1–2 alatt látszottak.
- Nincs kipróbálva: éles séma és telepítés; az E2E a CI runneren (a workflow-ban nincs Playwright lépés); nagy adathalmaz; valódi kék-zöld telepítés.
- Utólag: a #43 PR-t a tulajdonos a `835be56` headen, `ad377d8` merge committal beolvasztotta (2026-12-01 00:53 UTC), mialatt ez a bejegyzés készült; ez a két commit (E2E-poll javítás és ez a napló) ezért külön követő PR-ban megy a mainbe. Utána átvezetés (`stock_transfers`) és leltár (`stock_takes`).

### 2026-12-01, Claude, Customers: a #44 független QA-átnézése
- Kiindulás: a #44 `feature/customers-foundation` ága (`dd7d457`), a PR-en zöld `CI Gate` (7/7 check). A QA a saját diffet nézte át (tenancy, jogosultság, audit, tesztek valódisága, DoD, i18n, migráció).
- Készült (a talált pontok javítása):
  - Az audit `subject_type` `customer` helyett `customers_customer` (a Catalog `catalog_product` mintájára); a tesztek frissítve.
  - A keresőkifejezés most a létrehozás és a szerkesztés után is megmarad: a Wayfinder űrlap-URL-ek a `q` paramétert is viszik; új tesztek a create/update átirányításra.
  - A `q` hossza szerveroldalon 100 karakterre vágva (védekező korlát); teszt a `search` propra.
  - Dokumentáció: `docs/permissions.md` „adatlap” szó törölve (nincs külön adatlap); a modul `AGENTS.md` kimondja, hogy a céges adószám ebben a szeletben nem kötelező, és hogy a lista/keresés az inaktív vevőket is mutatja; `CHANGELOG` kiegészítve.
- Kipróbálva:
  - Fókuszált: `docker compose run --rm test php artisan test modules/Customers/tests --compact` – **46 teszt / 157 assertion** zöld.
  - Teljes készlet: `docker compose run --rm test php artisan test --compact` – **965 teszt / 5183 assertion** zöld.
  - Pint, PHPStan + phpat 0 hiba, `vp check` (115 fájl formázva, 102 lint), `vue-tsc`, `vite build` zöld.
  - Böngészős folyamat újra (headless Chromium, Playwright-konténer): létrehozás → szerkesztés → keresés → törlés, a szűrő megmarad; zöld.
- Nincs kipróbálva: a GitHub `CI Gate` a push után; angol nyelvű böngészős kör; nagy adathalmaz; valódi kék-zöld telepítés.
- Következő: a frissített PR `CI Gate`-je és a review; merge nem történt.

### 2026-11-30, Claude, Customers: vevőtörzs (önálló modulszelet)
- Kiindulás: `origin/main` (`e855228`, a #42 merge); ág: `feature/customers-foundation`, saját T3 worktree. A #43 Inventory PR-hoz nem nyúltam, arra nem épült; a Catalog szeletek érintetlenek.
- Készült:
  - **Új Customers modul** (`modules/Customers`, `fountaintrade/module-customers` 2.0.0, `core ^2.0`): `module.json`, path-csomag, `CustomersServiceProvider`, `AGENTS.md` (modulterv és elfogadási feltételek), `CHANGELOG.md`; a gyökér `composer.json` require-je és `autoload-dev` névtere; a gyökér `AGENTS.md` modul-összesítője.
  - **Vevőtörzs**: `customers_customers` tábla (`tenant_id` FK cascade, `name`, `type`, `email`, `phone`, `tax_number`, `country_code`, `postal_code`, `city`, `address_line`, `notes`, `active`; indexek `(tenant_id, name)` és `(tenant_id, email)`), `Models\Customer` a `BelongsToTenant` traittal. A vevőtípus `private_person` / `domestic_company` / `eu_company` / `third_country_company`.
  - **Szerződés és események**: `Contracts\CustomerDirectory` (`find`, `search`, mindig a bérlőre szűrve, kontextus nélkül `MissingTenantContext`), `CustomerData`, `CustomerType`; `CustomerCreated` / `CustomerUpdated` / `CustomerDeleted` `toAuditContext()`-tel.
  - **Felület**: `/app/customers` lista kereséssel (név, e-mail, telefon, város), létrehozás, módosítás és törlés (Inertia `customers/Index`); JSON-válasz is. Az országkódot a Core `Contracts\Countries\CountryRepository` szerződésén ellenőrzi és nagybetűsíti; a keresőkifejezés a létrehozás/szerkesztés/törlés után is megmarad.
  - **Jogosultság és audit**: `customers.view` és `customers.manage` (Tulajdonos, Vezető); `docs/permissions.md` `## customers` szakasz; HTTP-mátrix teszt. A létrehozás/módosítás/törlés `customers.customer.created` / `.updated` / `.deleted` auditbejegyzést ír; az audit kontextus csak az azonosítót, nevet, típust és aktort tartalmazza (az e-mail, telefon és cím szándékosan nem kerül bele).
  - **Törlés**: `Services\CustomerDeletion` sorzárolással; a `CustomerDeleted` esemény `afterCommit`-tel a legfelső tranzakció sikeres commitja után megy ki, külső rollback esetén nincs esemény és audit.
  - **Fordítás**: `customers::customers.*` en/hu kulcsok (magyar tegező), a menüpont a `AppSidebar`-ban.
  - **App-réteg javítás (a böngészős próba találta)**: `resources/js/lib/tenantSelection.ts` – Inertia v3-ban a kezdeti page payload a `<script data-page="app">` elemben van, a régi `#app[data-page]` olvasás `null`-t adott; teljes oldalbetöltés után ezért minden Inertia POST `X-Tenant-Selection` fejléc nélkül ment, és a `tenant` middleware 409-cel elutasította. Az olvasás most a script tartalmát használja, a régi hely fallback.
- Döntés: a tábla neve `customers_customers` (modul-előtag + entitás); az e-mail nem egyedi (közös pénzügyi kontakt is lehet, bérlők között is ismételhető); a cím egy szabad szöveges sor, a strukturált bontás a számlázási szeleté; nincs feature flag, mert a funkció a Tulajdonos/Vezető számára teljes, nem félkész (a Catalog 3.1 döntésével egyezően).
- Kipróbálva:
  - Fókuszált: `docker compose run --rm test php artisan test modules/Customers/tests --compact` – zöld (43 teszt).
  - `docker compose run --rm ci`: az első teljes futás minden lépése zöld volt a `vp check` formázási hibájáig (Pint, `ft:i18n:check` 765 kulcs, PHPStan + phpat 0 hiba, PHPUnit **962 teszt / 5177 assertion**, `vite build`, `vue-tsc`, shellcheck + 89 bats). A `tenantSelection.ts` formázását javítva a második teljes futás a teszteken (962 / 5177), a buildon, a `vp check`-en (115 fájl formázva, 102 lint) és a `vue-tsc`-n zölden átment, majd a 30 perces futásidő-korlát a bats közben megszakította; a `deploy` lépést (shellcheck + 89 bats) külön futtatva zöld (`==> CI passed`). A `compat` a worktree miatt kimaradt.
  - MariaDB: `migrate:fresh` → `migrate:rollback --step=1` → `migrate` hibátlan (a `customers_customers` migráció `down()`-ja is).
  - Böngésző: a T3 Code-ban a beépített böngésző nem volt csatlakoztatva (`browser.not_attached`), a projektben nincs Playwright-suite; ezért eldobható `mcr.microsoft.com/playwright:v1.56.0-noble` konténerrel, headless Chromiummal futtattam a folyamatot a `http://host.docker.internal:23770` ellen (manager@example.com, „Pelda Bolt” bérlő): belépés → `/app/customers` → létrehozás (Belföldi cég, HU, adószám, irsz., város, cím) → szerkesztés → keresés (`q`) → törlés megerősítéssel. Minden lépés zöld, a toastok magyarul jelentek meg, a keresés a törlés után is megmaradt; a négy képernyőkép a munkaállomás temp mappájában (`01-customers-empty.png` … `04-customers-deleted.png`). A szkript nem került a tárba (nincs projekt Playwright-suite); a DoD F2 kézi bizonyítéka.
- Nincs kipróbálva:
  - a GitHub `CI Gate` a push után; valódi kék-zöld telepítés az új modullal és migrációval;
  - angol nyelvű böngészős kör (a kulcsokat az `ft:i18n:check` ellenőrzi);
  - nagy adathalmaz (a lista nem lapozott, csak a keresés szűkít);
  - a `docs/ARCHITEKTURA.md` a tárban nem található (a terv hivatkozik rá a 6. szakaszban), ezért a modulhatár-, tenancy- és audit-szabályokat az `AGENTS.md`, a `docs/permissions.md`, a DoD és az `ft-*` skillek alapján alkalmaztam.
- Következő: a PR `CI Gate`-je és QA-review; merge után az Inventory (#43 érintetlen), majd a Customers következő szeletei (NAV adószám-lekérdezés, GDPR, POS/Loyalty).

### 2026-11-30, Claude, Inventory: felhasználói súgó (F5) és Playwright E2E (F2)
- Kiindulás: a #43 PR `309d864` headje, `feature/inventory-foundation` worktree. A `C:\work\fountaintrade` checkout továbbra is a `feature/website-localization` ágon áll, érintetlen.
- Készült:
  - **Súgó (F5):** `/app/inventory/help` (`HelpController::show`, Inertia `inventory/Help`) en/hu tartalommal: első lépések, telephelyek, készletmozgások, mennyiségi szabályok (három tizedes, vessző/pont, nincs negatív, felső határ), jogosultságok, tipikus elutasítások. Elérhető a menü „Súgó” pontjából és a telephely- és készletoldal „Súgó” gombjáról; a hozzáférés a `inventory.locations.view` vagy `inventory.stock.view` valamelyikéhez kötött. Teszt: `HelpPageTest` (vezető 200, pénztáros 403, vendég átirányítás).
  - **Playwright E2E (F2):** `e2e/playwright.config.ts` (chromium és firefox; `E2E_BASE_URL`, `E2E_EMAIL`, `E2E_PASSWORD`, `E2E_PRODUCT_SKU`), `e2e/specs/inventory.spec.ts` (bejelentkezés, telephely létrehozása, bevételezés, kiadás, elutasított kiadás, súgó), `npm run e2e`, `@playwright/test` dev-függőség, `e2e/.results` a `.gitignore`-ban; a projektben korábban nem volt E2E infrastruktúra.
  - **Helyi E2E környezet:** compose projekt `ft-feature-inventory-foundation`, `docker compose up -d app web`; `http://localhost:23430`; demo manager `demo@fountaintrade.test` / `Demo12345!` („Demo Shop” bérlő, `en` nyelv), `COF-500` termék, `MAIN` telephely; Mailpit `http://localhost:23432`.
- Kipróbálva:
  - Fókuszált: `docker compose run --rm test php artisan test modules/Inventory/tests --compact` – **64 teszt / 220 assertion** zöld.
  - `docker compose run --rm ci`: zöld – Pint, `ft:i18n:check` 804 kulcs (en, hu), PHPStan + phpat 0 hiba, PHPUnit **987 teszt / 5255 assertion**, `vite build`, `vp check` (119 fájl formázva, 106 lint), `vue-tsc`, shellcheck + 89 bats.
  - **Playwright E2E: nem zöld.** Chromiummal és Firefoxszal is lefutott; a bejelentkezés, a telephely-létrehozás és a bevételezés a szerveren végbement (a telephely- és mozgássorok létrejöttek az adatbázisban), de a böngésző a POST utáni Inertia-követést ~1–3 s után megszakította (nginx `499`), illetve a `page.reload()` `ERR_ABORTED`-be futott; a host CPU 100%-on futott egy másik worktree (`ft-feature-customers-foundation`) stackje miatt, a kéréslatencia 2–10 s. A hiba a környezethez kötött: a szerveroldali folyamat helyes (PHPUnit, curl), a böngésző-oldali válaszfeldolgozás nem fejeződik be a terhelés alatt.
- Nincs kipróbálva:
  - az E2E zöld futása terheletlen gépen/CI runneren (F2 nyitva);
  - kézi böngészős végigjátszás (a T3 preview a tulajdonosnál `available:false`);
  - éles séma és telepítés; a GitHub `CI Gate` a push után.
- Következő: az E2E futtatása terheletlen környezetben (`npm run e2e` a fenti env-változókkal), utána F2 lezárása; majd átvezetés (`stock_transfers`) és leltár (`stock_takes`).
- Megjegyzés: a böngészős POST-megszakítás külön vizsgálandó (a Starter Kit Inertia v3 + tenant-választás fejléc együtt); a kézi felhasználói lépések a PR-leírásban szerepelnek.

### 2026-11-30, Claude, Inventory: QA második kör (esemény-, FK- és kód-verseny tesztek)
- Kiindulás: a #43 PR `ef6294e` headje, az új független QA megállapításai; ugyanebben a worktree-ben.
- Készült:
  - `InventoryEventTest`: `Event::fake()`-kel, tranzakció nélküli `DatabaseTruncation` tesztek bizonyítják, hogy külső tranzakció alatt nincs esemény, a legfelső commit után pontosan egy van, rollbackkor pedig sem esemény, sem mozgás/napló, sem audit nem marad.
  - A telephely törlésének FK-ága közvetlenül tesztelt (csak készletszint-sor, mozgás nélkül): 409 a `RESTRICT` miatt; az üzenet semleges készletadat-szöveg (`has_stock_data`, en/hu).
  - A telephely-kód versenyhelyzetes ütközése (`SQLSTATE 23…`) létrehozáskor és módosításkor 422-es `code` hibává alakul; a validáció mellett az adatbázis-index a második védvonal.
  - A receipt-teszt neve a tényleges állítást követi (`…movement and the level`).
- Kipróbálva:
  - Fókuszált: `docker compose run --rm test php artisan test modules/Inventory/tests --compact` – **61 teszt / 209 assertion** zöld.
  - `docker compose run --rm ci`: zöld – Pint, `ft:i18n:check` 780 kulcs, PHPStan + phpat 0 hiba, PHPUnit **984 teszt / 5244 assertion**, `vite build`, `vp check` (116 fájl), `vue-tsc`, shellcheck + 89 bats.
  - `bash scripts/ci-compat.sh`: zöld – az előző kiadás (`e855228`) **915 teszt / 5010 assertion** az új sémán; nincs új contract-migráció.
- Nincs kipróbálva: F2 böngészős végigjátszás (nyitott); F5 súgó (a Core súgója előtt tartozás, a modul „Nyitott feladatok” alatt); éles séma és telepítés; a GitHub `CI Gate`.
- Következő: a PR `CI Gate`-je és QA; utána átvezetés (`stock_transfers`) és leltár (`stock_takes`).

### 2026-11-30, Claude, Inventory: QA-javítás, saját jogosultságok és tesztek (3.4)
- Kiindulás: a #43 `feature/inventory-foundation` PR `19aaa59` headje, független QA-findings; ugyanebben a worktree-ben. A `C:\work\fountaintrade` checkout továbbra is a `feature/website-localization` ágon áll, érintetlen.
- Készült:
  - **QA-javítások:** atomi, sorzáró `upsert` a készletszinten három próbálkozásos tranzakcióval és egységes zárási sorrenddel (telephely → készletszint); a telephely törlése ugyanebben a sorrendben, az FK-ütközés (SQLSTATE `23…`) 409, nem 500; a telephely-események is `afterCommit`-tel; inaktív telephely nem választható és nem fogad mozgást (`InactiveLocation` → 422); `ProductNotInCatalog` és `StockQuantityOverflow` (a `decimal(12,3)` felső határa felett) 422-es validáció; a mozgásindexek a lekérdezésekhez igazítva (`…level_index`, `…location_index`, `id DESC`); a vesszős mennyiségbevitel (`1,5`) normalizálása; a kivétel szövege nem kerül a HTTP válaszba.
  - **Jogosultságok:** saját `inventory.locations.view/manage` és `inventory.stock.view/manage`, `docs/permissions.md` `## inventory` szakasz, modul HTTP-mátrix teszt; a Gate-ek és a menüpontok átálltak. A Pénztáros szándékosan nem kap Inventory-jogot (a Core jogosultság-alapvonala ma üres jogosultságot vár tőle); a kassza készletnézete a POS szelettel jön.
  - **Tesztek:** `InteractsWithInventoryTenants` segéd; helyszín-kezelés, bérlői izoláció (A→B HTTP), készletmozgás HTTP-n, `StockLedger`/`LocationDirectory` szerződés, esemény/audit `DatabaseTruncation`-nel (rollback és commit), 4 × 4 jogosultsági mátrix.
  - **Dokumentáció:** modul `AGENTS.md` és `CHANGELOG.md` frissítve; a bérlő hard delete/purge FK kockázata dokumentálva (ma nincs purge parancs, a bérlő soft delete; purge esetén előbb a készlet- és mozgássorokat kell törölni).
- Kipróbálva:
  - Fókuszált: `docker compose run --rm test php artisan test modules/Inventory/tests --compact` – **54 teszt** zöld.
  - `docker compose run --rm ci`: zöld – Pint, `ft:i18n:check` 780 kulcs (en, hu), PHPStan + phpat 0 hiba, PHPUnit **977 teszt / 5219 assertion**, `vite build`, `vp check` (116 fájl formázva, 103 lint), `vue-tsc`.
  - MariaDB 12.3: `migrate` → `migrate:rollback --step=3` → `migrate` – mindkét irány rendben.
- Nincs kipróbálva:
  - valódi, két kapcsolaton futó párhuzamossági teszt (a készletszint-upsert meglévő soros ága van tesztelve);
  - böngészős végigjátszás (űrlapok, telephelyváltás, menüpontok), a készletoldal nagy adathalmazon (nincs lapozás);
  - éles séma és telepítés; a GitHub `CI Gate` a push után.
- Következő: a PR `CI Gate`-je és QA; utána átvezetés (`stock_transfers`) és leltár (`stock_takes`).

### 2026-11-30, Claude, Inventory: telephelyek és készletmozgások (3.4)
- Kiindulás: `origin/main` (`e855228`, a #42 merge), ág: `feature/inventory-foundation`, saját worktree. A `C:\work\fountaintrade` checkout a `feature/website-localization` ágon áll (`1661811`, 2 nem egyesített commit, main-től 10 committal elmarad), ezért nem ott dolgoztam; a worktree-t `origin/main`-ről indítottam, a lokalizációs ág érintetlen.
- Készült:
  - **Új Inventory modul** (`modules/Inventory`, `fountaintrade/module-inventory` 2.0.0): `module.json` (requires: core, catalog), provider, `/app/inventory/*` útvonalak, en/hu fordítások, `AGENTS.md`, `CHANGELOG.md`; a gyökér `composer.json` path-csomagja és `autoload-dev` névtere, `composer.lock`.
  - **Táblák** (három expand migráció, `2026_11_30_150000`–`150200`): `inventory_locations` (bérlőn belüli egyedi `code`, cím, `active`), `inventory_stock_levels` (`decimal(12,3)`, egyedi telephely + termék), `inventory_stock_movements` (előjeles mennyiség, ok, megjegyzés, aktor; változhatatlan napló). A telephely `(tenant_id, id)` kulcsára kompozit FK mutat `RESTRICT` törléssel; a `catalog_products`-ra szándékosan nincs adatbázis-FK (modulhatár).
  - **Szerződések**: `LocationDirectory`/`LocationData`, `StockLedger`/`StockLevelData`/`StockMovementData`/`StockMovementInput`, `StockMovementReason` (`receipt`, `issue`, `adjustment`), hibák (`InvalidStockMovement`, `InsufficientStock`, `ProductNotInCatalog`). A készlet nem mehet negatívba; a mennyiség ezredrészben, egész számmal számolódik (`Services\Quantity`).
  - **Események és audit**: `LocationCreated/Updated/Deleted`, `StockChanged` (a legfelső tranzakció commitja után); `RecordInventoryAudit` a Core audit naplójába ír (`inventory.location.*`, `inventory.stock.changed`).
  - **Felület**: `/app/inventory/locations` (CRUD, `inventory/Locations`) és `/app/inventory/stock` (telephelyválasztó, készletszintek, utolsó 20 mozgás, mozgásrögzítő űrlap; `inventory/Stock`); két menüpont a sidebaron.
- Döntés: **ideiglenesen a `catalog.products.view` / `.manage` jogosultság** védi az Inventory végpontokat, mert a saját `inventory.*` jogosultságokhoz a `docs/permissions.md` sora és a modul HTTP-mátrix tesztje kötelező (a Core `PermissionMatrixTest` kikényszeríti), a tesztírás pedig e feladat hatáskörén kívül esett. A saját jogosultságok és a mátrix teszt a következő Inventory szelet; a váltás négy Gate és két menüpont.
- Kipróbálva:
  - `php artisan route:list --path=app/inventory` – 6 útvonal; `wayfinder:generate --with-form` – a frontend importjai; `composer update fountaintrade/module-inventory`.
  - Pint (`modules/Inventory`) – tiszta; PHPStan + phpat (`--memory-limit=1G`) – 0 hiba; `vp check` – 103 fájl, 0 figyelmeztetés; `vue-tsc --noEmit` – tiszta; `ft:i18n:check` – 777 kulcs (en, hu).
  - MariaDB 12.3: `migrate` a három új migrációval, majd `migrate:rollback --step=3` és újra `migrate` – mindkét irány rendben.
  - Tinker-füstteszt (eldobható bérlő): bevételezés 5, kiadás 2 → készlet `3.000`, 2 mozgás, 2 `inventory.stock.changed` audit; `-10` kiadás `InsufficientStock` hibát ad, a készlet nem változik.
- Nincs kipróbálva:
  - **Teszt nem készült és nem futott** (a feladat kizárta): a teljes készlet, a Core `PermissionMatrixTest` Inventoryra vonatkozó elvárásai, a helyi CI (`docker compose run --rm ci`) és a GitHub `CI Gate`;
  - böngészős működés (űrlapok, telephelyváltás, menüpontok), a készletoldal nagy adathalmazon (nincs lapozás);
  - éles séma és telepítés.
- Következő: saját `inventory.*` jogosultságok + `docs/permissions.md` + modul mátrix teszt, majd a készlet szelet tesztjei; utána átvezetés (`stock_transfers`), leltár (`stock_takes`).

### 2026-11-30, Claude, Catalog: termékváltozatok QA-utóellenőrzés (harmadik kör)
- Kiindulás: a #42 `feature/catalog-variants` ága (`0641661`), a független QA új low findingja: a `ProductDeletion` a saját tranzakciója után azonnal dispatchelt, ezért külső tranzakcióba ágyazva a savepoint commit után kimehettek az események, majd az outer rollback után is megmaradtak.
- Készült:
  - A `Services\ProductDeletion` a termék- és változat-eseményeket `DB::afterCommit`-tel regisztrálja, így azok csak a legfelső tranzakció sikeres commitja után mennek ki; külső rollback esetén sem esemény, sem audit nem keletkezik.
  - Új regressziós teszt: `ProductDeletionEventTest` (`DatabaseTruncation`) – sikeres terméktörlésnél a `ProductDeleted` és minden változat `ProductVariantDeleted` eseménye, valamint a változatonkénti audit megjön; külső tranzakció rollbackje esetén nincs esemény/audit, a termék és a változatai megmaradnak.
  - A korábbi sikeres esemény/audit teszt ide került, nem gyengült. A `DatabaseTruncation` osztály elkerüli a `RefreshDatabase` tranzakciót, a séma-baseline-t (permissions, plans) setUp/tearDown állítja helyre, így a többi `RefreshDatabase` teszt izolációja megmarad.
- Kipróbálva:
  - Fókuszált: `docker compose run --rm test php artisan test modules/Catalog/tests --compact` – **84 teszt / 350 assertion** zöld.
  - `docker compose run --rm ci`: zöld – Pint, `ft:i18n:check` 719 kulcs (en, hu), PHPStan + phpat 0 hiba, PHPUnit **915 teszt / 5010 assertion**, `vite build`, `vp check` (114 fájl, 101 lint), `vue-tsc`, shellcheck + 89 bats; a `compat` a worktree miatt a konténerben kimaradt.
  - `scripts/ci-compat.sh` a gazdagépen: zöld – a korábbi kiadás (`11f7468`) füsttesztje és teljes tesztkészlete (875 teszt / 4845 assertion) lefutott az új sémán; nincs új contract-migráció.
- Nincs kipróbálva: böngészős végigjátszás; valódi kék-zöld telepítés; a GitHub `CI Gate` a push után.
- Következő: a PR `CI Gate`-je és a QA jóváhagyása, majd merge; utána Inventory és Import.

### 2026-11-30, Claude, Catalog: termékváltozatok QA-javítás (második kör)
- Kiindulás: a #42 `feature/catalog-variants` ága (`161abd1`), a független QA újraellenőrzésének négy alacsony súlyú megállapítása.
- Készült:
  - A termék törlésének és a változat-audit/esemény invariánsnak a központi belépési pontja: `modules/Catalog/src/Services/ProductDeletion.php`. A termék- és a változatsorok `lockForUpdate`-dal zárolva, a változat-pillanatkép a tranzakción belül készül, a `ProductVariantDeleted` események a `ProductDeleted` előtt, a tranzakció sikeres lezárása után mennek ki. A `ProductController::destroy` ezt hívja.
  - Regressziós teszt: `ProductVariantAuditTest::test_a_failed_product_deletion_rolls_back_without_events_or_audit` – hibára futó törlésnél nincs `ProductDeleted`/`ProductVariantDeleted` esemény, nincs `catalog.product.deleted`/`catalog.product_variant.deleted` audit, a termék és mindkét változata megmarad. A meglévő törlési teszt az eseménysorrendet is ellenőrzi (változatok a termék előtt).
  - A `ProductVariantCatalog` bérlő-kontextus nélküli `MissingTenantContext` viselkedése dokumentálva a modul `AGENTS.md`-jében.
- Kipróbálva:
  - `docker compose run --rm test php artisan test modules/Catalog/tests --compact` – **83 teszt / 343 assertion** zöld.
  - `docker compose run --rm ci`: zöld – Pint, `ft:i18n:check` 719 kulcs (en, hu), PHPStan + phpat 0 hiba, PHPUnit **914 teszt / 5003 assertion**, `vite build`, `vp check` (114 fájl, 101 lint), `vue-tsc`, shellcheck + 89 bats; a `compat` a worktree miatt a konténerben kimaradt.
  - `bash scripts/ci-compat.sh` a gazdagépen (`GIT_DIR`/`GIT_WORK_TREE` a worktree `.git` Windows-útvonala miatt): zöld – a korábbi kiadás (`11f7468`) füsttesztje és teljes tesztkészlete (875 teszt / 4845 assertion) lefutott az új sémán; nincs új contract-migráció.
- Nincs kipróbálva: böngészős végigjátszás; valódi kék-zöld telepítés; a GitHub `CI Gate` a push után.
- Következő: a PR `#42` `CI Gate`-je és a QA jóváhagyása, majd merge; utána Inventory és Import.

### 2026-11-30, Claude, Catalog: termékváltozatok QA-javítás
- Kiindulás: a #42 `feature/catalog-variants` ága, a független QA-review közepes megállapítása: a termék törlésekor a DB cascade törölte a változatokat, de nem készült `ProductVariantDeleted` esemény és `catalog.product_variant.deleted` audit.
- Készült:
  - A `ProductController::destroy` a terméket tranzakcióban törli, a termék- és a változat-eseményeket előbb összegyűjti, majd csak a sikeres commit után küldi ki; rollback esetén nem keletkezik félrevezető audit. A változat-események a törlés előtti pillanatképből készülnek.
  - Regressziós teszt: termék törlése után a `ProductDeleted` és minden változat `ProductVariantDeleted` eseménye megjön, és minden változathoz tartozik `catalog.product_variant.deleted` audit a helyes bérlővel, subjecttel és aktorral.
  - Alacsony súlyú résekre: update-kori változat-SKU ütközés, idegen bérlő változata a saját termék útvonalán, valamint a változat-szerződés bérlő-kontextus nélküli viselkedése (`MissingTenantContext`).
  - Migrációs megjegyzés a modul `AGENTS.md`-ben: a 140000 egyedi kulcs a 140100 kompozit FK előfeltétele; a normál fordított sorrendű rollback (140100 → 140000) támogatott, a 140000 önálló rollbackje nem.
- Kipróbálva:
  - Fókuszált: `docker compose run --rm test php artisan test modules/Catalog/tests --compact` – **82 teszt / 335 assertion** zöld.
  - `docker compose run --rm ci`: zöld – Pint, `ft:i18n:check` 719 kulcs, PHPStan + phpat 0 hiba, PHPUnit **913 teszt / 4995 assertion**, `vite build`, `vp check` (114 fájl, 101 lint), `vue-tsc`, shellcheck + 89 bats.
  - `scripts/ci-compat.sh` a gazdagépen: zöld – a korábbi kiadás (`11f7468`) füsttesztje és teljes tesztkészlete (875 teszt / 4845 assertion) lefutott az új sémán; nincs új contract-migráció.
- Nincs kipróbálva:
  - böngészős végigjátszás; valódi kék-zöld telepítés; a GitHub `CI Gate`.
  - Szándékos tranzakcióhiba a terméktörlés közben (a kód a commit utáni eseményküldéssel zárja ki a félrevezető auditot, de ezt külön hibainjektáló teszt nem fedi).
- Következő: PR `CI Gate` és QA-review; utána Inventory és Import.

### 2026-11-30, Claude, Catalog: termékváltozatok (3.3)
- Kiindulás: `origin/main` (`11f7468`, a #41 merge), ág: `feature/catalog-variants`, T3 worktree. A #39-es lokalizációs PR és a `feature/website-localization` checkout érintetlen.
- Készült:
  - **`catalog_product_variants` tábla**: `tenant_id` FK → `tenants`, `product_id`, bérlőn belül egyedi `sku`, `name`, opcionális `size`/`color`, `active`, időbélyegek; `(tenant_id, product_id)` kompozit FK a `catalog_products` új `(tenant_id, id)` egyedi kulcsára, cascade törléssel. Két expand migráció: `2026_11_30_140000_add_tenant_id_id_unique_to_catalog_products`, `2026_11_30_140100_create_catalog_product_variants_table`.
  - **Modell és szerződés**: `ProductVariant` (`BelongsToTenant`, termék-hozzárendelés ellenőrzése mentéskor), `Product::variants()`, `ProductVariantCatalog` (`find`, `findBySku`, `forProduct`), `ProductVariantData`.
  - **Események és audit**: `ProductVariantCreated` / `Updated` / `Deleted`; a `RecordProductAudit` a `catalog.product_variant.created` / `.updated` / `.deleted` bejegyzéseket írja a Core audit naplójába.
  - **Felület**: `/app/catalog/products/{product}/variants` lista, létrehozás, módosítás, törlés (Inertia `catalog/ProductVariants`); a terméklistán „Változatok (n)” hivatkozás és `variants_count`.
  - **Fordítás és dokumentáció**: `catalog::products.variants.*` en/hu kulcsok, `module.json` leírás, `docs/permissions.md`, modul `AGENTS.md`/`CHANGELOG.md`, gyökér modul-összesítő.
- Döntés: a változat saját, bérlőn belül egyedi SKU-val rendelkezik; a termék- és változat-SKU külön névtérben él (a termék `findBySku` nem keres változatot). A változat neve + opcionális mérete/színe, a termék típusát és alapadatait nem duplikálja. A termék törlése a változatait is törli (cascade). Nincs új jogosultság (a `catalog.products.view` / `.manage` érvényes) és nincs feature flag, a meglévő döntés szerint.
- Kipróbálva:
  - Fókuszált: `docker compose run --rm test php artisan test modules/Catalog/tests --compact` – **79 teszt / 322 assertion** zöld.
  - `docker compose run --rm --no-deps app vendor/bin/pint` – tiszta; `phpstan analyse --memory-limit=1G` – 0 hiba; `ft:i18n:check` – 719 kulcs (en, hu).
  - MariaDB: `migrate:fresh` → `migrate:rollback --step=2` → `migrate` hibátlan.
  - Frontend: `npm run build` sikeres; `vp check` (114 fájl formázva, 101 lint) és `vue-tsc --noEmit` tiszta.
  - `docker compose run --rm ci`: zöld – Pint, `ft:i18n:check` 719 kulcs (en, hu), PHPStan + phpat 0 hiba, PHPUnit **910 teszt / 4982 assertion**, `vite build`, `vp check` (114 fájl formázva, 101 lint), `vue-tsc`, shellcheck + 89 bats; a `compat` a worktree miatt a konténerben kimaradt.
  - `scripts/ci-compat.sh` a gazdagépen: zöld – a korábbi kiadás (`7931e54`) füsttesztje és teljes tesztkészlete (819 teszt / 4626 assertion) lefutott az új sémán; nincs új contract-migráció.
- Nincs kipróbálva:
  - böngészős végigjátszás (terméklista → változatok, űrlapok, toast, üres állapot);
  - nagy adathalmaz (a termék- és változatlista még nem lapozott/kereshető);
  - valódi kék-zöld telepítés; a GitHub `CI Gate`.
- Következő: a PR `CI Gate`-je és QA-review; utána Inventory és Import.

### 2026-11-30, Codex, Catalog: termékkategóriák (3.2)
- Készült a `module/catalog/categories` ágon, a PR #40 `edf9f6f` alapjára: tenant-scoped `catalog_categories`, termékhez rendelés és a `ProductData` opcionális `categoryId` mezője; kategóriaoldal és CRUD, auditbejegyzések, angol/magyar szövegek. A termék és kategória kapcsolatát az alkalmazás és egy összetett `(tenant_id, category_id)` idegen kulcs is bérlőn belül tartja. Egy termék egy lapos kategóriához rendelhető; törléskor a termék kategória nélkül marad.
- Kipróbálva: a PR `CI Gate` futása (GitHub Actions a B16 Docker runneren, run `46392744841`): mind a 7 check zöld (`lint`, `static`, `tests`, `frontend`, `deploy`, `compat`, `CI Gate`); PHPUnit **875 teszt / 4845 assertion**. A lokális `git diff --check` és `jq -e . modules/Catalog/module.json` is sikeres. A `tests` job korábbi hibáját a MariaDB 12.3 `foreign_key_checks` követelménye okozta; a migráció az új nullable oszlop miatt biztonságosan, csak a constraint-felvétel idejére kapcsolja ki az ellenőrzést, `finally`-ban visszaállítva. A `lint` fölösleges importot, a `frontend` formázási eltérést talált; mindkettő javítva, az új CI zöld.
- Nincs kipróbálva: böngészős végigjátszás.
- Következő: a termékváltozatok szelete, utána Inventory és Import.

### 2026-11-30, Claude, Catalog: termékváz (3.1)
- Kiindulás: `origin/main` (`7931e54`, a 2. szakasz zárása), ág: `module/catalog/product-foundation`, saját worktree. A #39-es lokalizációs PR érintetlen.
- Készült:
  - **Új Catalog modul** (`modules/Catalog`, `fountaintrade/module-catalog` 2.0.0, `core ^2.0`): `module.json`, path-csomag, `CatalogServiceProvider`, `AGENTS.md`, `CHANGELOG.md`; a gyökér `composer.json` require-je és `autoload-dev` névtere; a gyökér `AGENTS.md` modul-összesítője.
  - **Termékváz**: `catalog_products` tábla (`tenant_id` FK cascade, bérlőn belüli egyedi `sku`, `name`, `type`, `description`, `active`, `(tenant_id, name)` index), `Models\Product` a `BelongsToTenant` traittal. A terméktípus `raw_material` / `semi_finished` / `finished_good`.
  - **Szerződés és események**: `Contracts\ProductCatalog` (`find`, `findBySku`), `ProductData`, `ProductType`; `ProductCreated`, `ProductUpdated`, `ProductDeleted` (`tenantId`, `productId`, `sku`, `name`, `type`, `actorId`, `occurredAt`, `toAuditContext()`).
  - **Termékkezelés**: `/app/catalog/products` lista és űrlap (Inertia `catalog/Products`), létrehozás, módosítás, törlés; JSON-válasz `Accept: application/json` esetén. A bérlőt soha nem a kliens adja: a `tenant_id` nincs a `$fillable`-ben, a validáció a bérlői egyediséget ellenőrzi, az útvonal-modellkötés a `TenantScope` miatt más bérlőre 404.
  - **Jogosultság és audit**: `catalog.products.view` és `catalog.products.manage` (Tulajdonos és Vezető; a Pénztáros és a Könyvelő termékhozzáférése a POS, illetve a riportok szeletével jön), `docs/permissions.md` `## catalog` szakasz, HTTP-s mátrix-teszt. A létrehozás/módosítás/törlés `catalog.product.created` / `.updated` / `.deleted` bejegyzést ír a Core audit naplójába (a `Contracts\Audit\AuditLog` szerződésen át, `RecordProductAudit`).
  - **Fordítás**: `lang/{en,hu}/products.php`, a terméktípusok és a felület szövegei; a menüpont `catalog::products.nav`.
- Döntés: a szelet **nincs feature flag mögött**, mert a Tulajdonos/Vezető számára teljes (a felület és a JSON is működik), így nem félkész funkció; a `catalog.products` flag bevezetése a Core globális flaglistáját ellenőrző tesztjének frissítését igényelné, ami az Architekt hatásköre. Ha a tulajdonos mégis fokozatos bevezetést kér, a flag és a Pénztáros/Könyvelő olvasási joga külön, az Architekt/Core ágán jön.
- Kipróbálva:
  - `docker compose run --rm ci`: minden lépés zöld – Pint, `ft:i18n:check` 676 kulcs (en, hu), PHPStan + phpat 0 hiba, PHPUnit **860 teszt / 4786 assertion**, `vite build`, `vp check` (112 fájl formázva, 99 lint), `vue-tsc`, shellcheck + 89 bats. A `compat` a worktree miatt a konténerben kimaradt.
  - `scripts/ci-compat.sh` a gazdagépen: zöld – a korábbi kiadás (`563aec4`) füsttesztje és teljes tesztkészlete (819 teszt / 4626 assertion) lefutott az új sémán; nincs új contract-migráció.
  - Fókuszált: `docker compose run --rm test php artisan test modules/Catalog/tests` zöld, valamint a Core érintett mátrix-, szerep- és flag-tesztjei (97 teszt / 643 assertion) zöldek.
  - MariaDB-n `migrate:fresh` → `migrate:rollback --step=1` → `migrate` hibátlan (a `catalog_products` migráció `down()`-ja is).
- Nincs kipróbálva:
  - böngészős végigjátszás (lista, űrlap, szerkesztés, törlés, toast, üres állapot);
  - nagy adathalmaz (a lista még nem lapozott/kereshető);
  - valódi kék-zöld telepítés az új modullal és migrációval; a GitHub `CI Gate`;
  - termékváltozatok, árazás, vonalkód/címke, import (még nincs).
- Következő: a PR `CI Gate`-je és QA-review; utána a Catalog következő szelete (változatok/kategóriák), majd Inventory és Import.

### 2026-11-29, Claude, Website: Vendolum név és arculat
- Döntés (Zsolt, 2026-11-29): a nyilvános márka **Vendolum** (`vendolum.com`, „Clarity in commerce.”); a belső név marad FountainTrade. Az arculati kézikönyv: `docs/assets/vendolum-brand-book.pdf`, hangulati minta: `docs/assets/design-reference-vendolum.webp`. Az `AGENTS.md` „Névhasználat” és a `docs/website-brief.md` (név, „Vizuális irány”, megkötések) ehhez igazítva; a régi zöld minta (`docs/assets/design-reference.webp`) törölve.
- Készült:
  - Név: `welcome.*` szövegek, `welcome.product` = Vendolum, új `welcome.footer.tagline`; a lábléc mutatja a `vendolum.com` domaint; `APP_NAME=Vendolum` a `.env.example`-ben és a `compose.prod.yaml`-ban. A kód, a névterek és a fájlnevek nem változtak.
  - Arculat: `brand-*` tokenek a hivatalos palettára (Cobalt, Navy, Steel, Cloud, Soft White, Mint) – a származtatott árnyalatok a briefben jelölve, Zsolt jóváhagyta; Inter (`@fontsource/inter` 5.3.0, pontos verzió, új npm-függőség, Zsolt jóváhagyta) a marketing oldalon `font-brand` tokennel; súlyok a kézikönyv szerint (címsor 700, kártyacím 600, gomb/menü 500).
  - Logó: Zsolt átadta a PNG-ket (`docs/assets/vendolum-logo.png`, `docs/assets/vendolum-emblem.png`). A `MarketingLogo` az emblémából kirajzolt SVG: a körvonal az átlátszósági maszkból (1944 pont → 37 pont, egyszerűsítve), a két szár határa a színugrásból illesztett egyenes, a két színátmenet öt mintavett színből; 28 px magas, mellette „Vendolum” Inter Bold (a kézikönyv szerint). Nagyítva összevetve az eredetivel: egyezik.
  - Elrendezés a minta szerint: fehér fejléc, világos hero kobalt kiemeléssel, kártyás termék-előnézet (KPI-k menta jelvénnyel, heti oszlopdiagram kiemelt nappal, legutóbbi eladások), fehér kártyák Cloud kerettel, sötét (Navy) kiemelt árkártya és záró sáv, fehér lábléc.
  - Kulcsok: `welcome.preview.sales`/`purchases` törölve (a grafikon egysoros lett). `EntryPointsTest`: a `welcome.product` mindkét nyelven „Vendolum”.
  - Éves díj (Zsolt kérése): az árak felett kapcsoló (`role="switch"`, „Havi – Éves”, „1 hónap ingyen” jelvény); éves módban az ár a havi díj 11-szerese (`/ év`), alatta „Megtakarítás: … évente” (egy havi díj), a kiegészítő is évesre vált; a cím „Egyszerű előfizetés”, a lábjegyzet említi a 12-ért-11 feltételt. Alapállapot: havi. Új kulcsok: `welcome.pricing.billing.*`, `per_year`, `yearly_saving`.
  - `docs/marketing-preview.html` újragenerálva (havi állapot; a kapcsoló a statikus fájlban nem működik, mert nincs benne JavaScript); csak a latin és latin-ext Inter `woff2` van beágyazva (509 KB).
- Kipróbálva:
  - `docker compose run --rm ci` (a logóval és az éves díjjal együtt): zöld – `ft:i18n:check` 572 kulcs, PHPUnit 770 teszt / 4312 assertion, `vp check` (103 fájl formázva, 90 lint), Pint, PHPStan + phpat.
  - Böngésző (T3 preview, kész build): 1440 px világos (minden szakasz) és sötét (hero); vízszintes görgetés nincs 360, 768, 1024 és 1440 px-en; a renderelt oldalban 0 „FountainTrade” és 0 „FountainDesk”; a `h1` betűje Inter.
- Nincs kipróbálva: billentyűzetes végigjárás (a kapcsolón Space-szel igen); kontrasztmérés eszközzel; a helyi `.env` `APP_NAME`-je (nem módosítottam).
- Megjegyzés: az `AGENTS.md` 34 205 bájt, a Codex 32 KiB-os olvasási határa fölött (már a FountainDesk-szakasz után is fölötte volt); rövidítése külön feladat.
- Következő: a Vendolum-arculat (szín, Inter, logó) kiterjesztése az `/app` felületre és a faviconra (külön feladat); ha lesz vektoros (SVG) logó, a kirajzolt embléma cseréje.

### 2026-11-30, a 2. szakasz zárása (2.1–2.3)
- **Kész a 2. szakasz mindhárom tétele:**
  - 2.1 marketing oldalak: a nyilvános landing (Vendolum, arculati színekkel és logóval), a három jogi dokumentum oldala, nyelvi URL-ek (`/hu`, `/en`), a tartalom fájlban él (`resources/legal/*`, `lang/*`) – nincs CMS, ezt döntésként rögzítettük.
  - 2.2 sütikezelés: hozzájárulás-banner, `core_consent_logs` napló (IP-hash, verzió, kategóriák), `ft:consent:prune`, adatvédelmi oldal a jogi dokumentumban.
  - 2.3 platform admin: `/admin` (bérlők, csomagok, modulok, rendszerállapot), `PLATFORM_ADMINS` lista, `platform` + `platform.2fa` middleware, auditált műveletek.
- **A 2. szakaszban hozott döntések:** a jogi szövegek tervezetek (`reviewed: false`), a magyar szöveg hiteles és az angol egyelőre a magyart mutatja; az admin felület az `app/` rétegben él a `PlatformAdministration` szerződésen át (a későbbi Admin modul ugyanezt használja); a tartalom szerkesztése kiadással megy, admin felület nélkül; a jogi elfogadás verziója a dokumentumok verziójával egyezik (`LegalVersionConsistencyTest`).
- **Kipróbálva:** mind a hét PR (#32–#37) GitHub `CI Gate`-je zöld; helyben `vp check --fix` és Pint (statikus PHP 8.5 + Pint phar) futott.
- **Nincs kipróbálva:** böngészős végigjátszás (landing, sütibanner, admin táblák, nyelvi URL-ek), valódi 2FA-s belépés, éles `PLATFORM_ADMINS`, a jogi szövegek ügyvédi ellenőrzése, angol fordítás, a megőrzési parancs éles ütemezése.
- **A tulajdonos feladata:** `docs/legal-todo.md` (szolgáltató adatai, adatfeldolgozók, ügyvédi ellenőrzés, angol szöveg).
- **Következő:** 3. szakasz (katalógus, készlet, beszerzés).

### 2026-11-30, 2.1: nyelvi URL-ek a nyilvános oldalakon
- Készült: a nyilvános oldalak (`/`, `/terms`, `/privacy`, `/dpa`) elérhetők `/{locale}` előtaggal is (`/hu`, `/en`, `/hu/terms`, …), a támogatott nyelvek a `config/locales.php` szerint; a `SetPublicLocale` middleware a kérés nyelvét állítja (a munkamenetre nem ír). Az útvonalnevek: `localized.home`, `localized.terms`, `localized.privacy`, `localized.dpa`; a gyökér alatti útvonalak változatlanul a felhasználó/bérlő nyelvét használják.
- Döntés: a tartalom továbbra is fájlban él (`resources/legal/*`, `lang/*`), nincs CMS; a „szerkeszthető tartalom” a 2.0 architektúrájában a kiadással megy, admin felület nélkül.
- Kipróbálva: GitHub `CI Gate` a PR-on; új teszt: `LocalizedRoutesTest` (`/hu`, `/en` és a jogi oldalak előtaggal, a magyar oldal `lang="hu"`, nem támogatott nyelv 404, útvonalnevek).
- Nincs kipróbálva: böngészős navigáció a nyelvi URL-ekkel, `hreflang`/canonical (nincs bevezetve).
- Következő: a 2. szakasz zárása, utána a 3. szakasz (katalógus, készlet).

### 2026-11-29, 2.3: platform admin felület
- Készült:
  - **Hozzáférés:** `App\Authorization\ConfiguredPlatformAdministration` a `config/platform.php` `admins` listája alapján (env: `PLATFORM_ADMINS`, vesszővel elválasztva, kisbetűs e-mail, megerősített e-mail kötelező); `AppServiceProvider` köti a `PlatformAdministration` szerződésre. Két middleware: `platform` (403 nem adminnak) és `platform.2fa` (2FA nélkül a `/app/settings/security` oldalra irányít).
  - **Útvonalak** (`routes/admin.php`, `/admin` előtag, `auth`, `verified`, `platform`, `platform.2fa`): dashboard, bérlőlista (keresés, állapotszűrő, lapozás), bérlő részletei, állapotváltás, csomagváltás, modul be-/kikapcsolás és visszaállítás, csomagkatalógus, rendszerállapot.
  - **Naplózás:** az állapotváltás `platform.tenant.status_changed` bejegyzést ír (előző és új állapot); a csomag- és modulváltozás a meglévő `PlanChanged`, illetve `TenantModuleEntitlementChanged` eseményeken át kerül az audit naplóba.
  - **Frontend:** `resources/js/pages/admin/{Dashboard, System}.vue`, `admin/tenants/{Index, Show}.vue`, `admin/plans/Index.vue`; a `platformAdmin` shared prop alapján a sidebar „Platform” menüpontja csak adminnak látszik.
  - `Tenant::entitlement()` reláció és `@property-read` jelölés.
- Döntések: az admin felület egyelőre az `app/` rétegben él (a `PlatformAdministration` szerződés és a middleware már most a későbbi Admin modul határa), mert a 2.3 elfogadási feltétele a működő kezelés, nem a csomagolás; a későbbi kiemelés a szerződéseken át megy. Az adminok listája konfigurációból jön (pilot méret), adatbázis-jelölés később. A modul-kapcsolók a bérlői felülbírálást írják (`core_tenant_modules`), a „visszaállítás” a csomag szerinti alapértékre állít vissza.
- Kipróbálva: GitHub `CI Gate` a PR-on; `vp check --fix` helyben. Új tesztek: `AdminAccessTest` (vendég, sima felhasználó, nem megerősített admin, 2FA nélküli admin, 2FA-s admin, shared prop), `AdminTenantTest` (lista, keresés, szűrés, részletek, állapotváltás + audit, érvénytelen állapot, csomagváltás + audit, modul kikapcsolás és visszaállítás), `AdminPagesTest` (csomagkatalógus, rendszerállapot).
- Nincs kipróbálva: böngészős használat (a táblázatok, űrlapok, lapozás), valódi 2FA-s belépés, éles `PLATFORM_ADMINS` beállítás, a rendszerállapot oldal éles adatokkal.
- Következő: a `docs/legal-todo.md` pontjai (szolgáltató adatai, ügyvédi ellenőrzés, angol szöveg, jogi verzió egységesítése), majd a 2. szakasz zárása.

### 2026-11-29, 2.2 utómunka: a hozzájárulás-napló megőrzése
- Készült: `ft:consent:prune` parancs (`--days`, `--dry-run`) a `PruneAuditLogs` mintájára, napi ütemezéssel (`routes/console.php`), a `core_privacy.consent_retention_days` (730 nap) szerint; 0 vagy negatív érték esetén nem töröl.
- Kipróbálva: GitHub `CI Gate` a PR-on; új teszt: `ConsentRetentionTest` (időablak, dry-run, konfigurált érték, kikapcsolt megőrzés).
- Nincs kipróbálva: éles ütemezés; böngészős sütifolyamat (a banner, a localStorage és a szerveroldali süti együtt) – ehhez futtatható Laravel-környezet kellene, ezen a gépen nincs PHP.
- Döntés: az analitikai és marketing kategóriák mögé egyelőre nem kerül betöltő szkript; a hozzájárulás naplózása készen áll, a tényleges eszközök bekötése (ha lesz) ezt a kapcsolót fogja használni.

### 2026-11-29, 2.1: jogi dokumentumok (ÁSZF, adatkezelési tájékoztató, adatfeldolgozói szerződés)
- Készült:
  - `resources/legal/hu/aszf.md`, `adatkezelesi-tajekoztato.md`, `adatfeldolgozoi-szerzodes.md` – magyar szerződéses és adatvédelmi tervezetek (16, 11 és 13 pont), a szolgáltató adatai helyőrzőkkel.
  - `config/legal.php`: verzió, `updated_at`, `reviewed` flag, a dokumentumok fájljai és címei (hu/en), valamint a helyőrzők egy helyen (szolgáltató, szolgáltatás, próbaidő, díjazás, rendelkezésre állás, megőrzés, tárhely, al-adatfeldolgozók, NAIH-adatok).
  - `Contracts\Legal\{LegalDocuments, LegalDocument}`, `Legal\MarkdownLegalDocuments`: Markdown betöltés nyelvi visszaeséssel, helyettesítés, `Str::markdown` (HTML bemenet tiltva), `<h2>` horgonyok és tartalomjegyzék.
  - `/terms`, `/privacy`, `/dpa` oldalak (`LegalDocumentController`, `legal/Document.vue`), a 2.2-ben készült `Privacy.vue` helyett; a láblécben ÁSZF, adatvédelmi és adatfeldolgozói hivatkozás, a cookie-táblázat a tájékoztatóban a beállított süti-nevekkel.
- Döntések: a magyar szöveg a hiteles, az angol oldal egyelőre a magyar szöveget mutatja „tájékoztató fordítás” jelzéssel (fordítás később); a dokumentumok `reviewed: false` állapotban „tervezet” sávot jelenítenek meg, és a helyőrzők (szolgáltató neve, székhelye, adószáma, telefonszáma, e-mail- és fizetési szolgáltató) kitöltése, valamint ügyvédi ellenőrzés szükséges a hatálybalépés előtt.
- Kipróbálva: GitHub `CI Gate` a PR-on; `vp check --fix` helyben (a mise Node-jával). Új tesztek: `MarkdownLegalDocumentsTest` (három dokumentum, nincs feloldatlan helyőrző, süti-nevek, nyelvi visszaesés, ismeretlen kulcs), `LegalDocumentsTest` (a három oldal nyilvános, a megfelelő komponenssel és címmel, útvonalak).
- Nincs kipróbálva: böngészős megjelenés (a Markdown → HTML formázás és a tartalomjegyzék), angol fordítás, ügyvédi ellenőrzés.
- Következő: a szolgáltató adatainak kitöltése a `config/legal.php`-ban, angol fordítás, ügyvédi átnézés, majd a `reviewed` flag átállítása.

### 2026-11-29, 2.2: sütikezelés és adatvédelmi alap
- Készült:
  - `core_consent_logs` tábla (expand migráció `2026_11_29_150000`): bérlő (nullable), felhasználó (nullable), `visitor_id`, `categories` (json), `policy_version`, `source`, `ip_hash`, `user_agent`, `created_at`; indexek a bérlő+idő, a visitor és a házirend-verzió szerint.
  - `Contracts\Privacy\ConsentLog`, `ConsentChoice`, `ConsentCategory` (`necessary`, `analytics`, `marketing`); `Privacy\DatabaseConsentLog`: a szükséges kategória mindig igaz, az ismeretlen kulcsok eldobva, az IP csak HMAC-hash-ként (`app.key`) kerül a táblába.
  - `config/privacy.php` (`core_privacy.*`): házirend-verzió `2026-11`, visitor-süti 1 évig, megőrzés 730 nap.
  - `POST /consent` (`ConsentController`, `ConsentRequest`, `throttle:consent` 20/perc IP-nként): Inertia-átirányítással zár, beállítja a `vendolum_visitor` sütit (HttpOnly, SameSite=Lax), a felhasználót és a bérlőt a kontextusból oldja fel.
  - Frontend: `useConsent` composable (localStorage `vendolum.consent`, verzióváltásnál újra kérdez), `CookieConsent.vue` (elfogadás, csak szükségesek, kategória-kapcsolók), `Privacy.vue` oldal (`/privacy`) a sütik táblázatával és a kapcsolattartóval, láblécben „Sütibeállítások” és adatvédelmi hivatkozás; az `Inertia` shared prop `consent.policyVersion` / `consent.categories`.
- Döntések: a szükséges kategória nem kapcsolható ki (kliens és szerver oldalon sem); az analitika és a marketing egyelőre nem kapcsol be semmit (nincs bennük szkript), a hozzájárulás naplózása viszont már működik; az adatvédelmi oldal szövege alapváltozat, a jogi véglegesítés (ÁSZF, adatkezelési tájékoztató, adatfeldolgozói szerződés) a 7a. szakasz feladata.
- Kipróbálva: GitHub `CI Gate` a PR-on; helyben a CI nem futott (nincs jelszó nélküli sudo). Új tesztek: `ConsentLogTest` (normalizálás, aktor és bérlő, ismeretlen kulcsok), `ConsentTest` (naplózás, visitor-süti újrafelhasználás, IP-hash, validáció, shared prop, nyilvános `/privacy`).
- Nincs kipróbálva: böngészős folyamat (a banner megjelenése, a localStorage és a süti együtt), az analitikai/marketing kategóriák tényleges betöltése.
- Következő: 2.1 jogi oldalak (kész), a `ft:consent:prune` külön PR-ban készült el.

### 2026-11-29, döntés: a nyilvános márka Vendolum (a FountainDesk helyett)
- Jobb névötlet érkezett: a nyilvános márka **Vendolum** (`vendolum.com`, a domain szabad). Ez váltja a korábbi, rövid életű FountainDesk nevet; a `fountaintrade.com` és a `fountaindesk.com` nem kerül használatba.
- A **belső projektnév változatlanul FountainTrade**: tár, Composer-csomagok, `FountainTrade\` névterek, modulok, fájlnevek, belső dokumentáció.
- Frissítve: `AGENTS.md` „Névhasználat”, `docs/website-brief.md`. Kód, migráció és felületi szöveg nem érintett.
- Következő: a Website (marketing) szál a Vendolum névvel dolgozik; az e-mail-címek (`@vendolum.com`) a postafiók elkészültekor jönnek.

### 2026-11-29, Claude, Website: FountainDesk név és a brief vizuális iránya
- Előzmény: a `main`-re került a FountainDesk-döntés (PR #30) és a brief „Vizuális irány” szakasza (PR #29); a `feature/website-landing` ágba beolvasztva, a napló ütközése feloldva (mindkét bejegyzés megmaradt).
- Készült:
  - Nyilvános név: a `welcome.*` szövegekben és a `welcome.product` kulcsban FountainDesk; `.env.example` és `compose.prod.yaml`: `APP_NAME=FountainDesk` (böngészőcím, levelek feladója). A belső nevek (`FountainTrade\` névterek, csomagok, fájlok) változatlanok.
  - Színek a brief mért értékeivel (`resources/css/app.css`, csak `brand-*` tokenek): `#032313` fejléc/lábléc, `#092C1B` hero-panel és sötét kártya, `#A1D61E` lime, `#C4E571`/`#AFDE3D` halvány lime, `#295544`/`#1F5B44` teal, `#D8D9C7` bézs, `#FDA533` narancs, `#E9E9E9` oldalháttér; sötét mód: háttér `#032313`, kártya `#092C1B`, szöveg `#F3F7F0`, másodlagos `#A9BCB0`, bézs helyett `#123322`. Új tokenek: `brand-panel`, `brand-ink`, `brand-ink-muted`, `brand-line`, `brand-accent-soft`, `brand-warning`, `brand-foreground-muted`.
  - Formaszabályok: a lime csak háttér sötétzöld szöveggel (a hero kiemelése lime hátterű „egy helyen.”, a jelvények és a CTA-k); gombok `rounded-xl` (12 px); kártyák `rounded-3xl` (24 px); puha árnyék csak a fehér kártyákon; sötét fejléc és lábléc; szekciók között 96–128 px; a „Függőben” jelvény narancs.
  - `docs/marketing-preview.html` újragenerálva (FountainDesk címmel).
- Kipróbálva:
  - Böngésző (T3 preview, kész build): 1440 px világos (hero, árak), sötét (bizalom, kapcsolat, lábléc); vízszintes görgetés nincs 360, 768 és 1440 px-en. A 1024 px-es átméretezés az eszközben nem futott le (a T3-ablak nem rajzolt), ezt a szélességet ebben a körben nem mértem.
  - `docker compose run --rm ci`: zöld – `ft:i18n:check` 567 kulcs, PHPUnit 770 teszt / 4310 assertion, `vp check` (103 fájl formázva, 90 lint), Pint, PHPStan + phpat.
- Nincs kipróbálva: a helyi `.env` `APP_NAME`-je (nem módosítottam; a helyi böngészőcímben ezért még FountainTrade áll); billentyűzetes végigjárás; kontrasztmérés eszközzel (a kiválasztott párok számolt kontrasztja 5:1 fölött).
- Következő: Zsolt átnézi; a logó és az arculati kézikönyv érkezése után a `MarketingLogo` és a tokenek finomítása.

### 2026-11-29, döntés: a nyilvános márka FountainDesk
- A `fountaintrade.com` domain foglalt, ezért a nyilvános név **FountainDesk** (`fountaindesk.com`) lesz. A **belső projektnév marad FountainTrade**: a tár, a Composer-csomagok, a `FountainTrade\` névterek, a modulok és a belső dokumentáció nem változnak.
- Rögzítve az `AGENTS.md` új „Névhasználat” szakaszában és a `docs/website-brief.md`-ben (a marketing oldal szövegei a FountainDesk nevet használják).
- Kód és migráció nem változott; a felhasználói felület jelenlegi szövegei még nem tartalmaznak terméknevet, ezért átírás nem kellett.
- Következő: a Website (marketing) szál a FountainDesk névvel dolgozik tovább; az e-mail-címek (`@fountaindesk.com`) később, a postafiók elkészültekor.

### 2026-11-29, Claude, Website: a landing page újratervezése a tulajdonos mintája alapján
- Kérés: Zsolt egy admin-dashboard mintát csatolt (mélyzöld oldalsáv, lime kiemelés, világosszürke háttér, nagy lekerekítésű fehér kártyák, pill-gombok); a vizuális nyelvet vettem át a landing oldalra, a minta márkáját és tartalmát nem.
- Készült:
  - `resources/css/app.css`: új, csak bővítő `brand-*` tokenek (`brand`, `brand-foreground`, `brand-muted`, `brand-accent`, `brand-accent-foreground`, `brand-surface`, `brand-card`, `brand-tint`) világos és sötét módra; a meglévő tokenek nem változtak, más oldal megjelenése nem változik.
  - Lebegő, lekerekített fejléc; mélyzöld hero lime kiemeléssel (`welcome.hero.title_lead` + `title_highlight`); `ProductPreview` (példa vezérlőpult: mai forgalom, átlagos kosárérték, heti eladás–beszerzés grafikon, legutóbbi eladások) a nyugta-illusztráció helyett; fehér kártyás funkciók; árak kiemelt mélyzöld Üzlet-kártyával; bizalom egy nagy kártyában; lime árnyalatú kapcsolat-blokk; mélyzöld lábléc. Közös `SectionHeading` és `MarketingLogo`; pill-gombok a `marketing.ts`-ben.
  - Kulcsok: 17 új (`welcome.preview.*`, `welcome.hero.title_*`, `welcome.nav.trust`), 9 törölve (`welcome.receipt.*`, `welcome.hero.title`). Az `EntryPointsTest` a két részből álló hero-címet ellenőrzi.
  - `docs/marketing-preview.html` újragenerálva.
- Hiba közben: a `formatDate(..., { weekday })` a `formatDate` alapértelmezett `dateStyle`-ja miatt `RangeError`-t dobott, és az előnézet nem renderelt; `dateStyle: undefined`-del javítva (böngészőben derült ki).
- Kipróbálva:
  - `docker compose run --rm ci`: zöld – `ft:i18n:check` 567 kulcs, PHPUnit 770 teszt / 4310 assertion, `vp check` (103 fájl formázva, 90 lint), Pint, PHPStan + phpat. Az utolsó két apró osztályváltozás (fejléc-navigáció, árbetű) után a `ci frontend` és a `ci lint` külön is zöld.
  - Böngésző (T3 preview, kész build): 1440 px világos (minden szakasz), sötét (hero); 768 px sötét (árak); 360 px sötét (hero, előnézet). Vízszintes görgetés nincs 360, 768, 1024 és 1440 px-en. 768 px-en eredetileg 68 px-lel kilógott a fejléc: a horgonynavigáció most `lg`-től látszik; a „/ hó” törése miatt az ár `lg` alatt kisebb.
- Nincs kipróbálva: sötét módban a bizalom és a kapcsolat szakasz; billentyűzetes végigjárás; kontrasztmérés eszközzel; a statikus előnézet közvetlen megnyitása; a GitHub `CI Gate` (a PR-en).
- Következő: a valódi logó és az arculati kézikönyv (Zsolt később küldi): a `MarketingLogo` cseréje, a `brand-*` tokenek és a betű az arculathoz igazítva.

### 2026-11-29, Claude, Website: marketing landing page a `/` útvonalon
- Készült (`feature/website-landing`, a `docs/website-brief.md` alapján):
  - `resources/js/pages/Welcome.vue` a starter kit bemutatója helyett; a szakaszok a `resources/js/components/marketing/` alatt: `MarketingHeader` (ugrólink a tartalomra, horgonynavigáció, nyelvválasztó, belépés / próba vagy belépve vezérlőpult), `HeroSection` + `ReceiptIllustration` (HTML/CSS nyugta-illusztráció, `role="img"` leírással), `FeatureSection` (6 funkció), `PricingSection` (Start, Üzlet, Prémium, kiegészítők, a csomagkorlátok a `PlanSeeder` értékei), `TrustSection`, `ContactSection` (`mailto:`), `MarketingFooter` (ÁSZF és adatkezelés „hamarosan” felirattal, hivatkozás nélkül).
  - 72 új `welcome.*` kulcs a `lang/hu.json` és `lang/en.json` alatt; a már nem használt `common.register` kulcs törölve.
  - Az árak `formatCurrency`-vel: magyar nyelven HUF, angolul EUR (Feltevés, a PR-ben kérdés). A nyugta mindkét nyelven HUF (a bizonylat devizája).
  - A külső `rsms.me` betűtípus-hivatkozás megszűnt; csak a meglévő `@fontsource` betű, új npm-függőség nincs.
  - `docs/marketing-preview.html`: a renderelt magyar oldal statikus másolata, beágyazott CSS-sel és betűkkel, a rendszer sötét módját követi.
  - `EntryPointsTest`: a `/` vendégként 200, a `Welcome` komponens; a hero kulcsai `hu` és `en` alatt.
- Kipróbálva:
  - `docker compose run --rm ci` (a lépések külön is): Pint, `ft:i18n:check` (559 kulcs, en/hu), PHPStan + phpat 0 hiba, PHPUnit 770 teszt / 4310 assertion, `vite build`, `vp check` (101 fájl formázva, 88 fájl lint), `vue-tsc`, `deploy` (shellcheck, bats) – zöld.
  - Böngésző (T3 preview, kész build, helyi stack): 1440, 768 és 360 px; világos és sötét mód; magyar és angol nyelv. 360 px-en a fejléc 6 px-lel kilógott: javítva (a szöveges logó 400 px alatt csak képernyőolvasónak), utána sehol nincs vízszintes görgetés. 768 px-en az árkártyák három oszlopban.
- Nincs kipróbálva: a `docs/marketing-preview.html` közvetlen megnyitása böngészőben (a renderelt DOM-ból és a build CSS-éből készült); billentyűzetes végigjárás és képernyőolvasó; kontrasztmérés eszközzel (a színek a meglévő tokenekből, a halvány szövegek `foreground/70–80`); a GitHub `CI Gate` (a PR-en).
- Megjegyzés: a `/` egy adatbázis-lekérdezést futtat (a megosztott feature-flag prop, `core_feature_flags`), ez nem a Welcome oldalé; a brief „adatbázis-lekérdezés nélkül” feltétele ezért nincs tesztben.
- Következő: Zsolt átnézi a szöveget és az árak devizáját; jogi szövegek (ÁSZF, adatkezelés), valódi logó; a 2.1 (Website modul, nyelvi URL, SEO-meta).

### 2026-11-29, 1.11: névnapok a dashboardon (csak magyar nyelven)
- Készült:
  - `Contracts\Calendar\NameDays` (`forDate(CarbonImmutable): list<string>`, `supports(string $locale)`), `Calendar\HungarianNameDays` a `modules/Core/resources/name-days/hu.php` naptárral; a `CoreServiceProvider` singletonként köti.
  - `App\Http\Controllers\DashboardController`: a `/app` dashboard `nameDays` Inertia propja magyar nyelvnél a mai nevek listája, más nyelven `null`.
  - `Dashboard.vue`: „Mai névnap” kártya (üres napon a „Ma nincs névnap” szöveg), `lang/hu.json` és `lang/en.json` kulcsokkal.
  - `docs/name-days.md`: az adatforrás (froccsos/nevnapok-json, MIT, a MEK-oldal feldolgozása), a licenc, a lefedettség és a frissítés menete.
- Az adat: 365 nap, a `02-29` szándékosan üres (a magyar naptárban nincs hozzá névnap), a `12-08` a forrás üres fő névnapja miatt a forrás teljes névlistájából `Mária`-ra állítva; csak a fő névnapok, a forrás „other” listája nélkül. A nevek helyesírásának ellenőrzése a tulajdonos feladata (a forrásból változatlanul átvéve).
- Kipróbálva: GitHub `CI Gate` a PR-on; helyben a CI nem futott (sudo-jogosultság hiánya a gépen). Új tesztek: `HungarianNameDaysTest` (ismert napok, szökőnap, teljes éves lefedettség, nyelvi támogatás) és a `DashboardTest` két új esete (magyar prop, angol `null`).
- Nincs kipróbálva: böngészős megjelenés (a kártya csak a `vite build` + `vue-tsc` ellenőrzésen ment át); a névnapnevek tartalmi ellenőrzése.
- Következő: a tulajdonos átnézi a névnap-listát; Website modul (2.0 marketing oldal).

### 2026-11-29, 1.10: belépési pontok – nyilvános website és `/app` ügyfélfelület
- Készült: a dashboard és a fiók oldalai az `/app` alá kerültek, a nyilvános website a `/` maradt.
  - `routes/web.php`: `GET /app` a dashboard (`dashboard` útvonalnév, `auth`, `verified`, `tenant`), `/dashboard` → `/app` átirányítás.
  - `routes/settings.php`: `GET|PATCH|DELETE /app/settings/profile`, `GET /app/settings/security`, `PUT /app/settings/password`, `GET /app/settings/appearance`; a régi `/settings` → `/app/settings/profile`. Az útvonalnevek változatlanok (`profile.edit`, `profile.update`, `profile.destroy`, `security.edit`, `user-password.update`, `appearance.edit`), ezért a Wayfinder generált segédei és a tesztek név alapján továbbra is működnek.
  - `config/fortify.php`: a belépés utáni cél `/app`; `resources/js/components/PasskeyVerify.vue` tartalék átirányítása `/app`.
  - A fiók oldalai szándékosan a `tenant` middleware nélkül futnak: bérlőválasztás nélkül is elérhetők (a jelszó- és 2FA-kezelés nem bérlői művelet).
- Kipróbálva: GitHub `CI Gate` (a PR-on) – lásd a PR-t; helyben a CI nem futott (sudo-jogosultság hiánya a fejlesztőgépen).
- Új teszt: `tests/Feature/EntryPointsTest.php` (nyilvános `/`, vendég átirányítás `/app` és `/app/settings/*` alól, `/dashboard` és `/settings` átirányítás, az útvonalak `/app` előtagja).
- Nincs kipróbálva: böngészős végigjátszás (a Wayfinder generált útvonalai a build során készülnek el); a `passkey` folyamat a `/app` alatti beállításokkal.
- Következő: 1.11 névnapok widget, majd a Website modul (2.0 marketing oldal).

### 2026-11-29, Claude (T3 Code, GLM), 1.5: regisztráció országgal és a 6. pont mezőivel, NAV-adószám előtöltés
- Készült (`feature/1.5-registration` ág, részletek: `modules/Core/AGENTS.md`, Core `CHANGELOG.md`):
  - Migrációk: `core_tenant_profiles` (a terv 6. pontjának vállalkozási és számlázási mezői, `tenant_id` egyedi FK) és a `users` regisztrációs oszlopai (`phone`, `timezone`, ÁSZF/adatvédelem elfogadás időbélyeggel és verzióval, hírlevél-hozzájárulás; `INSTANT`).
  - `TenantRegistration` szerződés + `TenantRegistrationService`: ország-függő normalizálás és validáció (magyar adószám `12345678-1-23`, magyar bankszámla, statisztikai számjel; más országnál a `core_countries` `tax_id_format`/`address_format` mintái; `group_tax_number` és `statistical_code` más országnél elutasítva, `KATA` tiltva), majd egy tranzakcióban `User` + `Tenant` (ország szerinti deviza és bérlőnyelv) + `TenantProfile` + aktív tagság + `Owner` szerep; `TenantCreated` esemény; `activateSession` az egyetlen bérlőt automatikusan kiválasztja (1.4 `TenantSelector`).
  - `TaxpayerLookup` szerződés + `NavTaxpayerLookup`: NAV Online Számla `queryTaxpayer`, technikai felhasználó a `config/services.php` `nav` kulcsból (`.env.example`, `compose.prod.yaml` kiegészítve); `found`/`not_found`/`not_configured`/`unavailable` státuszok lefordított üzenettel, a titok nem kerül naplóba vagy válaszba.
  - `POST /register/taxpayer-lookup` vendég-útvonal (`guest`, `throttle:taxpayer-lookup` 10/perc IP-nként), `TaxpayerLookupController` + `TaxpayerLookupRequest`.
  - Jogi verziók: `core_tenancy.legal.terms_version` / `privacy_version` (`modules/Core/config/tenancy.php`, alap `2026-11`).
  - Fortify: `CreateNewUser` a `TenantRegistration` szerződést hívja; `RegisterResponse` a munkamenet-aktiválást végzi; `Register.vue`: ország-lépés (HU alapértelmezett, magyar-specifikus mezők elrejtése), NAV-előtöltés a végpontról, jogi elfogadás mezők.
  - Fordítások: `core::registration` (en, hu) és `lang/{en,hu}/validation.php` új kulcsai.
  - Tesztek: `TenantRegistrationTest` (16: magyar és `DE` regisztráció, `Tenant` + `User` + `Owner` + jogi elfogadás + automatikus bérlőválasztás, érvénytelen adatok elutasítása rekord nélkül, 2FA csak e-mail megerősítés után, profil bérlő-elkülönítés), `NavTaxpayerLookupTest` (6: kontraktus-feloldás, nem konfigurált technikai felhasználó kérés nélkül, sikeres előtöltés, nem létező adószám, hálózati hiba titok nélkül, formátum- és rate limit); a `RegistrationTest`, `RateLimitTest`, `CsrfProtectionTest`, `OwnerTwoFactorTest` bővítve.
- Döntések, feltevések:
  - A cégadatok `core_tenant_profiles` táblába kerültek (`tenants` bővítése helyett): a `tenants` marad a bérlőtörzs, a 6. pont mezői egy 1:1 profilban; expand migráció.
  - A jogi elfogadás a `users`-en van (`terms_accepted_at` + `terms_version` stb.), nem külön naplótáblában; a verziók konfigurációból jönnek. `core_consent_logs` tábla (terv 6. pont, „opcionális”) nem készült.
  - A NAV-lekérdezés végpontja vendégeknek elérhető (a regisztrációs űrlapról hívják), IP-nként 10/perc rate limittel; a 429 a szabványos rate-limit válasz.
  - A NAV `queryTaxpayer` XML kérése/válasza a v3 API névterei alapján kézzel állított XML-lel; a valós NAV-végponttal nem próbáltuk ki, csak `Http::fake()`-kel.
- Kipróbálva:
  - `docker compose run --rm test` (új + módosított tesztek szűkítve): `TenantRegistrationTest` + `NavTaxpayerLookupTest` 22 teszt, 199 assertion; `RegistrationTest` + `RateLimitTest` + `CsrfProtectionTest` + `OwnerTwoFactorTest` 24 teszt, 389 assertion – zöld.
  - Teljes helyi CI (`docker compose run --rm -T ci`): Pint, `ft:i18n:check`, PHPStan + phpat (a `RegisterResponse` redundáns `instanceof` és a `NavTaxpayerLookup` DOM-típus-jegyzet hibák javítása után 0 hiba), 700 PHP-teszt (3396 assertion), `vite build` + `vp check` + `vue-tsc`, shellcheck + 89 bats-eset – zöld. A `compat` a CI konténerből worktree miatt kimaradt.
  - `bash scripts/ci-compat.sh` a gazdagépről (Git for Windows bash, a WSL-git a Windows worktree `.git` fájlját nem értette): az előző kiadás (`4aab88d`) füsttesztje és 655 tesztje (2898 assertion) zöld az új sémán; nincs új contract-migráció.
  - MariaDB: `migrate:rollback --step=2` → `migrate` a két új migráción hibátlan; a friss sémáról a tesztkészlet `RefreshDatabase`-je igazolja.
- Nincs kipróbálva:
  - valódi NAV `queryTaxpayer` hívás (a NAV technikai felhasználó nincs konfigurálva; csak `Http::fake()`);
  - a regisztrációs űrlap böngészős végponttól végpontig próba (Playwright nincs a CI-ben; a `Register.vue` átalakítása csak build- és típus-ellenőrzésen ment át);
  - GitHub Actions `CI Gate` (a PR után);
  - valódi kék-zöld telepítés az új migrációkkal.
- Szerződésváltozás (DoD P15 kivétel): új `Contracts\Tenancy\` szerződések (`TenantRegistration`, `TaxpayerLookup`, `TaxpayerData`, `TaxpayerLookupResult`, `TaxpayerLookupStatus`) és enumok (`CompanyType`, `PaymentMethod`, `VatStatus`); új közös esemény `Events\TenantCreated`; új rate limiter `taxpayer-lookup`. A `Contracts` interfészek, a `ModuleBoundaries.php` és a `phpstan.neon` változatlan.
- Következő: PR `CI Gate`, QA-review; a regisztrációs űrlap böngészős E2E; 1.8 Entitlements / 1.9 audit.

### 2026-11-29, 1.8: Entitlements (csomagok, kiegészítők, korlátok, modul-engedélyezés)
- Készült (részletek: `modules/Core/AGENTS.md`, `modules/Core/CHANGELOG.md`):
  - Migráció (`2026_11_29_120000_create_core_entitlement_tables`, expand-only): `core_plans`, `core_addons`, `core_tenant_entitlements` (bérlői csomag, kiegészítők, `limit_overrides`, `feature_overrides`), `core_tenant_modules` (bérlői modul be-/kikapcsolás).
  - Modellek: `Plan`, `Addon`, `TenantEntitlement` (`BelongsToTenant`), `TenantModule` (`BelongsToTenant`).
  - Idempotens `PlanSeeder` és `ft:plans:seed` parancs (a `deploy.expand_commands` része `firstOrCreate` alapon, hogy a későbbi admin módosításokat ne írja felül): a 4 csomag (`start`, `business`, `premium`, rejtett `friend`) és a 2 kiegészítő (`marketplace`, `ai`) a terv 5. pontja szerinti fix nettó `Money` minor unit árakkal (`HUF`, `EUR`, `GBP`, `USD`), alapértelmezett korlátokkal (`locations`, `registers`, `users`, `products`, `storage_mb`), kiegészítő-korlátokkal (`marketplace_channels`, `marketplace_monthly_orders`, `+3072 MB` tárhely, `ai_monthly_budget_cents`), valamint alapértelmezett modulokkal és funkciókkal.
  - Szerződések (`Contracts\Entitlements\*`, DoD P15 kivétel): `Entitlements`, `PlanRepository`, `PlanData`, `AddonData`, `PlanSlug`, `AddonSlug`, `LimitExceeded` (HTTP 403 + JSON válasz), `PlanNotFound`, `AddonNotFound`; `MissingTenantContext::forEntitlements()`.
  - Szolgáltatás, cache és middleware: `EloquentPlanRepository`, `EntitlementService` (`hasModule`, `canUseFeature`, `limit`, `withinLimit`, `assertWithinLimit`, `enableModuleForTenant`, `disableModuleForTenant`, `resetModuleForTenant`, `assignPlanForTenant`, `setAddonsForTenant`, `setLimitOverrideForTenant`, `clearLimitOverrideForTenant`, `setFeatureOverrideForTenant`, `clearFeatureOverrideForTenant`), `EntitlementCache` (kék-zöld-kompatibilis primitív tömbök `catalog:v1` és `tenant:{id}:v1` kulcsokon, meleg cache-nél 0 adatbázis-lekérdezés, modell- és szolgáltatás-szintű érvénytelenítés), `entitlement:` (`EnsureEntitled`) route-middleware (tiltottnál 403, kontextus nélkül 404, a `feature:` flagektől elkülönítve), `core::entitlements` (`en`, `hu`) fordítások.
  - Események: `Events\PlanChanged`, `Events\TenantModuleEntitlementChanged`, `Events\TenantEntitlementOverridden` (`toAuditContext()`).
- Kipróbálva:
  - `docker compose run --rm ci`: minden futtatott lépés zöld (Pint 359 fájl; `ft:i18n:check` 374 kulcs `[en, hu]`; PHPStan + phpat 0 hiba; PHPUnit 676 teszt, 3082 assertion; `vite build`, `vp check` 87/75 fájl, `vue-tsc`; `shellcheck`, 89 bats-eset; a `compat` worktree miatt kimaradt).
  - `scripts/ci-compat.sh` (Git Bash-sel a gazdagépről): az előző kiadás (`d522c0a`) füsttesztje (5/5) és 655 tesztje (2898 assertion) zöld az új sémán.
  - MariaDB migrációs próba (`migrate:fresh` → `migrate:rollback --step=1` → `migrate` → `ft:plans:seed`): hibátlan.
  - Új tesztek (19 teszt, 181 assertion): `PlanAndAddonTest`, `TenantEntitlementIsolationTest` (HTTP, `BelongsToTenant`, `queue:work`), `EntitlementLimitsTest` (`limit - 1`, `limit`, `limit + 1`, admin felülbírálás, `null` korlátlan, csomag nélkül 0), `EntitlementMiddlewareTest` (403/200/404, `feature:` + `entitlement:` együtt, JSON 403), `EntitlementCacheTest` (meleg cache 0 lekérdezés, két szín közötti érvénytelenítés).
- Nincs kipróbálva:
  - a GitHub Actions `CI Gate` a PR-en;
  - valódi két külön Docker-konténer közötti Redis-cache együttes futtatása (tesztben `array` cache két `EntitlementService` példánnyal szimulálva);
  - a `CustomRoleService` / `TenantRoleController` `core.custom-roles` ellenőrzéséhez kötése (a regisztrációkori alapcsomag-kiosztás, 1.5 után következik).
- Következő: PR `CI Gate`, 1.4/1.5/1.9/2.3 kapcsolódó feladatok.

### 2026-11-29, Claude, 1.4: bérlőválasztás belépés után, több bérlős felhasználó
- Készült (részletek: `ft-tenancy` skill „Bérlőválasztás”, `modules/Core/AGENTS.md`):
  - `TenantSelector` + `ResolveSelectedTenant` (`web` csoport, a prioritási listában a `StartSession` után, így a `feature:`, az `auth` és a route-modellkötés előtt): a munkamenet `core.tenant` kulcsa (bérlő + választásonként új kulcs); minden kérésnél újraellenőrzött aktív tagság és bérlő-állapot (`active`/`trial`, nem törölt); érvénytelennél törlés, egyetlen választható bérlőnél automatikus választás. Belépéskor (`Login`) a választás törlődik.
  - `tenant` route-middleware (`EnsureTenantIsSelected`) a `dashboard` és minden `/app/*` Core-útvonal (meghívók, tagok, szerepkörök, bérlőbeállítás) előtt: választás nélkül a választóoldal (JSON: 409), a régi lap kulcsával írás vagy részleges újratöltés 409 (Inertia: `X-Inertia-Location` teljes újratöltés, saját origin `Referer` vagy dashboard, hibaüzenettel).
  - `GET /app/tenants` (`core/SelectTenant.vue`: lista, „Jelenlegi” és „Legutóbb használt” jelölés, 0 bérlőnél üres állapot a meghívólink említésével), `POST /app/tenants/{tenant}/switch` (`throttle:tenant-switch` 10/perc; nem tag, felfüggesztett tagság vagy bérlő, törölt vagy nem létező bérlő: egyforma 404; siker: `session()->regenerate()`, új CSRF-token, új kulcs, `last_selected_at`, `TenantSwitched`, toast az új bérlő nyelvén, `intended` vagy dashboard).
  - Frontend: `TenantSwitcher.vue` a sidebar fejlécében, `lib/tenantSelection.ts` (`http.onRequest`: `X-Tenant-Selection` fejléc a `tenancy.selection` propból), `tenancy` shared prop (Core: `Inertia::share`).
  - `RequireOwnerTwoFactor`: csak a kiválasztott bérlő tulajdonosi szerepe számít; a választóoldal és a váltás 2FA nélkül is elérhető. A `TenantPermissionResolver::tenantsWhereUserHas()` megszűnt.
  - `Events\TenantSwitched` (`toAuditContext()`), migráció `2026_11_29_120000_add_last_selected_at_to_core_tenant_user_table` (expand, `INSTANT`), `core::tenancy` fordítások (en, hu, tegező, „munkaterület”).
  - Skillek: `ft-tenancy`, `ft-permissions` (2FA), `ft-security` (limiter-tábla). A teszt-segéd `actAsTenant()` a munkamenet-választást is beállítja.
- Döntések:
  - Több lap: kliens-fejléc a választás véletlen kulcsával (nem a `tenant_id`-vel); csak írás (nem biztonságos metódus) és részleges Inertia-újratöltés esik ellenőrzés alá, mert a teljes GET a válaszban úgyis az új bérlő propjait és kulcsát adja (a régi lap navigációkor átáll; böngészőben kipróbálva). JSON-ügyfél fejléc nélkül nem ellenőrzött. Az automatikus újraválasztás (megszűnt tagság után) nem generál új munkamenet-azonosítót, mert a kérés közben (a CSRF-ellenőrzés előtt) történik; a régi kulcsú írást ekkor is a 409 állítja meg (teszt).
  - 0 bérlő: tájékoztató üres állapot, nem listázunk függő meghívókat (az csak a `TenantScope` megkerülésével és a token nélküli elfogadással menne).
  - Legutóbb használt bérlő: csak sorrend és jelölés a választóban; több bérlőnél nincs automatikus választás (a feladat „több → választóoldal” szabálya).
  - A bérlőválasztás nincs flag mögött: a belépés utáni használat előfeltétele, flaggel kikapcsolva a több bérlős felhasználó nem jutna be. Ha Zsolt flaget kér, a `tenant` middleware mögé tehető.
  - A `core.invitations`, `core.members`, `core.tenant-settings` flag alapból ki marad. A `core.invitations` felülete kész, és most már a kiválasztott bérlőben fut: **a bekapcsolásáról Zsolt dönt** (a PR-ben kérdés).
  - Felfüggesztett bérlő nem választható (a terv nem mondja meg; Feltevés a PR-ben).
- Kipróbálva:
  - `docker compose run --rm -T ci`: Pint 338 fájl; `ft:i18n:check` 386 kulcs; PHPStan + phpat 0 hiba; 673 PHP-teszt, 3155 assertion; `vite build`. A `vp check` első futása 2 Vue-fájl formázását kifogásolta; `vp check --fix` után a `ci frontend` (vite build, vp check 79 fájl, vue-tsc) és a `ci deploy` (shellcheck, 89 bats-eset) külön zöld. (A `compat` a worktree miatt kimarad, külön futott.)
  - `bash scripts/ci-compat.sh` a gazdagépről: az előző kiadás (`8c3e8c2`) füsttesztje és 539 tesztje (2429 assertion) zöld az új sémán; nincs új contract-migráció.
  - MariaDB (fejlesztői): `migrate` → `migrate:rollback --step=1` → `migrate` hibátlan.
  - Új tesztek: `TenantSelectionTest` (13: 0/1/2 bérlő belépés után, belépés törli a választást, váltás adat/jogosultság/propok/nyelv/spatie csapat/session- és CSRF-csere, idegen-felfüggesztett-törölt-nem létező bérlő egyforma 404, `tenant_id` a kérésben hatástalan, tagság megszűnése, egy maradt bérlő automatikusan, felfüggesztett bérlő, több lap 409, sorfeladat a küldő bérlőjében, vendég), `OwnerTwoFactorTest` (2FA a kiválasztott bérlőre), `RateLimitTest` (`tenant-switch`), `DashboardTest`; a régi, kérésen kívüli kontextusra épülő tesztek a munkamenet-választásra állítva.
  - Ellenpróba: a több lapos ellenőrzés kikapcsolására 2, a tagság-újraellenőrzés kikapcsolására 5 teszt elbukott.
  - Böngésző (T3 preview, kész build, a worktree stackje, két bérlős felhasználó): belépés → választóoldal (két bérlő) → Alpha → dashboard magyarul, sidebarban „Alpha Bolt”; sidebar-váltó → Beta (angol felület); második lapon váltás Betára, az első (Alpha) lapon navigáció után Beta jelenik meg. Itt derült ki, hogy a váltás toastja a régi nyelven jött: javítva, teszttel.
- Nincs kipróbálva:
  - böngészőben a régi lapból indított írás (a flagek kikapcsolva, írási felület nincs); csak HTTP-tesztben (409 + `X-Inertia-Location`);
  - a 0 bérlős üres állapot és a „Legutóbb használt” jelölés böngészőben (HTTP/Inertia-tesztben igen);
  - Playwright (nincs a CI-ben), mobil nézet, összecsukott sidebar;
  - valódi kék-zöld telepítés az új migrációval; Octane (nem használjuk).
- Szerződésváltozás (DoD P15 kivétel): új közös esemény `Events\TenantSwitched`; új route-middleware alias `tenant`; a `web` csoport új middleware-e (`ResolveSelectedTenant`); új Inertia shared prop `tenancy`; `TenantPermissionResolver::tenantsWhereUserHas()` törölve (nem a `Contracts` része). A `Contracts` interfészek, a `ModuleBoundaries.php` és a `phpstan.neon` változatlan.
- Következő: `CI Gate`, QA-review; Zsolt döntése a `core.invitations` bekapcsolásáról; a tag- és beállítás-felület; 1.5 regisztráció.

### 2026-11-29, Claude, Szerepkör-ellenőrzőlisták (.ai/roles/)
- Forrás: `msitarzewski/agency-agents` (MIT licenc) kiválasztott szerepkörei, a FountainTrade 2.0 szabályaira (PHP 8.5, Laravel 13, Vue 3 + Inertia 3, MariaDB 12.3, `declare(strict_types=1)`, kommenttilalom, AI-hivatkozás tilalma, DoD, `ft-*` skillek elsőbbsége) szabva.
- Készült:
  - `.ai/roles/README.md`: forrás- és MIT licenc-megjelölés, szerepkör-mutató, valamint az elsőbbségi sorrend rögzítése (`AGENTS.md` → `docs/definition-of-done.md` → `.ai/skills/ft-*` → `.ai/roles/`).
  - 15 magyar nyelvű szerepkör-fájl a `.ai/roles/` alatt:
    - Fejlesztés & Architektúra: `backend-architect.md`, `database-reliability.md`, `frontend-developer.md`, `i18n-engineer.md`, `identity-access.md`, `payments-billing.md`, `pdf-engine.md`, `ai-engineer.md`.
    - Biztonság & QA: `appsec-ai-auditor.md`, `secrets-credential.md`, `data-privacy-gdpr.md`, `reality-checker-qa.md`, `performance-benchmarker.md`.
    - Design & Website (2. szakasz): `ui-finish-gate.md`, `seo-content.md`.
  - `AGENTS.md`: rövid hivatkozás a `.ai/roles/` mappára a szerkezeti listában és a skillek után (a fájlméret 32 619 bájt maradt, a 32 KiB-os Codex-korlát alatt).
- Kipróbálva:
  - `docker compose run --rm -T boost`: `Boost guidelines and skills updated successfully.` (a `.ai/roles/` és `AGENTS.md` szerkesztése után, verziózott fájl nem módosult).
  - `docker compose run --rm -T ci` (a `.ai/roles/` és `AGENTS.md` szerkesztése után): Pint 328 fájl, `ft:i18n:check` 371 kulcs (en, hu), PHPStan + phpat 0 hiba, PHPUnit 655 teszt (2898 assertion), `vite build`, `vp check` (87/75 fájl), `vue-tsc`, shellcheck + 89 bats-eset mind zöld; a `compat` lépés worktree miatt kimaradt.
- Nincs kipróbálva:
  - `scripts/ci-compat.sh` futtatása a gazdagépről (migráció nem változott);
  - a szerepkör-ellenőrzőlisták éles használata futó modul-PR vagy Codex-munkamenet során (így a 32 KiB-os `AGENTS.md` határ viselkedése futó Codexszel továbbra sem próbált).
- Következő: a PR `CI Gate` ellenőrzésének megvárása és a szerepkör-listák használata a következő fejlesztési/QA körökben.

### 2026-11-29, Claude, 1.3 QA-review javítások (PR #18)
- Forrás: a QA-review (OpenCode DeepSeek) öt pontja; kritikus hiba nem volt.
- Készült:
  1. **Jogosultság megszüntetése a contract-szabály szerint.** A `module.json` jogosultság-definíciója `unused_since` mezőt kaphat (`ModulePermission::$unusedSince`, `isRetired()`).
     - A jelölt jogosultságot a `ft:permissions:sync` nem hozza létre és nem osztja ki, a `TenantPermissions` nem ismeri, és a mátrixból is kikerül.
     - Új `ft:permissions:prune` (`--installed`, `--rollback-target`, illetve éles környezeten kívül `--all`): csak azt a jelölt jogosultságot törli, amelyre a `ContractPolicy` (`release-manifest.json`, N+2 ablak) `due`-t ad. A többit megtartja és kiírja; a jelöletlen, már nem deklarált jogosultságot soha nem törli, csak jelzi.
     - A `ft:migrate --contract` a `deploy.contract_commands` lépéseként ugyanazokkal a verziókkal futtatja (a Core veszi fel), `--check` módban nem.
     - A `ft:permissions:sync --prune/--force` megszűnt. A rendszer-szerep alapkiosztását a prune nem szűkíti: szűkítéshez új kulcs kell, a régit jelölni kell (`ft-permissions`).
  2. Meghívó elfogadásakor újraellenőrzés: a meghívó még aktív tag-e, és a szerep minden jogosultsága még az övé-e. Ha nem, 410 a `core::invitations.errors.inviter_no_longer_allowed` üzenettel (en, hu); a tranzakció visszagördül, felhasználó és tagság nem jön létre.
  3. A `PermissionCatalog` szemantikai ellenőrzése a Core bootjában fut (`CoreServiceProvider::bootPermissions`): hibás alapkiosztással az alkalmazás nem indul el. Költség: a már memóriában lévő manifesztek egyszeri bejárása kérésenként.
  4. `TenantRoleManager`: a `transferOwnership`, a `changeRole` és a `removeMember` a tranzakción belül zárol (`lockForUpdate`), mindig ugyanabban a sorrendben: előbb a bérlő tulajdonosi kiosztásai, aztán az érintett tagságok (`user_id` szerint). Ezen belül újraellenőriz: a tulajdonosságot, azt, hogy a célt kezelheti-e, az utolsó tulajdonost és a cél aktív tagságát.
  5. `PermissionMatrixTest`: minden modulnak, amely aktív jogosultságot deklarál, kell egy `## <modul>` szakasz a `docs/permissions.md`-ben és egy `tests/Authorization/PermissionMatrixTest.php`; ha hiányzik, a teszt egyértelmű üzenettel elbukik. Rögzítve az `ft-permissions` skillben.
- Kipróbálva:
  - `docker compose run --rm -T ci`: minden futtatott lépés zöld (Pint 328 fájl; `ft:i18n:check` 371 kulcs; PHPStan + phpat 0 hiba; 655 PHP-teszt, 2898 assertion; `vite build`, `vp check`, `vue-tsc`; shellcheck, 89 bats-eset; a `compat` a worktree miatt kimaradt).
  - `bash scripts/ci-compat.sh` a gazdagépről: a `main` (`8c3e8c2`) füsttesztje és 539 tesztje zöld az új sémán.
  - Új és módosított tesztek:
    - `PermissionSyncTest`: lejárt / nem lejárt / a manifesztben nem szereplő / jelöletlen jogosultság; a visszalépési cél a jelölés előtt van; `--all` éles környezeten kívül; verzió nélkül és élesben elutasítva; a `ft:migrate --contract` futtatja; `--check` módban nem.
    - `PermissionDeclarationBootTest`: hibás deklarációval a Core boot elbukik.
    - `TenantInvitationTest`: lefokozott és kilépett meghívó.
    - `PermissionMatrixTest`: modul-őr.
    - `ModuleManagerTest`: `unused_since`.
  - Előtte a GitHub `CI Gate` a `83e3735`-ön zöld volt.
- Nincs kipróbálva:
  - valódi párhuzamos kérés a zárolásra (a zárolási sorrend kódban rögzített, versenyhelyzetet teszt nem idéz elő);
  - a `ft-deploy` contract fázisa a prune lépéssel valódi kék-zöld telepítésben (a bats csonkokkal fut);
  - az új hibaüzenet böngészőben.
- Következő: a `CI Gate` az új headen, majd újabb QA-kör.

### 2026-11-29, Claude, 1.3: szerepkörök és jogosultságok
- Készült (részletek: `modules/Core/AGENTS.md`, `.ai/skills/ft-permissions/SKILL.md`, `docs/permissions.md`):
  - `spatie/laravel-permission` **8.5.1** (`illuminate/* ^12.0|^13.0`, `php ^8.3`; a telepített Laravel 13.44.1 és PHP 8.5.13 alatt a teljes készlet zöld) csapat-módban: a csapat a bérlő, a `TenantContextTeamResolver` mindig a `TenantContext` bérlőjét adja, más bérlőre állítva `LogicException` (váltás csak `runAs()`). Táblák: `core_permissions`, `core_roles`, `core_model_has_roles`, `core_model_has_permissions`, `core_role_has_permissions` (migráció `2026_11_29_110000`, expand).
  - Szerepkörök: Tulajdonos, Vezető, Pénztáros, Könyvelő (globális rendszer-szerepkörök), bérlőnkénti egyedi szerepkörök (`CustomRoleService`, a felület később); Rendszergazda: csak a hely, `Contracts\Authorization\PlatformAdministration` (`platform` guard, alapból senki).
  - Jogosultságok a `module.json` `permissions` kulcsában, alapkiosztással (`ModulePermission`, a listás alak is él); a Core hét jogosultsága. `ft:permissions:sync` idempotens, csak hozzáad; a `ft:migrate` expand fázisa a `deploy.expand_commands` lépéseként futtatja; `--prune` contract lépés (élesben `--force`).
  - Ellenőrzés: `TenantPermissions` szerződés + `Gate::before` a deklarált kulcsokra; aktív tagság és nem törölt bérlő kell; a meghívó-policy is erre épül.
  - Mátrix: `docs/permissions.md`; a `PermissionMatrixTest` beolvassa, minden cellát HTTP-n ellenőriz, és az alapkiosztást a `module.json`-nal is összeveti.
  - Az 1.2 nyitott pontjai: a meghívó legfeljebb a meghívó szintjén ad szerepet, és elfogadáskor kiosztja; utolsó tulajdonos zár; tulajdonosi 2FA (`RequireOwnerTwoFactor`).
  - Inertia `auth.permissions` (csak az aktuális bérlőé), `usePermissions()`, `NavItem.permission` (a Meghívók menüpont a `core.invitations.manage`-hez kötve).
  - `RoleAssigned`/`RoleRevoked` események (`toAuditContext()`).
  - Végpontok (JSON, a felület később): `/app/members`, `/app/members/{id}/role`, `/app/members/{id}/ownership` (jelszó-megerősítéssel), `/app/roles`, `/app/settings/tenant`; flagek: `core.members`, `core.tenant-settings` (alapból ki).
  - `core::roles` fordítások (en, hu, tegező); a `core::invitations.roles.*` kulcsok és a `core_tenancy.invitations.roles` konfiguráció megszűnt (a szerepnevet a szerver adja: `RoleLabel`).
- Döntések:
  - **Szint = jogosultság-tartalmazás**: szerepet (meghívóval vagy tagkezeléssel) csak az ad, akinek a szerep minden jogosultsága megvan; tagot csak az kezel, akinek a tag minden jogosultsága megvan; tulajdonost csak tulajdonos. Indok: egyedi szerepkörökre is működik, nincs külön sorrendi lista, és a jogosultság-emelést kizárja.
  - **Tulajdonos csak kifejezett átadással** (`transferOwnership`, jelszó-megerősítéssel, csak létező aktív tagnak), meghívóval nem. Indok: a meghívó e-mail-címre szól, a levél megszerzése így teljes bérlői hatalmat adna, és a meghívottnak a kiosztás pillanatában nincs 2FA-ja; az átadás nélkül viszont az egyetlen tulajdonos soha nem léphetne ki.
  - Önlefokozás és kilépés megengedett (jogot nem emel); az utolsó aktív tulajdonosnál zárolt számlálással 422.
  - A 2FA-kényszer a (felhasználó, bérlő) tulajdonosi szerepéhez kötött; bérlőválasztás nélkül (1.4 előtt) akkor él, ha a felhasználó bármely bérlőben tulajdonos.
  - Gyorsítótár: a felhasználó szerepei és jogosultságai kérések között nincsenek cache-ben (kérésenként egy lekérdezés, a feloldó bérlő + felhasználó szerint emlékszik, minden változáskor ürül), ezért a visszavonás azonnali. A spatie katalógus-cache (jogosultság–szerep lista) kulcsa `core:permissions:catalog:v1`, a közös Redisben a két színé közös; minden változás üríti, a worker minden feladat előtt eldobja a memóriabeli másolatot.
  - A kiosztás a `TenantRoleManager`-en át megy, nem a spatie `HasRoles` traiten (az `User` nem kapja meg): egy helyen az esemény, a szint- és tulajdonos-szabály és a cache-ürítés. A szolgáltatások a scoped függőségeket hívásonként kérik (a route a kontroller-példányt gyorsítótárazza).
  - A rendszer-szerepkörök egyediségét a `tenant_scope` tárolt oszlop (`coalesce(tenant_id, 0)`) biztosítja, mert a `NULL` az egyedi indexben nem ütközik.
- Kipróbálva:
  - `docker compose run --rm -T ci`: minden futtatott lépés zöld (Pint 325 fájl; `ft:i18n:check` 370 kulcs; PHPStan + phpat 0 hiba; 644 PHP-teszt, 2850 assertion; `vite build`, `vp check` 87/75 fájl, `vue-tsc`; shellcheck + bats; a `compat` a worktree miatt kimaradt).
  - `bash scripts/ci-compat.sh` a gazdagépről: a `main` (`8c3e8c2`) füsttesztje és 539 tesztje (2429 assertion) zöld az új sémán; nincs új contract-migráció.
  - MariaDB: `migrate:fresh` → `ft:permissions:sync` → `migrate:rollback --step=1` → `migrate` → `ft:permissions:sync` hibátlan (7 jogosultság, 4 rendszer-szerep, 13 kiosztás).
  - Új tesztek: `PermissionMatrixTest` (28 cella + 2), `RoleAssignmentTest`, `CustomRoleTest`, `TenantPermissionIsolationTest` (HTTP, adatbázis-sor + `queue:work`, `forEachTenant`, Inertia-prop), `OwnerTwoFactorTest`, `PermissionSyncTest`, `PermissionTeamAndCacheTest`, `DeployExpandCommandsTest`, `ModuleManagerTest` bővítés. Ellenpróba: a mátrix egy cellájának átírására 2 teszt, a 2FA-middleware kivételére 6 teszt elbukott.
- Nincs kipróbálva:
  - a GitHub Actions `CI Gate` (a PR-en fut);
  - böngészőben semmi (a menüpont jogosultsághoz kötése és a 2FA-átirányítás csak HTTP-tesztben);
  - valódi Redis a két szín között (a tesztben `array` cache, két `PermissionRegistrar` példánnyal szimulálva), valódi külön worker-konténer;
  - kék-zöld telepítés a `ft:migrate` új expand lépésével (a bats-tesztek a telepítőt csonkokkal futtatják);
  - Octane (nem használjuk).
- Szerződésváltozás (DoD P15 kivétel): új `Contracts\Authorization\{TenantPermissions, SystemRole, PlatformAdministration}`, `Events\{RoleAssigned, RoleRevoked}`; a modul-leíró `permissions` kulcsa objektumot is elfogad (`App\Modules\ModulePermission`, a `ModuleManifest::$permissions` típusa `array<string, ModulePermission>`); `ft:migrate` futtatja a `deploy.expand_commands` lépéseit. A `ModuleBoundaries.php` és a `phpstan.neon` változatlan.
- Következő: QA-review, `CI Gate`; 1.4 bérlőválasztás, utána a flagek bekapcsolása és a felületek.

### 2026-11-29, Claude, 1.6: magyar tegezés (PR #17)
- Döntés: Zsolt 2026-11-28-án a tegezés mellett döntött (forrás: a QA-koordinátor T3-szála). A felület, a levelek és a validációs üzenetek is tegeznek. Ez felülírja az előző bejegyzés magázó egységesítését.
- Készült:
  - 354 magyar kulcsból 49 átírva tegezőre (`lang/hu.json`, `lang/hu/auth.php`, `lang/hu/passwords.php`, `lang/hu/validation.php`, `modules/Core/lang/hu/invitations.php`). A Vue-fájlokban és a Blade-sablonokban nem volt magyar szöveg. A személytelen validációs üzenetek („A(z) :attribute mező…”) maradtak.
  - `ft-i18n` skill: „Magyar: tegezés (döntve, 2026-11-28)” szabály, mintákkal (gomb, űrlapsúgó, hibaüzenet, megerősítés, levél, validáció).
  - `ft:i18n:check`: a `hu` szövegekben hibát jelez a gyakori magázó alakokra (`FORMAL_ADDRESS`: „Ön” és ragozott alakjai, „kérjük”, „adja meg”, „kattintson”, „próbálja”, „erősítse”, „jelentkezzen” stb.); új mező: `TranslationAuditResult::$formalAddressByLocale` (bővítés).
    - A jelenlegi 354 kulcson nincs téves találat.
    - A régi 47 magázó szövegből 33-at felismert volna.
    - A birtokos és harmadik személyű alakokat („fiókja”, „kapott”, „törli”) szándékosan nem keresi, mert tegező szövegben is előfordulnak harmadik személyben.
- QA-utókör (ceb7407..3d9d67d, „beolvasztható”) két apró pontja:
  - `LocaleResolver::forTenant()` a szerződésben marad, a PHPDoc rögzíti, hogy bérlőkontextust és jogosultságot nem ellenőriz, és a hívó felel azért, hogy olyan bérlőt adjon át, amelynek nevében eljárhat. Indok: más modulnak is kell majd (pl. bérlő nevében küldött bizonylat vagy levél), és a `Contracts` felületen kívül nem érhetné el.
  - Az ország `default_locale` értékének változása (`Country` mentése vagy törlése) most üríti az adott országhoz tartozó bérlők nyelvének gyorsítótárát (`CoreServiceProvider`). Teszt: `LocaleSwitchingTest::test_country_default_locale_change_invalidates_cached_tenant_locales`. A „Nyitott feladatok” pontja törölve.
- Kipróbálva: `docker compose run --rm -T ci`: minden futtatott lépés zöld (Pint 283 fájl; `ft:i18n:check` 354 kulcs, magázó alak nélkül; PHPStan + phpat 0 hiba; 539 PHP-teszt, 2429 assertion; `vite build`, `vp check`, `vue-tsc`; 89 bats-eset; a `compat` a worktree miatt kimaradt, migráció nem változott). A CI után csak a napló változott.
- Nincs kipróbálva: a tegező szövegek böngészőben.
- Következő: a `CI Gate`, és a QA-utókör eredménye (ceb7407..3d9d67d).

### 2026-11-29, Claude, 1.6: a PR #16 behúzása, meghívók fordítása, maradék felületek, validációs üzenetek (PR #17)
- Készült:
  - `origin/main` (`a0e951d`, PR #16) merge a `feature/1.6-i18n-intl` ágba (merge, nem rebase: 15 commit ugyanazokat a fájlokat érintette). Ütközések: `AGENTS.md`, `docs/handoff-log.md`, `modules/Core/AGENTS.md`, `CoreServiceProvider`, `RateLimitServiceProvider`, `RateLimitTest`; mindegyiknél mindkét oldal megmaradt.
  - A `users.locale` migráció átnevezve: `2026_11_28_160000_add_locale_to_users_table` → `2026_11_29_100000_add_locale_to_users_table`, mert a #16 `2026_11_28_160000_create_core_tenant_user_table` migrációja ugyanazt az időbélyeget kapta. Az enyém még nincs kiadva, ezért ez átnevezhető volt.
  - Meghívók: `core::invitations` kulcsok (en, hu) az `Invitations.vue`-hoz, az `AcceptInvitation.vue`-hoz, az „Invitations” menüponthoz és a szerepkörnevekhez. A meghívólevélben a szerepkör le van fordítva, a lejárat `IntlFormatter`-rel formázott. A nem használt `errors.forbidden` kulcs törölve.
  - A meghívólevél nyelve (döntés): ha a meghívottnak már van fiókja, annak a nyelve; különben a bérlő nyelve (`settings.locale`, majd az ország alapnyelve, `LocaleResolver::forTenant()`); ha az sem támogatott, a meghívó nyelve; végül az alapértelmezés. Indok: a meghívott a munkaterülethez csatlakozik, és fiók nélkül nincs saját beállítása, így a munkaterület nyelve írja le legjobban az elvárt nyelvet. A meghívó személyes felületi nyelve (pl. magyar vezető román bérlőnél) nem a meghívotté.
  - Lefordított felületek: `DeleteUser`, `ForgotPassword`, `ResetPassword`, `ConfirmPassword`, `VerifyEmail`, `TwoFactorChallenge`, `ManageTwoFactor`, `TwoFactorSetupModal`, `TwoFactorRecoveryCodes`, `ManagePasskeys`, `PasskeyItem`, `PasskeyRegister`, `PasskeyVerify` (a belépőoldal azonosítókulcs-gombja is), `AlertError`; az `AuthCardLayout` és az `AuthSplitLayout` is kulcsként fordítja a címet.
  - A keretrendszer üzenetei: `lang/{en,hu}/{auth,passwords,pagination,validation}.php` (a `lang:publish` kimenete megjegyzés nélkül, `declare(strict_types=1)`-gyel), magyar mezőnevek a `validation.attributes` alatt. Az `ft:i18n:check` ezeket nem jelzi nem használtnak, de a két nyelv egyezését és a helyőrzőket ellenőrzi.
  - A magyar szövegek egységesen magázók: a #16 tegező meghívó-szövegei is (szabály az `ft-i18n` skillben).
- Kipróbálva:
  - `docker compose run --rm -T ci`: minden futtatott lépés zöld.
    - `ft:i18n:check`: 354 kulcs, az en és a hu egyezik.
    - PHPStan + phpat: 0 hiba.
    - 537 PHP-teszt, 2418 assertion.
    - `vite build`, `vp check` (74 fájl), `vue-tsc`; shellcheck + 89 bats-eset.
    - A `compat` lépés a worktree miatt kimaradt.
  - `bash scripts/ci-compat.sh` a gazdagépről: a `main` (`a0e951d`) füsttesztje és 494 tesztje (2097 assertion) zöld az új sémán; nincs új contract-migráció.
  - Új tesztek: `InvitationMailLocaleTest` (4 eset: új meghívott angol meghívótól magyar bérlőnél magyar levelet kap; a bérlő `settings.locale` értéke felülírja az országot; meglévő fiók saját nyelve; nem támogatott bérlőnyelvnél a meghívó nyelve), `LocaleSwitchingTest::test_validation_messages_follow_the_active_locale`, `CheckTranslationsCommandTest::test_framework_group_files_are_not_reported_as_unused_but_still_need_parity`.
- Nincs kipróbálva:
  - a meghívó- és a most lefordított oldalak böngészőben (csak build, `vue-tsc` és HTTP-szintű tesztek);
  - a meghívó-elfogadó oldal vendégnél a munkamenet vagy a böngésző nyelvén jelenik meg, nem a levél nyelvén;
  - a `Welcome.vue` (starter kit bemutatóoldal) angol maradt.
- Következő: a `CI Gate` megvárása; a nyitott pontok a `modules/Core/AGENTS.md` „Nyitott feladatok” szakaszában.

### 2026-11-29, Claude, 1.6 QA-review javítások (PR #17)
- Készült (a QA-review pontjai szerint):
  1. `settings/Profile.vue`: a nyelvválasztó helyi `ref` + `v-model` kötést kapott, és `watch`-csal követi a szerveroldali `user.locale`-t (a böngészős próba mutatta ki, hogy enélkül a fejléc nyelvváltója után a régi nyelv ment volna vissza);
  2. a pénznem tizedesjegyei a szerverről jönnek: a `Money` JSON-ja `fractionDigits` mezővel bővült (additív szerződésváltozás), a `lib/intl.ts` kézi pénznem-listája megszűnt, a `formatCurrency(money)` decimális szövegből (BigInt) formáz;
  3. `PhpIntlFormatter::formatCurrency()`: `(float)` helyett pontos formázás (egész rész `TYPE_INT64`-gyel, a tört rész a minor értékből), negatív, egy egység alatti összegre is;
  4. `User` → `HasLocalePreference` (`preferredLocale()` csak támogatott nyelvre); a Laravel levélszövegei (jelszó-visszaállítás, e-mail-megerősítés, levélfej és -láb) en+hu mondat-kulcsként a `lang/*.json`-ban;
  5. `ft:i18n:check`: hiba az üres fordítás, a nyelvenként eltérő helyőrző, a nem használt kulcs (szó szerinti szöveg és dinamikus ``t(`x.${y}`)`` minta használtnak számít), és minden támogatott nyelvhez kötelező a `locale.<kód>` kulcs; 4 nem használt kulcs törölve (`common.cancel`, `core::i18n.language`, `core::i18n.switch_to`, `core::i18n.unsupported_locale`);
  6. `throttle:30,1` helyett nevesített `locale` limiter (`RateLimitServiceProvider`, 30/perc felhasználónként vagy IP-nként);
  7. `RequestLocaleResolver`: a bérlő nyelve gyorsítótárban (`core:i18n:tenant-locale:<id>`, 600 s), a `Tenant` mentésekor és törlésekor érvénytelenül (`CoreServiceProvider`);
  8. a `vite-i18n.ts` `php`-függősége dokumentálva (`ft-i18n` skill).
- Kipróbálva:
  - új és módosított tesztek: `IntlFormatterTest` (2^53+1 HUF/EUR, negatív és egy egység alatti összeg), `MailLocaleTest` (hu felhasználó hu levelet kap en kérésből, sorba tett értesítés is), `CheckTranslationsCommandTest` (üres, helyőrző, nem használt, `locale.<kód>`, dinamikus minta), `LocaleSwitchingTest` (bérlőnyelv cache és érvénytelenítés), `RateLimitTest` (429 a 31. kérésnél), `MoneyTest`;
  - böngészőben (a worktree saját stackje, `http://localhost:21770`, próbafelhasználó): bejelentkezés, profil nyelvválasztó `en` → `hu` mentés (DB `hu`, a felület és a `<html lang>` magyar), újratöltés után `hu` marad, `hu` → `en` mentés (DB `en`), fejléc nyelvváltó `en` → `hu` (DB `hu`, toast „A nyelvi beállítás frissítve.”), a javítás után a profil `select`-je is átvált, és a mentés `en`-t küld (DB `en`); az „alapértelmezés” opció mentése `NULL`-t ír;
  - `docker compose run --rm -T ci`: minden futtatott lépés zöld (Pint 253 fájl; `ft:i18n:check` 81 kulcs; PHPStan + phpat 0 hiba; 506 PHP-teszt, 2143 assertion; `vite build`, `vp check`, `vue-tsc`; shellcheck + 89 bats-eset; `compat` a worktree miatt átugorva). A `ci-compat.sh` nem futott újra: a QA-javítások nem érintettek migrációt, a séma az előző, zöld compat-futás óta változatlan. A CI után csak a `docs/definition-of-done.md`, a PR-sablon és a napló változott.
- Nincs kipróbálva:
  - több starter kit felület még angol (`DeleteUser`, `ForgotPassword`, `ResetPassword`, `ConfirmPassword`, `ManagePasskeys`, `ManageTwoFactor`, `TwoFactorRecoveryCodes`, `TwoFactorSetupModal`, `AlertError`), és a validációs üzenetek (`lang:publish`) sincsenek lefordítva;
  - a meghívó-levél és a PR #16 meghívóoldalai (`AcceptInvitation.vue`, `core/Invitations.vue`): a #16 a munka végén még nyitott volt, ezért nem rebase-eltem és nem fordítottam;
  - a JS `formatCurrency` egységteszttel (nincs JS tesztfuttató; csak `vue-tsc` és build);
  - az ország `default_locale` változása a bérlő-gyorsítótárat nem üríti (legfeljebb 600 s késés).
- Döntés: Zsolt 2026-11-28-án állandó kivételt hagyott jóvá a P15-höz (a forrás: a QA-koordinátor T3-szála): amíg nincsenek modulonkénti csapatok, a `Contracts` a funkció saját PR-jében is változhat, ha a PR-leírás külön „Szerződésváltozás” szakaszban felsorolja, a QA-review kifejezetten átnézi, és a `ModuleBoundaries.php` és a `phpstan.neon` nem változik. Rögzítve: `docs/definition-of-done.md` P15, `.github/pull_request_template.md`. Ezen a PR-en a szerződésváltozás: `Contracts\I18n` (új), `Money::jsonSerialize()` `fractionDigits` (bővítés), `App\Database\OnlineSchema::connection()` (hibajavítás).
- Következő: a PR #16 beolvadása után rebase és a meghívóoldalak fordítása; a maradék angol felületek fordítása.

### 2026-11-28, Claude, 1.6: többnyelvűség (en, hu), nyelvváltás, `Intl` formázás, hiányzó kulcs ellenőrzés
- Készült (részletek: `modules/Core/AGENTS.md`, `.ai/skills/ft-i18n/SKILL.md`):
  - nyelvek: `config/locales.php` (`en`, `hu`: név, `intl` kód, irány, dátum- és számformátum), `LocaleRegistry` (`ConfigLocaleRegistry`); új nyelv = új bejegyzés és fordítófájlok;
  - kulcs-alapú fordítás: gyökér `lang/en.json`, `lang/hu.json` (`common.*`, `locale.*`, `nav.*`, `settings.*`, `auth.*`), a Core `core` névtere (`core::i18n.*`); a starter kit Vue-oldalainak és -komponenseinek szövegei kulcsra cserélve;
  - frontend: `vite-i18n.ts` plugin (`virtual:ft-i18n`, ugyanazokból a fájlokból nyelvenként lusta modul), `resources/js/i18n` (`t(key, params)`, tartalék nyelv), `useI18n()` composable, `lib/intl.ts` (`Intl.NumberFormat`, `Intl.DateTimeFormat`, pénz a legkisebb egységből), `LocaleSwitcher.vue`, `i18n` Inertia shared prop;
  - nyelvváltás: `users.locale` oszlop (Core migráció `2026_11_29_100000`, eredetileg `2026_11_28_160000`, a PR #16 azonos időbélyege miatt átnevezve, `OnlineSchema` `INSTANT`), `SetLocale` middleware a `web` csoportban, `RequestLocaleResolver` (útvonal → felhasználó → munkamenet → bérlő `settings.locale` / ország `default_locale` → `Accept-Language` → `config('locales.default')`), `POST /locale` (`throttle:30,1`, `LocaleController`, `UpdateLocaleRequest`, engedélylista), a profilűrlap `locale` mezője; a felhasználó nyelve független a bérlő országától;
  - `Intl` formázás PHP-ban: `IntlFormatter` (`PhpIntlFormatter`: `NumberFormatter`, `IntlDateFormatter`, `Money`); az `ext-intl` a `Dockerfile` `base` lépcsőjében már telepítve volt;
  - CI: `ft:i18n:check` (`FileTranslationCatalog`) a `docker/ci/run.sh` `lint` lépésében; elbukik, ha egy kulcs valamelyik nyelvből hiányzik, vagy a forrásban hivatkozott (`__`, `trans`, `t(...)`) kulcs nincs meg;
  - javítás: `App\Database\OnlineSchema::connection()` beállítja a schema grammart (`getSchemaBuilder()`); enélkül a `MigrationPlacementTest` `pretend` elemzése `TypeError`-ral bukott az első `OnlineSchema::table()`-t használó migráción.
- Kipróbálva:
  - `docker compose run --rm -T test sh -c "php artisan migrate:fresh ... && php artisan migrate:rollback --step=1 ... && php artisan migrate ..."`: MariaDB 12.3-on hibátlan;
  - `docker compose run --rm -T ci`: minden futtatott lépés zöld (`lint`: Pint 251 fájl, `ft:i18n:check` 71 kulcs; `static`: PHPStan + phpat 0 hiba; `tests`: 493 PHP-teszt, 2019 assertion; `frontend`: `vite build`, `vp check`, `vue-tsc`; `deploy`: shellcheck + 89 bats-eset; `compat` a worktree miatt átugorva);
  - a `POST /locale` `throttle:30,1` korlátja a teljes CI után került be; utána a `modules/Core/tests/I18n` 22 tesztje és a Pint futott (zöld), a teljes CI-t a `CI Gate` futtatja;
  - `bash scripts/ci-compat.sh` a gazdagépről: az előző kiadás (`d98199a`) füsttesztje és teljes tesztkészlete (393 teszt) zöld az új sémán.
- Nincs kipróbálva:
  - a GitHub Actions `CI Gate` futása a PR-en (a PR megnyitásakor indul);
  - a nyelvváltó és a lefordított felület böngészőben (csak build, típus- és HTTP-szintű tesztek futottak); a JS formázó segédekhez nincs frontend-egységteszt (a projektben nincs JS tesztfuttató);
  - a dinamikus kulcsokat (pl. ``t(`locale.${code}`)``) az `ft:i18n:check` nem ellenőrzi;
  - a bérlő `settings.locale` értékének beállítása felületről (még nincs felülete), és a Fortify/validációs üzenetek magyar fordítása (`lang:publish` nem futott).
- Hatáskör: a `Contracts\I18n` szerződések és az `OnlineSchema` javítása az 1.6 feladat kérésére ezen az ágon készült; a `ModuleBoundaries.php` és a `phpstan.neon` változatlan.
- Következő: a `CI Gate` megvárása a PR-en, majd az 1.5 (regisztráció országgal).

### 2026-11-28, Claude, Core 1.2 QA-review javítások (PR #16)
- Javítva (a QA-review pontjai):
  1. szerepkör-emelés meghívóval: az `owner` kikerült a meghívóval kiosztható szerepek közül (`modules/Core/config/tenancy.php`: `manager`, `cashier`, `accountant`); a `StoreTenantInvitationRequest` és a `TenantInvitationService::create()` is elutasítja (422 `role` hibával). A tagság még nem tárol szerepet; a „legfeljebb a saját szerep, `owner`-t csak `owner` adhat” szabály az 1.3 feladata (`modules/Core/AGENTS.md`, Nyitott feladatok);
  2. félkész kezelői útvonal (DoD F7): új `core.invitations` flag (`modules/Core/module.json`, alapból ki); a `/app/invitations` index, store és destroy útvonal `feature:core.invitations` mögött (kikapcsolva 404), a „Invitations” menüpont `feature` mezővel; az elfogadó `/invitations/{token}` folyamat flag nélkül él;
  3. jelszóváltás és -visszaállítás után a többi munkamenet kilép: `AuthenticateSession` a `web` csoportban (`bootstrap/app.php`); az aktuális munkamenet a jelszóváltás után belépve marad;
  4. DoD-eltérések a PR-leírásban formálisan rögzítve; mindkettőt jóváhagyta: Zsolt, 2026-11-28 (a tulajdonosi és rendszergazdai 2FA kikényszerítése → 1.3; a Vue-feliratok `en` és `hu` kulcsai → 1.6, PR #17).
- Tesztek: `TenantInvitationTest::test_members_cannot_invite_with_the_owner_role`, `::test_management_routes_are_hidden_while_the_flag_is_off_and_acceptance_stays_live`, új `tests/Feature/Auth/OtherSessionsInvalidationTest` (3 eset; middleware nélkül a két kilépéses eset elbukik, kipróbálva); a `FeatureFlagCommandsTest` listái az új flaggel bővültek.
- Kipróbálva: `docker compose run --rm -T ci` zöld (Pint 250 fájl, PHPStan + phpat 0 hiba, 494 PHP-teszt, 2097 assertion, `vite build`, `vp check`, `vue-tsc`, shellcheck, 89 bats; `compat` a worktree miatt átugorva). A `bash scripts/ci-compat.sh` a `main` beolvasztása után (`e40fc85`) zöld volt; e javítások óta nem futott újra (migráció nem változott), a GitHub `compat` jobja ellenőrzi.
- Nincs kipróbálva: böngészőben a menüpont megjelenése bekapcsolt flaggel; a „remember me” süti alapú munkamenet kiléptetése jelszóváltás után (csak a munkamenet-hash ág tesztelt).
- Következő: `CI Gate` a PR-en; 1.3 szerepmátrix; 1.4 után a `core.invitations` flag bekapcsolása.

### 2026-11-28, Core 1.2 felhasználók, Fortify és meghívás (`core_tenant_user`, `core_tenant_invitations`)
- Készült (részletek: `modules/Core/AGENTS.md`, `modules/Core/CHANGELOG.md`):
  - `core_tenant_user` migráció (`modules/Core/database/migrations/2026_11_28_160000_create_core_tenant_user_table.php`, expand): `id`, `tenant_id` (`constrained('tenants')`), `user_id` (`constrained('users')`), `status`, `joined_at`, `timestamps`, egyedi `(tenant_id, user_id)`; `TenantUser` pivot modell (`TenantMembershipStatus`), `Tenant::users()`, valamint `User::resolveRelationUsing('tenants', ...)` a `CoreServiceProvider`-ben (így az `App\Models\User` nem sérti a `ModuleBoundaries` szabályokat);
  - hitelesítés (Laravel Fortify): a starter kit elemeinek (`login`, `register`, `MustVerifyEmail`, `password.reset`, `two-factor`, `passkeys`, `SameSite=Lax`, CSRF) ellenőrzése; `CreateNewUser` e-mail kisbetűsítés (`fortify.lowercase_usernames`); teljes TOTP 2FA életciklus-teszt (aktiválás, megerősítés, kódos és egyszer használatos helyreállító kódos belépés, kikapcsolás) és regisztrációs `VerifyEmail` teszt;
  - meghívás e-mailben (`modules/Core/database/migrations/2026_11_28_170000_create_core_tenant_invitations_table.php`, expand): `TenantInvitation` (`BelongsToTenant`, SHA-256 `token_hash` `$hidden`-nel), `TenantInvitationService` (256 bites token, nyers token soha nem kerül DB-be/sorba/naplóba, lejárat és `lockForUpdate` egyszeri felhasználás ellenőrzéssel, új felhasználói regisztráció és meglévő felhasználó csatolása 2FA-megkerülés nélkül), `TenantInvitationPolicy` (aktív bérlői tagság), `TenantInvitationMail` (szinkron küldés, `Mail::fake()`-kel tesztelt), `TenantInvitationController` (`/app/invitations`), `AcceptTenantInvitationController` (`/invitations/{token}`), `TenantInvitationCreated`/`Accepted`/`Revoked` események, `core::invitations` `en`/`hu` fordítások, `auth/AcceptInvitation.vue` és `core/Invitations.vue`;
  - rate limit (`app/Providers/RateLimitServiceProvider.php`): új `invitation-accept` (5/perc IP) és `invitation-send` (10/perc aktor) limiterek `429`-es tesztekkel.
- Döntés: a `User::tenants()` reláció `User::resolveRelationUsing()`-gal a `CoreServiceProvider`-ben kerül feloldásra, így az `App` névtér nem hivatkozik a `FountainTrade\Core\Models` alá (`phpat` kompatibilis); a `TenantInvitationMail` szinkron küldéssel fut (`ShouldQueue` nélkül), hogy a nyers token ne kerüljön a `jobs` táblába; a `AcceptInvitation.vue` és `Invitations.vue` komponensekben ideiglenes angol szövegek maradtak a 1.6 Vue-fordításig (`ft-i18n`).
- Kipróbálva:
  - `docker compose run --rm -T ci`: minden lépés zöld (`pint`: 218 fájl, `phpstan` + `phpat`: 0 hiba, `phpunit`: 413 teszt, 1719 assertion, `vite build`, `vp check`: 79 + 67 fájl, `vue-tsc`, `shellcheck`, `bats`: 89 eset; `compat` a worktree miatt kihagyva);
  - MariaDB migrációs oda-vissza próba (`docker compose run --rm -T test`): `migrate:fresh`, `migrate:rollback --step=2`, `migrate` hibátlan;
  - Git Bash-sal `scripts/ci-compat.sh` (`ad983ea` az új sémán): zöld (`ft:smoke` és 370/370 teszt, 1403 assertion).
- Nincs kipróbálva:
  - böngészős E2E próba (Playwright / T3 preview) az `AcceptInvitation.vue` és `Invitations.vue` oldalakon;
  - valódi SMTP kézbesítés (Mailpit);
  - Tulajdonos/Admin kötelező 2FA kikényszerítése (1.3/2.3) és belépés utáni bérlőválasztó (1.4).
- Következő: 1.3 szerepkörök és jogosultságok (`spatie/laravel-permission`), 1.4 belépés utáni bérlőválasztás.

### 2026-11-28, Core 1.7: Money, ISO 4217 devizák, központi ÁFA-számító, ország- és ÁFA-törzs
- Készült (részletek: `modules/Core/AGENTS.md`):
  - `brick/money` (`0.15.2`, `brick/math` `1.0.0`): hozzáadva a gyökér `composer.json`-hoz (`composer.lock`) és a `modules/Core/composer.json`-hoz;
  - `Money` és ISO 4217 (`Contracts\Money\{Money, Currency, RoundingRule, CurrencyMismatch, UnknownCurrency}`): minden összeg egész számként, a deviza legkisebb egységében tárolt, lebegőpontos számítás és `float` bemenet tiltva (`strict_types=1`), `HUF` 0 tizedesjeggyel (1 Ft), `EUR`/`USD`/`GBP`/`CZK`/`PLN`/`RON`/`SEK`/`DKK` 2 tizedesjeggyel; egységes kerekítési szabályok (`HalfUp`, `HalfEven`, `Down`, `Up`, `Ceiling`, `Floor`, `Unnecessary`, `Cash5` 5 Ft-os készpénz-kerekítés, `Ending90` 0,90 / ...90 kerekítés), arányos elosztás (`allocate`, `split`);
  - ország- és ÁFA-törzs (`core_countries`, `core_vat_rates` migrációk: `2026_11_28_150000`, `2026_11_28_150100`; `Models\{Country, VatRate}`; `Contracts\Countries\{CountryRepository, CountryData, CapabilityLevel, CountryNotFound}`; `CountryVatSeeder` és `ft:reference:seed` parancs): az EU 27 tagállama + `GB` + `US` (29 ország), `HU` `full`, a többi 28 `commercial` szinttel, `tax_id_format` / `address_format` metaadattal; magyar ÁFA-kulcsok (27%, 18%, 5%, 0%, AAM, TAM, valamint történeti 25%) és főbb EU-s, brit, amerikai kulcsok;
  - központi ÁFA-számító (`Contracts\Vat\{VatCalculator, VatRateResolver, VatBreakdown, VatLineInput, VatCountryLineInput, VatSummary, VatRateSummary, VatRateData, VatRoundingStrategy, VatRateNotFound}`, `Vat\{VatCalculatorService, EloquentVatRateResolver}`): nettó → bruttó, bruttó → nettó egész számokkal (`BigRational` és basis points), dátumhoz kötött kulcs-feloldás (`valid_from` / `valid_to`, alkalmazás-időzónára normalizálva), tételenkénti (`PerLine`) és összesített (`Aggregate`) több-tételes kerekítés, valamint arányos bruttó felosztás (`allocateGross`); a `Cash5`/`Ending90` és a negatív felosztási tétel `InvalidArgumentException`-nel elutasítva;
  - tesztek (`modules/Core/tests/Money/MoneyTest.php`, `Vat/VatCalculatorTest.php`, `Countries/CountryRegistryTest.php`): 76 új PHPUnit teszt/adatsor.
- QA-review javítások (PR #14):
  - `VatCalculatorService`: elutasítja (`InvalidArgumentException`) a `Cash5` és `Ending90` kerekítési szabályokat (`Money::round()`-ra valók) és az `allocateGross` negatív tételeit;
  - táblaelőtagok: `countries` → `core_countries` és `vat_rates` → `core_vat_rates` (migrációk, modellek, `modules/Core/AGENTS.md`);
  - `EloquentVatRateResolver`: a dátumot `config('app.timezone')`-ra normalizálja (`setTimezone`) a napi kulcs-feloldás előtt.
- Kipróbálva:
  - `docker compose run --rm -T test sh -c "php artisan migrate:fresh --no-interaction && php artisan migrate:rollback --step=2 --no-interaction && php artisan migrate --no-interaction"`: MariaDB 12.3-on hibátlan (kilépési kód 0);
  - `docker compose run --rm -T ci`: minden futtatott lépés zöld (`lint`: Pint 211 fájl; `static`: PHPStan + phpat 0 hiba; `tests`: 446 PHP-teszt, 1726 assertion; `frontend`: `vite build`, `vp check`, `vue-tsc`; `deploy`: shellcheck + 89 bats-eset; `compat` a worktree miatt átugorva);
  - `bash scripts/ci-compat.sh` a gazdagépről (a `countries`/`vat_rates` séma mellett): az előző kiadás (`587f33c`) füsttesztje (5/5) és teljes tesztkészlete (316 teszt, 1151 assertion) zöld volt az expand sémán; a `core_` átnevezés után a GitHub `compat` jobja ellenőrzi.
- Nincs kipróbálva:
  - a GitHub Actions `CI Gate` futása a PR-en;
  - a `DatabaseSeeder` nem futtatja automatikusan a `CountryVatSeeder`-t (a `ft:reference:seed` paranccsal vagy a seeder osztály hívásával futtatható);
  - külső modulból (`Catalog`, `POS`, `Invoicing`) érkező valós hívás és az 1.x `VatCalculator` / `VatAllocation` éles adatbázison való tételes összevetése (a `stock-manager-app` tár ezen a gépen nem érhető el).
- Hatáskör: a `Contracts\Money`, `Contracts\Vat`, `Contracts\Countries` szerződések a 1.7-es feladat kérésére ezen az ágon készültek el; a `ModuleBoundaries.php` és `phpstan.neon` változatlan.
- Következő: a `CI Gate` megvárása a PR-en, majd az 1.5 (regisztráció országgal).

### 2026-11-28, Core 1.1 bérlőkezelés alap (tenants, BelongsToTenant, TenantContext)
- Készült (részletek: `modules/Core/AGENTS.md`, `modules/Core/CHANGELOG.md`, `.ai/skills/ft-tenancy/SKILL.md`):
  - `tenants` migráció (`modules/Core/database/migrations/2026_11_28_150000_create_tenants_table.php`, expand): `id`, `name`, `slug` (egyedi, max 191, automatikusan generált és ütközésmentesített), `country_code` (`HU`), `currency_code` (`HUF`), `status` (`active`/`trial`/`suspended`), `settings` (`json`), `secrets` (`mediumText`, `encrypted:array`), `timestamps`, `softDeletes`;
  - `FountainTrade\Core\Models\Tenant` és `Contracts\Tenancy\TenantStatus` enum: alapértelmezett attribútumok (`HU`, `HUF`, `active`), `$hidden` a `secrets` mezőre (`secrets` nem `$fillable`), `setSecret()`/`secret()`/`hasSecret()`/`forgetSecret()` segédek `#[\SensitiveParameter]` jelöléssel;
  - `CurrentTenantContext` (`TenantContext` és `ManagesTenantContext` szerződések): scoped kötés a `CoreServiceProvider`-ben (a `NoTenantContext` törölve), `currentTenantId()` alapból `null`, `exists()` a nem törölt `tenants` rekordokra szűr, `set()`/`clear()`/`push()`/`pop()`/`runAs()`/`forEachTenant()`;
  - `Contracts\Tenancy\BelongsToTenant` trait, `TenantScope`, `MissingTenantContext`: minősített (`qualifyColumn`) `tenant_id` szűrés minden lekérdezésen; aktív kontextus nélkül `MissingTenantContext` kivételt dob (nem szivárogtat más bérlői adatot); `creating`/`updating`/`deleting` őrök az automatikus `tenant_id` kitöltésre és a kereszthivatkozás tiltására; `withoutTenantScope()` és `forTenant()` segédek;
  - sorfeladat és ütemező terjesztése (`Tenancy\TenantQueuePropagator`, `Contracts\Tenancy\TenantAware`): `Queue::createPayloadUsing()` + `JobProcessing` / `JobAttempted` LIFO veremmel visszaállítja és továbbítja a `tenant_id`-t (`sync` és `database` soron is, hiba esetén is), `ManagesTenantContext::forEachTenant()` és `ScheduledEvent::forTenant()` az ütemezett feladatokhoz;
  - dokumentáció: `.ai/skills/ft-tenancy/SKILL.md`, `AGENTS.md`, `modules/Core/AGENTS.md`, `modules/Core/CHANGELOG.md` frissítve; `FeatureFlagServiceTest` a `CurrentTenantContext` kötésre igazítva.
- Döntés: a `BelongsToTenant`, `TenantScope`, `MissingTenantContext`, `ManagesTenantContext`, `TenantAware`, `TenantStatus` a `Contracts\Tenancy` névtérbe került, hogy a többi modul `ModuleBoundaries` (phpat) szabályain belül tudja használni anélkül, hogy a `Core\Models\Tenant`-ra hivatkozna; `TenantScope` aktív kontextus hiányában kivételt dob (DoD 4. pont 1.1 minta #5 szerint).
- Kipróbálva:
  - `docker compose run --rm -T test`: a `modules/Core/tests` 63 tesztje (332 assertion) zöld (benne `TenantModelTest`, `BelongsToTenantTest` HTTP + Eloquent elkülönítés, `TenantBackgroundWorkTest` `sync` + `database` worker + ütemező, `TenantFeatureFlagIntegrationTest`);
  - MariaDB migrációs oda-vissza próba (`docker compose run --rm -T test`): `migrate:fresh`, `migrate:rollback --step=1`, `migrate` hibátlan;
  - `docker compose run --rm --no-deps -T boost boost:update --no-interaction`: 0, verziózott generált fájl nem változott;
  - `docker compose run --rm -T ci`: minden lépés zöld (`pint`: 197 fájl, `phpstan` + `phpat`: 0 hiba, `phpunit`: 391 teszt, 1516 assertion, `vite build`, `vp check`: 77 + 65 fájl, `vue-tsc`, `shellcheck`, `bats`: 89 eset; `compat` a worktree miatt átugorva);
  - `scripts/ci-compat.sh` (`origin/main` `587f33c` az új sémán): zöld (`ft:smoke` és 316 teszt, 1151 assertion).
- Nincs kipróbálva:
  - valódi Redis sor-driverrel (`QUEUE_CONNECTION=redis`) futó külön `worker` konténerben (tesztben `sync` és `database` sor `queue:work --once`-szal);
  - `schedule:work` külön konténerben futó cronnal (tesztben `ScheduledEvent::run()` és `forEachTenant()`).
- QA-review javítások (PR #15):
  - `Queue::createPayloadUsing()` egyszeri regisztrálása `TenantQueuePayloadHook` segítségével (nem fűz hozzá többszöri `boot()`-nál, nem fogja a `$app`-ot), `TenantQueuePropagator::registerListeners()` egyszeri figyelő-kötéssel, és kontextus nélkül determinisztikus `['tenant_id' => null]` payload;
  - `BelongsToTenant::creating` aktív `TenantContext` hiányában akkor is `MissingTenantContext` kivételt dob, ha kézzel adtak meg `tenant_id`-t (`forTenant()` használata kötelező);
  - `ScheduledEvent::forTenant()` alprocesszes `Schedule::command()` eseményre `LogicException`-t dob (csak in-process `Schedule::call()`/`Schedule::job()` támogatott), dokumentálva a `CoreServiceProvider`-ben, `modules/Core/AGENTS.md`-ben és az `ft-tenancy` skillben;
  - regressziós tesztek (`BelongsToTenantTest`, `TenantBackgroundWorkTest`), `boost:update` és `docker compose run --rm -T ci` újrafuttatva: minden lépés zöld (`pint`: 198 fájl, `phpstan` + `phpat`: 0 hiba, `phpunit`: 393 teszt, 1529 assertion, `bats`: 89 eset).
- Következő: 1.2 felhasználók/belépés (Fortify), 1.3 szerepkörök/jogosultságok, 1.4 belépés utáni bérlőválasztás.

### 2026-11-28, Claude (Claude Code), 0.14 feature flag rendszer a Core-ban
- Döntés: **saját, vékony megoldás, nem Laravel Pennant** (a Pennant 1.28 támogatja a Laravel 13-at, de nem szolgálja ki tisztán az igényeket):
  - a Pennant adatbázis-drivere az első lekérdezéskor elmenti a feloldott értéket minden hatókörre (a forrásban ellenőrizve: `DatabaseDriver::get()` → `insert`); így egy felhasználónál eltárolt `false` utóbb felülírná a platformszintű bekapcsolást, és minden látogató sort hozna létre;
  - a Pennant hatóköre egyetlen érték; a platform → bérlő → felhasználó rétegzéshez saját driver és összetett hatókör kellett volna, vagyis a lényeget úgyis meg kellett volna írni;
  - nincs folyamatok közötti cache (csak kérésen belüli), a kék-zöld közös Redishez úgyis saját érvénytelenítés kell;
  - az `EnsureFeaturesAreActive` alapból 400-at ad (globálisan átállítható), az eseményeiben nincs „ki és honnan”;
  - így a Pennantból csak a homlokzat és a middleware maradt volna, egy új függőség árán. A szerződés (`FeatureFlags::active()`) Pennant-szerű, később cserélhető.
- Készült (részletek: `ft-feature-flags` skill, `modules/Core/AGENTS.md`):
  - definíció: a `module.json` új `features` kulcsa (`ModuleManifest`, `ModuleFeature`): név `<modul>.<kebab>`, kötelező `description`, opcionális `since`, alapérték nem adható (a `default` kulcs hibát dob);
  - érték: `core_feature_flags` tábla (Core migráció, expand); hatókörök: platform, bérlő, felhasználó; a legszűkebb tárolt érték dönt, különben `false`; definiálatlan flag `false` és kérésenként egy `feature_flag.undefined` figyelmeztetés; definiálatlan flag nem kapcsolható be;
  - szerződések: `Contracts\Features\{FeatureFlags, ManagesFeatureFlags, FeatureScope, FeatureScopeType, FeatureContext, FeatureChangeOrigin, UnknownFeatureFlag, RequiresFeature}`, `Contracts\Tenancy\TenantContext` (most `NoTenantContext`, az 1.1 köti újra); esemény: `Events\FeatureFlagChanged` (ki, honnan, miért, mikor, előző és új érték), figyelő: `feature_flag.changed` napló;
  - útvonal: `feature:` middleware-alias, kikapcsolva 404; a middleware-prioritásban az `AuthenticatesRequests` elé kerül, így vendégnek is 404 (nem a belépő oldal) és a route-binding előtt fut;
  - Inertia: `features` shared prop (csak a bekapcsolt flagek), `useFeatures()` composable, a `NavItem.feature` szerint szűrő `NavMain`;
  - sorfeladat: `RequiresFeature` job-middleware (kikapcsolva törli a feladatot, `feature_flag.job_skipped`); ütemező: `->whenFeatureActive('flag')` makró (platform);
  - parancsok: `ft:flag:list` (`--tenant`/`--user` hatásos értékkel; a definiálatlan maradékokat is mutatja), `ft:flag:enable|disable` (pontosan egy hatókör kötelező, `--by`, `--reason`), `ft:flag:purge` (flagek, egy hatókör vagy `--undefined`; élesben `--force` nélkül nem töröl);
  - cache: hatókörönként egy kulcs, `many()` egy körben, hiánynál egy lekérdezés; változáskor az érintett kulcs törlődik; a két szín közös Redisén és prefixén helyes;
  - tesztsegéd: `defineFeature`, `enableFeature`, `disableFeature` a `Tests\TestCase`-ben;
  - minta: `tests/Fixtures/Modules/Pos` (`pos.sale-sound` flag, `pos.sale_sound.enabled` bérlői beállítás a `settings.schema.json`-ban, `navigation.json`, útvonal); új skill: `ft-feature-flags`; `ft-module-scaffold`, `AGENTS.md`, `.ai/guidelines/fountaintrade.md` kiegészítve.
- Kipróbálva:
  - `docker compose run --rm ci`: minden lépés zöld, 246 PHP-teszt (1102 assertion; előtte 197), 31 bats-eset, kilépési kód 0; az első futásban a `vp check` a `useFeatures.ts` formázását kifogásolta, `vp check --fix` után zöld;
  - lekérdezésszám (teszttel mérve, `DB::listen`): hideg cache-sel egy kérés (platform + bérlő + felhasználó, 4 flag, `enabled()` is) **1** lekérdezés, meleg cache-sel **0**; HTTP-n a dashboard (shared props) hideg cache-sel 1, a következő kérés (gated útvonal) 0 (`FeatureFlagCacheTest`, `FeatureGatedHttpTest`);
  - kék-zöld: két külön szolgáltatáspéldány közös cache-tárral (array store) – az egyik változtat, a másik a következő kérésnél az új értéket látja; a régebbi „image” az általa nem ismert flaget figyelmen kívül hagyja;
  - `FeatureGatedRoutesTest` minden `feature:` middleware-es útvonalat végigjár: kikapcsolva vendégként és belépve 404, bekapcsolva (paraméter nélküli útvonalon) nem 404; a hivatkozott flagnek definiáltnak kell lennie; minden telepített modul minden flagje friss adatbázison minden hatókörön ki van kapcsolva;
  - MariaDB-n kézzel: `migrate:fresh`, `migrate:rollback --step=1` (a tábla törlődik), `migrate` (újra létrejön); `ft:flag:list` („No feature flags are defined”, 0), definiálatlan flag bekapcsolása 1, hatókör nélküli bekapcsolás 1, `ft:flag:purge --undefined` 0;
  - Boost: `docker compose run --rm -T boost boost:update --no-interaction`: 0; a `boost.json` skill-listája bővült, az `AGENTS.md` 32 031 bájt (32 KiB alatt), a `.claude/` és az `.agents/` nincs verziózva, az `ft-feature-flags` link a `.ai/skills`-re mutat.
- Nincs kipróbálva:
  - valódi Redis-cache (a tesztek array store-ral futnak; a `test` szolgáltatás nem függ a Redistől), és a két szín valódi konténerben;
  - a menüszűrés böngészőben (nincs még flaggel jelölt menüpont; a `vue-tsc` és a build zöld, frontend-teszt nincs);
  - valódi bérlői hatókör (nincs `tenants` tábla; tesztben `FakeTenantContext`);
  - az ütemező makrója futó `schedule:run`-nal (csak `filtersPass` teszt), a job-middleware valódi Redis-sorral (csak sync sor);
  - ismert korlát: ha egy olvasás a változás véglegesítése előtt olvasott, a régi érték legfeljebb a TTL-ig (300 s) a cache-ben maradhat.
- Hatáskör: a `Contracts`, a közös esemény és a `module.json` formátuma az Architekt területe; ezeket a tulajdonos 0.14-es feladata kérte ezen az ágon (a PR-ben jelezve). A `ModuleBoundaries.php`-hez nem nyúltam. A `FeatureCatalog` az `App\Modules\ModuleManager`-re és `ModuleFeature`-re függ (a jelenlegi phpat-szabályok csak az `App\Http`-t tiltják a modulokból); az Architekt számára a `modules/Core/AGENTS.md` „Szerződés-igények” szakaszában feljegyezve, hogy később szerződés mögé kerüljön vagy phpat-szabály védje.
- QA-review javítások (2026-11-28, rebase az `origin/main`-re a #11 és #12 után): `ft:flag:purge` `--undefined` nélkül ellenőrzi, hogy az explicit flagek definiáltak-e (`FAILURE` definiálatlannál); `FeatureValueRepository` `FeatureScopeType::tryFrom()` + null-ellenőrzéssel védekezik érvénytelen DB-sor ellen (tesztekkel fedve); `MakeContractMigrationTest` csak a saját létrehozott fájlt és az üres `contract` mappát törli (ne törölje a Core `core_feature_flags` migrációját). A rebase és javítások után `docker compose run --rm ci`: minden lépés zöld (`compat` a worktree miatt kihagyva), 370 PHP-teszt (1403 assertion), 89 bats-eset, kilépési kód 0.
- Következő: 1.1 `TenantContext`, 1.9 audit-kötés, Admin flag-felület; a DoD F7 „0.14 előtti” átmeneti szabályának cseréje (a dokumentum Zsolt jóváhagyására vár).

### 2026-11-28, Claude (Claude Code), 0.15 QA-review javításai (PR #11)
- Döntés (tulajdonos): a szigorúbb értelmezés; `UnusedSince` = N, a contract legkorábban N+2, utána a visszalépési határ N+1. A kód eddig is így működött; a terv a `37a1ac0`-ból szinkronizálva, a `docs/deploy.md` szövege igazítva.
- Javítva:
  - 1. `MODIFY`: új `App\Deploy\SchemaChangeClassifier`. A meglévő oszlop- és indexdefinícióval veti össze a változást; expandban csak a `NOT NULL` → `NULL`, a hosszabb `varchar` és a változatlan definíció mehet át. Szűkítés, típus- és pontosságváltás, `NOT NULL`, alapérték-változás, kolláció-visszaállítás, ismeretlen oszlop: destruktív;
  - 4. expandban az egyedi index (a `dropUnique` is `drop index`), az elsődleges és az idegen kulcs, a `CHECK` és a `CONSTRAINT` dobása tilos, a nem egyedi indexé szabad;
  - 2. hiányos manifest: az `ft:migrate --contract` 4-gyel lép ki (`manifest incomplete: …`), ha van függő vagy alkalmazott contract-migráció, és a telepített verzió, a visszalépési cél vagy egy `UnusedSince` hiányzik a listából (a telepített verzió automatikus hozzáfűzése megszűnt). A telepítőben ez `contract` lépés `manifest_incomplete` státusszal, a `CONTRACT_STATUS` állapotban és a `status` `contract:` sorában jelenik meg. Új `ft:release:manifest X.Y.Z [--check]`; a CI `lint` jobja `v*` tagnél ellenőrzi;
  - 3. egy contract-migráció egy elemet töröl, egy utasítással (`ContractMigrationShape`: a contract fázis és a `MigrationPlacementTest` ellenőrzi). Az `OnlineSchema` a dobásokat `IF EXISTS`-szel adja ki, a nem idempotens dobást a contract fázis megtagadja;
  - 5. a `rollbackFloor` hibát dob, ha nincs N utáni kiadás (nem csendes N);
  - 6. a compat szűrője: `app/Console/Commands/` (a stubokkal), `config/deploy.php`;
  - 7. a compat bázisa `merge-base origin/main HEAD` (a main-en `HEAD^`), `::notice`/`::warning`/`::error` annotáció és `GITHUB_STEP_SUMMARY`; `origin/main` nélkül piros;
  - 8. az `OnlineSchema::alter()` `literal-string` (a Larastan level 7 kikényszeríti, kipróbálva egy ideiglenes hívással) és futásidejű ellenőrzés.
- Kipróbálva:
  - `docker compose run --rm ci` zöld: 316 teszt (1151 assertion), 45 bats;
  - `bash scripts/ci-compat.sh` zöld: a 30c3585 (main) a PR sémáján, füstteszt és 197/197. Az első futás azért bukott el, mert a közös `fountaintrade-app:dev` image-et közben egy másik worktree újraépítette `mariadb-client` nélkül; újraépítés után zöld (a CI-ben minden job saját image-címkét használ);
  - e2e `all` harmadszor: minden eset a várt (lásd `docs/deploy.md` 5. pont), utána le van bontva;
  - shellcheck, actionlint hibátlan.
- Nincs kipróbálva: a tagnél futó manifest-ellenőrzés a GitHubon (még nincs `v*` tag); a CI-beli compat-bázisfeloldás eredménye a PR-ben.
- Rebase: a #12 (0.13) a munka végén még nyitott volt, ezért rebase nélkül adom le.

### 2026-11-28, Claude (Claude Code), 0.15 contract-migrációk
- Terv: a `docs/fountaintrade-plan.md` a `c202304` commitból (csak a várt eltérések; a tárbeli SameSite-mondatot a 0.10 írta be, a forrás ugyanazt mondja más szórendben, a forrás szövege maradt). A `docs/deploy.md` wpcaregrid-pontja törölve (a tulajdonos elvetette).
- Készült (részletek: `docs/deploy.md` 7. pont, `ft-migrations` skill):
  - `database/migrations/contract/` (modulban `modules/<Modul>/database/migrations/contract/`), kötelező `#[UnusedSince('X.Y.Z')]` (`App\Database\UnusedSince`), `ft:make:contract-migration`;
  - `ft:migrate` (az osztály új neve `DeployMigrate`): expand változatlanul tiltó; `--contract --installed --rollback-target`: csak jelölt, elemezhető migráció, a kiadási szabály szerint, `due: N` és `rollback floor: X` kimenet; `--all` csak production alatt nem; üres adatbázison az expand után a contract-migrációk is futnak; `MigrationStarted`-kapu a contract fázison kívüli futás ellen; `release-manifest.json` és `config/deploy.php`;
  - a „két kiadás”: a manifest listáján mérve; `UnusedSince` = N (az első kiadás, amely nem olvassa); a telepített ≥ N+2, a visszalépési cél > N (a terv „≥”-jénél szigorúbb, PR-ben döntésre); a határ N+1;
  - `ft-deploy`: `lib/contract.sh` (a `stop_old` után `contract_check`, `contract_backup` a meglévő horoggal, `contract`; hiba esetén `warning`, siker marad), `ROLLBACK_FLOOR` az állapotban, `rollback [verzió]` a határ ellenőrzésével; a `run_backup`-hoz nem nyúltam;
  - `App\Database\OnlineSchema` (INSTANT, illetve INPLACE + LOCK=NONE, `OnlineDdlUnavailable`) és `App\Database\Backfill\Backfill`;
  - CI: `compat` job (`docker/ci/compat.sh`, `scripts/ci-compat.sh` worktree-hez), `v*` tag trigger, a `CI Gate` hatra vár; `MigrationPlacementTest`; a dev image-ben `mariadb-client`, a `ci` szolgáltatás Redisre is vár; a tesztek a contract utáni sémán futnak (`Tests\TestCase::setUpTraits`);
  - `ops/deploy-sim`: 2.2.0–2.2.6 háromkiadásos átnevezés (`sim_items.title` → `name`), `PATHS` a k6-ban.
- Kipróbálva:
  - MariaDB 12.3.3 online DDL kézzel és tesztben: INSTANT megy (új nullable vagy alapértékes oszlop, eldobás, átnevezés, `varchar` bővítés); 1845 (`NOT NULL` → `NULL`) és 1846 (index, `int` → `bigint`) hibánál a tábla változatlan; INPLACE + LOCK=NONE megy indexre, `NULL`-lazításra és PK-cserére, `int` → `bigint`-re és fulltextre 1846;
  - `docker compose run --rm ci`: zöld, 263 teszt (1056 assertion, előtte 197), 43 bats (előtte 31); a `compat` lépés a worktree-ben kimarad, helyette `bash scripts/ci-compat.sh`: a main (30c3585) a PR sémáján zöld (füstteszt, 197/197);
  - rossz példa helyben (`users.name` eldobása contract-migrációban): a contract utáni sémán 46/197 bukott, a próba piros; a PR saját tesztjei is pirosak lettek (a tesztséma a contract utáni);
  - e2e kétszer: minden átnevezési deploy és egy kiadásos rollback 0 hibás kéréssel; a backfill után 0 `NULL`; a contract előtti mentés hibája: `success` + `warning`, a `title` megmaradt; a contract után a határ 2.2.2, `rollback 2.2.1` → 3; túl korai contract halasztva; jelöletlen contract megtagadva (a már esedékes sem futott); 2.2.6-ban a halasztott lefutott, a határ 2.2.4 lett. A számok a `docs/deploy.md` 5. pontjában. A szimuláció le van bontva (`e2e.sh down`, ellenőrizve: nincs konténer, volume, hálózat, image).
- Nincs kipróbálva: valódi VPS és nagy tábla (INPLACE újraépítési idő), `Backfill` nagy bérlőn, a próba tagből épült előző kiadással, a 0.13 új horga (`ft-backup full`) a contract-lépés előtt.
- Megfigyelés: a második e2e-futásban a 0.12-es 10. eset (kézi rollback) 1-gyel visszaléptetett (két egymás utáni ready-ellenőrzés 3 s-os időtúllépéssel az edge-en át, 0 hibás kérés); az első futásban `success` volt. Közben a 0.13 szimulációja is futott ugyanazon a gépen; a két szimuláció ugyanazt a compose-projektet használta, ezt a 0.13 paraméterezte (`SIM_PROJECT`, `SIM_NET`). A 0.12-es `ft-deploy.bats` `! cmd` állításai hatástalanok (bash `set -e`); az új `contract.bats` a `refute` segédet használja.
- Következő: QA-review (#11), döntés a „két kiadás” értelmezéséről; a 0.13-mal való rebase (`e2e.sh`, a horog); a kiadási workflow vezesse a `release-manifest.json`-t; a régi bats-tagadások javítása.

### 2026-11-28, Claude (Claude Code), 0.13 QA-review javításai (PR #12)
- Javítva (a review pontjai szerint):
  1. csak a teljes mentés számít (`manifest.json` és `manifest.json.sig`): a megőrzés, a `latest` és a `list` a félkész mappát átugorja; a 24 óránál (`FT_BACKUP_INCOMPLETE_HOURS`) régebbi félkész mappát a `prune` törli, a frisset meghagyja; olvashatatlan manifestnél binlogot nem töröl;
  2. Ed25519-aláírás (OpenSSL az eszköz-image-ben): a mentés aláírja a manifestet és a binlog `.sha256` fájlokat (`FT_BACKUP_SIGNING_KEY_FILE`); a visszaállítás a nyilvános kulccsal (`FT_BACKUP_VERIFY_KEY_FILE`) ellenőriz, mielőtt bármit felhasználna, és a manifest azonosítója egyezik a mappáéval; új parancs: `ft-backup signing-keygen`;
  3. a bats-tesztek `! cmd` sorai (a teszt közepén hatástalanok voltak) `docker_not_called`, `run !` vagy `[ -z … ]` alakra cserélve, a 0.12 telepítő tesztjeiben is; `bats_require_minimum_version 1.5.0`;
  4. `ft-backup list`: elérhetetlen külső helynél 1 (eddig üres lista és 0); a `set -e` nem került be (indok a PR-ben);
  5. a manifest séma- és táblaneve csak `[A-Za-z0-9_]{1,64}` lehet, különben a próba megtagad;
  6. a binlog csak akkor számít feltöltöttnek, ha a `.zst.age`, a `.sha256` és a `.sha256.sig` is fent van; különben újra feltölti;
  - `compose.prod.yaml`: `--innodb-buffer-pool-size=${DB_INNODB_BUFFER_POOL_SIZE:-5G}`; a visszaállítási példány `${FT_RESTORE_BUFFER_POOL_SIZE:-1G}`.
- Kipróbálva:
  - bats: 75 eset zöld (44 a mentés-eszközé, ebből 12 új);
  - mutációs próba: a visszaállításba tett `stop` az éles projekten és a második install megtagadásakor tett `up` a régi tesztfájlokkal zöld maradt, az újakkal piros;
  - a szimulált VPS-en a teljes forgatókönyv-sor újra (`SIM_PROJECT=ft-backup-sim`), plusz új esetek: átírt `app_image` 3 (a gonosz image nem indult), más azonosító alatti aláírt mentés 3, félkész legújabb mappa mellett a `latest` a teljes mentést állítja vissza, a `prune` a régi félkészt törli; a megőrzés (401 → 20) és a próba (0, 91 s) a szintetikus manifestek aláírásával újrafuttatva; az éles MariaDB buffer poolja 5 GiB (lekérdezve);
  - a szimuláció lebontva; a helyi CI eredménye a PR-ben.
- Nincs kipróbálva: a visszaállítási példány 1 GiB-os buffer poolja (csak konfiguráció), aláírókulcs-csere, valódi VPS és S3.
- Következő: a tulajdonos átnézése; az első valódi próba a VPS-en.

### 2026-11-28, Claude (Claude Code), 0.13 mentés és visszaállítási próba
- Készült (részletek, számok: `docs/backup.md`):
  - `ops/backup/ft-backup` (bash, a 0.12 stílusában): `full` (Mariabackup-stream az éles konténerből, objektumtár-tükör és `tar`, `zstd` + `age` titkosítás feltöltés előtt, manifest sha256-tal, mérettel, binlog-pozícióval, image-digesttel, feltöltés `rclone`-nal a külső S3-ra, a manifest utoljára), `binlog` (5 percenként: `FLUSH BINARY LOGS`, a lezárt fájlok titkosítva, `.sha256`-tal), `prune` (7 napi / 4 heti / 12 havi, darabszám alapú; a már nem kellő binlog is), `restore <id|latest> [--until UTC|end]` (mindig külön `ft-restore-<név>` projektbe és `<bucket>-restore-<név>` bucketbe, az élesre megtagad), `drill` (latest + binlog, táblánkénti `COUNT(*)`, ellenőrző lekérdezések, ready, smoke, jelentés JSON-ban, törlés), `discard`, `keygen`; két zár (`backup.lock`, `restore.lock`); napló a deploy-napló formátumában (`backup.log`);
  - eszköz-image: `ops/backup/tools/Dockerfile` (`mariadb:12.3.3` + age 1.1.1 + jq + rclone 1.71.2) és a benne futó `ft-backup-tools`; `ops/backup/restore.override.yaml`; systemd-egységek (`ops/backup/systemd`, napi, 5 perces, havi);
  - `compose.prod.yaml`: binlog (`ROW`, `sync_binlog=1`, 7 nap); a telepítő alapértelmezett mentés-horga `ft-backup full`;
  - CI `deploy` lépés: shellcheck és bats az `ops/backup`-ra is (a dev image-be `jq` került);
  - `ops/deploy-sim`: második S3 (`backup-s3`) mint külső hely; `backup-e2e.sh` (forgatókönyvek, méretmérés); a szimuláció neve, hálózata és címkéi `SIM_PROJECT`/`SIM_NET` szerint (egy másik szál ugyanazt a szimulációt futtatta, ütköztünk).
- Döntés: Mariabackup, nem `mariadb-dump`: 1,38 GiB-on a dump visszatöltése 775 s, a fizikai visszaállítás 33 s (~23×); 25 GiB-ra ~4 óra helyett ~10 perc (becslés).
- Kipróbálva:
  - bats: 32 eset (`ops/backup/tests`) zöld a dev image-ben, a 31 telepítő-esettel együtt; shellcheck hibátlan;
  - a szimulált VPS-en (`SIM_PROJECT=ft-backup-sim`), egy teljes futás: mentés 4 író mellett (−31% írás alatta), visszaállítás a mentés pontjára (6 invariáns 0 hiba), az összes binloggal (`CHECKSUM TABLE` egyezik), PITR (50 törölt sor vissza, 20 későbbi nincs), sérült mentés 3 (checksum és age-hitelesítés), rossz kulcs 3, offline kulcs 0, elérhetetlen külső hely: mentés 1, deploy 3 és nem indul új szín, utána deploy 0 mentéssel; megőrzés 401 → 20, az elvárt listával egyezik; objektum visszajött (sha256); drill 0, 82 s;
  - méret: 1,38 GiB, 10,6 M sor: mentés 69 s, drill 125 s; a generálás a 128 MB-os alapértelmezett buffer pool miatt lelassult, 1,2 M eladásnál leállítottam;
  - a szimuláció konténerei, hálózatai, volume-jai és image-ei törölve (ellenőrizve); a helyi CI eredménye a PR-ben.
- Nincs kipróbálva: valódi S3-szolgáltató, valódi VPS, systemd/cron, riasztás, az átváltás kézi lépései (`docs/backup.md` 5. pont), 25 GiB (csak becslés), nagy objektumtár.
- Következő: a buffer pool beállítása a `compose.prod.yaml`-ban; az S3-szolgáltató és a külső hely kiválasztása; az első valódi próba a VPS-en (ez az első éles telepítés feltétele); riasztás; a 0.15 contract-lépése ugyanezt a horgot hívja (a másik szál szerint).

### 2026-11-28, Claude (Claude Code), 0.12 kék-zöld telepítő automatikus visszalépéssel
- Készült (részletek: `docs/deploy.md`):
  - `/health/live` és `/health/ready` (adatbázis, Redis, tároló, migrációk, sor), csak belső hálózatról vagy `X-Health-Token`-nel, különben 404; a válaszban csak `ok`/`fail`. `TrustProxies` a magánhálózatokra (`TRUSTED_PROXIES`), így az edge mögül is a valódi kliens címe látszik (a rate limit is ezt használja);
  - parancsok: `ft:migrate` (a függő migrációkat `pretend`-del elemzi, destruktív DDL-nél egyet sem futtat, kód 3), `ft:smoke`, `ft:queue:idle`;
  - image: prod entrypoint (config/route/view cache, migráció nélkül), OCI-címkék (`version`, `io.fountaintrade.min-upgrade-from`, a „kiadási manifest”); a dev image-ben shellcheck 0.11.0 és bats 1.13.0;
  - `compose.prod.yaml`: `blue`/`green` profil (`app`, `web`, `worker`, `scheduler`), `edge` (nginx 1.30.8, reload az átváltáshoz), hálózatok színenként;
  - `ops/deploy/ft-deploy` (bash): `install`, `deploy`, `rollback`, `status`; zár, állapotgép, JSON-soros napló, előellenőrzés, mentés-horog (`hooks/backup-mariadb.sh`), automatikus visszalépés, megszakadt futás helyreállítása; cosign és húzás kapcsolóval;
  - CI: új `deploy` job (shellcheck, bats), a `CI Gate` ötre vár; `docker/ci/run.sh deploy`;
  - `ops/deploy-sim/`: dind-alapú szimulált VPS, registry, S3, k6, `e2e.sh`.
- Javítva menet közben: a `prod` image build a 0.10 óta elbukott (a `wayfinder:generate` és a `package:discover` `.env` nélkül `production`-ként bootolt, és a `ProductionConfigurationGuard` megállította); a build-lépések most `APP_ENV=build`-del futnak. A web-nginx `fastcgi_connect_timeout 3s` (kiesett php-fpm esetén 30 s lógás helyett gyors 504).
- Kipróbálva:
  - PHP: 49 új teszt (`tests/Feature/Health`, `tests/Feature/Deploy`) MariaDB-n zöld; Pint, Larastan hibátlan;
  - bats: 31 eset zöld a dev image-ben; shellcheck hibátlan; actionlint hibátlan;
  - e2e kétszer végigfuttatva a B16-on; a második futás számai (`docs/deploy.md` 5. pont): v1→v2 forgalom alatt 916 kérés, 0 hibás; hibás ready (v3): visszalépés, 898 kérés, 0 hibás, mind a v2-n; megfigyelési ablakban elbukó v3: visszalépés, 753 kérésből 127 hibás (504/502), 33 eldobott iteráció; elbukó mentés: 3, semmi nem indult; destruktív migráció: 3-as kód a `ft:migrate`-ből, visszalépés, az oszlop megmaradt; régebbi és közbenső verziót átugró kiadás: 3; második install: 3; párhuzamos deploy és rollback: 4; kézi rollback forgalom alatt: 878 kérés, 0 hibás;
  - a szimuláció konténerei, hálózata, volume-jai és image-ei törölve (`e2e.sh down`, ellenőrizve).
  - `docker compose run --rm ci`: minden lépés zöld, 197 PHP-teszt (872 assertion; előtte 148), 31 bats-eset, kilépési kód 0. Az első futásban a `vp check` a `k6/traffic.js` formázását kifogásolta, `vp check --fix` után zöld. A GitHub első futásában a `deploy` job elbukott (126, a szkriptek futtatási joga Windowson nem került a gitbe; helyben a bind mount miatt nem jött elő); javítva `git update-index --chmod=+x`-szel, az eredmény a PR-ben.
- Nincs kipróbálva: valódi VPS, systemd, TLS, DNS, GHCR privát tokennel, cosign valódi aláírással, a mentés visszaállítása (0.13), objektumtár-pillanatkép, értesítés sikertelen telepítésnél, valódi sorfeladatok az átváltás körül.
- Következő: GHCR-kiadás workflow (tag, build, cosign, SBOM; `docs/deploy.md` 4. pont), 0.13 mentés és visszaállítási próba; a contract-migrációk (karbantartási móddal) módja; a wpcaregrid-eset leírása a tulajdonostól (26. pont 10.).

### 2026-11-28, Claude (Claude Code), 0.11 definition of done és elfogadási feltételek
- Készült: `docs/definition-of-done.md` (tervezet, Zsolt jóváhagyására vár): PR-szintű DoD (P1–P15), modul- és funkciószintű (F1–F9), szakasz- és kiadásszintű (R1–R7), az elfogadási feltétel formája (Adott / Amikor / Akkor, ellenőrzőlista; minta: 1.1 és a kasszacsilingelés), kivételek (csak Zsolt, a PR-ben és a naplóban rögzítve), és a terv 0–2. szakaszának „Kész, ha” elemeire javaslatok (a terv nem változott). Új `.github/pull_request_template.md` (eddig nem volt). Hivatkozás: `AGENTS.md` (egy sor), `ft-handoff`, `ft-testing`.
- Döntés kell (a PR-ben felsorolva): mi helyettesíti a staging-telepítést, amíg nincs staging; ki és mikor végzi a QA-review-t; mely ellenőrzések kerüljenek a CI-be (AI-hivatkozás, migráció oda-vissza, hiányzó fordítás); a 0.7 merge queue pótlása; feature flag a 0.14 előtt; a terheléses teszt küszöbe; a kasszacsilingelés jogosultsága.
- Kipróbálva: `docker compose run --rm -T boost boost:update --no-interaction`: 0; az `AGENTS.md` 31 518 bájt, a Boost-blokk nem változott; a `.claude/` és az `.agents/` nincs verziózva (`git check-ignore`, `git ls-files`), az `ft-*` linkek a `.ai/skills`-re mutatnak, és a link mögött a frissített skill van. `docker compose run --rm ci`: minden lépés zöld, 148 teszt (757 assertion), kilépési kód 0. A GitHub-futás eredménye a PR-ben.
- Nincs kipróbálva: a PR-sablon megjelenése a GitHubon (új PR nyitásakor tölti be), és a benne lévő relatív DoD-link.
- Következő: Zsolt jóváhagyása vagy módosításai; utána a javasolt CI-ellenőrzések és a terv „Kész, ha” pontosítása külön PR-ekben.

### 2026-11-28, Claude (Claude Code), 0.10 biztonsági alapok
- Készült (részletek és minták: `ft-security` skill):
  - naplószűrő: `app/Logging` (tap minden csatornán; érzékeny kulcsok, kulcs–érték párok, Bearer, JWT, jelszó-hash, URL-jelszó, a környezeti titkok értéke; a kivétel kitakart üzenettel és trace-szel);
  - hibakezelő: `ConcealInternalErrors`, `ErrorReference`, `ExceptionReportContext` (`app/Exceptions`). Élesben az 5xx válasz általános, fordított üzenet és hivatkozási azonosító (JSON, HTML, Inertia); az azonosító a naplóban is szerepel. Az 5xx `HttpException` is naplózódik. Bővített `dontFlash`. Új fájlok: `lang/en.json`, `lang/hu.json`, `resources/views/errors/server.blade.php`;
  - `ProductionConfigurationGuard`: `production` alatt `APP_DEBUG=true` vagy nem biztonságos süti esetén nem indul az alkalmazás;
  - `AddSecurityHeaders`: nonce-os CSP, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, COOP, HSTS csak HTTPS-en; az inline script nonce-ot kap; a Vite dev szerver csak `public/hot` esetén kerül a CSP-be;
  - `SameSite=Lax` munkamenet-süti (először Strict volt, lásd lent); a boot-ellenőrzés a `none`-t tiltja;
  - `RateLimitServiceProvider`: `login` (e-mail+IP és IP), `two-factor`, `passkeys`, `password-reset`, `registration`, `api`, `pos-pin`; a Fortify jelszó- és regisztrációs útvonalaira a `then:` tesz limitert;
  - `SourceHygieneTest`: tiltja a `dd`/`dump`/`ray`/`var_dump` hívást, az `env()`-et a `config/`-on kívül és a `->getMessage()`-et a HTTP-rétegben.
- Javítva menet közben: az nginx 502-t adott („upstream sent too big header”), mert a `Link` preload-fejléc, a CSP és a sütik együtt 5 KB fölé mentek. Ezért `fastcgi_buffer_size 32k`. A `docker/nginx/default.conf` saját `X-Frame-Options: SAMEORIGIN`-je ütközött az alkalmazáséval, kikerült; a `nosniff` a `/build/` alatt maradt.
- Kipróbálva:
  - `docker compose run --rm ci`: minden lépés zöld; a Lax-váltás után 148 teszt (757 assertion), ebből 63 új (előtte 85);
  - Boost (`docker compose run --rm -T boost boost:update --no-interaction`): az `AGENTS.md` nem változott (31 336 bájt), a `.claude/` és az `.agents/` nincs verziózva (`git check-ignore`), a skill-link a `.ai/skills/ft-security`-re mutat;
  - böngészőben (T3 preview, Chromium), a kész builddel (`npm run build`), a worktree stackjén:
    - a belépés, a regisztráció, a dashboard és a profil-, megjelenés- és biztonsági beállítás betöltődik, a Vue és az Inertia működik;
    - a dark mód váltása, a Reka-legördülő, a 2FA bekapcsolása és a QR-kód (`v-html` SVG) megjelenik;
    - `securitypolicyviolation` esemény és CSP-hiba a konzolon nem volt.
- **SameSite: előbb Strict, majd döntés alapján Lax.**
  - Strict mellett, kipróbálva: más oldalról (127.0.0.1 → localhost) kattintott e-mail-megerősítő link a `/login`-ra vitt, belépés után a `/dashboard`-ra, a cím nem lett megerősítve. A válasz új munkamenet-sütit adott, ezért a belépett felhasználó is kilépett.
  - Döntés (2026-11-28, a tulajdonos jóváhagyásával, egy másik T3-szálból közvetítve): a munkamenet-süti `Lax`, a CSRF token marad. A Strict a fizetési (Stripe/PayPal) és az OAuth-visszatérést is várhatóan eltörné.
  - Lax mellett ugyanezzel a módszerrel, kipróbálva:
    - (1) belépett felhasználó a más oldalról kattintott linkkel megerősít, és belépve marad (utána a `/settings/profile` betölt);
    - (2) kilépett felhasználó a linkről a `/login`-ra jut, belépés után `/dashboard?verified=1`, a cím megerősítve;
    - (3) a más oldalról kattintott jelszó-visszaállító link működik, az új jelszóval a belépés sikeres.
  - A boot-ellenőrzés `production` alatt csak `lax` vagy `strict` értéket enged. A terv 4. pontja és az `ft-security` skill frissítve.
- Nincs kipróbálva:
  - CSP a Vite dev szerverrel böngészőben: a dev szerver CORS-hibát adott (az `Access-Control-Allow-Origin` a dev szerver saját címe volt, nem az alkalmazásé), így az oldal nem töltött be; CSP-sértés nem volt a konzolon. A fejléc tartalma (`curl`) és a teszt rendben;
  - HSTS valódi HTTPS mögött és a proxy (`TrustProxies`) beállítása;
  - a Redis-alapú limiter élesben (tesztben `array`);
  - a passkey-folyamatok böngészőben;
  - a `loadtest/docker/nginx.conf` pufferje (ott nem módosítottam).
- Következő: a Vite dev szerver CORS-beállítása a worktree-portokkal; az 1. szakaszban a bérlői kulcs az `api` limiterhez.

### 2026-11-28, Claude (Claude Code), 0.9 terheléses teszt: terv és első mérés
- Készült: `docs/load-test.md` (cél, feltevések, egyidejűség, forgatókönyvek, eredmények, hosting-javaslat, S3-szempontok, nyitott kérdések). `loadtest/` mappa, `LoadTest\` névtérrel, csak az `autoload-dev`-ben:
  - eldobható séma (`lt_` táblák, minden index `tenant_id`-vel kezdődik);
  - `loadtest:generate` (MariaDB szekvencia-motor, `INSERT … SELECT`, időrendben) és `loadtest:size`;
  - mérő végpontok: POS-eladás sorzárral, vonalkódos és névkeresés, eladáslista, napi és havi riport.
- A végpontok csak `APP_ENV=loadtest` alatt regisztrálódnak (`AppServiceProvider`, `class_exists`-szel). A parancsok csak `loadtest` nevű adatbázison futnak (`LoadTestGuard`). A `.dockerignore` kizárja a `loadtest/`-et a production image-ből; kipróbálva: a `prod` image-ben nincs `loadtest` mappa, és `class_exists` hamis.
- Futtatókörnyezet: külön `ft-loadtest` compose-projekt (`loadtest/compose.yaml`, a `prod` image-re épülő `loadtest/Dockerfile`), szintek a `loadtest/tiers/*.env` fájlokban (közös `cpuset`, konténerenkénti `mem_limit`), k6 `grafana/k6:1.8.3` (`loadtest/k6/pos.js`: smoke, warmup, baseline, peak, stress), futtató: `loadtest/run.sh` (build, generate, measure, down; korlát-ellenőrzés, `docker stats` mintavétel, MariaDB-állapot). 8 új teszt (`LoadTest` tesztkészlet, ~2,5 s; egyszer generál, tesztenként tranzakciót görget vissza).
- Mérés a B16-on (laptop, i7-1165G7, 4 mag / 8 szál; **becslés, nem VPS-mérés**), a teljes 500 bérlős, 365 napos adaton. Az adat 215 millió sor, 25,3 GiB (volume 27 GB), a generálás 86 perc volt.
  - 4c/8g: legfeljebb 168 kérés/s, p95 164 ms 140 kérés/s-nál.
  - 6c/12g: legfeljebb 187 kérés/s, p95 104 ms 140 kérés/s-nál.
  - A 280 kérés/s-os szigorú csúcsot egyik szint sem bírta (p95 2–2,4 s, 32–39% elmaradt).
  - Szűk keresztmetszet a CPU (~55% PHP, ~45% MariaDB); a legdrágább kérés a nagy bérlők havi riportja. A buffer pool találati aránya 99,97% volt, holtpont nem volt.
  - Javaslat: élesre 6 vCPU / 12 GB, a pilotra és a stagingre 4 vCPU / 8 GB; külön adatbázisgép az induláshoz még nem kell (feltételei a dokumentumban).
- Mérés közben javítva: a k6 korlátlan egyidejűsége miatt kifogyott az nginx `worker_connections`; a FastCGI keepalive lekötötte a statikus php-fpm workereket (10 s-os akadások). Az első két 4c/8g-futás eredményét ezért elvetettem.
- Kipróbálva:
  - `docker compose run --rm test php artisan test --testsuite=LoadTest`: 8 zöld.
  - `docker compose run --rm ci` a rebase után: az eredmény a PR-ben.
  - Mindkét szinten a `run.sh measure` teljes sorozata, a korlátok ellenőrzése (`docker inspect`, `nproc`, `cpuset.cpus.effective`, `memory.max`, `docker stats`), OOM nem volt.
  - A mérés után `run.sh down`: az `ft-loadtest` konténerei, hálózata és volume-a törölve, a két épített image is törölve. A nyers eredmények csak helyben vannak (`loadtest/results/`, nincs verziózva).
- Nincs kipróbálva vagy mérve: valódi Contabo VPS; feed-generálás, marketplace-szinkron, sor, ütemező, Redis, belépés és jogosultság, Eloquent és globális scope, mentés futás közben; az S3-szolgáltatók (fiók nélkül nem mérhető, csak a szempontok vannak leírva). A `warmup` hideg buffer poollal futott, nem értékeltem.
- Következő: a mérés megismétlése a Contabo VPS-en; a riportok előre összesített táblája (Reports/POS); FrankenPHP/Octane összehasonlítás ugyanezen a mérésen; a cél-válaszidők jóváhagyása (a dokumentum 8. pontja).

### 2026-11-28, Claude (Claude Code), saját kiszolgálású Instrument Sans
- Előzmény: a `main` CI 12-es futásában (run 46085648815) a `frontend` job `ConnectTimeoutError`-ral bukott, mert a `vite.config.ts` `bunny('Instrument Sans')` hívása a build közben a `fonts.bunny.net`-ről töltött.
- Ellenőrizve (lefuttatva): a `laravel-vite-plugin` 3.2.1 `buildStart`-ja a `bunny` szolgáltatónál `fetch`-csel letölti a CSS-t és a fontfájlokat a `node_modules/.cache/laravel-vite-plugin/fonts` alá (üres gyorsítótárral 7 fájl: 1 CSS, 3 woff2, 3 woff), és a `public/build/assets` alá másolja; futásidőben a HTML (`/login`) csak a saját hostra mutatott (preload a saját woff2-kre, preconnect és külső link nem volt). Hálózat nélküli konténerben (`docker run --network none`, üres gyorsítótárral) a build `getaddrinfo EAI_AGAIN fonts.bunny.net` hibával 1-gyel leállt. A bunny-s változat csak a `latin` subsetet töltötte le, így az `ő`, `ű` (latin-ext) tartalék fonttal jelent meg.
- Készült: `@fontsource/instrument-sans` 5.3.0 (pontos verzió, OFL-1.1, a csomag `LICENSE`-a és a lock `license` mezője szerint), `resources/css/app.css`: a `400.css`, `500.css`, `600.css` importja (csak `latin` és `latin-ext`, `unicode-range`-dzsel); a `bunny()` hívás és a `@fonts` direktíva kikerült; a `--font-sans` változatlan.
- Kipróbálva: hálózat nélküli build üres gyorsítótárral: 0; a `public/build/assets` alatt 6 woff2 és 6 woff (latin, latin-ext × 400, 500, 600); a generált CSS-ben és a `/login`, `/` HTML-ben nincs külső fontdomain (a CSS egyetlen URL-je a Tailwind licenckommentje); a woff2 HTTP 200, `font/woff2`; `docker compose run --rm ci`: minden lépés zöld, 77 teszt (235 assertion).
- Nincs kipróbálva: böngészőben a megjelenés; a font preloadja megszűnt (a `@fonts` adta), ennek hatása nincs mérve.
- Következő: a PR CI-ja, majd beolvasztás a tulajdonos által.

### 2026-11-28, Claude (Claude Code), worktree-setup: státuszfájl, napló, `worktree-wait`
- Előzmény: a T3 projekt-szkriptként (`runOnWorktreeCreate`) futtatja a `scripts\worktree-setup.ps1`-et, de a szállal párhuzamosan (a munkamenet elején nincs `vendor`, üres az `APP_KEY`), és a kimenetét, kilépési kódját az ügynök nem látja. A Claude Code a munkamenet indulásakor a fő példány skilljeit tölti be, a menet közben létrejövő worktree-skilleket nem.
- Készült: a `worktree-setup.sh` a teljes kimenetét a `storage/logs/worktree-setup.log`-ba is írja (`tee`, a szkript önmagát hívja egy belső környezeti változóval), az eredményt a `storage/worktree-setup.status`-ba (`running`, `ok`, `failed <kód>`, UTC időbélyeggel; megszakításnál `failed 130`). `.gitignore`: `/storage/worktree-setup.status*` (a napló a `storage/logs/.gitignore` alá esik). Új `scripts/worktree-wait.sh` (és `.ps1`): 2 s-onként olvassa a státuszt, `ok` → 0, `failed` → 1 a napló utolsó 40 sorával, időkorlát (alapból 600 s, `--timeout`) → 1, ha 60 s alatt sincs státuszfájl → 1. Dokumentáció: `docs/t3-code.md` („A setup megvárása”, a skill-korlát pontosítva), `AGENTS.md`, `ft-handoff`, README.
- Kipróbálva (ideiglenes `C:\work\wt-probe2` worktree a saját ágból, utána teardown, `git worktree remove`, az ág törölve): a `.ps1`-en át a setup 0-val lefutott, a státusz `running`, majd `ok`; a napló létrejött (27 KB, a `==>` szakaszokkal); a futás közben indított `worktree-wait.ps1` ~68 s-ot várt, `ok`, kilépési kód 0. Hibaág (`COMPOSE_FILE=does-not-exist.yaml`): a setup 1, státusz `failed 1`, a `worktree-wait` 1-gyel lépett ki és kiírta a napló végét (a `docker compose` hibaüzenetével). `running` státusz `--timeout 4`-gyel: 1. Hiányzó státuszfájl: ~60 s után 1. A setup előtt indított `worktree-wait` (státuszfájl nélkül) megvárta a később indított setupot: 0. Hibás kapcsoló: 64. `git status` végig tiszta. `shellcheck` 0.11.0 a három `.sh`-n: hibátlan. A fő példányban `docker compose run --rm ci`: minden lépés zöld, 77 teszt (235 assertion), kilépési kód 0.
- Takarítás: a `probe-0.8-setup` worktree-ben a teardown leállította az `ft-probe-0-8-setup` projektet (konténerek, volume-ok törölve); `docker compose ls -a` szerint más `ft-probe-*` projekt nem futott. A T3 worktree-ket és ágakat nem töröltem.
- Nincs kipróbálva: a módosított szkript a T3 projekt-szkriptjeként és T3 által létrehozott worktree-ben; valódi T3-szál, amely első lépésként a `worktree-wait`-et futtatja; Linuxon és macOS-en.
- Következő: egy T3-szál próbája a `worktree-wait`-tel; 0.7 (CODEOWNERS), majd az 1. szakasz Core-feladatai.

### 2026-11-28, Claude (Claude Code), 0.8 worktree-előkészítés a T3 Code-hoz
- Előzmény: a T3 két próbája (`probe/0.8-claude`, `probe/0.8-codex`) hat hiányt talált: nem ASCII worktree-útvonal, hiányzó `.env` (production, `sqlite`, 48 tesztfigyelmeztetés), ütköző portok és projektnév (az MCP nem csatlakozhat), a `boost` portot foglaló függőségei és üres `node_modules` mellett a `boost.json` módosítása, hiányzó `.claude/skills` és `.agents/skills`, a Codex 32 KiB-os `AGENTS.md`-határa.
- Készült: `scripts/worktree-setup.sh` (és `.ps1` hívó, amely a Git Bash-t a `git --exec-path`-ból keresi meg): `.env` a példából, worktree-ben egyedi `COMPOSE_PROJECT_NAME` (`ft-<ág-slug>`) és portblokk (`20000 + 10 × slot`, a slot a projektnév `cksum`-ja; foglalt, Windows által kizárt vagy más worktree `.env`-jében lévő port esetén a következő slot), `composer install`, `APP_KEY`, `npm ci`, `boost:update`, és hiba, ha a generálás verziózott fájlt módosított; `--up`: `npm run build`, `up -d app web`, `migrate`. `scripts/worktree-teardown.sh` (és `.ps1`): csak `ft-*` projektre és nem a fő példányban, `down --volumes --remove-orphans` minden profillal. `compose.yaml`: a `boost` függőség nélkül és `APP_ENV=local`-lal fut; a `test` entrypointja `.env` hiányában a példából létrehozza (a figyelmeztetést a phpdotenv elnyomott `file_get_contents`-e adta, amit csak a Collision-nyomtató jelez). A napló az `AGENTS.md`-ből a `docs/handoff-log.md`-be került (a bejegyzések változatlanok); az `AGENTS.md`, a `CLAUDE.md` és az `ft-handoff` erre mutat. `.codex/config.toml`: `project_doc_max_bytes = 65536`. `docs/t3-code.md`, README-szakasz.
- Méret: a gyökér `AGENTS.md` 47 127 bájtról 30 878 bájtra csökkent (a Boost-blokkal együtt, `wc -c`), a 32 768 bájtos határ alatt.
- Codex-kulcs: `project_doc_max_bytes`, felső szintű kulcs, alapértéke 32 KiB, a Codex dokumentációja (`developers.openai.com/codex/guides/agents-md`) szerint az `AGENTS.md`-lánc együttes méretére vonatkozik; projekt-szintű `.codex/config.toml`-ot csak megbízható projektben olvas. Kipróbálva a `codex-cli 0.172.0` `codex debug prompt-input` parancsával (a modellnek átadott bemenet, modellhívás nélkül): a régi, 47 KB-os `AGENTS.md` 32 KiB-nál, egy régi naplóbejegyzés közepén levágódott; a kulccsal a projekt `.codex/config.toml`-jában (a fő példány megbízható) a teljes fájl bekerült; a nem megbízható `C:\work\wt-probe` worktree-ben a projekt-beállítás nélkül is a teljes, 30 878 bájtos `AGENTS.md` bekerült (a záró Boost-címkéig).
- Kipróbálva (ideiglenes `C:\work\wt-probe` worktree a `feat/worktree-setup`-ból, utána teardown, `git worktree remove`, az ág törölve): a szkript a `.ps1`-en át 0-val lefutott; `.env`: `COMPOSE_PROJECT_NAME=ft-probe-wt-setup`, portok 22710–22715, `APP_URL=http://localhost:22710`, `APP_KEY` beállítva; `.claude/skills` és `.agents/skills` 15-15 skill (benne `inertia-vue-development`, a 8 `ft-*` szimbolikus link); `git diff --exit-code` 0, `git status` üres. Második futás bash-ből: „already configured”, a `.env` bájtra azonos, munkafa tiszta. Hibaág: az `AGENTS.md` Boost-blokkjának kézi módosítása után a szkript 1-gyel állt le és kiírta: `AGENTS.md`. `docker compose run --rm test`: 77 teszt (235 assertion), figyelmeztetés nélkül; `.env` nélkül is (a `.env` félretéve, `-p ft-probe-wt-setup`): 77 teszt, figyelmeztetés nélkül, a `.env` a példából jött létre; `.env` nélkül `test php artisan test --filter=RegistrationTest`: 2 passed (a javítás előtt ugyanez „2 warnings”). `--up` a futó fő stack mellett: a worktree `web` a 22710-en, MariaDB 22711, RustFS 22713/22714; `/up` és `/login` HTTP 200, a fő példány `/up` közben is 200; a migráció lefutott. Boost MCP a `.mcp.json` parancsával a worktree-ből, stdio-n: `initialize` („Laravel Boost”, 2025-06-18), `tools/list` (9 eszköz), `database-connections` → `mariadb`, `get-absolute-url` → `http://localhost:22710`, `database-query` `@@hostname` → `8053cca16a06`, ami a `ft-probe-wt-setup-mariadb-1` konténer (a fő példányé `4c68ea29d17c`). Teardown: 0, nem maradt `ft-probe*` konténer vagy volume; a fő példányban futtatva 1-gyel megtagadta, a fő konténerek futnak. `shellcheck` 0.11.0 a két `.sh`-n: hibátlan. A fő példányban `docker compose run --rm ci`: minden lépés zöld, 77 teszt (235 assertion), kilépési kód 0.
- Nincs kipróbálva: a szkript futtatása a T3 projekt-szkriptjeként és T3 által létrehozott (nem ASCII útvonalú) worktree-ben; futó Claude Code vagy Codex munkamenet a worktree-ben a generált skillekkel és az MCP-vel (csak a `codex debug prompt-input` és a kézi stdio-próba); Linuxon és macOS-en (`ss`, BSD `netstat`); a portkiosztás tényleges ütközése (a blokk szabad volt, a következő slotra lépés nem futott).
- Következő: a T3 projekt-szkript beállítása (`powershell -NoProfile -ExecutionPolicy Bypass -File scripts\worktree-setup.ps1`), egy valódi T3-szál próbája vele; 0.7 (CODEOWNERS), majd az 1. szakasz Core-feladatai.

### 2026-11-27, Claude (Claude Code), 0.4 Laravel Boost és a 8 alap `ft-*` skill
- Készült: a terv átvéve a tárba (`docs/fountaintrade-plan.md`, változatlanul; a git blob-hash egyezik a `stock-manager-app` `docs/fountaintrade-2-plan` ágán lévővel), az `AGENTS.md` és a README erre hivatkozik. `laravel/boost` 2.10.4 dev-függőségként (vele `laravel/mcp` és `laravel/roster`). `boost.json` (ügynökök: `claude_code`, `codex`; `cloud`, `sail`, `nightwatch` kikapcsolva), `config/boost.php` (a Claude Code irányelvei is az `AGENTS.md`-be mennek, a `deployments` irányelv kizárva), `compose.yaml` `boost` szolgáltatás (`tools` profil, a `BOOST_*_EXECUTABLE_PATH` változókkal a Docker-parancsokra), `.ai/guidelines/fountaintrade.md` és `.ai/guidelines/phpunit/core.md` (a Boost PHPUnit-irányelve Docker-parancsokkal). A 8 skill: `.ai/skills/ft-module-scaffold`, `ft-module-boundaries`, `ft-tenancy` (tervezett szabály, a bérlőkezelés nincs kész), `ft-migrations`, `ft-i18n`, `ft-security`, `ft-testing`, `ft-handoff`; a tervből és a mostani kódból írva, külső forrás nélkül. `.gitignore`: a `boost.json`, a `.mcp.json` és a `.codex/config.toml` verziózott, a `.claude/` és az `.agents/` generált marad. `vite.config.ts`: a formázó nem nézi a `boost.json`, `.mcp.json`, `.codex/` fájlokat (a Boost írja őket).
- A Boost által generált fájlok: az `AGENTS.md` végi irányelv-blokk (12 irányelv, a saját tartalom előtte változatlan; a `CLAUDE.md` nem változott), `.claude/skills/` és `.agents/skills/` (15 skill: 7 beépített másolatként, a 8 `ft-*` relatív szimbolikus linkként a `.ai/skills/`-re), `.mcp.json` és `.codex/config.toml` (`docker compose exec -T app php artisan boost:mcp`), `boost.json` `skills` lista.
- Kipróbálva: `docker compose run --rm boost boost:install --guidelines --skills --mcp --no-interaction` (kilépési kód 0; Claude Code és Codex: irányelvek, skillek, MCP ✓); `docker compose run --rm boost` (`boost:update`) kétszer egymás után: az `AGENTS.md` bájtra azonos maradt. Hibát találtam és javítottam: a Boost az első szó szerinti nyitó címkétől cserél, ezért a prózában szereplő címke miatt az első futás a saját szöveg egy részét felülírta volna (a mentésből visszaállítva, a szabály az `AGENTS.md` „Laravel Boost” szakaszában). A szimbolikus linkek Windowsból (PowerShell `Get-Item`: `SymbolicLink`, `..\..\.ai\skills\...`) és Git Bashből is olvashatók. MCP: a `.mcp.json` parancsával stdio-n `initialize` (szerver: „Laravel Boost”, protokoll 2025-06-18), `tools/list` (9 eszköz: `browser-logs`, `database-connections`, `database-query`, `database-schema`, `get-absolute-url`, `last-error`, `read-log-entries`, `record-rule`, `search-docs`), `tools/call` `database-connections` (alapértelmezett: `mariadb`) és `database-schema` (`users` tábla a MariaDB-ből) válaszolt. `docker compose exec -T app php artisan boost:list-skills`: 15 skill, a 8 `ft-*` `local` forrással. `docker compose run --rm ci`: minden lépés zöld, 77 teszt (235 assertion), kilépési kód 0. GitHub Actions a PR #2-n (self-hosted runner, `40a04cd`): `lint`, `static`, `tests`, `frontend` és `CI Gate` zöld (https://github.com/zsoltacsai/fountaintrade/actions/runs/46078491125). Claude Code (T3 Code-ban, a tár gyökeréből): a munkamenet betöltötte a `.claude/skills` 15 skilljét (a 8 `ft-*` is látszik) és a `.mcp.json` `laravel-boost` szerverét; a `database-connections` eszköz Claude Code-ból hívva `mariadb` alapértelmezést adott.
- Nincs kipróbálva: futó Codex munkamenet a skillek és az MCP betöltésével (a T3 Code beállítása a 0.8 feladat). A Codex skill-betöltését (`.agents/skills`, a szimbolikus linkek követése, a `.codex/config.toml` csak megbízható projektben) a Codex dokumentációja alapján írtam le. A `search-docs` MCP-eszköz külső szolgáltatást hív, nem próbáltam.
- Nyitott: a PR #1 (`docs/ci-runner-handover`) is az „Átadási napló” elejére ír; a második beolvasztásnál rebase-szel, mindkét bejegyzés megtartásával oldható.
- Következő: 0.7 (CODEOWNERS, merge queue), 0.8 (T3 Code: szálak, worktree-k, a skillek betöltésének ellenőrzése mindkét szolgáltatóval), majd az 1. szakasz Core-feladatai; a szakmai skillek (`ft-money` stb.) az adott hullám előtt.

### 2026-11-27, Claude (Claude Code), GitHub-tár, Dockeres runner, első CI-futás, a `main` védelme
- Készült: `origin` = `https://github.com/zsoltacsai/fountaintrade` (privát), a `main` feltöltve. `ops/ci-runner/`: saját image a hivatalos `ghcr.io/actions/actions-runner:2.338.2`-re (a hivatalos image-ben nincs Compose bővítmény, ezért `docker/compose-bin:v5.7.1`-ből bekerül; a `runner` felhasználó, uid 1001, kikerült a `sudo` és a `docker` csoportból, a jelszó nélküli `sudo` szabály törölve); `entrypoint.sh` (`register`, `unregister`, `run`; a regisztráció adatai a `state` volume-ban, a token csak `RUNNER_TOKEN` környezeti változóból, a `config.sh` felé `ACTIONS_RUNNER_INPUT_TOKEN`-ként); `compose.yaml` (`runner` + `docker:29.9.3-dind` privilegizált sidecar, `DOCKER_HOST=tcp://docker:2376` TLS-sel, a kliens-tanúsítvány a runnerben csak olvasható, a CA kulcsa nem látszik; a `work` volume mindkét konténerben a `/runner/work` útvonalon, így a workflow bind mountjai a dind-ben is a checkoutra mutatnak; dind cím-tartomány `10.231.0.0/16`; `restart: unless-stopped`, naplóforgatás 10 MB × 3); `hooks/job-started.sh`: minden job előtt `busybox:1.37.0`-val visszaállítja a munkamappa tulajdonosát a runnerre (a dind konténerei rootként írnak bele, ezt a checkout nem tudná törölni). `docs/ci-runner.md` újraírva (felépítés, izoláció, indítás, leállítás, frissítés, token-megújítás, eltávolítás), README CI-szakasz frissítve.
- A `main` védelme (klasszikus branch protection, `gh api -X PUT .../branches/main/protection`): kötelező állapot-ellenőrzés `CI Gate` (`app_id` 15368, GitHub Actions), `strict: true` (a PR-nek naprakésznek kell lennie a `main`-nel); PR kötelező, 0 jóváhagyással; `enforce_admins: true`; force push és törlés tiltva. Merge queue személyes fiók tárában nem érhető el, nincs beállítva.
- Kipróbálva: a runner regisztrált és online (`b16-docker-1`, címkék: `self-hosted`, `Linux`, `X64`, `fountaintrade`); a runner konténerből `docker version` a dind-et éri el TLS-sel (kliens 29.9.2, szerver 29.9.3), a runnernek nincs `sudo`-ja, nem privilegizált, a gazdagép Docker-socketje nincs benne; a dind konténerbe bind mounttal csatolt `/runner/work` alkönyvtárat a dind konténere látja, a rootként írt fájlt a hook a runnerre állította. A két konténer újralétrehozása (`docker compose up -d` a naplóbeállítás után) után a runner a mentett regisztrációval újra online lett. GitHub Actions: <https://github.com/zsoltacsai/fountaintrade/actions/runs/46074374513> (`46e3546`) és <https://github.com/zsoltacsai/fountaintrade/actions/runs/46075756476> (`dc0b37d`): mindkettőben `lint`, `static`, `tests` (77 teszt, 235 assertion), `frontend` és `CI Gate` `success`; a jobok előtt a hook lefutott; a futás után a dind-ben nem maradt konténer, volume vagy `ft-ci-*` hálózat, csak a `mariadb`, `rustfs` és `busybox` image. `vp check` helyben hibátlan, `shellcheck` 0.11.0 a két szkripten hibátlan. A védelem beállítását a GitHub API visszaigazolta.
- Nincs kipróbálva: hogy a GitHub ténylegesen elutasítja-e a közvetlen pusht a `main`-re (szándékosan nem próbáltam); a runner önfrissítése a konténerben; a Docker Desktop újraindítása utáni automatikus indulás; az `unregister` parancs; hosszabb távon a dind lemezfoglalása (a takarítás kézi, lásd `docs/ci-runner.md`). A terv (`fountaintrade-plan.md`) a `stock-manager-app` tárban van, ebben a munkamenetben nem olvastam.
- Következő: ennek a PR-nek a beolvasztása (az első PR a védett `main`-re); utána az 1. szakasz Core-feladatai, PR-enként.

### 2026-11-27, Claude (Claude Code), 0.6 CI
- Készült: `phpat/phpat` 0.12.5 (PHPStan-bővítmény, a Larastannal együtt fut; `phpstan.neon`: `extension.neon`, `show_rule_names`, a `Tests\Architecture\ModuleBoundaries` `phpat.test` szolgáltatásként). Három szabály: modulból más modulnak csak a `Contracts`/`Events` névtere használható (modulonként, a `modules/*` mappákból felderítve); az `App` és `Database` réteg modulból csak `Contracts`/`Events`-et használhat; modul nem hivatkozhat az `App\Http` alá. `tests/Unit/Architecture/ModulePackageConventionTest.php`: minden modul a `FountainTrade\<mappanév>\` névteret tölti a `src/`-ből, nincs `autoload-dev` és `extra.laravel`, a tesztnévtér a gyökér `autoload-dev` alatt van.
- Helyi CI: `docker compose run --rm ci` (`ci` szolgáltatás a `ci` profilban, a `test` szolgáltatás beállításaival; a `mariadb-test` és a `rustfs-test` profilja `["test", "ci"]`), lépései a `docker/ci/run.sh`-ban: `lint` (`.env` a példából, ha nincs; `composer validate --strict`, `composer install`, `pint --test`), `static` (Larastan + phpat), `tests` (teljes PHPUnit MariaDB-n és RustFS-en), `frontend` (`npm ci`, `npm run build`, `npm run check`, `npm run types:check`), `all`. Az `x-app` image-neve felülírható (`APP_IMAGE`, alapból `fountaintrade-app:dev`).
- `vite.config.ts`: a Vite+ formázó (`vp check`) nem nézi a Markdown-, compose-, `pint.json` és `modules/` fájlokat (korábban 7 fájlon hibázott, és a táblázatokat, YAML-t átírta volna).
- `.github/workflows/ci.yml`: `pull_request` és `push` a `main`-re, `permissions: contents: read`, PR-enkénti `concurrency` (PR-nál megszakítja a régit), `runs-on: [self-hosted, linux, fountaintrade]`, `actions/checkout@v6` `persist-credentials: false`-szal; jobok: `lint`, `static`, `tests`, `frontend` (mindegyik a `docker compose ... run --rm ci <lépés>`-t hívja, egyedi `COMPOSE_PROJECT_NAME`-mel és image-taggel, `if: always()` takarítással: `down --volumes --remove-orphans` és az image törlése) és a `CI Gate`. `.github/actionlint.yaml`: a `fountaintrade` címke. `docs/ci-runner.md`: a runner tervezett beállítása.
- Kipróbálva: `docker compose run --rm ci` a munkapéldányban: minden lépés zöld, 77 teszt (235 assertion), kilépési kód 0. Friss klónban (`.env` nélkül, egyedi projektnévvel és image-taggel) a négy job parancsa egymás után, a workflow-val azonos módon: mind 0, 77 teszt, takarítás után nem maradt `ft-ci-*` konténer, volume vagy `:ci-` image. Az első ilyen futásban `.env` nélkül a `php artisan test` 48 tesztnél `file_get_contents(/var/www/html/.env)` figyelmeztetést írt ki (a PHPUnit eredménye ettől OK maradt, a kilépési kód 0 volt), ezért a `run.sh` létrehozza a `.env`-et a példából. Szándékos szabálysértések (ideiglenes `modules/Probe` modul és két osztály, utána törölve, nincs commitolva): mindhárom szabály hibát adott (`[ERROR] Found 6 errors`, kilépési kód 1), az engedett `Contracts`-hivatkozásra nem jött hiba. Pint-hiba esetén a `ci lint` kilépési kódja 1, ismeretlen lépésnél 64. A `CI Gate` szkriptje helyben, bashben: csupa `success` esetén 0, `failure`, `skipped` vagy `cancelled` esetén 1. `actionlint` 1.7.12 (`rhysd/actionlint:1.7.12`, shellcheck 0.11.0-val): 0 hiba; a `.github/actionlint.yaml` nélkül a `fountaintrade` címkére hibát ad. A `run.sh`-ra külön a shellcheck sem jelzett hibát.
- Nem készült vagy nincs kipróbálva: a workflow **GitHubon nem futott** (nincs GitHub-tár és runner); az `actions/checkout@v6` és a self-hosted környezet viselkedése (rootless Docker, munkamappa-takarítás) nincs kipróbálva; branch protection nincs. A terv (`fountaintrade-plan.md`) ebben a munkamenetben nem volt elérhető (nincs remote), a feladatleírás alapján dolgoztam.
- Következő: GitHub-tár (privát) és a runner beállítása a `docs/ci-runner.md` szerint, első futás, majd a `main` védelme a `CI Gate`-tel; utána az 1. szakasz Core-feladatai.

### 2026-11-27, Claude (Claude Code), objektumtár: MinIO helyett RustFS, éles S3
- Döntés (a tulajdonosé): a MinIO kiesik; helyben és tesztben RustFS, élesben szolgáltatott S3 (Contabo, Hetzner, Backblaze B2 vagy Cloudflare R2, a választás később).
- Készült: `league/flysystem-aws-s3-v3` 3.35.3 (`aws/aws-sdk-php` 3.408.1); `compose.yaml`: `rustfs` (`rustfs/rustfs:1.0.7`, `rustfs-data` volume, health-check a `/health/ready` végponton, portok és kulcsok a `.env`-ből, a konzol a 9001-es porton, mindkét port csak `127.0.0.1`-en) és `rustfs-init` (a képben lévő `rc` kliens, `bucket create --ignore-existing`; az `app`, `worker`, `scheduler` ennek sikeres lefutására vár); `test` profil: `rustfs-test` tmpfs-en; `.env.example`: `FILESYSTEM_DISK=s3`, `AWS_ENDPOINT=http://rustfs:9000`, `FORWARD_RUSTFS_PORT`, `FORWARD_RUSTFS_CONSOLE_PORT`; `config/filesystems.php`: az üres `AWS_URL` és `AWS_ENDPOINT` nem számít beállítottnak (üres `AWS_URL` mellett az `url()` hibás címet adott volna), a path-style kapcsoló `bool`; `phpunit.xml`: `FILESYSTEM_DISK=local`; `tests/Feature/Storage/S3DiskIntegrationTest.php` (`s3` csoport); `compose.prod.yaml`: az S3 változói kötelezők (`:?`), `AWS_USE_PATH_STYLE_ENDPOINT` alapból `false`, `FILESYSTEM_DISK` alapból `s3`.
- A helyi `.env`-ben (nincs a tárban) is átállítottam: `FILESYSTEM_DISK=s3`, `AWS_ENDPOINT=http://rustfs:9000`, és felvettem a két `FORWARD_RUSTFS_*` portot. A régi `fountaintrade_minio-data` volume megmaradt, nincs törölve.
- Kipróbálva: `docker compose build`; `docker compose up -d`: a `rustfs` healthy, a `rustfs-init` `Exited (0)` (`"outcome": "created"`, újrafuttatva `"existing"`), `rc ls` mutatja a `fountaintrade` bucketet; `/up` HTTP 200, a RustFS `/health/ready` HTTP 200, a konzol (`/rustfs/console/`) HTTP 200; az app konténerben `tinker`-rel az alapértelmezett (`s3`) lemezen put, get, path-style `url()`, `temporaryUrl()` HTTP-lekérése és delete sikeres; `docker compose run --rm test`: 74 teszt zöld (228 assertion), benne az `s3` csoport 3 tesztje; `--exclude-group=s3`: 71 zöld; `--group=s3`: 3 zöld (19 assertion); a manipulált aláírású URL-re a RustFS 403-at ad; Pint és Larastan hibátlan (a Larastan a `tests/` mappát nem elemzi); `docker compose -f compose.prod.yaml config` próbaértékekkel hibátlan, nincs benne `rustfs` vagy `minio`.
- Nem készült: a `compose.prod.yaml` indítása (csak a `config` lett ellenőrizve), mert éles S3-végpont még nincs; az éles szolgáltató kiválasztása.
- Következő: az éles S3-szolgáltató kiválasztása és bekötése (a path-style kapcsolót a szolgáltatóhoz kell igazítani); 0.6 CI.

### 2026-11-27, Claude (Claude Code), 0. szakasz: 0.1, 0.2, 0.3, 0.5
- Készült: helyi git tár (`main`, remote nélkül, GitHub-tár nincs); Laravel 13.44.1 a hivatalos Vue starter kitből (`laravel/vue-starter-kit` `dev-main`, a Laravel 13-hoz tartozó ág; minden auth-funkció megtartva), PHP 8.5 kötelező (`^8.5`, platform 8.5.0), a `laravel/chisel` és a `laravel/sail` eltávolítva, a starter kit GitHub workflow-ja törölve (a CI a 0.6 feladata).
- Pint `declare_strict_types` szabállyal, lefuttatva; Larastan a `modules/` mappára is.
- Docker: többlépcsős `Dockerfile` (`php:8.5-fpm-bookworm`, pdo_mysql, redis, intl, bcmath, gd, zip, pcntl, OPcache; Node 24 a Vite buildhez), nginx; `compose.yaml` (app, web, worker, scheduler, mariadb 12.3.3, redis 8.12.0, mailpit 1.34.0, minio, vite `dev` profil, test + mariadb-test `test` profil); külön `compose.prod.yaml` váz.
- Modulváz: `App\Modules\ModuleManager`, `ModuleManifest`, `InvalidModuleManifest`, `ModuleServiceProvider`; minta modul `modules/Core` (`module.json`, `composer.json`, `AGENTS.md`, `CHANGELOG.md`, `CoreServiceProvider`).
- Kipróbálva: `docker compose build`; `composer install` és `npm ci && npm run build` a konténerben; `docker compose up -d`, a nyitóoldal, a `/up` és a `/login` HTTP 200 a gazdagépen; a migrációk lefutottak MariaDB-n; `docker compose run --rm test`: 71 teszt zöld (209 assertion), ellenőrizve, hogy a `testing` MariaDB adatbázison futott; Pint és Larastan hibátlan; a `vite` profil elindul, a `public/hot` `http://localhost:5173`-at ír, fájlváltozást pollinggal észlel (böngészős HMR nincs kipróbálva); a `compose.prod.yaml` buildelt, próbaindítással HTTP 200 (próbatitkokkal, utána törölve).
- Eltérés, döntést kér: a hivatalos `minio/minio` image már nem érhető el (Docker Hub, quay.io); helyette a közösségi `pgsty/minio` fork rögzített verziója fut. Az S3-meghajtó csomagja (`league/flysystem-aws-s3-v3`) még nincs telepítve, a `FILESYSTEM_DISK` `local`.
- Nem készült (nem volt feladat): 0.4 (Boost, skillek), 0.6 (CI), 0.7–0.14; bérlőkezelés, jogosultság, további modulok.
- Következő: 0.6 CI (Pint, Larastan, tesztek, architektúra-teszt a modulhatárra), majd az 1. szakasz Core-feladatai.

### 2026-12-02, Codex, Invoicing CI és adapter merge
- Készült: külön Core PR #57 javítja a feature flag lista tesztjeinek változó táblázatszélesség-függését, és azt is ellenőrzi, hogy invalid scope nem jelenik meg. A Számlázz.hu adapter PR #55 a teljes CI zöld eredménye után merge-ölve lett: `ca2b847b64a9b1e5c61bc24e0c34bee644e4cd81`; adaptere fail-closed és nem választható ki.
- Készült: a #56 PR static CI hibái után a kérésnormalizáló megtartja az elhagyott mezők hiányát, így a módosító számla az eredeti üzleti dátumokat örökli. Javultak a PHPStan input-shape típusok, és az Invoicing teszt Core seeder helyett Core `VatRateResolver` szerződést mockol.
- Kipróbálva: `php -l` az érintett PHP fájlokon és `git diff --check` sikeres. A #55 összes ellenőrzése zöld; a #56 új `cf601c7` és a #57 `71f35ce` CI-ja még pending. A B16 pontos SHA `2b815a05b805b509d662be562b67b1f81fde0cf8` checkout igazolva, de CI-kimenet és exit code nincs: a napló `composer validate` kezdeténél állt; későbbi csak olvasási vizsgálat Compose újralétrehozást jelzett, ezért további parancsokat nem futtattunk.
- Nyitott: a #54 Billingo PR régi tesztfutása a Core táblázat-teszteken bukott; #57 merge és friss CI után kell újraellenőrizni. A #54/#56/#57 PR-ek a #55 merge miatt main-alap frissítést és új CI-t igényelnek. Számlakiállítás, módosítás és sztornó változatlanul fail-closed; provider ÁFA-kezelési mapping és tenant partner-/blokk-konfiguráció még nincs teljesen lezárva.
- Következő: a #56 és #57 ágat mainre hozni, a konfliktusokat naplóadat-vesztés nélkül rendezni, megvárni a zöld CI-t; utána #54/#56/#57 merge-biztonságot újraellenőrizni és befejezni.### 2026-12-02, Codex, Szamlazz CI Pint whitespace javitas
- Keszult: az `AgentXmlMapper` negy `! ` operator spacing hibaja javitva `!` alakra. A `SzamlazzProviderTest.php` jelenlegi `new` kifejezesei mind argumentumlistat tartalmaznak, beleertve az ures `new \\DOMDocument()` hivasokat; a `new_with_parentheses` CI jelzes helyi forrasban nem reprodukalhato, ezen nem tortent modositas.
- Kiprobalva: `php -l` mindket fajlon; `git diff --check`. Pint nem futott: Docker daemon subnet pool hibaja; helyi Pint binaris/vendor/bin/pint nem erheto el.
- Kovetkezo: push utani CI Pint eredmenye tisztazza a `new_with_parentheses` jelzest.

### 2026-12-02, Codex, Szamlazz issue fail-closed sorrend
- Keszult: a provider `issue()` azonnal a `provider_issue_disabled_until_ci_and_xsd_fixture_pass` hibaval leall; a mapper validacio es HTTP elott. A provider tovabbra sem tamogatott.
- Kiprobalva: `php -l` a provider fajlon es `git diff --check` sikeres. A fokusz PHPUnit nem indult el: Docker compose halozatot nem tudott letrehozni (`all predefined address pools have been fully subnetted`).
- Kovetkezo: push utani CI a fokusz tesztet es teljes tesztkeszletet ellenorizze; nincs szamlazz.hu API-hivas.
- Következő: a #56 és #57 ágat mainre hozni, a konfliktusokat naplóadat-vesztés nélkül rendezni, megvárni a zöld CI-t; utána #54/#56/#57 merge-biztonságot újraellenőrizni és befejezni.

### 2026-12-02, Codex, Billingo settings API
- Készült: a #60 mapping persistence fölé külön `feature/invoicing-billingo-config-api` branch-en tenant settings GET/PUT API `invoicing.invoices.manage` jogosultsággal, provider ID validációval, valamint unauthorized/tenant izoláció tesztekkel. Partner/VAT CRUD még nyitott.
- Kipróbálva: `git diff --check`; Docker PHPUnit nem indult, Docker network subnet pool kimerült. Host hálózati beállítás nem módosult.
- Következő: tesztek futtatása, partner/VAT endpointok, commit és draft PR.

### 2026-12-02, Codex, Billingo VAT mapping API
- Készült: a #62 branchen VAT mapping GET/POST/DELETE API készült, a directory list/map/delete műveleteivel, manage jogosultsággal, validációval és tenant/auth tesztekkel. Partner mapping nyitott: nyers buyer adatot/fingerprintet nem fogad el; szerveroldali tenant invoice lookup szükséges.
- Kipróbálva: `git diff --check` és az érintett négy PHP-fájl `php -l` ellenőrzése sikeres. PHPUnit Docker hálózat létrehozásánál elbukott: Docker `all predefined address pools have been fully subnetted`.
- Következő: a PHPUnit teszt futtatása felszabadult Docker címtartománnyal, majd biztonságos invoice lookupon alapuló partner mapping.

### 2026-12-02, Codex, Billingo CI #227 fix
- Changes: fixed controller import and constructor formatting; partner API tests now create invoices through the Invoicing JSON endpoint, avoiding direct cross-module model use and missing tenant context.
- Verified: git diff --check and php -l on controller, tenant concern, and feature test passed. Full Docker CI could not start because Docker reported all predefined address pools fully subnetted.
- Not run: PHPUnit, Pint, and phpat due Docker network failure. No live Billingo API call.
- Next: inspect the PR CI for the pushed fix.

### 2026-12-02, Codex, PR #65 merge és main-szinkron
- Készült: a PR #65 `ef6af4a4bd10ae7cb85239ff12cc39f5f5ea6a82` merge commitja bekerült a mainbe. A #64 ágat erre a mainre szinkronizáltam; a handoff-, modul- és changelog-bejegyzések konfliktusait egyesítettem, tartalmat nem dobtam el.
- Kipróbálva: PR #65 GitHub CI run `46892102147` mind a hat jobja és a `CI Gate` sikeres. A B16G314 külön worktree-jében az exact SHA `36ce891e113c5d0125535cd7a2087957c3130a40` `docker compose run --rm ci` parancsa exit code 1-gyel, hálózat létrehozásakor állt meg (`all predefined address pools have been fully subnetted`); Pint/static/tests nem indultak el. A PR #64 merge után `git diff --check` és az érintett PHP-fájlok `php -l` ellenőrzése sikeres.
- Következő: a szinkronizált #64 ág pusholása és teljes CI ellenőrzése; a #61, #62 és #66 ágak frissítése a merge-elt mainre.
### 2026-12-03, Codex, Billingo v3 beállítási katalógus
- Készült: a Billingo hivatalos OpenAPI 3.0.15 alapján beállítási végpont és felületi betöltés a számlatömbökhöz (`GET /document-blocks`, `type=invoice`) és bankszámlákhoz (`GET /bank-accounts`), lapozás- és válaszmező-validálással. A bankszámla száma a felületen maszkolt; a kezelői jogosultság és a tenant API-kulcs használata megmarad. A felhasználó a v2-t is megengedte, de a hivatalos v2 leírás elavultként jelöli, ezért a javasolt v3 marad az implementáció egyetlen verziója.
- Kipróbálva: `git diff --check` sikeres. PHPUnit, Pint, Larastan, frontend check és teljes Docker CI nem futott.
- Következő: célzott CI és a számlakiállítás szerződésének következő lépése. A v3 `DocumentInsert` nem tartalmaz `invoice_date` mezőt; a `/organization` csak adószámot ad vissza, ezért az issuance kapu továbbra is fail-closed.

### 2026-12-03, Codex, Billingo v3 kibocsátói profil endpoint
- Készült: a Billingo hivatalos fejlesztői changelogja szerint a 3.0.15.22 kiadás érintette az `organization-settings/profile` végpontot. A v3 teszt API-kulccsal végzett GET HTTP 200-at adott, és a sanitizált szerkezetben név, cím, adóazonosítók, vállalkozási forma és adózási jelzők szerepeltek. Ez pontosítja a korábbi állítást, hogy csak az adószám érhető el a `/organization` végpontról; teljes tenant snapshot-összevetés most már technikailag vizsgálható. A SwaggerHub 3.0.15 OpenAPI-ban az endpoint nem szerepel, ezért az implementáció előtt a válasz dokumentációját még egyeztetni kell.
- Kipróbálva: kizárólag olvasó Billingo tesztprofil GET, HTTP 200; sem számlát, sem adatot nem módosítottunk. `git diff --check` sikeres.
- Következő: a profilt összevetni a tenant seller snapshot mezőivel, a bankszámla-választást is ellenőrizni, majd a v3 dátumkezelésből biztonságos issue/reconcile folyamatot építeni; a közvetlen kiállítás marad tiltva addig.
