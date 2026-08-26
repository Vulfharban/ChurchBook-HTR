/**
 * HTR Editor - Rendering Module
 * Handles all DOM rendering for lines, baselines, and overlays
 */

(function (window) {
    'use strict';

    window.groupLinesByFlags = function (lines) {
        if (!lines || !Array.isArray(lines) || lines.length === 0) return [];
        const entries = [];
        let currentEntry = null;
        let entryCount = 0;

        lines.forEach((line, idx) => {
            if (!currentEntry || line.is_start_flag) {
                entryCount++;
                currentEntry = {
                    entry_id: entryCount,
                    lines: []
                };
                entries.push(currentEntry);
            }
            currentEntry.lines.push(line);
            if (line.is_end_flag && idx < lines.length - 1) {
                currentEntry = null;
            }
        });

        return entries;
    };

    /**
     * Main rendering function for line data
     * Supports multiple input formats (entries, pages, flat lines)
     */
    window.renderData = function (data) {
        const state = window.editorState;
        const els = window.editorElements;

        let entriesToRender = [];

        if (data) {
            if (data.entries && Array.isArray(data.entries)) {
                entriesToRender = data.entries;
                state.lines = [];
                entriesToRender.forEach(entry => {
                    if (entry.lines) {
                        entry.lines.forEach(line => {
                            line._entryData = entry.extracted_data;
                            line._entryId = entry.entry_id;
                        });
                        state.lines = state.lines.concat(entry.lines);
                    }
                });
            } else if (data.pages && Array.isArray(data.pages)) {
                let lines = [];
                data.pages.forEach(p => { if (p.lines) lines = lines.concat(p.lines); });
                state.lines = lines;
            } else if (data.lines && Array.isArray(data.lines)) {
                state.lines = data.lines;
            } else if (Array.isArray(data)) {
                state.lines = data;
            }
        }

        // Dynamically re-group entries by Start/End flags if present
        if (state.lines && state.lines.length > 0) {
            const hasFlags = state.lines.some(l => l.is_start_flag || l.is_end_flag);
            if (hasFlags || (!data || !data.entries)) {
                entriesToRender = window.groupLinesByFlags(state.lines);
            }
        }

        const textScroll = els.textLines;
        if (!textScroll) return;

        textScroll.innerHTML = '';
        els.overlaySvg.querySelectorAll('.bbox').forEach(el => el.remove());

        if (!state.lines || state.lines.length === 0) {
            textScroll.innerHTML = '<div style="padding:20px;">Keine Zeilen vorhanden.</div>';
            return;
        }

        let globalLineIndex = 0;

        entriesToRender.forEach((entry, entryIndex) => {
            // Render Entry Header (Phase 10 Data)
            const entryHeader = document.createElement('div');
            entryHeader.className = 'entry-header';
            entryHeader.style.padding = '5px 10px';
            entryHeader.style.background = '#e9ecef';
            entryHeader.style.borderBottom = '1px solid #dee2e6';
            entryHeader.style.marginTop = '10px';
            entryHeader.style.display = 'flex';
            entryHeader.style.justifyContent = 'space-between';
            entryHeader.style.alignItems = 'center';

            const entryTitle = document.createElement('strong');
            entryTitle.textContent = entry.entry_id ? `#${entry.entry_id}` : `Eintrag ohne Nr.`;
            entryHeader.appendChild(entryTitle);

            // Show Live Pre-Parsed Stammdaten (Phase 2)
            const fullText = (entry.lines || []).map(l => l.text || '').join(' ');
            const liveMeta = window.extractEntryMetadata ? window.extractEntryMetadata(fullText) : {};
            const metaData = Object.assign({}, entry.extracted_data || {}, liveMeta);

            const info = document.createElement('small');
            info.style.color = '#2c3e50';
            info.style.fontWeight = '500';
            let infoText = [];
            if (metaData.name) infoText.push(`👤 ${metaData.name}`);
            if (metaData.event_date || metaData.birth_date) infoText.push(`🎂 ${metaData.event_date || metaData.birth_date}`);
            if (metaData.death_date) infoText.push(`✝️ ${metaData.death_date}`);
            if (metaData.place) infoText.push(`📍 ${metaData.place}`);

            if (infoText.length > 0) {
                info.textContent = infoText.join(' | ');
                entryHeader.appendChild(info);
            }

            textScroll.appendChild(entryHeader);

            if (entry.lines) {
                entry.lines.forEach((line, lineIndexInEntry) => {
                    const currentIndex = globalLineIndex++; // Capture current global index

                    // 1. Draw SVG Hit Area (BBox) -> using global index
                    if (line.bbox && line.bbox.length === 4) {
                        const rect = document.createElementNS("http://www.w3.org/2000/svg", "rect");
                        rect.setAttribute('x', line.bbox[0]);
                        rect.setAttribute('y', line.bbox[1]);
                        rect.setAttribute('width', line.bbox[2]);
                        rect.setAttribute('height', line.bbox[3]);
                        rect.classList.add('bbox');
                        rect.dataset.index = currentIndex;
                        rect.onclick = (e) => {
                            e.stopPropagation();
                            window.activateLine(currentIndex);
                        };
                        els.overlaySvg.appendChild(rect);
                    }

                    // 2. Create Editor Input
                    const lineDiv = document.createElement('div');
                    const lineStatus = window.editorState.lineStatus[currentIndex] || 'unverified';
                    lineDiv.className = 'line-editor status-' + lineStatus;
                    lineDiv.id = 'line-editor-' + currentIndex;
                    lineDiv.dataset.lineIndex = currentIndex;
                    lineDiv.style.borderBottom = '1px solid #f0f0f0';

                    // Label (z1, z2 relative to entry)
                    const label = document.createElement('div');
                    label.className = 'line-label';
                    label.textContent = line.line_number || ('z' + (lineIndexInEntry + 1));
                    lineDiv.appendChild(label);

                    // === Record Boundary Flags (Option C) ===
                    const flagBtns = document.createElement('div');
                    flagBtns.className = 'line-flag-btns';
                    flagBtns.style.display = 'inline-flex';
                    flagBtns.style.gap = '3px';
                    flagBtns.style.marginRight = '8px';

                    const startBtn = document.createElement('button');
                    startBtn.type = 'button';
                    startBtn.className = 'btn btn-xs ' + (line.is_start_flag ? 'btn-success' : 'btn-outline-secondary');
                    startBtn.style.padding = '1px 4px';
                    startBtn.style.fontSize = '0.7em';
                    startBtn.innerHTML = '🚩 Start';
                    startBtn.title = 'Datensatz-Start hier markieren (Shortcut: S)';
                    startBtn.onclick = (e) => { e.stopPropagation(); window.toggleStartFlag(currentIndex); };
                    flagBtns.appendChild(startBtn);

                    const endBtn = document.createElement('button');
                    endBtn.type = 'button';
                    endBtn.className = 'btn btn-xs ' + (line.is_end_flag ? 'btn-danger' : 'btn-outline-secondary');
                    endBtn.style.padding = '1px 4px';
                    endBtn.style.fontSize = '0.7em';
                    endBtn.innerHTML = '🏁 Ende';
                    endBtn.title = 'Datensatz-Ende hier markieren (Shortcut: E)';
                    endBtn.onclick = (e) => { e.stopPropagation(); window.toggleEndFlag(currentIndex); };
                    flagBtns.appendChild(endBtn);

                    lineDiv.appendChild(flagBtns);

                    const contentDiv = document.createElement('div');
                    contentDiv.style.flex = '1';

                    const textarea = document.createElement('textarea');
                    textarea.id = 'text-editor-' + currentIndex;
                    textarea.className = 'form-control form-control-sm';
                    textarea.rows = 1;
                    textarea.value = line.text || '';
                    textarea.style.width = '100%';
                    textarea.style.fontFamily = 'monospace';
                    textarea.style.resize = 'none';
                    textarea.style.overflow = 'hidden';
                    textarea.style.border = 'none';
                    textarea.style.background = 'transparent';

                    textarea.onfocus = () => window.highlightBox(currentIndex);
                    textarea.oninput = function () {
                        this.style.height = 'auto';
                        this.style.height = (this.scrollHeight) + 'px';
                        window.updateLineText(currentIndex, this.value);
                    };

                    // In reading mode, make textarea readonly
                    if (document.body.classList.contains('reading-mode')) {
                        textarea.readOnly = true;
                        textarea.style.cursor = 'default';
                    }

                    contentDiv.appendChild(textarea);
                    lineDiv.appendChild(contentDiv);

                    // Confidence Badge
                    const conf = Math.round((line.confidence || 0) * 100);
                    const badge = document.createElement('span');
                    badge.className = 'badge ' + (conf >= 80 ? 'bg-success' : (conf >= 60 ? 'bg-warning' : 'bg-danger'));
                    badge.style.fontSize = '0.7em';
                    badge.textContent = conf + '%';
                    lineDiv.appendChild(badge);

                    // Delete Button (only visible in training mode)
                    const deleteBtn = document.createElement('div');
                    deleteBtn.className = 'line-delete-btn training-only';
                    deleteBtn.innerHTML = '<i class="fas fa-trash"></i>';
                    deleteBtn.title = 'Zeile löschen';
                    deleteBtn.onclick = (e) => {
                        e.stopPropagation();
                        window.deleteEntireLine(currentIndex);
                    };
                    lineDiv.appendChild(deleteBtn);

                    // === Active-Learning controls (training mode only) ===

                    // Status buttons: verify / reject
                    const statusBtns = document.createElement('div');
                    statusBtns.className = 'line-status-btns training-only';

                    const verifyBtn = document.createElement('button');
                    verifyBtn.type = 'button';
                    verifyBtn.className = 'status-btn status-verify' + (window.editorState.lineStatus[currentIndex] === 'verified' ? ' active' : '');
                    verifyBtn.innerHTML = '<i class="fas fa-check"></i>';
                    verifyBtn.title = 'Zeile als korrekt bestätigen (für Training)';
                    verifyBtn.onclick = (e) => { e.stopPropagation(); window.setLineStatus(currentIndex, 'verified'); };
                    statusBtns.appendChild(verifyBtn);

                    const rejectBtn = document.createElement('button');
                    rejectBtn.type = 'button';
                    rejectBtn.className = 'status-btn status-reject' + (window.editorState.lineStatus[currentIndex] === 'rejected' ? ' active' : '');
                    rejectBtn.innerHTML = '<i class="fas fa-times"></i>';
                    rejectBtn.title = 'Zeile ablehnen (falsche Erkennung/Segmentierung – wird NICHT trainiert)';
                    rejectBtn.onclick = (e) => { e.stopPropagation(); window.setLineStatus(currentIndex, 'rejected'); };
                    statusBtns.appendChild(rejectBtn);

                    const savedBadge = document.createElement('span');
                    savedBadge.className = 'training-saved-badge' + (window.editorState.trainingSaved[currentIndex] ? ' visible' : '');
                    savedBadge.innerHTML = '<i class="fas fa-database"></i>';
                    savedBadge.title = 'Bereits im Trainingsdatensatz';
                    statusBtns.appendChild(savedBadge);

                    lineDiv.appendChild(statusBtns);

                    // Word bar: clickable word chips for marking/correcting
                    // individual misread words (word boxes come from the
                    // deterministic Rust segmentation, line-local coords).
                    if (Array.isArray(line.words) && line.words.length > 0) {
                        const wordBar = document.createElement('div');
                        wordBar.className = 'word-bar training-only';
                        const tokens = (line.text || '').split(/\s+/).filter(Boolean);

                        line.words.forEach((word, wordIdx) => {
                            const chip = document.createElement('span');
                            chip.className = 'word-chip';
                            chip.textContent = tokens[wordIdx] !== undefined ? tokens[wordIdx] : '';
                            chip.dataset.wordIndex = wordIdx;

                            // Corrected words get a highlight
                            const corrections = window.editorState.wordCorrections[currentIndex] || [];
                            const corrected = corrections.find(c => c.index === wordIdx);
                            if (corrected) {
                                chip.classList.add('corrected');
                                chip.title = 'Korrigiert: „' + corrected.from + '" → „' + corrected.to + '"';
                            } else {
                                chip.title = 'Doppelklick: Wort korrigieren';
                            }

                            // Single click: select word (highlights SVG box + chip)
                            chip.onclick = (e) => {
                                e.stopPropagation();
                                window.selectWord(currentIndex, wordIdx);
                            };
                            // Double click: correct this one word
                            chip.ondblclick = (e) => {
                                e.stopPropagation();
                                window.correctWord(currentIndex, wordIdx);
                            };
                            wordBar.appendChild(chip);
                        });
                        lineDiv.appendChild(wordBar);
                    }

                    textScroll.appendChild(lineDiv);

                    // Initial height adjustment
                    setTimeout(() => {
                        textarea.style.height = 'auto';
                        textarea.style.height = (textarea.scrollHeight) + 'px';
                    }, 0);
                });
            }
        });

        // Update stats
        if (window.updateFilterStats) {
            window.updateFilterStats(state.lines.length, state.lines.length);
        }

        // Ensure baselines are rendered
        if (state.baselineMode && window.renderBaselines) {
            window.renderBaselines();
        }
    };

    /**
     * Render baselines on SVG overlay
     */
    window.renderBaselines = function () {
        const state = window.editorState;
        const els = window.editorElements;

        // Clear previous baselines
        els.overlaySvg.querySelectorAll('.baseline, .baseline-point, .roi-rect, .temp-draw-point, .word-box-selected').forEach(el => el.remove());

        if (!state.baselineMode) return;

        // Draw baselines for each line
        state.lines.forEach((line, index) => {
            if (line.baseline && line.baseline.length >= 2) {
                const polyline = document.createElementNS("http://www.w3.org/2000/svg", "polyline");
                const points = line.baseline.map(p => `${p[0]},${p[1]}`).join(' ');
                polyline.setAttribute('points', points);
                polyline.classList.add('baseline');
                polyline.dataset.index = index;
                els.overlaySvg.appendChild(polyline);

                // Draw editable points in edit mode
                if (state.editMode) {
                    line.baseline.forEach((point, pointIndex) => {
                        const circle = document.createElementNS("http://www.w3.org/2000/svg", "circle");
                        circle.setAttribute('cx', point[0]);
                        circle.setAttribute('cy', point[1]);
                        circle.setAttribute('r', 5);
                        circle.classList.add('baseline-point');
                        circle.dataset.lineIndex = index;
                        circle.dataset.pointIndex = pointIndex;
                        els.overlaySvg.appendChild(circle);
                    });
                }
            }
        });

        // Draw ROI if present
        if (state.roi) {
            const rect = document.createElementNS("http://www.w3.org/2000/svg", "rect");
            rect.setAttribute('x', state.roi.x);
            rect.setAttribute('y', state.roi.y);
            rect.setAttribute('width', state.roi.w);
            rect.setAttribute('height', state.roi.h);
            rect.classList.add('roi-rect');
            els.overlaySvg.appendChild(rect);
        }

        // Draw the selected word box (word coords are line-local, deskewed
        // crop coordinates; for overlay purposes we map them with the line
        // bbox offset - the deskew angle is small, so this is close enough
        // for highlighting)
        if (state.selectedWord) {
            const line = state.lines[state.selectedWord.lineIndex];
            if (line && line.words && line.words[state.selectedWord.wordIndex]) {
                const wb = line.words[state.selectedWord.wordIndex];
                const rect = document.createElementNS("http://www.w3.org/2000/svg", "rect");
                rect.setAttribute('x', line.bbox[0] + wb.x);
                rect.setAttribute('y', line.bbox[1] + wb.y);
                rect.setAttribute('width', wb.width);
                rect.setAttribute('height', wb.height);
                rect.setAttribute('class', 'word-box-selected');
                els.overlaySvg.appendChild(rect);
            }
        }

        // Draw temporary drawing points
        if (state.drawMode && state.currentDrawPoints.length > 0) {
            state.currentDrawPoints.forEach(point => {
                const circle = document.createElementNS("http://www.w3.org/2000/svg", "circle");
                circle.setAttribute('cx', point[0]);
                circle.setAttribute('cy', point[1]);
                circle.setAttribute('r', 5);
                circle.classList.add('temp-draw-point');
                circle.style.fill = '#FF5722';
                els.overlaySvg.appendChild(circle);
            });
        }
    };

    /**
     * Highlight a specific line's bounding box
     */
    window.highlightBox = function (index) {
        const els = window.editorElements;

        // Remove previous selection
        els.overlaySvg.querySelectorAll('.bbox').forEach(rect => {
            rect.classList.remove('selected');
        });

        // Highlight selected box
        const targetBox = els.overlaySvg.querySelector(`.bbox[data-index="${index}"]`);
        if (targetBox) {
            targetBox.classList.add('selected');
        }
    };

    /**
     * Activate/focus a specific line
     */
    window.activateLine = function (index) {
        const lineEditor = document.getElementById('line-editor-' + index);
        if (lineEditor) {
            const textarea = lineEditor.querySelector('textarea');
            if (textarea) {
                textarea.focus();
                textarea.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }

        window.highlightBox(index);
    };

    // === Active-Learning: status, word selection, word correction ===

    /**
     * Set the training status of a line (verified / corrected / rejected /
     * unverified) and re-render only the affected DOM parts.
     */
    window.setLineStatus = function (index, status) {
        const state = window.editorState;
        if (!state.lines[index]) return;

        // Toggle: clicking the active status resets to unverified
        if (state.lineStatus[index] === status) {
            status = 'unverified';
        }
        state.lineStatus[index] = status;

        // Any manual marking implies the line was reviewed; if text differs
        // from the raw HTR output, 'verified' upgrades to 'corrected'
        const original = state.originalText[index] ?? '';
        const current = state.lines[index].text ?? '';
        if (status === 'verified' && current.trim() !== original.trim()) {
            status = 'corrected';
            state.lineStatus[index] = status;
        }

        // Update DOM in place (no full re-render -> keeps scroll position)
        const lineDiv = document.getElementById('line-editor-' + index);
        if (lineDiv) {
            lineDiv.className = lineDiv.className.replace(/status-\w+/, '') + ' status-' + status;
            const verifyBtn = lineDiv.querySelector('.status-verify');
            const rejectBtn = lineDiv.querySelector('.status-reject');
            if (verifyBtn) verifyBtn.classList.toggle('active', status === 'verified' || status === 'corrected');
            if (rejectBtn) rejectBtn.classList.toggle('active', status === 'rejected');
        }

        if (window.updateTrainingStats) window.updateTrainingStats();
        if (window.renderBaselines && state.baselineMode) window.renderBaselines();
    };

    /**
     * Select a word chip: highlights the chip and its SVG box on the scan.
     */
    window.selectWord = function (lineIndex, wordIndex) {
        const state = window.editorState;
        if (state.selectedWord && state.selectedWord.wordIndex === wordIndex && state.selectedWord.lineIndex === lineIndex) {
            state.selectedWord = null;
        } else {
            state.selectedWord = { lineIndex, wordIndex };
        }

        document.querySelectorAll('.word-chip.selected').forEach(el => el.classList.remove('selected'));
        if (state.selectedWord) {
            const chip = document.querySelector(`#line-editor-${lineIndex} .word-chip[data-word-index="${wordIndex}"]`);
            if (chip) {
                chip.classList.add('selected');
                chip.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }
        if (window.renderBaselines && state.baselineMode) {
            window.renderBaselines();
        } else {
            // Baseline mode off: draw the box directly
            window.highlightWordBox(lineIndex, wordIndex, !!state.selectedWord);
        }
    };

    /**
     * Draw/remove a word highlight box without full baseline rendering
     */
    window.highlightWordBox = function (lineIndex, wordIndex, on) {
        const els = window.editorElements;
        const state = window.editorState;
        els.overlaySvg.querySelectorAll('.word-box-selected').forEach(el => el.remove());
        if (!on) return;
        const line = state.lines[lineIndex];
        if (!line || !line.words || !line.words[wordIndex]) return;
        const wb = line.words[wordIndex];
        const rect = document.createElementNS("http://www.w3.org/2000/svg", "rect");
        rect.setAttribute('x', line.bbox[0] + wb.x);
        rect.setAttribute('y', line.bbox[1] + wb.y);
        rect.setAttribute('width', wb.width);
        rect.setAttribute('height', wb.height);
        rect.setAttribute('class', 'word-box-selected');
        els.overlaySvg.appendChild(rect);
    };

    /**
     * Correct one word of a line (triggered by double-click on a chip).
     * Updates the line text (keeping word order) and records the diff
     * against the raw HTR output for the training label.
     */
    window.correctWord = function (lineIndex, wordIndex) {
        const state = window.editorState;
        const line = state.lines[lineIndex];
        if (!line) return;

        const originalTokens = (state.originalText[lineIndex] ?? '').split(/\s+/).filter(Boolean);
        const tokens = (line.text ?? '').split(/\s+/).filter(Boolean);
        const currentToken = tokens[wordIndex] !== undefined ? tokens[wordIndex] : '';
        const originalToken = originalTokens[wordIndex] !== undefined ? originalTokens[wordIndex] : currentToken;

        const corrected = window.prompt(
            `Wort ${wordIndex + 1} korrigieren\n` +
            `HTR gelesen: „${originalToken}“\n` +
            `Aktuell:      „${currentToken}“\n\n` +
            `Korrektes Wort:`, currentToken);
        if (corrected === null) return;
        const newToken = corrected.trim();
        if (newToken === '' || newToken === currentToken) return;

        if (window.pushToUndo) window.pushToUndo();

        // Replace token in place, keep surrounding whitespace
        tokens[wordIndex] = newToken;
        line.text = tokens.join(' ');

        // Record the word diff (against the RAW HTR output, not the
        // intermediate corrected text - the model learns from raw -> target)
        if (!state.wordCorrections[lineIndex]) state.wordCorrections[lineIndex] = [];
        const existing = state.wordCorrections[lineIndex].find(c => c.index === wordIndex);
        if (newToken === originalToken) {
            state.wordCorrections[lineIndex] = state.wordCorrections[lineIndex].filter(c => c.index !== wordIndex);
        } else if (existing) {
            existing.to = newToken;
        } else {
            state.wordCorrections[lineIndex].push({ index: wordIndex, from: originalToken, to: newToken });
        }

        // A word correction automatically marks the line as reviewed
        if (state.lineStatus[lineIndex] === 'unverified' || state.lineStatus[lineIndex] === 'verified') {
            window.setLineStatus(lineIndex, 'corrected');
        }

        // Update the textarea in place (no full re-render -> keeps all lines)
        const textarea = document.getElementById('text-editor-' + lineIndex);
        if (textarea) {
            textarea.value = line.text;
            textarea.dispatchEvent(new Event('input'));
        }

        // Rebuild the word chips for this line
        const wordBar = document.querySelector(`#line-editor-${lineIndex} .word-bar`);
        if (wordBar) {
            const tokens = line.text.split(/\s+/).filter(Boolean);
            wordBar.innerHTML = '';
            (line.words || []).forEach((word, wordIdx) => {
                const chip = document.createElement('span');
                chip.className = 'word-chip';
                chip.textContent = tokens[wordIdx] !== undefined ? tokens[wordIdx] : '';
                chip.dataset.wordIndex = wordIdx;
                const corrections = state.wordCorrections[lineIndex] || [];
                const corrected = corrections.find(c => c.index === wordIdx);
                if (corrected) {
                    chip.classList.add('corrected');
                    chip.title = 'Korrigiert: „' + corrected.from + '" → „' + corrected.to + '"';
                } else {
                    chip.title = 'Doppelklick: Wort korrigieren';
                }
                chip.onclick = (e) => { e.stopPropagation(); window.selectWord(lineIndex, wordIdx); };
                chip.ondblclick = (e) => { e.stopPropagation(); window.correctWord(lineIndex, wordIdx); };
                wordBar.appendChild(chip);
            });
        }
    };

    /**
     * Update the training stats bar (visible counts per status)
     */
    window.updateTrainingStats = function () {
        const state = window.editorState;
        const counts = { unverified: 0, verified: 0, corrected: 0, rejected: 0, saved: 0 };
        state.lines.forEach((_, i) => {
            const s = state.lineStatus[i] || 'unverified';
            counts[s] = (counts[s] || 0) + 1;
            if (state.trainingSaved[i]) counts.saved++;
        });
        const el = document.getElementById('training-stats');
        if (el) {
            el.innerHTML =
                `<span class="ts-item ts-unverified">○ ${counts.unverified} offen</span>` +
                `<span class="ts-item ts-verified">✔ ${counts.verified} bestätigt</span>` +
                `<span class="ts-item ts-corrected">✎ ${counts.corrected} korrigiert</span>` +
                `<span class="ts-item ts-rejected">✖ ${counts.rejected} abgelehnt</span>` +
                `<span class="ts-item ts-saved">🗄 ${counts.saved} im Datensatz</span>`;
        }
    };

    /**
     * Bulk action: mark ALL unverified lines as verified (fast path for
     * pages where the HTR output is already correct).
     */
    window.verifyAllUnverified = function () {
        const state = window.editorState;
        let count = 0;
        state.lines.forEach((line, i) => {
            if ((state.lineStatus[i] || 'unverified') === 'unverified' && line.bbox) {
                window.setLineStatus(i, 'verified');
                count++;
            }
        });
        if (window.updateTrainingStats) window.updateTrainingStats();
        if (count > 0) {
            alert(`${count} Zeilen als korrekt bestätigt. Mit „🗄 Zum Training“ werden sie in den HTR-Datensatz übernommen.`);
        }
    };

    /**
     * Delete an entire line
     */
    window.deleteEntireLine = function (index) {
        const state = window.editorState;

        if (!confirm('Diese Zeile wirklich löschen?')) return;

        if (window.pushToUndo) {
            window.pushToUndo();
        }

        state.lines.splice(index, 1);

        if (window.renderData) {
            window.renderData();
        }
    };

    window.toggleStartFlag = function (lineIndex) {
        const state = window.editorState;
        if (!state.lines || !state.lines[lineIndex]) return;
        state.lines[lineIndex].is_start_flag = !state.lines[lineIndex].is_start_flag;
        if (window.renderData) {
            window.renderData({ lines: state.lines });
        }
    };

    window.toggleEndFlag = function (lineIndex) {
        const state = window.editorState;
        if (!state.lines || !state.lines[lineIndex]) return;
        state.lines[lineIndex].is_end_flag = !state.lines[lineIndex].is_end_flag;
        if (window.renderData) {
            window.renderData({ lines: state.lines });
        }
    };

})(window);
