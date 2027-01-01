(() => {
  'use strict';

  const utils = window.HTR_EDITOR_UTILS || {};
  const clamp = utils.clamp || ((v, lo, hi) => Math.max(lo, Math.min(hi, v)));

  function relPointIn(el, ev) {
    if (!el) return { x: 0, y: 0 };
    const r = el.getBoundingClientRect();
    return {
      x: clamp((ev.clientX - r.left) / Math.max(r.width, 1), 0, 1),
      y: clamp((ev.clientY - r.top) / Math.max(r.height, 1), 0, 1),
    };
  }

  function ensureLineBaseline(ln) {
    if (!Array.isArray(ln.baseline) || ln.baseline.length < 2) {
      const x = Number(ln.x) || 0;
      const y = Number(ln.y) || 0;
      const w = Number(ln.w) || 0.2;
      const h = Number(ln.h) || 0.03;
      const by = clamp(y + h, 0, 1);
      ln.baseline = [[clamp(x, 0, 1), by], [clamp(x + w, 0, 1), by]];
    }
    return ln.baseline;
  }

  function insertBaselinePoint(pts, p) {
    let insertAt = pts.length;
    let bestDist = Infinity;
    for (let i = 0; i < pts.length - 1; i++) {
      const ax = Number(pts[i][0]), ay = Number(pts[i][1]);
      const bx = Number(pts[i + 1][0]), by = Number(pts[i + 1][1]);
      const dx = bx - ax, dy = by - ay;
      const lenSq = Math.max(dx * dx + dy * dy, 1e-9);
      const t = clamp(((p.x - ax) * dx + (p.y - ay) * dy) / lenSq, 0, 1);
      const cx = ax + t * dx, cy = ay + t * dy;
      const d = (p.x - cx) ** 2 + (p.y - cy) ** 2;
      if (d < bestDist) { bestDist = d; insertAt = i + 1; }
    }
    pts.splice(insertAt, 0, [p.x, p.y]);
    return insertAt;
  }

  function syncLineBoxFromBaseline(ln, pts) {
    const xs = pts.map((q) => Number(q[0]));
    const ys = pts.map((q) => Number(q[1]));
    const minY = Math.min(...ys);
    const maxY = Math.max(...ys);
    if (!ln._baseH) {
      ln._baseH = Math.max(0.016, Math.min(0.045, Number(ln.h || 0.022)));
    }
    const baseH = ln._baseH;
    ln.x = Math.min(...xs);
    ln.w = Math.max(0.02, Math.max(...xs) - ln.x);
    ln.y = clamp(minY - baseH, 0, 1);
    ln.h = clamp((maxY + baseH * 0.35) - ln.y, baseH, 1 - ln.y);
  }

  window.HTR_EDITOR_CANVAS = {
    relPointIn,
    ensureLineBaseline,
    insertBaselinePoint,
    syncLineBoxFromBaseline,
  };
})();
