### 2026-12-09, Claude, CI: a `deploy` job időkorlátja 20 → 30 perc (`chore/ci-deploy-timeout`)
- Készült: a `.github/workflows/ci.yml` `deploy` jobjának `timeout-minutes` értéke 20-ról 30-ra emelve (csak ez a sor).
- Indok: a `deploy` (shellcheck és bats) a `main`-en is ~16–17 percet fut (futások: 48146215204, 48163630967), így a 20 perces korlát mellett ~3 perc a tartalék; a #151-en háromszor a korláton (~20,5–20,9 perc) `cancelled` lett, miközben a bats tesztek zölden futottak. A bővülő `ops/vps/tests` csak tovább nyújtja.
- Kipróbálva: `actionlint` (`rhysd/actionlint:1.7.12`) a teljes `.github/` mappán: nincs megállapítás. A CI-futás a PR-on.
- Nincs kipróbálva: a kisebb futási idő; a lassulás oka (bats-tesztek száma, közös gép terhelése) nincs vizsgálva.
