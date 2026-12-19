# Ai modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak az Ai modulra vonatkozik.

## Felelős

- Ügynök: **AI-sáv** (a terv: `docs/modules/Channels/design.md` 10. pont, szeletek: `docs/modules/Channels/slices.md` C21–C28). Ág: `module/ai/<feladat>`. Egy szelet = egy PR; egyszerre egy PR lehet a CI-ban.
- A `Contracts`, a Core és más modulok szerződéseit az **Architekt** változtatja; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A szabályozott belépő, amelyen egy nyelvi modellre épülő asszisztens a bérlő adataihoz fér. Közös **eszköz-réteg** (nyilvántartás és futtató) az összes felületnek; az MCP-belépő, a műveletjavaslatok, az asszisztens-motor és a felület későbbi szeletek. Minden funkció feature flag mögött, alapból kikapcsolva (ma: `ai.tools`).

## Szabályok

- Az eszköz csak más modul `Contracts` felületét hívja; ahol nincs író szerződés, ott az eszköz nem ír. Szabad lekérdezés (SQL) nincs.
- A bérlő és a felhasználó **kizárólag a `Principal`-ból** jön, soha nem a modell paraméteréből; az eszköz sémájában nincs bérlő-azonosító (a `ToolDefinition` ezt kikényszeríti).
- Eszköz csak a `ToolRunner`-en át fut, és minden hívás egy `ai_tool_calls` sort ad (tartalom nélkül; ha a sor nem írható, nincs adat a hívónak). A futtató sorrendje: flag (`ai.tools` és az eszköz flagje), csomag (`ai` és az eszköz modulja), felület (`Surface::allows`: `read_personal` és `write` csak az `assistant` felületen, amíg a TD23 az MCP-t nem dönti el), hatókör, jogosultság (hívásonként a Core-tól, a gyorsítótár törölve), korlátozó (felhasználó, token, bérlő; `limited`), sémaellenőrzés (ismeretlen mező elutasítva), végrehajtás bérlő-kontextusban, kimenetszűrés (mező-engedélylista, sorkorlát, minden szövegmező hosszkorlátja és vezérlőkarakter-szűrése, a szabad szövegek jelölése). A `read_personal` eszköz kötelezően megnevezi a személyes adat tárgyát (`personalSubject`), és találatnál a hozzáférési naplóba ír.
- Modell-réteg (K3 alap, 2.4.0): a modell csak a `Llm\ModelProvider` szerződésen át érhető el; a profilok a `config/ai.php` `models.profiles` alatt vannak (`fake`, `primary`, `local`), új adapter a `ProviderRegistry::extend`-del jön. Az élő adapterek az `ai.live-model` platformflag mögött (alapból KI), a hamis szolgáltató élesben nem érhető el. A kulcs, az URL és a választörzs sem hibaüzenetbe, sem naplóba nem kerül. A kör: csak készletadat, személyes adat nem kerül a modell elé.
- Készlet-elemző (2.5.0): a `Stock\StockAnalyzer` determinisztikus szabályokkal (negatív, negatívba ment, ugráló, hamarosan elfogyó, gyorsuló fogyás, újrarendelés, álló készlet) állít elő megállapításokat a `LocationDirectory`/`StockLedger`/`LowStockMonitor` szerződésekből (BCMath, korlátos); a `stock_findings` eszköz és a `Stock\StockAdvisor` (`ai.stock-advice` flag) ezt adja tovább. A modell csak magyaráz, csak azonosítókat és számokat kap (név, ügyfél, ár nem), a szövege megjelenítésre való és nem megy műveletbe; a hibája nem viszi el a megállapításokat.
- Készlet-tanácsok oldal (2.6.0): `/app/ai/stock` (`ai.stock-advice` flag; megállapítások, magyarázat csak gombnyomásra, `negative_stock` sorról javaslat nullára korrigálásra a C24 jóváhagyó oldalára; a szerver újraolvassa a szintet, a kliens mennyiséget nem küld). Új `ProposalService::proposeAs` (felhasználói belépő: flag, csomag, jog, mint a jóváhagyásnál).
- C24 (2.3.0): az AI írást csak **javasolhat**: az író eszköz (`proposers()`, ma `propose_stock_adjustment`) `pending` sort hoz létre az `ai_action_proposals` táblában (titkosított paraméterek), és semmit nem módosít; a jóváhagyás kizárólag a `/app/ai/actions` oldalon, belépett munkamenetből, a javaslattevő által történik (`ai.actions.approve` és az akció saját jogosultsága, újraellenőrizve; zár az első, egy tranzakcióban; kétszer nem hajtódik végre), szerveroldali előnézettel, `ai` eredetű audittal. Szabad szöveg nem megy át a modell és a készletmozgás között. Flag: `ai.actions` (alapból KI). Lásd `docs/modules/Ai/details.md`, „Műveletjavaslat és jóváhagyás”.
- Felületkorlát és bemenet (C22b, 2.2.1): a `read_personal` és a `write` eszköz az `mcp` felületen `surface_denied`-et kap (a szabály a `Surface::allows`-ban él; engedése a TD23 döntése, kódváltozás); a szöveges bemenet nem tartalmazhat vezérlőkaraktert. A naplóírás hibája minden kimenetnél fail-closed (`call_log_failed`, `access_log_failed`): a naplókiesés nem szolgál ki adatot, a figyelés a `ai.call_log_failed` / `ai.access_log_failed` bejegyzésekre épül.
- Új eszköz: `BuiltInTools::all()`-ba kerül, és a `modules/Ai/tests/RegisteredToolsTest.php` `scenario()` metódusába egy forgatókönyv is kell (két bérlőre azonosítható adat és érvényes bemenet); a nyilvántartásból generált tesztek (séma, két bérlős elkülönítés, jog, flag, csomag, mező-engedélylista, sorkorlát) minden eszközre lefutnak, forgatókönyv nélkül a regisztrációs teszt hibázik.
- Titok, token és a modell által adott szöveg nem kerül naplóba; az eszköz hibájáról csak az eszköz neve és a kivétel osztálya.
- Tulajdonosi döntésre váró kérdésre (`docs/modules/Channels/owner-decisions.md`: TD20, TD22–TD25) nem építünk; élő modellhívás és szolgáltatói kulcs owner-jóváhagyás nélkül nincs.

## Szerződés-igények

- **SZ15 (Inventory, nem sürgős):** olvasó szerződés az ablakos, termékenkénti mozgás-összesítőhöz (kiáramlás, érkezés, darabszám időablakonként, több termékre egyszerre) és a negatív szintek listájához; ma a `StockAnalyzer` pár-szintű `StockLedger::history` hívásokból dolgozik (korlátos: `max_pairs`).
- SZ11 (audit eredet) kész (C20, `AuditOrigin`). SZ12 (olvasó szerződések eszközönként): a C21 eszközeihez nem hiányzik semmi; a `sales_summary` a Pos `SaleReportSource` szerződésére épül (a Reportsnak nincs `Contracts` felülete). Nyitott: SZ9 (közös token-kód, állásfoglalás, C23), SZ14 (al-adatfeldolgozó, C28).

## Részletek és napló

[`docs/modules/Ai/details.md`](../../docs/modules/Ai/details.md) és a [`handoff/`](../../docs/modules/Ai/handoff) bejegyzései; a munka végén új fájlt írj (szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md)).
