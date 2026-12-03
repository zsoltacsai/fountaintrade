# ReceiptData modul – ügynöki leírás

### 2026-12-03, Codex, külön eNyugta mérföldkő
- Cél: NAV eNyugta nyugtaadat-szolgáltatás külön modulként, magyar (`countryCode=HU`) bérlőknek.
- Határ: csak `Contracts`/`Events` interfészen át függhet más moduloktól. NAV technikai hitelesítőadatot az Invoicing modul tenant-scoped titkos szerződése ad; a NAV Online Számla és az eNyugta külön protokoll.
- Biztonság: a HU-korlát a navigációban és minden HTTP végponton is kötelező. Titok, JWT és nyers NAV-válasz nem kerül naplóba vagy kliensoldalra.
- Kész: eNyugta sandbox auth ellenőrzés és dátumra szűrhető HUF napi POS összesítő előnézet. Az előnézet nem NAV-payload, és nem küld adatot. A POS belső ID nem tekinthető NAV bizonylatsorszámnak.
- Blokkolók beküldés előtt: NAV VAT-kategória mapping, kiállítói szoftver regisztráció, eladási nyugtasorszám-leképezés, visszáru/módosító bizonylat azonosító lánc, valamint idempotens beküldés és visszaegyeztetés.
- Kipróbálva: eNyugta auth tesztek 2/2 (13 assertion), SourceHygiene 12/12; a MariaDB migrációt igénylő teljes feature teszt helyben SQLite-on nem futott végig. NAV sandbox hívás nem történt.
- Következő: a hivatalos specifikáció alapján katalógus- és szoftverregisztrációs műveletek, majd POS-azonosítók, sandbox payloadvalidálás és eredmény-egyeztetés.

## Szabályok

- Minden új PHP-fájl `declare(strict_types=1)`-et használ; minimum PHP 8.5.
- Új kódba ne kerüljön magyarázó megjegyzés.
- Tenant-adat csak tenant-szűrt szerződésből érhető el.
- NAV-kategóriát nem szabad pusztán ÁFA-százalékból kitalálni.
- Ne engedélyezd éles vagy teszt adatszolgáltatás küldését hiányos azonosítókkal vagy nem egyeztetett retry-val.
