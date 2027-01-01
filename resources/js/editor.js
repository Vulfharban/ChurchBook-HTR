(() => {
  'use strict';

  const cfg = window.HTR_EDITOR;
  if (!cfg) return;

  const blocks = cfg.blocks || [];
  let activeIndex = 0;
  if (cfg.initialBlockId && Number(cfg.initialBlockId) > 0) {
    const foundIdx = blocks.findIndex((b) => Number(b.id) === Number(cfg.initialBlockId));
    if (foundIdx >= 0) activeIndex = foundIdx;
  }
  let drawMode = false;

  const overlay = document.getElementById('htr-overlay');
  const canvasWrap = document.querySelector('.htr-canvas-wrap');
  const paneLeft = document.querySelector('.htr-pane-left');
  const blockListEl = document.getElementById('htr-block-list');
  const highlightEl = document.getElementById('htr-highlight-preview');
  const textEl = document.getElementById('htr-block-text');
  const typeEl = document.getElementById('htr-block-type');
  const fieldsEl = document.getElementById('htr-structured-fields');
  const lineListEl = document.getElementById('htr-line-list');
  const statusEl = document.getElementById('htr-editor-status');
  const familyEl = document.getElementById('htr-family-xref');
  const personEl = document.getElementById('htr-person-xref');
  const drawToggleBtn = document.getElementById('htr-draw-toggle');
  const deleteBtn = document.getElementById('htr-delete-block');
  const scanImg = document.getElementById('htr-scan-img');
  const zoomBox = document.getElementById('htr-zoom-box');
  const zoomCanvas = document.getElementById('htr-zoom-canvas');
  const zoomSvg = document.getElementById('htr-zoom-svg');
  const zoomStage = document.getElementById('htr-zoom-stage');
  const zoomPct = document.getElementById('htr-zoom-pct');
  const zoomLabel = document.getElementById('htr-zoom-label');
  const zoomToggleBtn = document.getElementById('htr-zoom-toggle');
  const providerLabel = document.getElementById('htr-provider-label');
  const helpModal = document.getElementById('htr-help-modal');
  let zoomOpen = true;
  let zoomScale = 1.0;
  let pageZoom = 1.0;
  let lastFocusedTextTarget = textEl;
  textEl?.addEventListener('focus', () => { lastFocusedTextTarget = textEl; });

  const utils = window.HTR_EDITOR_UTILS || {};
  const escHtml = utils.escHtml || ((s) => String(s ?? ''));
  const clamp = utils.clamp || ((v, lo, hi) => Math.max(lo, Math.min(hi, v)));
  const detectSexFromText = utils.detectSexFromText || (() => '');
  const normalizeSexValue = utils.normalizeSexValue || ((v) => String(v || '').trim().toUpperCase());
  const tr = utils.tr || ((k, fallback) => fallback || k);

  // Undo stack for block/line geometry & structural actions (Ctrl+Z outside text inputs)
  const undoStack = window.HTR_EDITOR_UNDO ? window.HTR_EDITOR_UNDO.createUndoStack(10) : null;
  function pushUndo(label) {
    if (undoStack) undoStack.push(label, blocks[activeIndex]);
  }
  function performUndo() {
    if (!undoStack) return;
    const entry = undoStack.pop();
    if (!entry) {
      setStatus(tr('undo_empty', 'Nichts zum Rückgängigmachen vorhanden.'), false);
      return;
    }
    const idx = blocks.findIndex((x) => Number(x.id) === Number(entry.blockId));
    if (idx < 0) {
      setStatus(tr('undo_missing_block', 'Rückgängig übersprungen: Block existiert nicht mehr (:count übrig).', { count: undoStack.size() }), false);
      return;
    }
    blocks[idx] = entry.snapshot;
    activeIndex = idx;
    renderAll();
    setStatus(tr('undo_done', 'Rückgängig: :label (:count Schritte übrig).', { label: entry.label, count: undoStack.size() }), true);
  }

  // Main church-book scan pane mouse-wheel zoom (100% - 500%, anchored at cursor)
  if (paneLeft && canvasWrap && scanImg) {
    const pageZoomBar = document.createElement('div');
    pageZoomBar.className = 'htr-page-zoom-bar';
    pageZoomBar.innerHTML = `
      <button type="button" id="htr-pz-out" title="Verkleinern">−</button>
      <span id="htr-pz-pct" title="Klicken für 100 %">100%</span>
      <button type="button" id="htr-pz-in" title="Vergrößern">+</button>
    `;
    paneLeft.insertBefore(pageZoomBar, paneLeft.firstChild);
    const pzPct = pageZoomBar.querySelector('#htr-pz-pct');

    function applyPageZoom(nextZoom, clientX, clientY) {
      const clamped = Math.max(1.0, Math.min(5.0, Math.round(nextZoom * 20) / 20));
      if (clamped === pageZoom && nextZoom !== 1.0) return;

      const paneRect = paneLeft.getBoundingClientRect();
      const wrapRect = canvasWrap.getBoundingClientRect();
      const anchorX = typeof clientX === 'number' ? clientX : (paneRect.left + paneRect.width / 2);
      const anchorY = typeof clientY === 'number' ? clientY : (paneRect.top + paneRect.height / 2);
      const relX = wrapRect.width > 0 ? (anchorX - wrapRect.left) / wrapRect.width : 0.5;
      const relY = wrapRect.height > 0 ? (anchorY - wrapRect.top) / wrapRect.height : 0.5;

      pageZoom = clamped;
      if (pageZoom <= 1.001) {
        pageZoom = 1.0;
        canvasWrap.style.width = '';
        canvasWrap.style.maxWidth = '100%';
        scanImg.style.width = '';
        scanImg.style.maxWidth = '100%';
      } else {
        canvasWrap.style.maxWidth = 'none';
        canvasWrap.style.width = (pageZoom * 100) + '%';
        scanImg.style.maxWidth = 'none';
        scanImg.style.width = '100%';
      }
      if (pzPct) pzPct.textContent = Math.round(pageZoom * 100) + '%';

      // Keep the point under the cursor anchored after resizing
      const newWrapRect = canvasWrap.getBoundingClientRect();
      if (pageZoom > 1.0) {
        paneLeft.scrollLeft += (newWrapRect.left + relX * newWrapRect.width) - anchorX;
        paneLeft.scrollTop += (newWrapRect.top + relY * newWrapRect.height) - anchorY;
      } else {
        paneLeft.scrollLeft = 0;
        paneLeft.scrollTop = 0;
      }
    }

    canvasWrap.addEventListener('wheel', (ev) => {
      ev.preventDefault();
      const factor = ev.deltaY < 0 ? 1.18 : (1 / 1.18);
      applyPageZoom(pageZoom * factor, ev.clientX, ev.clientY);
    }, { passive: false });

    pageZoomBar.querySelector('#htr-pz-in')?.addEventListener('click', () => applyPageZoom(pageZoom * 1.25));
    pageZoomBar.querySelector('#htr-pz-out')?.addEventListener('click', () => applyPageZoom(pageZoom / 1.25));
    pzPct?.addEventListener('click', () => applyPageZoom(1.0));
  }

  function setStatus(msg, ok = true) {
    if (!statusEl) return;
    statusEl.className = 'htr-toast ' + (ok ? 'ok' : 'err');
    statusEl.textContent = msg;
    statusEl.style.display = 'block';
    if (!ok) {
      statusEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
  }

  function relPoint(ev) {
    const r = canvasWrap.getBoundingClientRect();
    return {
      x: clamp((ev.clientX - r.left) / Math.max(r.width, 1), 0, 1),
      y: clamp((ev.clientY - r.top) / Math.max(r.height, 1), 0, 1),
    };
  }

  function renderHighlight(text, entities) {
    const ALLOWED = new Set(['person', 'date', 'entry_type']);
    let html = escHtml(text || '');
    const tokens = [];
    (entities || []).forEach((e) => {
      if (!ALLOWED.has(e.entity_type) || !e.value) return;
      String(e.value).split(',').forEach((part) => {
        const clean = part.trim();
        if (clean.length > 1) {
          tokens.push({ entity_type: e.entity_type, value: clean });
        }
      });
    });
    tokens.sort((a, b) => b.value.length - a.value.length);

    const seen = new Set();
    tokens.forEach((ent) => {
      const key = ent.entity_type + '::' + ent.value;
      if (seen.has(key)) return;
      seen.add(key);
      const escaped = escHtml(ent.value);
      const pattern = escaped.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\s+/g, '\\s+');
      if (escaped && pattern) {
        html = html.replace(new RegExp(pattern, 'g'), `<span class="htr-hl-${ent.entity_type}">$&</span>`);
      }
    });
    return html || '<em style="color:#94a3b8">Noch kein Text erkannt – bitte manuell eintragen.</em>';
  }

  function startDragBlock(ev, idx, mode) {
    if (drawMode) return;
    ev.stopPropagation();
    ev.preventDefault();
    activeIndex = idx;
    const b = blocks[idx];
    const start = relPoint(ev);
    let undoPushed = false;
    const orig = { x: Number(b.x), y: Number(b.y), w: Number(b.w), h: Number(b.h) };
    const origLines = (b.lines || []).map((ln) => ({
      x: Number(ln.x),
      y: Number(ln.y),
      baseline: Array.isArray(ln.baseline) ? ln.baseline.map((pt) => [Number(pt[0]), Number(pt[1])]) : null,
    }));

    function onMove(mv) {
      if (!undoPushed) {
        pushUndo(mode === 'move' ? tr('undo_action_move', 'Block verschoben') : tr('undo_action_resize', 'Blockgröße geändert'));
        undoPushed = true;
      }
      const p = relPoint(mv);
      const dx = p.x - start.x;
      const dy = p.y - start.y;
      if (mode === 'move') {
        const nextX = clamp(orig.x + dx, 0, 1 - orig.w);
        const nextY = clamp(orig.y + dy, 0, 1 - orig.h);
        const appliedDx = nextX - orig.x;
        const appliedDy = nextY - orig.y;
        b.x = nextX;
        b.y = nextY;
        (b.lines || []).forEach((ln, li) => {
          ln.x = clamp(origLines[li].x + appliedDx, 0, 1);
          ln.y = clamp(origLines[li].y + appliedDy, 0, 1);
          if (origLines[li].baseline) {
            ln.baseline = origLines[li].baseline.map((pt) => [clamp(pt[0] + appliedDx, 0, 1), clamp(pt[1] + appliedDy, 0, 1)]);
          }
        });
      } else {
        b.w = clamp(orig.w + dx, 0.03, 1 - b.x);
        b.h = clamp(orig.h + dy, 0.03, 1 - b.y);
      }
      renderOverlay();
    }

    function onUp() {
      window.removeEventListener('mousemove', onMove);
      window.removeEventListener('mouseup', onUp);
      renderAll();
    }

    window.addEventListener('mousemove', onMove);
    window.addEventListener('mouseup', onUp);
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

  function renderBaselines(activeBlock) {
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

      // Wide invisible hit-area so clicking anywhere near the line inserts & drags a new anchor point
      const hit = document.createElementNS(svgNS, 'polyline');
      hit.setAttribute('class', 'htr-baseline-hit');
      hit.setAttribute('points', pathStr);
      hit.setAttribute('title', `Z${lineIdx + 1}: Klick = neuen Ankerpunkt setzen & ziehen | Rechtsklick = Zeile löschen`);
      hit.addEventListener('mousedown', (ev) => {
        if (ev.button !== 0 || drawMode) return;
        ev.stopPropagation();
        ev.preventDefault();
        pushUndo(tr('undo_action_anchor', 'Ankerpunkt auf Z:n', { n: lineIdx + 1 }));
        const p = relPoint(ev);
        const insertedIdx = insertBaselinePoint(pts, p);
        ln.baseline = pts;
        syncLineBoxFromBaseline(ln, pts);
        renderOverlay();
        if (zoomOpen) renderZoomBaselines(activeBlock);
        setStatus(`Ankerpunkt auf Z${lineIdx + 1} gesetzt — direkt ziehen zum Verschieben (Rechtsklick auf Punkt löscht).`, true);
        function onMove(mv) {
          const mp = relPoint(mv);
          pts[insertedIdx] = [mp.x, mp.y];
          ln.baseline = pts;
          syncLineBoxFromBaseline(ln, pts);
          renderOverlay();
          if (zoomOpen) renderZoomBaselines(activeBlock);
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
          pushUndo(tr('undo_action_line_del', 'Zeile Z:n gelöscht', { n: lineIdx + 1 }));
          activeBlock.lines.splice(lineIdx, 1);
          renderAll();
          setStatus(tr('line_deleted_undo', 'Zeile Z:n gelöscht (Strg+Z macht rückgängig).', { n: lineIdx + 1 }), true);
        }
      });

      svg.appendChild(poly);
      svg.appendChild(hit);

      // Draggable control points (right-click removes if > 2 points)
      pts.forEach((pt, pi) => {
        const c = document.createElementNS(svgNS, 'circle');
        c.setAttribute('class', 'htr-baseline-pt');
        c.setAttribute('cx', (Number(pt[0]) * 1000).toFixed(1));
        c.setAttribute('cy', (Number(pt[1]) * 1000).toFixed(1));
        c.setAttribute('r', '8');

        c.addEventListener('mousedown', (ev) => {
          if (ev.button !== 0 || drawMode) return;
          ev.stopPropagation();
          ev.preventDefault();
          pushUndo(tr('undo_action_line_edit', 'Linie Z:n angepasst', { n: lineIdx + 1 }));
          function onMove(mv) {
            const p = relPoint(mv);
            pts[pi] = [p.x, p.y];
            ln.baseline = pts;
            syncLineBoxFromBaseline(ln, pts);
            renderOverlay();
            if (zoomOpen) renderZoomBaselines(activeBlock);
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
            setStatus('Eine Zeile benötigt mindestens 2 Punkte.', false);
            return;
          }
          pts.splice(pi, 1);
          ln.baseline = pts;
          renderOverlay();
          if (zoomOpen) renderZoomBaselines(activeBlock);
        });
        svg.appendChild(c);
      });
    });

    overlay.appendChild(svg);
  }

  function renderOverlay() {
    if (!overlay) return;
    overlay.innerHTML = '';
    blocks.forEach((b, idx) => {
      const rect = document.createElement('div');
      rect.className = 'htr-block-rect' + (idx === activeIndex ? ' active' : '');
      rect.style.left = (b.x * 100) + '%';
      rect.style.top = (b.y * 100) + '%';
      rect.style.width = (b.w * 100) + '%';
      rect.style.height = (b.h * 100) + '%';
      rect.innerHTML = `<span class="htr-block-label">#${idx + 1}${idx === activeIndex ? ' ' + escHtml(b.side) : ''}</span>`;

      rect.addEventListener('mousedown', (ev) => startDragBlock(ev, idx, 'move'));

      if (idx === activeIndex && !drawMode) {
        const handle = document.createElement('div');
        handle.className = 'htr-resize-handle';
        handle.addEventListener('mousedown', (ev) => startDragBlock(ev, idx, 'resize'));
        rect.appendChild(handle);
      }

      if (idx !== activeIndex) {
        (b.lines || []).forEach((ln) => {
          const lEl = document.createElement('div');
          lEl.className = 'htr-line-rect';
          lEl.style.left = (((Number(ln.x) - Number(b.x)) / Math.max(Number(b.w), 0.01)) * 100) + '%';
          lEl.style.top = (((Number(ln.y) - Number(b.y)) / Math.max(Number(b.h), 0.01)) * 100) + '%';
          lEl.style.width = ((Number(ln.w) / Math.max(Number(b.w), 0.01)) * 100) + '%';
          lEl.style.height = ((Number(ln.h) / Math.max(Number(b.h), 0.01)) * 100) + '%';
          rect.appendChild(lEl);
        });
      }
      overlay.appendChild(rect);
    });
    if (blocks[activeIndex] && !drawMode) {
      renderBaselines(blocks[activeIndex]);
    }
  }

  function renderBlockTabs() {
    if (!blockListEl) return;
    blockListEl.innerHTML = '';
    blocks.forEach((b, idx) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      const isActive = idx === activeIndex;
      btn.className = 'htr-btn ' + (isActive ? '' : 'htr-btn-secondary');
      const hasSug = !!b.pending_suggestion;
      const suffix = hasSug ? ' !' : (b.status === 'imported' ? ' ✓' : (b.status === 'edited' ? ' •' : ''));
      const assName = String(b.assigned_user_name || '').trim();
      const assInitial = assName ? ` [${assName.charAt(0).toUpperCase()}]` : '';
      btn.textContent = `#${idx + 1}${suffix}${assInitial}`;
      if (hasSug) {
        btn.style.background = isActive ? '#ea580c' : '#ffedd5';
        btn.style.color = isActive ? '#ffffff' : '#9a3412';
        btn.style.borderColor = isActive ? '#c2410c' : '#f97316';
        btn.style.fontWeight = '700';
        const replDesc = Array.isArray(b.pending_replacements) && b.pending_replacements.length > 0
          ? b.pending_replacements.map((r) => `${r.from} → ${r.to}`).join(', ')
          : 'geänderte Stelle';
        btn.title = `Vorschlag für unleserliches Wort: ${replDesc} (bitte speichern oder verwerfen)`;
      } else {
        const baseTitle = b.status === 'imported'
          ? 'In Webtrees importiert'
          : (b.status === 'edited' ? 'Gespeichert / bearbeitet (noch nicht importiert)' : 'Offen / noch nicht gespeichert');
        btn.title = assName ? `${baseTitle} · Bearbeiter/in: ${assName}` : baseTitle;
      }
      btn.addEventListener('click', () => { activeIndex = idx; renderAll(); });
      blockListEl.appendChild(btn);
    });
  }

  function renderSuggestionBar(b) {
    let bar = document.getElementById('htr-suggestion-bar');
    if (!b || !b.pending_suggestion) {
      if (bar) bar.style.display = 'none';
      return;
    }
    if (!bar && highlightEl && highlightEl.parentNode) {
      bar = document.createElement('div');
      bar.id = 'htr-suggestion-bar';
      bar.style.cssText = 'margin:0 0 10px 0;padding:8px 10px;background:#ffedd5;border:1px solid #f97316;border-radius:6px;color:#9a3412;font-size:12px;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;';
      highlightEl.parentNode.insertBefore(bar, highlightEl);
    }
    if (!bar) return;
    const replText = Array.isArray(b.pending_replacements) && b.pending_replacements.length > 0
      ? b.pending_replacements.map((r) => `${escHtml(r.from)} → <strong>${escHtml(r.to)}</strong>`).join(' · ')
      : 'Unleserliches Wort ergänzt';
    bar.innerHTML = `
      <span>⚠ <strong>Vorschlag:</strong> ${replText}</span>
      <span style="display:inline-flex;gap:6px">
        <button type="button" class="htr-btn" id="htr-sug-accept" style="padding:3px 9px;font-size:12px;background:#ea580c;border-color:#c2410c">Speichern</button>
        <button type="button" class="htr-btn htr-btn-secondary" id="htr-sug-discard" style="padding:3px 9px;font-size:12px">Verwerfen</button>
      </span>
    `;
    bar.style.display = 'flex';
    bar.querySelector('#htr-sug-accept')?.addEventListener('click', () => saveActiveBlock());
    bar.querySelector('#htr-sug-discard')?.addEventListener('click', async () => {
      const prevSug = b.pending_suggestion;
      const prevRepl = b.pending_replacements;
      const prevTxtBackup = b.prev_text_before_suggestion;
      const prevEntBackup = b.prev_entities_before_suggestion;
      const curText = textEl.value;
      const curEnt = b.entities;

      if (typeof prevTxtBackup === 'string') {
        textEl.value = prevTxtBackup;
        b.corrected_text = prevTxtBackup;
      }
      if (Array.isArray(prevEntBackup)) {
        b.entities = prevEntBackup;
        renderFields(b);
      }
      const ok = await saveActiveBlock();
      if (!ok) {
        textEl.value = curText;
        b.corrected_text = curText;
        b.entities = curEnt;
        b.pending_suggestion = prevSug;
        b.pending_replacements = prevRepl;
        b.prev_text_before_suggestion = prevTxtBackup;
        b.prev_entities_before_suggestion = prevEntBackup;
        renderAll();
        return;
      }
      renderAll();
      setStatus('Vorschlag verworfen — ursprünglicher Text wiederhergestellt.', true);
    });
  }

  function getEntityValue(block, entityType, role) {
    const matches = (block.entities || []).filter((e) => e.entity_type === entityType && (!role || e.role === role));
    if (entityType === 'date') {
      return matches.map((m) => (m.normalized_value && String(m.normalized_value).trim() !== '') ? m.normalized_value : m.value).join(', ');
    }
    return matches.map((m) => m.value).join(', ');
  }

  const baptPlaceStorageKey = 'htr_last_bapt_place_' + (cfg.tree || 'default');
  const yearStorageKey = 'htr_last_year_' + (cfg.tree || 'default');
  const entryNoStorageKey = 'htr_last_entry_no_' + (cfg.tree || 'default');
  const bookPageStorageKey = 'htr_last_book_page_' + (cfg.tree || 'default');
  const yearEl = document.getElementById('htr-entry-year');
  const entryNoEl = document.getElementById('htr-entry-no');
  const bookPageEl = document.getElementById('htr-book-page');
  const qualityEl = document.getElementById('htr-quality');
  const sourceXrefEl = document.getElementById('htr-source-xref');

  const defaultSourceXref = sourceXrefEl ? sourceXrefEl.value.trim() : '';
  let lastRenderedBlockId = null;

  function blockMetaKey(blockId) {
    return 'htr_block_meta_' + String(blockId);
  }

  function saveCurrentBlockMeta() {
    const b = blocks[activeIndex];
    if (!b || !b.id) return;
    try {
      localStorage.setItem(blockMetaKey(b.id), JSON.stringify({
        book_page: bookPageEl ? bookPageEl.value.trim() : '',
        year: yearEl ? yearEl.value.trim() : '',
        entry_no: entryNoEl ? entryNoEl.value.trim() : '',
        quality: qualityEl ? qualityEl.value.trim() : 'mäßig lesbar',
        source_xref: sourceXrefEl ? sourceXrefEl.value.trim() : '',
        person_xref: personEl ? personEl.value.trim() : '',
        family_xref: familyEl ? familyEl.value.trim() : '',
      }));
    } catch (_) {}
  }

  function restoreBlockMeta(b) {
    if (!b || !b.id) return;
    let saved = null;
    try {
      const raw = localStorage.getItem(blockMetaKey(b.id));
      if (raw) saved = JSON.parse(raw);
    } catch (_) { saved = null; }

    if (saved && typeof saved === 'object') {
      if (bookPageEl) bookPageEl.value = String(saved.book_page ?? '');
      if (yearEl) yearEl.value = String(saved.year ?? '');
      if (entryNoEl) entryNoEl.value = String(saved.entry_no ?? '');
      if (qualityEl && saved.quality) qualityEl.value = String(saved.quality);
      if (sourceXrefEl) sourceXrefEl.value = String(saved.source_xref ?? defaultSourceXref);
      if (personEl) personEl.value = String(saved.person_xref ?? '');
      if (familyEl) familyEl.value = String(saved.family_xref ?? '');
    } else {
      // Fresh/unsaved block: use sticky defaults for page/year/next entry_no, keep optional links clean
      try {
        if (bookPageEl) bookPageEl.value = (localStorage.getItem(bookPageStorageKey) || '').trim();
        if (yearEl) yearEl.value = (localStorage.getItem(yearStorageKey) || '').trim();
        if (entryNoEl) entryNoEl.value = (localStorage.getItem(entryNoStorageKey) || '').trim();
      } catch (_) {}
      if (qualityEl) qualityEl.value = 'mäßig lesbar';
      if (sourceXrefEl) sourceXrefEl.value = defaultSourceXref;
      if (personEl) personEl.value = '';
      if (familyEl) familyEl.value = '';
    }
  }

  [bookPageEl, yearEl, entryNoEl, qualityEl, sourceXrefEl, personEl, familyEl].forEach((el) => {
    el?.addEventListener('change', saveCurrentBlockMeta);
    el?.addEventListener('input', saveCurrentBlockMeta);
  });

  bookPageEl?.addEventListener('change', () => {
    try {
      const v = bookPageEl.value.trim();
      if (v !== '') localStorage.setItem(bookPageStorageKey, v);
      else localStorage.removeItem(bookPageStorageKey);
    } catch (_) {}
  });
  yearEl?.addEventListener('change', () => {
    try {
      const v = yearEl.value.trim();
      if (v !== '') localStorage.setItem(yearStorageKey, v);
      else localStorage.removeItem(yearStorageKey);
    } catch (_) {}
  });
  entryNoEl?.addEventListener('change', () => {
    try {
      const v = entryNoEl.value.trim();
      if (v !== '') localStorage.setItem(entryNoStorageKey, v);
      else localStorage.removeItem(entryNoStorageKey);
    } catch (_) {}
  });

  function getSavedBaptPlace() {
    try { return (localStorage.getItem(baptPlaceStorageKey) || '').trim(); } catch (_) { return ''; }
  }
  function saveBaptPlace(val) {
    try {
      const v = String(val || '').trim();
      if (v !== '') localStorage.setItem(baptPlaceStorageKey, v);
    } catch (_) {}
  }

  const placesDatalist = document.getElementById('htr-places-datalist');
  const placeCache = new Map();
  let placeTimer = null;

  function fetchPlaceSuggestions(query) {
    if (!placesDatalist || !cfg.searchPlacesUrl) return;
    const q = String(query || '').trim();
    if (q.length < 2) {
      return;
    }
    const apply = (list) => {
      placesDatalist.innerHTML = '';
      list.forEach((p) => {
        const opt = document.createElement('option');
        opt.value = p;
        placesDatalist.appendChild(opt);
      });
    };
    const key = q.toLowerCase();
    if (placeCache.has(key)) {
      apply(placeCache.get(key));
      return;
    }
    clearTimeout(placeTimer);
    placeTimer = setTimeout(async () => {
      try {
        const sep = cfg.searchPlacesUrl.includes('?') ? '&' : '?';
        const res = await fetch(cfg.searchPlacesUrl + sep + 'q=' + encodeURIComponent(q));
        const data = await res.json().catch(() => ({}));
        if (data && Array.isArray(data.places)) {
          placeCache.set(key, data.places);
          apply(data.places);
        }
      } catch (_) {}
    }, 180);
  }

  function renderFields(block) {
    if (!fieldsEl) return;
    const schema = (cfg.entryTypes && cfg.entryTypes[block.entry_type] && cfg.entryTypes[block.entry_type].fields) || [];
    fieldsEl.innerHTML = '';
    const savedBaptPlace = getSavedBaptPlace();
    schema.forEach((f) => {
      const wrap = document.createElement('div');
      wrap.className = 'htr-field';
      let val = getEntityValue(block, f.entity_type, f.role);
      // Sticky default Taufort until the user picks a different one
      if (f.key === 'bapt_place' && val.trim() === '' && savedBaptPlace !== '') {
        val = savedBaptPlace;
      }
      if (f.key === 'sex') {
        let selVal = normalizeSexValue(val);
        if (selVal === '') {
          const srcTxt = String((block && (block.corrected_text || block.raw_text)) || '');
          selVal = detectSexFromText(srcTxt, block && block.entry_type);
        }
        const reqBorder = selVal === '' ? '#dc3545' : '#d9dee7';
        wrap.innerHTML = `<label style="font-weight:600">${escHtml(f.label)} <span style="color:#dc3545;font-size:11px">(${escHtml(tr('sex_required_badge', 'Pflichtfeld'))})</span></label><select data-key="${escHtml(f.key)}" data-etype="${escHtml(f.entity_type)}" data-role="${escHtml(f.role)}" required style="width:100%;padding:7px 8px;border:1.5px solid ${reqBorder};border-radius:6px;font-size:13px"><option value=""${selVal === '' ? ' selected' : ''}>${escHtml(tr('sex_select_placeholder', '— bitte auswählen (Pflicht) —'))}</option><option value="M"${selVal === 'M' ? ' selected' : ''}>${escHtml(tr('sex_m', 'Männlich (M)'))}</option><option value="F"${selVal === 'F' ? ' selected' : ''}>${escHtml(tr('sex_f', 'Weiblich (F)'))}</option><option value="U"${selVal === 'U' ? ' selected' : ''}>${escHtml(tr('sex_u', 'Unbekannt (U)'))}</option></select>`;
        const selEl = wrap.querySelector('select');
        if (selEl) {
          selEl.addEventListener('change', () => {
            selEl.style.borderColor = selEl.value.trim() === '' ? '#dc3545' : '#d9dee7';
          });
        }
        fieldsEl.appendChild(wrap);
        return;
      }
      const listAttr = f.entity_type === 'place' ? ' list="htr-places-datalist"' : '';
      wrap.innerHTML = `<label>${escHtml(f.label)}</label><input type="text" data-key="${escHtml(f.key)}" data-etype="${escHtml(f.entity_type)}" data-role="${escHtml(f.role)}" value="${escHtml(val)}"${listAttr}>`;
      const inp = wrap.querySelector('input');
      if (f.entity_type === 'place') {
        inp.addEventListener('input', () => fetchPlaceSuggestions(inp.value));
        inp.addEventListener('focus', () => {
          if (inp.value.trim().length >= 2) fetchPlaceSuggestions(inp.value);
        });
      }
      if (f.key === 'bapt_place') {
        inp.placeholder = 'z. B. Plate (bleibt gemerkt)';
        inp.addEventListener('change', () => saveBaptPlace(inp.value));
      }
      fieldsEl.appendChild(wrap);
    });
  }

  function collectFieldsFromUI(block) {
    const map = {};
    const entities = [];
    const schemaPairs = new Set();
    fieldsEl.querySelectorAll('input[data-key], select[data-key]').forEach((inp) => {
      const val = inp.value.trim();
      const etype = inp.dataset.etype;
      const role = inp.dataset.role;
      schemaPairs.add(etype + '::' + role);
      map[inp.dataset.key] = val;
      if (val !== '') {
        entities.push({ entity_type: etype, role, value: val });
      }
    });
    // Keep entry_type & any extra recognized entities not covered by schema inputs
    (block.entities || []).forEach((e) => {
      const key = e.entity_type + '::' + (e.role || '');
      if (!schemaPairs.has(key)) {
        entities.push(e);
      }
    });
    return { map, entities };
  }

  function syncBlockTextFromLines(block) {
    if (!block || !Array.isArray(block.lines) || block.lines.length === 0) return;
    const joined = block.lines.map((l) => String(l.text || '').trim()).filter(Boolean).join('\n');
    block.corrected_text = joined;
    if (textEl) textEl.value = joined;
    if (highlightEl) highlightEl.innerHTML = renderHighlight(joined, block.entities);
  }

  function renderLines(block) {
    if (!lineListEl) return;
    lineListEl.innerHTML = '';
    const lines = block.lines || [];
    if (lines.length === 0) {
      lineListEl.innerHTML = '<div style="font-size:12px;color:#647084">Keine einzelnen Zeilen hinterlegt. Nutze „+ Zeile“ oder „Zeilen erkennen“.</div>';
      return;
    }
    lines.forEach((ln, idx) => {
      const row = document.createElement('div');
      row.className = 'htr-line-item';
      row.innerHTML = `<span>Z${idx + 1}</span><input type="text" value="${escHtml(ln.text || '')}" placeholder="Zeilentext"><button type="button" class="htr-btn htr-btn-secondary htr-ocr-line" title="Nur den Text DIESER Zeile lesen (Linie/Ankerpunkte bleiben erhalten)">↻</button><button type="button" class="htr-btn htr-btn-secondary htr-del-line" title="Zeile löschen">×</button>`;
      const lineInp = row.querySelector('input');
      if (idx === 0 && (!lastFocusedTextTarget || lastFocusedTextTarget === textEl || !document.body.contains(lastFocusedTextTarget))) {
        lastFocusedTextTarget = lineInp;
      }
      lineInp.addEventListener('focus', () => {
        lastFocusedTextTarget = lineInp;
      });
      lineInp.addEventListener('input', (ev) => {
        ln.text = ev.target.value;
        syncBlockTextFromLines(block);
      });
      row.querySelector('.htr-ocr-line').addEventListener('click', async () => {
        if (!cfg.recognizeLineUrl) return;
        const btn = row.querySelector('.htr-ocr-line');
        const provider = document.getElementById('htr-provider-select')?.value || '';
        btn.disabled = true;
        setStatus(`Lese Text von Zeile Z${idx + 1} (Linie bleibt unverändert)…`, true);
        try {
          const res = await fetch(cfg.recognizeLineUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken || '' },
            body: JSON.stringify({
              _csrf: cfg.csrfToken || '',
              block_id: block.id,
              provider,
              x: Number(ln.x || block.x),
              y: Number(ln.y || block.y),
              w: Number(ln.w || block.w),
              h: Number(ln.h || 0.03),
              baseline: Array.isArray(ln.baseline) ? ln.baseline : [],
            }),
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.success) {
            setStatus(data.error || `Zeile Z${idx + 1} konnte nicht gelesen werden.`, false);
          } else {
            ln.text = data.text;
            lineInp.value = data.text;
            syncBlockTextFromLines(block);
            setStatus(`Zeile Z${idx + 1} über „${data.provider}“ erkannt (Linie unverändert).`, true);
          }
        } catch (err) {
          setStatus('Netzwerkfehler: ' + (err && err.message ? err.message : String(err)), false);
        } finally {
          btn.disabled = false;
        }
      });
      row.querySelector('.htr-del-line').addEventListener('click', () => {
        if (lastFocusedTextTarget === lineInp) lastFocusedTextTarget = textEl;
        pushUndo(tr('undo_action_line_del', 'Zeile Z:n gelöscht', { n: idx + 1 }));
        block.lines.splice(idx, 1);
        syncBlockTextFromLines(block);
        renderAll();
        setStatus(tr('line_deleted_undo', 'Zeile Z:n gelöscht (Strg+Z macht rückgängig).', { n: idx + 1 }), true);
      });
      lineListEl.appendChild(row);
    });
  }

  function renderZoomBaselines(b) {
    if (!zoomSvg || !zoomStage) return;
    zoomSvg.innerHTML = '';
    if (!b || !Array.isArray(b.lines) || b.lines.length === 0) return;

    const svgNS = 'http://www.w3.org/2000/svg';
    const bx = Number(b.x), by = Number(b.y);
    const bw = Math.max(Number(b.w), 0.01), bh = Math.max(Number(b.h), 0.01);

    // Use real rendered pixel dimensions for viewBox so circular handles are NEVER squished
    // into 1px slivers on wide, short baptism entry blocks!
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
        const p = relZoomPoint(ev);
        insertBaselinePoint(pts, p);
        ln.baseline = pts;
        syncLineBoxFromBaseline(ln, pts);
        renderOverlay();
        renderZoomBaselines(b);
        setStatus(`Neuer Ankerpunkt (blau) auf Z${lineIdx + 1} gesetzt — ziehen zum Biegen, Rechtsklick auf Punkt löscht.`, true);
      });
      hit.addEventListener('contextmenu', (ev) => {
        ev.preventDefault();
        ev.stopPropagation();
        if (confirm(`Zeile Z${lineIdx + 1} wirklich löschen?`)) {
          b.lines.splice(lineIdx, 1);
          renderAll();
          setStatus(`Zeile Z${lineIdx + 1} gelöscht.`, true);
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
          function onMove(mv) {
            const p = relZoomPoint(mv);
            pts[pi] = [p.x, p.y];
            ln.baseline = pts;
            syncLineBoxFromBaseline(ln, pts);
            renderOverlay();
            renderZoomBaselines(b);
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
            setStatus('Eine Zeile benötigt mindestens 2 Punkte.', false);
            return;
          }
          pts.splice(pi, 1);
          ln.baseline = pts;
          renderOverlay();
          renderZoomBaselines(b);
        });
        zoomSvg.appendChild(c);
      });
    });
  }

  function renderZoom() {
    if (!zoomBox || !zoomCanvas || !scanImg) return;
    zoomBox.classList.toggle('open', zoomOpen);
    if (!zoomOpen) return;
    if (zoomPct) zoomPct.textContent = Math.round(zoomScale * 100) + '%';
    const b = blocks[activeIndex];
    if (!b || !scanImg.complete || scanImg.naturalWidth === 0) {
      const ctx = zoomCanvas.getContext('2d');
      ctx?.clearRect(0, 0, zoomCanvas.width, zoomCanvas.height);
      if (zoomSvg) zoomSvg.innerHTML = '';
      return;
    }

    zoomLabel.textContent = `Vergrößerte Ansicht: Block #${activeIndex + 1} (${b.side})`;
    const sx = Math.max(0, Number(b.x) * scanImg.naturalWidth);
    const sy = Math.max(0, Number(b.y) * scanImg.naturalHeight);
    const sw = Math.max(10, Number(b.w) * scanImg.naturalWidth);
    const sh = Math.max(10, Number(b.h) * scanImg.naturalHeight);
    const baseW = Math.max(600, Math.min(1400, Math.round(sw)));
    const outW = Math.round(baseW * zoomScale);
    const outH = Math.max(60, Math.round(outW * (sh / sw)));
    zoomCanvas.width = outW;
    zoomCanvas.height = outH;
    zoomCanvas.style.width = '100%';
    zoomCanvas.style.height = 'auto';
    if (zoomStage) {
      zoomStage.style.width = (zoomScale * 100) + '%';
    }
    const zoomVp = document.getElementById('htr-zoom-viewport');
    if (zoomVp && zoomScale <= 1.01) {
      zoomVp.scrollLeft = 0;
    }
    const ctx = zoomCanvas.getContext('2d');
    ctx.clearRect(0, 0, outW, outH);
    ctx.drawImage(scanImg, sx, sy, sw, sh, 0, 0, outW, outH);
    renderZoomBaselines(b);
  }

  scanImg?.addEventListener('load', () => {
    if (zoomOpen) renderZoom();
  });

  function renderClaimBar(b) {
    if (!cfg.claimBlockUrl) return;
    let bar = document.getElementById('htr-claim-bar');
    if (!b) {
      if (bar) bar.style.display = 'none';
      return;
    }
    if (!bar && highlightEl && highlightEl.parentNode) {
      bar = document.createElement('div');
      bar.id = 'htr-claim-bar';
      bar.style.cssText = 'margin:0 0 8px 0;padding:6px 10px;border-radius:6px;font-size:12px;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;';
      highlightEl.parentNode.insertBefore(bar, highlightEl);
    }
    if (!bar) return;
    const assId = Number(b.assigned_user_id || 0);
    const assName = String(b.assigned_user_name || '').trim();
    const myId = Number(cfg.currentUserId || 0);
    const isMine = assId > 0 && assId === myId;
    const isOther = assId > 0 && assId !== myId;

    if (isMine) {
      bar.style.background = '#dcfce7';
      bar.style.border = '1px solid #86efac';
      bar.style.color = '#166534';
    } else if (isOther) {
      bar.style.background = '#fef3c7';
      bar.style.border = '1px solid #fcd34d';
      bar.style.color = '#92400e';
    } else {
      bar.style.background = '#f8fafc';
      bar.style.border = '1px solid #e2e8f0';
      bar.style.color = '#475569';
    }

    const labelHtml = assId > 0 && assName
      ? (isOther
        ? `⚠ <strong>${escHtml(assName)}</strong> arbeitet gerade an diesem Block`
        : `👤 Bearbeiter/in: <strong>${escHtml(assName)}</strong> (du)`)
      : '👤 Bearbeiter/in: <em>frei</em>';

    const btnsHtml = isMine
      ? '<button type="button" class="htr-btn htr-btn-secondary" id="htr-claim-release" style="padding:2px 8px;font-size:11px">Freigeben</button>'
      : (isOther
        ? '<button type="button" class="htr-btn htr-btn-secondary" id="htr-claim-take" style="padding:2px 8px;font-size:11px">Übernehmen</button><button type="button" class="htr-btn htr-btn-secondary" id="htr-claim-release" style="padding:2px 8px;font-size:11px">Freigeben</button>'
        : '<button type="button" class="htr-btn htr-btn-secondary" id="htr-claim-take" style="padding:2px 8px;font-size:11px">Block übernehmen</button>');

    bar.innerHTML = `<span>${labelHtml}</span><span style="display:inline-flex;gap:5px">${btnsHtml}</span>`;
    bar.style.display = 'flex';

    const sendClaim = async (mode) => {
      try {
        const res = await fetch(cfg.claimBlockUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken || '' },
          body: JSON.stringify({ _csrf: cfg.csrfToken || '', block_id: b.id, mode }),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) {
          setStatus(data.error || 'Zuweisung fehlgeschlagen.', false);
          return;
        }
        b.assigned_user_id = data.assigned_user_id ? Number(data.assigned_user_id) : null;
        b.assigned_user_name = data.assigned_user_name || '';
        b.assigned_at = data.assigned_at || null;
        renderBlockTabs();
        renderClaimBar(b);
      } catch (e) {
        setStatus('Netzwerkfehler: ' + (e && e.message ? e.message : String(e)), false);
      }
    };

    bar.querySelector('#htr-claim-take')?.addEventListener('click', () => {
      if (isOther && !confirm(`${assName} arbeitet gerade an diesem Block. Trotzdem übernehmen?`)) return;
      sendClaim('claim');
    });
    bar.querySelector('#htr-claim-release')?.addEventListener('click', () => sendClaim('release'));
  }

  function getLatestImport(b) {
    if (!b || !Array.isArray(b.imports) || b.imports.length === 0) return null;
    for (let i = b.imports.length - 1; i >= 0; i--) {
      const imp = b.imports[i];
      if (imp && String(imp.xref || '').trim() !== '') return imp;
    }
    return null;
  }

  function renderImportedBar(b) {
    let bar = document.getElementById('htr-imported-bar');
    const latest = getLatestImport(b);
    if (!latest) {
      if (bar) bar.style.display = 'none';
      return;
    }
    if (!bar && highlightEl && highlightEl.parentNode) {
      bar = document.createElement('div');
      bar.id = 'htr-imported-bar';
      bar.style.cssText = 'margin:0 0 8px 0;padding:7px 10px;border-radius:6px;background:#eff6ff;border:1px solid #93c5fd;color:#1e3a8a;font-size:12px;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;';
      highlightEl.parentNode.insertBefore(bar, highlightEl);
    }
    if (!bar) return;
    const xref = String(latest.xref || '').trim();
    const isFam = String(latest.target_type || '') === 'family';
    const label = isFam ? 'Familie' : 'Person';
    const url = String(latest.url || '').trim();
    const linkHtml = url
      ? `<a href="${escHtml(url)}" target="_blank" rel="noopener" class="htr-btn htr-btn-secondary" style="padding:2px 8px;font-size:11px;text-decoration:none;white-space:nowrap">${label} öffnen ↗</a>`
      : '';
    bar.innerHTML = `<span>✅ Bereits als <code>@${escHtml(xref)}@</code> in Webtrees importiert · Erneuter Import hängt nur eine Quelle an (kein Duplikat).</span>${linkHtml}`;
    bar.style.display = 'flex';
  }

  function prefillImportedXref(b) {
    const latest = getLatestImport(b);
    if (!latest) return;
    const xref = String(latest.xref || '').trim();
    if (!xref) return;
    const isFam = String(latest.target_type || '') === 'family';
    if (isFam) {
      if (familyEl && !familyEl.value.trim()) familyEl.value = xref;
    } else {
      if (personEl && !personEl.value.trim()) personEl.value = xref;
    }
  }

  function renderAll() {
    renderOverlay();
    renderBlockTabs();
    renderZoom();
    const b = blocks[activeIndex];
    renderClaimBar(b);
    renderImportedBar(b);
    renderSuggestionBar(b);
    if (!b) {
      textEl.value = '';
      highlightEl.innerHTML = renderHighlight('', []);
      if (lineListEl) lineListEl.innerHTML = '';
      fieldsEl.innerHTML = '';
      return;
    }
    textEl.value = b.corrected_text || b.raw_text || '';
    typeEl.value = b.entry_type || 'taufe';
    highlightEl.innerHTML = renderHighlight(textEl.value, b.entities);
    const cmpBox = document.getElementById('htr-raw-compare');
    const cmpTxt = document.getElementById('htr-raw-compare-text');
    if (cmpBox && cmpTxt) {
      const showCmp = b.raw_text && b.corrected_text && b.raw_text.trim() !== '' && b.raw_text.trim() !== b.corrected_text.trim();
      cmpBox.style.display = showCmp ? 'block' : 'none';
      if (showCmp) cmpTxt.textContent = b.raw_text;
    }
    const sumBox = document.getElementById('htr-summary-box');
    const sumTxt = document.getElementById('htr-summary-text');
    if (sumBox && sumTxt) {
      const showSum = !!(b.summary && String(b.summary).trim() !== '');
      sumBox.style.display = showSum ? 'block' : 'none';
      if (showSum) sumTxt.textContent = b.summary;
    }
    renderLines(b);
    renderFields(b);
    if (Number(b.id) !== Number(lastRenderedBlockId)) {
      restoreBlockMeta(b);
      prefillImportedXref(b);
      lastRenderedBlockId = b.id;
    }
  }

  // Draw new block directly on scan image (stays active for rapid batch drawing; Escape exits)
  function setDrawMode(enabled) {
    drawMode = !!enabled;
    paneLeft?.classList.toggle('htr-draw-mode', drawMode);
    if (drawToggleBtn) {
      drawToggleBtn.textContent = drawMode ? 'Zeichnen beenden (Esc)' : '+ Block zeichnen';
    }
    setStatus(
      drawMode
        ? 'Zeichenmodus aktiv: Blöcke nacheinander aufziehen (auch überlappend). Beenden mit Esc oder Button.'
        : 'Zeichenmodus beendet.',
      true
    );
    renderOverlay();
  }

  drawToggleBtn?.addEventListener('click', () => setDrawMode(!drawMode));
  window.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape' && drawMode) {
      setDrawMode(false);
    }
  });

  canvasWrap?.addEventListener('mousedown', (ev) => {
    if (!drawMode) return;
    ev.preventDefault();
    const start = relPoint(ev);
    const preview = document.createElement('div');
    preview.className = 'htr-draw-preview';
    overlay.appendChild(preview);

    let box = { x: start.x, y: start.y, w: 0, h: 0 };

    function onMove(mv) {
      const p = relPoint(mv);
      box = {
        x: Math.min(start.x, p.x),
        y: Math.min(start.y, p.y),
        w: Math.abs(p.x - start.x),
        h: Math.abs(p.y - start.y),
      };
      preview.style.left = (box.x * 100) + '%';
      preview.style.top = (box.y * 100) + '%';
      preview.style.width = (box.w * 100) + '%';
      preview.style.height = (box.h * 100) + '%';
    }

    async function onUp() {
      window.removeEventListener('mousemove', onMove);
      window.removeEventListener('mouseup', onUp);
      preview.remove();
      if (box.w < 0.025 || box.h < 0.012) return;

      const side = (box.x + box.w / 2) < 0.5 ? 'left' : 'right';
      const res = await fetch(cfg.createUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken || '' },
        body: JSON.stringify({
          _csrf: cfg.csrfToken || '',
          page_id: cfg.pageId,
          side,
          entry_type: typeEl.value || 'taufe',
          x: box.x, y: box.y, w: box.w, h: box.h,
        }),
      });
      const data = await res.json().catch(() => ({}));
      if (data.success && data.block) {
        blocks.push({
          id: Number(data.block.id),
          side: data.block.side,
          column_index: Number(data.block.column_index || 0),
          sort_order: Number(data.block.sort_order || blocks.length),
          entry_type: data.block.entry_type,
          x: Number(data.block.x),
          y: Number(data.block.y),
          w: Number(data.block.w),
          h: Number(data.block.h),
          raw_text: '',
          corrected_text: '',
          status: 'edited',
          confidence: 1,
          lines: [],
          entities: [],
          imports: [],
        });
        activeIndex = blocks.length - 1;
        renderAll();
        setStatus(`Block #${blocks.length} angelegt — direkt den nächsten ziehen oder Esc zum Beenden.`, true);
      } else {
        setStatus(data.error || 'Block konnte nicht angelegt werden.', false);
      }
    }

    window.addEventListener('mousemove', onMove);
    window.addEventListener('mouseup', onUp);
  });

  deleteBtn?.addEventListener('click', async () => {
    const b = blocks[activeIndex];
    if (!b || !confirm(`Block #${activeIndex + 1} wirklich löschen?`)) return;
    const res = await fetch(cfg.deleteUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken || '' },
      body: JSON.stringify({ _csrf: cfg.csrfToken || '', block_id: b.id }),
    });
    const data = await res.json().catch(() => ({}));
    if (data.success) {
      blocks.splice(activeIndex, 1);
      activeIndex = Math.max(0, activeIndex - 1);
      renderAll();
      setStatus('Block gelöscht.', true);
    } else {
      setStatus(data.error || 'Löschen fehlgeschlagen.', false);
    }
  });

  textEl?.addEventListener('input', () => {
    const b = blocks[activeIndex];
    if (!b) return;
    b.corrected_text = textEl.value;
    highlightEl.innerHTML = renderHighlight(textEl.value, b.entities);
  });

  typeEl?.addEventListener('change', () => {
    const b = blocks[activeIndex];
    if (!b) return;
    pushUndo(tr('undo_action_type', 'Eintragsart geändert'));
    b.entry_type = typeEl.value;
    renderFields(b);
  });

  document.getElementById('htr-add-line')?.addEventListener('click', () => {
    const b = blocks[activeIndex];
    if (!b) return;
    pushUndo(tr('undo_action_line_add', 'Zeile hinzugefügt'));
    if (!Array.isArray(b.lines)) b.lines = [];
    const n = b.lines.length;
    const step = Math.max(0.025, Math.min(0.05, b.h / Math.max(n + 2, 4)));
    b.lines.push({
      sort_order: n,
      x: clamp(b.x + 0.01, 0, 1),
      y: clamp(b.y + Math.min(b.h - step, n * step), 0, 1),
      w: Math.max(0.05, b.w - 0.02),
      h: step,
      text: '',
      confidence: 1,
    });
    renderAll();
  });

  async function saveActiveBlock() {
    const b = blocks[activeIndex];
    if (!b) return false;
    const collapseSpaces = (s) => String(s || '')
      .split(/\r\n|\r|\n/)
      .map((line) => line.replace(/[ \t]{2,}/g, ' ').trim())
      .join('\n');
    textEl.value = collapseSpaces(textEl.value);
    (b.lines || []).forEach((ln) => {
      ln.text = collapseSpaces(ln.text);
    });
    const { entities } = collectFieldsFromUI(b);
    b.entities = entities;
    b.corrected_text = textEl.value;
    renderLines(b);
    const res = await fetch(cfg.saveUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken || '' },
      body: JSON.stringify({
        _csrf: cfg.csrfToken || '',
        block_id: b.id,
        entry_type: b.entry_type,
        corrected_text: b.corrected_text,
        x: b.x, y: b.y, w: b.w, h: b.h,
        side: b.side,
        lines: b.lines || [],
        entities,
      }),
    });
    const data = await res.json().catch(() => ({}));
    const ok = !!data.success;
    if (ok && data.status) {
      b.status = data.status;
      b.pending_suggestion = false;
      b.pending_replacements = [];
      b.prev_text_before_suggestion = null;
      b.prev_entities_before_suggestion = null;
      renderBlockTabs();
      renderSuggestionBar(b);
    }
    if (ok && Array.isArray(data.entities) && data.entities.length > 0) {
      b.entities = data.entities;
      renderFields(b);
    }
    setStatus(ok ? 'Block gespeichert.' : ('Fehler: ' + (data.error || res.status)), ok);
    highlightEl.innerHTML = renderHighlight(b.corrected_text, b.entities);
    return ok;
  }

  document.getElementById('htr-sync-lines')?.addEventListener('click', async () => {
    const b = blocks[activeIndex];
    if (!b || !Array.isArray(b.lines) || b.lines.length === 0) {
      setStatus('Keine Zeilen vorhanden – Block-Text wurde nicht überschrieben.', false);
      return;
    }
    const joined = b.lines.map((l) => String(l.text || '').trim()).filter(Boolean).join('\n');
    if (joined === '') {
      setStatus('Die Zeilen sind noch leer – Block-Text wurde nicht überschrieben.', false);
      return;
    }
    b.corrected_text = joined;
    textEl.value = joined;
    highlightEl.innerHTML = renderHighlight(joined, b.entities);
    if (await saveActiveBlock()) {
      setStatus('Zeilentext in Block-Text übernommen & gespeichert.', true);
    }
  });

  document.getElementById('htr-save-block')?.addEventListener('click', saveActiveBlock);

  document.getElementById('htr-check-duplicates')?.addEventListener('click', async () => {
    const b = blocks[activeIndex];
    const dupBox = document.getElementById('htr-dup-box');
    if (!b || !cfg.checkDupUrl || !dupBox) return;
    const { map } = collectFieldsFromUI(b);
    dupBox.style.display = 'block';
    dupBox.innerHTML = 'Prüfe vorhandene Personen &amp; Eltern-Familien in Webtrees…';
    try {
      const res = await fetch(cfg.checkDupUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken || '' },
        body: JSON.stringify({
          _csrf: cfg.csrfToken || '',
          block_id: b.id,
          tree: cfg.tree,
          entry_type: typeEl.value || 'taufe',
          year: (document.getElementById('htr-entry-year')?.value || '').trim(),
          family_xref: familyEl ? familyEl.value.trim() : '',
          fields: map,
        }),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.success) {
        dupBox.innerHTML = `<span style="color:#991b1b">${escHtml(data.error || 'Prüfung fehlgeschlagen.')}</span>`;
        return;
      }
      let html = `<strong>Vorschlag:</strong> ${escHtml(data.summary || '')}`;
      if (Array.isArray(data.persons) && data.persons.length > 0) {
        html += '<div style="margin-top:6px"><strong>Ähnliche Personen:</strong><div style="display:flex;flex-direction:column;gap:4px;margin-top:4px">';
        data.persons.forEach((p) => {
          const badge = p.year_match
            ? '<span class="htr-badge" style="background:#ffedd5;color:#9a3412">Jahr passt</span>'
            : (p.phonetic ? '<span class="htr-badge" style="background:#dbeafe;color:#1e40af">Phonetisch</span>' : '');
          html += `<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap"><span><code>@${escHtml(p.xref)}@</code> ${escHtml(p.name)} ${p.lifespan ? `(${escHtml(p.lifespan)})` : ''} ${badge}</span><button type="button" class="htr-marker-btn htr-pick-person" data-xref="${escHtml(p.xref)}">Übernehmen</button></div>`;
        });
        html += '</div></div>';
      }
      if (Array.isArray(data.families) && data.families.length > 0) {
        html += '<div style="margin-top:6px"><strong>Mögliche Eltern / Familien:</strong><div style="display:flex;flex-direction:column;gap:4px;margin-top:4px">';
        data.families.forEach((f) => {
          html += `<div style="display:flex;align-items:center;gap:8px"><span><code>@${escHtml(f.xref)}@</code> ${escHtml(f.husband)} &amp; ${escHtml(f.wife)} (${Number(f.children) || 0} Kinder)</span><button type="button" class="htr-marker-btn htr-pick-fam" data-xref="${escHtml(f.xref)}">Übernehmen</button></div>`;
        });
        html += '</div></div>';
      }
      if (Array.isArray(data.plausibility) && data.plausibility.length > 0) {
        html += '<div style="margin-top:6px"><strong>Datencheck-Vorprüfung:</strong><ul style="margin:4px 0 0 18px;padding:0">';
        data.plausibility.forEach((w) => {
          const col = w.severity === 'error' ? '#991b1b' : '#9a3412';
          const bg = w.severity === 'error' ? '#fee2e2' : '#ffedd5';
          html += `<li style="margin-bottom:2px"><span class="htr-badge" style="background:${bg};color:${col}">${escHtml(w.severity === 'error' ? 'Fehler' : 'Hinweis')}</span> ${escHtml(w.message)}</li>`;
        });
        html += '</ul></div>';
      }
      dupBox.innerHTML = html;
      dupBox.querySelectorAll('.htr-pick-person').forEach((btn) => {
        btn.addEventListener('click', () => {
          if (personEl) personEl.value = btn.dataset.xref || '';
          saveCurrentBlockMeta();
          setStatus(`Person @${btn.dataset.xref}@ ausgewählt — vorhandene Einträge werden niemals überschrieben, nur Quelle ergänzt.`, true);
        });
      });
      dupBox.querySelectorAll('.htr-pick-fam').forEach((btn) => {
        btn.addEventListener('click', () => {
          if (familyEl) familyEl.value = btn.dataset.xref || '';
          saveCurrentBlockMeta();
          setStatus(`Familie @${btn.dataset.xref}@ als Eltern-Verknüpfung übernommen.`, true);
        });
      });
    } catch (err) {
      dupBox.innerHTML = `<span style="color:#991b1b">Netzwerkfehler: ${escHtml(err && err.message ? err.message : String(err))}</span>`;
    }
  });

  document.getElementById('htr-import-block')?.addEventListener('click', async () => {
    const b = blocks[activeIndex];
    const importStatusEl = document.getElementById('htr-import-status');
    function showImportStatus(msg, ok, xref, url) {
      setStatus(msg, ok);
      if (importStatusEl) {
        importStatusEl.className = 'htr-toast ' + (ok ? 'ok' : 'err');
        if (ok && xref && url) {
          const safeMsg = escHtml(msg);
          const safeXref = escHtml(xref);
          const safeUrl = escHtml(url);
          const link = `<a href="${safeUrl}" target="_blank" rel="noopener" style="color:inherit;text-decoration:underline;font-weight:700">${safeXref}</a>`;
          const xrefRe = new RegExp('\\b' + safeXref.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\b');
          importStatusEl.innerHTML = xrefRe.test(safeMsg)
            ? safeMsg.replace(xrefRe, link)
            : `${safeMsg} ${link}`;
        } else {
          importStatusEl.textContent = msg;
        }
        importStatusEl.style.display = 'block';
      }
    }
    if (!b) {
      showImportStatus('Kein Block ausgewählt.', false);
      return;
    }
    const { map, entities } = collectFieldsFromUI(b);
    const hasExistingPerson = !!(personEl && personEl.value.trim() !== '');
    if ((b.entry_type === 'taufe' || !b.entry_type) && !hasExistingPerson && !(map.sex || '').trim()) {
      const sexSel = fieldsEl.querySelector('select[data-key="sex"]');
      if (sexSel) {
        sexSel.style.borderColor = '#dc3545';
        sexSel.focus();
      }
      showImportStatus(tr('sex_required_error', 'Pflichtfeld fehlt: Bitte zuerst das Geschlecht auswählen (Männlich, Weiblich oder Unbekannt).'), false);
      return;
    }
    if ((b.entry_type === 'taufe' || !b.entry_type) && !(map.bapt_place || '').trim() && (map.place || '').trim()) {
      const useSame = confirm(`Kein Taufort eingetragen.\nSoll „${map.place}“ auch als Taufort übernommen werden?\n\n(Abbrechen = Taufort leer lassen)`);
      if (useSame) {
        map.bapt_place = map.place;
        const bpInput = fieldsEl.querySelector('input[data-key="bapt_place"]');
        if (bpInput) bpInput.value = map.place;
        saveBaptPlace(map.place);
        entities.push({ entity_type: 'place', role: 'baptism', value: map.place });
      }
    } else if ((map.bapt_place || '').trim()) {
      saveBaptPlace(map.bapt_place);
    }
    const curBookPage = (bookPageEl?.value || '').trim();
    const curYear = (yearEl?.value || '').trim();
    const curEntryNo = (entryNoEl?.value || '').trim();
    const curQuality = (qualityEl?.value || 'mäßig lesbar').trim();
    const curSourceXref = (sourceXrefEl?.value || '').trim();

    const checkLines = [
      'Bitte Quellenangaben kurz prüfen:',
      `• Buchseite: ${curBookPage || '(leer)'}`,
      `• Jahr: ${curYear || '(leer)'}`,
      `• Eintrag Nr.: ${curEntryNo || '(leer)'}`,
      `• Qualität: ${curQuality}`,
      `• Quelle XREF: ${curSourceXref || '(Text-Quelle)'}`,
      '',
      'Jetzt in Webtrees speichern?',
    ];
    if (!confirm(checkLines.join('\n'))) {
      showImportStatus('Import abgebrochen — Angaben können angepasst werden.', false);
      return;
    }

    b.entities = entities;
    showImportStatus('Wird in Webtrees gespeichert…', true);
    try {
      const res = await fetch(cfg.importUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken || '' },
        body: JSON.stringify({
          _csrf: cfg.csrfToken || '',
          block_id: b.id,
          tree: cfg.tree,
          person_xref: personEl ? personEl.value.trim() : '',
          family_xref: familyEl ? familyEl.value.trim() : '',
          source_xref: curSourceXref,
          book_page: curBookPage,
          year: curYear,
          entry_no: curEntryNo,
          quality: curQuality,
          fields: map,
          corrected_text: textEl.value,
          source: cfg.sourceLabel,
        }),
      });
      const rawText = await res.text();
      let data = {};
      try { data = JSON.parse(rawText); } catch (_) { data = {}; }
      if (res.ok && data.success) {
        b.status = 'imported';
        if (data.xref) {
          if (!Array.isArray(b.imports)) b.imports = [];
          b.imports.push({
            target_type: data.target_type || (familyEl && familyEl.value.trim() && !(personEl && personEl.value.trim()) ? 'family' : 'individual'),
            xref: String(data.xref),
            action: String(data.action || 'created'),
            url: String(data.url || ''),
          });
          prefillImportedXref(b);
        }
        // Keep THIS block's exact metadata intact (so reopening #1 shows its real entry_no/links),
        // and advance sticky defaults (page, year, entry_no + 1) for future untouched blocks.
        saveCurrentBlockMeta();
        try {
          if (curBookPage !== '') localStorage.setItem(bookPageStorageKey, curBookPage);
          if (curYear !== '') localStorage.setItem(yearStorageKey, curYear);
          if (/^\d+$/.test(curEntryNo)) {
            localStorage.setItem(entryNoStorageKey, String(parseInt(curEntryNo, 10) + 1));
          }
        } catch (_) {}
        renderBlockTabs();
        renderImportedBar(b);
        showImportStatus(data.message || 'In Webtrees eingefügt.', true, data.xref || '', data.url || '');
      } else {
        const msg = data.error || (`HTTP ${res.status}: ${rawText.slice(0, 220) || 'Import fehlgeschlagen.'}`);
        showImportStatus(msg, false);
      }
    } catch (err) {
      showImportStatus('Netzwerk-/JS-Fehler: ' + (err && err.message ? err.message : String(err)), false);
    }
  });

  // Zoom toggle, mouse-wheel zoom, resizable panel size & persistence
  const zoomSizeKey = 'htr_zoom_box_size';
  const zoomScaleKey = 'htr_zoom_scale';

  function restoreZoomPrefs() {
    try {
      const savedScale = parseFloat(localStorage.getItem(zoomScaleKey) || '');
      if (!Number.isNaN(savedScale) && savedScale >= 0.5 && savedScale <= 4.0) {
        zoomScale = savedScale;
      }
      const rawSize = localStorage.getItem(zoomSizeKey);
      if (rawSize && zoomBox) {
        const sz = JSON.parse(rawSize);
        if (sz && Number(sz.h) >= 130) {
          zoomBox.style.height = Math.min(Math.round(window.innerHeight * 0.6), Math.round(Number(sz.h))) + 'px';
        }
      }
    } catch (_) {}
  }

  function saveZoomScale() {
    try { localStorage.setItem(zoomScaleKey, String(zoomScale)); } catch (_) {}
  }

  restoreZoomPrefs();

  if (zoomBox && typeof ResizeObserver !== 'undefined') {
    let resizeSaveTimer = null;
    const ro = new ResizeObserver((entries) => {
      if (!zoomOpen) return;
      for (const entry of entries) {
        const h = Math.round(entry.contentRect.height);
        if (h >= 130) {
          clearTimeout(resizeSaveTimer);
          resizeSaveTimer = setTimeout(() => {
            try { localStorage.setItem(zoomSizeKey, JSON.stringify({ h })); } catch (_) {}
            const b = blocks[activeIndex];
            if (b && zoomOpen) renderZoomBaselines(b);
          }, 120);
        }
      }
    });
    ro.observe(zoomBox);
  }

  const zoomViewport = zoomBox?.querySelector('.htr-zoom-viewport');
  zoomViewport?.addEventListener('wheel', (ev) => {
    ev.preventDefault();
    const step = ev.deltaY < 0 ? 0.15 : -0.15;
    zoomScale = Math.max(0.5, Math.min(4.0, +(zoomScale + step).toFixed(2)));
    saveZoomScale();
    renderZoom();
  }, { passive: false });

  zoomToggleBtn?.addEventListener('click', () => {
    zoomOpen = !zoomOpen;
    renderZoom();
  });
  document.getElementById('htr-zoom-close')?.addEventListener('click', () => {
    zoomOpen = false;
    renderZoom();
  });

  document.getElementById('htr-zoom-in')?.addEventListener('click', () => {
    zoomScale = Math.min(4.0, +(zoomScale + 0.25).toFixed(2));
    saveZoomScale();
    renderZoom();
  });
  document.getElementById('htr-zoom-out')?.addEventListener('click', () => {
    zoomScale = Math.max(0.5, +(zoomScale - 0.25).toFixed(2));
    saveZoomScale();
    renderZoom();
  });
  document.getElementById('htr-zoom-save-lines')?.addEventListener('click', saveActiveBlock);

  async function detectLinesForActiveBlock() {
    const b = blocks[activeIndex];
    if (!b || !cfg.detectLinesUrl) return;
    if (Array.isArray(b.lines) && b.lines.length > 0) {
      if (!confirm('Achtung: „Zeilen erkennen“ berechnet ALLE Zeilenlinien neu und ersetzt deine gesetzten Linien!\n\nUm nur den Text einer einzelnen gesetzten Zeile neu zu lesen, nutze den „↻“-Button rechts an der Zeile.\n\nTrotzdem alle Linien neu berechnen?')) {
        return;
      }
    }
    setStatus('Zeilen werden im Block erkannt…', true);
    const res = await fetch(cfg.detectLinesUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken || '' },
      body: JSON.stringify({ _csrf: cfg.csrfToken || '', block_id: b.id }),
    });
    const raw = await res.text();
    let data = {};
    try { data = JSON.parse(raw); } catch (_) { data = {}; }
    if (!res.ok || !data.success) {
      setStatus(data.error || (`HTTP ${res.status}: Zeilen-Erkennung fehlgeschlagen.`), false);
      return;
    }
    b.lines = data.lines || [];
    zoomOpen = true;
    renderAll();
    setStatus(`${b.lines.length} Zeilen erkannt — du kannst die Linien direkt im Zoom anpassen und speichern.`, true);
  }

  document.getElementById('htr-detect-lines')?.addEventListener('click', detectLinesForActiveBlock);
  document.getElementById('htr-zoom-detect-lines')?.addEventListener('click', detectLinesForActiveBlock);

  // Help overlay
  document.getElementById('htr-help-open')?.addEventListener('click', () => helpModal?.classList.add('open'));
  document.getElementById('htr-help-close')?.addEventListener('click', () => helpModal?.classList.remove('open'));
  helpModal?.addEventListener('click', (ev) => {
    if (ev.target === helpModal) helpModal.classList.remove('open');
  });
  window.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape') helpModal?.classList.remove('open');
  });

  // Quick placeholder marker buttons (inserts into whichever text field or Z-line has focus)
  document.querySelectorAll('.htr-marker-btn').forEach((btn) => {
    btn.addEventListener('mousedown', (ev) => {
      // Keep focus & text selection inside the active input/textarea
      ev.preventDefault();
    });
    btn.addEventListener('click', () => {
      const target = (lastFocusedTextTarget && document.contains(lastFocusedTextTarget)) ? lastFocusedTextTarget : textEl;
      if (!target) return;
      const marker = btn.dataset.marker || '[?]';
      const start = target.selectionStart ?? target.value.length;
      const end = target.selectionEnd ?? target.value.length;
      const selected = target.value.slice(start, end);
      let insert = marker;
      if (marker === 'Wort?' && selected.trim() !== '') {
        insert = `${selected.trim()}?`;
      } else if (marker === '[Auflösung]' && selected.trim() !== '') {
        insert = `[${selected.trim()}]`;
      }
      target.value = target.value.slice(0, start) + insert + target.value.slice(end);
      const caret = start + insert.length;
      target.focus();
      target.setSelectionRange(caret, caret);
      if (target === textEl) {
        const b = blocks[activeIndex];
        if (b) {
          b.corrected_text = textEl.value;
          highlightEl.innerHTML = renderHighlight(textEl.value, b.entities);
        }
      } else {
        target.dispatchEvent(new Event('input', { bubbles: true }));
      }
    });
  });

  // Recognize single block or all blocks sequentially (prevents Nginx 504 gateway timeouts)
  function hasUncertainMarkers(text) {
    const s = String(text || '').trim();
    if (s === '') return false;
    return s.split(/\s+/).some((tok) => {
      if (!tok) return false;
      return tok.includes('[?]')
        || tok.includes('[??]')
        || tok.includes('...')
        || /\S+\?(?=[.,;:!)\]]*$)/.test(tok);
    });
  }

  async function recognizeBlocks(onlyBlockId) {
    if (!cfg.recognizeUrl) return;
    const provider = document.getElementById('htr-provider-select')?.value || '';
    const keepManual = !!document.getElementById('htr-keep-manual')?.checked;
    const btnOne = document.getElementById('htr-recognize-one');
    const btnAll = document.getElementById('htr-recognize-all');

    let skippedDone = 0;
    let uncertainOnlyCount = 0;
    const targets = onlyBlockId
      ? blocks.filter((b) => Number(b.id) === Number(onlyBlockId))
      : blocks.filter((b) => {
        const txt = String(b.corrected_text || '').trim();
        const hasUnc = hasUncertainMarkers(txt);
        const isDone = b.status === 'imported' || (b.status === 'edited' && txt !== '');
        if (isDone && !hasUnc) {
          skippedDone++;
          return false;
        }
        if (isDone && hasUnc) {
          uncertainOnlyCount++;
        }
        return true;
      });

    if (targets.length === 0) {
      setStatus(
        skippedDone > 0
          ? `Alle ${skippedDone} Blöcke sind bereits fertig bearbeitet (keine offenen oder mit [?]/... markierten Blöcke).`
          : 'Keine Blöcke zum Erkennen vorhanden.',
        true
      );
      return;
    }

    if (btnOne) btnOne.disabled = true;
    if (btnAll) btnAll.disabled = true;

    let doneCount = 0;
    let lastProvider = '';
    const allRepl = [];
    const errors = [];

    try {
      for (let i = 0; i < targets.length; i++) {
        const tb = targets[i];
        const tbHasUnc = String(tb.corrected_text || '').trim() !== '' && hasUncertainMarkers(tb.corrected_text);
        const label = targets.length > 1
          ? (tbHasUnc
            ? `Prüfe unleserliche Stellen in Block ${i + 1} / ${targets.length} (Kontext wird genutzt)…`
            : `Erkenne Block ${i + 1} / ${targets.length} (Benutzertext bleibt geschützt)…`)
          : (tbHasUnc
            ? 'Prüfe nur die unleserlich markierten Stellen (mit Kontext)…'
            : 'Block wird erkannt…');
        setStatus(label, true);

        try {
          const res = await fetch(cfg.recognizeUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken || '' },
            body: JSON.stringify({
              _csrf: cfg.csrfToken || '',
              page_id: cfg.pageId,
              block_id: tb.id,
              provider,
              keep_manual: keepManual,
            }),
          });
          const rawText = await res.text();
          let data = {};
          try { data = JSON.parse(rawText); } catch (_) { data = {}; }
          if (!res.ok || !data.success) {
            const msg = data.error || (`HTTP ${res.status}: ${rawText.slice(0, 140) || 'Texterkennung fehlgeschlagen.'}`);
            errors.push(`#${i + 1}: ${msg}`);
            continue;
          }
          if (data.provider) {
            lastProvider = data.provider;
            if (providerLabel) providerLabel.textContent = data.provider;
          }
          (data.blocks || []).forEach((ub) => {
            const local = blocks.find((b) => Number(b.id) === Number(ub.id));
            if (local) {
              const prevText = String(local.corrected_text || '');
              const wasDone = local.status === 'imported' || (local.status === 'edited' && prevText.trim() !== '');
              const repls = Array.isArray(ub.replacements) ? ub.replacements : [];
              if (wasDone && repls.length > 0) {
                if (typeof local.prev_text_before_suggestion !== 'string' || local.prev_text_before_suggestion === '') {
                  local.prev_text_before_suggestion = prevText;
                  local.prev_entities_before_suggestion = JSON.parse(JSON.stringify(local.entities || []));
                }
                local.pending_suggestion = true;
                local.pending_replacements = repls;
              }
              local.raw_text = ub.raw_text;
              local.corrected_text = ub.corrected_text;
              local.status = ub.status;
              local.confidence = ub.confidence;
              local.lines = ub.lines || [];
              local.entities = ub.entities || [];
              if (ub.summary) local.summary = ub.summary;
            }
            (ub.replacements || []).forEach((r) => allRepl.push(`${r.from} → ${r.to}`));
          });
          (data.warnings || []).forEach((w) => errors.push(`#${i + 1}: ${w}`));
          doneCount++;
          renderAll();
        } catch (err) {
          errors.push(`#${i + 1}: ${err && err.message ? err.message : String(err)}`);
        }
      }

      const metaParts = [];
      if (uncertainOnlyCount > 0) metaParts.push(`${uncertainOnlyCount} nur auf [?]/... geprüft`);
      if (skippedDone > 0) metaParts.push(`${skippedDone} fertige übersprungen`);
      const skipInfo = metaParts.length > 0 ? ` (${metaParts.join(', ')})` : '';
      const replInfo = allRepl.length > 0
        ? ` Ergänzte fragliche Stellen: ${allRepl.join(', ')} (restlicher Benutzertext unverändert).`
        : '';
      const warn = errors.length > 0 ? ` (Hinweis: ${errors.join(' | ')})` : '';
      const provText = lastProvider ? ` über „${lastProvider}“` : '';
      setStatus(`${doneCount} / ${targets.length} Block/Blöcke${provText} geprüft${skipInfo}.${replInfo}${warn}`, doneCount > 0 || errors.length === 0);
    } finally {
      if (btnOne) btnOne.disabled = false;
      if (btnAll) btnAll.disabled = false;
    }
  }

  document.getElementById('htr-use-raw')?.addEventListener('click', () => {
    const b = blocks[activeIndex];
    if (!b || !b.raw_text) return;
    b.corrected_text = b.raw_text;
    textEl.value = b.raw_text;
    const rawParts = String(b.raw_text).split(/\r\n|\r|\n/).map((s) => s.trim()).filter(Boolean);
    if (Array.isArray(b.lines) && b.lines.length === rawParts.length) {
      b.lines.forEach((ln, i) => { ln.text = rawParts[i]; });
    } else if (rawParts.length > 0) {
      const step = Math.max(0.02, Number(b.h || 0.1) / rawParts.length);
      b.lines = rawParts.map((txt, i) => ({
        x: Number(b.x || 0.02),
        y: Number(b.y || 0.02) + i * step,
        w: Number(b.w || 0.9),
        h: step * 0.85,
        text: txt,
        confidence: Number(b.confidence || 0.75),
      }));
    }
    highlightEl.innerHTML = renderHighlight(b.raw_text, b.entities);
    renderAll();
    setStatus('KI-Vorschlag in die Zeilen übernommen (noch nicht gespeichert).', true);
  });

  document.getElementById('htr-recognize-one')?.addEventListener('click', () => {
    const b = blocks[activeIndex];
    if (b) recognizeBlocks(b.id);
  });
  document.getElementById('htr-extract-entities')?.addEventListener('click', async () => {
    const b = blocks[activeIndex];
    if (!b || !cfg.extractUrl) return;
    const text = textEl.value.trim();
    if (text === '') {
      setStatus('Kein Text vorhanden, aus dem Felder erkannt werden könnten.', false);
      return;
    }
    const res = await fetch(cfg.extractUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken || '' },
      body: JSON.stringify({
        _csrf: cfg.csrfToken || '',
        block_id: b.id,
        entry_type: typeEl.value || 'taufe',
        year: yearEl ? yearEl.value.trim() : '',
        text,
      }),
    });
    const data = await res.json().catch(() => ({}));
    if (data.success && Array.isArray(data.entities)) {
      b.entities = data.entities;
      renderFields(b);
      highlightEl.innerHTML = renderHighlight(text, b.entities);
      setStatus(`${data.entities.length} Felder/Markierungen aus dem Text erkannt.`, true);
    } else {
      setStatus(data.error || 'Feld-Erkennung fehlgeschlagen.', false);
    }
  });

  document.getElementById('htr-recognize-all')?.addEventListener('click', () => recognizeBlocks(0));

  // --- Live Ollama connectivity indicator in editor topbar ---
  const ollamaDot = document.getElementById('htr-ollama-dot');
  async function checkOllamaStatus() {
    if (!ollamaDot || !cfg.canManage || !cfg.testOllamaUrl) return;
    ollamaDot.textContent = '⏳ Ollama';
    ollamaDot.style.background = '#334155';
    ollamaDot.style.color = '#e2e8f0';
    try {
      const res = await fetch(cfg.testOllamaUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken || '' },
        body: JSON.stringify({ _csrf: cfg.csrfToken || '' }),
      });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.success) {
        const count = Array.isArray(data.models) ? data.models.length : 0;
        ollamaDot.textContent = `🟢 Ollama${count > 0 ? ' (' + count + ')' : ''}`;
        ollamaDot.style.background = '#14532d';
        ollamaDot.style.color = '#bbf7d0';
        ollamaDot.title = `Ollama erreichbar (${count} Modell${count === 1 ? '' : 'e'}) — klicken zum Neuprüfen`;
      } else {
        ollamaDot.textContent = '🔴 Ollama';
        ollamaDot.style.background = '#7f1d1d';
        ollamaDot.style.color = '#fecaca';
        ollamaDot.title = `Ollama nicht erreichbar: ${data.error || ('HTTP ' + res.status)} — klicken zum Neuprüfen`;
      }
    } catch (_) {
      ollamaDot.textContent = '🔴 Ollama';
      ollamaDot.style.background = '#7f1d1d';
      ollamaDot.style.color = '#fecaca';
      ollamaDot.title = 'Ollama-Statusprüfung fehlgeschlagen — klicken zum Neuprüfen';
    }
  }
  if (ollamaDot) {
    ollamaDot.addEventListener('click', checkOllamaStatus);
    setTimeout(checkOllamaStatus, 400);
  }

  // --- Optional collision-free editor keyboard shortcuts ---
  const shortcutsToggle = document.getElementById('htr-shortcuts-toggle');
  const SHORTCUT_PREF_KEY = 'htr_shortcuts_enabled';
  if (shortcutsToggle) {
    try {
      const saved = localStorage.getItem(SHORTCUT_PREF_KEY);
      if (saved === '0') shortcutsToggle.checked = false;
    } catch (_) {}
    shortcutsToggle.addEventListener('change', () => {
      try { localStorage.setItem(SHORTCUT_PREF_KEY, shortcutsToggle.checked ? '1' : '0'); } catch (_) {}
    });
  }

  document.addEventListener('keydown', (ev) => {
    if (shortcutsToggle && !shortcutsToggle.checked) return;
    const tag = (ev.target && ev.target.tagName ? ev.target.tagName : '').toLowerCase();

    // Ctrl+S / Cmd+S: save active block (intentionally overrides browser "Save Page As")
    if ((ev.ctrlKey || ev.metaKey) && !ev.altKey && !ev.shiftKey && ev.key.toLowerCase() === 's') {
      ev.preventDefault();
      document.getElementById('htr-save-block')?.click();
      return;
    }

    // Ctrl+Z / Cmd+Z: undo last block/line action (keep native browser undo while typing in inputs/textareas)
    if ((ev.ctrlKey || ev.metaKey) && !ev.altKey && !ev.shiftKey && ev.key.toLowerCase() === 'z') {
      if (tag !== 'input' && tag !== 'textarea' && tag !== 'select') {
        ev.preventDefault();
        performUndo();
      }
      return;
    }

    // Alt+ArrowDown / Alt+ArrowUp: switch next / previous block (no browser Back/Forward conflict)
    if (ev.altKey && !ev.ctrlKey && !ev.metaKey && !ev.shiftKey && tag !== 'select') {
      if (ev.key === 'ArrowDown' && blocks.length > 0) {
        ev.preventDefault();
        activeIndex = (activeIndex + 1) % blocks.length;
        renderAll();
        return;
      }
      if (ev.key === 'ArrowUp' && blocks.length > 0) {
        ev.preventDefault();
        activeIndex = (activeIndex - 1 + blocks.length) % blocks.length;
        renderAll();
        return;
      }
      // Alt+R: recognize active focused line (↻), or active block if no line is focused
      if (ev.key.toLowerCase() === 'r') {
        ev.preventDefault();
        const focusedRow = lastFocusedTextTarget && typeof lastFocusedTextTarget.closest === 'function'
          ? lastFocusedTextTarget.closest('.htr-line-item')
          : null;
        const lineBtn = focusedRow ? focusedRow.querySelector('.htr-ocr-line') : null;
        if (lineBtn && !lineBtn.disabled) {
          lineBtn.click();
        } else {
          document.getElementById('htr-recognize-one')?.click();
        }
      }
    }
  });

  renderAll();
})();
