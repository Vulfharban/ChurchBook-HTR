/**
 * HTR Editor - Utilities
 * Zoom, Pan, Undo/Redo, Filters, etc.
 */

(function (window) {
    'use strict';

    // === Transform & Zoom ===

    window.updateTransform = function () {
        const state = window.editorState;
        const els = window.editorElements;

        els.panLayer.style.transform = `translate(${state.panX}px, ${state.panY}px) scale(${state.zoom})`;
        els.zoomLevelDisplay.textContent = Math.round(state.zoom * 100) + '%';
    };

    window.showAllLines = function () {
        document.querySelectorAll('.line-editor').forEach(el => {
            el.style.display = 'flex';
        });
        window.updateFilterStats(window.editorState.lines.length, window.editorState.lines.length);
    };

    window.zoomIn = function () {
        const state = window.editorState;
        state.zoom *= 1.2;
        window.updateTransform();
    };

    window.zoomOut = function () {
        const state = window.editorState;
        state.zoom /= 1.2;
        if (state.zoom < 0.1) state.zoom = 0.1;
        window.updateTransform();
    };

    window.resetView = function () {
        const state = window.editorState;
        window.fitToScreen();
        state.panX = 0;
        state.panY = 0;
        window.updateTransform();
    };

    window.fitToScreen = function () {
        const state = window.editorState;
        const els = window.editorElements;
        const paneWidth = els.imagePane.clientWidth;
        const imgW = els.sourceImage.naturalWidth;

        if (imgW > 0 && paneWidth > 0) {
            const newZoom = (paneWidth - 40) / imgW;
            state.zoom = Math.min(1.0, Math.max(0.1, newZoom));
            window.updateTransform();
        }
    };

    window.toggleInvert = function () {
        const state = window.editorState;
        const els = window.editorElements;

        state.inverted = !state.inverted;
        if (state.inverted) {
            els.sourceImage.classList.add('inverted');
            els.btnInvert.classList.add('active');
        } else {
            els.sourceImage.classList.remove('inverted');
            els.btnInvert.classList.remove('active');
        }
    };

    // === Undo/Redo ===

    function pushToUndo() {
        const state = window.editorState;
        if (state.isUndoRedo) return;

        const snapshot = JSON.parse(JSON.stringify(state.lines));
        state.undoStack.push(snapshot);
        state.redoStack = [];

        if (state.undoStack.length > 50) {
            state.undoStack.shift();
        }
    }

    window.undo = function () {
        const state = window.editorState;
        if (state.undoStack.length === 0) return;

        state.isUndoRedo = true;
        state.redoStack.push(JSON.parse(JSON.stringify(state.lines)));
        state.lines = state.undoStack.pop();

        if (window.renderData) {
            window.renderData();
        }
        state.isUndoRedo = false;
    };

    window.redo = function () {
        const state = window.editorState;
        if (state.redoStack.length === 0) return;

        state.isUndoRedo = true;
        state.undoStack.push(JSON.parse(JSON.stringify(state.lines)));
        state.lines = state.redoStack.pop();

        if (window.renderData) {
            window.renderData();
        }
        state.isUndoRedo = false;
    };

    // === Filter & Sort ===

    window.toggleFilters = function () {
        const filterControls = document.getElementById('filter-controls');
        if (filterControls.style.display === 'none' || !filterControls.style.display) {
            filterControls.style.display = 'flex';
        } else {
            filterControls.style.display = 'none';
        }
    };

    window.filterByConfidence = function (level) {
        const state = window.editorState;
        let visibleCount = 0;

        document.querySelectorAll('.line-editor').forEach((el, idx) => {
            const line = state.lines[idx];
            if (!line) return;

            const conf = (line.confidence || 0) * 100;
            let show = true;

            if (level === 'low') show = conf < 60;
            else if (level === 'medium') show = conf >= 60 && conf < 80;
            else if (level === 'high') show = conf >= 80;

            el.style.display = show ? 'flex' : 'none';
            if (show) visibleCount++;
        });

        window.updateFilterStats(visibleCount, state.lines.length);
    };

    window.sortLines = function (order) {
        const state = window.editorState;
        pushToUndo();

        const linesCopy = [...state.lines];

        if (order === 'confidence-asc') {
            linesCopy.sort((a, b) => (a.confidence || 0) - (b.confidence || 0));
        } else if (order === 'confidence-desc') {
            linesCopy.sort((a, b) => (b.confidence || 0) - (a.confidence || 0));
        }
        // 'position' = no sort, keep original order

        state.lines = linesCopy;
        if (window.renderData) {
            window.renderData();
        }
    };

    window.updateFilterStats = function (visible, total) {
        const visibleEl = document.getElementById('visible-count');
        const totalEl = document.getElementById('total-count');

        if (visibleEl) visibleEl.textContent = visible;
        if (totalEl) totalEl.textContent = total;
    };

    // === Line Text Update ===

    window.updateLineText = function (index, newText) {
        const state = window.editorState;
        if (state.lines[index]) {
            state.lines[index].text = newText;

            // Text differs from the raw HTR output -> line was manually
            // fixed. Mark as 'corrected' unless the user explicitly
            // rejected the line (rejection wins over everything).
            const original = state.originalText[index] ?? '';
            if (newText.trim() !== original.trim()
                && state.lineStatus[index] !== 'rejected') {
                if (state.lineStatus[index] !== 'corrected') {
                    window.setLineStatus(index, 'corrected');
                }
            }
        }
    };

    // === Keyboard Shortcuts ===

    document.addEventListener('keydown', function (e) {
        // Ctrl+Z: Undo
        if (e.ctrlKey && e.key === 'z' && !e.shiftKey) {
            e.preventDefault();
            window.undo();
        }
        // Ctrl+Y or Ctrl+Shift+Z: Redo
        else if ((e.ctrlKey && e.key === 'y') || (e.ctrlKey && e.shiftKey && e.key === 'z')) {
            e.preventDefault();
            window.redo();
        }
    });

    // Export pushToUndo for other modules
    window.pushToUndo = pushToUndo;

    /**
     * Live Pre-Parser for Kurrent/Sütterlin church book record texts
     * Extracts name, birth/baptism/marriage/death dates, place names
     */
    window.extractEntryMetadata = function (fullText) {
        if (!fullText || typeof fullText !== 'string') return {};

        const data = {};
        const text = fullText.trim();

        // 1. Date Extraction (e.g. "den 14. Mai 1842", "14.05.1842", "am 3. October 1899")
        const months = {
            'januar': '01', 'jänner': '01', 'jan': '01',
            'februar': '02', 'feb': '02',
            'märz': '03', 'maerz': '03', 'mar': '03',
            'april': '04', 'apr': '04',
            'mai': '05',
            'juni': '06', 'jun': '06',
            'juli': '07', 'jul': '07',
            'august': '08', 'aug': '08',
            'september': '09', 'sept': '09', 'sep': '09',
            'oktober': '10', 'october': '10', 'okt': '10',
            'november': '11', 'nov': '11',
            'dezember': '12', 'december': '12', 'dez': '12'
        };

        const dateRegex = /(?:den|am|die)?\s*(\d{1,2})\.?\s+([A-Za-zäöüÄÖÜ]+|\d{1,2}\.?)\s+(\d{4})/i;
        const dateMatch = text.match(dateRegex);
        if (dateMatch) {
            const day = dateMatch[1].padStart(2, '0');
            const monthRaw = dateMatch[2].toLowerCase().replace('.', '');
            const year = dateMatch[3];
            let month = months[monthRaw] || monthRaw.padStart(2, '0');
            if (month.length === 2) {
                data.event_date = `${year}-${month}-${day}`;
            } else {
                data.event_date = `${day}. ${dateMatch[2]} ${year}`;
            }
        }

        // 2. Event Type (Taufe / Geburt / Heirats / Sterbe)
        if (/getauft|geboren|gebohren|taufe/i.test(text)) {
            data.event_type = 'BIRT/BAPM';
        } else if (/gestorben|verstorben|begraben|tod/i.test(text)) {
            data.event_type = 'DEAT';
        } else if (/getraut|heirat|ehe|copulirt|verheirathet/i.test(text)) {
            data.event_type = 'MARR';
        }

        // 3. Name Extraction
        const nameRegex = /(?:kind(?:es)?|getauft|namens|verstorbene[rn]?|verheirathet mit)\s*:?\s*([A-ZÄÖÜ][a-zäöüß]+(?:\s+[A-ZÄÖÜ][a-zäöüß]+){1,2})/i;
        const nameMatch = text.match(nameRegex);
        if (nameMatch) {
            data.name = nameMatch[1].trim();
        }

        // 4. Place Extraction
        const placeRegex = /(?:in|zu|aus|in der Pfarrei)\s+([A-ZÄÖÜ][a-zäöüß]+(?:stadt|dorf|berg|burg|au|ow|ka)?)/i;
        const placeMatch = text.match(placeRegex);
        if (placeMatch) {
            data.place = placeMatch[1].trim();
        }

        return data;
    };

})(window);
