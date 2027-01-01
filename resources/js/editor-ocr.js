(() => {
  'use strict';

  const textMod = window.HTR_EDITOR_TEXT || {};
  const hasUncertainMarkers = textMod.hasUncertainMarkers || (() => false);

  async function detectLinesForActiveBlock(cfg, ctx) {
    const b = ctx.getActiveBlock();
    if (!b || !cfg.detectLinesUrl) return;
    if (Array.isArray(b.lines) && b.lines.length > 0) {
      if (!confirm('Achtung: „Zeilen erkennen“ berechnet ALLE Zeilenlinien neu und ersetzt deine gesetzten Linien!\n\nUm nur den Text einer einzelnen gesetzten Zeile neu zu lesen, nutze den „↻“-Button rechts an der Zeile.\n\nTrotzdem alle Linien neu berechnen?')) {
        return;
      }
    }
    ctx.setStatus('Zeilen werden im Block erkannt…', true);
    const res = await fetch(cfg.detectLinesUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrfToken || '' },
      body: JSON.stringify({ _csrf: cfg.csrfToken || '', block_id: b.id }),
    });
    const raw = await res.text();
    let data = {};
    try { data = JSON.parse(raw); } catch (_) { data = {}; }
    if (!res.ok || !data.success) {
      ctx.setStatus(data.error || (`HTTP ${res.status}: Zeilen-Erkennung fehlgeschlagen.`), false);
      return;
    }
    b.lines = data.lines || [];
    ctx.openZoom();
    ctx.renderAll();
    ctx.setStatus(`${b.lines.length} Zeilen erkannt — du kannst die Linien direkt im Zoom anpassen und speichern.`, true);
  }

  async function recognizeBlocks(cfg, blocks, onlyBlockId, ctx) {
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
      ctx.setStatus(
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
        ctx.setStatus(label, true);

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
            ctx.setProviderLabel(data.provider);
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
          ctx.renderAll();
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
      ctx.setStatus(`${doneCount} / ${targets.length} Block/Blöcke${provText} geprüft${skipInfo}.${replInfo}${warn}`, doneCount > 0 || errors.length === 0);
    } finally {
      if (btnOne) btnOne.disabled = false;
      if (btnAll) btnAll.disabled = false;
    }
  }

  window.HTR_EDITOR_OCR = {
    detectLinesForActiveBlock,
    recognizeBlocks,
  };
})();
