(() => {
  'use strict';

  /**
   * Lightweight in-memory undo stack for editor block/line actions.
   * Each entry stores a cloned snapshot of the affected block.
   */
  function createUndoStack(maxSteps) {
    const limit = Math.max(1, Number(maxSteps) || 10);
    const items = [];

    return {
      push(label, block) {
        if (!block) return;
        items.push({
          label: String(label || ''),
          blockId: Number(block.id),
          snapshot: JSON.parse(JSON.stringify(block)),
        });
        if (items.length > limit) {
          items.shift();
        }
      },
      pop() {
        return items.length > 0 ? items.pop() : null;
      },
      clear() {
        items.length = 0;
      },
      size() {
        return items.length;
      },
    };
  }

  window.HTR_EDITOR_UNDO = { createUndoStack };
})();
