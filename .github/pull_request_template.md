## Mi készült

## Kipróbálva

<!-- parancs és valós eredmény, pl. `docker compose run --rm ci`: minden lépés zöld, N teszt -->

## Nincs kipróbálva

## Elfogadási feltételek

<!-- a terv „Kész, ha” oszlopa feltételekre bontva, mindegyiknél a bizonyíték (docs/definition-of-done.md, 4. pont) -->

## Szerződésváltozás

<!-- csak ha a PR `Contracts`-ot, közös eseményt vagy közös `App` réteget változtat: mi változott, miért itt, bővítő-e; a modulhatár-szabályok nem változhatnak (docs/definition-of-done.md, P15) -->

## Eltérés a DoD-tól

<!-- pont, ok, kockázat, pótlás; csak Zsolt hagyhatja jóvá (docs/definition-of-done.md, 5. pont) -->

## Ellenőrzőlista ([definition of done](../blob/main/docs/definition-of-done.md), 1. pont)

- [ ] P1 `docker compose run --rm ci` helyben zöld; a `CI Gate` zöld
- [ ] P2 teszt az új viselkedésre (üzleti folyamatnál HTTP-szintű is)
- [ ] P3 bérlő-elkülönítési teszt, ha bérlői adat érintett
- [ ] P4–P6 phpat, Larastan 7, Pint hibátlan, új kivétel vagy baseline nélkül
- [ ] P7 `declare(strict_types=1)`, nincs magyarázó megjegyzés
- [ ] P8 új szöveg kulccsal, `en` és `hu`, hiányzó kulcs nélkül
- [ ] P9 migráció visszafordítható, vagy indokolva, miért nem
- [ ] P10 `ft-security`: hibaválasz, napló, CSRF, rate limit, titok, jogosultság, kimenő kérés (SSRF), versenyhelyzet (zár), felső korlátok, adat életciklusa (P10g–P10j)
- [ ] P11 nincs AI-hivatkozás a commitokban és a PR-ben
- [ ] P12 a „Nincs kipróbálva” szakasz kitöltve
- [ ] P13 új átadási napló bejegyzés-fájl (`docs/handoff/entries/`; modulmunkánál `handoff/` és `changelog.d/`), a közös naplófájlok érintetlenek
- [ ] P14 modul-`AGENTS.md` vagy skill frissítve, ha a minta változott
- [ ] P15 egy modul vagy téma; szerződés-változás az Architekt ágán, vagy a „Szerződésváltozás” szakaszban felsorolva és a QA által átnézve
