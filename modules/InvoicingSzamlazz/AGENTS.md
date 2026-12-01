# InvoicingSzamlazz modul

## Cél és állapot

Külön adaptermodul a Számlázz.hu Agent XML API-hoz. A modul a `szamlazz` providerkódot és az `invoice-provider` képességet regisztrálja.

## Contract gap

A jelenlegi Invoicing DTO nem tartalmaz teljesítési dátumot, vevői címrészeket, mennyiségi egységet, számlanyelvet, teljesítési/pénzügyi adatokat és azonosítható provider-specifikus áfakódot. A kötelező Agent XML mezők hiányában az issue, MODIFY és STORNO kérések `UnsupportedInvoiceData` kivétellel, hálózati hívás nélkül leállnak. Ezeket az adatokat az Architectnek kell a Core szerződésben rögzítenie; az adapter nem gyárt alapértéket.

## Napló

### 2026-12-01, Codex, Számlázz.hu Agent adapter alap
- Készült: provider modulváz, Agent XML mapper és multipart kliens, lekérdezési/PDF út, fail-closed issue/módosítás/sztornó, maszkolt hitelesítő adat és HTTP fake tesztek.
- Kipróbálva: `docker compose run --rm test php artisan test modules/InvoicingSzamlazz/tests/SzamlazzProviderTest.php` (a fejlesztés végén frissítendő a tényleges kimenettel).
- Nincs kipróbálva: éles vagy tesztfiókos Számlázz.hu hívás; tesztfiók nem áll rendelkezésre.
- Következő: Invoicing Core DTO contract gap feloldása Architect által, majd a kiállítási XML engedélyezése.
