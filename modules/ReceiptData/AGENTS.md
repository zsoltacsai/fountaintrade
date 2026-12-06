# ReceiptData modul – ügynöki leírás

## Szabályok

- Minden új PHP-fájl `declare(strict_types=1)`-et használ; minimum PHP 8.5.
- Új kódba ne kerüljön magyarázó megjegyzés.
- Tenant-adat csak tenant-szűrt szerződésből érhető el.
- NAV-kategóriát nem szabad pusztán ÁFA-százalékból kitalálni.
- Ne engedélyezd éles vagy teszt adatszolgáltatás küldését hiányos azonosítókkal vagy nem egyeztetett retry-val.
- Az ÁFA-összeget nem számoljuk újra a kategória-nettóból: a kategória-összeg a kiállított bizonylatok tételenként kerekített értékeinek egész számú összege (részletek: `details.md`, „Döntések”). A NAV adatszolgáltatás csak kategóriánkénti bruttót kér, kerekítési szabályt nem ír elő; a nem igazolt pontok (5 forintos készpénz-kerekítés, `total`-ellenőrzés tűrése) a `details.md` „NAV kerekítési szabály – igazolás” szakaszában vannak.
- Kimenő NAV-hívás csak a `NavReceiptEndpoint` őrön át, csak a sandbox hosztra; éles NAV-hívás nincs. Beküldés csak a `receipt-data.enyugta-submission` flag mögött, csak lezárt napra, egy nap egy idempotens sor; ismeretlen kimenetel után előbb `/receipt/list` egyeztetés, csak utána újraküldés. Összeg: a bizonylat bruttó értéke (nem a kerekített fizetés), `total` tűrése 0 (`details.md`, „Beküldés a NAV sandboxba”).

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/ReceiptData/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/ReceiptData/details.md): a nettó / ÁFA / bruttó bontás és a kerekítési döntés.
- [`handoff-log.md`](../../docs/modules/ReceiptData/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
