# Válaszlevél-sablonok az érintetti kérelmekre

{{legal.status_label}}: {{legal.updated_at}} · Verzió: {{legal.version}}

> Levélsablonok a {{service.name}} szolgáltatást használó vállalkozásnak (adatkezelőnek), az érintettek kérelmeinek megválaszolásához. A [szögletes zárójeles] részeket töltsd ki, a nem releváns bekezdéseket töröld. Az ügyszám, a kérelem típusa és a határidők a {{service.name}} kérelem-nyilvántartásából előtöltődnek, ha a levelet a kérelemből töltötted le. A válasz határideje: {{regime.request_deadline}} a kérelem beérkezésétől; indokolt esetben {{regime.request_extension}} meghosszabbítható.

Hivatkozási adatok: ügyszám {{request.reference}}, a kérelem típusa: {{request.type}}, beérkezett: {{request.received_at}}, válaszadási határidő: {{request.due_at}}.

## 1. Visszaigazolás

Tárgy: Adatvédelmi kérelmének megérkezése ({{request.reference}})

Tisztelt [Név]!

Köszönjük megkeresését. {{request.received_at}} napon megkaptuk a(z) {{request.type}} tárgyú kérelmét, amelyet {{request.reference}} ügyszámon tartunk nyilván. A kérelemre legkésőbb {{request.due_at}} napig válaszolunk.

Kérjük, hogy a kérelem teljesítéséhez szükséges azonosításhoz [adja meg az azonosításhoz szükséges adatot, például a vásárláskor megadott e-mail-címet vagy a számla számát]. Személyes adatot csak az azonosítás után adunk ki.

Üdvözlettel:
{{controller.legal_name}}, {{controller.contact_email}}

## 2. Hozzáférés: válasz

Tisztelt [Név]!

A(z) {{request.reference}} ügyszámú kérelmére tájékoztatjuk, hogy az Ön személyes adatait kezeljük. Mellékeljük az adatai másolatát [a melléklet formátuma: JSON vagy CSV].

Az adatkezelés céljai: [célok]. A kezelt adatok köre: [adatkörök]. Az adatok címzettjei: [címzettek, többek között a rendszer üzemeltetője adatfeldolgozóként]. Az adatokat [megőrzési idő] ideig őrizzük.

Tájékoztatjuk, hogy kérheti az adatai helyesbítését, törlését, az adatkezelés korlátozását, tiltakozhat az adatkezelés ellen, és panaszt tehet a felügyeleti hatóságnál: {{regime.authority}}.

Üdvözlettel:
{{controller.legal_name}}

## 3. Helyesbítés: válasz

Tisztelt [Név]!

A(z) {{request.reference}} ügyszámú kérelmének megfelelően az alábbi adatot helyesbítettük: [mező: régi érték helyett új érték]. A helyesbítésről a címzetteket, akikkel az adatot közöltük, [értesítettük / nem kellett értesíteni].

Üdvözlettel:
{{controller.legal_name}}

## 4. Törlés: válasz

Tisztelt [Név]!

A(z) {{request.reference}} ügyszámú törlési kérelmének megfelelően személyes adatait töröltük vagy anonimizáltuk a rendszerünkben: [érintett adatkörök].

Tájékoztatjuk, hogy a számviteli bizonylatokon (például a kiállított számlákon) szereplő adatait a számviteli jogszabályok szerinti megőrzési idő végéig ({{retention.years}} év {{retention.verification}}) nem törölhetjük. Ezeket az adatokat korlátozott hozzáféréssel, kizárólag a törvényi kötelezettség teljesítése céljából őrizzük, majd a határidő lejártakor töröljük vagy anonimizáljuk.

Panaszt tehet a felügyeleti hatóságnál: {{regime.authority}}.

Üdvözlettel:
{{controller.legal_name}}

## 5. Adathordozhatóság: válasz

Tisztelt [Név]!

A(z) {{request.reference}} ügyszámú kérelmére mellékeljük az Ön által megadott, általunk automatizált módon kezelt személyes adatok másolatát tagolt, géppel olvasható formátumban (JSON vagy CSV). Kérésére az adatokat közvetlenül másik adatkezelőnek is továbbítjuk, ha ez technikailag megoldható.

Üdvözlettel:
{{controller.legal_name}}

## 6. Tiltakozás: válasz

Tisztelt [Név]!

A(z) {{request.reference}} ügyszámú, az adatkezelés elleni tiltakozását megvizsgáltuk.

[Elfogadás esetén:] A tiltakozásának helyt adtunk, az adatait a továbbiakban [cél] célból nem kezeljük.

[Elutasítás esetén:] A tiltakozást nem tudtuk teljesíteni, mert [az adatkezelést kényszerítő erejű jogos ok indokolja, amely elsőbbséget élvez az Ön érdekeivel szemben / az adatkezelés jogi igények érvényesítéséhez szükséges]. Panaszt tehet a felügyeleti hatóságnál ({{regime.authority}}), és bírósághoz fordulhat.

Üdvözlettel:
{{controller.legal_name}}

## 7. A határidő meghosszabbítása

Tisztelt [Név]!

A(z) {{request.reference}} ügyszámú kérelmére a válaszadási határidőt {{regime.request_extension}} meghosszabbítjuk, így legkésőbb {{request.extended_until}} napig válaszolunk. A meghosszabbítás oka: [a kérelem összetettsége vagy a kérelmek nagy száma].

Üdvözlettel:
{{controller.legal_name}}

## 8. A kérelem elutasítása

Tisztelt [Név]!

A(z) {{request.reference}} ügyszámú kérelmét nem tudtuk teljesíteni, mert [válasszon: nem tudtuk azonosítani Önt, és az azonosításhoz kért adatot nem kaptuk meg / a kérelem nyilvánvalóan megalapozatlan vagy túlzó / az adatokat jogszabályi megőrzési kötelezettség miatt meg kell őriznünk].

Ez ellen panaszt tehet a felügyeleti hatóságnál: {{regime.authority}}, és bírósághoz is fordulhat.

Üdvözlettel:
{{controller.legal_name}}
