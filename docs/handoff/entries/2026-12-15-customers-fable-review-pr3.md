### 2026-12-15, Claude, Customers: Fable záró átvizsgálás javítása, PR3 (alacsony találatok)
- Készült:
  - **A1:** a PR2 adószám-szabálya megszüntette (nem ASCII adószám 422, nem 500).
  - **A2:** a lista és a `CustomerDirectory::search()` a `%`, `_` és `\` karaktert escape-eli (`LikePattern`).
  - **A3:** a `CustomerDirectory::find()` nem numerikus szöveges azonosítóra `null`.
  - **A4:** a `created`/`updated` audit kontextusából is kikerült a név (a törlésé a PR1-ben); a régi sorok megmaradnak.
  - **A7:** `docs/permissions.md` a valós viselkedést írja (a POS vevőkeresője a POS jogával fut), a modul `AGENTS.md`-je a GDPR export/törlést már nem tagadja (PR1).
- Nincs javítva, prioritással (döntés vagy más modul kell):
  1. **A8 (közepes):** import: adószám nélküli meglévő vevő e-mailjével azonos sor új vevőt hoz létre, ha a sorban adószám is van; tulajdonosi döntés: létrehozás vagy frissítés az adószámmal.
  2. **A5 (közepes):** `import_run_changes.before` személyes adatot őriz 90 napig, adatalanyi törlő nélkül; Import modul feladata (törlő vagy a `before` tartalmának szűkítése).
  3. **A6 (alacsony):** a vevő-audit nem atomi (hibaelnyelés, commit utáni esemény); Core szerződés kérdése (tranzakción belüli audit).
  4. Egyedi adószám-index és a magyar törzsszám ellenőrző számjegye (K4 maradéka): tulajdonosi döntés.
  5. Vevőkorlát (P10h): a csomagban nincs vevőlimit, nem új funkció.
- Kipróbálva: lásd a PR leírását.
