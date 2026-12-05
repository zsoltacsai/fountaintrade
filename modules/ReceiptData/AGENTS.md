# ReceiptData modul – ügynöki leírás

## Szabályok

- Minden új PHP-fájl `declare(strict_types=1)`-et használ; minimum PHP 8.5.
- Új kódba ne kerüljön magyarázó megjegyzés.
- Tenant-adat csak tenant-szűrt szerződésből érhető el.
- NAV-kategóriát nem szabad pusztán ÁFA-százalékból kitalálni.
- Ne engedélyezd éles vagy teszt adatszolgáltatás küldését hiányos azonosítókkal vagy nem egyeztetett retry-val.

## Részletek és napló

A Codex az `AGENTS.md`-láncot csak 32 KiB-ig olvassa, ezért a modul hosszú részei a `docs/modules/ReceiptData/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`handoff-log.md`](../../docs/modules/ReceiptData/handoff-log.md): az átadási napló (újabb bejegyzés felülre); az utolsó bejegyzéseket olvasd el, és a munka végén ide írj újat.
