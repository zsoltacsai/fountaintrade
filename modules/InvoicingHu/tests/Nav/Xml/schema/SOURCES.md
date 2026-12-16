# A rögzített NAV-sémák forrása

A fájlok a NAV Online Számla 3.0 hivatalos XSD-i, változtatás nélkül, a letöltött bájtokkal egyezően. A `NavSchemaPinTest` az SHA-256 lenyomatukat ellenőrzi, ezért módosításuk vagy frissítésük tudatos döntés: új lenyomat, új forrás-bejegyzés és külön `docs:` commit kell hozzá.

Letöltés dátuma: 2026-12-16.

| Fájl | Forrás | Verzió | SHA-256 |
|---|---|---|---|
| `invoiceData.xsd` | `https://raw.githubusercontent.com/nav-gov-hu/Online-Invoice/master/src/schemas/nav/gov/hu/OSA/invoiceData.xsd` | a tár `master` ágán; a fájl utolsó módosítása: `74c70529d3`, 2020-12-01; a legutóbbi kiadási címke: `API-2.0` | `e9053b21904c406adb8fce87cb83361f888247e6cd6409eac4aa651de7a86c1d` |
| `invoiceBase.xsd` | `https://raw.githubusercontent.com/nav-gov-hu/Online-Invoice/master/src/schemas/nav/gov/hu/OSA/invoiceBase.xsd` | ugyanaz a tár és ág | `49362a6ede64afcfeba1c5c3726f6216e3a8cd1dbad0c071b85811759ad4acc9` |
| `common.xsd` | `https://raw.githubusercontent.com/nav-gov-hu/Common/common-1.0.0/schemas/src/main/resources/xsd/hu/gov/nav/schemas/NTCA/1.0/common/common.xsd` | `common-1.0.0` címke, a fájl fejléce: „v1.0 RC4 2023/02/10” | `0ad7a99292d9b5c967d0cf1f37ceafd9945ac456b534963c7c72a6e7bb42971c` |

A `nav-online-invoice.xsd` saját összekötő séma (nem NAV-fájl): a három hivatalos sémát `schemaLocation`-nel importálja, mert a hivatalos fájlok importjainak nincs `schemaLocation`-jük, ezért a PHP DOM sémaellenőrzője egyenként nem tudja összekötni őket.

Az `invoiceApi.xsd` (a küldési boríték sémája) még nem szerepel itt; az OI10 szelet hozza, ha a borítékot is sémával ellenőrizzük.
