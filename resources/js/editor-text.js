(() => {
  'use strict';

  const utils = window.HTR_EDITOR_UTILS || {};
  const escHtml = utils.escHtml || ((s) => String(s ?? ''));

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

  window.HTR_EDITOR_TEXT = {
    hasUncertainMarkers,
    renderHighlight,
  };
})();
