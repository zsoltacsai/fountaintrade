# Modul-összesítő

| Modul | Csomag | Verzió | Állapot | Felelős |
|---|---|---|---|---|
| Core | `fountaintrade/module-core` | 2.0.0 | váz; feature flagek (0.14); bérlőkezelés alap (1.1); felhasználók, Fortify, meghívás (1.2); többnyelvűség és `Intl` (1.6); Money/ÁFA/országok (1.7); szerepkörök (1.3); bérlőválasztás (1.4); regisztráció (1.5); Entitlements (1.8); audit napló és értesítési alap (1.9); tag-, szerepkör- és bérlőprofil-felület (2.5) | Core ügynök (Contracts: Architekt) |
| Catalog | `fountaintrade/module-catalog` | 2.0.0 | váz; termékváz (3.1): bérlői terméklista, terméktípus (alapanyag, félkész, késztermék), termékkezelés, szerződés és események, audit; kategóriák (3.2); termékváltozatok (3.3); termék-CSV import célpont (`ProductWriter`, `ProductImportTarget`); kereskedelmi mezők: vonalkódok, mértékegység, nettó/bruttó eladási és beszerzési ár, ÁFA-kulcs (`findByBarcode`) | Catalog és Import ügynök |
| Customers | `fountaintrade/module-customers` | 2.0.0 | vevőtörzs: név, típus, számlázási alapadatok, e-mail/telefon, ország/cím; lista, keresés, létrehozás, módosítás, törlés, szerződés és események, audit | Customers ügynök |
| Import | `fountaintrade/module-import` | 2.0.0 | általános import-motor és az I1 szelet: ügyfél- és beszállító-CSV import (feltöltés, hozzárendelés, előnézet, próbafuttatás, sorba állított futás, hibajelentés, audit); I2: XLSX/XLS olvasó; `Core\Contracts\Import\ImportTarget` szerződés | Import ügynök |
| Inventory | `fountaintrade/module-inventory` | 2.0.0 | váz; telephelyek, készletszintek és készletmozgások (3.4): szerződések, események, audit, saját jogosultságok; induló készlet import célpont (`stock`, I6) | Inventory és Purchasing ügynök |
| POS | `fountaintrade/module-pos` | 2.0.0 | online eladás kézi és katalógus-tételekkel, készletkiadás, készpénz/kártya fizetés, eladáslista, szerződés, események, audit | POS ügynök |
| Cash | `fountaintrade/module-cash` | 2.0.0 | pénztárak, kasszanyitás/zárás, pénzmozgások, a készpénzes POS-eladás automatikus mozgása, audit | Cash ügynök |
| Invoicing | `fountaintrade/module-invoicing` | 2.0.0 | vevő- és eladói snapshot, tenantonkénti aktív számlázó-provider beállítása titkosított kulcstárolással; piszkozat/módosítás/sztornó mag; provider nélküli kiállítás tiltva; privát S3 PDF-archiválás, audit és jogosultság | Invoicing ügynök |
| Invoicing.Billingo | `fountaintrade/module-invoicing-billingo` | 2.0.0 | API v3 kapcsolatpróba, vendor ID alapú egyeztetés és PDF/NAV-státusz lekérés; kiállítás fail-closed a hiányzó DTO-adatok miatt | Invoicing ügynök |
| Invoicing.Szamlazz | `fountaintrade/module-invoicing-szamlazz` | 2.0.0 | Agent XML/multipart adapter, műveletkulcsos egyeztetés és PDF-lekérés; issue/MODIFY/STORNO fail-closed, amíg a DTO-szerződés hiányos | Invoicing ügynök |
| Purchasing | `fountaintrade/module-purchasing` | 2.0.0 | beszállítói törzs és áruátvétel, amely a telephely készletét növeli, szerződés, események, audit, beszállító-CSV import célpont (I3); beszerzési rendelés/deviza/értékelés nélkül | Beszerzés ügynök |
| Reports | `fountaintrade/module-reports` | 2.0.0 | csak olvasható eladási, beszerzési, számlázási és készletriport időszakra, CSV-exporttal; saját tábla nélkül, a modulok szerződésein | Reports ügynök |

A modulok részletes leírása és naplója a `docs/modules/<Modul>/` alatt van (`details.md`, `handoff-log.md`); a modulok `AGENTS.md`-je tömör, mert a Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa: [`module-docs.md`](module-docs.md).
