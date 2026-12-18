### 2026-12-18, Invoicing szál, InvoicingHu: felülvizsgálati javítócsomag (`module/invoicing/review-fixes`)
- Részletek a [közös átadásban](../../../handoff/entries/2026-12-18-own-invoicer-review-fixes.md) és a [`details.md`](../details.md) „Felülvizsgálati javítócsomag” pontjában.
- InvoicingHu 2.13.0: `validateIssued`, `SupersedesRejectedReports`, `NavReportingGate` megszűnt, kapuk modulkulcsai, MNB https.
- Nincs kipróbálva: valódi NAV és valódi MNB-válasz a CI-ban (a letöltés csak hamis HTTP-vel tesztelt; a https végpontot kézzel ellenőriztem).
