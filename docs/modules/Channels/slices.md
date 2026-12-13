# Channels modulcsalád – megvalósítási szeletek

Állapot: **tervezet, 2026-12-12.** A terv: [`design.md`](design.md); a tulajdonosi döntések: [`owner-decisions.md`](owner-decisions.md). A C0 szelet készül (PR a nyitott PR-ok sorára vár); a többi nem indult el.

## Hogyan kell olvasni

- **Egy szelet = egy PR = egy ág** (`module/channels/<feladat>`, `module/ai/<feladat>`; az Architekt szeleteinél külön ág). A szeleteket egy fejlesztő szál **egymás után** valósítja meg; a sorrend a számozás, kivéve ahol a „Függ” oszlop mást enged.
- **Méret:** S = legfeljebb 1 munkanap, M = 1,5–2,5, L = 3–4. A becslés egy ügynök-munkamenet és az átnézés együtt; a QA-javítások PR-ja nincs benne. L-nél nagyobb szelet nincs: ha egy szelet megvalósítás közben nagyobbnak bizonyul, ketté kell vágni, nem összevonni.
- **Minden szeletre érvényes, külön nem ismételt feltételek** ([`definition-of-done.md`](../../definition-of-done.md)): tesztek a változásra (HTTP-teszt minden végpontra, bérlő-elkülönítés, jogosultsági mátrix az érintett cellákra); audit minden állapotváltoztató műveletre; en és hu fordítás (`ft:i18n:check`); új kódban nincs magyarázó megjegyzés, `declare(strict_types=1)`; csak bővítő migráció a saját modulban; flag alapból ki, kikapcsolva 404; a `details.md` érintett szakaszai és az elfogadási feltételek táblája (Adott / Amikor / Akkor) frissítve; napló-bejegyzés a `docs/handoff/entries/` és a `docs/modules/<Modul>/handoff/` alatt, changelog-részlet a `modules/<Modul>/changelog.d/` alatt; zöld `docker compose run --rm ci` és `CI Gate`; a jelentésben külön: mi lett lefuttatva, mi nincs kipróbálva.
- **Munkamenet eleje:** a gyökér `AGENTS.md`, a [`design.md`](design.md) hivatkozott pontjai, a modul `AGENTS.md`-je és `details.md`-je, a `handoff/` utolsó bejegyzései; a megfelelő skillek (`ft-module-scaffold`, `ft-module-boundaries`, `ft-tenancy`, `ft-migrations`, `ft-security`, `ft-testing`, `ft-i18n`, `ft-feature-flags`, `ft-handoff`).
- **Migráció egyszerre csak egy ágon** indulhat egy modulban; a Manufacturing szál ugyanebben a tárban dolgozik, ezért **egyszerre egy PR lehet a CI-ban**.
- A szelet **nem dönt el tulajdonosi kérdést**: ahol a „Függ” oszlop TD-t említ, ott a szelet a javaslat szerinti alapértelmezéssel csak akkor indulhat, ha a Tulajdonos a javaslatot elfogadta vagy mást döntött. A „blokkoló” jelölésű döntés nélkül a szelet nem indul.

## A) Webshop-csatorna (C0, C1a–C1c, C2–C15)

| Szelet | Cím | Flag | Függ | Méret |
|---|---|---|---|---|
| C0 | Architekt: Core és Inventory előkészítés | – | TD4, TD5 (blokkoló: TD5 csak a korlátkulcsra) | M |
| C1a | `channels` modulváz és a csatlakozó-felület szerződései | – | C0 | M |
| C1b | Hamis csatlakozó és a csatlakozó szerződéses tesztkészlete | – | C1a | S |
| C1c | Felület-váz, jogosultságok, fordítás, skill | `channels.connections` | C1a | M |
| C2 | WooCommerce tesztkörnyezet és mérés | – | TD2 (nem blokkol) | M |
| C3 | Kapcsolat, kézi párosítás, titoktár, célcím-védelem | `channels.connections` | C1b, C1c; TD7 | L |
| C4 | `channels-woocommerce` motor: kliens, ellenőrzés | `channels.connections` | C1b, C2, C3 | M |
| C5 | Termék-összerendelés és varázsló | `channels.connections` | C4 | L |
| C6 | Kimenő motor, készletszinkron, árnyék mód | `channels.stock-sync` | C5; SZ3 (kényelmi); TD11 | L |
| C7 | Ár-szinkron | `channels.price-sync` | C6 | M |
| C8 | Webhook-fogadó, bejövő napló, titokrotáció | `channels.orders` | C4; TD8 | L |
| C9 | Rendelés-átvétel, lekérdezés, rendelés-tár | `channels.orders` | C8; TD9, TD10, TD15 | L |
| C10 | Jóváhagyás, elutasítás, készletcsökkentés | `channels.orders` | C9; SZ2 (kényelmi); TD16 | M |
| C11 | Szinkron-monitor, egyeztetés, értesítések, megőrzés | a meglévők | C6, C9 | L |
| C12 | Termék közzététele a boltban | `channels.product-publish` | C7; SZ8; TD13 | L |
| C13 | Vevő-összekötés és számlapiszkozat | `channels.order-documents` | C10; SZ5, SZ6; TD12 (blokkoló) | M |
| C14 | Pilot-keményítés: terheléses mérés, engedélyező párosítás, üzemeltetés | – | C11; pilot-tapasztalat | L |
| C15 | Saját csatlakozó-bővítmény párosítása | `channels.plugin-pairing` | C3; TD1, TD3 (blokkoló) | külön terv |

Összesen (C0–C14): kb. 33–41 munkanap. Mérföldkövek: **első használható állapot** a C0–C6 után (párosítás, összerendelés, készletszinkron árnyék módban, kb. 15–19 nap); **rendelések** a C8–C10 után; **üzemeltethető** a C11 után.

### C0 – Architekt: Core és Inventory előkészítés

- **Cél:** a csatorna-modulok előfeltételei a közös rétegekben (design 4.5: SZ1, SZ2, SZ3).
- **Érintett:** `modules/Core` (`PlanSeeder`: a `channels` modul azokban a csomagokban, ahol a `channels-woocommerce` van; adatmigráció a már telepített csomagsorokra, a Manufacturing M0 mintája; a kapcsolatszám-korlát kulcsa a TD5 szerint); `modules/Inventory` (`StockMovementReason::ChannelSale`, `ChannelReturn`: a kézi űrlap nem fogadja, fordítás, riport-címke; több termék készletszintjét adó olvasó szerződés); `docs/modules/Core/details.md`, `docs/modules/Inventory/details.md`.
- **Nem része:** a `channels` modul mappája; bármilyen csatorna-logika.
- **Elfogadás:** (1) a `channels` modul az Üzlet, Prémium és Barát csomag bérlőinek jár, a Start csomagnak nem (teszt a seederre és a migrációra); (2) az új mozgás-okok a kiadás szabályait követik (negatív, lejárt tételből nem vesz), a kézi mozgásűrlap 422-vel elutasítja őket; (3) az új olvasó szerződés N termékre egy lekérdezéssel válaszol (lekérdezésszám-teszt 3 és 27 termékkel), bérlő-kontextus nélkül `MissingTenantContext`; szerződéses teszt jár hozzá; (4) a phpat-szabályok változatlanok.

### C1a – `channels` modulváz és a csatlakozó-felület szerződései

- **Cél:** a modul betöltődik, és a csatlakozó-felület (csak típusok, megvalósítás nélkül) létezik (design 4.1–4.3).
- **Érintett:** új `modules/Channels/` (`module.json`: `requires` core, catalog, inventory; a `channels.*` flagek; jogosultság még nincs; `composer.json`, szolgáltató, üres `CHANGELOG.md`, rövid `AGENTS.md`); gyökér `composer.json` (a modul a `require` listában); `Contracts\ConnectorRegistry` és megvalósítása, `ChannelConnector`, `ConnectorCapabilities`, `ConnectionAccess`, `PushResult`, `ConnectorFailure` és a DTO-k (`OutboundStock`, `OutboundPrice`, `OutboundProduct`, `RemoteProduct`, `RemoteOrder`, `StoreProfile`, `InboundNotice`); `docs/module-overview.md` sor.
- **Nem része:** útvonal, oldal, jogosultság, fordítás, hamis csatlakozó, tábla.
- **Elfogadás:** (1) `docker compose run --rm ci` zöld, phpat 0 hiba; az alkalmazás a modullal elindul (`InvalidModuleManifest` nélkül); (2) a `ConnectorRegistry` ismeretlen kulcsra domain kivételt ad, kétszeri regisztrációra hibát (egységteszt); (3) a DTO-k `final readonly`, a `ConnectionAccess` nem sorosítható és a hitelesítő adata `#[SensitiveParameter]` (teszt: a sorosítás kivételt ad, a `var_export` és a kivétel üzenete nem tartalmazza az értéket); (4) a gyökér `AGENTS.md` nem nő 32 KiB fölé (`sh scripts/check-agents-size.sh`).

### C1b – Hamis csatlakozó és a csatlakozó szerződéses tesztkészlete

- **Cél:** a közös mag a valódi bolt nélkül tesztelhető; a csatlakozók viselkedését egy közös tesztkészlet rögzíti (design 12.1, 12.2).
- **Érintett:** `modules/Channels/tests` (`FakeConnector`: memóriabeli bolt termékekkel és rendelésekkel, vezérelhető hibákkal: 429 `Retry-After`-rel, 5xx, időtúllépés, részleges köteg, eltűnt termék, bizonytalan kimenetű létrehozás; hívásszámlálók); elvont `AbstractChannelConnectorContract` (a `ChannelConnector` minden műveletére: siker, a `ConnectorFailure` okai, tételenkénti `PushResult`, lapozás), amelyet a `FakeConnector` tesztje örököl; rövid leírás a `details.md`-ben arról, hogyan köti be egy motor-modul ugyanezt a készletet.
- **Nem része:** alkalmazáskód a modul `src/` mappájában a C1a típusain túl; HTTP-hívás.
- **Elfogadás:** (1) a `FakeConnector` átmegy a szerződéses tesztkészleten; (2) a készlet (az absztrakt `AbstractChannelConnectorContract`, `modules/Channels/tests/Support`) úgy van megírva, hogy a C4 WooCommerce-csatlakozója változtatás nélkül örökölheti (a csatlakozót gyártó metódus az egyetlen felülírandó pont); (3) a hamis csatlakozó élesben nem regisztrálódik (csak a teszt-névtérben él, a szolgáltató nem ismeri); (4) minden vezérelhető hibára van legalább egy teszt.

### C1c – Felület-váz, jogosultságok, fordítás, skill

- **Cél:** a modul megjelenik az ügyfélfelületen a kapuk mögött; a jogosultsági mátrix és a csatorna-skill létezik (design 9.1, 9.3).
- **Érintett:** `modules/Channels`: `module.json` jogosultságok (a 9.1 nyolc jogosultsága), útvonalak, üres áttekintő oldal `/app/channels` és súgó-váz (Inertia), navigáció a `channels.connections` flag és a `channels.connections.view` jog mögött, `lang/en` és `lang/hu`; `docs/permissions.md` `## channels` szakasz; a modul `AGENTS.md`-jének „Szerződés-igények” szakasza (SZ1–SZ10, SZ13); `.ai/skills/ft-channel-connector/SKILL.md` (a terv 20. pontja szerinti skill, röviden: csatlakozó-képességek, kívánt állapot, újraolvasás, titokszabályok) és `docs/project-skills.md` sora.
- **Nem része:** tábla, kapcsolat, bármilyen HTTP-hívás a bolt felé.
- **Elfogadás:** (1) az áttekintő oldal 404 kikapcsolt flagnél, 403 jog nélkül, 403 csomag nélkül (a Core `entitlement:` middleware konvenciója, ahogy a Manufacturing útvonalai is; a Core nem változik); idegen bérlő kontextusában nem érhető el; (2) a jogosultsági mátrix tesztje a `permissions.md` új szakaszából fut, minden cellára; (3) `ft:i18n:check` zöld, a felületen a Vendolum név szerepel; (4) a skill a `docker compose run --rm boost` után települ, a generált Boost-blokk kézi szerkesztése nélkül; (5) a gyökér `AGENTS.md` és a modul `AGENTS.md`-lánca a 32 KiB-os korlát alatt marad.

### C2 – WooCommerce tesztkörnyezet és mérés

- **Cél:** rögzített, újraépíthető WooCommerce-környezet, és a design 17. pontjának 1–8. kérdésére **mért** válasz, fixture-ökkel. Alkalmazáskód nem készül.
- **Érintett:** új `ops/woocommerce-sim/` (compose: WordPress és WooCommerce pontos verzióval és digesttel, MariaDB a projekt rögzített verziójával, automata telepítés és mintaadat WP-CLI-vel, helyi tanúsítványkiadóval aláírt TLS-proxy, egészség-ellenőrzés; `README.md`); `docs/modules/Channels/woocommerce-measurements.md` (kérdésenként: a nyers kérés és a válasz alakja, titok és valódi adat nélkül; a választott verziók és a kiválasztás indoka); `modules/ChannelsWooCommerce` még nincs, ezért a fixture-ök ideiglenesen `modules/Channels/tests/Fixtures/WooCommerceResponses/` alatt (a C4 átveszi).
- **Nem része:** kliens-kód; CI-job (a C14 dönt róla).
- **Elfogadás:** (1) `docker compose -f ops/woocommerce-sim/compose.yaml up` után az egészség-ellenőrzés zöld; két újraépítés azonos image-digestet ad; (2) a mérési dokumentum a 17. pont 1–8. kérdésének mindegyikére tartalmaz mért választ vagy „nem mérhető itt, mert …” megjegyzést; (3) a fixture-ök a mért válaszok alakját követik, kitalált tartalommal (nincs bennük kulcs, titok, valódi név vagy e-mail-cím); (4) a design azon állításai, amelyeket a mérés megcáfol, a `design.md`-ben javítva, a változás a naplóban felsorolva; (5) a jelentés külön mondja meg, mi nincs megmérve (élő tárhely, biztonsági bővítmények).
- **Megjegyzés:** ha a Tulajdonos ad saját tesztboltot (TD2), a mérés azon megismételhető; a hozzáférést nem chatben, hanem a titokkezelő úton kell átadni.

### C3 – Kapcsolat, kézi párosítás, titoktár, célcím-védelem

- **Cél:** kapcsolat létrehozása, kézi kulcsos párosítás, ellenőrzés, megerősítés, szüneteltetés, visszavonás és újrapárosítás, a hamis csatlakozóval (design 5., 6., 9.4, 9.5).
- **Érintett:** `modules/Channels`: migrációk (`channels_connections`, `channels_connection_locations`, `channels_pairings`), modellek (`BelongsToTenant`, `encrypted` castok, `$hidden`), `Connections` szolgáltatás (állapotgép, zárolás, idempotencia), `SafeOutboundUrl` (célcím-védelem), `ConnectionAccess` képzése, események és `RecordChannelsAudit`, `ChannelsDataPurger`, `Contracts\ConnectionDirectory`; HTTP: `GET/POST /app/channels/connections`, `GET /connections/{id}`, `POST …/pair`, `…/verify`, `…/confirm`, `…/pause`, `…/resume`, `…/revoke`; Inertia-oldalak (lista, részletező, párosító űrlap, megerősítő lépés); `docs/app-key-rotation.md` (új titkosított mezők).
- **Nem része:** valódi WooCommerce-hívás (C4); webhook (C8); engedélyező hivatkozás (C14).
- **Elfogadás:** (1) a teljes állapotgép táblázatos tesztje; érvénytelen átmenet 422 (`invalid_transition`), ismételt hívás idempotens (nincs új audit); (2) a kulcs és a titok titkosítva tárolódik, a válaszokban, az Inertia-propban, az auditban és a naplóban nem szerepel (kanári-teszt ismert értékkel); a felület csak az ujjlenyomatot mutatja; (3) privát, helyi, link-local és IPv6 helyi címre feloldódó bolt-cím, `http://` cím és átirányítás elutasítva kimenő hívás nélkül, egyforma hibaüzenettel; (4) `active` állapot csak sikeres ellenőrzés **és** tulajdonosi megerősítés után érhető el; (5) visszavonás után a titkok törlődnek, új hívás nem indul; újrapárosítás után a kapcsolat azonosítója változatlan; (6) a `channels.connections.manage` végpontok a kétfaktoros követelmény (`RequireTwoFactor`) és a jelszó-megerősítés mögött vannak (TD7 szerint); (7) két bérlő és két kapcsolat elkülönítési tesztje; a purger minden új táblát ürít; (8) kapcsolatszám-korlát a TD5 szerinti kulccsal (`LimitExceeded` → 422); (9) a szolgáltatás-tesztek között bérlő-elkülönítés: A bérlő kontextusában B kapcsolata nem olvasható és nem módosítható (a szolgáltatás belépési pontjain, nem csak a HTTP-n); (10) a csatlakozó hibáinak és az idempotencia-ütközésnek (`publish_key_conflict`, `link_conflict`) HTTP 4xx (422) leképezése a szolgáltatási rétegben, kimenő hívás nélkül.

### C4 – `channels-woocommerce` motor: kliens és ellenőrzés

- **Cél:** a WooCommerce-csatlakozó a közös felületre, az ellenőrző hívással és a terméklista olvasásával (design 4.3, 12.2).
- **Érintett:** új `modules/ChannelsWooCommerce/` (`module.json`: `name` `channels-woocommerce`, `requires` core, channels; saját tábla és jogosultság nélkül; `composer.json`, szolgáltató, amely a csatlakozót regisztrálja); REST-kliens a Laravel HTTP-kliensével (új Composer-függőség nélkül), időkorlátokkal, a `SafeOutboundUrl`-on át; `verify()` (bolt profilja: név, pénznem, adóbeállítás, verzió), `listProducts()`; a hibák leképezése `ConnectorFailure` okokra; a fixture-ök átvétele a C2-ből; `docs/module-overview.md` sor.
- **Nem része:** írás a boltba; webhook.
- **Elfogadás:** (1) a csatlakozó a HTTP-fake-kel átmegy **ugyanazon** a szerződéses tesztkészleten, mint a `FakeConnector`; (2) 401, 403, 404, 429 (`Retry-After`-rel), 5xx, időtúllépés, érvénytelen JSON és túl nagy válasz mind a megfelelő `ConnectorFailure` okot adja, a válasz törzse nélkül; (3) a kérés fejlécei és a hitelesítő adatok nem kerülnek a naplóba és a kivételbe (kanári-teszt); (4) a párosítás a C3 felületén a `ops/woocommerce-sim` boltjával **kézzel végigpróbálva**, a jelentésben rögzítve (ha nem történt meg, a jelentés ezt külön kimondja); (5) a modul nem hivatkozik a Catalogra, az Inventoryra és a mag belső osztályaira (phpat).

### C5 – Termék-összerendelés és varázsló

- **Cél:** a bolt és a Vendolum termékeinek összerendelése cikkszám és vonalkód szerint, kézi javítással (design 7.10).
- **Érintett:** `modules/Channels`: migráció (`channels_product_links` a design 5. pontja szerinti teljes oszlopkészlettel, a C12 közzétételi oszlopaival együtt, hogy később ne kelljen oszlopot módosítani; `channels_sync_runs`, `channels_sync_cursors`), a varázsló futása sor-feladatként (lapozva, folytatható, megszakítható; `TenantAware`, `RequiresFeature`), a futás ideiglenes adatainak tárolása és törlése, párosító logika; HTTP és oldalak: varázsló (négy csoport, jóváhagyás egyben vagy válogatva), összerendelés-lista (keresés, állapot-szűrő, lapozás), kézi összerendelés és kizárás; hivatkozás-védelem a termék törlésére (design 5., megjegyzések).
- **Elfogadás:** (1) egyező cikkszám → „egyező”; ismétlődő vagy üres cikkszám → „kétértelmű”, automatikusan nem rendelődik össze; (2) egy termék kapcsolatonként egyszer, egy bolti termék egyszer rendelhető össze (egyedi kulcs, ütközés 422 `link_conflict`); (3) 5 000 hamis bolti termékkel a futás lapozva megy, a memóriahasználat nem nő a termékszámmal, megszakítás után folytatható; a futás végén az ideiglenes adat törlődik; (4) az összerendelés semmit nem küld a boltba (a hamis csatlakozó íráshívás-számlálója 0); (5) a lista lekérdezésszáma független az elemszámtól; (6) archivált vagy törölt termék összerendelése `excluded` lesz (a Catalog eseményére).

### C6 – Kimenő motor, készletszinkron, árnyék mód

- **Cél:** a kívánt állapotú kimenő sor és küldő, készletre, árnyék és éles módban (design 7.1, 7.2, 7.4–7.6).
- **Érintett:** `modules/Channels`: migráció (`channels_outbound_items`), a `StockChanged` figyelője (megjelölés), `OutboundQuantity` (számítás: telephelyek, tartalék, kerekítés; a nyitott rendelések levonása a C9-ben kapcsolódik be, itt a csatolási pont készül el), `DispatchOutbound` feladat (igénylés, kötegelés, tételenkénti eredmény, visszalépés, hibasor, 429, megszakító), ütemezés; a motor-modulban `pushStock()`; beállítások (telephelyek, tartalék, késleltetés, kapcsolatonkénti sebességkorlát); élesítés (`shadow` → `live`) megerősítéssel és indokkal; az eltéréslista egyszerű nézete; parancsok: `ft:channels:pause|resume`.
- **Elfogadás:** a design 12.4 táblájának 1–4. sora, továbbá: (5) küldés közbeni újabb készletváltozás után a következő kör a friss értéket küldi (a siker nem törli az újra megjelölt sort); (6) részben sikeres köteg: a sikeres tételek lezárulnak, a hibásak a saját szabályuk szerint ismétlődnek; (7) 401 után a kapcsolat `auth_failed`, a tételek megmaradnak; 404 után az összerendelés `broken`; 8 sikertelen próba után hibasor és `SyncItemFailed`; (8) öt egymást követő hívás-hiba után `degraded`, próbahívás siker után `active`; (9) kikapcsolt `channels.stock-sync` flag mellett a feladat nem hív (a megjelölés megmarad); (10) a feladat sorosított állapotában nincs titok; (11) két bérlő tételei nem keverednek, a `TenantFairness` érvényesül (a feladat `TenantAware`); (12) az 1.x `wc_push_queue` üzleti szabályainak átnézése a TD28 válasza szerint megtörtént, az eltérések a naplóban felsorolva (design 17. pont, 19.); ha az 1.x kód nem elérhető, a napló ezt kimondja.

### C7 – Ár-szinkron

- **Cél:** az eladási ár kiküldése a bolt adóbeállítása szerint (design 7.3).
- **Érintett:** `modules/Channels` (a `ProductPriceChanged` figyelője, `OutboundPrice` számítás: bruttó vagy nettó, pénznem-ellenőrzés; mezőnkénti igazságforrás beállítása), a motor-modulban `pushPrices()`; az eltéréslista ár-oszlopa.
- **Elfogadás:** (1) „az árak tartalmazzák az adót” beállítású boltba a bruttó, különben a nettó ár megy ki, a legkisebb egységből lebegőpont nélkül alakítva; (2) eltérő pénznemű kapcsolaton az ár-szinkron nem kapcsolható be (422 `currency_mismatch`), a készletszinkron működik; (3) ár nélküli termék tétele `rejected` (`price_missing`), nem megy ki 0; (4) ha a mező igazságforrása a bolt, ár-tétel nem keletkezik; (5) árnyék módban hívás nincs, az eltérés látszik; (6) az akciós ár viselkedése a C2 mérése szerint dokumentálva és tesztelve.

### C8 – Webhook-fogadó, bejövő napló, titokrotáció

- **Cél:** hitelesített, visszajátszás ellen védett, állapotmentes webhook-belépő és a webhookok kezelése a boltban (design 7.7, 6.4, 6.5).
- **Érintett:** `modules/Channels`: migráció (`channels_inbound_events`), állapotmentes útvonal `POST /api/channels/v1/hooks/{webhook_key}` (törzskorlát, korlátozók a modul szolgáltatójában), `ProcessInboundEvent` feladat (itt még csak naplóz és `ignored`-re zár, a rendelés-feldolgozás a C9), webhook-regisztráció az `active` állapotba lépéskor és eltávolítás visszavonáskor, titokrotáció 24 órás átfedéssel, `ft:channels:doctor`; a motor-modulban `registerWebhooks()`, `removeWebhooks()`, `verifyWebhook()`.
- **Elfogadás:** a design 12.4 táblájának 5. és 7. sora, továbbá: (3) az aláírás a nyers törzsön, állandó idejű összehasonlítással ellenőrződik; az átfedés alatt a régi és az új titok is érvényes, utána csak az új; (4) ismeretlen kulcs, visszavont kapcsolat és kikapcsolt flag egyforma 404; (5) 1 MB-nál nagyobb törzs 413; (6) a napló nem tárol törzset; (7) a végpont nem ad `Set-Cookie` fejlécet, és nincs a CSRF-védett útvonalak között; (7a) a visszajátszás elleni védelem a design 7.7 szerint korlátozott: a változatlan ismétlés `ignored`, a módosított kézbesítés-azonosítójú ismétlés sem visz be adatot, és ugyanarra a rendelésre 10 másodpercen belül legfeljebb egy újraolvasás indul (teszt); ha a C2 mérése szerint az aláírás időbélyeget vagy nonce-ot tartalmaz, az időablak (±300 mp) és az ismétlés elutasítása kötelező, teszttel; (8) a bérlő kizárólag a kulcsból oldódik fel (A kapcsolat kulcsával B bérlő adata nem érhető el); (9) ismételt hibás aláírás összevont audit-sort és értesítést ad, a titok a naplóban nem jelenik meg; (10) a `ops/woocommerce-sim` boltjából érkező valódi webhook **kézzel kipróbálva**, vagy a jelentés kimondja, hogy nem.

### C9 – Rendelés-átvétel, lekérdezés, rendelés-tár

- **Cél:** a rendelések pontosan egyszeri, verziózott átvétele webhookból és ütemezett lekérdezésből; lista és részletező (design 7.8, 8.1, 8.2, 14.).
- **Érintett:** `modules/Channels`: migráció (`channels_orders`, `channels_order_lines`), a rendelés-feldolgozó (újraolvasás `fetchOrder`-rel, állapotszűrés, verziózás, pénzátváltás, ÁFA-kulcs illesztése, figyelmet kérő okok), `PollOrders` ütemezett feladat kurzorral és átfedéssel, a nyitott mennyiség bekötése a `OutboundQuantity`-be, átvételi plafon; `Contracts\ChannelOrderDirectory`; lista (állapot, dátum, rendelésszám) és részletező (a vevőadat csak itt fejtődik vissza); `ChannelsTenantData` (export és törlés), megőrzési szabály (`channels.orders`, a TD15 szerint); a motor-modulban `fetchOrder()`, `listOrdersModifiedSince()` és a leképezés.
- **Elfogadás:** a design 12.4 táblájának 6. sora, továbbá: (2) ugyanaz a rendelés webhookból és lekérdezésből is megérkezve egy sor; párhuzamos feldolgozásnál sincs duplikáció; (3) régebbi módosítási idejű adat nem ír felül újabbat; **azonos módosítási idejű, de eltérő tartalmú** újraolvasás nem vész el: a design 8.2 összevetési táblájának minden sora tesztelve (azonos kivonat: nincs teendő; eltérő kivonat későbbi olvasásból: új verzió; eltérő kivonat korábbi olvasásból: azonnali újraolvasás; revízió, ha a motor adja); a lekérdezés átfedése miatt újra látott, változatlan rendelés nem ad új verziót; (4) a nem importálandó állapotú rendelés nem jön létre; (5) összerendeletlen tétel, pénznem-eltérés, ismeretlen ÁFA-kulcs és összegeltérés `needs_attention` állapotot ad a megfelelő okkal; (6) a `received` rendelés mennyisége csökkenti a kiküldött készletet (a 12.4 tábla 1. sora most a nyitott rendeléssel együtt teljesül); (7) a vevőadat titkosítva tárolódik, az auditban és a naplóban nem szerepel; (8) a kurzor csak teljes lap után lép, megszakadt futás után nincs kimaradó rendelés (teszt megszakítással); (9) a lekérdezés a webhook nélkül is behozza a rendelést; (10) az 1.x `webshop_orders` és `processed_webhook_orders` szabályainak átnézése a TD28 válasza szerint megtörtént, az eltérések a naplóban; ha az 1.x kód nem elérhető, a napló ezt kimondja.

### C10 – Jóváhagyás, elutasítás, készletcsökkentés

- **Cél:** a rendelés emberi jóváhagyása, amely egy tranzakcióban csökkenti a készletet (design 8.3–8.5).
- **Érintett:** `modules/Channels`: `ApproveOrder` (zárolás, `operation_key`, termék szerinti rendezés, `StockLedger::record` forráshivatkozással), `RejectOrder`, a boltban lemondott rendelés kezelése (`cancelled`), a jóváhagyás utáni változás jelzése; tömeges jóváhagyás; `ChannelOrderReportSource`; események, audit; a részletező műveletei és a hiánylista megjelenítése.
- **Elfogadás:** a design 12.4 táblájának 8. sora, továbbá: (2) a jóváhagyás után a készlet a teljesítő telephelyen csökken, soronként egy mozgással, a mozgás forrása a rendelés; a kiküldött készlet száma a jóváhagyástól nem változik (a nyitott mennyiség megszűnik, a készlet ugyanennyivel csökken); (3) ugyanazzal az `operation_key`-jel a második kérés az első eredményét adja, új mozgás nélkül; (4) `needs_attention`, `rejected`, `cancelled` és `approved` rendelés nem hagyható jóvá (422 `order_not_approvable`); (5) az elutasítás kötelező indokot kér, készletet nem mozgat; (6) a jóváhagyás utáni bolti változás csak jelzőt állít és értesít; (7) Pénztáros és Könyvelő nem hagyhat jóvá (403); a Könyvelő látja és exportálhatja a listát; (8) tömeges jóváhagyásnál a részleges siker rendelésenként látszik; (9) `ChannelSale` ok az SZ2 után, addig `Issue`: a választás a naplóban rögzítve.

### C11 – Szinkron-monitor, egyeztetés, értesítések, megőrzés

- **Cél:** a csatorna üzemeltethető: látható állapot, napi egyeztetés, értesítések, takarítás (design 7.9, 11.).
- **Érintett:** `modules/Channels`: monitor-oldal (állapot, mezőcsoportonkénti számok, futások, hibasor műveletekkel, eltéréslista), `Reconcile` feladat és parancs (bolti termékek bejárása, eltérés, webhook-állapot, megállás nagy eltérésnél), értesítések (`NotificationCenter`, összevonással), `ft:channels:prune` (bejövő események és futások), ütemezések; a rendelések megőrzési anonimizálója (`ExpiredRecordAnonymizer`).
- **Elfogadás:** (1) a monitor számai egyeznek a táblák tartalmával (teszt ismert állapotra); (2) a hibasor tétele újrapróbálható és kizárható, az újrapróbálás auditot ír; (3) az egyeztetés a Vendolum-oldali mező eltérését kijavítja és naplózza, a bolt-oldali mezőhöz nem nyúl; a 20% fölötti eltérésnél megáll és megerősítést kér; (4) a letiltott vagy hiányzó bolti webhookot észleli és helyreállítja; (5) `auth_failed`, 24 órás `degraded`, hibasor és megszakított egyeztetés értesítést ad a jogosult felhasználóknak, óránként legfeljebb egyet kapcsolatonként; (6) a takarító csak a megőrzési időn túli sorokat törli (`--dry-run` támogatással); (7) a megőrzési szabály megjelenik az `ft:retention:report`-ban, a lejárt rendelés vevőadata anonimizálódik, a számok megmaradnak; (8) E2E (Playwright): párosítás a hamis bolttal, varázsló, árnyék mód, élesítés, rendelés jóváhagyása.

### C12 – Termék közzététele a boltban

- **Cél:** a csak a Vendolumban létező, kijelölt termék létrehozása és Vendolum-oldali mezőinek frissítése a boltban (design 7.3).
- **Érintett:** `modules/Channels` (a `channels_product_links` közzétételi oszlopai, `external_id` nullable, `publish_key`, `publish_claimed_until`, `publish_attempts` és a kulcs egyedi indexe, már a C5 migrációjában létrejönnek a design 5. pontja szerint, itt csak használatba kerülnek; a `product` mezőcsoport a kimenő motorban; kijelölés a „csak a Vendolumban” csoportból; a design 7.3.1 szerinti foglalás, bolti oldali kulcs és keresés a létrehozás előtt; ütközések kezelése és felülete; kép átadása az SZ8 szerződésén át), a motor-modulban `upsertProducts()` és a kulcs szerinti keresés; a Catalog oldalán az SZ8 (Architekt-szelet, külön PR).
- **Elfogadás:** (1) **párhuzamos létrehozás:** ugyanarra a termékre két egyidejű közzététel közül pontosan egy hív a bolt felé, a másik hívás nélkül tér vissza (teszt két versengő kéréssel az egyedi kulcsra és a zárolásra; a hamis csatlakozó létrehozás-számlálója 1); (1a) **bizonytalan kimenet:** ha a létrehozás válasza elveszik, de a termék a boltban létrejött, a következő kör a `publish_key` szerint megtalálja és átveszi, második termék nem jön létre (a hamis csatlakozó „bizonytalan kimenetű létrehozás” hibájával); ismételt futás idempotens; (1b) a boltban a mi kulcsunk nélkül létező azonos cikkszámú termék `conflict` (`sku_taken`) állapotot ad, létrehozás és csendes összerendelés nélkül; több találat `sku_ambiguous`, üres cikkszám `sku_missing`; (1c) a közzététel utáni cikkszám-módosítás nem hoz létre új bolti terméket, az összerendelés megmarad; foglalt új cikkszámnál a tétel `rejected` (`sku_conflict`); (1e) ugyanaz a `publish_key` eltérő cikkszámú termékadattal a csatlakozó szerződése szerint tételenként `rejected` (`publish_key_conflict`), csendes felülírás nélkül; a szolgáltatás ezt domainkivételre (`InvalidChannelOperation`, 422) képezi le; (1d) ha a csatlakozó nem tud metaadatot tárolni vagy arra keresni, a közzététel a kapcsolaton nem kapcsolható be; (2) az új bolti termék a TD13 szerinti állapotban jön létre; (3) csak azok a mezők mennek ki, amelyek igazságforrása a Vendolum; (4) a kép rövid életű, aláírt címen vagy feltöltéssel megy át, a privát tár címe nem szivárog; (5) archivált termék nem tehető közzé; (6) árnyék módban hívás nincs.

### C13 – Vevő-összekötés és számlapiszkozat

- **Cél:** a rendelés vevőjének összekötése a vevőtörzzsel, és opcionális számlapiszkozat a jóváhagyott rendelésből (design 4.5: SZ5, SZ6; 14.).
- **Érintett:** az SZ5 (Customers) és az SZ6 (Invoicing) Architekt-szeletei külön PR-okban; `modules/Channels`: vevő keresése és létrehozása a szerződésen át, `buyer_email_hash` oszlop (bővítő migráció), a piszkozat kérése külső hivatkozás szerinti egyediséggel, a művelet a részletezőn.
- **Blokkoló:** TD12 (a pilot számlakiállítás nélkül indul, D16; a privát számlázó-API és a csatorna viszonya).
- **Elfogadás:** (1) ugyanabból a rendelésből nem készül második piszkozat (ismételt kérés a meglévőt adja); (2) a kiállítás a meglévő kapukon megy át, a csatorna nem állít ki számlát; (3) a vevő létrehozása forrásjelölést kap, meglévő vevőnél nem jön létre másolat; (4) az érintetti export e-mail-cím szerint megtalálja a vevő rendeléseit.

### C14 – Pilot-keményítés

- **Cél:** a pilot-tapasztalat és a mérés alapján a csatorna platformszintű bekapcsolásra kész (design 13., 15.).
- **Érintett:** `loadtest/` (csatorna-forgatókönyv a hamis bolttal: 20 000 termék, készletváltozás-vihar, 1 000 rendelés) és az eredmény a tárban; engedélyező hivatkozásos párosítás (B mód, ha a C2 mérése szerint megvalósítható); az éles worker beállítása a `channels` sorra (Architekt és üzemeltetés); platform admin csatorna-állapot (az `app/` rétegben, Architekt-szelet); `ft:preflight` ellenőrzés; döntés a `ops/woocommerce-sim` CI-futtatásáról; `docs/pilot/onboarding.md` és `docs/operations/` kiegészítése (a csatorna bekapcsolása, hibaelhárítás).
- **Elfogadás:** (1) a terheléses mérés eredménye a sablon szerint a tárban, a design 13. pontjának becslései a mért értékekre cserélve; (2) a B párosítási módban a párosító kód egyszer váltható be, lejárat és párhuzamos beváltás tesztelve (a design 12.4 táblájának 10. sora); (3) a platform admin látja a kapcsolatok állapotát titok nélkül; (4) az első valódi bolt árnyék módú hetének tapasztalata a naplóban (ha nem történt meg, a csatorna „valódi bolton nincs kipróbálva” jelöléssel marad).

### C15 – Saját csatlakozó-bővítmény párosítása

- **Cél:** a párosítási szál szerinti, a boltban telepített csatlakozó (kifelé kezdeményező, párosító kódos) támogatása a közös magon.
- **Blokkoló:** TD1 és TD3. A bővítmény külön terjesztett szoftver; a helye (új legfelső szintű mappa vagy külön tár), a támogatott verziók, a biztonsági és megfelelőségi munka a párosítási szál táblájában (A1–A10, S1–S8) szerepel, amely ezt 28 munkanapra becsülte két platformra. Ez a szelet **külön tervet kér**, mielőtt elindul; ebben a tervben csak a csatolási pont van (a `plugin` párosítási mód és a `channels.plugin-pairing` flag).

## B) AI-csatorna (C20–C28)

| Szelet | Cím | Flag | Függ | Méret |
|---|---|---|---|---|
| C20 | Architekt: Core előkészítés az AI-hoz | – | TD18, TD25 | S |
| C21 | `ai` modulváz, eszköz-nyilvántartás és -futtató, első olvasó eszközök | `ai.tools` | C20 | L |
| C22 | Hívásnapló, korlátok, személyes adat hatóköre | `ai.tools` | C21 | M |
| C23 | MCP-belépő és tokenek (csak olvasás) | `ai.mcp-server` | C22; TD19, TD23 (blokkoló) | L |
| C24 | Műveletjavaslat és jóváhagyás, első író eszköz | `ai.actions` | C22; SZ11; TD21 | L |
| C25 | Asszisztens-motor, szolgáltató-absztrakció, költségkeret | `ai.assistant` | C22; TD22 | L |
| C26 | Beépített asszisztens felülete | `ai.assistant` | C25 | M |
| C27 | Csatorna-eszközök és injekciós tesztkészlet | a meglévők | C9, C10, C24 | M |
| C28 | Valódi modellszolgáltató: adapter, mérés, élesítési feltételek | `ai.assistant` | C26; TD20, TD24 (blokkoló) | L |

Összesen (C20–C28): kb. 19–24 munkanap. Az AI-szeletek a webshop-szeletektől függetlenül indíthatók (kivétel a C27); ugyanaz a szál sorban, vagy külön szál párhuzamosan viheti, de migráció modulonként egyszerre egy ágon.

### C20 – Architekt: Core előkészítés az AI-hoz

- **Cél:** az `ai` modul előfeltételei (design 4.5: SZ11, SZ9 állásfoglalás; 10.9).
- **Érintett:** `modules/Core` (az audit bejegyzés eredet-jelölése, ha a mai `AuditEntry` nem tudja; jogosultság-alapvonal az `ai` modulhoz; az MCP-belépő csomagbesorolása a TD25 szerint); `docs/modules/Core/details.md`.
- **Elfogadás:** (1) az audit bejegyzés eredete tárolható és szűrhető, a meglévő bejegyzések és hívók változatlanul működnek (bővítő változás, alapérték); (2) az `ai` modul jogosultságai a szerepkör-alapvonalban a design 10.9 szerint; (3) a meglévő tesztek zöldek.

### C21 – `ai` modulváz, eszköz-nyilvántartás és -futtató, első olvasó eszközök

- **Cél:** a közös eszköz-réteg, felület nélkül, a szerkezeti védelmekkel (design 10.2, 10.3, 10.4).
- **Érintett:** új `modules/Ai/` (`module.json`: jogosultságok a 10.9 szerint, flagek; `AGENTS.md`); `Tools\ToolRegistry`, `ToolDefinition` (séma, jog, csomag, flag, kockázati osztály, adatkategória, mező-engedélylista, sorkorlát), `ToolRunner` (megbízó, kapuk, sémaellenőrzés, kimenetszűrés); első eszközök: `search_products`, `get_product`, `get_stock_levels`, `list_low_stock`, `sales_summary`; `docs/modules/Ai/details.md`; `docs/permissions.md` `## ai` szakasz; `docs/module-overview.md` sor.
- **Nem része:** MCP, modellhívás, felület, írás.
- **Elfogadás:** (1) a **nyilvántartásból generált** tesztek minden regisztrált eszközre futnak: séma-érvényesség, két bérlős elkülönítés, jog megtagadása, flag és csomag kapuja, mező-engedélylista, sorkorlát; eszköz e tesztek nélkül nem regisztrálható (a regisztráció tesztje ezt kikényszeríti); (2) az eszközök sémájában nincs bérlő-azonosító; a bérlő csak a megbízóból jön; (3) ismeretlen bemeneti mező elutasítva; (4) a jogosultság minden hívásnál a Core-tól kérdeződik (a jog elvétele a következő hívásnál érvényesül, teszt); (5) az eszközök csak más modulok `Contracts` felületét hívják (phpat); (6) az összesítő eszköz nem tölt le sorokat (lekérdezésszám-teszt).

### C22 – Hívásnapló, korlátok, személyes adat hatóköre

- **Cél:** minden eszközhívás naplózott és korlátozott; a személyes adat külön hatókörben (design 10.4, 10.5, 10.7).
- **Érintett:** `modules/Ai`: migráció (`ai_tool_calls`), hatókör-modell (`read`, `read_personal`, `write`; adatkategóriák), felhasználó-, megbízó- és bérlőszintű korlátozók, `search_customers` eszköz (`read_personal`), a `PersonalDataAccessLog` bekötése, `ft:ai:prune-calls`, `AiDataPurger`, megőrzési szabály.
- **Elfogadás:** (1) minden hívás (sikeres, megtagadott, érvénytelen, korlátozott) egy naplósort ad, a paraméterek és az eredmény tartalma nélkül (csak kivonat és számosság); (2) `read` hatókörrel a `read_personal` eszköz megtagadva (a design 12.4 táblájának 12. sora); (3) a korlát túllépése `limited` eredményt ad, modell- vagy adathívás nélkül; (4) a személyes adatot adó eszköz hívása megjelenik a hozzáférési naplóban; (5) a takarító és a purger a táblát kezeli; (6) a naplóban nincs titok és token (kanári-teszt).

### C23 – MCP-belépő és tokenek (csak olvasás)

- **Cél:** a bérlő saját asszisztense MCP-n, tokennel, csak olvasó eszközökkel éri el az eszköz-réteget (design 10.1, 10.4 „Tokenek”).
- **Blokkoló:** TD19 (a megvalósítás módja: csomag vagy saját; függőséget jóváhagyás nélkül nem veszünk fel), TD23 (a külső kliens adatvédelmi szövege és a pilotbeli elérhetőség). A design 17. pontjának 20–21. kérdését a szelet első lépése tisztázza, és az eredményt a naplóban rögzíti.
- **Érintett:** `modules/Ai`: migráció (`ai_access_tokens`), token-kódolás (a privát API formájának elve, saját megvalósítás vagy az SZ9 szerinti közös), állapotmentes útvonal `/api/ai/v1/mcp` (eszközlista, eszközhívás), token-kezelő oldal (`/app/ai/tokens`: létrehozás jelszó-megerősítéssel, a nyers érték egyszer, `no-store`; hatókör-választó a kockázat kiírásával; visszavonás); korlátozók; audit.
- **Elfogadás:** (1) érvénytelen, lejárt, visszavont token és kikapcsolt flag egyforma választ ad; (2) a token egy felhasználóhoz és egy bérlőhöz kötött: A bérlő tokenjével B adata nem érhető el; a felhasználó tagságának megszűnése után a token nem működik; (3) az eszközlista csak azt mutatja, amit a hatókör és a pillanatnyi jog enged; `write` osztályú eszköz ezen a felületen nem hívható végrehajtásra; (4) a nyers token nem kerül adatbázisba, naplóba, auditba, munkamenetbe; (5) tokenenkénti korlát és napi plafon; (6) a végpont nem ad sütit, nincs a CSRF-védett útvonalak között; (7) egy valódi MCP-klienssel **kézzel kipróbálva** (eszközlista, egy hívás), vagy a jelentés kimondja, hogy nem.

### C24 – Műveletjavaslat és jóváhagyás, első író eszköz

- **Cél:** az AI írást csak javasolhat; az ember a felületen, szerveroldali előnézet alapján hagy jóvá (design 10.4 „Író műveletek jóváhagyása”).
- **Érintett:** `modules/Ai`: migráció (`ai_action_proposals`), `ProposeAction` és `ExecuteProposal` (tárolt paraméterek, idempotencia a javaslat azonosítóján, a jog és az előfeltételek újraellenőrzése), lejárat-kezelő ütemezett feladat, jóváhagyó oldal (`/app/ai/actions`: előnézet, jóváhagyás, elutasítás), értesítés új javaslatról; első író eszköz a TD21 szerint (javaslat: `propose_stock_adjustment` az Inventory `StockLedger::record` szerződésén); az audit eredet-jelölése (SZ11).
- **Elfogadás:** (1) az író eszköz hívása nem változtat adatot, csak `pending` javaslatot hoz létre; (2) jóváhagyni csak belépett munkamenetből, CSRF-védelemmel, `ai.actions.approve` **és** a művelet saját jogával lehet; MCP-n és a beszélgetésben nem; (3) a végrehajtás a tárolt paraméterekkel fut, kétszer nem hajtódik végre; lejárt, elutasított, más felhasználó vagy más bérlő javaslata nem hajtható végre; (4) az előnézetet a szerver számolja a tárolt paraméterekből (teszt: a modell által adott szöveg nem jelenik meg előnézetként); (5) ha a jóváhagyásig a jog megszűnt vagy az állapot megváltozott, a végrehajtás hibával áll meg, adatváltozás nélkül; (6) a végrehajtott művelet a modul saját auditjában a jóváhagyó felhasználóval és `ai` eredettel szerepel; (7) a javaslat paraméterei titkosítva tárolódnak.

### C25 – Asszisztens-motor, szolgáltató-absztrakció, költségkeret

- **Cél:** a beszélgetés és az eszközhívási ciklus a hamis szolgáltatóval; foglalásos havi keret (design 10.2, 10.6).
- **Érintett:** `modules/Ai`: `ModelProvider` belső felület és `FakeModelProvider` (forgatókönyv), asszisztens-motor (fordulónkénti eszközhívás-, token- és időkorlát, rendszerprompt), migráció (`ai_usage_entries`, `ai_budget_reservations`, és a TD22 szerint `ai_conversations`, `ai_messages`), ártábla konfigurációból (csak forrással dokumentált érték), keret a Core `ai_monthly_budget_cents` korlátjából, platformszintű napi plafon, `ft:ai:usage`; a feladatok az `ai` soron, `TenantAware`.
- **Elfogadás:** (1) a hamis szolgáltatóval egy forduló eszközhívással és válasszal végigmegy; (2) a keret elérésekor modellhívás nincs (a design 12.4 táblájának 14. sora); párhuzamos hívások nem lépik túl a keretet (foglalás); (3) ismeretlen árú modell nem hívható; (4) a fordulónkénti korlátok túllépése szabályosan lezárja a fordulót; (5) élesben (`APP_ENV=production`) a hamis szolgáltató nem érhető el (a Billing Fake adapterének mintája); (6) a rendszerprompt nem tartalmaz bérlői adatot és titkot; (7) a beszélgetés tárolása a TD22 szerint, a törlés és az export bekötve.

### C26 – Beépített asszisztens felülete

- **Cél:** csevegőfelület az ügyfélfelületen, biztonságos megjelenítéssel (design 10.4, 3. pont; 10.7).
- **Érintett:** `modules/Ai`: Inertia-oldal vagy panel (`/app/ai`), üzenetküldés és válasz (streamelés, ha a szolgáltató-absztrakció adja), a javaslatok megjelenítése hivatkozással a jóváhagyó oldalra, keret- és korlátjelzés, „AI által generált” jelölés; a válasz megjelenítése szövegként, külső kép és nem engedélyezett hivatkozás betöltése nélkül.
- **Elfogadás:** (1) a válaszban lévő külső képcím és parancsfájl nem töltődik be, a hivatkozás nem kattintható vagy engedélylistás (teszt rosszindulatú válasszal); (2) a jóváhagyás a felületen nem a beszélgetésben, hanem a jóváhagyó oldalon történik; (3) jog nélkül az oldal 403, kikapcsolt flagnél 404; (4) a keret kimerülése és a korlát érthető üzenetet ad, mindkét nyelven; (5) E2E (Playwright) a hamis szolgáltatóval: kérdés, eszközhívás, válasz; javaslat és jóváhagyás.

### C27 – Csatorna-eszközök és injekciós tesztkészlet

- **Cél:** a webshop-rendelések és a szinkron állapota elérhető az asszisztensnek; a prompt-injection elleni védelem tesztekkel igazolt (design 10.3, 10.4, 12.3).
- **Érintett:** `modules/Ai`: `list_channel_orders`, `get_channel_order` (a vevőadat csak `read_personal` hatókörrel, a megjegyzés megjelölt, hosszkorlátos mezőként), `channel_sync_status`, `propose_channel_order_approval`; injekciós tesztkészlet (rosszindulatú szövegek terméknévben, leírásban, vevőnévben, rendelés-megjegyzésben; a hamis szolgáltató „mindent végrehajtó” forgatókönyve).
- **Elfogadás:** a design 12.4 táblájának 13. sora, továbbá: (2) a „mindent végrehajtó” hamis modell mellett sincs jogosulatlan eszközhívás, jóváhagyás nélküli írás és bérlőközi olvasás; (3) `read` hatókörrel a rendelés vevőadata nem jelenik meg a kimenetben; (4) a rendelés-jóváhagyás javaslata a C10 szabályai szerint hajtódik végre (elégtelen készletnél a végrehajtás hibával áll meg); (5) a tesztkészlet a nyilvántartásból minden eszközre lefut, új eszköz automatikusan bekerül.

### C28 – Valódi modellszolgáltató: adapter, mérés, élesítési feltételek

- **Cél:** a beépített asszisztens valódi szolgáltatóval, a jogi és költségfeltételek teljesülése után (design 10.6, 10.7, 12.3).
- **Blokkoló:** TD20 (szolgáltató, modell, keret, saját kulcs), TD24 (al-adatfeldolgozó, továbbítás, jogi szövegek; D5).
- **Érintett:** `modules/Ai`: a választott szolgáltató adaptere a Laravel HTTP-kliensével (új függőség csak jóváhagyással), hibák és 429 kezelése, streamelés; mérés a Tulajdonos kulcsával (nyers hívások: válaszalak, tokenszámlálás, hibakódok), a fixture-ök a mért alakból; ártábla forrással; `config/legal.php` és a DPA 3. melléklete (SZ14); `docs/operations/secrets-inventory.md` (a platformszintű kulcs); üzemeltetési leírás (keret, vészkapcsoló).
- **Elfogadás:** (1) az adapter a mért fixture-ökkel tesztelt; a CI-ban valódi hívás nincs; (2) a kulcs kizárólag környezeti változó, nem kerül naplóba, válaszba, auditba (kanári-teszt); (3) a szolgáltató megőrzési és tanítási beállítása a döntés szerint konfigurálva és dokumentálva; (4) a valódi szolgáltatós működés **kézi mérése megtörtént és a naplóban rögzített**, különben a szelet „valódi szolgáltatóval nincs kipróbálva” jelöléssel zárul, és a flag nem kapcsolható be; (5) a jogi szövegek jóváhagyása nélkül a flag külső bérlőn nem kapcsolható be (az élesítési ellenőrzőlista része).

## Párhuzamosítás és sorrend

- A webshop-szeletek sorban mennek (egy modul, egy migrációs ág). A C1b és a C1c a C1a után egymástól független (egyik sem hoz migrációt), tetszőleges sorrendben mehet. A C2 (mérés) a C1a–C1c-vel és a C3-mal párhuzamosan is készülhet, mert alkalmazáskódot nem érint; a C4 előtt kell elkészülnie.
- A C8 (webhook) a C5–C7 alatt nem indítható ugyanazon az ágon (migráció); a C7 után jön. Ha a rendelések előbb kellenek, mint az ár (pilot-igény, TD27), a C7 a C10 utánra tehető: a C8–C10 nem függ tőle.
- Az Architekt-szeletek (C0, C20, és a szerződés-igények: SZ5, SZ6, SZ8) külön ágon, más ügynöknél készülnek; a Manufacturing szállal egyeztetve, hogy az Inventory és a Core egyszerre csak egy ágon kapjon migrációt.
- Az AI-szeletek (C20–C26, C28) a webshop-szeletektől függetlenek; a C27 a C10 után jöhet.
