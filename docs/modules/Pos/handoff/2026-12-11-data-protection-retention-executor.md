### 2026-12-11, Claude, Pos: lejárt számviteli rekordok anonimizálása (`feat/data-protection-retention-executor`)
- Készült: `Privacy\ExpiredSaleAnonymizer` (`ExpiredRecordAnonymizer`): a számviteli idő lejárta után a pos.sales (vevő-hivatkozás, megjegyzés, pénztáros) ürül; az összegek, dátumok és sorok maradnak; 1000-es darabokban, ismételhető. A szolgáltató a Core `ExpiredRecordAnonymizer::TAG` címkével regisztrálja; az `ft:retention:anonymize-expired` hívja.
- Szerződésváltozás: csak a saját `Privacy` névtér és a szolgáltató regisztrációja.
- Kipróbálva: `tests/Feature/Privacy/RetentionExecutorTest.php`. Nincs kipróbálva: nagy táblán a futásidő.
- Következő: S10.
