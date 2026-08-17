/**
 * HTR Editor - Mode Management
 * Switches between Reading Mode and Training Mode
 */

(function (window) {
    'use strict';

    /**
     * Switch to Reading Mode
     * - Makes textareas readonly
     * - Hides training tools
     * - Disables drawing modes
     */
    window.switchToReadingMode = function () {
        document.body.classList.add('reading-mode');
        document.getElementById('btn-mode-reading').classList.add('active');
        document.getElementById('btn-mode-training').classList.remove('active');

        // Make all textareas readonly
        document.querySelectorAll('.line-editor textarea').forEach(ta => {
            ta.readOnly = true;
            ta.style.cursor = 'default';
        });

        // Disable drawing modes if active
        if (window.editorState && window.editorState.drawMode) window.toggleDrawMode();
        if (window.editorState && window.editorState.roiMode) window.toggleRoiMode();
        if (window.editorState && window.editorState.editMode) window.toggleEditMode();
    };

    /**
     * Switch to Training Mode
     * - Makes textareas editable
     * - Shows training tools
     */
    window.switchToTrainingMode = function () {
        document.body.classList.remove('reading-mode');
        document.getElementById('btn-mode-reading').classList.remove('active');
        document.getElementById('btn-mode-training').classList.add('active');

        // Make all textareas editable
        document.querySelectorAll('.line-editor textarea').forEach(ta => {
            ta.readOnly = false;
            ta.style.cursor = 'text';
        });
    };

    /**
     * Toggle between modes
     */
    window.toggleEditorMode = function () {
        if (document.body.classList.contains('reading-mode')) {
            window.switchToTrainingMode();
        } else {
            window.switchToReadingMode();
        }
    };

    /**
     * Keyboard shortcut: Ctrl+M to toggle mode
     */
    document.addEventListener('keydown', function (e) {
        if (e.ctrlKey && e.key === 'm') {
            e.preventDefault();
            window.toggleEditorMode();
        }
    });

})(window);
