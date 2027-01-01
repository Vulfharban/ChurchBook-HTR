(() => {
  'use strict';

  const utils = window.HTR_EDITOR_UTILS || {};
  const canvasMod = window.HTR_EDITOR_CANVAS || {};
  const clamp = utils.clamp || ((v, lo, hi) => Math.max(lo, Math.min(hi, v)));
  const tr = utils.tr || ((k, fallback) => fallback || k);
  const ensureLineBaseline = canvasMod.ensureLineBaseline;
  const insertBaselinePoint = canvasMod.insertBaselinePoint;
  const syncLineBoxFromBaseline = canvasMod.syncLineBoxFromBaseline;

  function renderBaselines(overlay, activeBlock, ctx) {
    if (!overlay || !activeBlock || !Array.isArray(activeBlock.lines) || activeBlock.lines.length === 0) return;
    const svgNS = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(svgNS, 'svg');
    svg.setAttribute('class', 'htr-baseline-svg');
    svg.setAttribute('viewBox', '0 0 1000 1000');
    svg.setAttribute('preserveAspectRatio', 'none');

    activeBlock.lines.forEach((ln, lineIdx) => {
      const pts = ensureLineBaseline(ln);
      const pathStr = pts.map((p) => `${(Number(p[0]) * 1000).toFixed(1)},${(Number(p[1]) * 1000).toFixed(1)}`).join(' ');

      const poly = document.createElementNS(svgNS, 'polyline');
      poly.setAttribute('class', 'htr-baseline-path');
      poly.setAttribute('points', pathStr);

      const hit = document.createElementNS(svgNS, 'polyline');
      hit.setAttribute('class', 'htr-baseline-hit');
      hit.setAttribute('points', pathStr);
      hit.setAttribute('title', `Z${lineIdx + 1}: Klick = neuen Ankerpunkt setzen & ziehen | Rechtsklick = Zeile löschen`);
      hit.addEventListener('mousedown', (ev) => {
        if (ev.button !== 0 || ctx.isDrawMode()) return;
        ev.stopPropagation();
        ev.preventDefault();
        ctx.pushUndo(tr('undo_action_anchor', 'Ankerpunkt auf Z:n', { n: lineIdx + 1 }));
        const p = ctx.relPoint(ev);
        const insertedIdx = insertBaselinePoint(pts, p);
        ln.baseline = pts;
        syncLineBoxFromBaseline(ln, pts);
        ctx.renderOverlay();
        if (ctx.isZoomOpen()) ctx.renderZoomBaselines(activeBlock);
        ctx.setStatus(`Ankerpunkt auf Z${lineIdx + 1} gesetzt — direkt ziehen zum Verschieben (Rechtsklick auf Punkt löscht).`, true);
        function onMove(mv) {
          const mp = ctx.relPoint(mv);
          pts[insertedIdx] = [mp.x, mp.y];
          ln.baseline = pts;
          syncLineBoxFromBaseline(ln, pts);
          ctx.renderOverlay();
          if (ctx.isZoomOpen()) ctx.renderZoomBaselines(activeBlock);
        }
        function onUp() {
          window.removeEventListener('mousemove', onMove);
          window.removeEventListener('mouseup', onUp);
        }
        window.addEventListener('mousemove', onMove);
        window.addEventListener('mouseup', onUp);
      });
      hit.addEventListener('contextmenu', (ev) => {
        ev.preventDefault();
        ev.stopPropagation();
        if (confirm(`Zeile Z${lineIdx + 1} wirklich löschen?`)) {
          ctx.pushUndo(tr('undo_action_line_del', 'Zeile Z:n gelöscht', { n: lineIdx + 1 }));
          activeBlock.lines.splice(lineIdx, 1);
          ctx.renderAll();
          ctx.setStatus(tr('line_deleted_undo', 'Zeile Z:n gelöscht (Strg+Z macht rückgängig).', { n: lineIdx + 1 }), true);
        }
      });

      svg.appendChild(poly);
      svg.appendChild(hit);

      pts.forEach((pt, pi) => {
        const c = document.createElementNS(svgNS, 'circle');
        c.setAttribute('class', 'htr-baseline-pt');
        c.setAttribute('cx', (Number(pt[0]) * 1000).toFixed(1));
        c.setAttribute('cy', (Number(pt[1]) * 1000).toFixed(1));
        c.setAttribute('r', '8');

        c.addEventListener('mousedown', (ev) => {
          if (ev.button !== 0 || ctx.isDrawMode()) return;
          ev.stopPropagation();
          ev.preventDefault();
          ctx.pushUndo(tr('undo_action_line_edit', 'Linie Z:n angepasst', { n: lineIdx + 1 }));
          function onMove(mv) {
            const p = ctx.relPoint(mv);
            pts[pi] = [p.x, p.y];
            ln.baseline = pts;
            syncLineBoxFromBaseline(ln, pts);
            ctx.renderOverlay();
            if (ctx.isZoomOpen()) ctx.renderZoomBaselines(activeBlock);
          }
          function onUp() {
            window.removeEventListener('mousemove', onMove);
            window.removeEventListener('mouseup', onUp);
          }
          window.addEventListener('mousemove', onMove);
          window.addEventListener('mouseup', onUp);
        });

        c.addEventListener('contextmenu', (ev) => {
          ev.preventDefault();
          ev.stopPropagation();
          if (pts.length <= 2) {
            ctx.setStatus('Eine Zeile benötigt mindestens 2 Punkte.', false);
            return;
          }
          pts.splice(pi, 1);
          ln.baseline = pts;
          ctx.renderOverlay();
          if (ctx.isZoomOpen()) ctx.renderZoomBaselines(activeBlock);
        });
        svg.appendChild(c);
      });
    });

    overlay.appendChild(svg);
  }

  function renderZoomBaselines(zoomSvg, zoomStage, zoomCanvas, b, ctx) {
    if (!zoomSvg || !zoomStage) return;
    zoomSvg.innerHTML = '';
    if (!b || !Array.isArray(b.lines) || b.lines.length === 0) return;

    const svgNS = 'http://www.w3.org/2000/svg';
    const bx = Number(b.x), by = Number(b.y);
    const bw = Math.max(Number(b.w), 0.01), bh = Math.max(Number(b.h), 0.01);

    const rect = zoomStage.getBoundingClientRect();
    const vw = Math.max(100, Math.round(rect.width || zoomCanvas?.width || 1000));
    const vh = Math.max(60, Math.round(rect.height || zoomCanvas?.height || 240));
    zoomSvg.setAttribute('viewBox', `0 0 ${vw} ${vh}`);
    zoomSvg.setAttribute('preserveAspectRatio', 'none');

    function relZoomPoint(ev) {
      const r = zoomStage.getBoundingClientRect();
      const lx = clamp((ev.clientX - r.left) / Math.max(r.width, 1), 0, 1);
      const ly = clamp((ev.clientY - r.top) / Math.max(r.height, 1), 0, 1);
      return { x: clamp(bx + lx * bw, 0, 1), y: clamp(by + ly * bh, 0, 1) };
    }

    b.lines.forEach((ln, lineIdx) => {
      const pts = ensureLineBaseline(ln);
      const toLocal = (p) => [
        ((Number(p[0]) - bx) / bw) * vw,
        ((Number(p[1]) - by) / bh) * vh,
      ];
      const pathStr = pts.map((p) => {
        const [lx, ly] = toLocal(p);
        return `${lx.toFixed(1)},${ly.toFixed(1)}`;
      }).join(' ');

      const poly = document.createElementNS(svgNS, 'polyline');
      poly.setAttribute('class', 'htr-baseline-path');
      poly.setAttribute('points', pathStr);

      const hit = document.createElementNS(svgNS, 'polyline');
      hit.setAttribute('class', 'htr-baseline-hit');
      hit.setAttribute('points', pathStr);
      hit.setAttribute('title', `Z${lineIdx + 1}: Doppelklick = neuen Ankerpunkt (blau) setzen | Endpunkte (orange) & Anker ziehen | Rechtsklick = Zeile löschen`);
      hit.addEventListener('dblclick', (ev) => {
        ev.stopPropagation();
        ev.preventDefault();
        ctx.pushUndo(tr('undo_action_anchor', 'Ankerpunkt auf Z:n', { n: lineIdx + 1 }));
        const p = relZoomPoint(ev);
        insertBaselinePoint(pts, p);
        ln.baseline = pts;
        syncLineBoxFromBaseline(ln, pts);
        ctx.renderOverlay();
        renderZoomBaselines(zoomSvg, zoomStage, zoomCanvas, b, ctx);
        ctx.setStatus(`Neuer Ankerpunkt (blau) auf Z${lineIdx + 1} gesetzt — ziehen zum Biegen, Rechtsklick auf Punkt löscht.`, true);
      });
      hit.addEventListener('contextmenu', (ev) => {
        ev.preventDefault();
        ev.stopPropagation();
        if (confirm(`Zeile Z${lineIdx + 1} wirklich löschen?`)) {
          ctx.pushUndo(tr('undo_action_line_del', 'Zeile Z:n gelöscht', { n: lineIdx + 1 }));
          b.lines.splice(lineIdx, 1);
          ctx.renderAll();
          ctx.setStatus(tr('line_deleted_undo', 'Zeile Z:n gelöscht (Strg+Z macht rückgängig).', { n: lineIdx + 1 }), true);
        }
      });

      const [lblX, lblY] = toLocal(pts[0]);
      const lbl = document.createElementNS(svgNS, 'text');
      lbl.setAttribute('class', 'htr-baseline-label');
      lbl.setAttribute('x', Math.max(4, lblX - 28).toFixed(1));
      lbl.setAttribute('y', (lblY + 6).toFixed(1));
      lbl.textContent = `Z${lineIdx + 1}`;

      zoomSvg.appendChild(poly);
      zoomSvg.appendChild(hit);
      zoomSvg.appendChild(lbl);

      pts.forEach((pt, pi) => {
        const [lx, ly] = toLocal(pt);
        const isEnd = (pi === 0 || pi === pts.length - 1);
        const c = document.createElementNS(svgNS, 'circle');
        c.setAttribute('class', isEnd ? 'htr-baseline-pt-end' : 'htr-baseline-pt-mid');
        c.setAttribute('cx', lx.toFixed(1));
        c.setAttribute('cy', ly.toFixed(1));
        c.setAttribute('r', isEnd ? '9' : '8');
        c.setAttribute('title', isEnd
          ? `Z${lineIdx + 1} ${pi === 0 ? 'Anfang' : 'Ende'}: Ziehen zum Kürzen/Ausrichten`
          : `Z${lineIdx + 1} Ankerpunkt: Ziehen zum Biegen | Rechtsklick = Punkt löschen`);
        c.addEventListener('mousedown', (ev) => {
          if (ev.button !== 0) return;
          ev.stopPropagation();
          ev.preventDefault();
          ctx.pushUndo(tr('undo_action_line_edit', 'Linie Z:n angepasst', { n: lineIdx + 1 }));
          function onMove(mv) {
            const p = relZoomPoint(mv);
            pts[pi] = [p.x, p.y];
            ln.baseline = pts;
            syncLineBoxFromBaseline(ln, pts);
            ctx.renderOverlay();
            renderZoomBaselines(zoomSvg, zoomStage, zoomCanvas, b, ctx);
          }
          function onUp() {
            window.removeEventListener('mousemove', onMove);
            window.removeEventListener('mouseup', onUp);
          }
          window.addEventListener('mousemove', onMove);
          window.addEventListener('mouseup', onUp);
        });
        c.addEventListener('contextmenu', (ev) => {
          ev.preventDefault();
          ev.stopPropagation();
          if (pts.length <= 2) {
            ctx.setStatus('Eine Zeile benötigt mindestens 2 Punkte.', false);
            return;
          }
          pts.splice(pi, 1);
          ln.baseline = pts;
          ctx.renderOverlay();
          renderZoomBaselines(zoomSvg, zoomStage, zoomCanvas, b, ctx);
        });
        zoomSvg.appendChild(c);
      });
    });
  }

  window.HTR_EDITOR_BASELINES = {
    renderBaselines,
    renderZoomBaselines,
  };
})();
