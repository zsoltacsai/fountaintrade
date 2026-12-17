# Levélküldés Resend API-val (telepítés és hibakezelés)

Állapot: 2026-12-10. A rendszerlevelek (e-mail-megerősítés, jelszó-visszaállítás, meghívó, értesítések, blokk) a **Resend** tranzakciós API-ján át mennek ki, ha `MAIL_MAILER=resend`. A döntés: [`owner-decisions.md`](owner-decisions.md) D3 (SMTP vagy Resend; a kulcsot a Tulajdonos adja át telepítéskor). **Valódi Resend-fiókkal, valódi domainnel és élesben a küldés nincs kipróbálva**: a tesztek `Http::fake`-kel futnak, külső szolgáltatót a CI nem hív.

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
4. **Ellenőrzés a telepítés előtt**: `ft-bootstrap check-env`, majd az új kiadás indítása után az aktív színen `php artisan ft:preflight` ([`preflight.md`](preflight.md)): a `mail-mailer`, `mail-resend-key`, `mail-resend-key-format`, `mail-resend-endpoint`, `mail-resend-from-domain` és `mail-from` ellenőrzésnek `OK`-nak kell lennie (a `mail-resend-key-format` csak `WARN`-t ad, ezért azt a sima futás nem jelzi hibának: a figyelmeztetésekhez a `php artisan ft:preflight --strict` kell; üres kulcsnál a formátum-ellenőrzés nem fut, a `mail-resend-key` már `FAIL`). A `mail-from` `FAIL`, ha a feladó a keretrendszer alapértéke (`hello@example.com`) vagy bármely `example.*` domain. A parancs a kulcsot nem írja ki, külső szolgáltatót nem hív.
5. **A feladó-név formája (első éles kulcs-átadáskor, a próbalevél előtt):** a szállító a feladó-nevet idézőjel nélkül küldi (`Vendolum <noreply@vendolum.com>`), ha csak betűt, számot és szóközt tartalmaz, különben idézőjelezve (`"Vendolum, Inc." <...>`). Ez a forma **élesben nem kipróbált**: a kulcs átadása után, az első próbalevél előtt egyetlen `curl`-lel ellenőrizendő (a kulcs a környezetből jön, nem kerül a parancssorba vagy a naplóba):
   ```
   curl -sS -X POST https://api.resend.com/emails -H "Authorization: Bearer $RESEND_API_KEY" -H 'Content-Type: application/json' -d '{"from":"Vendolum <noreply@vendolum.com>","to":["<a Tulajdonos címe>"],"subject":"Resend probe","text":"probe"}'
   ```
   A válasz `{"id":"..."}` legyen; hiba esetén a `name` és a `message` mező megmondja az okot.
6. **Próbalevél** (a `<szín>` és a compose-hívás alakja a [`routine.md`](routine.md) 5. pontjában; **nincs kipróbálva**):
   ```
   docker compose -p fountaintrade -f compose.prod.yaml --env-file /etc/fountaintrade/app.env exec -T app-<szín> php artisan tinker --execute 'Mail::raw("Vendolum proba", fn ($m) => $m->to("<a Tulajdonos címe>")->subject("Vendolum próbalevél"));'
   ```
   Ezután a `mail` sor workere dolgozza fel, ha a küldés hibás volt; sikeres küldésnél a levél azonnal megy. Ellenőrizd: megérkezett-e (nem a levélszemétbe), a fejléc `Authentication-Results` mutat-e `spf=pass`, `dkim=pass`, `dmarc=pass` értéket.
7. **Végpontok közti próba** az első bérlő előtt: új fiók regisztrálása (megerősítő levél), jelszó-visszaállítás, egy bérlői meghívó. Sikeres, ha mindhárom levél megérkezik, és a hivatkozásuk működik.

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
| `409` | átmeneti ütközés (azonos `Idempotency-Key` egyidejű kérése), újrapróbálható. **A Resend 409 jelentése élesben ellenőrizendő**: ha tartósan jön, nézd meg a válasz `name` és `message` mezőjét a naplóban | a sor visszalép és újrapróbál; tartós 409-nél a Resend dokumentációja szerint vizsgáld az okot |
| `429` | a Resend díjkorlátja | magától helyreáll (a sor visszalép); ha tartós, csökkentsd a `QUEUE_FAIRNESS_MAIL_PER_MINUTE` értékét |
| `5xx`, időtúllépés, `could not be reached` | a Resend kimaradása vagy hálózati hiba | a Resend állapotoldalának nézése; a levelek 1 óra 42 percig magukat újrapróbálják; hosszabb kimaradás után: `php artisan queue:retry all` |

**Helyreállítás:**

1. A hiba okát hárítsd el (kulcs, domain, DNS), a `ft:preflight` legyen zöld.
2. A megbukott levelek újraindítása: `docker compose ... exec -T app-<szín> php artisan queue:retry all` (vagy egy azonosítóval). Figyelem: néhány óránál régebbi megerősítő vagy meghívó hivatkozás addigra lejárhat; ilyenkor a felhasználó új levelet kér (újraküldés a felületen).
3. A `failed_jobs` rekordok, ha már nem kellenek, törlendők (`queue:flush`), mert levéltartalmat hordoznak.

**Kimaradás a Resendnél, ami órákig tart:** a regisztráció, a belépés és a jelszó-visszaállítás levél nélkül nem teljesíthető. Tartalék: a Resend SMTP-végpontján át küldeni (`MAIL_MAILER=smtp`, `MAIL_HOST=smtp.resend.com`, `MAIL_PORT=587`, `MAIL_USERNAME=resend`, `MAIL_PASSWORD=<az API-kulcs>`), ami ugyanattól a szolgáltatótól függ, ezért csak a HTTP API külön kimaradásánál segít; vagy másik SMTP-szolgáltató ([`owner-decisions.md`](owner-decisions.md) D3). A váltás kiadás nélkül, a környezeti fájl átírásával és a konténer újraindításával megy; a tartalék-SMTP-úton a küldés a kérésben szinkron, és hibájára a kérés hibát kap. **A tartalék út nincs kipróbálva.**

**A kulcs kiszivárgott vagy kicserélendő:** a Resendben új kulcs létrehozása, csere az `app.env`-ben, újraindítás, `ft:preflight`, próbalevél; végül a régi kulcs visszavonása a Resendben. A kulcsot jelentésbe, hibajegybe vagy chatbe ne másold.

## Kézbesítési események (webhook, OI14)

Állapot: 2026-12-17. **Valódi Resend-fiókkal nincs kipróbálva**: a tesztek saját aláírású, kézzel készített kérésekkel futnak; a Resend tényleges esemény-alakja, az aláírás-kezelése és az ismétlési ütemezése a kézi próbáig nem igazolt.

- **Mire jó:** a követett levél (`Core\Contracts\Mail\TrackedMailSender`) a Resend `id`-jét visszaadja, és a hivatkozását címkeként (`reference`) elküldi; a Resend a kézbesítés állapotváltozásairól a webhook végpontra (`POST /api/mail/v1/webhooks/resend`) küld eseményt, amely a Core `MailDeliveryStatusChanged` eseményt váltja ki. Az állapotok: `sent`, `delivered`, `delayed`, `bounced`, `complained`, `failed`, `suppressed`; a többi típus (pl. megnyitás, kattintás) naplózva és figyelmen kívül hagyva (a követőkép és a megnyitás-követés ki van kapcsolva). A „kézbesítve” a címzett **szerverének** átvételét jelenti, nem az elolvasást.
- **Beállítás:** `RESEND_WEBHOOK_SECRET` (`whsec_...`, **titok**, az `app.env`-be; nem az API-kulcs). A Resend felületén (Webhooks → Add Webhook): végpont `https://<alkalmazás-címe>/api/mail/v1/webhooks/resend`, események: `email.sent`, `email.delivered`, `email.delivery_delayed`, `email.bounced`, `email.complained`, `email.failed`, `email.suppressed`; az aláíró titkot (Signing Secret) a felület mutatja. Titok nélkül a végpont 503-at ad (a Resend ismétli a kérést), és az `ft:preflight` `mail-resend-webhook-secret` ellenőrzése `WARN`.
- **Védelem:** az aláírás a **nyers törzsre** számolt HMAC-SHA256 (`svix-id`, `svix-timestamp`, `svix-signature` fejléc, `v1,<base64>`, több aláírás megengedett), állandó idejű összehasonlítással; az időbélyeg legfeljebb 5 percre térhet el a szerver óráitól (visszajátszás ellen); a hibás, hiányzó vagy ablakon kívüli kérés 400, esemény és adatbázis-nyom nélkül; a törzs legfeljebb 256 KiB; sebességkorlát: 300 kérés/perc IP-nként. Az eseményazonosító (`svix-id`) egyedi: az ismétlés `duplicate` választ kap és hatástalan. **Hibás tartalom:** ismert eseménytípus (a 7 állapot) érvénytelen adattal (nincs `data` vagy `email_id`) **422**, hogy a Resend újrapróbálja; csak az ismeretlen típus (pl. megnyitás) kap 200 `ignored` választ; nem JSON törzs 400. **Sorrend:** az állapot csak előre mozog (`sent` < `delayed` < `delivered` < `failed`/`suppressed` < `bounced` < `complained`); a későn érkező, alacsonyabb rangú esemény (pl. `delivered` a `bounced` után) `stale` választ kap, tárolódik, de nem vált ki állapotváltozás-eseményt. A végpontnak nincs munkamenete és CSRF-védelme (aláírás védi).
- **Tiltólista:** a véglegesen visszapattant (`Permanent`) cím, a panasz és a szolgáltató által letiltott cím a `core_mail_suppressions` táblába kerül **kulcsos kivonatként** (HMAC-SHA256, az `APP_KEY`-ből származtatott kulccsal; a cím nem tárolódik) (`MailSuppressions::isSuppressed`); az átmeneti visszapattanás nem. **`APP_KEY` forgatásakor** a régi kulcs az `APP_PREVIOUS_KEYS`-ben marad addig, amíg a régi kivonatok relevánsak: az `isSuppressed` azzal is keres; a régi kulcs végleges kivétele után a régi bejegyzések nem egyeznek (a következő visszapattanás újra felveszi őket). A Resend fiókszintű tiltólistája miatt egy cím minden bérlőnél tiltottá válhat; a feloldás a Resend felületén (Suppressions) kérésre történik.
- **Titok kezelése:** a titok nem kerül a naplóba, a válaszba és a preflight kimenetébe; csere: új aláíró titok a Resendben, `app.env`, újraindítás (a csere és az újraindítás között az események 400-at kapnak, a Resend ismétli őket).
- **Kézi próba (a kulcs és a végpont élesítése után, nincs kipróbálva):** a Resend felületén a webhook „Send test event” gombbal küldj `email.delivered` eseményt; a válasz a Resend naplójában `200`, a `core_mail_events` táblában egy sor jelenik meg. Hibás titokkal ugyanez 400-at ad. Követett levélnél (a számla e-mail-kézbesítése az OI15-ben) a levél `reference` címkéjét az eseményben ellenőrizd.
- **Nyitott:** az események táblájának takarítása (megőrzési idő) még nincs; a `Deferred` állapotú (a sorból később kiküldött) levél azonosítóját csak az első esemény hozza.

## Számlalevelek (OI15)

- A számla e-mailes küldése (`invoicing.delivery-email` flag, alapból ki) a követett levélküldőn át megy: a feladó a platform címe a bérlő nevével, a `Reply-To` a bérlő kapcsolattartó címe; a levél a `mail` soron fut. A kézbesítési állapotot a webhook hozza (fenti szakasz); a visszapattant és a panaszt jelentő cím a bérlő tiltólistájára kerül.
- **Hibakeresés:** a kézbesítés állapota a `invoicingmail_deliveries` táblában (`status`, `failure_code`), az események az `invoicingmail_events` táblában; a cím titkosított, a naplóban és az auditban csak kivonat szerepel. `failure_code`: `send_failed` (a küldés előtti hiba a próbák után), `send_unconfirmed` (a küldés közben megszakadt vagy hibát adott a hívás: lehet, hogy a levél kiment, a szolgáltatói esemény átállítja; újraküldés előtt ellenőrizni), `dispatch_expired` (24 óra után sem indult el), `pdf_missing`, `recipient_unavailable`, `suppressed`, illetve a szolgáltatói esemény neve (`bounced`, `complained`, `failed`, `suppressed`).
- **Megőrzés:** 2 év után a `ft:invoicing:prune-deliveries` törli a címet; kézi próba: `--dry-run`. A tiltólista (`invoicingmail_blocks`, csak kivonat) nem évül el. Az `ft:invoicing:reconcile-deliveries` (5 percenként) kezeli a beragadt `queued` és `sending` sorokat; kézi próba: `--dry-run`.
- Nincs kipróbálva valódi Resend-fiókkal.

## Amit nem fed le

- A **rendszerlevelek** kézbesítési állapotát (visszapattanás, panasz, kézbesítve) a rendszer nem követi, mert ezek hivatkozás nélkül mennek (a webhook az eseményt rögzíti és a tiltólistát frissíti, de nincs hova párosítani). A követett küldés (`TrackedMailSender`) az első használója a számla e-mail-kézbesítése lesz; a Resend felületén (Emails, Logs) minden levél látszik.
- Per-bérlő feladó (saját domain) nincs: minden levél a platform feladó-címéről megy.
- A küldési korlátot (kvótát) a Resend csomagja adja; a rendszer nem figyeli.
- **Lassú Resend a szinkron küldésnél:** a meghívó (és minden közvetlenül küldött levél) a kérésben megy ki, ezért egy lassú vagy akadozó Resend a kérést legfeljebb a `RESEND_CONNECT_TIMEOUT` + `RESEND_TIMEOUT` ideig (alapból 5 + 10 mp) tartja fel, mielőtt a levél a sorba kerül. Ha ez zavaró, csökkentsd a `RESEND_TIMEOUT`-ot (pl. 5); a sor feladata hosszabb, 60 mp-es időkorlátot kap.
- **A `failed_jobs` felügyelete:** a megbukott levél teljes tartalma (címzett, hivatkozások) ott marad, amíg valaki törli. Hetente nézd át (`php artisan queue:failed`), a feldolgozott vagy elavult rekordokat töröld (`queue:forget <azonosító>`, vagy `queue:flush`); a go-live ellenőrzőlista levelezés-pontja is ezt kéri.
- **Az újrapróbáló feladat `afterCommit`:** ha egy adatbázis-tranzakción belül dobja be a szállító, csak a tranzakció sikeres lezárása után kerül a sorba (visszagörgetéskor nem küld levelet). A szinkron első kísérlet a tranzakciótól független.
- **A `RESEND_API_KEY` a `compose.prod.yaml`-ban opcionális** (alapértéke üres, hogy az SMTP-s telepítés ne igényelje); hiányát az `ft:preflight` `mail-resend-key` ellenőrzése jelzi `MAIL_MAILER=resend` mellett, a telepítő nem.
- **Több `From` cím nem támogatott:** ha egy levélnek több feladó-címe van, csak az első kerül a kérésbe.
