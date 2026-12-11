# PulseCheck Local Stopper (Windows PowerShell)
# Cleanly stops the Web Server, Queue Worker, and Scheduler started by start-pulsecheck.ps1.

$projectRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$pidFile = Join-Path $projectRoot 'storage\framework\pulsecheck-pids.json'

function Stop-ProcessTree {
    param([int]$ParentPid)
    if ($ParentPid -le 0) { return }
    Get-CimInstance Win32_Process -Filter "ParentProcessId = $ParentPid" -ErrorAction SilentlyContinue | ForEach-Object {
        Stop-ProcessTree -ParentPid $_.ProcessId
    }
    Stop-Process -Id $ParentPid -Force -ErrorAction SilentlyContinue
}

if (Test-Path $pidFile) {
    try {
        $data = Get-Content $pidFile -Raw | ConvertFrom-Json
        foreach ($key in @('web_terminal_pid', 'queue_terminal_pid', 'scheduler_terminal_pid')) {
            if ($null -ne $data.$key) {
                Stop-ProcessTree -ParentPid ([int]$data.$key)
            }
        }
    } catch {
        Write-Warning "Failed reading PID file: $_"
    }
    Remove-Item $pidFile -Force -ErrorAction SilentlyContinue
}

# Also clean up any stray php artisan serve/queue/schedule processes launched from this directory
Get-CimInstance Win32_Process -Filter "Name = 'php.exe'" -ErrorAction SilentlyContinue | Where-Object {
    $_.CommandLine -match 'artisan\s+(serve|queue:work|schedule:work)'
} | ForEach-Object {
    Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue
}

Write-Host "PulseCheck services stopped." -ForegroundColor Yellow
