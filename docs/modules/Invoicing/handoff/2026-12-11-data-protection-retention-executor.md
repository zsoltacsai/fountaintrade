### 2026-12-11, Claude, Invoicing: lejárt számviteli rekordok anonimizálása (`feat/data-protection-retention-executor`)
- Készült: `Privacy\ExpiredInvoiceAnonymizer` (`ExpiredRecordAnonymizer`): a számviteli idő lejárta után a invoicing.invoices (a vevő pillanatképe a számlán) ürül; az összegek, dátumok és sorok maradnak; 1000-es darabokban, ismételhető. A szolgáltató a Core `ExpiredRecordAnonymizer::TAG` címkével regisztrálja; az `ft:retention:anonymize-expired` hívja.
- Szerződésváltozás: csak a saját `Privacy` névtér és a szolgáltató regisztrációja.
- Kipróbálva: `tests/Feature/Privacy/RetentionExecutorTest.php`. Nincs kipróbálva: nagy táblán a futásidő.
- Következő: S10.
