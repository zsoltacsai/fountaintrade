# Self-hosted GitHub Actions runner (terv)

Ez a leírás a jövőbeli CI-futtató beállítását rögzíti. **Most semmi nincs telepítve**: nincs runner és nincs GitHub-tár; a `.github/workflows/ci.yml` csak helyben ellenőrzött (`actionlint`). A GitHub által adott futtatók számlázási blokk miatt nem használhatók, ezért a CI egy saját VPS-en futó runneren fog menni.

## Alapelvek

- **Csak privát tárhoz.** Nyilvános tárhoz self-hosted runnert nem kötünk: egy idegen fork PR-je tetszőleges kódot futtatna a gépen. Ha a tár valaha nyilvános lesz, a runnert előbb le kell választani.
- **Külön gép vagy dedikált VM.** A runner nem a production VPS-en fut, és nem fér hozzá a production titkaihoz, adatbázisához vagy Docker-démonjához.
- **Külön, nem root felhasználó** (pl. `ghrunner`), jelszó nélküli `sudo` nélkül. A runner szolgáltatás (`svc.sh install ghrunner`) ezzel a felhasználóval fut.
- **Nincs `docker` csoport a hoston.** A `docker` csoport tagsága gyakorlatilag root-jog. Helyette **rootless Docker** a `ghrunner` felhasználónak (`dockerd-rootless-setuptool.sh install`, `DOCKER_HOST=unix:///run/user/<uid>/docker.sock`), vagy ha ez nem megy, egy csak a CI-re használt, eldobható VM, amelyen a Docker-démon semmi mást nem lát.
- Rootless Dockerben a konténer `root` felhasználója a hoston a `ghrunner`-re képeződik le, így a bind mounttal (`.:/var/www/html`) írt fájlok (`public/build`, `resources/js/actions`, `bootstrap/cache` stb.) a runner felhasználójáé maradnak, és a következő `actions/checkout` ki tudja takarítani a munkamappát. Rootful Dockerrel ez nem teljesülne.

## Címkék

A workflow minden jobja ezt kéri: `runs-on: [self-hosted, linux, fountaintrade]`. A `self-hosted` és a `linux` címkét a runner magától kapja; a `fountaintrade` címkét a regisztrációkor kell megadni:

```sh
./config.sh --url https://github.com/<tulajdonos>/<tár> --token <regisztrációs token> \
    --name ft-ci-1 --labels fountaintrade --unattended --replace
```

A `fountaintrade` címke az `.github/actionlint.yaml`-ban is szerepel, hogy az `actionlint` ismerje.

## Ami a gépen kell

- Git, Docker Engine (rootless) Compose v2 bővítménnyel, `bash`.
- PHP, Composer és Node **nem** kell: minden lépés a tár `Dockerfile`-jából épített `dev` image-ben fut (`docker compose run --rm ci <lépés>`).
- Elég lemezhely a Docker build cache-nek és a MariaDB, RustFS image-eknek. Időnként `docker builder prune --filter until=168h` és `docker image prune` (pl. heti `systemd` timerrel).

## Párhuzamos futások és takarítás

- Minden job saját Compose projektnevet kap (`ft-ci-<run_id>-<attempt>-<job>`) és saját image-taget (`fountaintrade-app:ci-...`), így a párhuzamos futások volume-ai, hálózatai és konténerei nem ütköznek.
- A jobok utolsó lépése `if: always()` mellett `docker compose --profile ci down --volumes --remove-orphans`, majd törli a job image-tagjét. Megszakított futásnál is lefut.
- A `concurrency` beállítás PR-enként leállítja a régebbi futást, ha új commit érkezik; a `main` futásait nem szakítja meg.

## Frissítés

- A runner alkalmazás alapból önfrissítő; ezt hagyjuk bekapcsolva, és havonta ellenőrizzük, hogy a verzió nem maradt-e le (a GitHub egy idő után elutasítja a régi runnert).
- Az operációs rendszer és a Docker biztonsági frissítései automatikusan (`unattended-upgrades`), a Docker főverzió-váltása kézzel.
- Az actionök főverzióra rögzítettek (`actions/checkout@v6`); a főverzió-váltás külön PR, zöld `CI Gate`-tel.

## Titkok

- A CI-nek most **nincs szüksége titokra**: a tesztek a `compose.yaml` tesztszolgáltatásaival (`mariadb-test`, `rustfs-test`) és a benne lévő, csak tesztre szánt kulcsokkal futnak. A workflow `permissions: contents: read`, és az `actions/checkout` `persist-credentials: false`, így a `GITHUB_TOKEN` nem marad a munkamappában.
- Ha később titok kell (pl. registry-feltöltés a telepítéshez), az GitHub Actions secretként vagy environment secretként kerül be, csak az azt igénylő jobba, `env:` alatt; soha nem a tárba, a naplóba vagy a runner gép fájljaiba.
- A runner regisztrációs tokenje egyszer használatos, nem kerül el sehova. A runner gépen nincs production kulcs, SSH-kulcs a production géphez vagy felhőhozzáférés.

## A `main` védelme

Amikor a tár és a runner elkészül: branch protection (vagy ruleset) a `main`-en, kötelező állapot-ellenőrzés: **`CI Gate`**. A `CI Gate` job `needs:` az összes többi jobra, `if: always()`, és csak akkor zöld, ha mindegyik `success`; így egy kihagyott vagy megszakított job sem engedi be a PR-t. A telepítés később csak zöld `CI Gate` és tag után indulhat.
