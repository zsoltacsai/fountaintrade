---
name: ft-i18n
description: "FountainTrade: többnyelvűség (en, hu). Kulcs-alapú fordítás, modulonkénti lang mappa, új kulcs mindkét nyelvre, nyelvkód engedélylistával, szám-, pénz- és dátumformázás Intl-lel, mit nem fordítunk. Használd minden felhasználónak látszó szöveg, e-mail, értesítés, hibaüzenet, nyelvválasztás vagy formázás írásakor."
---

# Többnyelvűség

A forrás a terv 7. pontja (`docs/fountaintrade-plan.md`). Indulási nyelvek: **angol (`en`) és magyar (`hu`)**, tartalék nyelv az angol. A teljes megoldás (nyelvváltás, frontend-fordítás, hiányzó-kulcs ellenőrzés a CI-ben) az 1.6 feladat; most a `config/app.php` `locale` és `fallback_locale` értéke `en`, és még nincs `lang/` mappa.

## Kulcs-alapú fordítás

- A kulcs jelentést ír le, nem a szöveget: `catalog::products.title`, nem `__('Products')`.
- Modulonként: `modules/<Modul>/lang/en/<fájl>.php` és `modules/<Modul>/lang/hu/<fájl>.php`, a provider tölti be a modul nevével mint névtérrel (`$this->loadTranslationsFrom(..., 'catalog')`).
- Közös szövegek: `lang/en.json`, `lang/hu.json` (a terv szerint), szintén kulccsal (`"common.save": "Save"`).
- **Új kulcs mindig mindkét nyelvre**, ugyanabban a commitban. Hiányzó magyar fordítást ne hagyj angol szöveggel „ideiglenesen”; ha nem tudod a jó fordítást, jelezd a jelentésben.

```php
return [
    'title' => 'Termékek',
    'created' => ':name termék létrehozva.',
    'count' => '{0} Nincs termék|{1} :count termék|[2,*] :count termék',
];
```

```php
__('catalog::products.created', ['name' => $product->name]);
trans_choice('catalog::products.count', $count, ['count' => $count]);
```

- Helyőrző `:name` formában; szöveget ne fűzz össze darabokból (a szórend nyelvenként eltér).
- E-mail sablon, értesítés, nyugta, súgó és felhasználói hibaüzenet is fordítandó.
- Validációs üzenetek: a Laravel `validation.php` fájlja (a `lang:publish` még nem futott; az első fordítási feladat dönti el).

## Nyelvkód engedélylistával

- A nyelvválasztás sorrendje: felhasználó beállítása → bérlő alapértelmezése → böngésző (`Accept-Language`) → angol.
- A nyelvkódot **mindig engedélylistával** ellenőrizd, mielőtt `App::setLocale()`-ba, fájlútba, cache-kulcsba vagy URL-be kerül. Kérésből jövő nyelvkóddal fájlt betölteni (`include`, `require`, `file_get_contents`) tilos (útvonal-bejárás).

```php
$request->validate(['locale' => ['required', Rule::in(['en', 'hu'])]]);
```

- Tervezett: `config/locales.php` (név, irány, dátum- és számformátum); új nyelv = új `lang/{locale}` mappa és egy bejegyzés ott. Amíg nincs, az engedélylista `['en', 'hu']`.

## Formázás `Intl`-lel

A PHP `intl` kiterjesztés az image-ben van. Számot, pénzt, dátumot kézzel ne formázz (`number_format`, `date('Y.m.d')`).

```php
Number::format(1234.5, locale: 'hu');
Number::currency(1990, in: 'HUF', locale: 'hu');
Carbon::parse($date)->locale('hu')->isoFormat('LL');
```

A pénznem a bérlő pénzneme vagy a bizonylat devizája, nem a nyelvből következik. Pénzt belül egész számként, a legkisebb egységben tárolunk (`ft-money`, később); a formázás csak megjelenítéskor történik.

## Mit nem fordítunk

- A NAV XML-t, a számlázók (Számlázz.hu, Billingo) felé menő mezőket, a számla jogszabályi szövegeit (a számla nyelve külön választható, ahol a számlázó támogatja).
- Azonosítókat: jogosultságkulcs (`catalog.manage`), eseménynév, útvonalnév, táblanév, beállításkulcs, enum-érték, API-mezőnév.
- Naplóüzenetet: angolul, fordítás nélkül, titok nélkül (`ft-security`).

## Frontend

A Vue-oldali fordítás (ugyanazokból a fájlokból generált JSON, nyelvenként lusta betöltéssel) az 1.6 feladatban készül. Addig új felületi szöveg kulcsát a backend fordítófájljaiban vedd fel, és az átadási naplóban jelezd, ha a Vue-komponensben ideiglenesen szöveg maradt.
