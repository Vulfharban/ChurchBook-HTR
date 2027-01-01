(() => {
  'use strict';

  const utils = window.HTR_EDITOR_UTILS || {};
  const escHtml = utils.escHtml || ((s) => String(s ?? ''));
  const getLatestImport = (window.HTR_EDITOR_META && window.HTR_EDITOR_META.getLatestImport) || (() => null);

  function renderImportedBar(highlightEl, b) {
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

  function renderClaimBar(cfg, highlightEl, b, deps) {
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
          deps.setStatus(data.error || 'Zuweisung fehlgeschlagen.', false);
          return;
        }
        b.assigned_user_id = data.assigned_user_id ? Number(data.assigned_user_id) : null;
        b.assigned_user_name = data.assigned_user_name || '';
        b.assigned_at = data.assigned_at || null;
        deps.renderBlockTabs();
        renderClaimBar(cfg, highlightEl, b, deps);
      } catch (e) {
        deps.setStatus('Netzwerkfehler: ' + (e && e.message ? e.message : String(e)), false);
      }
    };

    bar.querySelector('#htr-claim-take')?.addEventListener('click', () => {
      if (isOther && !confirm(`${assName} arbeitet gerade an diesem Block. Trotzdem übernehmen?`)) return;
      sendClaim('claim');
    });
    bar.querySelector('#htr-claim-release')?.addEventListener('click', () => sendClaim('release'));
  }

  async function checkOllamaStatus(cfg, ollamaDot) {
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

  window.HTR_EDITOR_BARS = {
    renderImportedBar,
    renderClaimBar,
    checkOllamaStatus,
  };
})();
