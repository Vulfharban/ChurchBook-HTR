<#
.SYNOPSIS
    Starts a local Ollama server for ChurchBook HTR (Webtrees) on Windows
    and ensures the chosen Vision/OCR model is downloaded (no API key needed).

.EXAMPLE
    .\start_ollama.ps1
    .\start_ollama.ps1 -Model qwen3.5:4b
#>
param(
    [string]$Model = "gemma4"
)

$ErrorActionPreference = "Stop"

Write-Host "=== ChurchBook HTR - Ollama Setup (Windows) ===" -ForegroundColor Cyan

if (-not (Get-Command ollama -ErrorAction SilentlyContinue)) {
    Write-Host "[FEHLER] Ollama ist nicht installiert." -ForegroundColor Red
    Write-Host "Bitte herunterladen unter: https://ollama.com/download"
    exit 1
}

$env:OLLAMA_HOST = "0.0.0.0:11434"

function Test-OllamaUp {
    try {
        $null = Invoke-RestMethod -Uri "http://127.0.0.1:11434/api/tags" -TimeoutSec 2
        return $true
    } catch {
        return $false
    }
}

if (Test-OllamaUp) {
    Write-Host "Ollama-Server laeuft bereits auf localhost:11434." -ForegroundColor Green
    if (Get-Command tailscale -ErrorAction SilentlyContinue) {
        try {
            $checkTs = (tailscale ip -4 2>$null | Select-Object -First 1).Trim()
            if ($checkTs -ne "") {
                try {
                    $null = Invoke-RestMethod -Uri "http://$checkTs`:11434/api/tags" -TimeoutSec 2
                    Write-Host "Tailscale-Erreichbarkeit OK: http://$checkTs`:11434" -ForegroundColor Green
                } catch {
                    Write-Host "[WARNUNG] Ollama laeuft nur auf localhost, NICHT auf Tailscale ($checkTs)!" -ForegroundColor Yellow
                    Write-Host "Bitte Ollama im System-Tray beenden und dieses Skript erneut starten." -ForegroundColor Yellow
                }
            }
        } catch {}
    }
} else {
    Write-Host "Starte Ollama-Server auf 0.0.0.0:11434..." -ForegroundColor Yellow
    Start-Process -FilePath "ollama" -ArgumentList "serve" -WindowStyle Minimized
    $ready = $false
    for ($i = 0; $i -lt 20; $i++) {
        Start-Sleep -Milliseconds 750
        if (Test-OllamaUp) {
            $ready = $true
            break
        }
    }
    if (-not $ready) {
        Write-Host "[FEHLER] Ollama-Server hat auf Port 11434 nicht rechtzeitig geantwortet." -ForegroundColor Red
        exit 1
    }
}

Write-Host "Pruefe / lade Modell '$Model' (kann beim ersten Mal einige Minuten dauern)..." -ForegroundColor Cyan
$env:OLLAMA_HOST = "127.0.0.1:11434"
ollama pull $Model
$env:OLLAMA_HOST = "0.0.0.0:11434"

$tsIp = ""
if (Get-Command tailscale -ErrorAction SilentlyContinue) {
    try {
        $tsIp = (tailscale ip -4 2>$null | Select-Object -First 1).Trim()
    } catch {}
}

Write-Host ""
Write-Host "=== Fertig! In Webtrees (Einstellungen -> Ollama Vision) eintragen ===" -ForegroundColor Green
if ($tsIp -ne "") {
    Write-Host "Ollama URL:          http://$tsIp`:11434   (Tailscale)"
} else {
    Write-Host "Ollama URL:          http://localhost:11434   (Lokal)"
    Write-Host "Hinweis: Fuer einen Online-Webtrees-Server Tailscale installieren (https://tailscale.com)."
}
Write-Host "Ollama Vision-Modell: $Model"
Write-Host "Ollama API-Key:       (leer lassen!)"
Write-Host ""
Write-Host "Tipp: Falls ein Online-Server per Tailscale keinen Zugriff bekommt,"
Write-Host "in der Firewall (Windows/Avast) TCP Port 11434 nur fuer 100.64.0.0/10 freigeben."
