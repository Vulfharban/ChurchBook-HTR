# ChurchBook HTR v2 (Webtrees Plugin)

Projektorientierte Handschriftenerkennung und Transkription historischer Kirchenbücher direkt in Webtrees — sauber neu aufgebaut (`2.0.0-alpha.1`). Der bisherige Altbestand liegt unverändert unter `_legacy/`.

## Kernkonzept

1. **Projekte** (z. B. *KB Plate*, *OFB Plate*) mit Standardwerten für:
   - **Sprache / Schrift:** `de_kurrent`, `de_suetterlin`, `pl`, `la`, `ru`
   - **Eintragsart:** `taufe` (MVP fertig), `allegata`, `heirat`, `beerdigung`, `konfirmation`
   - **Seitenlayout:** `auto`, `single`, `double_lr` (Doppelseite links/rechts), `two_col`, `blocks`, `free`
2. **Import & Layout-Analyse:** Automatische Erkennung; bei niedriger Konfidenz manuelle Auswahl inkl. verschiebbarer Trennlinie (Links/Rechts).
3. **Split-View-Editor:**
   - **Links:** Dokumentbild mit Block-Rahmen und Zeilen-Markierungen.
   - **Rechts:** Erkannter Text mit 3-Farben-Highlighting (**Person**, **Datum**, **Eintragsart**) sowie strukturierten Feldern (inkl. Ort, Beruf, Paten/Zeugen).
4. **Webtrees-Übernahme (MVP: Taufe):** Neue Person (`INDI`) anlegen oder direkt einer bestehenden Familie (`FAM`) als Kind (`CHIL`) hinzufügen.

## Datenbank (`htr_*` in der Webtrees-DB)

Alle Tabellen werden beim ersten Aufruf automatisch und idempotent über `src/Database/Migrations.php` angelegt:
- `htr_projects`, `htr_pages`, `htr_blocks`, `htr_lines`, `htr_entities`, `htr_imports`, `htr_settings`

## Provider-Kette

Konfigurierbar unter **Provider & API**:
1. **Gemini Vision API (Free Tier)** — stark bei schwierigen/chaotischen Seiten & Mehrsprachigkeit
2. **Ollama Vision (lokal & kostenlos)** — offline nutzbar (z. B. `qwen2.5vl`)
3. **Lokal (Rust / Python Fallback)** — nutzt `rust_engine/target/release/htr-engine`

## Eigenes Modell (`webtrees-htr-base-v1`)

Ein gemeinsames, sprachunabhängiges Modell für alle lateinischen Schriften (Kurrent, Sütterlin, Latein, Polnisch):
- **Basismodell:** `webtrees-htr-base-v1` → `models/webtrees-htr-base-v1/checkpoint-best`
- **Projekt-Fine-Tune (optional):** `webtrees-htr-<projekt>-v1` (erbt automatisch vom neuesten `webtrees-htr-base-*`-Checkpoint; ideal für einzelne Pfarrer-Handschriften)
- *(Hinweis: Für Kyrillisch/Russisch ist ein eigener Tokenizer oder ein VLM wie `qwen2.5vl` besser geeignet.)*

### Trainings-Kreislauf
1. **Human-in-the-Loop:** Ollama/Gemini schreibt den Vorschlag in `htr_blocks.raw_text`; deine Korrektur landet in `corrected_text` (`status` = `edited` oder `imported`).
2. **Export (Projektübersicht → „Trainingsdaten exportieren“):**
   - Zeilen-Crops + Labels → `training/datasets/<script>/{images,labels}/` (TrOCR)
   - Block-Crops + `raw_text` + `text` + `cer` + `entities` → `training/datasets/<script>/block_dataset.jsonl` (VLM/LoRA)
   - Ungeprüfte KI-Entwürfe bleiben strikt getrennt (`draft_blocks.jsonl`).
3. **Lernen aus Fehlern & Erfolgen:** `training/train_script_model.py` gewichtet korrigierte Teacher-Fehler (`CER > 0`) per `WeightedRandomSampler` stärker (`--error-weight 2.5`) und hält bestätigte Erfolge (`CER == 0`) bei Gewicht `1.0` gegen Vergessen.
4. **Qualitäts-Gate:** 90/10 Train/Eval-Split (`--eval-ratio 0.1`) — ein vorhandener `checkpoint-best` wird nur bei besserer (oder gleicher) Holdout-CER überschrieben; Metriken stehen in `training_meta.json`.

### Befehle (ab ca. 100–200 sauberen Zeilen)

```powershell
# Vorschau ohne GPU/PyTorch (Daten, Gewichtung, Split & Modellname prüfen)
python training/train_script_model.py --dry-run

# Gemeinsames Basismodell trainieren (webtrees-htr-base-v1)
python training/train_script_model.py --epochs 5

# Projekt-/Handschrift-Spezialisierung (webtrees-htr-kb-plate-v1, erbt von base)
python training/train_script_model.py --project "KB Plate" --epochs 5
```

## Lokale GPU (Ollama) mit Online-Webtrees verbinden (Tailscale)

Port `11434` **niemals offen ins Internet** freigeben — stattdessen beide Rechner über das private VPN **Tailscale** verbinden:

### 1. Windows-PC (GPU / Ollama)
Tailscale installieren & anmelden, eigene Tailscale-IP prüfen (`tailscale ip -4`), dann in PowerShell:

```powershell
# Modell einmalig herunterladen
ollama pull qwen2.5vl:7b

# Ollama für das Tailscale-VPN erreichbar starten
$env:OLLAMA_HOST="0.0.0.0:11434"
ollama serve

# Optional dauerhaft als Benutzer-Umgebungsvariable speichern:
[Environment]::SetEnvironmentVariable("OLLAMA_HOST", "0.0.0.0:11434", "User")
```

### 2. Online-Webtrees-Server (Linux-SSH)
```bash
curl -fsSL https://tailscale.com/install.sh | sh && sudo tailscale up
tailscale ip -4
```

### 3. Windows-Firewall / Avast freigeben
- Eingehende TCP-Regel für Port **`11434`** **nur** für das Tailscale-Netz (`100.64.0.0/10`) oder die genaue Tailscale-IP des Online-Servers erlauben.
- **Bei Avast Firewall:** *Firewall → Anwendungsregeln → `ollama.exe` → Internet Ein* → Adresse auf die Server-Tailscale-IP (oder `100.64.0.0/10`) setzen, Lokaler Port `11434`.

### 4. Test & Einrichtung in Webtrees
```bash
# Auf dem Online-Server testen (erwartet JSON mit {"models":[...]})
curl --max-time 8 http://<PC-TAILSCALE-IP>:11434/api/tags
```
- **Connection refused:** Ollama läuft nicht oder nicht mit `OLLAMA_HOST=0.0.0.0:11434`.
- **Connection timed out:** Firewall (Windows/Avast) blockiert die Server-IP.
- In Webtrees unter **Provider & API**:
  - **Ollama URL:** `http://<PC-TAILSCALE-IP>:11434`
  - **Ollama Vision-Modell:** `qwen2.5vl:7b`
  - **Ollama API-Key:** leer lassen
  - **Verbindung testen & Modelle laden** → **Einstellungen speichern**.

### 5. Hinweis bei `413 Request Entity Too Large` (Scan-Upload auf Nginx)
```bash
echo "client_max_body_size 50M;" | sudo tee /etc/nginx/conf.d/upload_size.conf
sudo nginx -t && sudo systemctl reload nginx
```
*(Alternativ nutzt das Plugin automatisch `512 KB`-Chunked-Uploads — funktioniert auch ohne Proxy-Änderung.)*

### 6. Schreibrechte für `storage/` (nach SFTP-Upload auf Linux)
```bash
sudo mkdir -p /var/www/webtrees/modules_v4/webtrees_htr_plugin/storage/scans/.chunks \
              /var/www/webtrees/modules_v4/webtrees_htr_plugin/storage/logs
sudo chown -R www-data:www-data /var/www/webtrees/modules_v4/webtrees_htr_plugin/storage
sudo chmod -R 775 /var/www/webtrees/modules_v4/webtrees_htr_plugin/storage
```
