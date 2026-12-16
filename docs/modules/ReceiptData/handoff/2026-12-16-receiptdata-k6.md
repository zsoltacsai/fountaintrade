### 2026-12-16, fejlesztő szál, ReceiptData: sorfeladat-időkorlát és kísérletkorlát (K6)
- Készült: `SubmitReceiptData::$timeout = 150`; a futtató `claim` a lejárt bérletű sort csak `attempts < MAX_ATTEMPTS` esetén veszi fel, a kimerítettet `exhaustIfStale` `failed` (`attempts_exhausted`) állapotba teszi. Tesztek: `ReceiptSubmissionTest` két új.
- A K3 ágra épül (a futtató és az auditor), a K1 -> K3 -> K6 sorrendben olvad be. A Core M1 (`retry_after`) külön javítása szükséges ahhoz, hogy a `retry_after` a job `timeout`-ja fölé kerüljön az adatbázis-sorvezérlővel (Redis: 3900 s, rendben).
- Nincs kipróbálva helyben (a GitHub CI a döntő); valódi munkás-leállítás nem volt kipróbálva.
