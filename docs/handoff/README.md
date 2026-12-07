# Átadási napló: bejegyzés-fájlok

Az átadási napló és a modulok változásnaplója **PR-onként külön fájlba** íródik. A korábbi közös fájlok (`docs/handoff-log.md`, `docs/modules/<Modul>/handoff-log.md`, `modules/<Modul>/CHANGELOG.md`) változatlan archívumok: a tetejükön egy `> **Archívum.**` megjegyzés áll, és a CI hibázik, ha ezen túl bármi módosul bennük. Így a PR-ok nem írnak ugyanarra a helyre, és egy beolvadás nem teszi ütközővé a többi nyitott PR-t.

## Hová írj

| Mi | Fájl | Mikor |
|---|---|---|
| Rendszerszintű bejegyzés | `docs/handoff/entries/<ÉÉÉÉ-HH-NN>-<téma>.md` | minden PR, a munkamenet végén (DoD P13) |
| Modul átadási naplója | `docs/modules/<Modul>/handoff/<ÉÉÉÉ-HH-NN>-<téma>.md` | modulmunkánál, a rendszerszintű bejegyzés mellett |
| Modul változásnaplója | `modules/<Modul>/changelog.d/<téma>.md` | modulmunkánál, ha a változás a modul `CHANGELOG.md`-jébe tartozna |

Egy PR csak a saját új fájlját hozza létre; a közös naplófájlokat és a többi PR fájljait nem szerkeszti. A `<téma>`: kisbetűs ASCII szó-lista kötőjellel (`[a-z0-9]+(-[a-z0-9]+)*`), egyedi legyen (pl. az ág neve vagy a feladat: `data-protection-s5`).

## Formátum

Bejegyzés (`entries/`, `handoff/`): az első sor `### <ÉÉÉÉ-HH-NN>, <ki>, <téma>`, a dátum egyezik a fájlnév dátumával; alatta a tartalom ugyanúgy, ahogy eddig (Készült, Kipróbálva, Nincs kipróbálva, Következő; lásd az `ft-handoff` skillt). A modulnapló bejegyzése röviden hivatkozhat a rendszerszintűre.

```markdown
### 2026-12-08, Claude, Catalog: termékváltozatok (3.2)
- Készült: ...
- Kipróbálva: ...
- Nincs kipróbálva: ...
- Következő: ...
```

Változásnapló-részlet (`changelog.d/`): a fájl tartalma a `CHANGELOG.md`-ben megszokott lista, `- `-vel kezdődő elemekkel; a verziófejlécet a kiadás állítja össze, nem a részlet.

## Összefésült nézet

```sh
bash scripts/handoff-log-build.sh                       # docs/handoff-log.md nézet (legújabb felül, utána az archívum)
bash scripts/handoff-log-build.sh --module Core         # a Core modulnapló nézete
bash scripts/handoff-log-build.sh --changelog Core      # a Core CHANGELOG.md nézete
bash scripts/handoff-log-build.sh --out storage/handoff-view/handoff-log.md
```

A kimenet a standard kimenetre megy (vagy a `--out` fájlba, a `storage/handoff-view/` git-ből kizárt); soha nem kerül verziózásra. Munka elején az utolsó bejegyzéseket innen vagy közvetlenül az `entries/` fájlnevek (dátum) szerinti sorából olvasd.

## Ellenőrzés

`sh scripts/check-handoff-log.sh` (a CI `lint` lépése, a `docker compose run --rm ci lint` része) hibázik, ha:

- egy bejegyzés vagy részlet fájlneve, fejléce, dátuma vagy tartalma nem a fenti formátumú;
- egy archív fájl az `Archívum` megjegyzésen túl módosult (az összehasonlítás a `docs/handoff/archive.sha256` SHA-256 értékével történik; a megjegyzés sora és az utána álló üres sor nem számít);
- egy archív fájl nem hordozza a megjegyzést, vagy egy nem felsorolt (új) napló vagy changelog a címen túl tartalmat kap. Új modul `CHANGELOG.md`-je csak a címsorból és a megjegyzésből áll, a változások a `changelog.d/` alá mennek.

A `docs/handoff/archive.sha256` újraírása (`sh scripts/check-handoff-log.sh --write-manifest`) szándékos archívum-módosítás esetén lehetséges, az Architekt hatáskörében; a PR-ban indokolni kell. Ilyen a kiadási commit is: a `CHANGELOG.md`-ben a `## X.Y.Z` szakaszt a modul `changelog.d/` részleteiből állítja össze (`bash scripts/handoff-log-build.sh --changelog <Modul>` a kiindulás), a részleteket törli, és frissíti a jegyzéket (`docs/release-process.md` 2. pont).

A `.gitattributes` az archív fájlokra `merge=union` stratégiát állít be (helyi `git merge` és `git rebase`: mindkét oldal sorai megmaradnak). A GitHub PR-összeolvasztása ezt nem veszi figyelembe, ezért a fő védelem a külön fájl.

## Nyitott PR migrációja

Az új PR-ok eleve ezt a szabályt követik. Az **ennek a változásnak a beolvadása előtt indított**, a közös fájlokat módosító PR-nak a `main` beolvasztása után egyszer rendeznie kell:

1. Az ütköző archív fájlokat a `main` változatára kell állítani: `git checkout origin/main -- docs/handoff-log.md docs/modules/<Modul>/handoff-log.md modules/<Modul>/CHANGELOG.md` (csak amelyik érintett).
2. A saját bejegyzést (és changelog-sorokat) át kell vinni új fájlba a fenti szabály szerint: a korábban felülre írt bekezdés a fájl törzse, a fejléc változatlan.
3. `sh scripts/check-handoff-log.sh` zöld legyen, majd push.

Más PR ágához nem nyúlunk: a migrációt mindenki a saját ágán végzi.
