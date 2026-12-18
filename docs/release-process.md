# Kiadási folyamat (image-kiadás, verziózás, szerződéses szabályok)

Állapot: 2026-12-07 (a terv 10. pontja „Kiadás”, a 16. pont 7. szakasza). A workflow, a jegyzet-generátor és a hozzájuk tartozó tesztek elkészültek; **GitHubon, GHCR-be töltéssel, cosign-aláírással és valódi GitHub Release-szel még nem futottak** (lásd „Mi nincs kipróbálva”).

Kapcsolódó dokumentumok: [`deploy.md`](deploy.md) (a telepítő és a contract fázis), [`backup.md`](backup.md), [`ci-runners.md`](ci-runners.md), `AGENTS.md` (CI és Production-first).

## 1. Áttekintés

```
release commit (main) ──► v2.1.0 címke ──► .github/workflows/release.yml
                                              1. a címke a main-en van, a CI Gate zöld ezen a SHA-n
                                              2. ft-release check (verzió, manifest, modulverziók, changelogok)
                                              3. image-ek: app (prod), web, backup-tools → ghcr.io, SBOM + provenance
                                              4. cosign kulcs nélküli aláírás és azonnali ellenőrzés
                                              5. kiadási jegyzet + release-meta.json + SBOM-ok → GitHub Release
                                                                          │
                                       ft-deploy check (R2) / admin „Frissítések” (R3) ◄─┘
```

A telepítő (`ft-deploy`) a kiadást a címke szerinti image-ekből és a Release `release-meta.json` mellékletéből ismeri; a kiadás után nincs kézi lépés a tárban.

## 2. Verziózás

| Mi | Szabály |
|---|---|
| Alkalmazás | szemantikus verzió (`X.Y.Z`, előkiadás: `X.Y.Z-rc.1`); a címke `vX.Y.Z`; az image-ek címkéje `X.Y.Z` (nincs `latest`) |
| Modul | a `module.json` és a `composer.json` verziója egyezik (a rendszer indulása ellenőrzi); **ha egy modul a legutóbbi címke óta változott** (a `tests/`, az `AGENTS.md`, a `CHANGELOG.md` és a `changelog.d/` nem számít), a verziója nagyobb legyen, és a `CHANGELOG.md`-ben legyen a verzióhoz szakasz `## X.Y.Z` fejléccel (a „fejlesztés alatt” jelölés a kiadáskor már nem maradhat); a szakaszt a kiadási commit állítja össze a `modules/<Modul>/changelog.d/` részletekből (a részletek törlődnek, `sh scripts/check-handoff-log.sh --write-manifest` frissíti a jegyzéket: [`docs/handoff/README.md`](handoff/README.md)) |
| Kiadási jegyzék | a `release-manifest.json` a kiadások sorrendje; a telepítő ebből dönti el, hogy két verzió között hány kiadás van (contract fázis, 7. pont); a kiadási commitban `php artisan ft:release:manifest X.Y.Z` írja be |
| Kiadás-döntések | a `release.json`: `min_upgrade_from` (a legrégebbi verzió, amelyről közvetlenül lehet frissíteni; a közbenső kiadás nem ugorható át), `requires_maintenance` és `maintenance_reason` |

Az `ft-release check` mindezt ellenőrzi (`ops/release/ft-release`, 17 bats-teszt: `ops/release/tests`).

## 3. A `release.json`

```json
{
    "min_upgrade_from": "2.0.0",
    "requires_maintenance": false,
    "maintenance_reason": ""
}
```

- A kiadás **döntése**, nem automatikus: a kiadási commitban kell átírni. A build-argumentumként az image-be kerül (`io.fountaintrade.min-upgrade-from`, `io.fountaintrade.requires-maintenance` címke), a Release jegyzetében és a `release-meta.json`-ban is látszik.
- `min_upgrade_from`: ha egy kiadás nem léphető át (pl. az átnevezés N+2 kiadása előtt a N+1 kell), itt kell megadni a legrégebbi még közvetlenül frissíthető verziót. A telepítő a régebbit megtagadja.
- `requires_maintenance: true`: csak akkor, ha a séma-változás online nem végezhető el, vagy a régi kód nem fut az új sémán (a terv 10. pontja: „Karbantartási mód csak akkor, ha a migráció nem kompatibilis visszafelé”). Indok kötelező (`maintenance_reason`). A frissítő ügynök ezt a címkét olvassa (R2), az admin felület a telepítés előtt megmutatja.
- Az `ft-release check` elutasítja: ismeretlen kulcsot, a kiadásnál újabb `min_upgrade_from`-ot, indok nélküli vagy indokkal rendelkező „nem kell karbantartás” értéket.

## 4. Szerződéses szabályok (expand / contract, visszalépési határ)

A teljes leírás: [`deploy.md`](deploy.md) 7. pont és a terv 10. pontja. Ami a kiadáskor számít:

- **Egy kiadáson belül csak bővítő (expand) migráció** van a `database/migrations/` (és a modulok `database/migrations/`) mappában; destruktív utasítás ott az `ft:migrate`-ben megtagadva (`DestructiveMigrationGuard`).
- **Destruktív változás csak a `contract/` mappában**, `#[UnusedSince('X.Y.Z')]` jelöléssel; a telepítő csak akkor futtatja, ha a telepített verzió a `release-manifest.json` szerint legalább **két kiadással** későbbi, mint az `UnusedSince` (N → N+2).
- **Szigorú visszalépési határ:** a contract után az új határ N+1; N-re már nem lehet visszalépni (átnevezésnél az N kiadás még írja a régi elemet). A telepítő naplózza a határt (`rollback floor`), és az ennél régebbire visszalépést megtagadja.
- A **mentés** minden telepítés előtt és a contract előtt is lefut (`docs/backup.md`); sikertelen mentésnél nincs telepítés.
- CI: a `compat` job az előző kiadás kódját futtatja az új sémán; a destruktív utasítás a `contract/` mappán kívül a CI-ben elbukik.
- A kiadási jegyzet a **migrációk listáját** (bővítő és contract, utóbbinál az `UnusedSince`) a két címke közötti különbségből generálja (`git diff`), nem kézzel; az első kiadásnál minden migrációt felsorol.
- Karbantartási módot igénylő változás (pl. elsődleges kulcs cseréje) csak a `release.json` `requires_maintenance` jelzésével kerülhet kiadásra; az állapotoldalon előre jelezni kell (R5).

## 5. Kiadás lépésről lépésre (ellenőrzőlista)

Kiadási felelős: a tulajdonos vagy a kijelölt ügynök. A kiadás mindig a `main`-ről megy.

1. [ ] A `main` legutóbbi commitján a `CI Gate` zöld; nincs nyitott, a kiadást érintő blokkoló PR.
2. [ ] Kiadási ág (`chore/release-X.Y.Z`) a `main`-ről, és ezek **egy PR-ban**:
   - [ ] a megváltozott modulok `module.json` és `composer.json` verziója léptetve, a `CHANGELOG.md`-ben `## X.Y.Z` szakasz (a „fejlesztés alatt” jelölés nélkül);
   - [ ] `php artisan ft:release:manifest X.Y.Z` (a `release-manifest.json` utolsó eleme);
   - [ ] utána `docker compose run --rm --no-deps app npx vp fmt release-manifest.json`: a parancs többsoros JSON-t ír, a `frontend` job `vp check` lépése pedig egysoros tömböt vár (a `2.0.0-alpha.1` kiadásnál ezen bukott el a PR első futása)
   - [ ] `release.json` átnézve: `min_upgrade_from`, `requires_maintenance` (ha igen: indok);
   - [ ] ha van contract-migráció: az `UnusedSince` és a manifest szerint a határ a jegyzetben látszik; a mentés-horog működik;
   - [ ] `bash ops/release/ft-release check X.Y.Z` zöld (a CI-ben a címkén a `release.yml` is lefuttatja; helyben: `docker compose run --rm --no-deps --entrypoint bash ci ops/release/ft-release check X.Y.Z`).
3. [ ] A PR beolvad a `main`-be (zöld `CI Gate`).
   - [ ] **Éles-szerű próba a címkézés előtt** (kötelező, a `2.0.0-alpha.1` tanulsága: a `CI Gate` zöldje mellett a telepítés a trigger-es migráción elbukott, mert a CI adatbázisában nincs binlog): a `main` commitjából épített image-gel, eldobható, éles beállítású környezetben (`compose.prod.yaml` mariadb-je binlogosan, nem-SUPER alkalmazás-felhasználóval, üres adatbázis) teljes `ft-deploy install` lefut `ready` és `smoke` zölddel, és az `ft:preflight` nem ad `FAIL`-t a kiadás saját hibái miatt; az eredmény a kiadási PR-ben. Az automatizálás külön szelet.
4. [ ] Címke a beolvadt commiton: `git tag vX.Y.Z <sha> && git push origin vX.Y.Z` (a címkét csak a tulajdonos teszi fel; a `main` védett, a címke nem).
5. [ ] A `release.yml` lefut (a Release lépéseit a 6. pont írja le); ha elbukik, a 8. pont.
6. [ ] Ellenőrzés a kiadás után:
   - [ ] a GitHub Release létezik, a jegyzet a modulok változásait és a migrációk listáját tartalmazza, mellékletben a `release-meta.json` és három SBOM;
   - [ ] `cosign verify` kézzel (a 7. pont parancsa) egy tiszta gépen;
   - [ ] `docker buildx imagetools inspect ghcr.io/<owner>/fountaintrade-app:X.Y.Z` mutatja az SBOM- és a provenance-bizonyítékot;
   - [ ] az image-címkék: `docker inspect --format '{{ json .Config.Labels }}'` (verzió, revízió, `min-upgrade-from`, `requires-maintenance`).
7. [ ] Telepítés: az admin „Frissítések” oldalról vagy `ft-deploy deploy X.Y.Z` (`docs/deploy.md` 3. pont); a telepítés előtt a mentés automatikusan lefut.

## 6. Mit csinál a `release.yml`

Esemény: `v*.*.*` címke push. Futtató: ugyanaz a `CI_RUNS_ON` kifejezés, mint a CI-ben (alapból a self-hosted runner, `docs/ci-runners.md`). A jogosultságok a jobra szűkítettek: `contents: write` (Release), `packages: write` (GHCR), `id-token: write` (cosign), `checks: read` (a CI Gate lekérdezése); külön titok nincs.

| Lépés | Mit csinál | Ha elbukik |
|---|---|---|
| a címke a `main`-en van | `git merge-base --is-ancestor` az `origin/main` ellen; a `main` ágat az `actions/checkout` (`fetch-depth: 0`) hozza be, külön `git fetch` nincs, mert a `persist-credentials: false` miatt privát tárnál hitelesítés nélkül elbukna | nincs kiadás (csak a `main`-ből) |
| CI Gate | `actions/github-script`: a címke SHA-jára az ellenőrzés zöldjét várja (legfeljebb 100 perc). Az ellenőrzés neve egy helyen, a job `CI_GATE_CHECK` környezeti változójában van; ha 20 percig egyetlen ilyen nevű ellenőrzés sem jelenik meg (pl. átnevezték a CI Gate jobot), a lépés érdemi hibaüzenettel elbukik, nem vár a végtelenségig | nincs kiadás |
| `ft-release check` | verzió, `release.json`, a manifest utolsó eleme, modulverziók, changelogok (a CI-image-ben fut: `jq`, `git`) | nincs kiadás |
| `ft-release build-args` | a `FT_VERSION`, `FT_MIN_UPGRADE_FROM`, `FT_REQUIRES_MAINTENANCE` a `release.json`-ból | nincs kiadás |
| „még nincs kiadva” | ha a három repositoryban az `X.Y.Z` címke már létezik, elbukik: **kiadott verziót soha nem írunk felül** | nincs kiadás |
| image-ek | `prod` → `…/fountaintrade-app:X.Y.Z`, `web` → `…/fountaintrade-web:X.Y.Z`, `ops/backup/tools` → `…/fountaintrade-backup-tools:X.Y.Z`; `sbom: true`, `provenance: mode=max`; az image-ben: `FT_VERSION`, `FT_REVISION` (env), `org.opencontainers.image.version/revision/source`, `io.fountaintrade.min-upgrade-from`, `io.fountaintrade.requires-maintenance` (címke) | az image-ek lehet, hogy már fent vannak; lásd a 8. pontot |
| cosign | `cosign sign --yes <repo>@<digest>` (kulcs nélkül, a workflow OIDC-azonosságával), azonnal `cosign verify` az azonossággal | lásd a 8. pontot |
| SBOM | `docker buildx imagetools inspect --format '{{ json .SBOM }}'` mindhárom image-re; a lépés ellenőrzi, hogy a fájl nem üres JSON-objektum (lásd lent) | nincs kiadás |
| jegyzet és meta | `ft-release notes` és `ft-release meta` a digest-hivatkozásokkal | |
| GitHub Release | `softprops/action-gh-release`: jegyzet, `release-meta.json`, SBOM-ok; a `-` jelű verzió (pl. `2.1.0-rc.1`) előkiadás | |

Az SBOM-fájlok (`sbom-app-X.Y.Z.json`, `sbom-web-X.Y.Z.json`, `sbom-backup-tools-X.Y.Z.json`) formája a buildx `{{ json .SBOM }}` sablonjának kimenete, nem önmagában egy SPDX-dokumentum: a buildx az image-index platformonkénti attesztációit gyűjti egy JSON-objektumba. Várt alak többplatformos image-nél `{"linux/amd64": {"SPDX": { ...SPDX-dokumentum... }}}`, egyetlen platformnál `{"SPDX": { ...SPDX-dokumentum... }}`; az SPDX-dokumentum a `spdxVersion`, `packages`, `relationships` mezőket tartalmazza. Az eszközök (pl. `grype sbom:`, `jq '.. | .SPDX? // empty'`) előtt az `SPDX` kulcs alatti részt kell kivenni. Az alak az első valódi kiadáskor ellenőrzendő (lásd lent); a workflow csak annyit kényszerít ki, hogy a kimenet nem üres JSON-objektum.

Az aláírás azonossága (a telepítőnek, `ops/deploy/deploy.env.example` `FT_COSIGN_ARGS`): `https://github.com/<owner>/fountaintrade/.github/workflows/release.yml@refs/tags/vX.Y.Z`, kibocsátó `https://token.actions.githubusercontent.com`. A telepítő a tervezett `FT_COSIGN_VERIFY=1` mellett a digestre rögzített hivatkozást ellenőrzi.

## 7. Kiadási jegyzet és `release-meta.json`

A jegyzet (`ft-release notes`) szakaszai: telepítési szabályok (`min_upgrade_from`, karbantartás kell-e, a visszalépési szabály), az image-ek digest-hivatkozása, a modulok táblázata (verzió, előző verzió, változott-e), a **megváltozott modulok changelog-szakasza**, a migrációk (bővítő és contract, utóbbinál `UnusedSince`).

A `release-meta.json` (`schema: 1`) a gépi párja: `version`, `tag`, `previous_tag`, `revision`, `released_at`, `min_upgrade_from`, `requires_maintenance`, `maintenance_reason`, `images.{app,web,backup_tools}` (digest-hivatkozás), `modules[]` (`directory`, `version`, `previous_version`, `changed`), `migrations.{expand,contract}[]` (`path`, `change`, `unused_since`), `host_files.{changed[],requires_update}` (a `compose.prod.yaml` és az `ops/` változásai az előző címkéhez képest; az első kiadásnál üres; a jegyzet „Gazdagép-fájlok” szakasza és az `ft-bootstrap sync` ezt használja). A frissítő ügynök és az admin felület ezt olvassa (R2, R3), így nem kell a jegyzetet értelmezni. Az `ft-bootstrap sync` kiadási módja (git-klón nélküli gazdagép, `deploy.md` 10. pont) a `revision`-t és az `images.app` digest-hivatkozást használja: a forrásarchívum commitját a `revision`-höz, a cosign-aláírás `githubWorkflowSha` mezőjét pedig ugyanahhoz a `revision`-höz köti.

Kézi ellenőrzés tiszta gépen (a `<owner>` a GitHub-szervezet kisbetűvel):

```sh
cosign verify \
  --certificate-identity "https://github.com/<owner>/fountaintrade/.github/workflows/release.yml@refs/tags/vX.Y.Z" \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com \
  ghcr.io/<owner>/fountaintrade-app@sha256:<digest>
```

## 8. A kiadás újrafuttatása és a hibás kiadás

- **Egy kiadott verzió nem íródik felül.** Ha a workflow az image-ek feltöltése után bukott el (pl. aláírás, SBOM vagy Release-létrehozás), az újrafuttatás a „még nincs kiadva” lépésnél megáll. Két út: (a) az elbukott, még **nem telepített** verzió csomagjainak törlése a GitHub-csomagoldalon (mindhárom repository `X.Y.Z` címkéje), majd a futás újraindítása; (b) a következő patch-verzió kiadása. Telepített verziót soha nem törlünk.
- **Hibás, de már telepített kiadás:** visszalépés `ft-deploy rollback` (a visszalépési határig), majd javító kiadás (a következő patch). A hibás Release-t „pre-release”-re állítjuk és a jegyzetben jelezzük; a címkét nem töröljük.
- **Aláírás hiányzik:** a telepítő `FT_COSIGN_VERIFY=1` mellett megtagadja a telepítést (kilépési kód 3); ilyen kiadást nem telepítünk.
- A `release-manifest.json` a már kiadott verziót nem módosíthatja (a manifest csak bővül, a sorrendet a `ft:release:manifest` őrzi).

## 9. Mi van kipróbálva és mi nincs

**Kipróbálva** (helyben, Docker, 2026-12-07):

- `ops/release/tests` 17 bats-eset (`ft-release`: verzió, előző címke, `release.json` szabályai, manifest, modulverzió, changelog, jegyzet, migráció-lista, `UnusedSince`, karbantartás-jelzés) és shellcheck; a CI `deploy` jobja futtatja.
- A `ft-release meta`, `ft-release notes` a tár valódi tartalmán (15 modul, 76 bővítő migráció, nincs előző címke).
- A `Dockerfile` `prod` és `web` target a build-argumentumokkal: a címkék és az `FT_VERSION`/`FT_REVISION` env az image-en (az eredmény a handoff-naplóban).
- `actionlint` a `release.yml`-re (a `rhysd/actionlint:1.7.12` image-gel).

**Nincs kipróbálva** (GitHub és a VPS kell hozzá):

- Az SBOM-fájl pontos alakja egy valódi buildx-kimeneten (a fenti leírás a buildx dokumentációján alapul, nincs kipróbálva).
- A `release.yml` tényleges futása GitHubon: a GHCR-be töltés (`packages: write` a tár beállításaiban), a `docker/build-push-action` SBOM- és provenance-melléklete, a cosign kulcs nélküli aláírás (a Fulcio/Rekor elérése a self-hosted runnerről), a `softprops/action-gh-release` melléklet-feltöltése, a CI Gate várakozás (`checks: read`), a `buildx imagetools inspect --format '{{ json .SBOM }}'` kimenete.
- A self-hosted runner dind-démonjával a buildx `docker-container` driver és a GHCR-login.
- A GHCR-csomagok láthatósága (privát tár: a VPS-nek olvasási token kell, `docs/deploy.md` 3. pont).
- Az első valódi kiadás (`v2.0.0`): a modulok changelogjaiban a „fejlesztés alatt” jelölés még minden modulnál ott van; a kiadási PR dolga (5. pont, 2. lépés).
