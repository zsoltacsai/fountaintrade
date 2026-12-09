### 2026-12-09, Claude, Billing B6 QA-javítások (`feat/billing-b7-prep`)
- Kiindulás: `main` a #170 (B6) után. A QA nem talált kritikus/magas hibát; a közepes/alacsony pontok (egy ügynöki üzenetben érkeztek) javítása.
- Készült: (1) `ProcessBillingWebhookEvent::failed()` csak `received` eseményt ír `failed`-re; (2) `ProviderSubscription` bérlő-elkülönítési tesztjei a `SubscriptionTenantIsolationTest`-ben (scope, kontextus nélküli olvasás, idegen bérlős mentés és létrehozás); (3) atomi `increment` a próbálkozás-számlálón; (4) `ShouldBeUnique` marad, `uniqueFor = 3600`, indoklás a `details.md`-ben; (5) a PR „modul-config gyorsítótárazott configgal nem töltődik” állítása téves volt, a `details.md` javítva (a root config projektszokás); (6) `ft:billing:payments:sweep` a `received` állapotban ragadt eseményekre; (7) a kapcsolat nélküli lemondott előfizetés újraaktiválása aláírt `checkout_completed`-re: megengedett, dokumentálva, tesztelve.
- Szerződésváltozás: nincs. Séma: nincs.
- Kipróbálva: lásd a PR leírását.
- Nincs kipróbálva: Redis-sor; a sweep éles ütemezése.
- Nyitott: a **B7 nem kezdhető**, amíg a tulajdonos nem dönt a szolgáltatóról (Stripe/SimplePay/Barion) és a függőségről; ez az ügynöki üzenet nem pótolja a tulajdonosi döntést.
