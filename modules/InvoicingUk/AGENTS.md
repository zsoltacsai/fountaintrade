# InvoicingUk modul – ügynöki leírás

## Felelős

- Ügynök: **Invoicing** (a saját számlázó). A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

A brit országprofil (`invoice-country-profile`) a saját számlázóhoz: „csak bizonylat” profil (`CountryAssurance::DocumentOnly`), adóhatósági bejelentés nélkül (OI17b). A tétel áfa-megnevezését és mértékét a bérlő adja meg, a rendszer nem állapítja meg, hogy terheli-e áfa az ügyletet. A mezőlista (TD46) üzleti konvenció, éles előtt brit adótanácsadó vagy jogász megerősítését kéri.

## Szabályok

- A profil csak akkor kerül az országprofil-nyilvántartásba (`InvoiceCountryProfile::TAG`), ha az `INVOICING_UK_PROFILE_ENABLED` platformkapcsoló BE van (alapból KI); az `invoicing-uk.profile` bérlői flag nélkül a `readiness()` `profile_flag_disabled` hibát ad, és a saját számlázó nem aktiválható (`profile_not_enabled`).
- A `validate()` tiszta (nincs hálózat, adatbázis), mezőszintű hibakódot ad. Pénznem csak `GBP`, nyelv csak `en`, árfolyam és pénzforgalmi elszámolás nincs, az eladó EU-adószáma nem nyomtatható; az eladó áfa-azonosítója (a munkaterület `taxNumber` mezője) nem kötelező, de ha meg van adva, formája ellenőrzött (`vat_number_invalid`), és áfa felszámításához (0%-nál nagyobb mérték) kötelező (`required_when_vat_charged`).
- A profil a `TenantSuppliedTaxRates` jelölő-interfészt valósítja meg: a mag a kiállításkor nem a Core ÁFA-törzséhez méri a sort, a sor adónevét (`vat_rate_code`, kisbetűs azonosító) és mértékét (0–10 000 bázispont) a profil ellenőrzi; a Core GB-törzsének kulcsait a rendszer nem tölti ki.
- A PDF sablonja (`uk.invoice`) „VAT”-szóhasználatú, magyar adóhatósági kifejezést (NAV, online számla, ÁFA) nem tartalmaz; a cím „Invoice”, a sztornó „Credit note”.
- Ez a modul nem hivatkozhat más országmodul és az `invoicing-own` névterére (phpat); táblája, titka és hálózati hívása nincs.

## Szerződés-igény

- Nincs. (A modul csomagba sorolása, a Core `PlanSeeder` és adatmigrációja az Architekt feladata: lásd `docs/modules/InvoicingUk/details.md`.)

## Részletek és napló

A hosszú részek a `docs/modules/InvoicingUk/` alatt vannak. **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/InvoicingUk/details.md).
- A terv: [`docs/modules/Invoicing/own-invoicer/`](../../docs/modules/Invoicing/own-invoicer/design.md) (8.2 pont, OI17b a `slices.md`-ben).
