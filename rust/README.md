# FountainTrade 2.0 Rust próbaszelet

Ez az izolált Laravel for Rust alapú próbaszelet. Az elfogadott migrációs irányt és a production cutover feltételeit a gyökér [migrációs terv 27. pontja](../docs/fountaintrade-plan.md#27-laravel-for-rust-migrációs-döntés-és-kapuk-2026-12-04) írja le.

## Követelmények

- Docker Compose v2.
- Laravel for Rust `=0.1.6`, Rust `1.99`.
- MariaDB 12.3 a fejlesztői és tesztadatbázishoz.
- Inertia 3 + Vue 3 + Vite Plus.

## Tesztek és ellenőrzés

```sh
docker compose up -d mariadb-test
docker compose run --rm test cargo test
docker compose run --rm test cargo fmt --check
docker compose run --rm test cargo clippy --all-targets -- -D warnings
docker compose run --rm frontend npm ci
docker compose run --rm frontend npm run types:check
docker compose run --rm frontend npm run build
```

A tesztadatbázis kizárólag helyi Docker-hálózaton érhető el. A tesztkonténer a MariaDB root felhasználóját használja, mert a framework tesztfuttatója minden teszthez külön ideiglenes adatbázist készít. A compose-ban szereplő jelszó csak eldobható fejlesztői érték; éles konfigurációban nem használható.

## Próbaszelet tartalma

- Session-alapú e-mail/jelszó belépés Laravel for Rust `Auth<User>` mechanizmussal.
- Felhasználóhoz kötött egyetlen `tenant_id` a prototípusban.
- Készletlista, amely az autentikált felhasználó tenant ID-ját szerveroldalon szűri.
- Queue job, amely explicit tenant ID alapján frissíti a tenant készletösszesítőjét.
- MariaDB teszt, amely igazolja a cross-tenant olvasás tiltását és a job tenant-határát.
- Inertia 3 + Vue 3 belépőoldal.

Ez még nem a végleges Core tagsági modell: egy felhasználó több tenant tagsága, tenant-váltás, globális scope/policy, jogosultságok és teljes CSRF/auth hardening külön feladat.
