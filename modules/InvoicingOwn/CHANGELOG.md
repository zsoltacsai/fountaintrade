# InvoicingOwn – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/InvoicingOwn/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog InvoicingOwn`.

## 2.1.1

- A számla PDF tételeinek mennyisége záró nullák nélkül, a nyelv tizedesjelével jelenik meg (megjelenítés; az adat nem változik).

## 2.1.0

- OI4: `PdfRenderer` interfész és `DompdfRenderer` (dompdf 3.1, távoli erőforrás, PHP és JavaScript tiltva, szűk chroot, beágyazott DejaVu Sans), közös Blade-sablonváz kimenet-kódolt szöveggel, `invoicing_own_document_files` tábla (SHA-256 és SHA3-512 lenyomat, trigger a módosítás és törlés ellen), a bizonylat sorában a kiállításkor rögzített `template_version`, `renderer`, `renderer_version`, `appearance`.
- A PDF a tranzakción kívül, egyszer renderelődik és a mag PDF-tárába (D28) kerül; `fetchPdf` a tárolt bájtokat adja; a PDF-hiba nem buktatja a kiállítást (`pdf_pending`, újrapróbálható a mag `ArchiveInvoicePdf` feladatával), a `reconcile` és az `ft:invoicing-own:complete-pdf` (ötpercenként ütemezve) a lezárt `payload`-ból folytatja a megszakadt első renderelést, renderelő-verzióváltásnál megáll és riaszt; `ft:invoicing-own:verify` a tárolt PDF lenyomatát is ellenőrzi.
- Piszkozat-előnézet vízjellel (`GET app/invoicing/own/preview/{invoice}`, nem tárolódik), arculat (logó-feltöltés újrakódolással, lábléc, alapértelmezett megjelenési forma) és a Vue beállítóoldal kiegészítése.
- Bizonylatonként legfeljebb 300 tétel (a PDF-motor mért korlátja; korábban 1000).
- A sérült átmeneti PDF-et a pótlás naplózás után újragenerálja. A közbeeső felülírást mindkét tárolásnál visszaolvasással ellenőrzi. A fájlsor létrehozása csak az aktuális bérlő létező bizonylatához engedélyezett.
- A fájlsor csak a sikeres és visszaolvasott tárolás után kerül be; a renderelt bájtok átmeneti példányban őrződnek, így bizonytalan tárolási eredmény után az újrapróbálás ugyanazt a PDF-et használja; a logó és a beállítás mentése egy tranzakció; a renderelő könyvtárait ellenőrzi, a pótló parancs időkerete legfeljebb 60 s; az `own` szolgáltató a letöltés-keményítés (OI4c) kapujáig nem érhető el; a go-live preflight két új tétele.

## 2.0.0

- OI2: `invoicing_own_series` és `invoicing_own_documents` tábla (adatbázis-trigger a módosítás és törlés ellen), hézagmentes sorszám sorozatonként, `IssueOwnDocument`/`OwnDocumentWriter` (idempotens `operation_key`, dátum-monotonitás, összeg-invariánsok), `OwnInvoiceProvider::issue` és `reconcile`, sorozat-kezelő végpontok és oldalrész, `ft:invoicing-own:verify`. TD9: műszaki javaslat, könyvelői megerősítésre vár; élesben a sorozat-nyitás és a kiállítás addig tiltott (`INVOICING_OWN_NUMBERING_CONFIRMED`).
- Az Invoicing `InvoiceProviderVolume` szerződése megszűnt; a kvóta a modul `IssuedDocumentCounter` szerződését használja.
- A bizonylattábla `down()` migrációja nem töröl bizonylatot; határérték-tesztek a payloadra, a tételekre és a sorozatokra; a bérlőtörlés a bizonylat export/megőrzés döntéséig nem engedélyezhető.
- Új modul (OI1): `invoicing-own` váz, `invoicing_own_settings` tábla, `OwnInvoiceProvider` (minden művelet elutasít, `InvoiceProviderAvailability` és preflight), Tulajdonos-aktiválás nyilatkozatokkal és auditnaplóval, havi kvótakapu bérlői zár alatt, purger.
- QA javítás: az aktiválás jog- és jelszóellenőrzése a szolgáltatásban van, élesben jóváhagyott nyilatkozat-verzió kell, a jogi bizonyíték külön, törlés ellen védett táblába kerül, a kvótazárhoz valódi kétkapcsolatos teszt készült.
