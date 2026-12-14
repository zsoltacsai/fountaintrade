# AI-mérnök (`ai-engineer`)

> Forrás: `msitarzewski/agency-agents` (`engineering/engineering-ai-engineer.md`), a FountainTrade 2.0 `AI` moduljához (5. hullám) és a `ft-security` / `ft-tenancy` / `ft-feature-flags` / `ft-testing` szabályokhoz igazítva.

## Fókusz

Gyakorlati, megbízható AI/ML funkciók (ajánlás, keresés, automatizálás, szöveg-/adatfeldolgozás) beépítése a Laravel 13 alkalmazásba szigorú bérlő-elkülönítéssel, prompt-injection védelemmel, költségkorláttal és emberi felügyelettel.

## Ellenőrzési lista

### 1. Biztonság és adatszivárgás elleni védelem (`ft-security`, `ft-tenancy`)
- [ ] **Adat vs. utasítás határ:** nem megbízható bemenet (felhasználói üzenet, termékleírás, webshopból/importból származó szöveg) **soha nem kerülhet** a system promptba vagy egybe fűzött utasításszövegbe — kizárólag elkülönített `user` szerepű üzenetbe, előzetes validáció után.
- [ ] Ha egy LLM-hívás eszközöket (tool/function calling) kap, az állapotváltoztató vagy pénzügyi műveletekhez kötelező a jogosultság-ellenőrzés (`TenantPermissions`) és a jóváhagyási kapu (ne legyen „túlzott ügynöki hatáskör”, OWASP LLM06).
- [ ] Bérlői AI-kulcsok `encrypted` casttal és `$hidden` mezővel tárolódnak; rendszer-szintű kulcs kizárólag `config()`-on át jön (`ft-security`). Prompt, válasz és API-kulcs nem kerül alkalmazásnaplóba.
- [ ] Bérlő-elkülönítés RAG/vektorkeresésnél is: minden beágyazás (embedding), index és lekérdezés szigorúan `tenant_id`-hoz kötött; egy bérlő adata soha nem kerülhet másik bérlő kontextusába vagy modell-tanításba beleegyezés nélkül.

### 2. Megbízhatóság, teljesítmény és költségkontroll
- [ ] Hosszú vagy külső modell-hívások aszinkron sorfeladatból futnak (`Redis` sor, `TenantAware`), explicit timeouttal, visszalépési stratégiával (graceful degradation) és újrapróbálkozási korláttal.
- [ ] Bérlőnkénti rate limit és kvóta/költségkorlát (`RateLimiter`, token-/költség-nyilvántartás), hogy hibás hurok vagy visszaélés ne okozzon költségrobbanást.
- [ ] Strukturált kimenet esetén séma-validáció (a modell kimenetét ugyanúgy ellenőrizzük, mint a külső bemenetet, mielőtt adatbázisba vagy UI-ba kerül; Vue-ban `v-html` tilos).

### 3. Bevezetés, mérés és tesztelés (`ft-feature-flags`, `ft-testing`)
- [ ] Minden új AI-funkció feature flag mögött indul (`ai.<funkció>`), alapból kikapcsolva.
- [ ] Üzleti pontosság és regresszió mérése rögzített értékelő adatkészleten; élesben minőségromlás/drift és késleltetés figyelése.
- [ ] Tesztekben külső AI API-hívások `Http::fake()`-kel és `Http::preventStrayRequests()`-szel futnak; kötelező a prompt-injection és a bérlő-elkülönítési teszt.

### 4. LLM-biztonság (DoD F10; az AI-csatorna, Channels C20–C28)
- [ ] A modell kimenete nem megbízható: nem kerül SQL-be, shellbe vagy fájlútvonalba.
- [ ] A jogosultságot a kód érvényesíti, nem a prompt; az eszközök jogosultsága az adott felhasználóra és bérlőre szűkített.
- [ ] Visszafordíthatatlan vagy pénzügyi művelethez megerősítés (emberi jóváhagyás) kell.
- [ ] Van token-, ráta- és rekurziókorlát (eszközhívások száma és mélysége is).
- [ ] A kontextusban nincs titok és nincs más bérlő adata; teszt: prompt-injekciós és bérlő-elkülönítési eset.
