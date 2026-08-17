
<style>
    .htr-container { max-width: 1200px; margin: 20px auto; }
    .htr-menu { display: flex; gap: 10px; margin-bottom: 20px; border-bottom: 2px solid #ddd; }
    .htr-menu-btn { 
        padding: 12px 24px; 
        background: #f5f5f5; 
        border: none; 
        cursor: pointer; 
        border-radius: 8px 8px 0 0;
        font-weight: bold;
        transition: all 0.3s;
    }
    .htr-menu-btn:hover { background: #e0e0e0; }
    .htr-menu-btn.active { background: #4CAF50; color: white; }
    .htr-content { 
        background: #fff; 
        padding: 30px; 
        border-radius: 8px; 
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }
    .htr-section { display: none; }
    .htr-section.active { display: block; }
    .feature-box {
        background: #f9f9f9;
        padding: 20px;
        border-left: 4px solid #4CAF50;
        margin: 15px 0;
    }
</style>

<div class="htr-container">
    <h1>📖 ChurchBook HTR - Handschriftenerkennung</h1>
    
    <div class="htr-menu">
        <button class="htr-menu-btn active" onclick="showHtrSection('overview')">📊 Übersicht</button>
        <button class="htr-menu-btn" onclick="showHtrSection('upload')">📤 Upload</button>
        <button class="htr-menu-btn" onclick="showHtrSection('archive')">📁 Archiv</button>
        <button class="htr-menu-btn" onclick="showHtrSection('config')">⚙️ Konfiguration</button>
    </div>

    <div class="htr-content">
        <div id="overview" class="htr-section active">
            <h2>📊 Übersicht & Korrektur</h2>
            <p>Hier sehen Sie alle verarbeiteten Kirchenbuch-Scans, die zur Korrektur bereitstehen.</p>
            
            <div class="feature-box">
                <h3>✅ Verarbeitete Scans</h3>
                <div id="processed-files-list">
                    Lade Dateien...
                </div>
            </div>
        </div>

        <!-- Upload Section -->
        <div id="upload" class="htr-section">
            <h2>📤 Upload Kirchenbuch-Scans</h2>
            
            <div class="feature-box">
                <h3>📁 Upload-Verzeichnis</h3>
                <p><code>C:\webtrees_scans\input\</code></p>
            </div>

            <div id="upload-area" style="border: 3px dashed #ccc; border-radius: 10px; padding: 40px; text-align: center; margin: 20px 0; background: #f9f9f9; transition: all 0.3s;">
                <i class="fas fa-cloud-upload-alt" style="font-size: 48px; color: #ccc; margin-bottom: 20px;"></i>
                <h3>Dateien hierher ziehen oder auswählen</h3>
                <p>Unterstützte Formate: JPG, PNG, DJVU</p>
                
                <form id="upload-form" method="post" enctype="multipart/form-data">
                    <input type="file" name="images[]" id="file-input" multiple style="display: none;" onchange="handleFiles(this.files)">
                    <button type="button" onclick="document.getElementById(&quot;file-input&quot;).click()" style="padding: 10px 20px; background: #2196F3; color: white; border: none; border-radius: 4px; font-weight: bold; cursor: pointer;">
                        Dateien auswählen
                    </button>
                </form>
                
                <div id="file-list" style="margin-top: 20px; text-align: left;"></div>
            </div>

            <div id="upload-progress" style="display: none; margin-top: 20px;">
                <div style="background: #e0e0e0; border-radius: 4px; height: 20px; overflow: hidden;">
                    <div id="progress-bar" style="background: #4CAF50; width: 0%; height: 100%; transition: width 0.3s;"></div>
                </div>
                <p id="progress-text" style="text-align: center; margin-top: 5px;">0%</p>
            </div>

            <div id="upload-result"></div>

            <script>
                const uploadArea = document.getElementById('upload-area');
                
                // Drag & Drop events
                ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                    if (uploadArea) {
                        uploadArea.addEventListener(eventName, preventDefaults, false);
                    }
                });

                function preventDefaults(e) {
                    e.preventDefault();
                    e.stopPropagation();
                }

                ['dragenter', 'dragover'].forEach(eventName => {
                    if (uploadArea) {
                        uploadArea.addEventListener(eventName, highlight, false);
                    }
                });

                ['dragleave', 'drop'].forEach(eventName => {
                    if (uploadArea) {
                        uploadArea.addEventListener(eventName, unhighlight, false);
                    }
                });

                function highlight(e) {
                    uploadArea.style.borderColor = '#2196F3';
                    uploadArea.style.background = '#e3f2fd';
                }

                function unhighlight(e) {
                    uploadArea.style.borderColor = '#ccc';
                    uploadArea.style.background = '#f9f9f9';
                }

                if (uploadArea) {
                    uploadArea.addEventListener('drop', handleDrop, false);
                }

                function handleDrop(e) {
                    const dt = e.dataTransfer;
                    const files = dt.files;
                    handleFiles(files);
                }

                function handleFiles(files) {
                    const list = document.getElementById('file-list');
                    list.innerHTML = '<strong>Ausgewählte Dateien:</strong><ul>';
                    let count = 0;
                    for (let i = 0; i < files.length; i++) {
                        list.innerHTML += '<li>' + files[i].name + ' (' + Math.round(files[i].size/1024) + ' KB)</li>';
                        count++;
                    }
                    list.innerHTML += '</ul>';
                    
                    if (count > 0) {
                        const btn = document.createElement('button');
                        btn.innerText = 'Jetzt hochladen (' + count + ' Dateien)';
                        btn.style.cssText = 'padding: 10px 20px; background: #4CAF50; color: white; border: none; border-radius: 4px; font-weight: bold; cursor: pointer; margin-top: 10px;';
                        btn.onclick = () => uploadFiles(files);
                        list.appendChild(btn);
                    }
                }

                function uploadFiles(files) {
                    const formData = new FormData();
                    for (let i = 0; i < files.length; i++) {
                        formData.append('images[]', files[i]);
                    }

                    document.getElementById('upload-progress').style.display = 'block';
                    const progressBar = document.getElementById('progress-bar');
                    const progressText = document.getElementById('progress-text');

                    const xhr = new XMLHttpRequest();
                    xhr.open('POST', '{{ route('module', ['module' => $module, 'action' => 'ProcessUpload']) }}', true);
                    
                    xhr.upload.onprogress = function(e) {
                        if (e.lengthComputable) {
                            const percentComplete = (e.loaded / e.total) * 100;
                            progressBar.style.width = percentComplete + '%';
                            progressText.innerText = Math.round(percentComplete) + '%';
                        }
                    };

                    xhr.onload = function() {
                        if (xhr.status == 200) {
                            document.getElementById('upload-result').innerHTML = xhr.responseText;
                            document.getElementById('upload-progress').style.display = 'none';
                            document.getElementById('file-list').innerHTML = '';
                        } else {
                            alert('Fehler beim Upload: ' + xhr.statusText);
                        }
                    };

                    xhr.send(formData);
                }
            </script>
        </div>

        <!-- Archiv Section -->
        <div id="archive" class="htr-section">
            <h2>📁 Archiv</h2>
            <p>Alle verarbeiteten Scans werden nach Datum archiviert.</p>
            
            <div class="feature-box">
                <h3>Archiv-Struktur</h3>
                <pre style="background: #f5f5f5; padding: 10px; border-radius: 4px;">
C:\webtrees_scans\
├── input\          (Upload-Ziel)
├── output\         (JSON-Ergebnisse)
├── archive\        (Archivierte Scans)
└── failed\         (Fehlerhafte)</pre>
            </div>

            <p><em>Archiv-Browser wird noch implementiert...</em></p>
        </div>

        <!-- Konfiguration Section -->
        <div id="config" class="htr-section">
            <h2>⚙️ Konfiguration</h2>
            
            <h3>Verzeichnisse</h3>
            <table style="width: 100%; border-collapse: collapse;">
                <tr style="border-bottom: 1px solid #ddd;">
                    <td style="padding: 10px;"><strong>Input:</strong></td>
                    <td style="padding: 10px;"><code>C:\webtrees_scans\input\</code></td>
                </tr>
                <tr style="border-bottom: 1px solid #ddd;">
                    <td style="padding: 10px;"><strong>Output:</strong></td>
                    <td style="padding: 10px;"><code>C:\webtrees_scans\output\</code></td>
                </tr>
                <tr style="border-bottom: 1px solid #ddd;">
                    <td style="padding: 10px;"><strong>Archive:</strong></td>
                    <td style="padding: 10px;"><code>C:\webtrees_scans\archive\</code></td>
                </tr>
                <tr>
                    <td style="padding: 10px;"><strong>Failed:</strong></td>
                    <td style="padding: 10px;"><code>C:\webtrees_scans\failed\</code></td>
                </tr>
            </table>

            <h3 style="margin-top: 30px;">Rust Engine</h3>
            <p><code>c:\Dev\rust\webtrees_htr_plugin\rust_engine\</code></p>
            <p style="color: #666;">CLI: <code>htr-engine batch --input ... --output ...</code></p>

            <h3 style="margin-top: 30px;">👥 Benutzerberechtigungen</h3>
            <div class="feature-box">
                <p><strong>Administratoren</strong> haben immer Zugriff auf das HTR Plugin.</p>
                <p>Hier können Sie zusätzliche Benutzer auswählen, die das HTR Plugin nutzen dürfen:</p>
                
                <form method="post" action="{{ route('module', ['module' => $module, 'action' => 'SaveConfig']) }}">
                    <div style="margin: 15px 0;">
                        <label for="allowed_users" style="display: block; margin-bottom: 8px;">
                            <strong>Berechtigte Benutzer (Benutzernamen durch Komma trennen):</strong>
                        </label>
                        <input 
                            type="text" 
                            id="allowed_users" 
                            name="allowed_users" 
                            value="{{ $allowed_users ?? '' }}" 
                            style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;"
                            placeholder="z.B.: username1, username2, username3"
                        >
                        <small style="color: #666; display: block; margin-top: 5px;">
                            Beispiel: user1,user2,user3 (ohne Leerzeichen)
                        </small>
                    </div>
                    
                    <p style="margin-top: 15px; padding: 10px; background: #e3f2fd; border-left: 4px solid #2196F3;">
                        <strong>💡 Hinweis:</strong> Nur angemeldete Benutzer können HTR nutzen. Gäste haben niemals Zugriff.
                    </p>
                    
                    <button type="submit" style="margin-top: 15px; padding: 10px 20px; background: #4CAF50; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: bold;">
                        💾 Einstellungen speichern
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    function showHtrSection(sectionId) {
        // Hide all sections
        document.querySelectorAll('.htr-section').forEach(s => s.classList.remove('active'));
        document.querySelectorAll('.htr-menu-btn').forEach(b => b.classList.remove('active'));
        
        // Show selected section
        document.getElementById(sectionId).classList.add('active');
        // Find the button that called this
        const buttons = document.querySelectorAll('.htr-menu-btn');
        buttons.forEach(btn => {
            if (btn.getAttribute('onclick').includes(sectionId)) {
                btn.classList.add('active');
            }
        });
    }

    function loadProcessedFiles() {
        fetch("{{ route('module', ['module' => $module, 'action' => 'ListFiles']) }}")
            .then(response => response.json())
            .then(data => {
                const list = document.getElementById("processed-files-list");
                if (!list) return;

                if (data.length === 0) {
                    list.innerHTML = "<p>Noch keine Scans verarbeitet.</p>";
                    return;
                }
                
                let html = "<table style='width:100%; border-collapse: collapse; margin-top: 10px;'>";
                html += "<tr style='background:#eee; text-align:left;'><th style='padding:8px;'>Datei</th><th style='padding:8px;'>Datum</th><th style='padding:8px;'>Aktion</th></tr>";
                
                data.forEach(file => {
                    html += "<tr style='border-bottom:1px solid #ddd;'>";
                    html += "<td style='padding:8px;'><strong>" + file.name + "</strong></td>";
                    html += "<td style='padding:8px;'>" + file.date + "</td>";
                    html += "<td style='padding:8px;'><button onclick='openEditor(\"" + file.name + "\")' style='padding: 5px 10px; background: #2196F3; color: white; border: none; border-radius: 4px; cursor: pointer;'>✏️ Korrigieren</button></td>";
                    html += "</tr>";
                });
                html += "</table>";
                list.innerHTML = html;
            })
            .catch(err => {
                const list = document.getElementById("processed-files-list");
                if (list) list.innerHTML = "<p style='color:red'>Fehler beim Laden der Dateiliste.</p>";
                console.error(err);
            });
    }
    
    // Load files immediately when script runs
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", loadProcessedFiles);
    } else {
        loadProcessedFiles();
    }

    function openEditor(filename) {
        alert("Editor für " + filename + " wird implementiert.");
    }
</script>

