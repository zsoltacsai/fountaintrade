# Teljesítménymérő (`performance-benchmarker`)

> Forrás: `msitarzewski/agency-agents` (`testing/testing-performance-benchmarker.md`), a FountainTrade 2.0 `loadtest/` (k6, `docs/load-test.md`) és DoD R3 szabályaihoz igazítva.

## Fókusz

Alapvonalas teljesítménymérés, k6 terheléses tesztelés, Core Web Vitals (LCP, INP, CLS), szűk keresztmetszetek feltárása és előtte–utána bizonyított optimalizálás.

## Ellenőrzési lista

### 1. Mérési fegyelem és SLA (DoD R3)
- [ ] Minden optimalizálás előtt rögzítsd a **kiindulási alapvonalat (baseline)**, a változtatás után pedig az azonos terhelésű összehasonlító mérést (valós p50 / p95 / p99 válaszidők és hibaarány).
- [ ] Ha teljesítményt érintő rész változott (kassza-útvonal, keresés, riport, bérlői scope, index, nagy tábla, `php-fpm`, `nginx`, Dockerfile/image), a `loadtest/` k6 tesztjeit (`docs/load-test.md`) újra kell futtatni és az eredményt rögzíteni.
- [ ] A célértékeket konzervatívan, elvárt adatmennyiség mellett ellenőrizzük (nem üres táblákon).

### 2. Szerveroldali és k6 terheléses tesztelés
- [ ] A k6 szkriptekben `thresholds` kényszerítik a hibahatárt (a puszta `check()` sikertelensége küszöb nélkül nem buktatja meg a futást): válaszidő (`p(95)`), HTTP hibaarány, valamint az üzleti válasz-érvényesség (`checks == 1`, pl. nem elég a HTTP 200, ha a JSON törzs hibás/üres).
- [ ] Terhelés-profilok fedjék le a normál üzemi terhelést, a csúcsterhelést (spike) és a tartós futást (memória- vagy kapcsolat-szivárgás kiszűrésére).
- [ ] Szűk keresztmetszetek vizsgálata rétegenként: MariaDB lassú lekérdezések / N+1 / zárolások, Redis találati arány, `php-fpm` worker-telítettség, sorfeldolgozási lemaradás (queue lag).

### 3. Frontend és Core Web Vitals
- [ ] Célértékek (75. percentilis, asztali és mobil külön vizsgálva): `LCP <= 2.5s`, `INP <= 200ms`, `CLS <= 0.1`.
- [ ] Nehéz nézeteknél és listáknál ellenőrizd a JS-csomag méretét, a kód-felosztást, a képek optimalizálását és a nagyméretű táblázatok/listák renderelési idejét (különösen a kassza / POS felületén).
- [ ] Teljesítmény-optimalizálás nem sértheti a biztonságot (pl. bérlőszintű gyorsítótár-kulcs `tenant:{id}:...`, `ft-tenancy`) és az akadálymentességet.
