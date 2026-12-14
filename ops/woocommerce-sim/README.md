# WooCommerce tesztkörnyezet (Channels C2)

Rögzített, újraépíthető WooCommerce-bolt a Channels modul mérésére és a csatlakozó fixture-ökhöz. Nem része a CI-nak (a C14 dönt róla), a Vendolum alkalmazáskódja nem használja. A mérés eredménye: [`docs/modules/Channels/woocommerce-measurements.md`](../../docs/modules/Channels/woocommerce-measurements.md).

## Összetevők

Minden image digesttel rögzített (`compose.yaml`), így két újraépítés ugyanazt az image-et adja.

| Szolgáltatás | Image | Szerep |
|---|---|---|
| `db` | `mariadb:12.3.3` | adatbázis (a projekt rögzített verziója) |
| `wordpress` | `wordpress:7.2-php8.4-apache` | WordPress |
| `setup` | `wordpress:cli-2.12-php8.4` | egyszeri telepítés: WP-CLI, WooCommerce (`SIM_WOOCOMMERCE_VERSION`, alapból 11.3.2), mintaadat, API-kulcsok |
| `receiver` | `wordpress:cli-2.12-php8.4` | a webhookok és az engedélyező visszahívás fogadója (kérés-napló az `output` kötetbe) |
| `proxy` | `caddy:2` | HTTPS a gazdagépen (`https://localhost:18443`), helyi tanúsítványkiadóval |

## Használat

```sh
docker compose -f ops/woocommerce-sim/compose.yaml up -d --wait
sh ops/woocommerce-sim/measure/run-all.sh
docker compose -f ops/woocommerce-sim/compose.yaml down -v
```

- A `up --wait` addig vár, amíg a telepítés lefutott és minden egészség-ellenőrzés zöld (kb. 1 perc).
- A `run-all.sh` a mérőszkripteket futtatja, a nyers kérések és válaszok az `output/raw/` mappába kerülnek (gitignorált), majd a `build-fixtures.sh` a `modules/ChannelsWooCommerce/tests/Fixtures/WooCommerceResponses/` mappába írja a megtisztított fixture-öket.
- Port: `SIM_HTTPS_PORT` (alapból 18443); projektnév: `SIM_PROJECT` (alapból `ft-woo-sim`). A telepítés és a mérés a `sh` és a `curl` használja a gazdagépen.
- A bolt belépőadatai és az API-kulcsok kizárólag erre a környezetre érvényesek (`sim-only-…` jelszavak, a kulcsok a telepítéskor jönnek létre az `output/keys.json` fájlba); valódi adat vagy titok nincs bennük, és a kulcsok nem kerülnek a tárba.
- Más WooCommerce-verzió: `SIM_WOOCOMMERCE_VERSION=<verzió> docker compose … up`, ha a WordPress- és PHP-image illik hozzá.

## Korlátok

A környezet a boltba érkező **helyi** hívásokra épül: a kimenő hívások (webhook, engedélyező visszahívás) a `setup/sim-mu.php` szerint kikapcsolják a belső cím és a tanúsítvány védelmét, ami élő boltban nincs így. Élő tárhelyet, biztonsági bővítményt és régebbi WooCommerce-et nem mér.
