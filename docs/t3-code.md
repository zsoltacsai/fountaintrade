# T3 Code: modulonkénti ügynökök saját worktree-ben

A terv 0.8 és 20. pontja: egy ügynök = egy modul = egy ág = egy worktree. A T3 Code-ban ez egy szál (thread) modulonként, a szál saját worktree-jével. Ez a leírás azt rögzíti, hogyan kell egy ilyen worktree-t használhatóvá tenni, és mik az ismert korlátok.

## Szálak és ágak

- Modulonként egy szál, az ág neve `module/<modul>/<feladat>` (más munka: `feat/...`, `fix/...`, `docs/...`). A szál worktree-je a friss `origin/main`-ből indul.
- A szál csak a saját modul mappájában dolgozik (`modules/<Modul>/`); a `Contracts`, a közös események és a Core az Architekt szálának feladata (lásd `AGENTS.md`, „Több ügynökös munka”).
- Minden szál ugyanazt a Docker-image-et (`fountaintrade-app:dev`) használja, de saját compose-projektet, saját volume-okat (`vendor`, `node_modules`, adatbázis) és saját portokat. Ha egy ág a `Dockerfile`-t módosítja, a worktree `.env`-jében adj neki külön image-nevet (`APP_IMAGE=fountaintrade-app:<ág>`), különben a többi worktree image-ét írja felül.

## A worktree előkészítése

Új worktree-ben, a worktree gyökeréből:

```sh
bash scripts/worktree-setup.sh          # .env, függőségek, Boost-skillek
bash scripts/worktree-setup.sh --up     # ugyanez, plusz a saját stack (app, web) az MCP-hez
```

Windows PowerShellből vagy `cmd`-ből ugyanez (a `.ps1` a Git Bash-t keresi meg a `git --exec-path` alapján, így nem a WSL `bash.exe`-je indul):

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\worktree-setup.ps1 [--up]
```

A szkript lépései (idempotens, a verziózott fájlokat nem módosítja):

1. `.env` a `.env.example`-ből, ha nincs. Worktree-ben (nem a fő példányban), ha a `.env`-ben még nincs `COMPOSE_PROJECT_NAME`, beírja: a projektnév `ft-<ágnév-slug>` (pl. `module/catalog/products` → `ft-module-catalog-products`; ha egy másik worktree már használja, `-2`, `-3` utótaggal), és a portokat (lásd lent). Ha a `.env` már be van állítva, nem nyúl hozzá. A fő példányban az alapértelmezett projektnév és portok maradnak.
2. `docker compose run --rm --no-deps -T app composer install`.
3. `php artisan key:generate` a konténerben, ha az `APP_KEY` üres.
4. `npm ci` a konténerben (a Boost a `node_modules` alapján ismeri fel az Inertia/Vue csomagokat; üres `node_modules` mellett kihagyná az `inertia-vue-development` skillt, és a `boost.json`-ból is törölné).
5. `docker compose run --rm --no-deps -T boost` (`boost:update`, `APP_ENV=local`): `.claude/skills`, `.agents/skills`, az `AGENTS.md` generált blokkja.
6. Ellenőrzés: a 2–5. lépés előtt és után összeveti a munkafa nem commitolt fájljait (tartalom-hash alapján); ha a generálás verziózott fájlt módosított, hibával (kilépési kód 1) áll le és kiírja a fájlokat. Tiszta munkafában ez egyenértékű a `git diff --exit-code`-dal, de a worktree-ben már meglévő saját módosításokat nem jelzi hibának.
7. Csak `--up` esetén: `npm run build`, `docker compose up -d app web` (a függőségekkel: `mariadb`, `redis`, `rustfs`, `rustfs-init`), `php artisan migrate --force`. Alapból nem indít hosszan futó konténert.

A worktree törlése előtt (a T3-ban a szál lezárásakor):

```sh
bash scripts/worktree-teardown.sh
```

Ez a worktree saját compose-projektjére (`.env` `COMPOSE_PROJECT_NAME`, csak `ft-*`) `docker compose -p <projekt> --profile '*' down --volumes --remove-orphans`-t futtat. A fő példányban nem fut le (hibával kilép), így a fő adatbázist nem törölheti. Az image-et nem törli.

## Portkiosztás

| Kulcs | Fő példány | Worktree |
|---|---|---|
| `APP_PORT` (nginx), `APP_URL` | 8080 | blokk + 0 |
| `FORWARD_DB_PORT` (MariaDB) | 3307 | blokk + 1 |
| `FORWARD_MAILPIT_DASHBOARD_PORT` | 8025 | blokk + 2 |
| `FORWARD_RUSTFS_PORT` | 9000 | blokk + 3 |
| `FORWARD_RUSTFS_CONSOLE_PORT` | 9001 | blokk + 4 |
| `VITE_PORT` | 5173 | blokk + 5 |

- A blokk `20000 + 10 × slot`, ahol a slot a projektnévből számolt `cksum` (1–900), így ugyanaz az ág ugyanazt a blokkot kapja (20010–29015).
- Ha a blokk bármelyik portja foglalt, a következő slotot próbálja. Foglaltnak számít: ami a gazdagépen figyel (`ss`, Windows-on `netstat -an`), ami a Windows által kizárt porttartományba esik (`netsh interface ipv4 show excludedportrange`), amit egy másik worktree `.env`-je már lefoglalt (`git worktree list`), és a fő példány alapértelmezett portjai.
- A kiosztás a `.env`-be kerül, és ott marad; ha később ütközés lenne, a `.env` portjai kézzel átírhatók.
- A `test` és a `ci` szolgáltatás nem foglal portot, ezért a tesztek a `--up` nélkül, a fő példány mellett is futnak: `docker compose run --rm test`.

## A Boost MCP worktree-ben

- A `.mcp.json` (Claude Code) és a `.codex/config.toml` (Codex) parancsa `docker compose exec -T app php artisan boost:mcp`. A Compose a projektnevet a munkamappa `.env`-jéből veszi, így a worktree-ben a worktree saját `app` konténerét éri el, ha az fut: ehhez `scripts/worktree-setup.sh --up` kell.
- `--up` nélkül az MCP-szerver nem indul el (nincs futó `app`); a skillek és az irányelvek ettől még működnek.
- A szál végén a stack leállítása: `docker compose stop` (megtartja az adatokat) vagy `bash scripts/worktree-teardown.sh` (mindent töröl).

## Javasolt T3 projekt-szkript

A T3 projekt beállításaiban egy szkript, amely új worktree létrehozásakor lefut:

```text
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\worktree-setup.ps1
```

Ha a T3 a szkriptet Git Bash-ben (vagy Linuxon, macOS-en) futtatja: `bash scripts/worktree-setup.sh`. MCP-t használó szálhoz (adatbázis-séma, napló) a `--up` kapcsoló is kell; erőforrás miatt nem ez az alapértelmezés.

## Ismert korlátok

- **Nem ASCII worktree-útvonal.** A T3 a worktree-ket a `C:\Users\<felhasználó>\.t3\worktrees\fountaintrade\...` alá teszi; ez nem állítható, és ékezetes felhasználónévnél nem ASCII. A gazdagépen ezért PHP-t, Composert, Node-ot futtatni tilos (az `AGENTS.md` szerint egyébként sem fut ott): minden a konténerben fut, a bind mount ott a `/var/www/html`. A két T3-próbában a `docker compose run --rm test` így ilyen útvonalon is zöld volt.
- **Skillek a fő példányból.** A `.claude/skills` és az `.agents/skills` generált, nem verziózott; friss worktree-ben a szkript előtt nincs meg. A Claude Code ilyenkor a fő példány (vagy a felhasználói mappa) skilljeit láthatja, ezért a szkriptet a szál első munkája előtt kell futtatni. A Codex a munkamenet közben létrehozott `.agents/skills`-t is felismerte.
- **Codex: `AGENTS.md` mérete.** A Codex az `AGENTS.md`-láncot csak a `project_doc_max_bytes` határig olvassa (alapból 32 KiB, a lánc együtt). A `.codex/config.toml` ezt 64 KiB-ra emeli, de a Codex a projekt `.codex/config.toml`-ját **csak megbízhatónak jelölt projektben** olvassa; a T3 által létrehozott worktree-útvonal külön projekt, amelyet a Codex első indításkor megbízhatónak kell jelölni (vagy a kulcsot a felhasználói `~/.codex/config.toml`-ba kell írni). Ezért a gyökér `AGENTS.md` maga is 32 KiB alatt marad: az átadási napló a `docs/handoff-log.md`-ben van.
- **Közös image.** Az `APP_IMAGE` alapból minden worktree-ben `fountaintrade-app:dev`; a `Dockerfile`-t módosító ág állítson külön image-nevet (lásd fent).
- **Első futás ideje.** Friss worktree-ben a `composer install` és az `npm ci` üres volume-ba telepít (nincs megosztott cache), ez percekig tart.
