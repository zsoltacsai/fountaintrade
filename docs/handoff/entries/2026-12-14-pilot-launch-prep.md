### 2026-12-14, Fejlesztés, pilot VPS-indulás előkészítése az M12 után
- Készült: a `docs/operations/pilot-vps-launch-plan.md` állapota 2026-12-14-re igazítva (a Gyártás M0–M12 a `main`-en; a pilot bérlő megnyitása előtt a Gyártás-átvizsgálás javításai is beolvadnak; éles flag addig nem kapcsolható be); a 4. pont (Gyártás bekapcsolása) az M12 kiadási jegyzetéhez igazítva: sorrend `boms` → `orders` → `costing` / `purchase-suggestions`; a `sale-consumption` az A6 POS-bekötésig hatástalan; a `routing` csak API, a pilotra nem javasolt; az `import.boms` külön, nem Gyártás-flag.
- Döntés: nincs új döntés; az indulás sorrendje és a flag-kapcsolás a Tulajdonos jelzésére marad.
- Kipróbálva: `docker compose run --rm --no-deps ci deploy` (shellcheck és bats: a telepítő, mentő, figyelő, bootstrap és TLS eszközök tesztjei), `ci lint`.
- Nincs kipróbálva: valódi VPS-en a P1–P14 sorrend; a Tulajdonosi előfeltételek (2. pont) hiányoznak; a teljes `ci` (a CI futtatja).
