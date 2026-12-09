### 2026-12-08, Claude, Második CI-futtató a VPS-en (`feat/ops-ci-runner-vps`)
- Kiindulás: a tulajdonos döntése (az orchestrátoron át): a CI egy része fusson a VPS-en is, ugyanazzal a `fountaintrade` címkével, a go-live előtti eltávolítással.
- Készült: `ops/ci-runner/compose.vps.yaml` (cpuset `2-7`, dind 12 GiB, runner 1 GiB, név `vendolum-docker-1`); `docs/ci-runner.md` új szakasza (felhasználó, korlát, regisztráció tokennel `stdin`-en, mérés alatti leállítás, eltávolítás). A VPS-en: `ftci` felhasználó, `/home/ftci/ci`, image build, dind indítás, regisztráció (a GitHubon `vendolum-docker-1`).
- Kipróbálva: a compose konfiguráció (`config`) a korlátokkal; az image build; a dind `healthy`; a regisztráció (a GitHub `offline` állapotban listázza). Nincs kipróbálva: lásd a PR-t a futtatás utáni mérésekkel (online állapot, jobelosztás, CI-futásidő).
- Nyitott: a runner eltávolítása a go-live előtt kötelező (`docs/operations/go-live-checklist.md`).
