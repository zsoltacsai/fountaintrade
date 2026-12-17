# InvoicingUs modul – ügynöki leírás

## Felelős

- Ügynök: **Invoicing** (a saját számlázó). A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

Az amerikai országprofil (`invoice-country-profile`) a saját számlázóhoz: „csak bizonylat” profil (`CountryAssurance::DocumentOnly`), adóhatósági bejelentés nélkül (OI17). A tétel adónevét és mértékét a bérlő adja meg, a rendszer joghatóság szerinti forgalmi adót nem számol. A mezőlista (TD23) üzleti konvenció, éles előtt amerikai adótanácsadó vagy jogász megerősítését kéri.

## Szabályok

- A profil csak akkor kerül az országprofil-nyilvántartásba (`InvoiceCountryProfile::TAG`), ha az `INVOICING_US_PROFILE_ENABLED` platformkapcsoló BE van (alapból KI); az `invoicing-us.profile` bérlői flag nélkül a `readiness()` `profile_flag_disabled` hibát ad, és a saját számlázó nem aktiválható (`profile_not_enabled`).
- A `validate()` tiszta (nincs hálózat, adatbázis), mezőszintű hibakódot ad. Pénznem csak `USD`, nyelv csak `en`, árfolyam és pénzforgalmi elszámolás nincs, EU-adószám nem nyomtatható.
- A profil a `TenantSuppliedTaxRates` jelölő-interfészt valósítja meg: a mag a kiállításkor nem a Core ÁFA-törzséhez méri a sort (az amerikai törzs csak `exempt` kódot ismer), a sor adónevét (`vat_rate_code`, kisbetűs azonosító) és mértékét (0–10 000 bázispont) a profil ellenőrzi.
- A kiállításkor az `IssueInvoice` a tárolt soron újra futtatja a profil `validate()`-jét, a `readiness()`-t és a kulcsonkénti (D27) adószámítást; az állam kétbetűs kód a listából, az irányítószám ZIP vagy ZIP+4; a TD23 figyelmeztetés a beállítási oldalon és az aktiválási nyilatkozatban is látszik.
- A PDF nem tartalmaz ÁFA-, NAV- vagy adóhatósági beküldésre utaló szöveget: a sablon (`us.invoice`) minden ilyen címkét felülír, az összesítő a sor adónevét nyomtatja.
- Ez a modul nem hivatkozhat más országmodul és az `invoicing-own` névterére (phpat); táblája, titka és hálózati hívása nincs.

## Szerződés-igény

- Nincs.

## Részletek és napló

A hosszú részek a `docs/modules/InvoicingUs/` alatt vannak. **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/InvoicingUs/details.md).
- A terv: [`docs/modules/Invoicing/own-invoicer/`](../../docs/modules/Invoicing/own-invoicer/design.md) (8.2 pont, OI17 a `slices.md`-ben).
