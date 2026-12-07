# Modul-dokumentáció és az `AGENTS.md` mérete (a Codex 32 KiB-os korlátja)

Állapot: 2026-12-05.

## A gond

A Codex az `AGENTS.md`-láncot (a gyökér és az érintett könyvtárakig lefelé minden `AGENTS.md`) **összesen** `project_doc_max_bytes` bájtig olvassa; az alapérték 32 KiB (32 768 bájt). A gyökér `AGENTS.md` a Boost generált blokkjával együtt 30 974 bájt volt, így egy modulban dolgozva a modul `AGENTS.md`-jéből legfeljebb **1 794 bájt** fért be, a többit a Codex levágta. A modulfájlok 2,8 és 47,8 KiB közöttiek voltak: a Core fájljából a 3%-a, az Invoicingéból az 5%-a jutott el az ügynökhöz. A levágás a Core, a Catalog, a Customers, az Inventory, a Pos és a Purchasing fájljában a „Jelenlegi állapot”, a Cash és a Reports fájljában az „Elfogadási feltételek” szakaszban történt; az Invoicing, az InvoicingBillingo, az InvoicingSzamlazz és a ReceiptData fájlja ráadásul naplóbejegyzésekkel kezdődött, ezért ott a levágás naplóbejegyzés közepére esett. A nyilvános szerződések, események, táblák, nyitott feladatok tehát sehol nem jutottak el az ügynökhöz, a ReceiptData „Szabályok” szakasza (a fájl végén) sem.

A `.codex/config.toml` ugyan 64 KiB-ra emeli a korlátot (`project_doc_max_bytes = 65536`), de a Codex a projekt `.codex/config.toml`-ját **csak megbízhatónak jelölt projektben** olvassa, a T3 által létrehozott worktree nem ilyen (`docs/t3-code.md`, „Codex: `AGENTS.md` mérete”). És ez a korlát sem elég: a Core lánca (78 812 bájt) és az Invoicing lánca (65 422 bájt) a 64 KiB-ot is meghaladta vagy súrolta volna. Az emelés ezért legfeljebb kiegészítő opció (lent), az elsődleges megoldás a dokumentumok áthelyezése.

## A mérés (git `HEAD` a módosítás előtt, és az új állapot)

A korlát 32 768 bájt. „Beolvasott”: a modulfájlból az a rész, amely a gyökér után még belefér. „Szabad”: a korlátból a lánc után megmaradó bájtok (a Codex a fájlok közé elválasztót tehet, ezért ennek néhány tíz bájtnál nagyobbnak kell lennie).

| Modul | Régi modulfájl | Régi lánc | Beolvasott (régi) | Új modulfájl | Új lánc | Szabad |
|---|---|---|---|---|---|---|
| Cash | 7651 | 38625 | 1794 (23%) | 1494 | 31546 | 1222 |
| Catalog | 13304 | 44278 | 1794 (13%) | 1675 | 31727 | 1041 |
| Core | 47838 | 78812 | 1794 (3%) | 1782 | 31834 | 934 |
| Customers | 12877 | 43851 | 1794 (13%) | 2006 | 32058 | 710 |
| Inventory | 22106 | 53080 | 1794 (8%) | 1972 | 32024 | 744 |
| Invoicing | 34448 | 65422 | 1794 (5%) | 1550 | 31602 | 1166 |
| InvoicingBillingo | 18637 | 49611 | 1794 (9%) | 853 | 30905 | 1863 |
| InvoicingNavIncoming | 2824 | 33798 | 1794 (63%) | 1180 | 31232 | 1536 |
| InvoicingSzamlazz | 13256 | 44230 | 1794 (13%) | 970 | 31022 | 1746 |
| Pos | 15180 | 46154 | 1794 (11%) | 1772 | 31824 | 944 |
| Purchasing | 7260 | 38234 | 1794 (24%) | 1550 | 31602 | 1166 |
| ReceiptData | 10299 | 41273 | 1794 (17%) | 887 | 30939 | 1829 |
| Reports | 5580 | 36554 | 1794 (32%) | 1751 | 31803 | 965 |

A gyökér `AGENTS.md`: 30 974 → 30 052 bájt (a `module.json`-tábla a `docs/module-system.md`-be került). A Core fájlja BOM-mal kezdődött; a BOM az új fájlban nincs. A mérés a `scripts/check-agents-size.sh` kimenete és a `git show HEAD:<fájl>` méretei.

## Az új szerkezet

- **`modules/<Modul>/AGENTS.md`**: csak a tömör, kötelező rész, azaz a cím és a bevezető, a „Felelős”, a „Cél” (illetve „Cél és állapot”), a „Szabályok” (ahol van), a „Szerződés-igények”, és a „Részletek és napló” hivatkozás. Cél: egy modulfájl kb. 2–3 KiB, mert a lánc a gyökérrel együtt 32 KiB alatt marad.
- **`docs/modules/<Modul>/details.md`**: a modul többi szakasza, **változatlan tartalommal és sorrendben**: „Jelenlegi állapot”, „Elfogadási feltételek”, „Nyilvános szerződések”, „Kiadott események”, „Figyelt események”, „Beállításkulcsok”, „Feature flagek”, „Táblák”, „Jogosultságok”, „Döntések” és „Architekt-döntések”, „Nyitott feladatok”, valamint a modulonként még meglévő egyéb szakaszok.
- **`docs/modules/<Modul>/handoff-log.md`**: a modul átadási naplójának változatlan archívuma (minden `### <dátum>, …` bejegyzés, az eredeti sorrendben). **Új bejegyzés ide nem kerül:** külön fájlba megy, `docs/modules/<Modul>/handoff/<ÉÉÉÉ-HH-NN>-<téma>.md` (szabály: [`docs/handoff/README.md`](handoff/README.md)).
- A gyökér `AGENTS.md`-ből a `module.json` mezőinek táblázata és az új modul felvételének lépése a [`module-system.md`](module-system.md)-be került; a modulrendszer szabályai a gyökérben maradtak.

## Mi hol van (a régi hivatkozások fordítása)

A szabályok, a DoD és a skillek több helyen hivatkoznak „a modul `AGENTS.md`-jére” vagy annak szakaszára. Ezek mostantól így értendők:

| Régi hivatkozás („a modul `AGENTS.md`-je …”) | Új hely |
|---|---|
| felelős ügynök, cél, szabályok | változatlanul a modul `AGENTS.md`-jében |
| „Szerződés-igények” (modulok közti kérés, `ft-module-boundaries`) | változatlanul a modul `AGENTS.md`-jében |
| állapot, nyilvános szerződések, kiadott és figyelt események, beállításkulcsok, táblák, jogosultsági mátrix, feature flag sor, döntések, elfogadási feltételek (DoD F1, F3, F4, F5) | `docs/modules/<Modul>/details.md` |
| „Nyitott feladatok” (pl. a flag törlésének tervezett kiadása, `ft-feature-flags`) | `docs/modules/<Modul>/details.md` |
| „Átadási napló” (a modul naplója, DoD P13) | `docs/modules/<Modul>/handoff-log.md` |

A DoD szövege (`definition-of-done.md`) és a terv nem módosult: tartós változtatásuk Zsolt jóváhagyását kéri (DoD 5. pont); a fenti fordítás ezeket nem váltja ki, csak megmondja, hol van a hivatkozott tartalom.

## Szabályok az újonnan írt tartalomra

- Munka előtt: a gyökér `AGENTS.md`, a modul `AGENTS.md`-je, a `details.md`, és a `handoff/` utolsó bejegyzései (utána az archív `handoff-log.md` teteje).
- Új szerződés, esemény, tábla, beállításkulcs, nyitott feladat: a `details.md`-be. Új napló: külön fájl a `docs/modules/<Modul>/handoff/` alá (és a `docs/handoff/entries/` alá, ha a teljes rendszert érinti; `ft-handoff`).
- A modul `AGENTS.md`-je nem nő: ide csak olyan kötelező szabály kerülhet, amelyet a Codex-nek minden munkánál tudnia kell, és a fájl 3 KiB alatt marad. A hosszú leírás a `docs/modules/`-ba megy.
- A gyökér `AGENTS.md`-be napló és modulrészlet nem kerül (lásd a gyökér „Átadási napló” szakaszát).

## Az ellenőrzés

`sh scripts/check-agents-size.sh [--root <könyvtár>] [--limit <bájt>] [--strict]` (alapból 32 768 bájt):

- **hiba (kilépési kód 1):** a gyökér `AGENTS.md` nagyobb a korlátnál;
- **figyelmeztetés (kilépési kód 0):** egy `AGENTS.md` lánca (gyökér + a közbülső könyvtárak + a fájl) meghaladja a korlátot; `--strict`-tel hibává válik;
- kiír egy táblázatot (fájl, lánc, útvonal).

A CI `lint` lépése futtatja (`docker/ci/run.sh`, így a GitHub `lint` job és a `docker compose run --rm ci lint` is), a tesztjei a `scripts/tests/check-agents-size.bats` alatt vannak (a `deploy` lépés bats-futásában). A figyelmeztetés a CI-naplóban jelenik meg, a lint-et nem buktatja; a gyökér túllépése igen. A Boost-blokk frissítése (`docker compose run --rm boost`) után futtasd újra.

## Opció: a korlát emelése a Codex-konfigurációban

A `.codex/config.toml` már tartalmazza a `project_doc_max_bytes = 65536` sort (commit `86d7d91`). Ez csak megbízható projektben érvényes; a T3-worktree-ben nem (a felhasználói `~/.codex/config.toml`-ba írva igen, ez azonban gépenként külön beállítás). Az emelés **nem váltja ki** az áthelyezést: nagyobb korlát mellett is túl hosszú lett volna a Core és az Invoicing lánca, és a hosszú `AGENTS.md` a modell kontextusát is terheli. A megoldás ezért a dokumentumok áthelyezése; a konfiguráció változatlan maradt.

## Hogyan készült az áthelyezés, és mi nincs kipróbálva

- Egyszeri, eldobható szkript (nem része a tárnak) szakaszonként vágta szét a modulfájlokat: a `###` szintű, dátummal kezdődő bejegyzések a naplóba, a megtartott szakaszok (`Felelős`, `Cél`, `Cél és állapot`, `Szabályok`, `Szerződés-igények`) a modulfájlba, a többi a `details.md`-be. A tartalom kézzel nem lett átírva.
- Ellenőrzés: a régi modulfájlok és az új három fájl (modulfájl, `details.md`, `handoff-log.md`) nem üres sorainak halmaza megegyezik, a következő kivétellel: a „Átadási napló” / „Napló” szakaszfejléc helyére a „Részletek és napló” szakasz és a két új fájl bevezetője került; a Core `details.md` négy sorában a relatív hivatkozás (`../../docs/…` → `../../…`) igazodott az új helyhez. Minden relatív hivatkozás feloldható (ellenőrizve).
- **Nincs kipróbálva:** hogy a Codex valóban a teljes láncot olvassa-e be (`codex debug prompt-input` ebben a munkamenetben nem futott); a méretek a bájtszámolásból és a korlátból következnek. Futó Codex-szel a `codex debug prompt-input "x"` kimenetében a modulfájl utolsó sorát (a „Részletek és napló” hivatkozást) kell megkeresni.
