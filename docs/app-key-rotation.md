# APP_KEY rotáció (üzemeltetői runbook)

Állapot: 2026-12-05, dokumentáció. A lépések **valódi VPS-en, a kék-zöld telepítővel és éles adaton nincsenek kipróbálva**; csak a Laravel kulcskezelése lett eldobható kulcsokkal helyben szimulálva (9. pont). Ami nincs igazolva, „ellenőrizendő”-nek van jelölve. Kapcsolódó dokumentumok: [`deploy.md`](deploy.md) (telepítő, `app.env`), [`backup.md`](backup.md) (mentés, kulcskezelés, RPO és RTO), az `ft-security` skill „Titkok” szakasza, a terv 14. és 26. pontja ([`fountaintrade-plan.md`](fountaintrade-plan.md)).

## 1. Mit véd az APP_KEY

A kulcs a `/etc/fountaintrade/app.env`-ben van (`deploy.md` 3. pont), a `compose.prod.yaml` adja át a konténereknek. **Nincs benne a mentésben** (`backup.md`: az adatbázis és az objektumtár kerül ki, az `app.env` nem).

| Mi | Hol (kód) | Kulcscsere az előző kulcs megadásával (`APP_PREVIOUS_KEYS`) | Kulcscsere előző kulcs nélkül |
|---|---|---|---|
| Bérlői titkok | `tenants.secrets` (`Tenant`, `encrypted:array`) | olvasható | `DecryptException`, az érték elveszett |
| Számlázó-szolgáltatók kulcsai (Számlázz.hu, Billingo) | `invoicing_provider_settings.credentials_by_provider` (`InvoiceProviderSetting`, `encrypted:array`) | olvasható | a bérlőnek újra meg kell adnia |
| NAV technikai felhasználó (Online Számla, eNyugta), teszt- és éles készlet | `invoicing_nav_technical_user_settings.credentials` és `invoicing_nav_production_credentials.credentials` (`NavTechnicalUserSetting`, `NavProductionCredential`, `encrypted:array`) | olvasható | a bérlőnek újra meg kell adnia |
| Csatorna-kapcsolatok hozzáférése és webhook-titkai (Channels) | `channels_connections.credentials`, `channels_connections.webhook_secrets` (`Connection`, `encrypted:array`) | olvasható | a bérlőnek újra párosítania kell a kapcsolatot (a kapcsolat azonosítója megmarad) |
| Bejövő számlák nyers XML-je (InvoicingHu) | `invoicing-hu.incoming.disk` lemez, `tenants/<bérlő>/invoicing-hu/incoming/*.xml.gz.enc` (`IncomingPayloadStore`, `Crypt::encryptString`) | olvasható | az objektumok olvashatatlanok (`read()` `null`); a táblák adata megmarad, az XML a NAV-ból újra lekérhető (a bérlő által kért újraszinkronnal) |
| Vevő e-mail-címének kivonata (Channels) | `channels_orders.buyer_email_hash` (HMAC az `APP_KEY`-ből és a bérlőből; nem titkosított, hanem keresési kivonat) | az érték megmarad, de a rotáció után az új kulccsal számolt kivonat nem egyezik: az érintetti export nem találja e-mail szerint a rendeléseket | a rotáció után `ft:channels:rehash-buyer-emails` |
| 2FA titok és helyreállító kódok | `users.two_factor_secret` (Fortify, `Crypt`), `users.two_factor_recovery_codes` (`Crypt` burokban a kódok SHA-256 hash-ei; a nyers kód nem tárolt) | olvasható | a 2FA-s belépés elbukik; a Tulajdonos 2FA kötelező (`RequireTwoFactor`), tehát kizárhatja a Tulajdonosokat |
| Sütik: munkamenet, „emlékezz rám”, XSRF | `bootstrap/app.php` (`encryptCookies`, kivétel: `appearance`, `sidebar_state`); a munkamenet-adat Redisben van, titkosítása `SESSION_ENCRYPT` (alapból ki) | a munkamenetek megmaradnak | mindenki kilép, a nyitott űrlapok 419-et adnak |
| Aláírt URL-ek (pl. e-mail megerősítés) | a Laravel `UrlGenerator` HMAC-je; az ellenőrzés az `app.key` és az `app.previous_keys` kulcsait is próbálja (`RoutingServiceProvider`) | a régi linkek érvényesek maradnak | a már kiküldött linkek érvénytelenek |

Ami **HMAC vagy származtatott érték, ezért az előző kulcsok nem segítenek** (a kulcscsere után más értéket ad):

| Mi | Hol | Hatás |
|---|---|---|
| Passkey felhasználói azonosító | `config/fortify.php` `passkeys.user_handle_secret`, alapértéke az `APP_KEY` (`PASSKEYS_USER_HANDLE_SECRET`); a `User` `PasskeyAuthenticatable` | a regisztrált passkey-ek nem működnek tovább. A csomag maga írja: „Set this explicitly if you rotate your application key.” Megoldás: a **`PASSKEYS_USER_HANDLE_SECRET` rögzítése az első éles telepítés előtt** (lásd 3. pont, g) |
| Billingo eladói ellenőrzés ujjlenyomata | `BillingoSellerProfileVerifier::fingerprint()` (`seller_verification_fingerprint`) | a kiállítás `seller_profile_not_verified` / `seller_profile_changed` hibával tilt, amíg a bérlő újra nem ellenőrzi a kibocsátói profilt a Billingo beállításokban (csak ha az `invoicing-billingo.provider` flag be van kapcsolva, alapból ki) |
| Billingo vevő-ujjlenyomat | `BillingoBuyerFingerprint` (`billingo_partner_mappings.buyer_fingerprint`) | a meglévő vevő-megfeleltetések nem találhatók meg; várhatóan új Billingo-partner jön létre a következő számlánál (a kódból következik, nincs kipróbálva); nincs átkulcsoló eszköz |
| Hozzájárulási napló IP-hash | `DatabaseConsentLog::ipHash()` (`core_consent_logs.ip_hash`) | a régi és az új sorok IP-hash-e nem hasonlítható össze |

**Nem érinti:** jelszavak (bcrypt), meghívó-tokenek (`token_hash`, kulcs nélküli SHA-256), a jelszó-visszaállító token ellenőrzése (a tárolt érték hash; a kulcs csak a generálásához kell), a sor- és gyorsítótár-tartalom (nincs `ShouldBeEncrypted` feladat), a platformszintű `NAV_*` környezeti változók (nem az `APP_KEY`-vel vannak védve, hanem az `app.env` jogosultságaival).

## 2. Mikor kell rotálni

| Eset | Mit jelent |
|---|---|
| A kulcs kiszivárgott vagy gyanú van (naplóban, a tárban, képernyőképen, a VPS vagy az `app.env` kompromittálódott, a kulcshoz hozzáférő üzemeltető távozik) | **azonnali, vészhelyzeti rotáció.** A kulcs és egy adatbázis-példány együtt olvashatóvá teszi a bérlői titkokat, ezért a külső hitelesítőket is cserélni kell: NAV technikai felhasználó jelszava és kulcsai, Billingo és Számlázz.hu kulcsok (a bérlőkkel), valamint a `DB_*`, `REDIS_PASSWORD`, `AWS_*`, `HEALTH_TOKEN` értékek; a mentési kulcsok kezelése a `backup.md` 4. pontja szerint |
| Ütemezett | a terv nem ír elő gyakoriságot; javaslat: évente, a visszaállítási próbával együtt (nincs jóváhagyva) |
| **Nem** ok | image-csere, kiadás, visszaállítás ugyanazzal a kulccsal, a kulcs „megtekintése” az `app.env`-ben |

## 3. Előfeltételek (mindet teljesíteni kell a rotáció előtt)

- [ ] **a)** Friss, ellenőrzött mentés: a `ft-backup full` lefutott, és a havi visszaállítási próba (`ft-backup drill`) nem régebbi egy hónapnál (`backup.md` 2. pont). A `ft-deploy deploy` a telepítés előtt amúgy is mentést készít.
- [ ] **b)** A **régi kulcs offline példánya** megvan (jelszókezelő, a `backup.md` 4. pontjának offline kulcsa mellett). Új kulcspárhoz a kulcs-történet (melyik kulcs mikortól) is ide kerül; ez kell a régi mentések visszaállításához.
- [ ] **c)** Karbantartási jelzés az állapotoldalon, a belső pilot értesítve (terv 26. pont 4. intézkedés).
- [x] **d)** A `compose.prod.yaml` `x-app-environment` blokkja átadja az `APP_PREVIOUS_KEYS` és a `PASSKEYS_USER_HANDLE_SECRET` változót (az utóbbi alapértéke az `APP_KEY`, vagyis a viselkedés változatlan, amíg nem rögzíted külön). Az átadás `docker compose config`-gal ellenőrzött; élesben rotációval **nincs kipróbálva**.
- [ ] **e)** A `ft-deploy deploy` csak az aktívnál újabb verziót telepíti (előellenőrzés, `deploy.md` 2. pont), tehát egy önálló környezetiváltozó-módosítás nem telepíthető „ugyanaz a verzió” újratelepítésével. Az `app.env` módosítása a következő kiadással lép életbe (az új szín olvassa be), vagy kézi, a színek újraindítását végző beavatkozással. **Ellenőrizendő**, nincs kipróbálva.
- [ ] **f)** Ismert a bérlőkre és felhasználókra gyakorolt hatás (1. pont), különösen a Billingo-flag és a passkey.
- [ ] **g)** **Egyszeri, az első éles telepítés előtt:** a `PASSKEYS_USER_HANDLE_SECRET` kapjon külön, rögzített értéket (az indulási `APP_KEY` értéke vagy külön véletlen titok), hogy a későbbi rotáció ne érvénytelenítse a passkey-eket. Utólag csak úgy lehet, ha a rotáció előtti `APP_KEY` értéket adod meg neki; ez megőrzi a meglévő azonosítókat.

## 4. Eljárás

Az új kulcs: `docker compose run --rm --no-deps app php artisan key:generate --show` (csak kiírja, fájlba nem írja; a gazdagépen nincs PHP, a konténerben fut; az éles image-en **ellenőrizendő**). A kulcsot **ne** másold chatbe, naplóba, PR-be vagy a tárba (`ft-security`); az értékek az `app.env`-be és a jelszókezelőbe kerülnek. Az `APP_PREVIOUS_KEYS` vesszővel elválasztott lista (`base64:` előtaggal együtt), az `APP_KEY` mindig az **új**, az előző kulcsok a listában.

### 4.1. Ajánlott: két fázis (kék-zöld és visszalépés mellett)

A cél: amikor az új kulcs már **ír**, minden szín, amelyre vissza lehetne lépni, már ismeri.

| Fázis | `app.env` | Telepítés | Mit ellenőrizz |
|---|---|---|---|
| 1. olvasásra | `APP_KEY=<régi>`, `APP_PREVIOUS_KEYS=<új>` | kiadás (`ft-deploy deploy <verzió>`) | minden szín mindkét kulcsot ismeri; a viselkedés változatlan (a régi kulccsal ír). Visszalépés: szabad |
| 2. váltás | `APP_KEY=<új>`, `APP_PREVIOUS_KEYS=<régi>` | következő kiadás | az új adat az új kulccsal készül; a régi olvasható. Visszalépés az előző színre **biztonságos**, mert az is ismeri az új kulcsot (1. fázis) |
| 3. újraírás | – | – | lásd 6. pont (jelenleg nincs eszköz) |

### 4.2. Egyfázisú (rövid, csak karbantartási ablakkal)

`APP_KEY=<új>`, `APP_PREVIOUS_KEYS=<régi>` egyszerre. Az átváltás idején a régi szín nem érti az új kulccsal írt adatot (sütit, mentett hitelesítőt), és a visszalépés ugyanezért nem biztonságos: ha az új szín már írt új kulccsal, a régi szín `DecryptException`-t kap. Csak akkor használd, ha a visszalépés lehetősége nem kell, és nincs többszínű átfedés a forgalomban.

### 4.3. Vészhelyzet (kiszivárgott kulcs)

Egyfázisú váltás azonnal (4.2), mert a régi kulcs nem várhat. A régi kulcs az `APP_PREVIOUS_KEYS`-ben marad az újraírásig (6. pont): ez a kiszivárgott kulcs birtokosának továbbra is hozzáférést ad az adatbázisban lévő régi titkokhoz, ezért a külső hitelesítők cseréje (2. pont) kötelező, és nem várhat az újraírásra.

## 5. Mi történik a rotáció alatt és után

| Terület | Előző kulccsal | Előző kulcs nélkül (hiba) |
|---|---|---|
| Munkamenetek | megmaradnak (az `EncryptCookies` ugyanazt a titkosítót használja; **nincs böngészőben kipróbálva**) | mindenki kilép |
| NAV technikai felhasználó | a tárolt hitelesítő olvasható; a NAV sandbox kapcsolat-ellenőrzés lefut | `DecryptException`; a bérlő újra megadja a beállítási oldalon („Titkos hozzáférés mentése”), a NAV felé nincs teendő |
| Számlázz.hu és Billingo kulcs | olvasható | a bérlő újra megadja; Billingo-nál ezután eladói újraellenőrzés is kell |
| 2FA | olvasható | a 2FA-s belépés elbukik; a Tulajdonos 2FA kötelező. Helyreállítás kézi adatbázis-beavatkozás (`users.two_factor_*` törlése); **nincs rá támogatott parancs, ellenőrizendő** |
| Passkey | csak rögzített `PASSKEYS_USER_HANDLE_SECRET` mellett | az azonosító megváltozik, a passkey-ek nem működnek |
| Meghívók és jelszó-visszaállítás | nem érinti | nem érinti |
| Aláírt e-mail linkek | a régi linkek érvényesek | érvénytelenek |
| Mentések | a rotáció előtti mentések a régi kulccsal titkosított adatot tartalmaznak; visszaállításukhoz a régi kulcs kell | – |

## 6. Újratitkosítás

**Jelenleg nincs Artisan parancs**, amely a titkosított mezőket az új kulccsal újraírná (ellenőrizve: `php artisan list`; a Laravel `env:encrypt` / `env:decrypt` a környezetfájlt titkosítja, nem az adatbázis-mezőket). Új funkció ebben a PR-ban nem készült; a javasolt, **még nem létező** parancs a nyitott feladat (átadási napló, „Következő”): egy idempotens, bérlőnként futtatható parancs, amely a fenti három `encrypted:array` mezőt és a 2FA-mezőket olvassa és az aktuális kulccsal írja vissza, és amely a hiányosan újraírt sorokat jelenti.

Amíg nincs ilyen parancs:

- a régi kulcs(ok) az `APP_PREVIOUS_KEYS`-ben **maradnak**; eltávolításuk adatvesztés;
- kézi lehetőség (ellenőrizendő, nincs kipróbálva): a bérlő a beállítási oldalon újra elmenti a NAV és a számlázó hitelesítőit (az újramentés az aktuális kulccsal titkosít), a felhasználók a 2FA-t újraállítják;
- a régi kulcs akkor távolítható el (a 4.1 szerinti 2. fázis ismétlésével, `APP_PREVIOUS_KEYS` nélkül), ha (1) minden érték újra van írva (a parancs jelentése szerint), (2) minden mentés, amely a régi kulccsal titkosított adatot tartalmaz, lejárt (a havi mentések 12 hónapig maradnak, `FT_BACKUP_KEEP_MONTHLY`, `backup.md` 2. pont), vagy a régi kulcs külön archívumban megvan, és (3) a megfigyelés egy kiadáson át hibátlan.

## 7. Ellenőrző lista a rotáció után

A parancsokat a gazdagépen, a `ft-deploy` / `docker compose` projektben futtasd; kimenetükben titok nem jelenhet meg.

- [ ] `ft-deploy status`: az aktív szín és verzió a várt; az utolsó `result` `success`.
- [ ] `/health/ready` 200 az edge-en át, `ft:smoke` zöld (a telepítő futtatja).
- [ ] Egy már bejelentkezett böngészőablakban oldalfrissítés: nincs kijelentkezés (munkamenet megmaradt).
- [ ] Belépés 2FA-s teszt-fiókkal (TOTP kód), és ha van regisztrált passkey, passkey-jel is.
- [ ] A NAV technikai felhasználó beállítási oldala betölt („be van állítva” jelzés); a „Sandbox kapcsolat ellenőrzése” lefut (`throttle:nav-sandbox`, felhasználónként 10 kérés/perc).
- [ ] A számlázó-beállítások oldala betölt; Billingo bekapcsolt flag mellett az eladói ellenőrzés állapota (`seller_verified_at`) a várt.
- [ ] Egy a rotáció előtt kiküldött e-mail-megerősítő link érvényes, és egy újonnan kiküldött is.
- [ ] A konténernaplókban (`stderr`) nincs `DecryptException`, `The payload is invalid`, `The MAC is invalid`; a naplóban nem jelenik meg kulcs (a naplószűrő a `KEY` nevű környezeti változó értékét kitakarja, `ft-security`).
- [ ] `ft-backup full`, majd `ft-backup drill` lefutott. A próba az adatok darabszámát veti össze; a titkosított mezők visszafejthetőségét **nem** ellenőrzi, ezért a visszaállított példányon egy bérlő NAV-beállításának megnyitása kézi lépés (az `APP_KEY` a visszaállított példánynak is kell).
- [ ] Az új kulcs és a régi kulcs offline példánya a jelszókezelőben, a kulcs-történet frissítve (mikortól melyik kulcs).

## 8. Visszaállítás (ha elromlott)

- **1. fázis után:** `app.env` vissza (`APP_PREVIOUS_KEYS` eltávolítva), `ft-deploy rollback` vagy új kiadás; biztonságos, mert az új kulcs még nem írt.
- **2. fázis után:** a visszalépés az előző színre csak akkor tiszta, ha az előző szín ismeri az új kulcsot (1. fázis lefutott). Ha nem, **ne lépj vissza**: a régi szín nem olvassa az új kulccsal írt adatot. Javítás előre: az `app.env`-ben az `APP_KEY` és az `APP_PREVIOUS_KEYS` helyesbítése, új telepítés (e. előfeltétel).
- **A kulcs elveszett:** az offline példányból pótold. Ha egyik sincs meg, a titkosított értékek visszafejthetetlenek, és a mentés sem segít (abban is titkosítva vannak): a bérlők újra megadják a NAV és a számlázó hitelesítőket, a 2FA-t kézi beavatkozással kell visszaállítani (5. pont). Ez a veszteség nem szerepel az RPO-ban.
- **Mentésből visszaállítás új gépen:** az akkori `APP_KEY` és az akkor érvényes `APP_PREVIOUS_KEYS` kell; az adatbázis és az objektumtár a mentésből jön, a kulcs nem.

## 9. Mentés, RPO és RTO

- A terv célja (14. pont, `backup.md` 7. pont): **RPO ≤ 5 perc, RTO ≤ 30 perc** (döntve, 2026-11-28; a mérés becslés, valódi VPS-en nincs igazolva).
- A rotáció az RPO-t nem érinti (a mentés titkosított adatot ír, kulcsfüggetlenül).
- Az RTO akkor teljesül, ha a visszaállításhoz a kulcs **kéznél van**: a mért RTO a kulcs előkeresését nem tartalmazza, kulcs nélkül a visszaállított rendszer „fut”, de a titkosított mezők olvashatatlanok. Ezért a kulcs offline példánya és a kulcs-történet a mentési kulcsokkal (`backup.md` 4. pont) azonos gondosságot kap.
- A rotáció előtti mentés a visszaállási pont; a ft-deploy a telepítés előtt amúgy is mentést készít (`deploy.md` 2. lépés), a külön mentést mégis futtasd le és ellenőrizd (3. pont a).

## 10. Mi van kipróbálva és mi nincs

**Kipróbálva (2026-12-05, helyi konténer, eldobható kulcsokkal; kód nem változott):**

- `APP_KEY=<új>` és `APP_PREVIOUS_KEYS=<régi>` mellett `config('app.previous_keys')` egy elemet tölt be, a titkosító két kulcsot ismer; a régi kulccsal titkosított érték olvasható.
- Az új kulccsal titkosított értéket a csak régi kulcsos titkosító nem olvassa (`DecryptException`): ez a visszalépési határ indoka.
- `APP_PREVIOUS_KEYS` nélkül a régi kulccsal titkosított érték `DecryptException`.
- A keretrendszer forrásából (nem futtatva): az aláírt URL-ellenőrzés az előző kulcsokat is próbálja; a Fortify 2FA a `Crypt` titkosítót használja; a passkey azonosító az `APP_KEY`-ből származik, ha a `PASSKEYS_USER_HANDLE_SECRET` nincs megadva.

**Nincs kipróbálva:** a teljes rotáció a `ft-deploy` kék-zöld telepítéssel (és hogy a környezetváltozás verzióváltás nélkül hogyan érvényesíthető); a munkamenet megmaradása böngészőben; passkey, 2FA, aláírt link és NAV sandbox a rotáció után; a Billingo-ujjlenyomatok viselkedése; az `key:generate --show` az éles image-en; a nem létező újratitkosító parancs; a kézi újramentés.
