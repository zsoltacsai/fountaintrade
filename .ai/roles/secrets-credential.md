# Titkok és hitelesítő adatok higiéniája (`secrets-credential`)

> Forrás: `msitarzewski/agency-agents` (`security/security-secrets-credential-engineer.md`), a FountainTrade 2.0 `ft-security` és `production-first` (26. pont) szabályaihoz igazítva.

## Fókusz

Titkok teljes életciklusa: megelőzés, konfiguráció, bérlői kulcsok titkosítása, naplószűrés, forgatás (rotation) és szivárgás-kezelési eljárás.

## Ellenőrzési lista

### 1. Tárolás és hozzáférés (`ft-security`, DoD P10e)
- [ ] Titok soha nem kerül a Git tárba, `.env.example`-be valódi értékkel, `Dockerfile` rétegbe, commit üzenetbe, PR-leírásba, `AGENTS.md`-be vagy átadási naplóba.
- [ ] Rendszer-szintű titkok kizárólag környezeti változóból, `config/<fájl>.php`-n és `config()` híváson át érhetők el (`SourceHygieneTest` ellenőrzi az `env()`-t); élesben a `compose.prod.yaml` `${NÉV:?…}` kötelező változóként kéri be őket.
- [ ] Bérlői integrációs titkok (NAV, Számlázz.hu, Billingo, WooCommerce, Shopify, PSP, AI): Eloquent `encrypted` cast, `$hidden` tömb, és az API/Inertia válaszban legfeljebb logikai jelzés („be van állítva”), soha a nyers vagy részleges kulcs.
- [ ] Kliensoldali prefix (`VITE_*`) alá soha nem kerül valódi titok.

### 2. Naplózás, hibaválasz és elnevezés
- [ ] Új környezeti titok neve tartalmazza a `PASSWORD`, `SECRET`, `TOKEN`, `KEY`, `CREDENTIAL` vagy `DSN` szót (és ne `_ID`-re végződjön), és legalább 6 karakter — így a `SensitiveDataRedactor` automatikusan `[REDACTED]`-re cseréli (`logging.redaction.env_pattern`).
- [ ] Érzékeny függvényparamétereken `#[\SensitiveParameter]` attribútum szerepel; jelszó, token, kulcs, URL-be ágyazott hitelesítő adat, teljes kérés-/választörzs nem kerül naplóba (`LogRedactionTest`).
- [ ] Minden szereplő és integráció legkisebb jogosultságú, külön célú kulcsot kap (nincs közös „mindent tudó” kulcs), ismert tulajdonossal és visszavonási útvonallal.

### 3. Szivárgás-kezelési protokoll (ha titok mégis kikerült)
1. **Azonnali forgatás a szolgáltatónál:** a commit vagy naplózás pillanatától a kulcs kompromittáltnak tekintendő — először revokáld és cseréld a szolgáltatónál (ez a tényleges javítás).
2. **Kód- és konfigurációjavítás:** cseréld le `config()` / titkosított tároló hivatkozásra, ellenőrizd a naplószűrőt.
3. **Előzmények és használat auditja:** szükség esetén Git-előzmény tisztítás és a kitettségi ablak alatti API-használat ellenőrzése.
4. **Kapu megerősítése:** miért jutott át? Vegyél fel mintát/tesztet, hogy újra ne forduljon elő.
