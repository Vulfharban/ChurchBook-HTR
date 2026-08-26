/**
 * HTR Editor - Events Module
 * Mouse and keyboard event handlers
 */

(function (window) {
    'use strict';

    /**
     * Initialize all event listeners
     */
    window.initializeEvents = function () {
        const state = window.editorState;
        const els = window.editorElements;

        // === Image Pane Events ===

        els.imagePane.addEventListener('mousedown', handleMouseDown);
        window.addEventListener('mousemove', handleMouseMove);
        window.addEventListener('mouseup', handleMouseUp);
        els.imagePane.addEventListener('wheel', handleWheel, { passive: false });

        // === SVG Overlay Events (for drawing) ===

        els.overlaySvg.addEventListener('click', handleOverlayClick);
        els.overlaySvg.addEventListener('dblclick', handleOverlayDoubleClick);

        // === Keyboard Shortcuts ===

        document.addEventListener('keydown', handleKeyDown);
    };

    // === Mouse Event Handlers ===

    function handleMouseDown(e) {
        const state = window.editorState;
        const els = window.editorElements;

        // ROI Mode: Start drawing rectangle
        if (state.roiMode) {
            state.isDrawingRoi = true;
            const rect = els.sourceImage.getBoundingClientRect();
            state.roiStart = {
                x: (e.clientX - rect.left) / state.zoom,
                y: (e.clientY - rect.top) / state.zoom
            };
            e.preventDefault();
            return;
        }

        // Normal Pan: Start dragging
        if (e.target.tagName !== 'INPUT' && e.target.tagName !== 'TEXTAREA') {
            state.isDragging = true;
            state.lastX = e.clientX;
            state.lastY = e.clientY;
            e.preventDefault();
        }
    }

    function handleMouseMove(e) {
        const state = window.editorState;
        const els = window.editorElements;

        // ROI Mode: Update rectangle
        if (state.isDrawingRoi) {
            const rect = els.sourceImage.getBoundingClientRect();
            const currentX = (e.clientX - rect.left) / state.zoom;
            const currentY = (e.clientY - rect.top) / state.zoom;

            state.roi = {
                x: Math.min(state.roiStart.x, currentX),
                y: Math.min(state.roiStart.y, currentY),
                w: Math.abs(currentX - state.roiStart.x),
                h: Math.abs(currentY - state.roiStart.y)
            };

            if (window.renderBaselines) {
                window.renderBaselines();
            }
            return;
        }

        // Normal Pan: Update pan position
        if (state.isDragging) {
            const dx = e.clientX - state.lastX;
            const dy = e.clientY - state.lastY;

            state.panX += dx;
            state.panY += dy;
            state.lastX = e.clientX;
            state.lastY = e.clientY;

            if (window.updateTransform) {
                window.updateTransform();
            }
        }
    }

    function handleMouseUp(e) {
        const state = window.editorState;

        // ROI Mode: Finish drawing
        if (state.isDrawingRoi) {
            state.isDrawingRoi = false;
            console.log('ROI selected:', state.roi);
        }

        // Normal Pan: Stop dragging
        state.isDragging = false;
    }

    function handleWheel(e) {
        const state = window.editorState;

        e.preventDefault();

        const delta = e.deltaY > 0 ? 0.9 : 1.1;
        state.zoom *= delta;

        if (state.zoom < 0.1) state.zoom = 0.1;
        if (state.zoom > 10) state.zoom = 10;

        if (window.updateTransform) {
            window.updateTransform();
        }
    }

    // === SVG Overlay Events ===

    function handleOverlayClick(e) {
        const state = window.editorState;

        // Draw Mode: Add point to current baseline
        if (state.drawMode && window.handleAddLinePoint) {
            window.handleAddLinePoint(e);
        }
    }

    function handleOverlayDoubleClick(e) {
        const state = window.editorState;

        // Draw Mode: Finish baseline
        if (state.drawMode && window.createNewBaseline) {
            window.createNewBaseline();
        }
    }

    // === Keyboard Shortcuts ===

    function handleKeyDown(e) {
        const state = window.editorState;

        // Escape: Cancel current mode
        if (e.key === 'Escape') {
            if (state.drawMode && window.toggleDrawMode) {
                window.toggleDrawMode();
            }
            if (state.roiMode && window.toggleRoiMode) {
                window.toggleRoiMode();
            }
            if (state.editMode && window.toggleEditMode) {
                window.toggleEditMode();
            }
        }

        // Delete: Remove selected line (when focused)
        if (e.key === 'Delete') {
            const activeElement = document.activeElement;
            if (activeElement && activeElement.tagName === 'TEXTAREA') {
                const lineEditor = activeElement.closest('.line-editor');
                if (lineEditor) {
                    const index = parseInt(lineEditor.id.replace('line-editor-', ''));
                    if (!isNaN(index) && window.deleteEntireLine) {
                        window.deleteEntireLine(index);
                    }
                }
            }
        }

        // B: Toggle baseline mode
        if (e.key === 'b' && !e.ctrlKey && !e.altKey) {
            if (document.activeElement.tagName !== 'TEXTAREA' && document.activeElement.tagName !== 'INPUT') {
                if (window.toggleBaselineMode) {
                    window.toggleBaselineMode();
                }
            }
        }

        // S: Toggle Start-Flag for active line
        if ((e.key === 's' || e.key === 'S') && !e.ctrlKey) {
            if (document.activeElement.tagName !== 'TEXTAREA' && document.activeElement.tagName !== 'INPUT') {
                const idx = state.activeLineIndex !== undefined ? state.activeLineIndex : 0;
                if (window.toggleStartFlag) {
                    window.toggleStartFlag(idx);
                }
            }
        }

        // E: Toggle edit mode (in baseline mode) OR toggle End-Flag for active line
        if ((e.key === 'e' || e.key === 'E') && !e.ctrlKey) {
            if (document.activeElement.tagName !== 'TEXTAREA' && document.activeElement.tagName !== 'INPUT') {
                if (state.baselineMode && window.toggleEditMode) {
                    window.toggleEditMode();
                } else if (window.toggleEndFlag) {
                    const idx = state.activeLineIndex !== undefined ? state.activeLineIndex : 0;
                    window.toggleEndFlag(idx);
                }
            }
        }

        // D: Toggle draw mode (when in baseline mode)
        if (e.key === 'd' && !e.ctrlKey && !e.altKey) {
            if (document.activeElement.tagName !== 'TEXTAREA' && document.activeElement.tagName !== 'INPUT') {
                if (state.baselineMode && window.toggleDrawMode) {
                    window.toggleDrawMode();
                }
            }
        }

        // +/-: Zoom
        if (e.key === '+' || e.key === '=') {
            if (window.zoomIn) {
                window.zoomIn();
            }
        }
        if (e.key === '-' || e.key === '_') {
            if (window.zoomOut) {
                window.zoomOut();
            }
        }

        // 0: Reset view
        if (e.key === '0' && !e.ctrlKey) {
            if (window.resetView) {
                window.resetView();
            }
        }

        // Ctrl+S: Save
        if (e.ctrlKey && e.key === 's') {
            e.preventDefault();
            if (window.saveCorrections) {
                window.saveCorrections();
            }
        }
    }

})(window);
