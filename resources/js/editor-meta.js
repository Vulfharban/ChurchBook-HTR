(() => {
  'use strict';

  function getEntityValue(block, entityType, role) {
    const matches = (block.entities || []).filter((e) => e.entity_type === entityType && (!role || e.role === role));
    if (entityType === 'date') {
      return matches.map((m) => (m.normalized_value && String(m.normalized_value).trim() !== '') ? m.normalized_value : m.value).join(', ');
    }
    return matches.map((m) => m.value).join(', ');
  }

  function getLatestImport(b) {
    if (!b || !Array.isArray(b.imports) || b.imports.length === 0) return null;
    for (let i = b.imports.length - 1; i >= 0; i--) {
      const imp = b.imports[i];
      if (imp && String(imp.xref || '').trim() !== '') return imp;
    }
    return null;
  }

  function createMetaController(cfg, els, getActiveBlock) {
    const baptPlaceStorageKey = 'htr_last_bapt_place_' + (cfg.tree || 'default');
    const yearStorageKey = 'htr_last_year_' + (cfg.tree || 'default');
    const entryNoStorageKey = 'htr_last_entry_no_' + (cfg.tree || 'default');
    const bookPageStorageKey = 'htr_last_book_page_' + (cfg.tree || 'default');
    const defaultSourceXref = els.sourceXrefEl ? els.sourceXrefEl.value.trim() : '';
    const placeCache = new Map();
    let placeTimer = null;

    function blockMetaKey(blockId) {
      return 'htr_block_meta_' + String(blockId);
    }

    function saveCurrentBlockMeta() {
      const b = getActiveBlock();
      if (!b || !b.id) return;
      try {
        localStorage.setItem(blockMetaKey(b.id), JSON.stringify({
          book_page: els.bookPageEl ? els.bookPageEl.value.trim() : '',
          year: els.yearEl ? els.yearEl.value.trim() : '',
          entry_no: els.entryNoEl ? els.entryNoEl.value.trim() : '',
          quality: els.qualityEl ? els.qualityEl.value.trim() : 'mäßig lesbar',
          source_xref: els.sourceXrefEl ? els.sourceXrefEl.value.trim() : '',
          person_xref: els.personEl ? els.personEl.value.trim() : '',
          family_xref: els.familyEl ? els.familyEl.value.trim() : '',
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

      const isImported = String(b.status || '') === 'imported';
      let stickyPage = '';
      let stickyYear = '';
      let stickyEntryNo = '';
      try {
        stickyPage = (localStorage.getItem(bookPageStorageKey) || '').trim();
        stickyYear = (localStorage.getItem(yearStorageKey) || '').trim();
        stickyEntryNo = (localStorage.getItem(entryNoStorageKey) || '').trim();
      } catch (_) {}

      if (saved && typeof saved === 'object') {
        const savedPage = String(saved.book_page ?? '').trim();
        const savedYear = String(saved.year ?? '').trim();
        const savedEntryNo = String(saved.entry_no ?? '').trim();
        if (els.bookPageEl) els.bookPageEl.value = (savedPage !== '' || isImported) ? savedPage : stickyPage;
        if (els.yearEl) els.yearEl.value = (savedYear !== '' || isImported) ? savedYear : stickyYear;
        if (els.entryNoEl) els.entryNoEl.value = (savedEntryNo !== '' || isImported) ? savedEntryNo : stickyEntryNo;
        if (els.qualityEl && saved.quality) els.qualityEl.value = String(saved.quality);
        if (els.sourceXrefEl) els.sourceXrefEl.value = String(saved.source_xref ?? defaultSourceXref);
        if (els.personEl) els.personEl.value = String(saved.person_xref ?? '');
        if (els.familyEl) els.familyEl.value = String(saved.family_xref ?? '');
      } else {
        if (els.bookPageEl) els.bookPageEl.value = stickyPage;
        if (els.yearEl) els.yearEl.value = stickyYear;
        if (els.entryNoEl) els.entryNoEl.value = stickyEntryNo;
        if (els.qualityEl) els.qualityEl.value = 'mäßig lesbar';
        if (els.sourceXrefEl) els.sourceXrefEl.value = defaultSourceXref;
        if (els.personEl) els.personEl.value = '';
        if (els.familyEl) els.familyEl.value = '';
      }
    }

    function getSavedBaptPlace() {
      try { return (localStorage.getItem(baptPlaceStorageKey) || '').trim(); } catch (_) { return ''; }
    }

    function saveBaptPlace(val) {
      try {
        const v = String(val || '').trim();
        if (v !== '') localStorage.setItem(baptPlaceStorageKey, v);
      } catch (_) {}
    }

    function fetchPlaceSuggestions(query) {
      if (!els.placesDatalist || !cfg.searchPlacesUrl) return;
      const q = String(query || '').trim();
      if (q.length < 2) return;
      const apply = (list) => {
        els.placesDatalist.innerHTML = '';
        list.forEach((p) => {
          const opt = document.createElement('option');
          opt.value = p;
          els.placesDatalist.appendChild(opt);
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

    function prefillImportedXref(b) {
      const latest = getLatestImport(b);
      if (!latest) return;
      const xref = String(latest.xref || '').trim();
      if (!xref) return;
      const isFam = String(latest.target_type || '') === 'family';
      if (isFam) {
        if (els.familyEl && !els.familyEl.value.trim()) els.familyEl.value = xref;
      } else {
        if (els.personEl && !els.personEl.value.trim()) els.personEl.value = xref;
      }
    }

    function bindMetaInputs() {
      [els.bookPageEl, els.yearEl, els.entryNoEl, els.qualityEl, els.sourceXrefEl, els.personEl, els.familyEl].forEach((el) => {
        el?.addEventListener('change', saveCurrentBlockMeta);
        el?.addEventListener('input', saveCurrentBlockMeta);
      });
      const bindSticky = (el, key) => {
        el?.addEventListener('change', () => {
          try {
            const v = el.value.trim();
            if (v !== '') localStorage.setItem(key, v);
            else localStorage.removeItem(key);
          } catch (_) {}
        });
      };
      bindSticky(els.bookPageEl, bookPageStorageKey);
      bindSticky(els.yearEl, yearStorageKey);
      bindSticky(els.entryNoEl, entryNoStorageKey);
    }

    function advanceStickyDefaults(curBookPage, curYear, curEntryNo) {
      try {
        if (curBookPage !== '') localStorage.setItem(bookPageStorageKey, curBookPage);
        if (curYear !== '') localStorage.setItem(yearStorageKey, curYear);
        if (/^\d+$/.test(curEntryNo)) {
          localStorage.setItem(entryNoStorageKey, String(parseInt(curEntryNo, 10) + 1));
        }
      } catch (_) {}
    }

    bindMetaInputs();

    return {
      blockMetaKey,
      saveCurrentBlockMeta,
      restoreBlockMeta,
      getSavedBaptPlace,
      saveBaptPlace,
      fetchPlaceSuggestions,
      prefillImportedXref,
      advanceStickyDefaults,
    };
  }

  window.HTR_EDITOR_META = {
    getEntityValue,
    getLatestImport,
    createMetaController,
  };
})();
