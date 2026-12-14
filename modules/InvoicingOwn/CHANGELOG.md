# InvoicingOwn – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/InvoicingOwn/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog InvoicingOwn`.

## 2.0.0

- OI2: `invoicing_own_series` és `invoicing_own_documents` tábla (adatbázis-trigger a módosítás és törlés ellen), hézagmentes sorszám sorozatonként, `IssueOwnDocument`/`OwnDocumentWriter` (idempotens `operation_key`, dátum-monotonitás, összeg-invariánsok), `OwnInvoiceProvider::issue` és `reconcile`, sorozat-kezelő végpontok és oldalrész, `ft:invoicing-own:verify`. TD9: műszaki javaslat, könyvelői megerősítésre vár; élesben a sorozat-nyitás és a kiállítás addig tiltott (`INVOICING_OWN_NUMBERING_CONFIRMED`).
- Az Invoicing `InvoiceProviderVolume` szerződése megszűnt; a kvóta a modul `IssuedDocumentCounter` szerződését használja.
- A bizonylattábla `down()` migrációja nem töröl bizonylatot; határérték-tesztek a payloadra, a tételekre és a sorozatokra; a bérlőtörlés a bizonylat export/megőrzés döntéséig nem engedélyezhető.
- Új modul (OI1): `invoicing-own` váz, `invoicing_own_settings` tábla, `OwnInvoiceProvider` (minden művelet elutasít, `InvoiceProviderAvailability` és preflight), Tulajdonos-aktiválás nyilatkozatokkal és auditnaplóval, havi kvótakapu bérlői zár alatt, purger.
- QA javítás: az aktiválás jog- és jelszóellenőrzése a szolgáltatásban van, élesben jóváhagyott nyilatkozat-verzió kell, a jogi bizonyíték külön, törlés ellen védett táblába kerül, a kvótazárhoz valódi kétkapcsolatos teszt készült.
