# Titok-leltár

Állapot: 2026-12-12. Melyik titok hol van, ki fér hozzá, mi történik az elvesztésekor vagy kiszivárgásakor, és hogyan állítható helyre. **Titok értéke nem szerepel a lapon és nem is kerülhet ide**; a lap a helyét és a kezelésének szabályait írja le. A leltár a kódból, a telepítő- és mentőeszközökből és az üzemeltetési dokumentációból készült; **valódi VPS-en, valódi tárolókon és jelszókezelőben nincs ellenőrizve**, a „Tulajdonos tölti ki” mezők a Tulajdonosnál vannak. Kulcsőrzési döntés: [`owner-decisions.md`](owner-decisions.md) D2; az `APP_KEY` forgatása: [`../app-key-rotation.md`](../app-key-rotation.md).

**Általános szabályok:** a titok nem kerül a tárba, a naplóba, a PR-be, a jelentésbe vagy a chatbe; a fájlok `0600` módúak; a kulcsot a Tulajdonos adja át a telepítéskor (kérés: nem chaten); a jelszókezelő a Tulajdonosé, 2FA-val (D2). A **második kulcsőrző**, a nyomtatott vagy hordozható másolat másik helyen és a mentés offline kulcsának külön tárolása **nincs eldöntve** (D2, nyitott).

## 1. Az alkalmazás titkai (`/etc/fountaintrade/app.env`, `0600`; a `ft-bootstrap secrets` állítja elő a generálhatókat)

| Titok | Mire való | Elvesztés vagy csere hatása | Helyreállítás, forgatás |
|---|---|---|---|
| `APP_KEY` | a bérlői titkok (NAV, számlázó-kulcsok), a 2FA és az aláírt linkek titkosítása | **nincs a mentésben**; nélküle a titkosított adat olvashatatlan, a Tulajdonosok 2FA-ból kizáródhatnak | **csak a jelszókezelő másolatából**; a kulcs-történet (melyik kulcs mikortól) naprakész; forgatás: `APP_PREVIOUS_KEYS`, [`../app-key-rotation.md`](../app-key-rotation.md) |
| `PASSKEYS_USER_HANDLE_SECRET` | a passkey felhasználói azonosítók | csere: a regisztrált passkey-ek nem működnek | az első éles telepítéskor **rögzíteni**, és az `APP_KEY` forgatásától függetlenül tartani |
| `BILLING_IDENTITY_KEY` | a próba egyszeri használatának kulcsos hash-e | csere vagy hiány: a próba nem indul (fail closed), a korábbi próba-bejegyzések nem egyeznek | **nem forgatható** a próba-adat elvesztése nélkül; őrzés kötelező |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD` | az adatbázis és a Redis | az alkalmazás nem indul; a mentés a root jelszót használja | csak a gépen élő titok; új gépen újragenerálható, de az adatbázis jelszava a meglévő adatkötettel egyeznie kell |
| `HEALTH_TOKEN` | a `/health/*` végpontok védelme | a figyelés nem fér hozzá | újragenerálható, a figyelő konfigurációjával együtt |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_BUCKET`, `AWS_ENDPOINT`, `AWS_DEFAULT_REGION` | az **alkalmazás-fájlok** vödre (számla-PDF, kép, import) | a fájlok nem érhetők el; a próba (`ft:preflight` `app-files-*`) hibázik | a szolgáltatónál új kulcspár; **külön a mentés kulcsától**: `app-storage-runbook.md` (a #209-es PR) |
| `AWS_TARGET_*` | csak migráció alatt | – | a migráció végén törlendő |
| `PLATFORM_ADMINS` | a platform-adminok e-mail-címei | nem titok, de a hozzáférést adja | az `app.env`-ben |
| `UPDATE_REQUEST_SIGNING_KEY` | az admin felületi frissítési kérések aláírása (titkos kulcs) | kulcs nélkül az egykattintásos frissítés kikapcsolva; az `ft-deploy` parancssorból működik | új pár: `ft:updates:keygen`, a nyilvános rész az `/etc/fountaintrade/update-request.pub` (`0644`, nem titok) |
| `MAIL_PASSWORD` vagy `RESEND_API_KEY` | a rendszerlevelek | a regisztráció, a meghívó és a jelszó-visszaállítás nem küld levelet | a szolgáltatónál új kulcs: [`email.md`](email.md) |
| `RESEND_WEBHOOK_SECRET` (`whsec_...`) | a Resend kézbesítési eseményeinek (webhook) aláírás-ellenőrzése | a követett levelek (pl. a számla e-mail-kézbesítése) állapota nem frissül; a levélküldés nem érintett; hiányában a végpont 503-at ad | a Resend felületén (Webhooks) új aláíró titok, az `app.env`-be; a régi titokkal aláírt események elutasítva: [`email.md`](email.md) |
| `STRIPE_SECRET_KEY`, `BILLING_WEBHOOK_SECRETS` | fizetési szolgáltató (a pilotban `BILLING_MODE=test` vagy a checkout flag ki) | a fizetés és a webhook nem működik | a szolgáltatónál új kulcs; teszt- és éles kulcs nem keverhető (`ft:preflight` `billing-stripe-key`): [`billing-payments-runbook.md`](billing-payments-runbook.md) |
| a bérlők NAV-kulcsai (technikai felhasználó, jelszó, aláíró- és cserekulcs) | a bérlő saját NAV-adatszolgáltatása | az **adatbázisban**, az `APP_KEY`-jel titkosítva (nem környezeti változó); naplóba, válaszba és auditba érték nélkül kerülnek | az `APP_KEY` elvesztése: a kulcsok nem olvashatók, a bérlőnek újra meg kell adnia; kompromittálás: [`own-invoicer-runbook.md`](own-invoicer-runbook.md) 5. pont |
| `NAV_LOGIN`, `NAV_PASSWORD`, `NAV_SIGNING_KEY`, `NAV_TAX_NUMBER` | a platform NAV-lekérdezése (regisztrációs adószám-kitöltés); a bérlők saját NAV-kulcsai **az adatbázisban**, az `APP_KEY`-jel titkosítva | az adószám-lekérdezés nem működik (a kézi kitöltés igen) | a NAV felületén új technikai felhasználó |
| `AI_PRIMARY_API_KEY`, `AI_LOCAL_API_KEY` (és a hozzájuk tartozó `AI_PRIMARY_BASE_URL`, `AI_PRIMARY_MODEL`, `AI_LOCAL_BASE_URL`, `AI_LOCAL_MODEL`) | az AI modell-réteg élő adapterei (hosted API, illetve másik gépen futó, `openai_compatible` formátumú helyi modell); csak az `ai.live-model` platformflag bekapcsolása után használja őket az alkalmazás; a kulcs platformszintű, bérlői saját kulcs nincs | a modellhívás `ModelProviderFailed` (`unauthorized`) hibát ad, az elemzés magyarázat nélkül marad, a többi funkció nem érintett | a szolgáltatónál új kulcs, az `app.env` frissítése és a konfiguráció újratöltése; a kulcs a naplóba, az auditba és a hibaüzenetbe nem kerül ([`docs/modules/Ai/details.md`](../modules/Ai/details.md), „Modell-réteg”) |
| `ERROR_REPORTING_DSN` | a hibafigyelő | a hibafigyelés kikapcsol | [`error-reporting.md`](error-reporting.md) |
| `ALLEGRO_CLIENT_ID`, `ALLEGRO_CLIENT_SECRET` (`ALLEGRO_USER_AGENT`, `ALLEGRO_ENVIRONMENT`) | a platform Allegro-alkalmazása: a bérlők hozzáférési tokenjének frissítése (`channels-allegro`); a `User-Agent` a regisztrált alkalmazásnévvel egyezik, az `ALLEGRO_ENVIRONMENT=sandbox` az Allegro tesztkörnyezetére vált | nincs kulcs vagy `User-Agent`: az Allegro-hívások és a tokenfrissítés leállnak (a kapcsolat nem működik, más funkció nem érintett); a bérlők tokenjei az adatbázisban, az `APP_KEY`-jel titkosítva | az Allegro fejlesztői portálján új kulcs (a régi visszavonható); a Tulajdonos adja át, chatben nem; a kulcsot legalább 90 naponta használni kell, harmadik félnek nem adható ([`details.md`](../modules/ChannelsAllegro/details.md)) |

## 2. A mentés titkai (`/etc/fountaintrade/`)

| Titok | Fájl | Elvesztés hatása | Szabály |
|---|---|---|---|
| a külső hely kulcspárja | `backup.env` (`FT_BACKUP_S3_*`, `0600`) | nincs új mentés | **más vödör és más kulcs, mint az alkalmazás-fájloké**; az `ft-backup` megtagadja az egyezőt (`app-storage-runbook.md` (a #209-es PR) 6. pont); ha a szolgáltató kulcsa a projekt minden vödrére érvényes, külön projektben |
| a titkosítás **visszafejtő** kulcsa | `backup-identity.txt` (age identity) | **a mentés nem fejthető vissza: adatvesztés** | **a gépen kívül, offline is megvan**, és **nem ugyanabban a tárban, mint az `APP_KEY`** (D2 ajánlás, nyitott); havi próba: [`routine.md`](routine.md) 3. pont |
| a titkosítás nyilvános kulcsa | `backup-recipients.txt` | – (nem titok) | a visszafejtő kulcsból származtatott |
| az aláírókulcs | `backup-signing.key` (titkos), `backup-signing.key.pub` | hamis vagy ellenőrizhetetlen mentés-manifest | őrzés az identity-vel azonos szinten |

## 3. A gazdagép és a kiadás titkai

| Titok | Hol | Hatás | Szabály |
|---|---|---|---|
| a GitHub Releases olvasó token | `FT_GITHUB_TOKEN_FILE` (`/etc/fountaintrade/github-releases.token`, `0600`) | a frissítés-ellenőrzés nem fér hozzá a kiadásokhoz | **csak olvasási jogú, lejáró token** (D14); lejárat-emlékeztető a naptárban |
| GHCR (registry) bejelentkezés | `docker login ghcr.io` a gépen | az image-ek nem húzhatók | olvasási jogú, lejáró token (D14) |
| TLS magánkulcsok | `FT_TLS_DIR` (`/var/lib/fountaintrade/tls`), `ft-tls` | a tanúsítvány megújítása és a HTTPS | a tárban nincs; a kulcs a gépen él, megújításkor új készül |
| SSH-hozzáférés a VPS-hez | a Tulajdonos és az üzemeltető gépén | belépés a gépre | kulcsalapú, jelszó nélkül; a kulcsok listája a Tulajdonosnál (**ellenőrizendő a gépen**) |

## 4. A figyelés titkai

| Titok | Fájl | Szabály |
|---|---|---|
| a szívverés ping-címe | `FT_MONITOR_PING_URL_FILE` (`0600`) | az URL titok (a címet ismerő hamis pinget küldhet); nem a parancssorba kerül: [`heartbeat.md`](heartbeat.md) |
| a riasztási webhook-cím | `FT_ALERT_WEBHOOK_URL_FILE` (`/etc/fountaintrade/alert-webhook.url`, `0600`) | az URL titok |

## 5. Fiókok (nem a gépen)

A következő fiókok jelszava és 2FA-ja a Tulajdonos jelszókezelőjében van; **a fiókok listája, az e-mail-címek és a második hozzáférő a Tulajdonos tölti ki** (nem a tárba): a domain és DNS (Cloudflare, D12), a VPS-szolgáltató, az alkalmazás-fájlok tárhelye (Hetzner, később Hostman/AWS), a mentési tárhely, a levelező (Resend vagy SMTP), a fizetési szolgáltató (Stripe), a GitHub (a tár, a registry, a CI), a szívverés- és riasztási szolgáltató.

## 6. Kompromittálás esetén (első lépések)

1. Az érintett titkot **azonnal** cseréld a szolgáltatónál (a kulcs/token visszavonása), mielőtt a vizsgálatot kezded.
2. Az új értéket az `app.env`-be (vagy a megfelelő fájlba) írd, és a konténereket indítsd újra / új kiadás; a `ft:preflight` fusson.
3. Ha az `APP_KEY` vagy a mentés visszafejtő kulcsa érintett: [`../app-key-rotation.md`](../app-key-rotation.md) 8. pont, és a mentések kulcsának cseréje ([`../backup.md`](../backup.md)); **ezek a lépések valódi gépen nincsenek kipróbálva**.
4. A bérlőket az adatvédelmi szabály szerint értesíteni kell, ha személyes adat érintett (a Tulajdonos és a jogi átnézés döntése, D5).
5. Az esemény dátuma, oka és a csere jegyzőkönyvbe: [`go-live-runbook.md`](go-live-runbook.md) „Jegyzőkönyv”.

## 7. Ami nincs eldöntve

A második kulcsőrző személye; a nyomtatott vagy hordozható másolat helye; a mentés offline kulcsának külön tárolása (D2). A leltár **egy példánya a Tulajdonos jelszókezelőjében** legyen (a titkok **helyével és állapotával**, értékek nélkül), mert ha a gép elvész, ez a lap sem mutatja meg, hol a másolat.
