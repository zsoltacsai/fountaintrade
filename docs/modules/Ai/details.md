# Ai – részletek

A terv: [`docs/modules/Channels/design.md`](../Channels/design.md) 10. pont; a szeletek: [`slices.md`](../Channels/slices.md) C21–C28; a tulajdonosi döntések: [`owner-decisions.md`](../Channels/owner-decisions.md). Az `ai` modul az AI-csatorna közös **eszköz-rétege**: ezen át éri el egy nyelvi modellre épülő asszisztens (később az MCP-belépő és a beépített asszisztens) a bérlő adatait.

## Jelenlegi állapot (C21)

- Elkészült: a modulváz, a `ToolRegistry`, a `ToolRunner`, a megbízó (`Principal`), a kimenetszűrés és az öt első olvasó eszköz. **Nincs** benne tábla, útvonal, felület, MCP, modellhívás, író eszköz, hívásnapló és korlátozó (ezek a C22–C28 szeletek).
- Minden funkció az `ai.tools` flag mögött van, alapból KI. A modulnak ma nincs külső belépési pontja: a futtatót a későbbi felületek (MCP-belépő, asszisztens-motor) hívják, a C21 tesztekből fut.
- **Ami nincs kipróbálva:** valódi modellel vagy MCP-klienssel semmi (nincs ilyen kód); a tesztek a GitHub CI-ban futnak.

## Az eszköz-réteg

| Elem | Feladat |
|---|---|
| `Tools\Tool` | egy eszköz: statikus `definition()` és `execute(array $input): ToolOutput`; az eszköz kódja nem kap HTTP-kérést, modellt vagy nyers SQL-t, csak a más modulok `Contracts` felületeit |
| `Tools\ToolDefinition` | név (`snake_case`), leírás (angolul, a modellnek), bemeneti séma, kötelező jogosultságok, csomag-modul, flag, kockázati osztály (`ToolRisk`: `read`, `read_personal`, `write`), adatkategória (`DataCategory`), kimeneti mező-engedélylista, sorkorlát (legfeljebb 500), szabad szöveges mezők hosszkorlátja |
| `Tools\ToolRegistry` | a regisztrált eszközök (név szerint egyedi); az alkalmazás egy példányt köt, a `BuiltInTools::all()` listából |
| `Tools\ToolRunner` | az egyetlen hely, ahol eszköz végrehajtódik |
| `Tools\Principal` | egy felhasználó × egy bérlő × hatókör (`ToolRisk` lista; alap: `read`); a bérlő és a felhasználó csak innen jön |
| `Tools\ToolResult` | `ToolOutcome` (`ok`, `denied`, `invalid`, `error`, `limited`), géppel olvasható `reason`, sorok, összegzés, `truncated`, a szabad szöveges mezők jelölése (`untrustedFields`), a hibás mezők neve (érték nélkül) |

### A futtató sorrendje

1. ismeretlen eszköz → `invalid` (`unknown_tool`);
2. a hívás a megbízó bérlőjének kontextusában fut (`ManagesTenantContext::runAs`, a végén visszaáll az előző kontextus);
3. **flag:** `ai.tools` és az eszköz flagje a megbízó bérlő × felhasználó szintjén → `denied` (`feature_disabled`);
4. **csomag:** az `ai` kiegészítő és az eszköz modulja (`Entitlements::hasModule`) → `denied` (`module_not_entitled`);
5. **hatókör:** a megbízó hatóköre tartalmazza az eszköz kockázati osztályát → `denied` (`scope_denied`);
6. **jogosultság:** hívásonként a Core-tól (`TenantPermissions`, előtte `forget()`, így a jog elvétele a következő hívásnál érvényesül); ismeretlen felhasználó, idegen bérlő vagy tagság nélküli felhasználó → `denied` (`permission_denied`);
7. **séma:** ismeretlen mező, hiányzó kötelező mező, rossz típus vagy tartomány → `invalid` (`invalid_input`, a mezők neve); a tiltott hívás nincs sémaellenőrzve, így a séma nem szivárog;
8. végrehajtás; az eszköz `InvalidToolInput`-ja `invalid`, minden más kivétel `error` (`tool_failed`); a napló csak az eszköz nevét és a kivétel osztályát tartalmazza, az üzenetet nem;
9. kimenetszűrés: csak a mező-engedélylistán lévő skalár mezők maradnak; a sorok a sorkorlátra vágva (`truncated`); a szabad szöveges mezők hosszkorlátosak és vezérlőkaraktertől mentesek, a nevük a `untrustedFields`-ben (a felületnek adatként, nem utasításként kell kezelnie).

### Bemeneti séma (a támogatott részhalmaz)

Zárt objektum (`additionalProperties: false`), `snake_case` mezőnevekkel; a mező neve nem tartalmazhat `tenant`, `company` vagy `organisation` szót (a bérlő sosem a modell paramétere). Típusok: `string` (kötelező `maxLength`; `minLength`, `enum`, `format: date`), `integer` (kötelező `minimum` és `maximum`; szigorúan egész szám, a számjegyes szöveg nem fogadható), `boolean`, `array` (kötelező `maxItems`, lapos elemek). A `limit` nevű egész mező maximuma nem haladhatja meg az eszköz sorkorlátját. A séma hibás alakja a `ToolDefinition` létrehozásakor kivétel.

## Eszközök

| Eszköz | Osztály | Jog | Csomag-modul | Szerződés | Sorkorlát |
|---|---|---|---|---|---|
| `search_products` | `read` | `catalog.products.view` | `catalog` | `Catalog\Contracts\ProductCatalog::search` | 25 |
| `get_product` | `read` | `catalog.products.view` | `catalog` | `ProductCatalog::find` | 1 |
| `get_stock_levels` | `read` | `inventory.stock.view` | `inventory` | `Inventory\Contracts\StockLevelReader::levelsFor` | 200 |
| `list_low_stock` | `read` | `inventory.stock.view` | `inventory` | `Inventory\Contracts\LowStockMonitor::mostUrgent` | 50 |
| `sales_summary` | `read` | `reports.view` | `reports` | `Pos\Contracts\SaleReportSource::dailyTotals` | 400 |

- Pénz a legkisebb egységben, egész számként (`*_minor`) és pénznem-kóddal; lebegőpontos pénz nincs. A mennyiség tizedes karakterlánc, ahogy az Inventory adja.
- A beszerzési árat és az önköltséget az eszközök nem adják vissza (a Catalogban nincs külön jog rá; design 17. pont, 23.).
- `sales_summary`: legfeljebb 92 napos, zárt időszak a bérlő időzónájában; az időszakot a `ReportPeriod` logikájával azonos módon, az UTC-eltolás szerint (nyári időszámítás-váltás) szakaszokra bontja, és szakaszonként egy adatbázis-oldali összesítést kér (nem tölt le sorokat). A Reports modulnak nincs `Contracts` felülete, ezért az eszköz a POS `SaleReportSource` szerződésére épül, `reports.view` joggal és `reports` csomag-modullal (ugyanaz a kapu, mint a riportoldalé).
- `get_product` ismeretlen vagy idegen bérlőbeli azonosítóra `found = false` összegzést ad, sor nélkül.

## Új eszköz felvétele

1. Osztály a `Tools\Builtin` alatt (`Tool`), a `BuiltInTools::all()` listába.
2. Forgatókönyv a `tests/RegisteredToolsTest.php` `scenario()` metódusába: bérlőnként azonosítható adat, érvényes bemenet, és egy jelölő érték, amely a kimenetben megjelenik. Forgatókönyv nélkül `test_every_built_in_tool_is_registered_with_a_scenario` hibázik.
3. A nyilvántartásból generált tesztek minden eszközre automatikusan futnak: a flag és a jogosultság létezése, a bérlő saját adata, **két bérlős elkülönítés** (idegen bérlő azonosítóival sem szivárog), jog megtagadása, a jog elvétele után a következő hívás megtagadása, flag és csomag kapuja, mező-engedélylista és sorkorlát, tenant-azonosító és ismeretlen mező elutasítása.
4. A jogosultság, a flag és a szerződés tervezett változása Architekt-feladat (`AGENTS.md`, „Szerződés-igények”).

## Elfogadási feltételek (C21)

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | a regisztrált eszközök | a tesztek lefutnak | minden eszközre lefut a séma-, elkülönítési, jog-, flag-, csomag-, mező-engedélylista- és sorkorlát-teszt; forgatókönyv nélkül az eszköz regisztrációs tesztje hibázik | `RegisteredToolsTest` |
| 2 | két bérlő azonosítható adattal | az egyik bérlő felhasználója a másik bérlő azonosítóival hív | a kimenet nem tartalmazza az idegen adatot | `RegisteredToolsTest::test_the_tool_never_returns_the_data_of_another_tenant`, `SalesSummaryTest` |
| 3 | tenant-azonosító a bemenetben | hívás | `invalid`, az eszköz nem fut; a séma `tenant`-mezőt nem tartalmazhat | `RegisteredToolsTest`, `InputSchemaTest`, `ToolDefinitionTest` |
| 4 | a felhasználó szerepét elvették | a következő hívás | `denied` (`permission_denied`) | `ToolRunnerTest`, `RegisteredToolsTest` |
| 5 | kikapcsolt `ai.tools` vagy az `ai` kiegészítő nélküli bérlő | hívás | `denied`, az eszköz nem fut | `ToolRunnerTest`, `RegisteredToolsTest` |
| 6 | az eszköz a megengedettnél több mezőt vagy sort ad | a futtató szűr | csak az engedélylistás mezők és legfeljebb a sorkorlát marad, `truncated` jelzéssel | `ToolRunnerTest` |
| 7 | az eszköz kivételt dob | hívás | `error`, az üzenet sem a válaszban, sem a naplóban nincs | `ToolRunnerTest` |
| 8 | 3 és 41 nap eladásai | `sales_summary` | a `pos_sales` felé ugyanannyi lekérdezés (szakaszonként egy) | `SalesSummaryTest` |
| 9 | nyári időszámítás-váltás az időszakban | `sales_summary` | az eladások a helyi napra kerülnek | `SalesSummaryTest` |
| 10 | az `ai` jogosultságai | a mátrix tesztje fut | minden cella egyezik a `docs/permissions.md` `## ai` szakaszával | `Authorization\PermissionMatrixTest` |
| 11 | az eszközök forrása | a phpat fut | az eszközök csak más modulok `Contracts` felületét használják | phpat (`ModuleBoundaries`) |

## Feature flagek

| Flag | Cél | Bekapcsolás feltétele |
|---|---|---|
| `ai.tools` | az eszköz-réteg kapuja; minden későbbi AI-felület előfeltétele | alapból KI; először egy bérlőn (`ft:flag:enable ai.tools --tenant=<id> --reason=…`); a platformszintű kikapcsolás vészkapcsoló. Nincs belépési pontja a felületnek, ezért a bekapcsolás ma nem hoz látható változást |

A tervezett további flagek (`ai.mcp-server`, `ai.actions`, `ai.assistant`) a saját szeletükkel kerülnek a `module.json`-ba.

## Táblák

Ebben a szeletben nincs tábla. Tervezett (`ai_` előtag, design 10.8): `ai_tool_calls` (C22), `ai_access_tokens` (C23), `ai_action_proposals` (C24), `ai_usage_entries`, `ai_budget_reservations` és a TD22 szerint `ai_conversations`, `ai_messages` (C25).

## Jogosultságok

A `docs/permissions.md` `## ai` szakasza a forrás. A C21 öt jogosultságot deklarál (`ai.assistant.use`, `ai.tokens.manage`, `ai.actions.approve`, `ai.usage.view`, `ai.settings.manage`); használatuk a C23–C26 szeletekben indul, az eszközök a katalógus-, készlet- és riportjogosultságokat kérik.

## Döntések

- A jogosultság-alapvonal a modul `module.json`-jában él, nem Core-módosítás (a C20 naplója szerint).
- **Eltérés a terv 10.9 táblájától:** az `ai.assistant.use` a Könyvelőnek a terv szerint ✓ lenne, de a Core `SystemRole::allowsPermission` a Könyvelőnek csak a `*.view` és `*.export` műveletű jogosultságot engedi (különben az alkalmazás nem indul, `InvalidPermissionDeclaration`). A jogosultság ezért ma csak a Tulajdonosé és a Vezetőé; ha a Könyvelő is használhatja, az Architekt-döntés (a `READ_ONLY_ACTIONS` bővítése `use`-zal, vagy a jogosultság átnevezése).
- A `requires` lista: `core`, `catalog`, `inventory`, `pos` (a szerződésekre épülő eszközök miatt); a `channels` a C27-ben kerül hozzá.
- A beszélgetések szövegének tárolása (TD22) nyitott; a C25 alapértelmezése a tárolás nélküli megoldás.

## Nyitott feladatok

- C22 (hívásnapló, korlátozók, `search_customers`), C24 (javaslat és jóváhagyás), C25–C27; C23 (TD23, TD25 döntésre vár), C28 (TD20, TD24).
- Az `ai.tools` flag törlésének tervezett kiadása: a platformszintű bekapcsolás után (`ft-feature-flags`).
