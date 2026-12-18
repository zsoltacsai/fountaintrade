# InvoicingOwn modul – ügynöki leírás

## Felelős

- Ügynök: **Invoicing** (a saját számlázó). A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

A saját számlázó (`own` provider) bérlői bekapcsolása és az `OwnInvoiceProvider` váza. Az OI2 óta a normál számla kiállítása (hézagmentes sorszám, változtathatatlan bizonylat), az OI4 óta a PDF (dompdf a `PdfRenderer` mögött, egyszer renderelve és tárolva), az előnézet és az arculat működik; az OI5 óta a módosító és a sztornó bizonylat is (lánc az eredeti számlához, a sztornó az eredeti pontos negatívja, saját sorszám ugyanabból a sorozatból; az eredeti profilját és pénznemét örökli). A kiállítás a `invoicing-own.provider` flag és az `INVOICING_OWN_ISSUANCE_ENABLED` kapcsoló mögött van, alapból KI.

## Szabályok

- Aktiválni és kikapcsolni csak az `invoicing.own.manage` jogosultsággal (csak a Tulajdonos), megerősített jelszóval lehet; az aktiválás nyilatkozatai és verziójuk auditnaplóba kerülnek.
- A havi kvótaellenőrzés és az írás ugyanazon a bérlői zár alatt fut (`OwnInvoiceQuota::admit`).
- A számozási minta (TD9) a sorozat adata, nem kód; a bizonylat nem módosítható és nem törölhető (adatbázis-trigger, `RESTRICT` idegen kulcsok); élesben a sorozat-nyitás és a kiállítás a TD9 könyvelői megerősítésig (`INVOICING_OWN_NUMBERING_CONFIRMED`) tiltott.
- A bérlőtörlés a saját bizonylat export- és megőrzési döntéséig nem engedélyezhető (a bizonylat idegen kulcsai `RESTRICT`-ek, a `down()` migráció sem töröl bizonylatot).
- A PDF egyszer készül a lezárt `payload`-ból; meglévő fájlsorhoz semmilyen kódút nem renderel újra, a megszakadt első renderelést a `reconcile` és az `ft:invoicing-own:complete-pdf` folytatja (rögzített renderelő-verzió, eltérésnél megáll). A sablonba kerülő szöveg mindig kimenet-kódolt; a motor nem tölt be külső erőforrást.
- Az OI9 óta a `TaxAuthorityReporting` profilú bizonylathoz jelentési sor tartozik (`invoicing_own_tax_reports`), amelyet a kiállítás ugyanabban a tranzakcióban nyit; a sor átmenetei zárolt tranzakcióban futnak, a beküldés a tranzakción kívül, és a `submit()` minden kivétele `unknown` (nincs újraküldés a `recover()` előtt). A flaget, a csomagot és a jogosultságot a sorba állítás ellenőrzi (`ReportingGate`); a feldolgozás, az állapotlekérdezés és az export flag- és csomagvesztés után is megy (terv 9.2), csak az új kiállítás áll le; a kapuk a saját modulkulcsukon (`invoicing-own` és a profilmodul) döntenek; minden ID alapú betöltés kifejezett bérlő-feltételt kap; a kísérletek plafonosak. Az adóhatóságtól jövő kódot a feldolgozó szűri.
- Új bérlői adat purgert, exportot és megőrzési szabályt kap; titkot ez a modul nem tárol.

## Szerződés-igények

- Nyitott (OI18): a Core `TenantOwners` csak a Tulajdonosokat adja; a TD13 szerinti „Tulajdonos és Vezető” címzettekhez egy szerepkör szerinti címzett-lista kell (Architekt). Addig az értesítés a Tulajdonosoknak megy.
- Teljesítve (OI18): `Invoicing\Contracts\Country\ReportsAuthorityOutages` és `AuthorityOutage` (a kimaradás-napló szerződése), `InvalidInvoice::issuanceBlocked()`; `InvoicingOwn\Contracts\IssuanceDeadlineHealth` az `ft:preflight`-hoz.
- Teljesítve (OI9): `TaxReportingStatusDirectory::forInvoices` (kompatibilis bővítés, a listához egy lekérdezéssel).
- Javaslat az OI10-hez (nem sürgős): a `TaxAuthorityReporter::submit()` megkülönböztethesse a biztosan el nem küldött kérést (pl. `NotSent` kivétel), hogy ne kelljen `unknown` és `recover()`.

## Részletek és napló

A hosszú részek a `docs/modules/InvoicingOwn/` alatt vannak (leírás: [`docs/module-docs.md`](../../docs/module-docs.md)). **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/InvoicingOwn/details.md): Jelenlegi állapot, Nyitott feladatok.
- A terv: [`docs/modules/Invoicing/own-invoicer/`](../../docs/modules/Invoicing/own-invoicer/design.md) és a `docs/modules/InvoicingOwn/handoff/` bejegyzései.
