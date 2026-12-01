# Invoicing modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak az Invoicing modulra vonatkozik.

## Felelős

- Ügynök: **Invoicing** (a terv 8. pontja). Ág: `feature/invoicing-mvp`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

A számlázás magja: vevő-pillanatképpel rendelkező piszkozat-számlák és tételek. A kiállított számla, a számlaszám-sorozat, a NAV/Számlázz.hu/Billingo szolgáltatók, a PDF, a sztornó/módosítás és a devizás árfolyam későbbi szeletek.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `invoicing_invoices` / `invoicing_invoice_lines` táblák; `Invoice` / `InvoiceLine` a `BelongsToTenant` traittal.
- Piszkozat életciklus: létrehozás, lista, szerkesztés, törlés; a státusz kizárólag `draft`.
- A vevő adatai (név, adószám, ország, irányítószám, város, cím) a számlára másolt **pillanatkép**; a modul nem függ a Customers modelltől.
- Az összegek a bérlő pénznemében, a Core `VatCalculator`-ral; a tétel nettó egységár + mennyiség + ÁFA-kulcs.
- `/app/invoicing` oldal és `/app/invoicing/help` súgó, en/hu; JSON-válasz is.
- `Invoicing\Events\InvoiceDrafted` / `InvoiceUpdated` / `InvoiceDeleted` és `RecordInvoiceAudit`.
- Nincs feature flag: a Tulajdonos/Vezető számára teljes piszkozat-szelet.

## Elfogadási feltételek

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | A és B bérlő, B-nek piszkozata | A listáz | B piszkozata nem látszik | Teszt |
| 2 | A felhasználója | B piszkozatát módosítja/törli | 404, B piszkozata változatlan | Teszt |
| 3 | Vezető | érvényes piszkozatot hoz létre | a vevő-pillanatkép és a nettó/ÁFA/bruttó mentődik, audit készül | Teszt |
| 4 | Vezető | a piszkozatot módosítja | a tételek cserélődnek, az összegek újraszámolódnak, audit készül | Teszt |
| 5 | Vezető | a piszkozatot törli | a számla és a tételek törlődnek, audit készül | Teszt |
| 6 | hiányzó vevőnév, rossz országkód, üres tételek, rossz mennyiség/ár/ÁFA | létrehozás | 422 a megfelelő mezőn, nem keletkezik számla | Teszt |
| 7 | kisbetűs országkód | létrehozás | nagybetűsre normalizálva mentődik | Teszt |
| 8 | Pénztáros vagy Könyvelő | listázna vagy kezelne | 403 | Teszt (mátrix) |
| 9 | nincs bérlő-kontextus | a szerződést hívja | `MissingTenantContext` | Teszt |

## Nyilvános szerződések

- `Contracts\InvoiceDirectory`: `find(id): ?InvoiceData`, `recent(limit = 20): list<InvoiceData>`, `between(CarbonImmutable $from, CarbonImmutable $to): list<InvoiceData>` (zárt időszak, `created_at` szerint); bérlőre szűrve, kontextus nélkül `MissingTenantContext`.
- `Contracts\InvoiceData`, `InvoiceLineData`, `InvoiceStatus` (`Draft`).

## Kiadott események

- `InvoiceDrafted`, `InvoiceUpdated`, `InvoiceDeleted` (`tenantId`, `invoiceId`, vevőnév, pénznem/összegek, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.

## Figyelt események

- A saját három eseményét a `RecordInvoiceAudit` naplózza (`invoicing.invoice.drafted` / `.updated` / `.deleted`, subject `invoicing_invoice`).

## Táblák

- `invoicing_invoices` (`tenant_id`, `status`, vevő-pillanatkép mezők, `currency_code`, net/vat/gross, `note`, `actor_id`, időbélyegek; egyedi `(tenant_id, id)`, index `(tenant_id, created_at, id)`).
- `invoicing_invoice_lines` (`tenant_id`, `invoice_id`, `description`, `quantity` `decimal(12,3)`, `unit_price_net`, `vat_rate_basis_points`, net/vat/gross; kompozit FK a számlára, cascade).

## Jogosultságok

- `invoicing.invoices.view` és `invoicing.invoices.manage` (Tulajdonos, Vezető); a mátrix a `docs/permissions.md` `## invoicing` szakaszában. A Könyvelő olvasási joga a riportok/számlázási szelettel jön.

## Nyitott feladatok

- Kiállított számla, számlaszám-sorozat (bérlőnként, hézagmentes), PDF, sztornó/módosító, devizás árfolyam és NAV-adatok.
- Számlázó szolgáltatók (Számlázz.hu, Billingo, NAV Online Számla) külön modulokban; a mag egy aktív szolgáltatót enged bérlőnként.
- A vevő kiválasztása a Customers szerződésből és a snapshot frissítésének szabálya (jelenleg kézi vevőadatok).
- A piszkozat és a POS-eladás összekötése; most a modul független.
- Lapozás és keresés a számlalistán; most 20 piszkozat.
- A Könyvelő olvasási joga (a Core-alapvonal frissítésével).

## Szerződés-igények

- **Architekt:** a kiállítás/számozás szelethez a `InvoiceData` és az események bővítése (számlaszám, kiállítás dátuma, szolgáltató, PDF-hivatkozás).

## Átadási napló

Újabb bejegyzés kerüljön felülre.

### 2026-12-01, Claude, piszkozat-számla mag (Day 5)
- Készült: a modul, a két tábla, a `InvoiceDirectory`/DTO-k, a `DraftInvoices` szolgáltatás, a CRUD oldal és súgó, a három esemény és audit, a jogosultságok és a tesztek.
- Kipróbálva: fókuszált tesztek 32/110, teljes készlet, frontend check/build, MariaDB migráció, böngészős folyamat (a központi naplóban).
- Nincs kipróbálva: kiállítás/számozás/PDF/szolgáltató (nincs), angol böngészős kör, éles telepítés.
