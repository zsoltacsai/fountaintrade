### 2026-12-16, fejlesztő szál, ReceiptData: az `--open-day` nem érvényes élesben (K5)
- Készült: a `BuildReceiptDataReport::forDate` az `allowOpenDay` engedélyt csak sandbox környezetben veszi figyelembe; teszt: `ReceiptSubmissionTest::test_the_open_day_permission_never_applies_to_the_production_environment` (szolgáltatás, beküldés, parancs, kérés nem megy).
- Szerződésváltozás: nincs.
- Nincs kipróbálva helyben (a GitHub CI a döntő); `php -l` lefutott.
