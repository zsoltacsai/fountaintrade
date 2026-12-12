### 2026-12-12, Claude, Invoicing: a saját számlázó és az országmodulok terve
- Készült: terv a [`own-invoicer/`](../own-invoicer/design.md) mappában (`design.md`, `slices.md`, `owner-decisions.md`, `details.md`); a rendszerszintű bejegyzés: [`docs/handoff/entries/2026-12-12-own-invoicer-design.md`](../../../handoff/entries/2026-12-12-own-invoicer-design.md). Kód nem változott.
- A magot érintő javaslatok (mind Architekt-hatáskör, a terv 4.6 pontja): új `Contracts\Country` felület és nyilvántartás (SZ1); az `InvoiceData` additív mezői: vevő e-mail-címe, adóalanyisága, közösségi adószáma, megjelenési forma, árfolyam (SZ2); `Contracts\InvoicePdfStore` az `InvoicePdfArchive` fölé (SZ3); a `vat_rate_code` adókezelési katalógusa (SZ4, a meglévő nyitott feladat); a NAV technikai felhasználó környezetenkénti tárolása (SZ5); közös NAV-szoftverkonfiguráció (SZ6); új jogosultságok (SZ11); e-mail-kézbesítés és letöltés-audit a magban (a terv 8.3–8.4 pontja).
- Kipróbálva: lásd a rendszerszintű bejegyzést.
- Nincs kipróbálva: semmi a tervezett működésből.
- Következő: tulajdonosi döntések, majd az OI0a (Architekt).
