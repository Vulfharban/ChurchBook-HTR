/**
 * HTR Editor - Core Module
 * State management and initialization
 */

(function (window) {
    'use strict';

    // === Configuration ===
    window.API_URLS = {
        json: window.HTR_JSON_URL || '',
        save: window.HTR_SAVE_URL || '',
        // Active-Learning loop: submits corrected/verified/rejected lines
        // to the training dataset (server-side crop + deskew).
        corrections: window.HTR_CORRECTIONS_URL || ''
    };
    window.HTR_SOURCE_FILENAME = window.HTR_SOURCE_FILENAME || '';
    window.HTR_SCRIPT_TYPE = window.HTR_SCRIPT_TYPE || 'kurrent';

    // Line statuses (must match LineCorrectionService::STATUS_*)
    window.HTR_LINE_STATUS = {
        UNVERIFIED: 'unverified',
        VERIFIED: 'verified',
        CORRECTED: 'corrected',
        REJECTED: 'rejected'
    };

    // === Global State ===
    window.editorState = {
        zoom: 1,
        panX: 0,
        panY: 0,
        isDragging: false,
        lastX: 0,
        lastY: 0,
        inverted: false,
        lines: [],
        // Active-Learning state (keyed by global line index):
        //   lineStatus[i]       -> 'unverified' | 'verified' | 'corrected' | 'rejected'
        //   wordCorrections[i]  -> [{index, from, to}, ...] (only words the user changed)
        //   originalText[i]     -> raw HTR output (for diffing + training labels)
        lineStatus: {},
        wordCorrections: {},
        originalText: {},
        // Lines already persisted to the training dataset (per line index)
        trainingSaved: {},
        baselineMode: false,
        editMode: false,
        showPolygons: true,
        draggedPoint: null,
        draggedLineIndex: null,
        mouseStartPos: null,
        undoStack: [],
        redoStack: [],
        isUndoRedo: false,
        drawMode: false,
        currentDrawPoints: [],
        // Active-Learning: currently selected word ({lineIndex, wordIndex} or null)
        selectedWord: null,
        roiMode: false,
        isDrawingRoi: false,
        roiStart: null,
        roi: null
    };

    // === DOM Elements ===
    window.editorElements = {
        panLayer: null,
        imagePane: null,
        sourceImage: null,
        overlaySvg: null,
        textLines: null,
        zoomLevelDisplay: null,
        btnInvert: null,
        btnBaseline: null,
        btnEdit: null,
        btnDraw: null,
        btnRoi: null
    };

    /**
     * Initialize editor after DOM is ready
     */
    window.initializeEditor = function () {
        // Cache DOM elements
        const els = window.editorElements;
        els.panLayer = document.getElementById('pan-layer');
        els.imagePane = document.getElementById('image-pane');
        els.sourceImage = document.getElementById('source-image');
        els.overlaySvg = document.getElementById('overlay-svg');
        els.textLines = document.getElementById('text-lines');
        els.zoomLevelDisplay = document.getElementById('zoom-level');
        els.btnInvert = document.getElementById('btn-invert');
        els.btnBaseline = document.getElementById('btn-baseline');
        els.btnEdit = document.getElementById('btn-edit');
        els.btnDraw = document.getElementById('btn-draw');
        els.btnRoi = document.getElementById('btn-roi');

        // Initialize SVG overlay
        if (els.sourceImage.complete) {
            initOverlay();
        } else {
            els.sourceImage.addEventListener('load', initOverlay);
        }
    };

    /**
     * Initialize SVG overlay dimensions
     */
    function initOverlay() {
        const els = window.editorElements;
        const imgWidth = els.sourceImage.naturalWidth;
        const imgHeight = els.sourceImage.naturalHeight;

        els.overlaySvg.setAttribute('width', imgWidth);
        els.overlaySvg.setAttribute('height', imgHeight);
        els.overlaySvg.setAttribute('viewBox', `0 0 ${imgWidth} ${imgHeight}`);
        els.overlaySvg.setAttribute('preserveAspectRatio', 'xMidYMid meet');

        console.log(`SVG initialized: ${imgWidth}x${imgHeight}`);

        // Load data
        if (window.loadData) {
            window.loadData();
        }
    }

    /**
     * Load JSON data from server
     */
    window.loadData = function () {
        fetch(window.API_URLS.json)
            .then(res => res.json())
            .then(data => {
                console.log('Loaded data:', data);
                // Seed the Active-Learning state from the raw HTR output.
                // original_text is written by the Rust engine; fall back to
                // the current text for legacy JSON files.
                if (window.renderData) {
                    window.renderData(data);
                }
                // Refresh the Active-Learning stats bar after initial load
                if (window.updateTrainingStats) window.updateTrainingStats();
                const state = window.editorState;
                state.lines.forEach((line, i) => {
                    state.originalText[i] =
                        (typeof line.original_text === 'string' && line.original_text.length > 0)
                            ? line.original_text
                            : (line.text || '');
                    if (!state.lineStatus[i]) {
                        state.lineStatus[i] = window.HTR_LINE_STATUS.UNVERIFIED;
                    }
                    if (!state.wordCorrections[i]) {
                        state.wordCorrections[i] = [];
                    }
                });
            })
            .catch(err => {
                console.error('Failed to load data:', err);
                const els = window.editorElements;
                if (els.textLines) {
                    els.textLines.innerHTML = '<div style="padding:20px; color:#e74c3c;">Fehler beim Laden der Daten.</div>';
                }
            });
    };

    /**
     * Save JSON data to server
     */
    window.saveCorrections = function () {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const payload = {
            lines: window.editorState.lines,
            roi: window.editorState.roi
        };

        fetch(window.API_URLS.save, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(payload)
        })
            .then(res => {
                if (res.ok) alert('Gespeichert!');
                else alert('Fehler beim Speichern');
            })
            .catch(err => {
                console.error(err);
                alert('Netzwerkfehler');
            });
    };

    /**
     * Submit corrected/verified/rejected lines to the training dataset.
     * Only sends lines whose status is 'verified', 'corrected' or 'rejected'
     * and which have not been saved before (state.trainingSaved).
     *
     * @returns {Promise<object|null>} server summary or null on error
     */
    window.saveLineCorrections = function () {
        const state = window.editorState;
        const eligible = [];

        state.lines.forEach((line, i) => {
            const status = state.lineStatus[i] || window.HTR_LINE_STATUS.UNVERIFIED;
            if (status === window.HTR_LINE_STATUS.UNVERIFIED) return;
            if (state.trainingSaved[i]) return;
            if (!line.bbox || line.bbox.length !== 4) return;

            eligible.push({
                bbox: { x: line.bbox[0], y: line.bbox[1], w: line.bbox[2], h: line.bbox[3] },
                baseline: line.baseline || [],
                original_text: state.originalText[i] || line.text || '',
                corrected_text: line.text || '',
                status: status,
                word_corrections: state.wordCorrections[i] || []
            });
        });

        if (eligible.length === 0) {
            alert('Keine markierten Zeilen gefunden.\n\nMarkieren Sie Zeilen im Training-Modus mit ' +
                '„✔ Bestätigen“ oder „✖ Ablehnen“ (oder korrigieren Sie den Text).');
            return Promise.resolve(null);
        }

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const payload = {
            filename: window.HTR_SOURCE_FILENAME,
            script_type: window.HTR_SCRIPT_TYPE,
            lines: eligible
        };

        return fetch(window.API_URLS.corrections, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(payload)
        })
            .then(res => res.json())
            .then(data => {
                // Mark as saved (index by order is not stable across edits,
                // so we mark by matching bbox signature)
                if (data && data.success) {
                    eligible.forEach((line, k) => {
                        const result = (data.results || [])[k];
                        if (result && result.success) {
                            const sig = bboxSignature(line.bbox);
                            state.lines.forEach((l, i) => {
                                if (!state.trainingSaved[i] && l.bbox &&
                                    bboxSignature({ x: l.bbox[0], y: l.bbox[1], w: l.bbox[2], h: l.bbox[3] }) === sig) {
                                    state.trainingSaved[i] = true;
                                }
                            });
                        }
                    });
                    if (window.updateTrainingStats) window.updateTrainingStats();
                }
                return data;
            })
            .catch(err => {
                console.error('saveLineCorrections failed:', err);
                alert('Netzwerkfehler beim Speichern der Trainingsdaten.');
                return null;
            });
    };

    /**
     * Stable signature of a bbox (for matching server results back to lines)
     */
    function bboxSignature(b) {
        return [b.x, b.y, b.w, b.h].map(v => Math.round((v || 0) * 10) / 10).join('|');
    }

    /**
     * Toolbar wrapper: submit corrections with user feedback (loading +
     * result summary).
     */
    window.runSaveLineCorrections = function () {
        const btn = document.getElementById('btn-save-training');
        const original = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Übernehme…';
        }

        window.saveLineCorrections().then(data => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = original;
            }
            if (!data) return;

            if (data.success) {
                const s = data.summary || {};
                const stats = (data.dataset_stats && data.dataset_stats.scripts) || {};
                let total = 0;
                for (const key in stats) total += (stats[key].sample_count || 0);
                alert(
                    '✔ Trainingsdaten übernommen\n\n' +
                    `Neu:         ${s.created || 0}\n` +
                    `Aktualisiert: ${s.updated || 0}\n` +
                    `Übersprungen: ${s.skipped || 0} (bereits vorhanden)\n` +
                    `Abgelehnt:    ${s.rejected || 0}\n` +
                    `Fehler:       ${s.errors || 0}\n\n` +
                    `Datensatz gesamt: ${total} Zeilen`
                );
            } else {
                alert('Fehler: ' + (data.error || 'Unbekannter Fehler'));
            }
        });
    };

    /**
     * Navigate to import review
     */
    window.startDirectImport = function () {
        const reviewUrl = window.HTR_IMPORT_URL || '';
        if (reviewUrl) {
            window.location.href = reviewUrl;
        }
    };

})(window);
