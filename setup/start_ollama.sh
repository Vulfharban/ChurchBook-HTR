#!/usr/bin/env bash
# Starts a local Ollama server for ChurchBook HTR (Webtrees) on Linux
# and ensures the chosen Vision/OCR model is downloaded (no API key needed).
#
# Usage:
#   chmod +x setup/start_ollama.sh
#   ./setup/start_ollama.sh [model]   # default: gemma4

set -euo pipefail

MODEL="${1:-gemma4}"

echo "=== ChurchBook HTR - Ollama Setup (Linux) ==="

if ! command -v ollama >/dev/null 2>&1; then
  echo "[FEHLER] Ollama ist nicht installiert."
  echo "Installation: curl -fsSL https://ollama.com/install.sh | sh"
  exit 1
fi

export OLLAMA_HOST="0.0.0.0:11434"

is_up() {
  curl -sf --max-time 2 http://127.0.0.1:11434/api/tags >/dev/null 2>&1
}

if ! is_up; then
  echo "Starte Ollama-Server auf 0.0.0.0:11434..."
  nohup ollama serve >/tmp/ollama_htr.log 2>&1 &
  READY=0
  for _ in $(seq 1 20); do
    sleep 0.75
    if is_up; then
      READY=1
      break
    fi
  done
  if [ "$READY" -ne 1 ]; then
    echo "[FEHLER] Ollama-Server hat auf Port 11434 nicht rechtzeitig geantwortet."
    echo "Log pruefen: cat /tmp/ollama_htr.log"
    exit 1
  fi
else
  echo "Ollama-Server laeuft bereits auf Port 11434."
fi

echo "Pruefe / lade Modell '$MODEL' (kann beim ersten Mal einige Minuten dauern)..."
OLLAMA_HOST="127.0.0.1:11434" ollama pull "$MODEL"

TS_IP=""
if command -v tailscale >/dev/null 2>&1; then
  TS_IP="$(tailscale ip -4 2>/dev/null | head -n1 | tr -d '[:space:]' || true)"
fi

echo ""
echo "=== Fertig! In Webtrees (Einstellungen -> Ollama Vision) eintragen ==="
if [ -n "$TS_IP" ]; then
  echo "Ollama URL:           http://${TS_IP}:11434   (Tailscale)"
else
  echo "Ollama URL:           http://localhost:11434   (Lokal)"
  echo "Hinweis: Fuer einen Online-Webtrees-Server Tailscale installieren (https://tailscale.com)."
fi
echo "Ollama Vision-Modell: $MODEL"
echo "Ollama API-Key:       (leer lassen!)"
echo ""
echo "Tipp: Falls ein Online-Server per Tailscale keinen Zugriff bekommt,"
echo "in der Firewall (z. B. ufw) TCP Port 11434 nur fuer 100.64.0.0/10 freigeben:"
echo "  sudo ufw allow from 100.64.0.0/10 to any port 11434 proto tcp"
