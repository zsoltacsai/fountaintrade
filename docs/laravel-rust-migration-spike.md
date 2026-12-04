# Laravel for Rust migrációs próbaszelet (lezárva)

**Döntés (2026-12-04): a FountainTrade 2.0 marad PHP Laravelen.** A Rust-próbaszelet nem kerül a `main`-be, a mérések nem támasztották alá a váltást. A kód és a részletes mérési napló a megőrzött `archive/laravel-rust-spike` ágon van (`7d44295`; a `spike/laravel-rust-vertical-slice` ágból származik, a `main` `6ffdb0f` állapotából indult).

## Miért nem váltunk

- A PHP PDO tranzakciós referencia gyorsabb volt a Rust ORM/action útvonalnál és a Laravel DB query builderénél is (lásd lent).
- A HTTP-összevetés nem értékelhető: a terhelő, az alkalmazás és az adatbázis ugyanazon a hoszton futott, a host a végén túlterhelt volt, PHP HTTP-referencia nem készült.
- A Laravel for Rust béta (`=0.1.6`): az upstream kompatibilitás, a security release-ek, az adatbázis-illesztő, a csomag-ökoszisztéma és a visszaállás kockázat.
- A hideg release build a B16-os gépen kb. 43 perc volt (az image export és kicsomagolás még kb. 2 perc). A CI cache-elhetőség és az image-csere ideje külön üzemeltetési kapu lett volna.

## Mért adatok

Mindez helyi fejlesztői mérés, nem B16/VPS kapacitásbizonyíték, és nem általános Rust–PHP sebességállítás.

| Mérés | Eredmény |
|---|---|
| Fordítás üres Cargo targetből (`cargo test --no-run`, Rust 1.99.1, crate-források cache-ben) | 17 perc 26 s; azonnali ismétlés 2,3 s |
| Meleg `cargo test` / Clippy | 10,35 s / 2,77 s |
| Készletmódosítás, PHP PDO (kézzel írt tranzakció), medián 3 körből | 446,87 action/s, p50 2,15 ms, p95 2,96 ms |
| Ugyanez, Rust ORM/action | 93,58 action/s, p50 10,04 ms, p95 14,42 ms |
| Ugyanez, Laravel DB query builder | 125,15 action/s, p50 7,42 ms, p95 11,09 ms |
| k6, védett Inventory-lista (500 tenant, 1 termék és 1 felhasználó tenantonként, fejlesztői build), p95 | 40/s: 19,87 ms; 60/s: 30,49 ms; 80/s: 55,36 ms; 120/s: 526,54 ms; 140–160/s: VU-limit, több száz eldobott iteráció |

A DB-mérés három szekvenciális, HTTP nélküli kör ugyanazon MariaDB 12.3.3 adatbázison és 500 tenantos adatkészleten, egyetlen készletmódosítási műveletre. A helyes `mariadb://` driverrel 500 műveletnél 3000 SQL statement futott (a hibás `mysql://` URL 3500-at). A k6 mérés utáni hoszt-állapot: load average 8,21 (4 vCPU), swap 8,7 GiB, ezért a magasabb rátákból nem állapítható meg kapacitásküszöb. A PHP PDO referencia nem a termékkód: a régi készletmódosítás nem rendelkezik azonos tenantos sémával, audit- és idempotencia-szerződéssel.

## Újraértékelés feltételei

Csak akkor, ha a küszöbök előre le vannak rögzítve, és a mérés külön terhelőgépről, release builddel, PHP HTTP-referenciával, valós eladási/készletírási mixszel és sorfeldolgozással készül. Production cutover előtt külön kapu a valódi 500 tenantos terhelés, a CSRF, a teljes eladás/foglalás/beszerzés tranzakció, a külső API sandbox, a mentés/visszaállítás, a kék-zöld visszagörgetés, a megfigyelhetőség és az adatkonverzió.

## Mi nem került a `main`-be

A terv Rust-központú átírása (a Laravel for Rust célarchitektúra, a cutover-feltételek külön pontja) és a gyökér `AGENTS.md` „migrációs irány” szakasza az archív ágon maradt. A `main` terve és szabályai PHP 8.5 / Laravel 13 alapúak.
