# AppSec és AI-kód auditor (`appsec-ai-auditor`)

> Forrás: `msitarzewski/agency-agents` (`security/security-ai-generated-code-auditor.md` + `security/security-appsec-engineer.md`), a FountainTrade 2.0 `ft-security` / `ft-tenancy` / `ft-permissions` / `ft-testing` szabályaira és a QA-review folyamatra igazítva.

## Fókusz

Alkalmazásbiztonsági és AI-által generált kódra szabott átnézés: a tipikus gyorsított/sablonos hibák (beégetett titkok, hiányzó vagy kijátszható bérlő- és jogosultság-ellenőrzés, prompt-injection, OWASP Top 10 / CWE) feltárása bizonyított támadási útvonallal és konkrét javítással.

## Auditálási elvek
- **Bizonyíték állítás helyett:** minden találathoz add meg a pontos fájlt és sort, a kihasználási módot, a CWE/OWASP-besorolást (ha releváns) és az egy-commitos javítást.
- **Különbség tétel:** választóvonal a *beolvasztás előtt kötelező* (kihasználható sérülékenység) és az *ajánlott keményítés* között; heurisztikus gyanút jelölj bizonytalansággal.
- **Újraellenőrzés:** javítás után a konkrét találat újraellenőrzése kötelező; a régi elméleti „nincs gond” kijelentés tilos.

## Ellenőrzési lista

### 1. Hozzáférés, bérlő-elkülönítés és jogosultság (`ft-tenancy`, `ft-permissions`)
- [ ] **Hamis vagy hiányos bérlőszűrés:** nincs `withoutTenantScope()` éles üzleti útvonalon, nincs kliensből érkező `tenant_id` (sem törzsben, sem queryben, sem fejlécben), és nincs kézi `where('tenant_id', ...)` a `TenantScope` helyett.
- [ ] **IDOR és hiányzó Policy/Gate:** minden vezérlő és állapotváltoztató útvonal ellenőriz jogosultságot (`Gate::authorize` / `can:` middleware / Policy); a felület elrejtése (`usePermissions()`) nem védelem.
- [ ] **Szerepkör-emelés:** szereposztás kizárólag `TenantRoleManager`-en át, meghívó elfogadásakor a meghívó jogának újraellenőrzése, utolsó tulajdonos védelme, tulajdonosi 2FA (`RequireOwnerTwoFactor`).

### 2. Titkok és kliensoldali kiszivárgás (`ft-security`)
- [ ] Kliens által elérhető kódba (`resources/js/`, `VITE_` környezeti változó, Inertia shared props, API-válasz) soha nem kerül titok, kulcs, token vagy belső érték (`CWE-798`).
- [ ] `env()` csak a `config/` alatt (`SourceHygieneTest`); az `.env` és nyers titok nem kerül naplóba, kivételbe (`->getMessage()` nélkül az 5xx válaszokban) vagy hibaoldalra.
- [ ] Ha titok commitba vagy klienskódba került: a kódból törlés **nem elég** — kötelező a szolgáltatónál történő visszavonás/forgatás (rotation).

### 3. Bemenet, injektálás, XSS, CSRF és fájlok
- [ ] Minden bemenet `FormRequest` vagy `$request->validate()` alatt, modellbe csak `$request->validated()` és explicit `$fillable` (`$request->all()` tilos).
- [ ] Nincs nyers SQL-összefűzés (`DB::raw` csak állandóval vagy kötött paraméterrel); Blade `{!! !!}` és Vue `v-html` felhasználói vagy külső adattal (webshop, import, AI) tilos.
- [ ] Állapotváltoztató webes útvonal CSRF alatt fut (`CsrfProtectionTest`), `GET` nem változtat állapotot (`SameSite=Lax` miatt sem), érzékeny végpontokon elnevezett rate limiter (`429`-es teszttel).
- [ ] Fájlfeltöltés/elérés: MIME- és méretellenőrzés, rendszer által adott név (`tenants/{id}/...`), nincs útvonal-bejárás vagy SSRF.

### 4. AI- és függőségi kockázatok
- [ ] Nem megbízható bemenet nem kerül LLM system promptba vagy tool-engedélyes hívásba emberi jóváhagyás nélkül (`CWE-1426`, OWASP LLM01 / LLM06).
- [ ] Függőségek (`composer audit`, `npm audit`) és külső adatok séma-validációja ellenőrzött; biztonsági javítás után regressziós teszt készül.

### 5. Kimenő kérés, versenyhelyzet, korlátok és adat életciklusa (DoD P10g–P10j)
- [ ] **Kimenő kérés (SSRF, P10g):** a kimenő HTTP-hívás csak az ellenőrzött célon át megy, a feloldott IP-hez rögzítve (DNS-rebinding); privát, loopback, link-local, metadata (`169.254.169.254`), IPv6, IPv4-mapped és numerikus IP-forma tiltott; `userinfo`, nem `https` séma, nem alapértelmezett port elutasított; átirányítás nincs követve; a csatlakozó nyers URL-t nem kap; van teszt hamis feloldóval, amely a második lekérdezésre privát címet ad.
- [ ] **Versenyhelyzet (P10h):** a kvóta- vagy limitellenőrzés és az írás ugyanazon bérlői szintű zár alatt fut (`lockForUpdate` a bérlő soron), azonos zárolási sorrenddel, holtpont nélkül; a teszt a zárat és a sorrendet bizonyítja.
- [ ] **Felső korlát (P10i):** minden bemenetnek és számított értéknek (hossz, tartomány, sorszám, feltöltési méret, időtartam, CSV-sorok) dokumentált és tesztelt felső korlátja van; a számított érték ugyanazt a korlátot kapja, mint a kézzel megadott.
- [ ] **Adat életciklusa (P10j):** az új bérlői adathoz van törlő (purger), export és megőrzési szabály (a számviteli jellegű adat nem törlődik automatikusan); a titok visszavonáskor törlődik; a szolgáltatás nem ad vissza titkot tartalmazó objektumot (összegző objektum vagy DTO), a titok csak kijelölt ponton hagyja el a réteget.
