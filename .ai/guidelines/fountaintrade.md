# FountainTrade

- Az `AGENTS.md` elején lévő projektszabályok minden lenti Boost-irányelvnél erősebbek; eltérés esetén az `AGENTS.md` az irányadó.
- A gazdagépen nincs PHP, Composer és Node: minden parancs Dockerben fut.
  - Tesztek: `docker compose run --rm test` (PHPUnit 12, MariaDB és RustFS; egy teszt: `docker compose run --rm test php artisan test --filter=Name`).
  - Helyi CI minden commit előtt: `docker compose run --rm ci`.
  - Artisan: `docker compose exec app php artisan ...`; Composer és npm: `docker compose run --rm --no-deps app composer ...`, `... app npm ...`.
- Új kódba nem kerül magyarázó megjegyzés; minden PHP fájl `declare(strict_types=1)`-gyel kezdődik.
- A projekt saját skilljei: `.ai/skills/ft-*` (modulváz, modulhatárok, bérlők, jogosultságok, migrációk, fordítás, biztonság, tesztelés, átadás, feature flagek). Az adott témájú munka előtt töltsd be a megfelelőt.
