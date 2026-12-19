# Ai – részletek

A terv: [`docs/modules/Channels/design.md`](../Channels/design.md) 10. pont; a szeletek: [`slices.md`](../Channels/slices.md) C21–C28; a tulajdonosi döntések: [`owner-decisions.md`](../Channels/owner-decisions.md). Az `ai` modul az AI-csatorna közös **eszköz-rétege**: ezen át éri el egy nyelvi modellre épülő asszisztens (később az MCP-belépő és a beépített asszisztens) a bérlő adatait.

## Jelenlegi állapot (C21–C24, K3, K2)

- Elkészült (C21): a modulváz, a `ToolRegistry`, a `ToolRunner`, a megbízó (`Principal`), a kimenetszűrés és az öt első olvasó eszköz. Elkészült (C22): az `ai_tool_calls` hívásnapló, a háromszintű korlátozó (felhasználó, token, bérlő), a `read_personal` hatókör a `search_customers` eszközzel és a `PersonalDataAccessLog` bekötése, a `ft:ai:prune-calls` takarító, az `AiDataPurger` és a megőrzési szabály; valamint a C21 QA-ból jött keményítések. Elkészült (C24): a műveletjavaslat és jóváhagyás (`ai_action_proposals`, `ai.actions` flag, `/app/ai/actions`) és az első író eszköz, a `propose_stock_adjustment` (lásd lent). **Nincs** benne MCP-belépő, modellhívás és asszisztens-felület (C23, C25–C28).
- Minden funkció az `ai.tools` flag mögött van, alapból KI; a javaslatok és a jóváhagyó oldal az `ai.actions` mögött is (alapból KI). A futtatót a későbbi felületek (MCP-belépő, asszisztens-motor) hívják, ma tesztekből fut; a jóváhagyó oldal az egyetlen felület.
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

1. a hívás a megbízó bérlőjének kontextusában fut (`ManagesTenantContext::runAs`, a végén visszaáll az előző kontextus); ismeretlen eszköz → `invalid` (`unknown_tool`);
2. **minden hívás pontosan egy naplósort ad** (lásd lent), az eredmény csak a sor kiírása után kerül vissza a hívóhoz (lásd „Hibatűrés iránya” lent);
3. **flag:** `ai.tools` és az eszköz flagje a megbízó bérlő × felhasználó szintjén → `denied` (`feature_disabled`);
4. **csomag:** az `ai` kiegészítő és az eszköz modulja (`Entitlements::hasModule`) → `denied` (`module_not_entitled`);
5. **felület:** a megbízó felülete (`Surface`) engedi az eszköz kockázati osztályát: `read` bármelyik felületen fut, a `read_personal` és a `write` csak az `assistant` felületen; a hatókör szélessége ezt nem írja felül → `denied` (`surface_denied`). A szabály a `Surface::allows`-ban él; az MCP-n a személyes adat engedése a TD23 döntése, és kódváltozás, nem konfiguráció;
6. **hatókör:** a megbízó hatóköre tartalmazza az eszköz kockázati osztályát → `denied` (`scope_denied`);
7. **jogosultság:** hívásonként a Core-tól (`TenantPermissions`, előtte `forget()`, így a jog elvétele a következő hívásnál érvényesül); ismeretlen felhasználó, idegen bérlő vagy tagság nélküli felhasználó → `denied` (`permission_denied`);
8. **korlátozó:** felhasználónként, tokenenként (csak ha van `key_id`) és bérlőnként percenkénti hívásszám; túllépésnél `limited` (`rate_limited`, `retry_after` másodperc), az eszköz nem fut, adat nem olvasódik. A korlát a jogosultság után ellenőrzött, így a megtagadott hívás nem fedi el a megtagadást, és a nem jogosult nem fogyasztja a bérlő keretét;
9. **séma:** ismeretlen mező, hiányzó kötelező mező, rossz típus vagy tartomány → `invalid` (`invalid_input`, a mezők neve); a tiltott hívás nincs sémaellenőrzve, így a séma nem szivárog;
10. végrehajtás; az eszköz `InvalidToolInput`-ja `invalid`, minden más kivétel `error` (`tool_failed`); a napló csak az eszköz nevét és a kivétel osztályát tartalmazza, az üzenetet nem;
11. kimenetszűrés: csak a mező-engedélylistán lévő skalár mezők maradnak; a sorok a sorkorlátra vágva (`truncated`); **minden szöveges mező** vezérlőkaraktertől mentes és hosszkorlátos: a szabad szöveges mezőké az eszköz saját korlátja és a nevük a `untrustedFields`-ben (a felületnek adatként, nem utasításként kell kezelnie), a többi szövegmezőé alapból 500 karakter;
12. `read_personal` eszköz találatainál a `PersonalDataAccessLog` bejegyzése (`Listed`, tárgy: az eszköz `personalSubject`-je, darabszám, cél `ai_tool:<név>`, a mezők neve, érték nélkül); ha ez nem írható ki, az adat nem kerül vissza (`error`, `access_log_failed`).

### Bemeneti séma (a támogatott részhalmaz)

Zárt objektum (`additionalProperties: false`), `snake_case` mezőnevekkel; a mező neve nem tartalmazhat bérlő- vagy felhasználó-azonosító jellegű szót: `tenant`, `company`, `organisation`, `user`, `owner`, `actor`, `principal` (a bérlő és a felhasználó sosem a modell paramétere). Típusok: `string` (kötelező `maxLength` 1–2000; `minLength`, `enum`, `format: date`), `integer` (kötelező `minimum` és `maximum`; szigorúan egész szám, a számjegyes szöveg nem fogadható), `boolean`, `array` (kötelező `maxItems` 1–100, lapos, korlátos elemek). A `required` duplikátum nélküli lista, és csak deklarált mezőket nevez meg. A `limit` nevű egész mező maximuma nem haladhatja meg az eszköz sorkorlátját. A séma hibás alakja a `ToolDefinition` létrehozásakor kivétel. A szöveges bemenet (a lista elemei is) érvényes UTF-8, és **nem tartalmazhat vezérlőkaraktert** (Unicode `Cc`: soremelés, tabulátor, NUL, DEL, C1 is) → `invalid`: a beszúrt sortörés a modell felé vagy a naplóba nem juthat át.

## Eszközök

| Eszköz | Osztály | Jog | Csomag-modul | Szerződés | Sorkorlát |
|---|---|---|---|---|---|
| `search_products` | `read` | `catalog.products.view` | `catalog` | `Catalog\Contracts\ProductCatalog::search` | 25 |
| `get_product` | `read` | `catalog.products.view` | `catalog` | `ProductCatalog::find` | 1 |
| `get_stock_levels` | `read` | `inventory.stock.view` | `inventory` | `Inventory\Contracts\StockLevelReader::levelsFor` | 200 |
| `list_low_stock` | `read` | `inventory.stock.view` | `inventory` | `Inventory\Contracts\LowStockMonitor::mostUrgent` | 50 |
| `sales_summary` | `read` | `reports.view` | `reports` | `Pos\Contracts\SaleReportSource::dailyTotals` | 400 |
| `search_customers` | `read_personal` | `customers.view` | `customers` | `Customers\Contracts\CustomerDirectory::search` | 25 |
| `stock_findings` | `read` | `inventory.stock.view` | `inventory` | `Inventory\Contracts\LocationDirectory::all`, `StockLedger::levelsAt`, `::history`, `LowStockMonitor::mostUrgent` (a `StockAnalyzer`-en át) | 50 |
| `propose_stock_adjustment` | `write` | `ai.actions.approve` és `inventory.stock.manage` | `inventory` | `Inventory\Contracts\StockLedger::level`, `::record` (csak jóváhagyáskor) | 1 |

- Pénz a legkisebb egységben, egész számként (`*_minor`) és pénznem-kóddal; lebegőpontos pénz nincs. A mennyiség tizedes karakterlánc, ahogy az Inventory adja.
- A beszerzési árat és az önköltséget az eszközök nem adják vissza (a Catalogban nincs külön jog rá; design 17. pont, 23.).
- `sales_summary`: legfeljebb 92 napos, zárt időszak a bérlő időzónájában; az időszakot a `ReportPeriod` logikájával azonos módon, az UTC-eltolás szerint (nyári időszámítás-váltás) szakaszokra bontja, és szakaszonként egy adatbázis-oldali összesítést kér (nem tölt le sorokat). A Reports modulnak nincs `Contracts` felülete, ezért az eszköz a POS `SaleReportSource` szerződésére épül, `reports.view` joggal és `reports` csomag-modullal (ugyanaz a kapu, mint a riportoldalé).
- `get_stock_levels`: a szerződés válaszát az eszköz azonnal a sorkorlátra (200) vágja és `truncated`-et jelez; az Inventory szerződése nem lapoz, így a betöltést ez nem előzi meg (max. 50 termék × telephelyek).
- `search_customers` (`read_personal`): a `read` hatókörű megbízónak megtagadva (`scope_denied`). Kimenet: azonosító, név, típus, e-mail, telefon, irányítószám, város, országkód, aktív; a megjegyzés, a cím sora és az adószám **nincs** benne. A név, az e-mail, a telefon és a város a szabad szöveges mezők (hosszkorlátosak, nem megbízhatóként jelöltek). A hozzáférés a Core hozzáférési naplójában is megjelenik (cél: `ai_tool:search_customers`, a hívó felhasználóval mint aktorral); a Customers `CustomerDirectory::search` a saját `customer_lookup` bejegyzését (aktor nélkül) külön írja, így egy hívás két bejegyzést ad: a másodikból látszik, hogy az AI és ki nevében olvasott.
- `get_product` ismeretlen vagy idegen bérlőbeli azonosítóra `found = false` összegzést ad, sor nélkül.

## Új eszköz felvétele

1. Osztály a `Tools\Builtin` alatt (`Tool`), a `BuiltInTools::readers()` (olvasó) vagy `proposers()` (író, csak javaslatot hozó) listába. Író eszköz a C24 „Új akció felvétele” lépései szerint készül; a generált, minden eszközre futó tesztek az olvasókra vonatkoznak, az író eszköznek saját tesztosztálya van (`ProposeStockAdjustmentToolTest`).
2. Forgatókönyv a `tests/RegisteredToolsTest.php` `scenario()` metódusába: bérlőnként azonosítható adat, érvényes bemenet, és egy jelölő érték, amely a kimenetben megjelenik. Forgatókönyv nélkül `test_every_built_in_tool_is_registered_with_a_scenario` hibázik.
3. A nyilvántartásból generált tesztek minden eszközre automatikusan futnak: a flag és a jogosultság létezése, a bérlő saját adata, **két bérlős elkülönítés** (idegen bérlő azonosítóival sem szivárog), jog megtagadása, a jog elvétele után a következő hívás megtagadása, flag és csomag kapuja, mező-engedélylista és sorkorlát, tenant-azonosító és ismeretlen mező elutasítása.
4. A jogosultság, a flag és a szerződés tervezett változása Architekt-feladat (`AGENTS.md`, „Szerződés-igények”).

## Műveletjavaslat és jóváhagyás (C24)

Az AI írást **csak javasolhat**; a változtatás az ember jóváhagyásával, a felületen, szerveroldali előnézet alapján történik (a terv 10.4 „Író műveletek jóváhagyása”, TD21: első a készletkorrekció, automatikus írás nincs).

- **Folyamat:** az asszisztens a `propose_stock_adjustment` eszközt hívja (`write` osztály: csak az `assistant` felületen és csak `write` hatókörrel fut; MCP-n `surface_denied`). Az eszköz **semmit nem módosít**: egy `pending` állapotú `ai_action_proposals` sort hoz létre, és értesíti a javaslattevőt. A felhasználó a `/app/ai/actions` oldalon látja az előnézetet (termék, raktárhely, jelenlegi készlet, változás, készlet a változtatás után), és jóváhagyja vagy elutasítja. Jóváhagyás csak belépett munkamenetből (CSRF-védett `POST`), MCP-n és a beszélgetésben nem lehetséges: nincs ilyen útvonal vagy eszköz.
- **Eszköz bemenet:** `location_id`, `product_id`, `quantity` (előjeles változás, legfeljebb 9 egész és 3 tizedes; nem 0). **Szabad szöveg nincs**: a modell nem adhat megjegyzést vagy okot, így a modell szövege sehol nem kerül előnézetbe, készletmozgásba vagy naplóba. A bemenetet a `StockAdjustment` akció ellenőrzi (a raktárhely aktív és a bérlőé, a termék a katalógusban van és nincs archiválva, a készlet a változtatás után nem negatív); hiba esetén `invalid` a mezők nevével. Eszköz-kimenet: `proposal_id`, `status` (`pending`, vagy `too_many_pending`), `expires_at`, `awaiting_approval`.
- **Jogosultság:** a javaslathoz `ai.actions.approve` **és** `inventory.stock.manage` kell (a javaslattevő a jóváhagyó is, ezért jóváhagyási jog nélkül a javaslat halott lenne); a jóváhagyáskor mindkettő újra ellenőrződik (`TenantPermissions::forget()` után), a flag (`ai.tools` és `ai.actions`) és a csomag (`ai` és az akció modulja) is.
- **Csak a javaslattevő dönthet:** a javaslat a létrehozó felhasználóé; más felhasználó vagy más bérlő javaslatát nem lehet jóváhagyni vagy elutasítani (`not_found`, az eltérés nem szivárog). A felhasználó csak a sajátjait látja.
- **Végrehajtás:** a tárolt paraméterekkel, **egy adatbázis-tranzakcióban**: a sor `lockForUpdate` zárolása (zár az első), állapotellenőrzés (`pending`, nem lejárt), jogosultság, az akció végrehajtása (`StockLedger::record`, ok `adjustment`, `actor_id` a jóváhagyó, forrás `ai_proposal` + a javaslat azonosítója), az állapot `executed`-re állítása (`result_id` a készletmozgás azonosítója) és az audit-bejegyzés ugyanabban a tranzakcióban; bármelyik hibája mindent visszagörget. Kétszer nem hajtódik végre (a második kísérlet `not_pending`). A végrehajtás előtt a paramétereket újra ellenőrzi (`state_changed`, ha a raktárhely, a termék vagy a készlet közben megváltozott).
- **Hibák:** ha a jog vagy a flag közben megszűnt, a végrehajtás hibával áll meg, a javaslat `pending` marad (a felhasználó elutasíthatja, vagy lejár). Ha az állapot változott (`stock_insufficient`, `state_changed`, `location_inactive`, `product_missing`, `movement_invalid`) vagy a javaslat lejárt, a javaslat lezárul (`failed` / `expired`, az ok a `failure_reason`-ben), adatváltozás nélkül.
- **Lejárat:** `ai.proposals.ttl_hours` (alap 24, env `AI_PROPOSAL_TTL_HOURS`); a `ft:ai:expire-proposals` (óránként) a lejárt `pending` sorokat `expired`-re állítja (audit: `ai.proposal.expired`), és törli a megőrzési időn (`ai.proposals.retention_days`, alap 90, env `AI_PROPOSAL_RETENTION_DAYS`) túli lezárt sorokat (`--days`, `--dry-run`). A lejárt, de még nem lezárt javaslat jóváhagyása is elutasított.
- **Korlát:** felhasználónként legfeljebb `ai.proposals.max_pending` (alap 20, env `AI_PROPOSAL_MAX_PENDING`) függő javaslat; efölött az eszköz `too_many_pending` állapotot ad, javaslat nem készül. Azonos paraméterű függő javaslat nem duplázódik (a HMAC-kivonat a felhasználó × akció × paraméterek alapján; a meglévőt adja vissza).
- **Tárolás:** `ai_action_proposals` (bérlőnként, `BelongsToTenant`): `user_id` (javaslattevő), `conversation_id`, `action`, `payload` (**titkosítva**, `encrypted:array`; a nyers érték az adatbázisban nem olvasható), `payload_hash`, `status` (`pending`, `executed`, `rejected`, `expired`, `failed`), `expires_at`, `decided_by`, `decided_at`, `failure_reason`, `result_id`, `request_id`. A megőrzési szabály: `ai.action_proposals` (törlés, jogos érdek); a bérlő törlésekor az `AiDataPurger` viszi.
- **Audit (SZ11):** a Core auditjába `ai.proposal.created`, `executed`, `rejected`, `expired`, `failed` bejegyzések kerülnek `ai` eredettel, a művelet felhasználójával (létrehozáskor a javaslattevő, döntéskor a jóváhagyó) és a javaslat azonosítójával; paramétert nem tartalmaznak. A készletmozgás Inventory-auditja (`inventory.stock.changed`) a szokásos módon külön készül.
- **Új akció felvétele:** `ProposalAction` megvalósítás a `Proposals\Actions` alatt (típus, jogosultság, modul, `normalise`, `preview`, `execute`), a `ProposalActions::all()` listába, és egy `proposers()` eszköz a `BuiltInTools`-ban; előnézeti mezők a hu/en nyelvi fájlba (`ai::ai.actions.fields.*`).
- **Felület:** `/app/ai/actions` (`ai.actions.index`; `feature:ai.actions`, `auth`, `verified`, `tenant`, `entitlement:ai`, `ai.actions.approve`), `POST …/{id}/approve` és `…/reject` (percenként 30). Vue oldal: `resources/js/pages/ai/Actions.vue`; menü: „AI-javaslatok” (flag és jogosultság alapján).

## Készlet-elemző (K2) és magyarázó (K3 második fele)

A készlet-first kör (owner-döntés, 2026-12-19): **csak készletadat, személyes adat nem kerül a modell elé**. A megállapításokat **determinisztikus szabályok** adják, a modell csak magyaráz; semmi nem ír automatikusan.

- **`Stock\StockAnalyzer`** (bérlő-kontextusban, a hívó adja): az aktív telephelyek szintjeit (`LocationDirectory::all`, `StockLedger::levelsAt`) és a termék-telephely párok mozgás-előzményét (`StockLedger::history`, legfeljebb `history_limit` mozgás) olvassa, a sürgős alacsony készleteket a `LowStockMonitor::mostUrgent`-ből. Minden szám BCMath-sztring (3 tizedes), float nincs. Szabályok (küszöbök: `config/ai.php` `stock.*`, env `AI_STOCK_*`, alapértékek az alábbiak):
  - `negative_stock` (kritikus): a szint negatív.
  - `went_negative` (figyelmeztetés): a szint ma nem negatív, de az ablakban egy mozgás negatívba vitte (`resultedNegative`).
  - `jumping_stock` (figyelmeztetés): az ablakban (`window_days`, 30) egy mozgás mérete legalább `jump_factor` (10) × a mozgások mediánja, legalább `jump_min_movements` (5) mozgásnál.
  - `soon_out_of_stock`: a fedezet (készlet / napi átlagos kiáramlás) legfeljebb `soon_out_days` (7) nap; `critical_out_days` (3) alatt kritikus. Kiáramlás: `issue`, `channel_sale`, `production_consumption`; az átvezetés és a korrekció nem.
  - `fast_depletion` (figyelmeztetés): az utolsó `recent_days` (7) napi kiáramlás napi üteme legalább `depletion_factor` (2) × a korábbi napoké, és a friss ütemmel a fedezet legfeljebb `window_days`.
  - `reorder_suggestion`: a minimumszint alatti (vagy azon lévő) tételekre; javasolt mennyiség = hiány + napi átlagos kiáramlás × `reorder_days` (14). Nulla készletnél kritikus.
  - `dead_stock` (info): pozitív készlet, és `dead_stock_days` (90) napja nincs rá egyetlen mozgás sem.
- **A küszöbök induló, forrás nélküli üzemeltetési értékek** (a valós bérlői adaton mérés után finomítandók); az érvénytelen érték a megengedett sávra vagy az alapértékre esik vissza.
- **Korlátok:** legfeljebb `max_pairs` (100) termék-telephely pár kap előzmény-vizsgálatot (előbb a negatívak, majd váltva a legkisebb és a legnagyobb pozitív készletek), legfeljebb `max_findings` (200) megállapítás marad, a súlyosság szerint rendezve; a vágást a `truncated` jelzi. Ha egy pár előzménye a `history_limit`-nél nem ér vissza az ablak elejéig, a napi átlag a ténylegesen látott napokra számolódik.
- **Ismert korlát:** a `LowStockMonitor` csak a küszöbbel rendelkező tételeket adja, a többi tétel fedezete a mozgás-előzményből jön (pár-szintű lekérdezés, korlátozva). Az Inventory-nak nincs ablakos, termékenkénti mozgás-összesítő olvasója; ennek igénye a modul `AGENTS.md` „Szerződés-igények” pontjában van.
- **`stock_findings` eszköz:** a megállapítások sorai (típus, súlyosság, telephely, termék, számok), opcionális `kinds` szűrővel; a közös futtatón át (flag, csomag, jog, korlátozó, naplózás).
- **`Stock\StockAdvisor`** (szolgáltatás-belépő, `advise(bérlő, felhasználó, nyelv, profil)`): sorrend: `ai.tools` és `ai.stock-advice` flag, `ai` és `inventory` csomag, `ai.assistant.use` és `inventory.stock.view` jog (hívásonként a Core-tól, gyorsítótár törölve), majd bérlő-kontextusban az elemzés. A modell elé a legsúlyosabb legfeljebb 30 megállapítás kerül **csak azonosítókkal és számokkal** (nincs terméknév, ügyfél, ár; nincs eszköz a modellnek), JSON-válasz kéréssel; a rendszerprompt a bemenetet adatnak minősíti. A válasz kulcs → szöveg lista: csak az elküldött kulcsok fogadhatók el, kulcsonként az első, a szöveg vezérlőkarakter-mentes és legfeljebb 400 karakter; más formátum, vagy nem `stop` lezárás esetén `invalid_response`. **A modell hibája nem viszi el a megállapításokat**: a `StockAdvice` ilyenkor magyarázat nélkül, `unavailableReason`-nel adja vissza őket (`timeout`, `invalid_response`, `unavailable_live_model_disabled`, `unavailable_fake_in_production`, ...). A modell szövege megjelenítésre való, **nem megy műveletbe**; megjelenítéskor kezelendő nem megbízhatóként (escape-elt szöveg).
- **Audit:** `ai.stock_advice.generated` (`ai` eredet; darabszámok, profil, token-számok; a szöveg nem).
- **Flag:** `ai.stock-advice` (alapból KI; az `ai.tools` is kell hozzá). Élő modell csak az `ai.live-model` platformflaggel és az owner költségkeret-jóváhagyásával; a `fake` profil a fejlesztésben és a tesztben fut, élesben nem érhető el.
- **Ami nincs kipróbálva:** valódi modell, a megjelenítő oldal (K4), költségkeret-foglalás (K5), nagy adatmennyiség alatti futásidő.

## Készlet-tanácsok oldal (K4)

- **Útvonalak** (`feature:ai.stock-advice`, `auth`, `verified`, `tenant`, `entitlement:ai`): `GET /app/ai/stock` (`ai.stock.index`), `POST /app/ai/stock/explain` (`ai.stock.explain`, `throttle:6,1`), `POST /app/ai/stock/corrections` (`ai.stock.correct`, `throttle:30,1`). Mindhárom kéri az `ai.assistant.use` és az `inventory.stock.view` jogot (a hiányzó jog 403), és a szolgáltatás-belépő (`StockAdvisor::findings`/`advise`) újraellenőrzi a flaget, a csomagot és a jogot.
- **Az oldal:** a determinisztikus megállapítások (legfeljebb 100 sor, súlyosság szerint rendezve), termék- és telephely-névvel (a nevek csak a megjelenítéshez kellenek, a modell nem kapja őket), a számokkal és a vágás jelzésével. A magyarázat **csak a „Magyarázat kérése” gombra** kérődik (egy modellhívás; a hívás auditált); a választ egyszeri flash adja át a következő betöltésre, frissítéskor eltűnik, újabb kérés újabb hívás. Ha a modell nem elérhető, az oldal jelzi, a megállapítások maradnak.
- **Javaslat → jóváhagyás (C24):** a `negative_stock` sorokon „Javaslat nullára korrigálásra” gomb jelenik meg, ha az `ai.actions` és az `ai.tools` flag be van kapcsolva, és a felhasználónak megvan az `ai.actions.approve` és az `inventory.stock.manage` joga. A kattintás a `StockCorrections::proposeToZero`-t hívja, amely a **szerver oldalon újraolvassa** a szintet (a kliens csak telephely- és termék-azonosítót küld, mennyiséget nem), és ha az már nem negatív, `state_changed`-del elutasít; különben a `ProposalService::proposeAs` (flag, csomag, jog, ugyanazok, mint a jóváhagyásnál) `pending` `stock_adjustment` javaslatot hoz létre, és az oldal az `/app/ai/actions` jóváhagyó oldalra irányít. A készlet a jóváhagyásig nem változik; a jóváhagyás a C24 szerinti (csak a javaslattevő, újraellenőrzött jogok, zár az első). A modell szövege nem kerül a javaslatba.
- **Nincs automatikus írás, és nincs újrarendelési javaslat-gomb:** az újrarendelési javaslat (`reorder_suggestion`) csak tájékoztatás, mert ma nincs beszerzési rendelés vagy bevételezés műveletű javaslat-típus (a C24 egyetlen akciója a készletkorrekció); új típus külön szelet.
- **Navigáció:** a „Készlet-tanácsok” menüpont az `ai.stock-advice` flaggel és az `ai.assistant.use` joggal jelenik meg.
- **Ami nincs kipróbálva:** böngészőben az oldal (nem néztük meg képernyőn, a tesztek Inertia-prop szintűek), valódi modell, nagy adatmennyiség alatti futásidő.

## Modell-réteg (K3 alap)

Az AI-funkciók a modellt egy **adapter-szerződés** mögött érik el, hogy a szolgáltató és a modell konfigurációból cserélhető, és később új adapter adható hozzá a hívók módosítása nélkül (owner-döntés, 2026-12-19: platform által beállított, kulcsos API-s modell; bérlői saját kulcs nincs; lehessen másik gépen futó, helyi modell is).

- **Szerződés** (`FountainTrade\Ai\Llm`): `ModelProvider::complete(ModelRequest): ModelResponse`. A kérés: rendszerprompt, üzenetek (`user`, `assistant`, `tool`), opcionális eszközök (`ModelTool`: név, leírás, séma), kimeneti token-korlát (1–8192), hőmérséklet, JSON-kimenet kérése. A válasz: szöveg, eszközhívások (`ModelToolCall`), befejezés oka (`stop`, `tool_calls`, `length`, `other`), felhasználás (bemeneti és kimeneti token), a modell azonosítója. Hibánál `ModelProviderFailed` típusos okkal (`timeout`, `network`, `rate_limited` `retry_after`-rel, `unauthorized`, `bad_request`, `server`, `invalid_response`); az üzenet **soha nem tartalmaz** választörzset, kulcsot vagy URL-t.
- **Szolgáltató-regiszter** (`ProviderRegistry`): a `config/ai.php` `models.profiles` profiljaiból dolgozik; a `models.default` (env `AI_MODEL_PROFILE`, alap `fake`) a használt profil. Egy profil: `driver`, és a driver beállításai. Új adapter: `ProviderRegistry::extend('<driver>', fn (ProviderProfile): ModelProvider)`, majd egy új profil a konfigurációban; a hívók csak a profil nevét ismerik.
- **Adapterek:** `fake` (`FakeModelProvider`: forgatókönyv szerinti válaszok és hibák, a kéréseket rögzíti; **élesben (`APP_ENV=production`) nem érhető el**, `fake_in_production`) és `openai_compatible` (`OpenAiCompatibleProvider`: `POST {base_url}/chat/completions`; a hosted API-k és a másik gépen futó helyi modellek közös formátuma).
- **Az `openai_compatible` profil beállításai:** `base_url` (http vagy https, felhasználónév, jelszó, lekérdezés és töredék nélkül), `model`, `api_key` (opcionális: a helyi végpont kulcs nélkül is mehet; ha van, `Authorization: Bearer`), `timeout` (alap 30 mp, 1–300), `connect_timeout` (alap 5 mp), `retries` (alap 1, 0–3; csak időtúllépésnél, hálózati és 5xx hibánál; a 4xx és a 429 nem ismétlődik), `retry_delay_ms`, `json_mode` (a `response_format: json_object` csak kérésre és csak ha a profil engedi). Átirányítást nem követ, TLS-ellenőrzéssel megy. Az eszközhívás (`tools`, `tool_calls`) támogatott; a hibás vagy hiányos eszközhívás `invalid_response`, ahogy a válaszonkénti 16 hívásnál több, vagy a hívásonkénti 64 KiB-nál hosszabb argumentum-JSON is. A válasz szövege legfeljebb 32 000 karakter, a törzs legfeljebb 4 MiB.
- **Konfiguráció:** a `primary` (hosted) és a `local` (másik VPS) profil a gyökér `config/ai.php`-ban él, az értékek környezeti változók: `AI_PRIMARY_BASE_URL`, `AI_PRIMARY_MODEL`, `AI_PRIMARY_API_KEY`, `AI_PRIMARY_TIMEOUT`, `AI_PRIMARY_CONNECT_TIMEOUT`, `AI_PRIMARY_RETRIES`, `AI_PRIMARY_JSON_MODE`, és ugyanezek `AI_LOCAL_*` előtaggal. A kulcsok és az URL-ek nem kerülnek a tárba ([`docs/operations/secrets-inventory.md`](../../operations/secrets-inventory.md)); a `ProviderProfile` a beállításait kiíráskor (`print_r`, `var_dump`) nem mutatja.
- **Flag:** az élő adapterek az `ai.live-model` **platformflag** mögött vannak, alapból KI; a `fake` nem kéri. A flag nélkül `live_model_disabled`. A flag bekapcsolása előtt kell: owner-jóváhagyás a költségkeretre (TD20 pénzügyi rész), a modell-kulcs a `app.env`-ben, és a szolgáltató megőrzési és tanítási beállításának ellenőrzése.
- **Hatókör:** a készlet-first körben a modell elé személyes adat nem kerül, ezért a TD24 (al-adatfeldolgozó) ebben a körben nem releváns; ha később személyes adat kerülne a modell elé, újra előkerül.
- **Tesztelés:** az adaptert `Http::fake` ellen teszteljük (siker, eszközhívás, hibás állapotok, újrapróbálkozás, időtúllépés, hibás törzs, kulcs nem szivárog, rossz konfiguráció); a CI-ban valódi hívás nincs. **Valódi szolgáltatóval vagy helyi modellel nem próbáltuk ki**; az első élő hívás mérése az élesítés előtti owner-lépés.

## A hívásnapló és a korlátok (C22)

- **`ai_tool_calls`** (csak beszúrás; a modell `updating` eseménye kivételt dob; `tenant_id`-s, `BelongsToTenant`): `user_id`, `surface` (`mcp`, `assistant`), `token_key_id`, `conversation_id`, `tool` (ismeretlen eszköznél `(unknown)`), `risk`, `arguments_hash`, `outcome`, `reason` (géppel olvasható kód), `rows_returned`, `duration_ms`, `request_id`, `occurred_at`. Indexek: `(tenant_id, occurred_at)`, `(tenant_id, user_id, occurred_at)`, `(occurred_at)` a takarításhoz. A `user_id` nem idegen kulcs, hogy a felhasználó törlése ne akadjon a naplón.
- **Mit nem tárol:** a paraméterek és az eredmény tartalmát. Az `arguments_hash` a kanonizált (kulcsrendezett) bemenet HMAC-SHA-256 értéke az alkalmazás kulcsával, így a kis entrópiájú keresőszó nem fejthető vissza sima kivonat-táblával; a kulcs cseréje után a régi kivonatok már nem összevethetők (a napló célját ez nem érinti). A kivonat és a darabszám az egyetlen kapcsolat a hívás tartalmához.
- **Hibatűrés iránya (fail-closed):** ha a naplósor nem írható ki, a hívó nem kap adatot: `error`, `call_log_failed`; ha a `read_personal` találat Core hozzáférési naplója nem írható ki, `error`, `access_log_failed`. Ez **minden kimenetre** igaz, a megtagadásra és az érvénytelen hívásra is: az eszköz eredménye (és ha az eszköz már lefutott, az adat) csak a napló kiírása után szabadul fel, így adat nincs nyom nélkül. Következmény: a napló tárának (adatbázis) kiesésekor az AI-eszközök hibát adnak és nem szolgálnak ki adatot; ez szándékos. Az ok a naplóba nem írható, ezért a figyelés a `Log` bejegyzéseire (`ai.call_log_failed`, `ai.access_log_failed`) épül, ezekre riasztást kell kötni.
- **Korlátozók** (`ai.limits.*` konfiguráció, percenkénti rögzített ablak, a gyorsítótár-tárolóban): `user_per_minute` (alap 60), `key_per_minute` (alap 60, csak tokenes megbízónál), `tenant_per_minute` (alap 120). **Az alapértékek induló, forrás nélküli üzemeltetési értékek** (a terv 10.6 pontja 60 hívás/perc/token javaslatot ad, a felhasználói és bérlői érték a mérés után finomítandó). Az env a gyökér `config/ai.php`-ban olvasódik (a modul `config/ai.php`-ja az alapértékeket adja): `AI_TOOL_LIMIT_USER_PER_MINUTE`, `AI_TOOL_LIMIT_KEY_PER_MINUTE`, `AI_TOOL_LIMIT_TENANT_PER_MINUTE`. Az érvénytelen (1 alatti) érték az alapértékre esik vissza. A napi tokenplafon a C23-ban jön.
- **Megőrzés:** `ai.calls.retention_days` (alap 180, env `AI_TOOL_CALL_RETENTION_DAYS`; 0 kikapcsolja), a napi `ft:ai:prune-calls` (03:45; `--days`, `--dry-run`) törli az ennél régebbi sorokat; a Core megőrzési szabálya: `ai.tool_calls` (törlés, jogalap: jogos érdek). Bérlő törlésekor az `AiDataPurger` (`TenantDataPurger`) viszi a sorokat.
- **Érintetti jogok:** a napló nem tartalmaz személyes tartalmat, csak a felhasználó azonosítóját és a kivonatot; külön `PersonalDataSource`/`Eraser` ezért ebben a szeletben nincs, a megőrzési idő a védelem. A beszélgetés- és javaslat-adatokhoz (C24, C25) készül.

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

## Elfogadási feltételek (C22)

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 12 | sikeres, megtagadott, érvénytelen, hibás, ismeretlen eszközű és korlátozott hívás | a futtató lefut | mindegyik pontosan egy naplósort ad, a paraméterek és az eredmény tartalma nélkül (kanári-érték sem szerepel) | `ToolRunnerTest`, `RegisteredToolsTest` |
| 13 | `read` hatókörű megbízó | `search_customers` | `denied` (`scope_denied`), naplósor készül; a szélesebb hatókörrel fut | `RegisteredToolsTest` |
| 14 | a felhasználói, a token- vagy a bérlői korlát betelt | újabb hívás | `limited` (`rate_limited`, `retry_after`), az eszköz nem fut, a többi felhasználó, token és bérlő nem érintett | `ToolRunnerTest` |
| 15 | `search_customers` találattal | hívás | a Core hozzáférési naplójában `privacy.access.listed` bejegyzés, érték nélkül; találat nélkül nincs bejegyzés | `RegisteredToolsTest` |
| 16 | a naplósor vagy a hozzáférési napló kiírása hibázik | hívás | `error`, a válaszban nincs adat | `ToolRunnerTest` |
| 17 | a napló régi és friss sorokkal | `ft:ai:prune-calls` | csak a megőrzésen túli sorok törlődnek; `--dry-run` és a 0 napos beállítás nem töröl; a parancs ütemezett és a megőrzési szabály hivatkozik rá | `ToolCallRetentionTest` |
| 18 | két bérlő naplósorai | a bérlő törlése | csak az ő soraik törlődnek | `ToolCallRetentionTest` |
| 19 | felhasználó-azonosító jellegű bemeneti mező, 0, negatív vagy túl nagy `maxLength`/`maxItems`, nem lista vagy duplikátumos `required` | a definíció létrejön | `InvalidToolDefinition` | `InputSchemaTest` |
| 20 | nem szabad szöveges, hosszú vagy vezérlőkaraktert tartalmazó szövegmező | a kimenetszűrés fut | legfeljebb 500 karakter, vezérlőkarakter nélkül | `ToolRunnerTest` |
| 21 | 250 sort adó készlet-szerződés; 30 termék és `limit` 25 / 26 | `get_stock_levels`, `search_products` | 200, illetve 25 sor `truncated`-del; a 26-os `limit` `invalid` | `RegisteredToolsTest` |

## Elfogadási feltételek (C22b)

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 22 | `read_personal` eszköz, a megbízó felülete `mcp`, a hatóköre `read_personal`-t is tartalmaz | hívás | `denied` (`surface_denied`), naplósor készül, az eszköz nem fut; a `read` eszköz az `mcp` felületen fut | `ToolRunnerTest`, `SurfaceTest`, `RegisteredToolsTest` |
| 23 | szövegmező vezérlőkarakterrel (BEL, soremelés, tabulátor, NUL, DEL, C1) vagy érvénytelen UTF-8-cal, tömb elemében is | a séma ellenőriz | `invalid` (`invalid_input`); ékezetes szöveg elfogadott | `InputSchemaTest` |
| 24 | a felhasználó tagsága felfüggesztve két hívás között | `search_customers` újra | `denied` (`permission_denied`), nincs adat | `RegisteredToolsTest` |
| 25 | két bérlő azonos nevű vevője | `search_customers` az egyik bérlő nevében | csak a saját bérlő vevője; a másiké nem jelenik meg | `RegisteredToolsTest` |

## Elfogadási feltételek (C24)

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 26 | `propose_stock_adjustment` hívása | az eszköz lefut | csak `pending` javaslat jön létre; készlet és készletmozgás nem változik; a napló kockázati osztálya `write` | `ProposeStockAdjustmentToolTest` |
| 27 | `read` hatókör, vagy `mcp` felület | az eszköz hívása | `scope_denied`, illetve `surface_denied`, javaslat nincs | `ProposeStockAdjustmentToolTest` |
| 28 | a modell szabad szöveget vagy azonosítót ad (`note`, `reason`, `tenant_id`, `user_id`) | az eszköz hívása | `invalid`, javaslat nincs | `ProposeStockAdjustmentToolTest` |
| 29 | idegen bérlő terméke vagy raktárhelye, rossz vagy negatívba vivő mennyiség | az eszköz hívása | `invalid` a mező nevével | `ProposeStockAdjustmentToolTest`, `ProposalServiceTest` |
| 30 | a javaslat paraméterei | az adatbázis sora | a `payload` titkosított (nincs olvasható mező és érték) | `ProposalServiceTest` |
| 31 | jóváhagyás | végrehajtás | a tárolt paraméterekkel, a jóváhagyó mint szereplő, `ai_proposal` forrással, `ai` eredetű audittal; a második jóváhagyás `not_pending`, egy készletmozgás | `ProposalServiceTest` |
| 32 | másik felhasználó vagy másik bérlő javaslata | jóváhagyás vagy elutasítás | `not_found`, adat nem változik | `ProposalServiceTest`, `ActionProposalPageTest` |
| 33 | elutasított vagy lejárt javaslat | jóváhagyás | nem hajtódik végre; a lejárt `expired` lesz | `ProposalServiceTest` |
| 34 | a jog elvétele vagy a flag kikapcsolása a jóváhagyásig | jóváhagyás | `permission_denied` / `feature_disabled`, a javaslat `pending`, adat nem változik | `ProposalServiceTest` |
| 35 | a készlet a javaslat óta megváltozott | jóváhagyás | `state_changed`, a javaslat `failed`, adatváltozás nélkül | `ProposalServiceTest` |
| 36 | a javaslat előnézete | az oldal betöltődik | a szerver számolja a tárolt paraméterekből (jelenlegi, változás, új készlet) | `ProposalServiceTest`, `ActionProposalPageTest` |
| 37 | jogosultság nélküli felhasználó, kikapcsolt flag, vendég | az oldal és a döntési útvonalak | 403, 404, illetve átirányítás a belépésre | `ActionProposalPageTest` |
| 38 | lejárt `pending` és régi lezárt sorok | `ft:ai:expire-proposals` | a lejártak `expired`, a régiek törlődnek; `--dry-run` nem módosít | `ProposalServiceTest` |
| 39 | két bérlő javaslatai | a bérlő törlése | csak az ő soraik törlődnek | `ProposalServiceTest` |
| 40 | felhasználónként `max_pending` függő javaslat | újabb javaslat | `too_many_pending`, javaslat nincs; azonos paraméterekre ugyanaz a javaslat; **két egyidejű kérés is egyet hoz létre és a felső korlátot sem lépi túl**: a létrehozás tranzakciója előbb zárolja a javaslattevő `users` sorát (zár az első), és csak utána olvassa a duplikátumot és a darabszámot | `ProposalServiceTest`, `ProposeStockAdjustmentToolTest` |

## Feature flagek

| Flag | Cél | Bekapcsolás feltétele |
|---|---|---|
| `ai.tools` | az eszköz-réteg kapuja; minden későbbi AI-felület előfeltétele | alapból KI; először egy bérlőn (`ft:flag:enable ai.tools --tenant=<id> --reason=…`); a platformszintű kikapcsolás vészkapcsoló. Nincs belépési pontja a felületnek, ezért a bekapcsolás ma nem hoz látható változást |
| `ai.actions` | a műveletjavaslatok és a jóváhagyó oldal (C24); az `ai.tools` is kell hozzá | alapból KI; először egy bérlőn (`ft:flag:enable ai.actions --tenant=<id> --reason=…`); az útvonal a platformszintű flaget is kéri, ezért a bérlői bekapcsolás előtt platformszinten be kell kapcsolni. Valódi asszisztens-felület még nincs: a javaslatot ma csak az eszköz-réteg hívása hozza létre |

| `ai.stock-advice` | a készlet-magyarázó (`StockAdvisor`): a determinisztikus megállapításokhoz a modell szöveges magyarázatot ad, megjelenítésre; az `ai.tools` is kell hozzá | alapból KI; először egy bérlőn (`ft:flag:enable ai.stock-advice --tenant=<id> --reason=…`); a hívó felület (K4) még nincs, ezért a bekapcsolás ma nem hoz látható változást |
| `ai.live-model` | az élő modell-adapterek (hosted API, helyi `openai_compatible` formátumú végpont); a hamis szolgáltató nem kéri | alapból KI, **platformszintű** flag; csak az owner költségkeret-jóváhagyása és a kulcs beállítása után (lásd „Modell-réteg”) |

A tervezett további flagek (`ai.mcp-server`, `ai.assistant`) a saját szeletükkel kerülnek a `module.json`-ba.

## Táblák

Elkészült: `ai_tool_calls` (C22, lásd fent; migráció: `2027_01_09_100000_create_ai_tool_calls_table`, csak bővítő) és `ai_action_proposals` (C24; migráció: `2027_01_10_100000_create_ai_action_proposals_table`, csak bővítő, üres `down()`). Tervezett (`ai_` előtag, design 10.8): `ai_access_tokens` (C23), `ai_usage_entries`, `ai_budget_reservations` és a TD22 szerint `ai_conversations`, `ai_messages` (C25).

## Jogosultságok

A `docs/permissions.md` `## ai` szakasza a forrás. A C21 öt jogosultságot deklarál (`ai.assistant.use`, `ai.tokens.manage`, `ai.actions.approve`, `ai.usage.view`, `ai.settings.manage`); használatuk a C23–C26 szeletekben indul, az eszközök a katalógus-, készlet- és riportjogosultságokat kérik.

## Döntések

- A jogosultság-alapvonal a modul `module.json`-jában él, nem Core-módosítás (a C20 naplója szerint).
- **Eltérés a terv 10.9 táblájától:** az `ai.assistant.use` a Könyvelőnek a terv szerint ✓ lenne, de a Core `SystemRole::allowsPermission` a Könyvelőnek csak a `*.view` és `*.export` műveletű jogosultságot engedi (különben az alkalmazás nem indul, `InvalidPermissionDeclaration`). A jogosultság ezért ma csak a Tulajdonosé és a Vezetőé; ha a Könyvelő is használhatja, az Architekt-döntés (a `READ_ONLY_ACTIONS` bővítése `use`-zal, vagy a jogosultság átnevezése).
- A `requires` lista: `core`, `catalog`, `customers`, `inventory`, `pos` (a szerződésekre épülő eszközök miatt); a `channels` a C27-ben kerül hozzá.
- A `read_personal` hatókör **nincs alapból** egy megbízónál sem (`Principal` alapja: `read`); a hatókört a belépő felület (MCP-token, asszisztens-beállítás) adja a felhasználó tudatos jelölése alapján (C23, C26).
- A beszélgetések szövegének tárolása (TD22) nyitott; a C25 alapértelmezése a tárolás nélküli megoldás.

## Nyitott feladatok

- C25–C27; C23 (TD23, TD25 döntésre vár), C28 (TD20, TD24).
- Az `ai.tools` flag törlésének tervezett kiadása: a platformszintű bekapcsolás után (`ft-feature-flags`).
