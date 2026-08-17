# Installation & Nächste Schritte

## Plugin-Dateien installieren

Die Plugin-Dateien wurden erstellt in:
- `c:\Dev\rust\webtrees_htr_plugin\module.php`
- `c:\Dev\rust\webtrees_htr_plugin\resources\views\admin.phtml`

**Kopiere diese Dateien nach:**
```
C:\xampp\htdocs\webtrees\modules_v4\genea_churchbook_htr\
├── module.php
└── resources\
    └── views\
        └── admin.phtml
```

**Kommando:**
```powershell
Copy-Item "c:\Dev\rust\webtrees_htr_plugin\module.php" "C:\xampp\htdocs\webtrees\modules_v4\genea_churchbook_htr\" -Force
Copy-Item "c:\Dev\rust\webtrees_htr_plugin\resources\" "C:\xampp\htdocs\webtrees\modules_v4\genea_churchbook_htr\" -Recurse -Force
```

## Plugin in Webtrees aktivieren

1. Öffne Webtrees Admin: http://localhost/webtrees/admin
2. Gehe zu "Modules" → "All modules"
3. Suche "ChurchBook HTR"
4. Aktiviere das Modul

## Neue Architektur: Ordner-basiert

Statt Browser-Upload verwenden wir einen Watch-Ordner:
- **Input:** `C:\webtrees_scans\input\` - Scans hier ablegen
- **Output:** `C:\webtrees_scans\output\` - Rust Ergebnisse (JSON)
- **Processed:** `C:\webtrees_scans\processed\` - Erfolgreich verarbeitet
- **Failed:** `C:\webtrees_scans\failed\` - Fehler

**Workflow:**
1. Kirchenbuch-Scans in Input-Ordner legen
2. Rust Engine verarbeitet Batch
3. Webtrees zeigt Ergebnisse an
4. **Korrektur-Interface:** Zeile für Zeile durchgehen
5. Bei unsicheren Zeilen User-Entscheidung:
   - Manuell korrigieren
   - Zu Datensatz hinzufügen
   - Verwerfen
6. Als GEDCOM in Webtrees importieren

## Nächste Schritte

1. Plugin kopieren und in Webtrees aktivieren
2. Ordner-Konfiguration implementieren
3. Rust Batch-Modus testen
4. **Korrektur-Interface bauen** (wichtigster Teil!)
