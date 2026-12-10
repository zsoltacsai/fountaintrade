# Levélküldés Resend API-val (telepítés és hibakezelés)

Állapot: 2026-12-10. A rendszerlevelek (e-mail-megerősítés, jelszó-visszaállítás, meghívó, értesítések, nyugta) a **Resend** tranzakciós API-ján át mennek ki, ha `MAIL_MAILER=resend`. A döntés: [`owner-decisions.md`](owner-decisions.md) D3 (SMTP vagy Resend; a kulcsot a Tulajdonos adja át telepítéskor). **Valódi Resend-fiókkal, valódi domainnel és élesben a küldés nincs kipróbálva**: a tesztek `Http::fake`-kel futnak, külső szolgáltatót a CI nem hív.

## Hogyan működik

- A szállító a Laravel saját HTTP kliensével hívja a `POST https://api.resend.com/emails` végpontot (`app/Mail/Resend/`); **nincs új Composer-függőség**, a `resend/resend-php` csomag nem kell. A `MAIL_MAILER=resend` a `config/mail.php` meglévő `resend` levelezőjét használja; a megszokott `Mail::send`, `Mailable` és `Notification` változtatás nélkül működik.
- Beállítás (környezeti változók, `config/services.php` `resend`):

| Változó | Jelentés | Alapérték |
|---|---|---|
| `MAIL_MAILER` | éles környezetben `resend` | `smtp` (`compose.prod.yaml`); helyben és tesztben `log` vagy `array` marad |
| `RESEND_API_KEY` | a Resend API-kulcsa (`re_...`); **titok** | üres |
| `MAIL_FROM_ADDRESS` | a feladó címe, a Resendben igazolt domainről (ajánlás: `noreply@vendolum.com`) | üres |
| `MAIL_FROM_NAME` | a feladó neve | `Vendolum` |
| `RESEND_TIMEOUT`, `RESEND_CONNECT_TIMEOUT` | a kérés és a kapcsolódás időkorlátja másodpercben | `10`, `5` |
| `RESEND_BASE_URL` | az API címe (csak próbához, `https` kell) | `https://api.resend.com` |

- **A küldés hibája nem töri a kérést.** Ha a Resend nem érhető el, időtúllépés van, vagy hibát ad (4xx, 5xx), a szállító nem dob kivételt a felhasználó kérésében: a levelet a `mail` sorba teszi (`SendResendMessage`), és figyelmeztetést naplóz. A munkafolyamat a `mail` sor workerén újrapróbálkozik **6 kísérletig**, a kísérletek között 30 mp, 2 perc, 10 perc, 30 perc és 1 óra várakozással (összesen kb. 1 óra 42 perc). Az újrapróbálás minden kísérletnél ugyanazt az `Idempotency-Key` fejlécet küldi, ezért ha az első kísérlet valójában célba ért, a Resend nem küldi ki kétszer.
- **Tartós hiba** (a kulcs érvénytelen vagy hiányzik, a domain nincs igazolva, érvénytelen címzett: 4xx a 408, 409, 429 kivételével) azonnal véglegesen elbukik, és a `failed_jobs` táblába kerül; újrapróbálás csak átmeneti hibára (408, 409, 429, 5xx, időtúllépés, hálózati hiba) van.
- Az egyetlen eset, amikor a levél **elvész**: a sor sem érhető el (Redis leállt) a hibás küldés pillanatában; ezt az `Resend delivery could not be queued, the message is lost.` naplósor jelzi.
- **A kulcs soha nem kerül ki**: sem a naplóba, sem a kivételüzenetbe, sem a `failed_jobs` rekordba (az API-hibaüzenetből a kulcs `[REDACTED]`-re cserélődik, ha a szolgáltató visszhangozná), sem a preflight kimenetébe. A `failed_jobs` rekord viszont **a levelet magát tartalmazza** (címzett, szöveg, meghívó- vagy megerősítő hivatkozás): kezeld bizalmasként, a hiba elhárítása után töröld (`queue:flush` vagy `queue:forget <azonosító>`).

## Telepítés lépésről lépésre

1. **Resend-fiók és domain.** A Tulajdonos a Resend felületén (Domains → Add Domain) felveszi a feladó-domaint (ajánlás: `vendolum.com`, EU-régió). A felület megmutatja a beállítandó DNS-rekordokat; a pontos nevet és értéket **onnan kell másolni**, ez a lap nem rögzíti őket.
2. **DNS a Cloudflare-ben** ([`owner-decisions.md`](owner-decisions.md) D12: DNS only). A Resend tipikusan ezt kéri: SPF (TXT, a küldő aldomainen), a visszapattanás-kezeléshez egy MX rekord ugyanott, DKIM (TXT, `resend._domainkey`). Mindegyik rekord **„DNS only” (szürke felhő, proxy nélkül)** legyen, ahogy a D12 rögzíti. Ezen kívül: DMARC TXT a `_dmarc.vendolum.com`-on, kezdetben `v=DMARC1; p=none; rua=mailto:<a Tulajdonos címe>`; a `p=none` szigorítása (`quarantine`, majd `reject`) a próbalevelek és a jelentések átnézése után. A Resend felületén a domain állapota **Verified** legyen, mielőtt tovább lépsz.
3. **API-kulcs.** A Resendben (API Keys) a Tulajdonos olyan kulcsot hoz létre, amelynek **csak küldési** (`Sending access`) joga van és csak erre a domainre szól. A kulcsot a Tulajdonos közvetlenül a szerveren, a `/etc/fountaintrade/app.env` fájlba (`0600`) írja; **chatben, jegyzőkönyvben, a tárban vagy képernyőképen nem szerepelhet**:
   ```
   MAIL_MAILER=resend
   RESEND_API_KEY=re_...
   MAIL_FROM_ADDRESS=noreply@vendolum.com
   MAIL_FROM_NAME=Vendolum
   ```
4. **Ellenőrzés a telepítés előtt**: `ft-bootstrap check-env`, majd az új kiadás indítása után az aktív színen `php artisan ft:preflight` ([`preflight.md`](preflight.md)): a `mail-mailer`, `mail-resend-key`, `mail-resend-key-format`, `mail-resend-endpoint`, `mail-resend-from-domain` és `mail-from` ellenőrzésnek `OK`-nak kell lennie. A parancs a kulcsot nem írja ki, külső szolgáltatót nem hív.
5. **Próbalevél** (a `<szín>` és a compose-hívás alakja a [`routine.md`](routine.md) 5. pontjában; **nincs kipróbálva**):
   ```
   docker compose -p fountaintrade -f compose.prod.yaml --env-file /etc/fountaintrade/app.env exec -T app-<szín> php artisan tinker --execute 'Mail::raw("Vendolum proba", fn ($m) => $m->to("<a Tulajdonos címe>")->subject("Vendolum próbalevél"));'
   ```
   Ezután a `mail` sor workere dolgozza fel, ha a küldés hibás volt; sikeres küldésnél a levél azonnal megy. Ellenőrizd: megérkezett-e (nem a levélszemétbe), a fejléc `Authentication-Results` mutat-e `spf=pass`, `dkim=pass`, `dmarc=pass` értéket.
6. **Végpontok közti próba** az első bérlő előtt: új fiók regisztrálása (megerősítő levél), jelszó-visszaállítás, egy bérlői meghívó. Sikeres, ha mindhárom levél megérkezik, és a hivatkozásuk működik.

## Runbook: ha a levélküldés hibás

**Észlelés:** a felhasználó nem kap megerősítő vagy meghívó levelet; a `ft:preflight` `mail-resend-*` ellenőrzése `FAIL`; a `failed_jobs` táblában `App\Mail\Resend\SendResendMessage` rekordok jelennek meg; a naplóban `Resend delivery failed`, `Resend delivery attempt failed` vagy `Resend delivery abandoned` sor van.

Naplóból a státusz és az ok (a levélről és a kulcsról semmi nincs benne):

```
docker compose ... exec -T app-<szín> sh -c 'grep -h "Resend delivery" storage/logs/*.log | tail -20'
docker compose ... exec -T app-<szín> php artisan queue:failed
```

| Jel (naplóban `status`, `reason`) | Jelentés | Teendő |
|---|---|---|
| `RESEND_API_KEY is not configured` (nincs HTTP-hívás) | a kulcs hiányzik vagy üres | a kulcs beállítása az `app.env`-ben, a kiadás újraindítása; a `failed_jobs` rekordok utána újraindíthatók |
| `401` (érvénytelen vagy hiányzó kulcs) | a kulcs érvénytelen, visszavont vagy a joga nem elég | új kulcs a Resendben, csere az `app.env`-ben, újraindítás; a régi kulcsot vond vissza |
| `403` | a `MAIL_FROM_ADDRESS` domainje a Resendben nem `Verified`, vagy a kulcs joga korlátozott | a DNS-rekordok ellenőrzése (Cloudflare: DNS only), a domain újraellenőrzése a Resendben; `resend.dev` feladóval csak a fiók tulajdonosának lehet küldeni |
| `422` | érvénytelen feladó vagy címzett | a `MAIL_FROM_ADDRESS` formája; egy címzett hibás címe csak az adott levelet érinti: töröld a `failed_jobs` rekordot |
| `429` | a Resend díjkorlátja | magától helyreáll (a sor visszalép); ha tartós, csökkentsd a `QUEUE_FAIRNESS_MAIL_PER_MINUTE` értékét |
| `5xx`, időtúllépés, `could not be reached` | a Resend kimaradása vagy hálózati hiba | a Resend állapotoldalának nézése; a levelek 1 óra 42 percig magukat újrapróbálják; hosszabb kimaradás után: `php artisan queue:retry all` |

**Helyreállítás:**

1. A hiba okát hárítsd el (kulcs, domain, DNS), a `ft:preflight` legyen zöld.
2. A megbukott levelek újraindítása: `docker compose ... exec -T app-<szín> php artisan queue:retry all` (vagy egy azonosítóval). Figyelem: néhány óránál régebbi megerősítő vagy meghívó hivatkozás addigra lejárhat; ilyenkor a felhasználó új levelet kér (újraküldés a felületen).
3. A `failed_jobs` rekordok, ha már nem kellenek, törlendők (`queue:flush`), mert levéltartalmat hordoznak.

**Kimaradás a Resendnél, ami órákig tart:** a regisztráció, a belépés és a jelszó-visszaállítás levél nélkül nem teljesíthető. Tartalék: a Resend SMTP-végpontján át küldeni (`MAIL_MAILER=smtp`, `MAIL_HOST=smtp.resend.com`, `MAIL_PORT=587`, `MAIL_USERNAME=resend`, `MAIL_PASSWORD=<az API-kulcs>`), ami ugyanattól a szolgáltatótól függ, ezért csak a HTTP API külön kimaradásánál segít; vagy másik SMTP-szolgáltató ([`owner-decisions.md`](owner-decisions.md) D3). A váltás kiadás nélkül, a környezeti fájl átírásával és a konténer újraindításával megy; a tartalék-SMTP-úton a küldés a kérésben szinkron, és hibájára a kérés hibát kap. **A tartalék út nincs kipróbálva.**

**A kulcs kiszivárgott vagy kicserélendő:** a Resendben új kulcs létrehozása, csere az `app.env`-ben, újraindítás, `ft:preflight`, próbalevél; végül a régi kulcs visszavonása a Resendben. A kulcsot jelentésbe, hibajegybe vagy chatbe ne másold.

## Amit nem fed le

- A Resend **kézbesítési eseményei** (visszapattanás, panasz, kézbesítve) nincsenek feldolgozva: a rendszer nem tudja, hogy a levelet a címzett szervere elfogadta-e. A Resend felületén (Emails, Logs) látszik.
- Per-bérlő feladó (saját domain) nincs: minden levél a platform feladó-címéről megy.
- A küldési korlátot (kvótát) a Resend csomagja adja; a rendszer nem figyeli.
