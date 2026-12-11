# Go-live ellenőrzőlista (VPS, első éles indulás)

Ez a lista az első éles kiadás napjára készül. A `docs/pilot-install-checklist.md` a pilot telepítést, a [`vps-acceptance.md`](vps-acceptance.md) a VPS-en elvégzendő átvételi próbákat írja le; ez a lap a kettő közötti **ütemezést és a kiadás előtti takarítást** rögzíti. Kipipálni csak az szabad, ami ténylegesen megtörtént.

## 1. A kiadás előtt (bármikor elvégezhető)

- [ ] **DNS:** `vendolum.com` A-rekord a VPS címére (DNS only), CAA (`letsencrypt.org`), DMARC; nincs AAAA és nincs proxy. Ellenőrzés: `getent hosts vendolum.com`.
- [ ] **Tanúsítvány:** `ft-tls status` (érvényes, a lejárat > 30 nap); a `FT_TLS_MODE` értéke ismert (lásd 3. pont); a kapcsolattartó e-mail a CA-nál beállítva.
- [ ] **Titkok (`app.env`):** `ft-bootstrap secrets`, majd a kézi értékek: `APP_URL=https://vendolum.com`, `AWS_*` (S3), `PLATFORM_ADMINS`, levélküldő beállítások. A titok nem kerül a tárba, a naplóba vagy a jegyzőkönyvbe.
- [ ] **`APP_KEY` őrzése:** a Tulajdonos jelszókezelőjében van, a gépen kívüli másolat megvan; elvesztése az adatok olvashatatlanságát jelenti ([`../app-key-rotation.md`](../app-key-rotation.md)).
- [ ] **Külső S3 a mentéshez:** a szolgáltató kiválasztva (döntve: Hetzner Object Storage, [`owner-decisions.md`](owner-decisions.md) D1; az alkalmazás fájljai a Hostman S3-on), a hozzáférési kulcs csak a szükséges vödörre szól, a `backup.env` és az `ft-backup` titkosítási kulcsa (`age`) a gépen kívül is megvan; a visszaállítási próba lefutott ([`../backup.md`](../backup.md); a pilot ezt a 7. pont szerint a pilot utánra halasztja).
- [ ] **Levelezés:** SMTP-szolgáltató vagy Resend kiválasztva; Resend esetén a feladó-domain `Verified`, a kulcs az `app.env`-ben, a `ft:preflight` `mail-*` ellenőrzései `OK` ([`email.md`](email.md)): a feladó-név formáját az első kulcs-átadáskor egy `curl`-lel ellenőrizni kell, a `failed_jobs` tábla heti átnézése (a megbukott levél tartalmát hordozza) a rutin része; SPF és DKIM beállítva, a DMARC `p=none` szigorítása a próbalevelek után.
- [ ] **Szívverés (`FT_MONITOR_PING_URL_FILE`) és riasztás:** a szolgáltató kiválasztva, a próbariasztás megérkezett.

## 2. A második CI-futtató eltávolítása (**kötelező, az élesítés előtt**)

A VPS-en egy második GitHub Actions futtató fut (`vendolum-docker-1`, nem root `ftci` felhasználóval, `/home/ftci/ci/ops/ci-runner`, saját Docker-in-Docker démonnal; [`../ci-runner.md`](../ci-runner.md) „Második példány a VPS-en”). A futtató a tár kódját, a privilegizált `docker:dind` konténert és a CI-jobokat futtatja, ezért éles szolgáltatás mellett a gépen **nem maradhat**.

- [ ] Leállítás és kijegyzés (a hívó gépről, bejelentkezett `gh`-val; a token nem kerül naplóba): `gh api -X POST repos/zsoltacsai/fountaintrade/actions/runners/remove-token --jq .token | ssh root@<vps> 'read -r RUNNER_TOKEN; export RUNNER_TOKEN; cd /home/ftci/ci/ops/ci-runner && sudo -u ftci docker compose -f compose.yaml -f compose.vps.yaml stop runner && sudo --preserve-env=RUNNER_TOKEN -u ftci docker compose -f compose.yaml -f compose.vps.yaml run --rm --no-deps -e RUNNER_TOKEN runner unregister'`.
- [ ] `sudo -u ftci docker compose -f compose.yaml -f compose.vps.yaml down --volumes --remove-orphans`, majd `docker image rm fountaintrade-ci-runner:2.338.2`; a dind adatai a `down --volumes`-szal törlődnek, a gazdagép Docker-démonján a CI-maradék (`docker ps -a`, `docker volume ls`, `docker image ls`) kézzel ellenőrizendő.
- [ ] A GitHubon (`Settings → Actions → Runners`) a futtató eltűnt; `gh api repos/zsoltacsai/fountaintrade/actions/runners --jq '.runners[].name'` nem mutatja a `vendolum-docker-1`-et.
- [ ] A `ftci` felhasználó és a `/home/ftci` törölve (`userdel -r ftci`); a `docker` csoportban nem marad ismeretlen tag (`getent group docker`).
## 3. A tanúsítvány megújítása (standalone → edge)

- [ ] Amíg az edge nincs, a megújítás **standalone** (`FT_TLS_MODE=standalone`): a 80-as portnak szabadnak kell lennie, a `ufw` engedi. Az `ft-tls-renew.timer` engedélyezve (`systemctl list-timers ft-tls-renew.timer`).
- [ ] **A kiadás napján, az edge indítása előtt** a standalone megújítás nem használható az edge-dzsel egy időben: az átállás: `FT_TLS_MODE=webroot`, `FT_TLS_FORCE=1 ft-tls issue`, `FT_TLS_FORCE=0`, `ft-tls enable` ([`tls.md`](tls.md) 4. pont).
- [ ] Az átállás után: `ft-tls renew` (nem esedékes), `certbot renew --dry-run` az edge-en át, `ft-tls status` mutatja a `https` módot, az `openssl s_client -connect vendolum.com:443 -servername vendolum.com` a láncot és a lejáratot.

## 4. A terheléses mérés nyomai

- [ ] A `loadtest` stack nincs a gépen (`docker ps -a` nem mutat `ft-loadtest-*` konténert, `docker volume ls` nem mutat `ft-loadtest_*` kötetet), az `/opt/fountaintrade-loadtest` törölve vagy archiválva.
- [ ] Az éles image-ben nincs `loadtest` útvonal (`APP_ENV=production`, a mappa a `.dockerignore`-ban); a nyilvános címen a `/loadtest/*` útvonalak 404-et adnak.
- [ ] A 80-as és 443-as porton csak az edge figyel (`ss -ltn`), a 3306, 6379 és a belső portok kívülről zártak.

## 5. A kiadás napja

- [ ] A kiadás (tag, GHCR image, `release-meta.json`, cosign-aláírás) a Tulajdonos jelzése után készül; előtte nem jön létre release.
- [ ] `ft-deploy install` az első kiadással, `ft-deploy status` és a `/status.json` rendben.
- [ ] A mentés lefutott a kiadás előtt, a visszaállítás igazolt.
- [ ] A feature flagek alapból kikapcsolva; a külső rendszerek (NAV, Számlázz.hu, WooCommerce) tesztmódban.
- [ ] A frissítő ügynök fut (`ft-deploy-agent.service`), a `ft-monitor.timer` és a mentési időzítők engedélyezve.

## 6. Éles-indulási kapu (`ft:preflight`)

A kapu a bérlő első fiókja előtt fut, az első telepítés és a `ft:smoke` után ([`preflight.md`](preflight.md)). Kipipálni csak az szabad, ami lefutott; mellé: dátum, ki, a (titokmentes) kimenet helye.

- [ ] `ft:preflight` lefutott, **nincs `FAIL`**.
- [ ] `ft:preflight --strict` lefutott; minden megmaradt `WARN` mögött tudatos döntés áll, dokumentálva (dátum, ki), különösen: `legal-reviewed` és `legal-placeholders` ([`owner-decisions.md`](owner-decisions.md) D5), `error-reporting` (D8), `billing-mode` (D9), `host-monitor` és a `host-*` ellenőrzések (D4), `update-signing-key`.
- [ ] Stripe: a `STRIPE_API_VERSION` a rögzített verzió (`2025-09-30.clover`, `ft:preflight` `billing-stripe-api-version` `OK`), és a Dashboardon a webhook-végpont API-verziója ugyanez (dátum, ki). A teszt-kulcs rotálva, a „Probe” tesztobjektumok takarítva: kész, 2026-12-11 (Tulajdonos); az új kulcs és a webhook secret csak az éles telepítéskor kerül az `app.env`-be ([`billing-payments-runbook.md`](billing-payments-runbook.md) 8. pont).
- [ ] A bérlőnkénti flagek külön átnézve (`ft:flag:list`): az `ft:preflight` csak a platformszintű értéket látja.
- [ ] Az `ft:preflight` és a [`vps-acceptance.md`](vps-acceptance.md) K2 (`ft-bootstrap check-env`) együtt zöld: az egyik a környezeti fájlt, a másik a futó alkalmazás tényleges konfigurációját nézi.

## 6b. Billingo-számlakiállítás élesítése (csak a Tulajdonos kapcsolhatja be)

Alapból KI (`INVOICING_BILLINGO_ISSUANCE_ENABLED=false`): a Billingo nem választható szolgáltató, élő számla nem készül. Az `ft:preflight` az `invoicing-billingo-issuance` ellenőrzésen `WARN`-ot ad, ha BE; ez a tudatos döntés jele, nem hiba. A kapcsoló bekapcsolása előtt kipipálni (dátum, ki):

- [ ] A Tulajdonos döntött az élő számlakiállításról ([`owner-decisions.md`](owner-decisions.md)), és a nyitott könyvelői kérdések (módosító okirat napja, ÁFA-kerekítés, kerekítési különbözet) megválaszoltak, vagy a kockázatot a Tulajdonos vállalta.
- [ ] A bérlő Billingo-fiókja és API-kulcsa megvan; a kapcsolat próbája, a számlatömb és a bankszámla kiválasztása, valamint a kibocsátói profil ellenőrzése (`verify-seller`) lefutott a beállítási felületen.
- [x] **Billingo próbafiókos mérés (2026-12-11, az ügynök a Tulajdonos próbafiókján, nyers API-hívásokkal, nem az adapteren keresztül; titokmentes eredmény: `docs/modules/InvoicingBillingo/details.md`, „Mért válaszalak”).** Kipróbálva: kiállítás (valós válaszalak, `invoice_date` ma, `gross_total`, `summary`), PDF-letöltés (200 `application/pdf`), `GET /documents/vendor/{id}` (200, sztornó után is), ismételt `vendor_id` (400 `Duplicate vendor id`, nem 409), sztornó (`related_documents` iránya: az eredeti listája üres, a sztornó mutat az eredetire), ismételt sztornó (400 `Cannot cancel the document`), ismeretlen azonosító (403, nem 404), 401/422 hibaalak, rate limit (nincs fejléc a JSON-válaszokon, 40 gyors GET 429 nélkül). Az eltérések kódja ebben a kiadásban javítva.
- [ ] **A sztornó-egyeztetés listaalakja:** a `GET /documents?type=cancellation` válaszának `data`/`last_page` szerkezetét a próbafiókon ellenőrizni kell (a nyers mérés rögzítése nem tartalmazza a lapozó mezőket); eltérésnél az egyeztetés `cancellation_lookup_incomplete` marad.
- [ ] **Kötelező: az adapteren keresztül, a rendszerből indított teszt-számla kiállítása, PDF-letöltése és egyeztetése a Billingo próbafiókon** (partner- és ÁFA-leképezésekkel a bérlőnél). A 2026-12-11-i mérés a nyers API-t igazolta, az adaptert nem.
- [ ] Az `INVOICING_BILLINGO_ISSUANCE_ENABLED=true` az `app.env`-ben, az `ft:preflight --strict` lefutott: az `invoicing-billingo-issuance` `WARN` mögött dátumozott döntés áll, az `invoicing-billingo-endpoint` `OK`.
- [ ] **ÁFA-kerekítés: döntve (D27, 2026-12-15, [`owner-decisions.md`](owner-decisions.md)), a kód még nem követi; a nyilvános indulás előtt a könyvelői/jogi megerősítés és a kódszelet kell.** A Billingo az ÁFA-t ÁFA-kulcsonként a tételek összegére kerekíti, a rendszerünk soronként; 3 db tétel egyenként 5 Ft nettó 27% ÁFÁ-val nálunk bruttó 18 Ft, a Billingón 19 Ft (mért 2026-12-11; a többkulcsos 4778 Ft-os minta véletlenül egyezett). A Tulajdonos döntése szerint a rendszer is kulcsonként kerekít; a kódváltás külön szelet (elfogadási teszt: nettó 15, ÁFA 4, bruttó 19), addig a Billingo `summary` a mérvadó. A válasz végösszegét az adapter nem veti össze (csak a `currency` mezőt), mert egy téves eltérés élesben `uncertain`-be tenné a számlákat. A pilotot nem érinti (számlakiállítás nélkül indul, D16).
- [ ] **Kötelező: sztornó az adapteren keresztül, próbafiókon az első éles sztornó előtt.** A nyers API-s mérés (2026-12-11) igazolta a végpontot és a válaszalakot (lásd fent); a rendszerből indított sztornó, a sztornó bizonylat számának visszaolvasása és az állapot egyezése a rendszerben még nem lett kipróbálva. A módosító okirat nem támogatott (fail-closed), a könyvelői kérdések (módosító okirat napja, ÁFA-kerekítés, kerekítési különbözet) javaslatként a `docs/modules/InvoicingBillingo/details.md`-ben vannak, eldöntésük a Tulajdonosé.
- [ ] **Számla-megőrzés (D28, [`owner-decisions.md`](owner-decisions.md)): a platformszámlák PDF-jének 13 éves megőrzése (beállítható), jogi tartás, naplózott törlés, a bérlői 90 napos export-ablak és az ÁSZF-szöveg.** A mai kód ezeket nem valósítja meg (csak privát S3-ra ment); a megvalósítás ennek az élesítésnek az előfeltétele ([`../modules/Invoicing/details.md`](../modules/Invoicing/details.md), „Számla-megőrzés”). Az elv: a Számlázz.hu gyakorlata; ami nem derült ki (a Számlázz.hu ÁFA-kerekítése és külföldi pénznem kezelése), azt mérni vagy megkérdezni kell.
- [ ] **Monitorozás az első éles bekapcsolásnál.** A „végleges elutasítás” utáni piszkozatba állítás és a 900 s-os türelmi idő (`invoicing.rejection_grace_seconds`) heurisztika, nem garancia: a Billingo a bizonylatot késve is láthatóvá teheti, és a 4xx-válaszok jelentése éles fiókon nem volt kipróbálva. A számlánként állandó `vendor_id` és a kiállítás előtti `GET /documents/vendor/{id}` ellenőrzés megakadályozza a duplikációt, de az első napokban a naplót figyelni kell: `invoicing.provider_operation_failed` (a `warning` szintű `reverted_to_draft` és az `error` szintű `left_uncertain` kimenet), `invoicing.provider_confirmation_ignored` (`error`: a piszkozatba állított számlára pozitív visszaigazolás érkezett, kézzel egyeztetendő, mielőtt új kiállítás indul) és `invoicing.provider_rejection_within_grace` (`info`). Minden `error_reference` egy felületen mutatott hibahivatkozásnak felel meg. Az első éles kiállításokat a Tulajdonos a Billingo felületén is összeveti a rendszerrel. A kapcsoló alapból KI, a bekapcsolás a Tulajdonos döntése.
- [ ] Visszalépés: a kapcsoló `false`-ra állítása és új kiadás/újraindítás; a már `uncertain` számlák egyeztetése a felületen, a végleges elutasítottak piszkozatba állnak vissza.

## 7. Pilot-feltételek (az első valódi bérlői adat előtt)

A pilot (belső, barát bérlők) adata a pilot után is megmarad ([`owner-decisions.md`](owner-decisions.md) D10), és számlakiállítás nélkül indul (D16: a számlák a szolgáltató saját felületén készülnek, `BILLING_MODE=test` vagy a `billing.checkout` flag KI, Barát kód). Az első bérlői adat előtt az első két tételnek teljesülnie kell; a harmadik a pilot utáni, vállalt kockázat. Kipipálni csak az szabad, ami ténylegesen megtörtént (dátum, ki, a titokmentes jegyzőkönyv helye).

- [ ] **`ft:preflight --strict` zöld az éles konfiguráción** (a futó `app` konténerben, a valódi `app.env`-vel; [`preflight.md`](preflight.md)). A `--strict` minden `WARN`-ra hibázik: ha a belső pilotnál a `legal-reviewed` ([`owner-decisions.md`](owner-decisions.md) D5, tervezetként, tudomásul vétellel) tudatosan marad, az egyetlen megengedett kivétel, dátummal és névvel dokumentálva; a többi `WARN` (különösen `legal-placeholders`, `billing-mode`, `host-monitor`, `error-reporting`) megszüntetendő.
- [ ] **Jogi helyőrzők kitöltve (`config/legal.php`).** A `hosting.provider` (Hostman LTD), a `hosting.location` (`Németország`) és a `payment.provider` (`Stripe`) ki van töltve; a Tulajdonosnál van: a szolgáltató cégadatai (`provider.legal_name`, `.address`, `.tax_number`, `.registration`, `.phone`), az `email.provider` és az `invoicing.provider`. A `legal.reviewed` fájlérték marad `false`, amíg a jogi átnézés (D5) nincs meg; átbillentése kiadás. Ellenőrzés: `ft:preflight`, `legal-placeholders`.
- [ ] **Pilot után, vállalt kockázat ([`owner-decisions.md`](owner-decisions.md) D17): valódi mentés és `ft-backup drill` az éles gépen, a valódi külső tárolón (Hetzner Object Storage), jegyzőkönyvvel (K-5).** A pilot adatai mentve vannak (Hetzner), de a valódi restore-próba még nem futott; **az első pilot-hetek végéig kötelező**. A próba: a letöltött, ellenőrzött és visszafejtett mentésből az `ft-backup drill` visszaállítja az adatbázist, az `ft-backup-report` ítélete rendben van (RTO, RPO, frissesség); a jegyzőkönyv a [`backup-restore-runbook.md`](backup-restore-runbook.md) és a [`vps-acceptance.md`](vps-acceptance.md) B1–B11 próbái szerint készül; szimulációban vagy más tárhelyen lefutott próba nem számít. Ez a tétel a pilotra vonatkozó halasztás: az általános éles indulásnál (1. és 5. pont) a visszaállítási próba változatlanul feltétel.
- [ ] **Hostman DPA (D5):** a bérlői személyes adatokra vonatkozó adatfeldolgozási megállapodás beszerezve vagy a vezérlőpulton igazolva (info@hostman.com, dpo@hostman.com); a jogi átvilágítás része. A Hostman nyilvános oldalain nem található.
