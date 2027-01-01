(() => {
  'use strict';

  function escHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, (c) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));
  }

  function clamp(v, lo, hi) {
    return Math.max(lo, Math.min(hi, v));
  }

  function pickEarliestGender(text, reFemale, reMale) {
    const mf = reFemale.exec(text);
    const mm = reMale.exec(text);
    if (mf && !mm) return 'F';
    if (mm && !mf) return 'M';
    if (mf && mm) return mf.index < mm.index ? 'F' : 'M';
    return '';
  }

  const RE_TAUFE_CUT = /\b(?:Taufpat(?:h)?en?|Patrini|Gefattern?|Gevattern?|Pat(?:h)?en?|Compater|Compatres|Taufzeugen?|Trauzeugen?|Zeugen?|Testes|Testis)\b/i;
  const RE_CHILD_F = /\b(?:Töchterlein|Toechterlein|Tochter|Mägdlein|Maegdlein|Mädchen|Maedchen|Mägdchen|Enkelin|Urenkelin|filia|puella|geborene)\b/i;
  const RE_CHILD_M = /\b(?:Söhnlein|Soehnlein|Sohn|Knabe|Junge|Enkel|Urenkel|filius|puer|geborener)\b/i;
  const RE_PERSON_F = /\b(?:Frau|Ehefrau|Hausfrau|Witwe|Wittwe|relicta|rel\.?\s*vid\.?|Mutter|Schwester|Braut|Jungfrau|Jgfr\.?|virgo|Magd|Magdt|Dienstmagd|Pächterin|Paechterin|Kolonistin|Bäuerin|Baeuerin|Büdnerin|Buednerin|Einliegerin|Tagelöhnerin|Tageloehnerin|Schäferin|Schaeferin|Müllerin|Muellerin|Schusterin|Schneiderin|Schmiedin|Krügerin|Kruegerin|Weberin|Wirtin|materna|spuria|impraegnata|impraeg\.?|stuprata|stupr\.?|deflorata|puerpera|uxor|ux\.|vidua|vid\.|mater|soror|sponsa)\b/i;
  const RE_PERSON_M = /\b(?:Herr|Ehemann|Witwer|Wittwer|relictus|Vater|Bruder|Bräutigam|Braeutigam|Junggesell|Knecht|famulus|Pächter|Paechter|Kolonist|Bauer|Büdner|Buedner|Einlieger|Tagelöhner|Tageloehner|Schäfer|Schaefer|Müller|Mueller|Schuster|Schneider|Schmied|Krüger|Krueger|Weber|Zimmermann|Tischler|Wirt|Pastor|Prediger|Küster|Kuester|edituus|Schulmeister|ludimoderator|ludimod\.?|praeceptor|magister|Soldat|Reiter|Hausmann|paternus|spurius|stuprator|maritus|viduus|pater|frater|sponsus|juvenis)\b/i;

  function detectSexFromText(rawText, entryType) {
    const srcTxt = String(rawText || '').replace(/\s+/g, ' ').trim();
    if (!srcTxt) return '';
    const isTaufe = !entryType || entryType === 'taufe';
    const scanTxt = isTaufe ? srcTxt.split(RE_TAUFE_CUT)[0] : srcTxt;
    let detected = pickEarliestGender(scanTxt, RE_CHILD_F, RE_CHILD_M);
    if (detected === '' && !isTaufe) {
      detected = pickEarliestGender(scanTxt, RE_PERSON_F, RE_PERSON_M);
    }
    return detected;
  }

  function normalizeSexValue(val) {
    const normVal = String(val || '').trim().toUpperCase();
    if (['M', 'MÄNNLICH', 'MAENNLICH', 'MALE', 'SOHN', 'SÖHNLEIN', 'JUNGE', 'KNABE', 'ENKEL', 'FILIUS', 'HERR', 'PÄCHTER', 'KOLONIST'].includes(normVal)) {
      return 'M';
    }
    if (['F', 'W', 'WEIBLICH', 'FEMALE', 'TOCHTER', 'TÖCHTERLEIN', 'MÄDCHEN', 'MAEDCHEN', 'ENKELIN', 'FILIA', 'FRAU', 'PÄCHTERIN', 'KOLONISTIN'].includes(normVal)) {
      return 'F';
    }
    if (['U', 'UNBEKANNT', 'UNKNOWN'].includes(normVal)) {
      return 'U';
    }
    return '';
  }

  function tr(key, fallback, vars) {
    const dict = (window.HTR_EDITOR && window.HTR_EDITOR.i18n) || {};
    let out = Object.prototype.hasOwnProperty.call(dict, key) ? String(dict[key]) : String(fallback || key);
    if (vars && typeof vars === 'object') {
      Object.keys(vars).forEach((k) => {
        out = out.replace(new RegExp(':' + k + '\\b', 'g'), String(vars[k]));
      });
    }
    return out;
  }

  window.HTR_EDITOR_UTILS = {
    escHtml,
    clamp,
    pickEarliestGender,
    detectSexFromText,
    normalizeSexValue,
    tr,
  };
})();
