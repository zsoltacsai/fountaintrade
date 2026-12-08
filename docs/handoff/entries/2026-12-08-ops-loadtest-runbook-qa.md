### 2026-12-08, Claude, a #133 QA triviális észrevételei (`fix/ops-loadtest-runbook-qa`)
- Kiindulás: a #133 beolvadt; a QA öt triviális észrevételt hagyott. A közös (átfedő) k6-magok maradnak (Tulajdonosi/orchestrátori döntés: a VPS-en minden egy gépen fut, ez a konzervatív mérés).
- Javítva (`docs/load-test.md`, 12. szakasz): a memóriaarány pontos leírása (az operációs rendszer 1 GiB-ja után az `app` a maradék 30%-a, a `web` fix 256 MiB, a MariaDB a maradék − `app` − `web`); a `--keep` nélküli futás csak a stacket és a volume-ot törli, a `docker image prune -f` nem automatikus; a `vps-500.sh` szabadhely-ellenőrzése a tár (`loadtest/`) fájlrendszerére vonatkozik, a Docker adatkönyvtárát kézzel kell nézni (`df -h /var/lib/docker .`); a `--dry-run` csak a CPU-lista ellenőrzését futtatja, a docker/compose/jq/szabad hely ellenőrzés csak éles futáskor.
- Javítva (`loadtest/vps-tier.sh`): a hiányzó vagy hibás `MemTotal` sor (vagy hiányzó meminfo) érthető üzenettel és 75-ös kóddal áll meg, nem ír fájlt; 2 új bats-eset.
- Szerződésváltozás: nincs.
- Kipróbálva (Docker, a CI-kép): `loadtest/tests/vps-tier.bats` 9 eset zöld, shellcheck a `vps-tier.sh`-n.
- Nincs kipróbálva: valódi VPS-en futtatás; a teljes CI (a PR CI-ja mutatja).
