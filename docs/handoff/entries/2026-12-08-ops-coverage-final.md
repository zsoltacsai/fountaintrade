### 2026-12-08, Claude, záró lefedettségi tábla (`docs/ops-coverage-final`)
- Kiindulás: az R1–R12 PR-ok (#117–#137, #141) készek; a tábla (`docs/operations/coverage.md`) még a #132 idejéből való állapotokat mutatta.
- Készült: a tábla állapota 2026-12-08; minden sor a végleges PR-hivatkozással és állapottal: R8 #132 és R12 #136, R9 #134, R10 #141 (nyitott), R11 #135, a terheléses teszt sora #133 és #137; a nyitott, nem VPS-függő pontok listája (aláírt szinkron, hibafigyelés, bérlői domain TLS, objektumzár); a „kipróbálva” rész friss bats-darabszámokkal. A PR-leírás ugyanezt a táblát és a VPS-en kipróbálandókat (átvételi azonosítók) tartalmazza.
- Szerződésváltozás: nincs. Kód nem változott.
- Kipróbálva: a hivatkozott PR-ok és azonosítók létezése és állapota (GitHub); a bats-darabszámok a megfelelő PR-ok helyi futásaiból.
- **Nincs kipróbálva:** minden VPS-hez kötött pont (lásd `docs/operations/vps-acceptance.md`); a tábla állítása a VPS-en igazolatlan viselkedésről nem szól.
- Következő: a VPS megérkezésekor (kb. 2026-12-12/13) az átvételi lista végigjátszása és a tábla „Még hátra” oszlopának frissítése.
- Frissítés (R13–R15): új sorok az aláírt gazdagép-szinkronhoz (#145), a hibafigyeléshez (#146) és az ügyfél-domainek TLS-éhez (#148); a „nincs” lista csak az ügyfél-domainek alkalmazás-oldalát, a lejárat-riasztást és az objektumzárat tartalmazza. A #145, #146, #148 CI-ja a GitHub számlázási hibája miatt nem indult el; ezt a tábla fejléce is rögzíti.
