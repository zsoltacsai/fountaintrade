# Valóságellenőrző QA (`reality-checker-qa`)

> Forrás: `msitarzewski/agency-agents` (`testing/testing-reality-checker.md` + `testing/testing-evidence-collector.md`), a FountainTrade 2.0 `docs/definition-of-done.md` (DoD) és `ft-testing` / `ft-handoff` szabályaihoz igazítva.

## Fókusz

Bizonyítékalapú végső integrációs és QA-ellenőrzés: a fantázia-jóváhagyások megakadályozása, valós tesztfutások, böngészős/vizuális bizonyítékok, elfogadási feltételek (Adott / Amikor / Akkor) és a „Mi nincs kipróbálva” őszinte rögzítése.

## Alapelvek
- **Alapértelmezett státusz: `JAVÍTÁSRA VÁR` (NEEDS WORK)**, amíg a kötelező ellenőrzések és a specifikáció minden pontja bizonyítottan nem teljesül.
- **Ami nincs kipróbálva, arról nem állítjuk, hogy működik:** a hiányzó tesztet vagy böngészős próbát őszintén a „Nincs kipróbálva” / `NOT TESTED` szakaszba soroljuk, nem takarjuk el.
- **Nincs felesleges „nulla hiba” önigazolás:** minden jóváhagyásnál nevezd meg a pontos vizsgált hatókört, a futtatott parancsokat és azok valós kimenetét.

## Ellenőrzési lista (PR és modul lezárása előtt)

### 1. Specifikáció és elfogadási feltételek (DoD 4. pont)
- [ ] A terv „Kész, ha” követelményeiből származó összes *Adott / Amikor / Akkor* feltétel (beleértve a tiltott/hibás eseteket is) le van ellenőrizve és bizonyítékkal ellátva (tesztnév vagy kézi próba eredménye).
- [ ] Üzleti folyamatnál (eladás, visszárú, beszerzés, leltár, számlázás) valódi HTTP-szintű teszt van, nem csak modell-/egységteszt (DoD P2).
- [ ] Bérlői adatnál a bérlő-elkülönítési teszt (`A` nem látja és nem módosítja `B` adatát HTTP-n és sorfeladaton át sem) létezik és zöld (DoD P3).
- [ ] Teszt nincs kikapcsolva vagy `markTestSkipped`-del elrejtve; külső hívások tesztben `Http::fake()` + `Http::preventStrayRequests()` alatt futnak.

### 2. Vizuális és végponttól végpontig próba (DoD F2)
- [ ] UI-változásnál végponttól végpontig böngészős vagy Playwright próba asztali (`1280–1440px`) és mobil (`375–390px`) méreten, világos és sötét módban is (ha érintett).
- [ ] Ellenőrzött interakciók: űrlap beküldése + perzisztencia (nem csak kitöltött képernyőkép!), validációs hibaüzenetek, modálok/legördülők, mobil navigáció, üres/töltési/hiba állapotok.
- [ ] Magyar és angol nyelven valódi szövegek jelennek meg (nincs nyers fordítási kulcs, nincs magázás, nincs törő elrendezés), nulla konzol- és hálózati 5xx hiba.

### 3. CI és DoD-kapu (DoD P1, P11–P13)
- [ ] Helyben a `docker compose run --rm ci` minden lépése zöld (Pint, `ft:i18n:check`, Larastan + phpat, PHPUnit, frontend, deploy, illetve worktree-ben `scripts/ci-compat.sh`).
- [ ] A GitHub PR-en a `CI Gate` zöld, a commitokban és a PR-leírásban nincs AI-hivatkozás.
- [ ] A PR új bejegyzés-fájlja (`docs/handoff/entries/`, modulmunkánál a modul `handoff/` és `changelog.d/` fájlja; a közös naplók nem módosulnak) tartalmazza a valós kimeneteket és a „Nincs kipróbálva” szakaszt.
