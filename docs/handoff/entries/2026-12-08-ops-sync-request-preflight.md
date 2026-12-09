### 2026-12-08, Claude, a sync kérés gazdagép-oldali előellenőrzése (a #145 QA javításai, a #146 ágon)
- A `sync` kérés a gazdagépen is ellenőrzi a verziót, mielőtt az `ft-bootstrap`-ot indítaná (`request_sync_allowed`, `ops/deploy/lib/requests.sh`): van telepített kiadás; a verzió nem régebbi az aktívnál; egyezik az aktívval, vagy szerepel a `check` kiadáslistájában (`status/available.json`). Különben az eredmény `refused`, az `ft-bootstrap` nem fut.
- `docs/deploy.md`: a „Kérés-postaláda” rész a négy akciót (`check|deploy|rollback|sync`) nevezi meg, és leírja a `sync` előellenőrzését (a fenyegetési modell része).
- Kipróbálva: `ops/deploy/tests/requests.bats` 25/25 (új: nincs a listán, nincs lista, régebbi verzió, az aktív verzió, nincs telepítés; a meglévő sync tesztek listát kapnak).
- Nincs kipróbálva: valódi gazdagépen az `ft-deploy agent` sync kéréssel és az admin felületről induló teljes folyamat.
