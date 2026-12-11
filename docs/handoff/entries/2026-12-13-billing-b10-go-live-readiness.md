### 2026-12-13, Claude, Billing B10: éles kapcsolás előkészítése, kapuk és futókönyv (`feat/billing-b10-go-live`)
- Kiindulás: a friss `main` a #193 (B9) merge után. A B10 nagyobb része üzemeltetési és tulajdonosi lépés (staging VPS, mentés és visszaállítási próba, valódi Stripe-fiók, könyvelői jóváhagyás), ezekhez nem nyúltunk.
- Készült: két új `ft:preflight` ellenőrzés éles módhoz (`BILLING_MODE=live`): `billing-live-invoicing` (figyelmeztet, ha a `billing.platform-invoicing` flag kikapcsolt) és `billing-platform-vat-status` (hibát jelez, ha a `BILLING_PLATFORM_VAT_STATUS` nem `aam` vagy `vat_registered`); tesztmódban nem jelennek meg. Új 7. szakasz a `docs/operations/billing-payments-runbook.md`-ben: kapuk, számlázási előfeltétel, mentés, könyvelői jóváhagyás, sorrend, visszalépés.
- Szerződésváltozás és séma: nincs.
- Kipróbálva (helyben, Dockerben): `GoLivePreflightTest` (83 teszt).
- Nincs kipróbálva: staging VPS, mentés és visszaállítás, valódi Stripe-fiók (élő és teszt), az első valódi fizetés és számla, a könyvelői jóváhagyás. A futókönyv 7. pontja ezek sorrendjét rögzíti, egyik lépést sem hajtottuk végre.
