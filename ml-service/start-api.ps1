$ErrorActionPreference = 'Stop'
$config = Join-Path $PSScriptRoot '../.env'
$line = Get-Content -LiteralPath $config | Where-Object { $_ -match '^ML_ACTIVATION_TOKEN=' } | Select-Object -Last 1
if ($line) {
    $env:ML_ACTIVATION_TOKEN = ($line -split '=', 2)[1].Trim().Trim('"').Trim("'")
}
Push-Location $PSScriptRoot
try {
    & .\.venv\Scripts\python.exe -m uvicorn api:app --host 127.0.0.1 --port 8001 --workers 1
    exit $LASTEXITCODE
} finally {
    Pop-Location
}
