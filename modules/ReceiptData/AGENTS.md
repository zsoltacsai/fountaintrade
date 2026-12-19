# ReceiptData modul – ügynöki leírás

## Szabályok

- Minden új PHP-fájl `declare(strict_types=1)`-et használ; minimum PHP 8.5.
- Új kódba ne kerüljön magyarázó megjegyzés.
- Tenant-adat csak tenant-szűrt szerződésből érhető el.
- NAV-kategóriát nem szabad pusztán ÁFA-százalékból kitalálni.
- Ne engedélyezd éles vagy teszt adatszolgáltatás küldését hiányos azonosítókkal vagy nem egyeztetett retry-val.
- Az ÁFA-összeget nem számoljuk újra a kategória-nettóból (részletek: `details.md`, „Döntések”). A NAV kategóriánként a ténylegesen fizetett bruttót kapja: a POS által rögzített kerekítéssel (`roundingTotal`; készpénznél 5 Ft); a kerekítési különbözet a bizonylat legnagyobb kategóriájába kerül, `details.md` „Készpénz-kerekítés”).
- Kimenő NAV-hívás csak a `NavReceiptEndpoint` őrön át; alapból sandbox. Az éles host csak a `RECEIPT_DATA_PRODUCTION_ENABLED` (alapból ki) **és** a `receipt-data.enyugta-production` flag együtt nyitja, külön hitelesítővel; az élesítés tulajdonosi döntés, a lépések: `production-checklist.md`. Beküldés csak a `receipt-data.enyugta-submission` flag mögött, csak lezárt napra, egy nap egy idempotens sor; ismeretlen kimenetel után előbb `/receipt/list` egyeztetés. `total` tűrése 0. Az éles host a kapcsolón és a flagen túl a bérlő Tulajdonosának kifejezett jóváhagyását is kéri (`receipt_data_production_approvals`); a hitelesítők a felületen csak jóváhagyás után, NAV-ellenőrzéssel mentődnek, a flag és a jóváhagyás nem kapcsolható ki éles nyitott beküldés mellett (`details.md`, „Éles hitelesítők felülete”). Éles beküldés fail-closed, amíg a POS-kerekítés nincs megerősítve (`RECEIPT_DATA_POS_CASH_ROUNDING_READY`). A 3 naptári napos határidőt az `ft:receipt-data:check-deadlines` figyeli.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/ReceiptData/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/ReceiptData/details.md): a nettó / ÁFA / bruttó bontás, a kerekítési döntések, a beküldés és az éles előkészítés; [`production-checklist.md`](../../docs/modules/ReceiptData/production-checklist.md): az éles bekapcsolás ellenőrzőlistája és a nyitott könyvelői kérdések.
- [`handoff-log.md`](../../docs/modules/ReceiptData/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
