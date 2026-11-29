# Adatkezelési tájékoztató

Hatályos: {{legal.updated_at}} · Verzió: {{legal.version}}

## 1. Az adatkezelő

Az adatkezelő a {{service.name}} szolgáltatás üzemeltetője, a {{provider.legal_name}} (a továbbiakban: **Szolgáltató**).

- Székhely: {{provider.address}}
- Adószám: {{provider.tax_number}}
- E-mail: {{provider.email}}
- Telefon: {{provider.phone}}
- Webhely: {{service.domain}}

## 2. Kire vonatkozik ez a tájékoztató

2.1. Ez a tájékoztató a Szolgáltató saját adatkezeléseire vonatkozik: a webhely látogatóira, a regisztráló és előfizető Megrendelőkre, azok kapcsolattartóira és a Szolgáltatás Felhasználóira.

2.2. A Megrendelő a Szolgáltatásban kezelt üzleti adatok (vásárlók, munkatársak, tranzakciók) tekintetében **adatkezelő**, a Szolgáltató **adatfeldolgozó**. Ezekre az adatokra a Megrendelő adatkezelési tájékoztatója és a felek között létrejövő [Adatfeldolgozói szerződés]({{service.domain}}/dpa) irányadó.

## 3. Az adatkezelés alapelvei

A Szolgáltató a személyes adatokat a GDPR (az Európai Parlament és a Tanács (EU) 2016/679 rendelete) és a hazai jogszabályok szerint, jogszerűen, tisztességesen és átláthatóan, célhoz kötötten, az adattakarékosság elvével kezeli, és azokat a szükséges ideig tárolja.

## 4. Milyen adatokat kezelünk, milyen célból

### 4.1. Webhely látogatók

| Adatkör | Cél | Jogalap | Megőrzés |
|---|---|---|---|
| IP-cím hash, böngészőazonosító (user agent), a sütibeállítás kategóriái, időpont | A hozzájárulás igazolása | Jogos igény érvényesítése (GDPR 6. cikk (1) f) | 2 év |
| Névtelen használati statisztika | A webhely fejlesztése | Hozzájárulás (GDPR 6. cikk (1) a) | A hozzájárulás visszavonásáig |

### 4.2. Regisztráló és előfizető Megrendelők

| Adatkör | Cél | Jogalap | Megőrzés |
|---|---|---|---|
| Név, e-mail-cím, telefonszám, jelszó (hash), nyelv, időzóna | A fiók létrehozása és a belépés | Szerződés teljesítése (6. cikk (1) b) | A szerződés megszűnéséig |
| Cégnév, székhely, adószám, bankszámlaszám, számlázási adatok | Számlázás, jogszabályi kötelezettségek | Jogi kötelezettség (6. cikk (1) c) | A számviteli szabályok szerint 8 év |
| ÁSZF és adatvédelmi tájékoztató elfogadásának időpontja és verziója | Az elfogadás igazolása | Jogos igény érvényesítése (6. cikk (1) f) | A szerződés megszűnését követő 5 év |
| Kapcsolattartási üzenetek | Ügyfélszolgálat | Szerződés teljesítése (6. cikk (1) b) | 2 év |

### 4.3. Felhasználók

| Adatkör | Cél | Jogalap | Megőrzés |
|---|---|---|---|
| Név, e-mail-cím, szerepkör, jogosultságok, belépési napló | Hozzáférés-biztosítás és biztonság | Szerződés teljesítése (6. cikk (1) b), jogos igény (6. cikk (1) f) | A fiók megszűnéséig, a naplók 1 évig |

### 4.4. Számlázás és fizetés

A díjak befizetéséről a Szolgáltató számlát állít ki, amelyet a számviteli szabályok szerint megőriz. Kártyás fizetés esetén a kártyaadatokat a fizetési szolgáltató kezeli, a Szolgáltató nem tárol kártyaadatot.

## 5. Sütik

A webhely a működéshez feltétlenül szükséges sütiket mindig használja; az analitikai és marketing sütik csak a látogató hozzájárulásával működnek. A hozzájárulás a lábléc „Sütibeállítások” hivatkozásán bármikor módosítható.

| Süti | Cél | Élettartam |
|---|---|---|
| `{{session.cookie}}` | Bejelentkezett munkamenet azonosítója | Munkamenet |
| `XSRF-TOKEN` | Kérések hamisítás elleni védelme | Munkamenet |
| `{{visitor.cookie}}` | A sütibeállítás-nyilatkozat azonosítója | 1 év |

## 6. Kik ismerhetik meg az adatokat

6.1. A Szolgáltató munkatársai és megbízottjai, akiknek a feladataik ellátásához szükséges, titoktartási kötelezettség mellett.

6.2. Adatfeldolgozók, akik a Szolgáltató utasításai szerint, szerződéses garanciák mellett dolgoznak:

- tárhelyszolgáltató: {{hosting.provider}} ({{hosting.location}});
- e-mail-kézbesítés: {{email.provider}};
- fizetési szolgáltató: {{payment.provider}};
- számlázási szolgáltató: {{invoicing.provider}}.

6.3. Hatóságok, ha arra jogszabály kötelezi a Szolgáltatót; ilyenkor csak a jogszerűen megkövetelt adatokat adja át.

## 7. Adattovábbítás az Európai Gazdasági Térségen kívülre

A Szolgáltató az adatokat elsődlegesen az EGT-n belül kezeli. Ha egy adatfeldolgozó az EGT-n kívül működik, az adattovábbítás az Európai Bizottság megfelelőségi határozata vagy a GDPR 46. cikke szerinti garanciák (általános szerződési feltételek) alapján történik, és erről a Szolgáltató a megrendelőt tájékoztatja.

## 8. Adatbiztonság

A Szolgáltató technikai és szervezési intézkedésekkel védi az adatokat, így különösen: titkosított átvitel (HTTPS), jelszó-hash, jogosultság-kezelés és bérlőnkénti elkülönítés, naplózás, rendszeres biztonsági mentés, hozzáférés-korlátozás, kétfaktoros azonosítás a tulajdonosi fiókoknál. A biztonsági incidenseket a Szolgáltató a jogszabályok szerint kezeli, és a 72 órás bejelentési kötelezettséget teljesíti.

## 9. Az érintettek jogai

Az érintett a GDPR 15–22. cikke szerint kérheti a tájékoztatást, a hozzáférést, a helyesbítést, a törlést, az adatkezelés korlátozását, tiltakozhat az adatkezelés ellen, kérheti az adathordozhatóságot, és visszavonhatja a hozzájárulását. A kérelmet a {{provider.email}} címen lehet benyújtani; a Szolgáltató legkésőbb egy hónapon belül válaszol.

A Megrendelő alkalmazottai és vásárlói a Szolgáltatásban kezelt adataikkal kapcsolatos kérelmüket elsődlegesen a Megrendelőhöz (a saját adatkezelőjükhöz) nyújthatják be; a Szolgáltató a Megrendelőt a kérelem teljesítésében segíti.

## 10. Panasz és jogorvoslat

A Szolgáltató adatkezelésével kapcsolatos panasz a Nemzeti Adatvédelmi és Információszabadság Hatóságnál (NAIH) terjeszthető elő:

- Cím: {{supervisory.address}}
- E-mail: {{supervisory.email}}
- Telefon: {{supervisory.phone}}
- Webhely: {{supervisory.web}}

Az érintett bírósághoz is fordulhat. A részletes eljárási szabályokat a GDPR és az információs önrendelkezési jogról szóló törvény tartalmazza.

## 11. A tájékoztató módosítása

A Szolgáltató a tájékoztatót jogszabályváltozás vagy az adatkezelés változása esetén módosítja. A lényeges változást a hatályba lépés előtt legalább 15 nappal a felületen vagy e-mailben jelzi. A tájékoztató verziója és hatálybalépésének napja a dokumentum tetején látható.
