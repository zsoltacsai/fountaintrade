# PHPUnit

- A projekt PHPUnit 12-t használ, nem Pestet. Új alkalmazás-teszt: `docker compose exec -T app php artisan make:test --phpunit {name}` (a `{name}` ne tartalmazza a tesztkészlet mappáját: `SomeFeatureTest`, nem `Feature/SomeFeatureTest`). Modulteszt a `modules/<Modul>/tests` alá kerül, a `FountainTrade\<Modul>\Tests` névtérbe (lásd az `ft-testing` skillt).
- Tesztíráshoz olvasd el a `testing-best-practices` és az `ft-testing` skillt.

## Tesztek futtatása

- A változást lefedő legszűkebb tesztkör: `docker compose run --rm test php artisan test --compact --filter=testName` (vagy fájlúttal). Ez a `mariadb-test` és a `rustfs-test` szolgáltatáson fut.
- Változtatás után futtasd újra az érintett tesztet; commit előtt a teljes helyi CI: `docker compose run --rm ci`.
