---
name: ft-handoff
description: "FountainTrade: munkamenet kezdése és átadása. A központi (docs/handoff/entries) és a modul-szintű (docs/modules/<Modul>/handoff) átadási bejegyzés-fájlok formátuma, worktree-előkészítés (scripts/worktree-setup.sh), CHANGELOG, conventional commit, nincs AI-hivatkozás a commitban és a PR-leírásban, PR-alapú munka a védett main ágra, CI Gate. Használd munkamenet elején és végén, commit, push és PR előtt."
---

# Átadás, napló, commit, PR

A Claude és a Codex ugyanazt a naplót olvassa és írja. A szabályok forrása a gyökér `AGENTS.md` („Munkamegállapodás”, „CI”, „Több ügynökös munka”) és a terv 20. pontja. Mikor kész egy PR, egy modul vagy egy kiadás, és hogyan írunk elfogadási feltételt: `docs/definition-of-done.md`.

## Munkamenet elején

1. Olvasd el a gyökér `AGENTS.md`-t, a `docs/handoff/entries/` legújabb fájljait (összefésült nézet: `bash scripts/handoff-log-build.sh`; az archív `docs/handoff-log.md` teteje a régebbi bejegyzések) és az érintett modul `modules/<Modul>/AGENTS.md`-jét, valamint a `docs/modules/<Modul>/details.md` fájlját és a `handoff/` legújabb fájljait.
2. Nézd meg, hogy a kért dolog nincs-e már kész (napló, `CHANGELOG.md`, `README.md`, `git log`). A naplóban szereplő javítást ne írd felül.
3. A terv érintett pontjai: `docs/fountaintrade-plan.md`.
4. Új ág a friss `origin/main`-ből: `git fetch origin`, majd `git switch -c <ág> origin/main`. Modulmunka ága: `module/<modul>/<feladat>`; más munka: `feat/...`, `fix/...`, `docs/...`, `build/...`.
5. Új worktree-ben (pl. T3 Code-szál) először: `bash scripts/worktree-setup.sh` (saját `.env`, compose-projekt és portok, függőségek, Boost-skillek); MCP-hez `--up`. Ha a setupot a T3 projekt-szkriptje indította (a szállal párhuzamosan, kb. 2 perc), a szál első lépése a megvárása: `bash scripts/worktree-wait.sh` (0: kész; 1: hiba, időtúllépés vagy nem indult el, a napló vége kiíródik; eredmény: `storage/worktree-setup.status`, napló: `storage/logs/worktree-setup.log`). Amíg nem zöld, ne futtass tesztet vagy Composert. A Claude Code a munkamenet indulásakor a fő példány skilljeit tölti be, nem a worktree-éit: ha az ág a `.ai/skills/*`-t módosítja, a módosított `SKILL.md`-t közvetlenül olvasd, vagy indíts új munkamenetet. A worktree törlése előtt: `bash scripts/worktree-teardown.sh`. Részletek: `docs/t3-code.md`.

## Átadási napló

Helye: **PR-onként külön fájl**, a közös naplófájlt nem szerkeszted: `docs/handoff/entries/<ÉÉÉÉ-HH-NN>-<téma>.md` (a teljes rendszert érintő munka), és ha modult érintett, `docs/modules/<Modul>/handoff/<ÉÉÉÉ-HH-NN>-<téma>.md` is (a modul `AGENTS.md`-jébe napló nem kerül: lásd `docs/module-docs.md`). A `docs/handoff-log.md`, a modulnaplók és a `CHANGELOG.md` változatlan archívumok; a CI (`scripts/check-handoff-log.sh`) hibázik, ha módosulnak vagy a fájl formátuma hibás. A teljes szabály: `docs/handoff/README.md`. Magyarul. A gyökér `AGENTS.md`-be napló nem kerül: a Codex abból csak 32 KiB-ot olvas (`project_doc_max_bytes`).

A fájl első sora a fejléc (`### <ÉÉÉÉ-HH-NN>, <ki>, <téma>`, a dátum egyezik a fájlnévvel), alatta a törzs:

```markdown
### 2026-11-28, Codex, Catalog: termékváz (3.1)
- Készült: `catalog_products` tábla, `Product` modell, lista-oldal (`/app/catalog/products`), en/hu fordítás.
- Kipróbálva: `docker compose run --rm ci`: minden lépés zöld, 84 teszt (251 assertion), kilépési kód 0.
- Nem készült vagy nincs kipróbálva: a böngészős próba; a bérlő-elkülönítési teszt (a Core bérlőkezelése még nincs kész).
- Következő: termékváltozatok (3.2).
```

- Fejléc: dátum, ki (`Claude (Claude Code)` vagy `Codex`), téma (és a terv feladatszáma, ha van).
- A „Kipróbálva” pontban csak a ténylegesen futtatott parancs és a valós eredmény szerepel (`ft-testing`).
- Döntés, eltérés a tervtől, a tulajdonos döntését igénylő kérdés: külön pontban.
- Titok, token, a `.env` tartalma nem kerül a naplóba (`ft-security`).

Modulmunka végén ezek is frissülnek: a modul `changelog.d/<téma>.md` részlete (`- ` listaelemek; a `CHANGELOG.md`-t nem szerkeszted), a modul állapot-, szerződés- és eseményszakasza (`docs/modules/<Modul>/details.md`), és ha a modul verziója vagy állapota változott, a `docs/module-overview.md` („Modul-összesítő”) táblázata.

## Commit

- Kis, logikus commitok, angolul, conventional commit formában: `feat:`, `fix:`, `chore:`, `build:`, `docs:`, `test:`, `style:`, `refactor:` (pl. `feat: add catalog product list`).
- **A commit üzenetben nincs AI-hivatkozás és nincs `Co-Authored-By` sor**, „Generated with …” sor sem.
- Titkot, `.env`-et, `vendor/`-t, `node_modules/`-t, generált buildet nem commitolsz.
- Commit előtt: `docker compose run --rm ci` zöld.

## PR a védett `main`-re

- A `main` védett: közvetlenül nem pusholsz rá, csak PR-rel, és csak zöld **`CI Gate`**-tel olvad be (a `CI Gate` a `lint`, `static`, `tests`, `frontend` jobok összesítője).
- `git push -u origin <ág>`, majd `gh pr create --base main`. A PR címe conventional commit formájú, a leírása magyarul, a `.github/pull_request_template.md` szakaszaival: mi készült, mi van kipróbálva (parancs és eredmény), mi nincs kipróbálva, elfogadási feltételek, eltérés a DoD-tól, és a `docs/definition-of-done.md` 1. pontjának ellenőrzőlistája. DoD-eltérést csak Zsolt hagyhat jóvá (5. pont). **A PR-leírásban sincs AI-hivatkozás.**
- Várd meg a CI-t (self-hosted runner, `docs/ci-runner.md`): `gh pr checks <szám>`. Ha piros, javítsd ugyanazon az ágon. A PR-t csak akkor olvaszd be, ha erre kifejezett kérés van.
- Ha egy közben beolvadt PR miatt a közös naplófájlokban ütközés van (régi, még a közös fájlba író ág): az archív fájlt a `main` változatára állítod (`git checkout origin/main -- <fájl>`), a saját bejegyzésedet új fájlba viszed (`docs/handoff/README.md`, „Nyitott PR migrációja”), majd `git push --force-with-lease`.

## Jelentés a tulajdonosnak

Magyarul, röviden: a PR linkje, a commitok (hash + üzenet), mi készült, mi van kipróbálva (valós kimenettel), mi nincs kipróbálva, a következő javasolt lépés.
