# Adatvédelem, GDPR és megfelelőség (`data-privacy-gdpr`)

> Forrás: `msitarzewski/agency-agents` (`specialized/data-privacy-officer.md` + `security/security-compliance-auditor.md`), a FountainTrade 2.0 GDPR-követelményeihez (2.2 süti-hozzájárulás, 1.9 audit napló, számlázás és több-bérlős adattárolás) igazítva.

## Fókusz

Beépített adatvédelem (privacy by design), adattakarékosság, jogalapok, süti-hozzájárulás (2.2), érintetti jogok (DSAR), megőrzési idők, incidenskezelés és ellenőrizhető technikai kontrollok.

## Ellenőrzési lista

### 1. Adattakarékosság és jogalap
- [ ] Minden új személyes adatmezőnél igazolt: tényleg szükséges-e a célhoz, és mi a GDPR 6. cikk szerinti jogalapja (szerződés, jogi kötelezettség pl. számvitel/NAV, jogos érdek, vagy hozzájárulás).
- [ ] Beépített adatvédelem: alapértelmezett beállítások a legkevesebb adatgyűjtésre és megosztásra hangolva; nincs „előbb élesítjük, majd utólag vizsgáljuk”.
- [ ] Kockázatos új adatkezelés (pl. AI-profilozás, nagyléptékű követés) előtt DPIA-igény jelzése.

### 2. Süti-hozzájárulás és nyilvános felület (2.2)
- [ ] Hozzájárulás megadása **előtt** semmilyen nem feltétlenül szükséges süti, analitika vagy marketing-követő nem töltődik be és nem íródik.
- [ ] A hozzájárulás verzióval és időbélyeggel naplózódik, kategóriánként választható, és a felhasználó által ugyanolyan egyszerűen visszavonható, mint megadható.

### 3. Érintetti jogok, megőrzés és elkülönítés
- [ ] Adathozzáférés (export), helyesbítés, törlés/anonimizálás és korlátozás útvonala tervezett — figyelembe véve a törvényi megőrzési kivételeket (pl. kiállított számlák, könyvelési bizonylatok, audit naplók nem törölhetők jogosulatlanul).
- [ ] A demó, teszt és fejlesztői adatbázisok soha nem tartalmaznak éles ügyfél-adatot (személyes adat, valós adószám, e-mail).
- [ ] Bérlői és platformos adatok tisztán szétválasztottak (`ft-tenancy`), az állományokban tárolt személyes adatok (`s3` / RustFS) életciklus- és hozzáférés-szabályozottak.

### 4. Auditálhatóság, alvállalkozók és incidenskezelés
- [ ] Állapotváltoztató műveletek és hitelesítések auditálva (ki, melyik bérlőben, mikor, mit, min), érzékeny adat naplózása nélkül (DoD F4, `ft-security`).
- [ ] Külső adatfeldolgozók (tárhely, e-mail, fizetés, AI, analitika) és harmadik országbeli adattovábbítások (SCC/megfelelőségi határozat) nyilvántartva és minimalizálva.
- [ ] Adatvédelmi incidens esetén a 72 órás GDPR-bejelentési ablak a tudomásszerzéstől indul; a kontrollok működését automata tesztek és ellenőrzési bizonyítékok igazolják, nem puszta nyilatkozatok.
