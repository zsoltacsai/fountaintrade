# Channels terheléses forgatókönyv (C14b)

A forgatókönyv a `channels` motor tényleges kódját futtatja a hamis bolttal (`FakeConnector`), MariaDB-n, a CI tesztkészletében: `modules/Channels/tests/ChannelsScaleTest.php`. A `loadtest/` külön (eldobható `lt_*` sémán dolgozó) mérőkörnyezetét nem érinti: a csatorna nem a közelítő sémán, hanem a valódi táblákon és szolgáltatásokon fut.

## Forgatókönyvek

| Név | Mit csinál | Mit állít |
|---|---|---|
| `stock-storm` | 20 000 összerendelt termék és készletsor; 3 000 termék készlete 3 körben változik (9 000 `StockChanged` esemény) | termékenként egyetlen kimenő tétel marad; a kiürítés pontosan `ceil(3000 / kötegméret)` `pushStock` hívás; minden termékhez a legutolsó érték megy ki; a sor a végén üres |
| `orders` | 1 000 rendelés a hamis bolt lekérdezésében, lapozva | pontosan 1 000 rendelés, külön külső azonosítóval, mind `version` 1; a második futás nem hoz létre és nem módosít semmit |

A méretek környezeti változóval állíthatók (`CHANNELS_SCALE_PRODUCTS`, `CHANNELS_SCALE_STORM_PRODUCTS`, `CHANNELS_SCALE_STORM_ROUNDS`, `CHANNELS_SCALE_ORDERS`); nagyobb mérethez: `docker compose run --rm -e CHANNELS_SCALE_PRODUCTS=50000 test php artisan test --filter=ChannelsScaleTest`.

Minden forgatókönyv egy `CHANNELS-SCALE <név> {json}` sort ír a hibakimenetre: időtartam, lekérdezésszám (eseményenként / rendelésenként), hívásszám, memóriacsúcs.

## Mért értékek

Helyben a forgatókönyv nem futott (nincs PHP és Docker a fejlesztői gépen); az értékek a PR CI-futásából (GitHub-hosztolt futtató, egy MariaDB-kapcsolat, a `tests` job egyik shardja) származnak, egyetlen futásból, szórás nélkül.

| Forgatókönyv | Mérőszám | Érték |
|---|---|---|
| `stock-storm` | jelölés (9 000 esemény): idő, lekérdezés / esemény | 25,2 s, 6 lekérdezés / esemény (54 001 összesen; ebben a teszt saját készletfrissítése is benne van; az előző futás: 34,2 s) |
| `stock-storm` | kiürítés (3 000 tétel): idő, `pushStock` hívások | 3,7 s, 30 hívás (kötegméret 100), 6 371 lekérdezés, 2 `run` (az előző futás: 5,2 s) |
| `orders` | 1 000 rendelés: idő, lekérdezés / rendelés | 6,5 s, 10 lekérdezés / rendelés (10 030 összesen), 1 lapozott `run`; a második, változatlan futás 1 217 lekérdezés (a rendelések és a verziók nem változtak; a lekérdezések összetételét nem vizsgáltam) |

## Korlátok

- A CI egyetlen adatbázis-kapcsolaton, a Redis és a valódi hálózat nélkül fut: az idő a kód és az adatbázis költségét adja, a WooCommerce válaszidejét nem. A valódi bolt sebességkorlátja és késleltetése nincs mérve.
- Egy bérlő, egy kapcsolat; a bérlők közötti igazságosság (`TenantFairness`) mérése a `loadtest/` 13. pontjában van.
- A design 13. pontjának becslései csak akkor cserélhetők mért értékre, ha a fenti táblázat kitöltött és a futás a célgépen is megtörtént.
