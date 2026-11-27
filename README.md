# FountainTrade 2.0

Több-bérlős (SaaS) bolt-, készlet- és webshopkezelő rendszer, kisboltok és webáruházak napi üzemeltetéséhez. A FountainTrade 1.x (`stock-manager-app`) utódja, új kódbázison: Laravel 13, PHP 8.5, Inertia + Vue 3, MariaDB, Redis, moduláris monolit.

Állapot: **0. szakasz (előkészítés)**. A váz, a Docker-környezet és a modulbetöltő kész; üzleti funkció még nincs. A terv a `zsoltacsai/stock-manager-app` tár `docs/fountaintrade-2-plan` ágán van (`fountaintrade-plan.md`).

## Követelmények

- Docker Desktop (Compose v2). A gazdagépen **nem kell PHP, Composer vagy Node**: minden a konténerekben fut.
- Git.
- Windows: a tárat ASCII karakterekből álló útvonalon tartsd (pl. `C:\work\fountaintrade`). Ékezetes útvonalon (pl. `C:\Users\Felhasználó\...`) a PHP és a bind mount hibázott.

## Első indítás

```sh
cp .env.example .env
docker compose build
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps app php artisan key:generate
docker compose run --rm --no-deps app sh -c "npm ci && npm run build"
docker compose up -d
docker compose exec app php artisan migrate
```

Ezután az alkalmazás a <http://localhost:8080> címen érhető el.

A `vendor/` és a `node_modules/` nevesített Docker volume-ban van (nem a gazdagép mappájában), mert a Windows bind mount nagyon lassú. A `composer` és az `npm` parancsokat ezért mindig a konténerben futtasd.

## Napi parancsok

| Feladat | Parancs |
|---|---|
| Indítás / leállítás | `docker compose up -d` / `docker compose down` |
| Artisan | `docker compose exec app php artisan <parancs>` |
| Composer | `docker compose run --rm --no-deps app composer <parancs>` |
| Frontend build | `docker compose run --rm --no-deps app npm run build` |
| Vite fejlesztői szerver (HMR) | `docker compose --profile dev up -d vite` |
| Kódstílus (Pint) | `docker compose run --rm --no-deps app vendor/bin/pint` |
| Statikus elemzés (Larastan) | `docker compose run --rm --no-deps app vendor/bin/phpstan analyse --memory-limit=1G` |
| Naplók | `docker compose logs -f app worker` |

## Tesztek

```sh
docker compose run --rm test
```

A teljes tesztkészlet (PHPUnit) egy külön, memóriában (tmpfs) futó MariaDB tesztadatbázison (`mariadb-test`, `testing` adatbázis) fut; a fejlesztői adatbázist nem érinti. Egy teszt futtatása: `docker compose run --rm test php artisan test --filter=ModuleManagerTest`.

## Szolgáltatások (helyi `compose.yaml`)

| Szolgáltatás | Leírás | Cím a gazdagépen |
|---|---|---|
| `app` | PHP 8.5 php-fpm | – |
| `web` | nginx | <http://localhost:8080> |
| `worker` | sorfeldolgozó (`queue:work`, Redis) | – |
| `scheduler` | ütemező (`schedule:work`) | – |
| `mariadb` | MariaDB 12.3 LTS | `127.0.0.1:3307` |
| `redis` | Redis 8 (cache, munkamenet, sor) | – |
| `mailpit` | levelek elfogása | <http://localhost:8025> |
| `minio` | S3-kompatibilis tár | <http://localhost:9000>, konzol: <http://localhost:9001> |
| `vite` | Vite fejlesztői szerver (`dev` profil) | <http://localhost:5173> |
| `test`, `mariadb-test` | tesztfuttatás (`test` profil) | – |

A portok a `.env`-ben átállíthatók (`APP_PORT`, `FORWARD_DB_PORT`, `VITE_PORT` stb.).

## Éles környezet

Az éles környezet külön fájl: `compose.prod.yaml` (a terv 26. pontja szerint nem azonos a helyivel). A titkok környezeti változóból jönnek (`APP_KEY`, `APP_URL`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD`), mailpit, vite és minio nincs benne. Ez most csak váz: a kék-zöld telepítés, a mentés és a visszaállítás a 0.12–0.13. feladat.

```sh
docker compose -f compose.prod.yaml build
```

## Modulok

A modulok a `modules/` mappában vannak, mindegyik saját Composer path-csomag (`fountaintrade/module-<név>`) és `module.json` leíróval rendelkezik. A leírót az `App\Modules\ModuleManager` olvassa fel és ellenőrzi, majd regisztrálja a modul szolgáltatóit. A szabályok és a leíró mezői az `AGENTS.md`-ben vannak.

## Fejlesztői szabályok

Lásd az [`AGENTS.md`](AGENTS.md) fájlt (ügynököknek és embereknek egyaránt).
