# Channels terheléses forgatókönyv (C14b)

A forgatókönyv a `channels` motor tényleges kódját futtatja a hamis bolttal (`FakeConnector`), MariaDB-n, a CI tesztkészletében: `modules/Channels/tests/ChannelsScaleTest.php`. A `loadtest/` külön (eldobható `lt_*` sémán dolgozó) mérőkörnyezetét nem érinti: a csatorna nem a közelítő sémán, hanem a valódi táblákon és szolgáltatásokon fut.

## Forgatókönyvek

| Név | Mit csinál | Mit állít |
|---|---|---|
| `stock-storm` | 20 000 összerendelt termék és készletsor; 3 000 termék készlete 3 körben változik (9 000 `StockChanged` esemény) | termékenként egyetlen kimenő tétel marad; a kiürítés pontosan `ceil(3000 / kötegméret)` `pushStock` hívás; minden termékhez a legutolsó érték megy ki; a sor a végén üres |
| `orders` | 1 000 rendelés a hamis bolt lekérdezésében, lapozva | pontosan 1 000 rendelés, külön külső azonosítóval, mind `version` 1; a második futás nem hoz létre és nem módosít semmit |

A CI alapból a kis, gyors méretet futtatja (2 000 termék, 300 termék 3 körben, 100 rendelés); a teljes méret (20 000 termék, 3 000 termék 3 körben, 1 000 rendelés) opt-in: `CHANNELS_SCALE_PROFILE=full`. Egyedi méret: `CHANNELS_SCALE_PRODUCTS`, `CHANNELS_SCALE_STORM_PRODUCTS`, `CHANNELS_SCALE_STORM_ROUNDS`, `CHANNELS_SCALE_ORDERS`; a felső korlátok 50 000, 20 000, 10 és 5 000 (a túllépő érték a korlátra vágódik), minden forgatókönyv időkerete 600 s. Teljes méretű helyi futás: `docker compose run --rm -e CHANNELS_SCALE_PROFILE=full test php artisan test --filter=ChannelsScaleTest`.

A forgatókönyv a kapcsolatot `live` módba állítja, hogy a kimenő küldés ténylegesen lefusson; ezt védőfeltétel előzi meg: csak `testing` környezetben, csak a `fake` csatlakozóval, a regisztrált `FakeConnector` példánnyal és `*.example.com` címmel indul (egyébként `LogicException`), és a `Http::preventStrayRequests()` minden hálózati kérést megtilt. A védőfeltételnek külön teszt jár (éles környezet, valódi csatlakozó, valódi cím és kóbor HTTP-kérés elutasítása).

Minden forgatókönyv egy `CHANNELS-SCALE <név> {json}` sort ír a hibakimenetre: időtartam, lekérdezésszám (eseményenként / rendelésenként), hívásszám, memóriacsúcs.

## Mért értékek

Helyben a forgatókönyv nem futott (nincs PHP és Docker a fejlesztői gépen). Az értékek a PR egy korábbi CI-futásából származnak, a teljes méretből (20 000 termék, 9 000 esemény, 1 000 rendelés), a GitHub-hosztolt futtatón, egy MariaDB-kapcsolaton, egyetlen futásból, szórás nélkül; a CI azóta alapból a kis méretet futtatja, a teljes opt-in.

| Forgatókönyv | Mérőszám | Érték |
|---|---|---|
| `stock-storm` | jelölés (9 000 esemény): idő, lekérdezés / esemény | 25,2 s, 6 lekérdezés / esemény (54 001 összesen; ebben a teszt saját készletfrissítése is benne van; az előző futás: 34,2 s) |
| `stock-storm` | kiürítés (3 000 tétel): idő, `pushStock` hívások | 3,7 s, 30 hívás (kötegméret 100), 6 371 lekérdezés, 2 `run` (az előző futás: 5,2 s) |
| `orders` | 1 000 rendelés: idő, lekérdezés / rendelés | 6,5 s, 10 lekérdezés / rendelés (10 030 összesen), 1 lapozott `run`; a második, változatlan futás 1 217 lekérdezés (a rendelések és a verziók nem változtak; a lekérdezések összetételét nem vizsgáltam) |

## Korlátok

- A CI egyetlen adatbázis-kapcsolaton, a Redis és a valódi hálózat nélkül fut: az idő a kód és az adatbázis költségét adja, a WooCommerce válaszidejét nem. A valódi bolt sebességkorlátja és késleltetése nincs mérve.
- Egy bérlő, egy kapcsolat; a bérlők közötti igazságosság (`TenantFairness`) mérése a `loadtest/` 13. pontjában van.
- A design 13. pontjának becslései csak akkor cserélhetők mért értékre, ha a fenti táblázat kitöltött és a futás a célgépen is megtörtént.
