$ErrorActionPreference = 'Stop'

$gitRoot = Split-Path -Parent (Split-Path -Parent (Split-Path -Parent (git --exec-path)))
$bash = Join-Path $gitRoot 'bin\bash.exe'
if (-not (Test-Path $bash)) {
    throw "Git Bash not found at $bash"
}

& $bash (Join-Path $PSScriptRoot 'worktree-teardown.sh') @args
exit $LASTEXITCODE
