/**
 * HTR Editor - GEDCOM Integration
 * Auto-suggest person names from family tree
 * 
 * TODO: Full implementation pending
 * - Load GEDCOM data via API
 * - Fuzzy matching for name suggestions
 * - Auto-fill person fields
 */

(function (window) {
    'use strict';

    /**
     * Load GEDCOM persons for current image (placeholder)
     */
    window.loadGedcomData = function () {
        const filename = window.HTR_FILENAME || '';

        // TODO: Implement GEDCOM API call
        fetch(`/api/gedcom/persons?image=${encodeURIComponent(filename)}`)
            .then(res => res.json())
            .then(data => {
                console.log('GEDCOM persons loaded:', data);
                window.gedcomPersons = data.persons || [];
            })
            .catch(err => {
                console.warn('GEDCOM not available:', err);
                window.gedcomPersons = [];
            });
    };

    /**
     * Suggest person name from GEDCOM based on HTR text
     */
    window.suggestPerson = function (htrText) {
        if (!window.gedcomPersons || window.gedcomPersons.length === 0) {
            return null;
        }

        // TODO: Implement fuzzy matching
        // For now, simple contains check
        for (let person of window.gedcomPersons) {
            if (htrText.toLowerCase().includes(person.name.toLowerCase())) {
                return person;
            }
        }

        return null;
    };

    /**
     * Show GEDCOM suggestion modal (placeholder)
     */
    window.showGedcomSuggestion = function (lineIndex, person) {
        console.log(`Suggestion for line ${lineIndex}:`, person);

        // TODO: Create beautiful modal UI
        // For now, just log
        alert(`GEDCOM Vorschlag:\n${person.name}\n${person.birth || ''} - ${person.death || ''}`);
    };

})(window);
