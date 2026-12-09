### 2026-12-08, Claude, az első valódi VPS (Ubuntu 26.04) előkészítése (`fix/ops-ubuntu-2604-bootstrap`)
- Kiindulás: a Tulajdonos VPS-e megérkezett (Ubuntu 26.04.1, 8 vCPU, 16 GB); a runbook és az `ft-bootstrap` addig csak csonkokkal volt tesztelve.
- Készült a gépen (jegyzőkönyv: `docs/operations/vps-bootstrap-2026-12-08.md`, titok nélkül): frissítés és újraindítás, SSH-keményítés (`00-` drop-in, új munkamenettel ellenőrizve), `ufw` (22, 80, 443, a Zabbix-szerver a 10050-re), `fail2ban`, Docker a hivatalos csomagtárból (ujjlenyomat-ellenőrzéssel), `cosign` az Ubuntu-archívumból, projektfájlok `git archive`-val, `ft-bootstrap preflight` és `install --no-enable`, `deploy.env`.
- Készült a tárban: az `ft-bootstrap status` hibájának javítása (a valódi `systemctl is-enabled` a `disabled`-et kiírja és 1-gyel lép ki, a szkript még egyszer kiírta; bats-teszt, a `systemctl` csonk `STUB_UNIT_STATE`-et ismer), a `docs/operations/install.md` 2.1 pontja (a 26.04-en kipróbált parancsok és eltérések), a jegyzőkönyv, README-link.
- Szerződésváltozás: nincs.
- Kipróbálva: valódi gépen a fent felsoroltak; helyben `ops/vps/tests` 77 bats-eset és shellcheck.
- **Nincs kipróbálva:** `ft-bootstrap secrets`, a mentés, az időzítők és az ügynök indulása valódi systemd-vel, `ft-deploy install`, TLS (a domain és a DNS a Tulajdonosnál), cosign-ellenőrzés aláírt kiadáson.
- Tanulság: a `deploy.env` `OWNER` cseréjénél a `s/OWNER/…/g` a `FT_REQUEST_OWNER` kulcsot is átírja (javítva a gépen; a leírás pontos mintát kér).
- Következő: a domain és a DNS (Cloudflare), `ft-tls` staging, majd éles; az `APP_KEY` őrzési helyének eldöntése és `ft-bootstrap secrets`; a terheléses teszt eredménye külön jegyzőkönyvben.
