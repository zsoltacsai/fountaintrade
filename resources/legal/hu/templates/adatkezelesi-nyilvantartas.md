# Adatkezelési tevékenységek nyilvántartása (GDPR 30. cikk)

{{legal.status_label}}: {{legal.updated_at}} · Verzió: {{legal.version}}

> Sablon a {{service.name}} szolgáltatást használó vállalkozásnak (adatkezelőnek). A nyilvántartást az adatkezelő írásban vagy elektronikusan vezeti, és kérésre a felügyeleti hatóságnak rendelkezésre bocsátja. A sablon a {{service.name}} által kezelt adatokra készült; egészítsd ki a rendszeren kívüli adatkezeléseiddel (munkaügyi, bérszámfejtési, CCTV, webshop stb.), és töröld a rád nem vonatkozó sorokat.

## 1. Az adatkezelő

- Név: **{{controller.legal_name}}**
- Székhely: {{controller.address}}
- Adószám: {{controller.tax_number}}
- Kapcsolattartó (adatvédelmi ügyek): {{controller.contact_email}}, {{controller.contact_phone}}
- Adatvédelmi tisztviselő: [Ha kötelező vagy kijelölted, add meg a nevét és elérhetőségét; ha nincs, írd ide: nincs kijelölve]
- Irányadó szabályozás: {{regime.name}}: {{regime.laws}}
- Felügyeleti hatóság: {{regime.authority}}

## 2. Az adatfeldolgozó

- **{{provider.legal_name}}** ({{service.name}}), székhely: {{provider.address}}, e-mail: {{provider.email}}. A feldolgozás tárgya: a pénztár-, készlet-, számlázó és kapcsolódó rendszer üzemeltetése az Adatfeldolgozói szerződés szerint.
- Tárhely: {{hosting.provider}}, {{hosting.location}}.

## 3. Az adatkezelési tevékenységek

| Tevékenység | Érintettek | Személyes adatok köre | Cél | Jogalap | Címzettek | Megőrzés |
|---|---|---|---|---|---|---|
| Vevőtörzs | Vásárlók | Név, e-mail, telefonszám, cím, adószám, megjegyzés | A vásárlói kapcsolat, kapcsolattartás | Szerződés teljesítése, jogos érdek | {{service.name}} (adatfeldolgozó) | A kapcsolat végéig; kérésre anonimizáljuk |
| Számlázás és könyvelés | Vevők (a számlán) | Név, cím, adószám | Számla kiállítása, adó- és számviteli kötelezettségek | Jogi kötelezettség | {{service.name}}, könyvelő, adóhatóság | {{retention.years}} év {{retention.verification}} |
| Pénztár (POS): eladások és visszárúk | Vásárlók (ha azonosítjuk), pénztárosok | Vevő-hivatkozás, pénztáros azonosítója, a vásárlás adatai | Eladás, visszavétel, napi zárás | Jogi kötelezettség, szerződés teljesítése | {{service.name}}, könyvelő | {{retention.years}} év {{retention.verification}} |
| Elektronikus nyugta (POS, ha használod) | Vásárlók | E-mail-cím | A nyugta elküldése a vásárlónak | Hozzájárulás | {{service.name}} (adatfeldolgozó), levélküldő szolgáltató | Az eladáshoz nem tárolódik; a függő offline szinkron-ütközésben legfeljebb {{retention.receipt_email_days}} napig |
| Beszerzés | Beszállítók kapcsolattartói | Név, e-mail, telefonszám, cím, adószám | Áruátvétel, beszállítói kapcsolat | Szerződés teljesítése, jogos érdek | {{service.name}}, könyvelő | A kapcsolat végéig; a bizonylatok {{retention.years}} évig |
| Felhasználói fiókok | Munkatársak, könyvelő | Név, e-mail, szerepkör, belépési és műveleti napló | Hozzáférés-kezelés, biztonság | Szerződés teljesítése, jogos érdek | {{service.name}} | A fiók megszűnéséig; a napló {{retention.audit_days}} napig |
| Hírlevél, marketing (ha használod) | Feliratkozók | Név, e-mail | Ajánlatok küldése | Hozzájárulás | A hírlevélküldő szolgáltatód | A hozzájárulás visszavonásáig |
| Érintetti kérelmek kezelése | Kérelmezők | A kérelem típusa, tárgya és határideje (érték nélkül) | A jogok gyakorlásának teljesítése és igazolása | Jogi kötelezettség | {{service.name}} (nyilvántartás) | A teljesítést követő elévülési időig |

## 4. Adattovábbítás harmadik országba

{{regime.transfers}}

## 5. A törlési határidők

- A számviteli bizonylatok megőrzése: {{retention.years}} év {{retention.verification}}
- A munkaterület törlése esetén a személyes adatok {{retention.deletion_grace_days}} napos haladék után törlődnek vagy anonimizálódnak; a számviteli bizonylatok a törvényi megőrzési idő végéig korlátozott hozzáféréssel maradnak.
- A munkaterület adatainak exportja {{retention.export_days}} napig tölthető le.
- Az érintetti kérelmeket {{regime.request_deadline}} teljesítjük; a határidő {{regime.request_extension}} hosszabbítható.

## 6. A technikai és szervezési intézkedések általános leírása

- Titkosított kapcsolat (HTTPS), jelszavak hash-elt tárolása, kétfaktoros azonosítás a tulajdonosi fiókoknál.
- Szerepköralapú jogosultság, munkaterületenként elkülönített adatok.
- A személyes adatokhoz való hozzáférés és a módosítások naplózása.
- Rendszeres biztonsági mentés, a visszaállítás ellenőrzése.
- Adatvédelmi incidens esetén a felügyeleti hatóság értesítése {{regime.breach}}.

## 7. Felülvizsgálat

A nyilvántartást évente, valamint az adatkezelés minden lényeges változásakor frissítsd. Utolsó felülvizsgálat: [dátum, felelős].
