# InvoicingSzamlazz modul

### 2026-12-02, Codex, Számlázz issue preflight
- Készült: a provider implementálja az `InvoiceProviderPreflight` szerződést; csak teljes normál piszkozat, magyar eladó-snapshot, Agent-kulcs és mapperrel előállítható mezők esetén jelez helyi készültséget. A `issue()` és az operation capability fail-closed maradt.
- Kipróbálva: PHP 8.6.0 `php -l` az adapteren és teszten, `git diff --check` sikeres. PHPUnit/Pint/Larastan nem futott, mert a Docker socket nem érhető el; a GitHub CI még nem futott.
- Következő: a provider-fiók eladói adatok egyezését és jogi megfelelést tesztfiókban tisztázni; csak ez után engedélyezni a capability-ket.

### 2026-12-02, Codex, #61 Pint CI-jelzések javítása
- Készült: a CI 828 PHP-fájl ellenőrzése során jelzett mapper-konstruktor `braces_position` és a teszt `not_operator_with_successor_space` formázása javítva.
- Kipróbálva: `php -l` és `git diff --check` a módosított fájlokon; Pint és teljes CI a következő GitHub-futásban ellenőrzendő.
- Következő: a friss #61 CI ellenőrzése; provider issue és registry továbbra is fail-closed.

### 2026-12-02, Codex, közvetlen issue fail-closed regresszió
- Készült: a provider issue-kódja ismét azonnali tiltással kezdődik, amíg a capability és a preflight nincs teljesen engedélyezve. A teszt közvetlen hívásnál ellenőrzi a tiltási okot és hogy nem indult HTTP-kérés; az XML mapper külön továbbra is XSD-validált.
- Kipróbálva: syntax és diff-check a javítás után szükséges; teljes CI még nincs.
- Következő: friss #61 CI; provider selection és issue capability maradjon fail-closed.

### 2026-12-02, Codex, Pint második lint javítás
- Készült: az üres mapper-konstruktor tömör elrendezése a Pint elvárt alakjára állítva, az `InvoiceType` nem használt tesztimport eltávolítva.
- Kipróbálva: PHP szintaxisellenőrzés és diff-check; az első javító commit után Pint két fennmaradt szabályhibát jelzett.
- Következő: új CI lint és teljes CI ellenőrzése; provider műveletek letiltva maradnak.


### 2026-12-02, Codex, Pint lint javítás
- Készült: a mapper konstruktorának kapcsos zárójel-elrendezése és a két tesztben a `!str_contains` formázás igazítva a Pint szabályaihoz.
- Kipróbálva: `php -l` és `git diff --check` sikeres; Pint és PHPUnit még nem futott.
- Következő: CI eredmény ellenőrzése; provider műveletek maradnak letiltva.


### 2026-12-02, Codex, #62 merge és #61 main-szinkron
- Készült: a Billingo tenant konfigurációs PR bekerült a main ágba; a friss main integrálva a Számlázz worktree-be, a közös gyökérnapló összes bejegyzése megmaradt.
- Kipróbálva: #62 minden CI-ellenőrzése, köztük a `CI Gate`, zöld; a #61 összevont teljes CI-ja push után fut.
- Következő: CI eredmény és az adapter további preflight/operation gate feltételeinek ellenőrzése.
### 2026-12-02, Codex, Számlázz issue-válasz feldolgozás előkészítése
- Készült: az adapter issue útvonala kizárólag a Core által előre Uncertain állapotba foglalt számlát küldi; az operation key szűrt, a provider válaszából csak sikerjelző és számlaszám alapján állít Issued státuszt. Ismeretlen/negatív válasz Uncertain. A registry capability továbbra is false.
- Kipróbálva: PHP 8.6.0 `php -l` a provider- és tesztfájlon, valamint `git diff --check` sikeres. PHPUnit/Pint/Larastan nem futott a hiányzó vendor és Docker socket-hozzáférés miatt; élő API nincs.
- Következő: friss PR CI eredménye, majd a preflight és registry engedélyezési feltétel közös lezárása.

### 2026-12-02, Codex, `VatRateData` CI fixture javítása
- Készült: a két XSD/issue mapper teszt a kötelező `VatTreatment::Standard` argumentumot a dátum előtt adja át a `VatRateData` konstruktorának.
- Kipróbálva: `php -l` és `git diff --check` sikeres; PHPUnit és Pint nem futott helyben.
- Következő: push után a #61 teljes CI eredményének ellenőrzése.

### 2026-12-02, Codex, közvetlen issue() fail-closed sorrend
- Készült: a közvetlen `issue()` a mapper validációja előtt elutasítja a kiállítást; a PR #61 CI-jében a közvetlen hívás tesztje validációs hibát kapott a tiltási ok helyett.
- Kipróbálva: PHP 8.6.0 `php -l` és `git diff --check` sikeres. A javítás utáni CI még függőben van.
- Következő: az új CI eredmény ellenőrzése; provider-művelet továbbra sem támogatott.

### 2026-12-02, Codex, Szamlazz static es Pint javitas
- Keszult: 0db02c0 javitja a mapper tiouskezeleset es a teszt formatum/statisztikai hibait; PR #61-re pusholva.
- Kiprobalva: git diff --check sikeres; Pint/Larastan/PHPUnit lokalisan nem futott Docker subnet hiba miatt. CI #226 pending.
- Kovetkezo: CI eredmeny ellenorzese; provider tovabbra fail-closed.


## Cél és állapot

Külön adaptermodul a Számlázz.hu Agent XML API-hoz. A DTO- és mapper-szerződés lefedi a jelenlegi normál HU számlakérés mezőit, a tenant konfiguráció az Agent-kulcsot és a regisztrált számlaszám-előtagot tartalmazza, az adapter pedig helyi preflightot végez. A provider-választás és a kiállítási/módosítási/sztornó capability továbbra is ki van kapcsolva.

## Contract gap

A tesztfiókban az `A` előtaggal kiállított bizonylat `A-2026-2` számmal visszakereshető volt, a válasz tesztmódot jelzett, és a PDF-lekérés működött. A nyitott blokk továbbra is a Számlázz Agent-fiók kibocsátó-adatainak és a Core seller snapshot egyezésének bizonyítása: az issue XML az Agent-fiók seller adataira támaszkodik, az `elado` szakasz csak bankszámlaadatot küld. A tesztben használt seller snapshot szándékosan helykitöltő volt, ezért az egyezést nem ellenőriztem. A kiállítás és a provider kiválasztása csak az eladói snapshot és a jogi számlatartalom ellenőrzése után nyitható meg.

## Napló

### 2026-12-03, Codex, Számlázz.hu tesztfiók-előtag és API-próba
- Készült: az adapter tenant-beállítása kötelező `invoice_prefix` mezőt kapott; a mapper a `<szamlaszamElotag>` elemet legfeljebb öt nagybetű/szám karakterrel küldi; a preflight üres vagy hibás előtaggal elutasít. A providerhiba-teszt HTTP 200 melletti `[ERR]` választ is ellenőrzi.
- Kipróbálva: Pint az érintett három PHP-fájlon sikeres; PHP 8.6.0 syntax lint és `git diff --check` sikeres; célzott PHPUnit 18 teszt / 68 assertion zöld. A hivatalos XSD elfogadta az XML-t. A megerősített tesztfiókban az `A-2026-2` számla operation key alapján visszakereshető volt, `teszt=true`, a PDF 19 882 bájtos volt. A helyi teljes Docker CI nem futott.
- Korlát: a kiállítási válasz nem adott számlaszámot; az operation-key egyeztetés igen. A PDF eladói adatait nem hasonlítottam tenant seller snapshothoz; issue, provider-választás, módosítás és sztornó fail-closed marad. Az első közvetlen tesztsegéd nem fájlként küldte az XML-t (Agent 53-as hibakód), a fájl-multipart küldésre javítva a teszt sikerült.
- Következő: a Számlázz tesztfiók kibocsátóadatait összevetni a tenant snapshot mezőivel, a jogi számlamezőket ellenőrizni, majd teljes PHP 8.5 CI után újraértékelni a capability-ket.

### 2026-12-02, Codex, PR #61 AgentXmlMapper Pint-javítás
- Készült: a CI `braces_position` hibája után a célzott Pint a mapper további formázását is egységesítette: üres konstruktor, `!` operátorok szóközözése, `match` ágak és `return` előtti üres sorok javítva. Viselkedést nem módosítottam.
- Kipróbálva: PHP 8.5 Dockerben célzott `pint --test` és `php -l` sikeres; `git diff --check` sikeres. Teljes PHPUnit és CI nem futott.
- Következő: friss #61 CI ellenőrzése; provider kiállítás továbbra is fail-closed.

### 2026-12-02, Codex, Számlázz issue tesztelvárások CI-javítása
- Készült: a direct issue teszt az adapter szándékos `provider_issue_disabled_until_ci_and_xsd_fixture_pass` eredményét várja; a VAT mapper tesztek az allowlistből kizárt zero kódra nem várnak lookupot, az issue XML tesztek a két validációs lookupot ellenőrzik.
- Kipróbálva: `git diff --check` és a teszt `php -l` sikeres. PHPUnit/Pint/Docker CI ezen a gépen nem futott.
- Következő: a push utáni #61 tests és lint eredmény ellenőrzése.

### 2026-12-02, Codex, Számlázz XML lekérdezések XSD-javítása
- Készült: a hivatalos XSD alapján javítottam az uncertain XML és PDF lekérdezés gyökérelemét, névterét, mezősorrendjét és közvetlen gyerekeit. A tesztfixture-ek a Számlázz.hu hivatalos XSD-végpontjairól származnak; három mapper-kimenet lokális XSD-validálása tesztbe került. Az issue továbbra is fail-closed.
- Kipróbálva: `git diff --check` és a módosított PHP-fájlok `php -l` ellenőrzése sikeres. PHPUnit/Pint/Larastan nem futott; CI szükséges.
- Következő: a friss #61 CI ellenőrzése és XSD-validáló tesztek eredményének vizsgálata.

### 2026-12-02, Codex, Számlázz PHPUnit mock típusjelölés
- Készült: eltávolítottam a `createMock()` eredményére tett hibás `@var VatRateResolver` felülírást; a Larastan így a PHPUnit mock metódusait és a resolver-szerződést egyszerre ellenőrizheti.
- Kipróbálva: `git diff --check` és `php -l modules/InvoicingSzamlazz/tests/SzamlazzProviderTest.php` sikeres PHP 8.6.0-val. A Larastan javítás utáni eredménye még nincs.
- Következő: a friss #61 CI ellenőrzése.


### 2026-12-02, Codex, Számlázz adapter Larastan/Pint CI-javítás
- Készült: a DOM XML-mapper típusleírása és védekező típusellenőrzése pontosítva; a VatRateResolver tesztduplái PHPUnit-mockra cserélve; a DOMNodeList callback típusa javítva; a Pint által jelzett import- és try/catch-formázás rendezve. A provider műveletek továbbra is fail-closed állapotúak.
- Kipróbálva: `git diff --check` és mindkét módosított PHP-fájl `php -l` ellenőrzése sikeres PHP 8.6.0-val. PHPUnit, Pint és Larastan helyben nem futott; GitHub CI szükséges.
- Következő: a friss #61 CI eredményének ellenőrzése.


### 2026-12-02, Codex, Pint fully-qualified név javítása
- Készült: a `InvoiceOperation` teszthivatkozás importált névre cserélve, a Pint hiba javítására.
- Kipróbálva: `git diff --check`; az előző PR lint run 802 fájlban ezt az egy stílushibát mutatta, az új futás még nincs.
- Következő: push és a PR CI eredményének ellenőrzése.

### 2026-12-02, Codex, uncertain-egyeztetés és csomagfüggőség
- Készült: a reconciler számlaszám nélkül is az operation key alapján kérdez le; a Composer-csomag explicit Invoicing-függőséget kapott.
- Kipróbálva: `git diff --check`; Docker/PHP-teszt nem futott.
- Következő: a külön PR Docker CI-ját megvárni; issue-küldés csak az üzleti DTO teljessége után oldható fel.

### 2026-12-02, Codex, Számlázz.hu Agent adapter
- Készült: provider modul, Agent XML/multipart kliens, lekérdezési/PDF út, fail-closed issue/módosítás/sztornó, maszkolt hitelesítő adat és válasz-ellenőrzés.
- Kipróbálva: `docker compose run --rm test php artisan test modules/InvoicingSzamlazz/tests/SzamlazzProviderTest.php` — 5 teszt, 11 assertion; Pint és PHPStan/phpat zöld; teljes CI még fut.
- Nincs kipróbálva: éles vagy tesztfiókos Számlázz.hu hívás; tesztfiók nem áll rendelkezésre.
- Következő: Invoicing Core DTO contract gap feloldása Architect által, majd a kiállítási XML engedélyezése.
### 2026-12-02, Codex, issue XML es uncertain reconcile
- Keszult: DOM issue XML, operation key es explicit HU VAT allowlist; reconciliation operation-key query-t hasznal; modositas/storno tiltva.
- Kiprobalva: diff-check, host PHP 8.4.25 syntax lint (reszleges), hivatalos XML/XSD docs olvasva.
- Nem futott: PHPUnit/Pint/Docker CI (minden Docker address pool kiosztva); XSD fixture es live API.
- Kovetkezo: CI ellenorzes; aktivacio csak zold tesztek utan.
### 2026-12-02, Codex, Szamlazz CI Pint whitespace javitas
- Keszult: az `AgentXmlMapper` negy `! ` operator spacing hibaja javitva `!` alakra. A `SzamlazzProviderTest.php` jelenlegi `new` kifejezesei mind argumentumlistat tartalmaznak, beleertve az ures `new \\DOMDocument()` hivasokat; a `new_with_parentheses` CI jelzes helyi forrasban nem reprodukalhato, ezen nem tortent modositas.
- Kiprobalva: `php -l` mindket fajlon; `git diff --check`. Pint nem futott: Docker daemon subnet pool hibaja; helyi Pint binaris/vendor/bin/pint nem erheto el.
- Kovetkezo: push utani CI Pint eredmenye tisztazza a `new_with_parentheses` jelzest.
### 2026-12-02, Codex, Szamlazz issue fail-closed sorrend
- Keszult: a provider `issue()` azonnal a `provider_issue_disabled_until_ci_and_xsd_fixture_pass` hibaval leall; a mapper validacio es HTTP elott. A provider tovabbra sem tamogatott.
- Kiprobalva: `php -l` a provider fajlon es `git diff --check` sikeres. A fokusz PHPUnit nem indult el: Docker compose halozatot nem tudott letrehozni (`all predefined address pools have been fully subnetted`).
- Kovetkezo: push utani CI a fokusz tesztet es teljes tesztkeszletet ellenorizze; nincs szamlazz.hu API-hivas.
