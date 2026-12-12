### 2026-12-12, Fejlesztés, Teszt: a támogatási cím elrejtésének ellenőrzése nem függ a véletlen hibaazonosítótól
- Kiindulás: a `ErrorResponseTest::test_an_unsafe_or_invalid_support_address_is_hidden` egyszer elbukott egy másik PR CI-ján („Not to contain: bcc”): az oldal a véletlen hibaazonosítót (26 karakteres, kisbetűs-számjegyes azonosító) is tartalmazza, amely véletlenül tartalmazhatja a `bcc` betűsort.
- Változás (csak teszt): a nyers `bcc` részstring helyett a `bcc=` mintát és a `mailto:` hiányát ellenőrzi; a hibaazonosító csak betűket és számjegyeket tartalmaz, `=` jelet soha, így a minta nem találhat rá véletlenül. Termékkód nem változott.
- Kipróbálva: lásd a PR-leírást. Nincs kipróbálva: a teljes tesztkészlet helyben.
