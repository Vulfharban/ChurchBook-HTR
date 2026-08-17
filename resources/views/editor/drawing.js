/**
 * HTR Editor - Drawing Module
 * Baseline drawing, ROI selection, and editing
 */

(function (window) {
    'use strict';

    // === Toggle Drawing Modes ===

    window.toggleBaselineMode = function () {
        const state = window.editorState;
        const els = window.editorElements;

        state.baselineMode = !state.baselineMode;

        if (state.baselineMode) {
            els.btnBaseline.classList.add('active');
            els.btnEdit.style.display = 'inline-block';
            els.btnDraw.style.display = 'inline-block';
            if (window.renderBaselines) {
                window.renderBaselines();
            }
        } else {
            els.btnBaseline.classList.remove('active');
            els.btnEdit.style.display = 'none';
            els.btnDraw.style.display = 'none';
            window.clearBaselines();
        }
    };

    window.toggleEditMode = function () {
        const state = window.editorState;
        const els = window.editorElements;

        state.editMode = !state.editMode;

        if (state.editMode) {
            els.btnEdit.classList.add('active');
            els.btnEdit.textContent = '✏️ Fertig';

            // Disable draw mode if active
            state.drawMode = false;
            els.btnDraw.classList.remove('active', 'btn-drawing');
            document.body.classList.remove('draw-mode');
            els.overlaySvg.classList.remove('draw-mode');

            if (window.renderBaselines) {
                window.renderBaselines();
            }
        } else {
            els.btnEdit.classList.remove('active');
            els.btnEdit.textContent = '✏️ Bearbeiten';
            state.draggedPoint = null;
            if (window.renderBaselines) {
                window.renderBaselines();
            }
        }
    };

    window.toggleDrawMode = function () {
        const state = window.editorState;
        const els = window.editorElements;

        state.drawMode = !state.drawMode;

        if (state.drawMode) {
            els.btnDraw.classList.add('active', 'btn-drawing');
            document.body.classList.add('draw-mode');
            els.overlaySvg.classList.add('draw-mode');

            // Disable edit mode if active
            state.editMode = false;
            els.btnEdit.classList.remove('active');
            els.btnEdit.textContent = '✏️ Bearbeiten';

            state.currentDrawPoints = [];
            if (window.renderBaselines) {
                window.renderBaselines();
            }
        } else {
            els.btnDraw.classList.remove('active', 'btn-drawing');
            document.body.classList.remove('draw-mode');
            els.overlaySvg.classList.remove('draw-mode');
            state.currentDrawPoints = [];
            if (window.renderBaselines) {
                window.renderBaselines();
            }
        }
    };

    window.toggleRoiMode = function () {
        const state = window.editorState;
        const els = window.editorElements;

        state.roiMode = !state.roiMode;
        els.btnRoi.classList.toggle('active', state.roiMode);
        document.body.classList.toggle('roi-mode', state.roiMode);
        els.overlaySvg.classList.toggle('roi-mode', state.roiMode);

        if (state.roiMode) {
            state.drawMode = false;
            state.editMode = false;
            els.btnDraw.classList.remove('active', 'btn-drawing');
            els.btnEdit.classList.remove('active');
            document.body.classList.remove('draw-mode');
            els.overlaySvg.classList.remove('draw-mode');
        }
    };

    // === Baseline Drawing ===

    window.handleAddLinePoint = function (event) {
        const state = window.editorState;
        const els = window.editorElements;

        if (!state.drawMode) return;

        const rect = els.sourceImage.getBoundingClientRect();
        const x = (event.clientX - rect.left) / state.zoom;
        const y = (event.clientY - rect.top) / state.zoom;

        state.currentDrawPoints.push([x, y]);

        if (window.renderBaselines) {
            window.renderBaselines();
        }
    };

    window.createNewBaseline = function () {
        const state = window.editorState;

        if (state.currentDrawPoints.length < 2) {
            alert('Mindestens 2 Punkte nötig für eine Baseline!');
            return;
        }

        if (window.pushToUndo) {
            window.pushToUndo();
        }

        // Calculate bbox from points
        const xs = state.currentDrawPoints.map(p => p[0]);
        const ys = state.currentDrawPoints.map(p => p[1]);
        const minX = Math.min(...xs);
        const maxX = Math.max(...xs);
        const minY = Math.min(...ys);
        const maxY = Math.max(...ys);

        const newLine = {
            text: '',
            confidence: 0.0,
            bbox: [minX, minY, maxX - minX, maxY - minY],
            baseline: state.currentDrawPoints,
            polygon: [
                [minX, minY],
                [maxX, minY],
                [maxX, maxY],
                [minX, maxY]
            ]
        };

        state.lines.push(newLine);
        state.currentDrawPoints = [];

        if (window.renderData) {
            window.renderData();
        }
        if (window.renderBaselines) {
            window.renderBaselines();
        }
    };

    // === Baseline Point Editing ===

    window.startDragPoint = function (lineIndex, pointIndex, event) {
        const state = window.editorState;

        if (window.pushToUndo) {
            window.pushToUndo();
        }

        state.draggedPoint = { lineIndex, pointIndex };
        state.isDragging = false; // Disable pan while dragging point

        document.addEventListener('mousemove', window.dragPoint);
        document.addEventListener('mouseup', window.endDragPoint);

        event.preventDefault();
    };

    window.dragPoint = function (event) {
        const state = window.editorState;
        const els = window.editorElements;

        if (!state.draggedPoint) return;

        const { lineIndex, pointIndex } = state.draggedPoint;
        const line = state.lines[lineIndex];

        if (!line || !line.baseline) return;

        const imageRect = els.sourceImage.getBoundingClientRect();
        const mouseX = (event.clientX - imageRect.left) / state.zoom;
        const mouseY = (event.clientY - imageRect.top) / state.zoom;

        line.baseline[pointIndex] = [mouseX, mouseY];

        if (window.renderBaselines) {
            window.renderBaselines();
        }
    };

    window.endDragPoint = function () {
        const state = window.editorState;

        state.draggedPoint = null;
        document.removeEventListener('mousemove', window.dragPoint);
        document.removeEventListener('mouseup', window.endDragPoint);
    };

    window.deleteBaselinePoint = function (lineIndex, pointIndex) {
        const state = window.editorState;
        const line = state.lines[lineIndex];

        if (!line || !line.baseline || line.baseline.length <= 2) {
            alert('Eine Baseline braucht mindestens 2 Punkte!');
            return;
        }

        if (window.pushToUndo) {
            window.pushToUndo();
        }

        line.baseline.splice(pointIndex, 1);

        if (window.renderBaselines) {
            window.renderBaselines();
        }
    };

    // === Helper Functions ===

    window.clearBaselines = function () {
        const els = window.editorElements;
        els.overlaySvg.querySelectorAll('.baseline, .baseline-point, .roi-rect, .temp-draw-point').forEach(el => el.remove());
    };

    window.generateBaselineFromBbox = function (bbox) {
        if (!bbox || bbox.length < 4) return [[0, 0], [100, 0]];

        const [x, y, w, h] = bbox;
        const baselineY = y + h * 0.8; // 80% down from top

        return [
            [x, baselineY],
            [x + w, baselineY]
        ];
    };

})(window);
