# InvoicingHu modul – részletek

A rövid, kötelező rész: [`modules/InvoicingHu/AGENTS.md`](../../../modules/InvoicingHu/AGENTS.md). A terv: [`docs/modules/Invoicing/own-invoicer/`](../Invoicing/own-invoicer/design.md) (6. pont; OI6 a `slices.md`-ben).

## Jelenlegi állapot (OI6)

- **Kapcsolók:** az `INVOICING_HU_PROFILE_ENABLED` platformkapcsoló (`config('invoicing-hu.profile_enabled')`, alapból `false`) dönti el, hogy a profil bekerül-e az országprofil-nyilvántartásba; a `invoicing-hu.profile` bérlői flag (alapból KI) a bérlőre vonatkozik. Mindkettő kell az aktiváláshoz: a kapcsoló nélkül nincs magyar profil (`no_country_profile`), a flag nélkül a `HungarianInvoiceProfile::readiness()` `profile_flag_disabled` hibát ad, és a saját számlázó aktiválása `profile_not_enabled`-del elutasított (az `OwnInvoicerActivation` a kódot névre ismeri fel, nem a modult).
- **Profil (`HungarianInvoiceProfile`, verzió 1.0.0):** ország `HU`, pénznem `HUF` (adópénznem is), nyelvek `hu` és `en`, `CountryAssurance::TaxAuthorityReporting`, hézagmentes számozás közös sorozattal minden típusra (minta: betű, szám, `/`, `.`, `-`, legfeljebb 50 karakter), ÁFA-kódok: `standard` (27%), `reduced_1` (18%), `reduced_2` (5%), `aam` (alanyi adómentes, 0%). A kód–kulcs párosítás a profil verziójához kötött táblázat (nem a Core-adatbázisból olvasott, mert a nyilvántartás a profilt hívja, és körkörös lenne).
- **`validate()` (tiszta, mezőszintű `ProfileViolation`):** a hatóköron kívüli esetek (külföldi vagy közösségi vevő, `Other` vevőállapot, külföldi pénznem, pénzforgalmi elszámolás, csoportos adóalanyiság, KATA és más ÁFA-státusz, `zero`/`tam`/ismeretlen ÁFA-kód, nem támogatott nyelv) külön hibakódot kapnak; kötelező adat: eladó és vevő neve és címe, eladó adószáma, belföldi adóalany vevő adószáma (formai és ellenőrzőszámjegy-vizsgálat, `NNNNNNNN-A-BB` vagy 11 számjegy), számla kelte, teljesítés időpontja (a profil mindig feltünteti), fizetési mód, soronként a mennyiségi egység és az ÁFA-kód; az alanyi adómentes eladó csak `aam` kódot, az általános eladó `aam`-ot nem használhat, és az `aam` sor ÁFA-ja nulla; módosító és sztornó az eredeti számla azonosítóját kéri. A tervben szereplő, de a szerződésben nem létező „figyelmeztetés” csatornája miatt a `validate()` csak hibát ad.
- **Figyelmeztetések (`HungarianIssuanceAdvisor::warnings()`):** nem blokkolnak. A belföldi adóalany vevő formailag érvényes adószámát a Core `TaxpayerLookup` szerződésén át ellenőrzi (`taxpayer_not_found`, `taxpayer_lookup_unavailable`; a `not_configured` csendes), és figyelmeztet a teljesítéshez képest 8 napnál későbbi kiállításra (`issued_after_eight_days`). A szolgáltatás csak a `invoicing-hu.profile` flaggel rendelkező bérlő piszkozatára hív lekérdezést, és csak a piszkozat bérlőjének kontextusában. **Nincs bekötve:** sem a magbeli kiállítási folyamat, sem a saját számlázó nem hívja még; a megjelenítés a felületi szelet dolga.
- **Szövegek és sablon:** az alanyi adómentes eladó számláján `invoicing-hu::legal.subject_exempt` jogi szöveg `Áfa tv. 187–196. §` hivatkozással (a tartalom és a hivatkozás megerősítendő, TD21); a sablon (`hu.invoice`, 1.0.0) a közös saját számlázó-vázat használja, és nyolc címkét magyar kulcsra cserél. Külön kétnyelvű sablonblokk nem készült: a nyelvet a számla `languageCode`-ja választja, a fordítás hu és en.
- **Adatszolgáltatás:** `UnavailableTaxAuthorityReporter` (minden művelet `ReportingUnavailable`); a `readiness()` mindig tartalmazza a `reporting_not_available` hibát. A saját számlázó `issuanceReady()` kapuja üres `readiness()` listát kér, így **magyar bérlő számlát az OI11-ig nem tud kiállítani** (tesztelt).
- **Szerződéses tesztkészlet:** az `AbstractCountryProfileContract` az `Invoicing\Contracts\Testing` névtérbe költözött (a Channels C4 mintájára), mert a modulhatár-szabály (phpat) nem engedi, hogy egy modul tesztje másik modul `tests` mappájából örököljön. Az `HungarianProfileContractTest` örökli; a jelentő-próbát felülírja (a jelentő itt szándékosan nem működik).

## Nincs kipróbálva / nem része

- Nincs NAV-hívás, számla-XML és beküldés (OI7–OI11); nincs külföldi pénznem és a 6.2 elutasított ágai.
- A tesztek csak a GitHub CI-ban futnak; helyben csak `php -l`, `git diff --check` és keresés volt.
- A `HungarianIssuanceAdvisor` nincs bekötve a kiállítási folyamatba; a magbeli `IssueInvoice` útvonal a magyar profillal nincs kipróbálva.
- A csomagbeosztás (SZ7) nem készült el: a Core `PlanSeeder`-ben az `invoicing-own` és az `invoicing-hu` még nincs csomaghoz rendelve, mert a D29 a számlázó funkció csomagbesorolását és a TD24 keretszámait nyitva hagyta (Tulajdonosi döntés kell).
- A jogszabályi hivatkozás és a kötelező szövegek tartalma a könyvelő jóváhagyására vár (TD21).

## Nyitott feladatok

- OI7–OI11: NAV-kliens, XML, beküldés; a `reporter()` és a `readiness()` ekkor kap valódi tartalmat.
- SZ7 csomagbeosztás Tulajdonosi döntés után.
- Az `HungarianIssuanceAdvisor` bekötése és a figyelmeztetések megjelenítése.
