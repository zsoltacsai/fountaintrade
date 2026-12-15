# Kétlépcsős azonosítás (TOTP)

A fiókok védelme időalapú egyszeri jelszóval (TOTP, RFC 6238) történik. A felhasználó bármely TOTP-t támogató **jelszókezelővel** vagy hitelesítő alkalmazással használhatja (a Tulajdonos döntése, D2: [`../operations/owner-decisions.md`](../operations/owner-decisions.md)). A Fortify alapjára épül; az eltérések lent vannak.

## Folyamat

1. **Beállítás indítása** (`POST /user/two-factor-authentication`, jelszó-megerősítés után): titok generálása (32 base32 karakter, 160 bit), titkosított tárolás a `users.two_factor_secret` mezőben (Fortify `Crypt`, `APP_KEY`). Ekkor még **nincs élesben**: a `hasEnabledTwoFactorAuthentication()` hamis, a belépés nem kér kódot.
2. **QR-kód és kézi kulcs** (`GET /user/two-factor-qr-code`, `GET /user/two-factor-secret-key`): a QR-kód a szerveren készül (SVG, `otpauth://totp/<APP_NAME>:<e-mail>?secret=…&issuer=<APP_NAME>`); a titok szövegesen is látszik (4 karakteres csoportokban, másolható, `label`-lel), kézi beíráshoz. A két végpont csak **megerősítetlen** beállításnál ad választ (egyébként 404), `Cache-Control: no-store`. A titok nem kerül naplóba, URL-be, analitikába vagy az auditnaplóba; a QR csak a JSON-válaszban és a megjelenítőben él.
3. **Megerősítés** (`POST /user/confirmed-two-factor-authentication`): egy érvényes kód beírása. Csak ezután éles. A megerősítő kód időszelete rögzül, így nem játszható vissza az első belépésnél. A válasz **egyszer** mutatja a helyreállító kódokat.
4. **Belépés**: **jelszó után TOTP** (`/two-factor-challenge`) vagy helyreállító kód; **passkey-belépésnél a passkey maga a második tényező**, ott nincs TOTP-kihívás (lásd „Hatókör és elfogadott kivételek”).
5. **Kikapcsolás** (`DELETE /user/two-factor-authentication`, jelszó-megerősítéssel): minden `two_factor_*` mező törlődik. Ha a szerepkör megköveteli, a következő kérésnél újra be kell állítani.

## Védelmek

| Védelem | Megvalósítás |
|---|---|
| Időablak | `config/two-factor.php` `window` (env `TWO_FACTOR_WINDOW`, alap `1`): az előző és a következő 30 másodperces szelet is érvényes; `0`: csak a jelenlegi |
| Újrafelhasználás | `users.two_factor_last_used_step`: a legutóbb elfogadott időszelet; csak nála **újabb** szelet fogadható el. A csere feltételes `UPDATE`, ezért párhuzamos kérésnél is csak egy nyer. Felhasználónként külön (két felhasználó azonos kódja nem zavarja egymást) |
| Kódpróbálkozások | útvonalszintű `throttle:two-factor` (5/perc a belépési munkamenetre) **és** felhasználónkénti zár: `lockout.max_attempts` (alap 10, env `TWO_FACTOR_LOCKOUT_ATTEMPTS`) hibás kód után `lockout.decay_seconds` (alap 900, env `TWO_FACTOR_LOCKOUT_SECONDS`) másodpercre minden kód (TOTP, helyreállító, megerősítés) tiltott, új munkamenettel is; sikeres kód nullázza |
| Helyreállító kódok | 8 db, `Xxxxxxxxxx-Xxxxxxxxxx` (két 10 karakteres véletlen rész); tárolás: **SHA-256 hash** a `users.two_factor_recovery_codes` titkosított JSON-jában (`{"version":2,"hashes":[…]}`); a nyers kód csak a létrehozás válaszában látszik, egyszer (Inertia flash, a következő válaszig él). Használatkor törlődik (zárolt sor, tranzakció); új sorozat az összes régit érvényteleníti. Olvasó végpont nincs (`GET /user/two-factor-recovery-codes` → 410) |
| Régi formátum | a korábbi (v1, titkosított nyers) kódokat a rendszer nem fogadja el; élesítés előtt nincs ilyen adat, fejlesztői adatbázisban az új sorozat létrehozása kell |
| Titok-hossz | `secret_length` (alap 32) |

## Kötelezővé tétel és szabályok

- **Tulajdonos (`owner`): mindig kötelező** (a kiválasztott bérlőben); ez a konfigurációval nem kapcsolható ki. További szerepkörök: env `TWO_FACTOR_REQUIRED_ROLES` (vesszővel elválasztott rendszer-szerepkulcsok, alap `owner`; pl. `owner,manager`). A „Vezető” (`manager`) a bérlői rendszergazda-szint. Ismeretlen név figyelmen kívül marad. A `RequireTwoFactor` middleware a `web` csoportban: megerősített 2FA nélkül csak a biztonsági oldal, a 2FA-beállítás, jelszó-megerősítés, e-mail-megerősítés, nyelvváltás, bérlőválasztás és kilépés érhető el (HTML: átirányítás a `security.edit`-re, JSON: 403). A szabály a `Contracts\Authorization\TwoFactorRequirement` szerződésen át érhető el.
- A **platform adminok** (`/admin`) külön, mindig 2FA-t igényelnek (`platform.2fa`).
- **Mindenki csak a saját** beállítását kezeli: minden 2FA-végpont a bejelentkezett felhasználón dolgozik, azonosítót nem fogad el (teszt: `test_a_user_only_ever_reaches_their_own_enrollment`).
- **Visszaállítás Tulajdonos/Vezető által** (elveszett eszköz és helyreállító kódok): `POST /app/members/{member}/two-factor/reset` (`core.members.manage`, jelszó-megerősítéssel; csak aktív tagra, saját magára nem, és csak olyan tagra, akit a hívó a szerep-szabályok szerint kezelhet: Tulajdonost csak Tulajdonos). Törli a titkot, a kódokat és az időszeletet; a tag következő belépése 2FA nélküli (ha a szerepköre megköveteli, a beállításra irányít). A tagok listája mutatja, kinél van bekapcsolva a 2FA.
- **A visszaállítás határa (több-bérlős fiók).** A `users` fiók bérlőkön átnyúló, ezért a visszaállítás egy bérlőből csak akkor engedett, ha a tagnak ez az **egyetlen aktív tagsága**, **nem Tulajdonos másik munkaterületen** (felfüggesztett tagságban sem), és **nem platform admin** (`PlatformAdministration`). Egyébként 403 (`two_factor_self_service`), a tagok listáján a gomb nem jelenik meg, és a tag önkiszolgáló úton áll helyre: helyreállító kóddal lép be, majd újraállítja a 2FA-t; ha a kódjai is elvesztek, az ügyfélszolgálat (platform üzemeltető) azonosítás után végzi kézzel. Ok: egy bérlői Vezető ne gyengíthesse egy másik bérlő Tulajdonosának vagy a platform adminnak a fiókját. Minden sikeres visszaállításról e-mail megy az érintett tagnak (`TwoFactorResetMail`, a tag nyelvén; a küldési hiba nem akadályozza a visszaállítást, jelentésbe kerül). Teszt: `MemberTwoFactorResetTest`.

## Hatókör és elfogadott kivételek

- **Passkey-belépés (tulajdonosi tudomásulvételre).** A `laravel/passkeys-server` `POST /passkeys/login` végpontja a passkey ellenőrzése után közvetlenül belépteti a felhasználót, a TOTP-kihívás nélkül; ez a csomag viselkedése, ebben a változásban nem módosult. Döntés: a passkey önmagában erős, többtényezős hitelesítés (birtoklás + biometria vagy PIN), ezért **jelszó után TOTP; passkey-belépésnél a passkey maga a második tényező**. A szabályt a `tests/Feature/Security/TwoFactor/PasskeyLoginTest.php` rögzíti (passkey-belépés 2FA-s fióknál kihívás nélkül, jelszavas belépés ugyanannál a fióknál kihívással). A `RequireTwoFactor` a passkey-gyel belépett, de 2FA nélküli, kötelező szerepkörű felhasználóra is érvényes.
- **POS/kassza eszköz-token út.** A párosított POS-eszköz `Authorization: Bearer` tokenes API-hívásai (`/api/v1/pos/*`) nem esnek a `RequireTwoFactor` alá (az a `web` csoport middleware-e, az API-nak nincs munkamenete). Az eszköz delegált hitelesítő: a párosítókódot bejelentkezett felhasználó hozza létre a webes felületen (`/app/pos/devices`, 2FA-követelménnyel), a token az eszközhöz kötött, tenant- és telephelyhatáros, visszavonható ([`../modules/Pos/details.md`](../modules/Pos/details.md)).
- **Az utolsó Tulajdonos kizáródása.** Ha a Tulajdonos elveszíti az eszközét és a helyreállító kódjait, nincs önkiszolgáló út: a tagok visszaállítását Tulajdonos vagy Vezető végzi, de saját magát senki, az utolsó Tulajdonost így más tag sem tudja. Ez a helyzet a platform-adminhoz tartozik; a platform-admin visszaállító felület a 2.3 mérföldkőig nincs meg, addig a feloldás tulajdonosi (üzemeltetői) döntés és kézi művelet.
- **A visszaállítás és a meglévő munkamenetek.** A tag 2FA-visszaállítása törli a `remember_token`-t, de a tag már bejelentkezett munkamenetei nem szűnnek meg azonnal: lejáratukig élnek (`SESSION_LIFETIME`, alap 120 perc). Éles környezetben a munkamenet-tár Redis, amely felhasználónként nem listázható, és az `AuthenticateSession` csak jelszóváltozásra érvénytelenít; erre új munkamenet-infrastruktúrát nem építettünk.

## Onboarding

- **Regisztráció** (új Tulajdonos): e-mail-megerősítés után a `/app` a `security.edit` oldalra irányít, ahol a beállítás **magától indul** (titok, QR-kód ablak), jelszó-megerősítés után.
- **Meghívott tag**: a minden `/app` oldalon látható sáv (`TwoFactorBanner`) a `security.edit?setup=1` oldalra vezet, ahol szintén magától indul a beállítás. Ha a szerepkör megköveteli, a sáv ezt jelzi, és a middleware amúgy is a beállításra irányít.
- Az Inertia megosztott `twoFactor` prop: `{enabled, required, setupUrl}` (bejelentkezés nélkül `null`).

## Auditnapló

Titok és kód nélkül ([`../audit.md`](../audit.md)): `auth.two_factor.enrollment_started`, `.enabled`, `.disabled`, `.recovery_codes_regenerated`, `.recovery_code_used` (`remaining`), `.failed`, `.locked_out` (`stage`, `retry_after_seconds`), `.reset` (bérlői, a tag visszaállítása; aktor: a visszaállító).

## Üzemeltetés

- Az `APP_KEY` elvesztése/forgatása a titkot olvashatatlanná teszi ([`../app-key-rotation.md`](../app-key-rotation.md)); a helyreállító kódok hash-ei ettől függetlenek, de titkosított burokban vannak.
- A QR-kód kibocsátója az `APP_NAME` (élesben: `Vendolum`). Változtatása nem érinti a már beállított fiókokat, de az alkalmazásban látható névkülönbséget okoz.
- Az egyszer mutatott kódok a munkamenet-tárolóban élnek a következő válaszig (Inertia flash); éles környezetben Redis munkamenet, a kódok nem kerülnek naplóba.
- Új composer/npm függőség nincs: a `pragmarx/google2fa` és a `bacon/bacon-qr-code` a Fortify függősége.

## Tesztek

`tests/Unit/Security/TwoFactor` (ellenőrző: ablak, újrafelhasználás, párhuzamosság; helyreállító kódok), `tests/Feature/Security/TwoFactor` (beállítás, megerősítés, zár, mások fiókja, audit, belépés), `tests/Feature/Security/TwoFactor/PasskeyLoginTest` (passkey = második tényező), `modules/Core/tests/Authorization/TwoFactorRequirementTest`, `MemberTwoFactorResetTest`, `OwnerTwoFactorTest`.

## Nincs kipróbálva

Valódi jelszókezelő/hitelesítő alkalmazás beolvasása a QR-kódról, a böngészős beállító ablak és a helyreállító-kód ablak (a Vue komponensek típusellenőrzöttek, de nem futottak böngészőben), többcsomópontos Redis-zár a `RateLimiter`-en, éles `APP_NAME`-mel a kibocsátó megjelenése.
