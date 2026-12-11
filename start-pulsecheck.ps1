# PulseCheck Local Launcher (Windows PowerShell)
# Starts Web Server (127.0.0.1:8000), Database Queue Worker, and Laravel Scheduler in separate terminals.

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $projectRoot

function Resolve-PhpBinary {
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }

    $candidates = @(
        "$env:USERPROFILE\php83\php.exe",
        "C:\xampp\php\php.exe",
        "C:\php\php.exe",
        "C:\laragon\bin\php\php-8.3\php.exe"
    )
    foreach ($path in $candidates) {
        if (Test-Path $path) { return $path }
    }
    throw "PHP executable not found. Install PHP 8.2+ or add php.exe to PATH."
}

$phpExe = Resolve-PhpBinary

if (-not (Test-Path (Join-Path $projectRoot '.env'))) {
    if (Test-Path (Join-Path $projectRoot '.env.example')) {
        Copy-Item (Join-Path $projectRoot '.env.example') (Join-Path $projectRoot '.env')
        & $phpExe artisan key:generate --no-interaction
    }
}

$pidFile = Join-Path $projectRoot 'storage\framework\pulsecheck-pids.json'
if (Test-Path $pidFile) {
    & (Join-Path $projectRoot 'stop-pulsecheck.ps1')
}

$processes = @{}

$webProc = Start-Process -FilePath 'powershell.exe' -WorkingDirectory $projectRoot -PassThru -ArgumentList @(
    '-NoExit',
    '-Command',
    "`$Host.UI.RawUI.WindowTitle = 'PulseCheck - Web Server (127.0.0.1:8000)'; & '$phpExe' artisan serve --host=127.0.0.1 --port=8000"
)
$processes['web_terminal_pid'] = $webProc.Id

$queueProc = Start-Process -FilePath 'powershell.exe' -WorkingDirectory $projectRoot -PassThru -ArgumentList @(
    '-NoExit',
    '-Command',
    "`$Host.UI.RawUI.WindowTitle = 'PulseCheck - Queue Worker'; & '$phpExe' artisan queue:work database --queue=monitoring,default --tries=2 --timeout=45"
)
$processes['queue_terminal_pid'] = $queueProc.Id

$schedProc = Start-Process -FilePath 'powershell.exe' -WorkingDirectory $projectRoot -PassThru -ArgumentList @(
    '-NoExit',
    '-Command',
    "`$Host.UI.RawUI.WindowTitle = 'PulseCheck - Scheduler'; & '$phpExe' artisan schedule:work"
)
$processes['scheduler_terminal_pid'] = $schedProc.Id

$processes['started_at'] = (Get-Date).ToString('o')
$processes['project_root'] = $projectRoot
$processes | ConvertTo-Json | Set-Content -Path $pidFile -Encoding UTF8

Start-Sleep -Seconds 2
Write-Host "PulseCheck services started:" -ForegroundColor Green
Write-Host "  - Web Server : http://127.0.0.1:8000 (PID $($webProc.Id))"
Write-Host "  - Queue      : monitoring,default (PID $($queueProc.Id))"
Write-Host "  - Scheduler  : everyMinute (PID $($schedProc.Id))"
Write-Host "Run .\stop-pulsecheck.ps1 to stop all services."

Start-Process "http://127.0.0.1:8000"
