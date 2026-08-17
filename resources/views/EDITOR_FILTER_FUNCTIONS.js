/* JavaScript functions for Confidence Filtering & Sorting */
/* Add these to editor.phtml after the existing functions */

// Enhanced renderData with confidence classes
function renderDataWithConfidence(data) {
    textLines.innerHTML = '';
    overlaySvg.innerHTML = '';

    let flatIndex = 0;

    // Handle different possible JSON structures
    let lines = [];
    if (data.pages && Array.isArray(data.pages)) {
        data.pages.forEach(p => {
            if (p.lines) lines = lines.concat(p.lines);
        });
    } else if (data.lines && Array.isArray(data.lines)) {
        lines = data.lines;
    } else if (Array.isArray(data)) {
        lines = data;
    }

    state.lines = lines; // Keep ref for saving

    lines.forEach((line, index) => {
        // 1. Draw SVG Rect
        if (line.bbox && line.bbox.length === 4) {
            const rect = document.createElementNS("http://www.w3.org/2000/svg", "rect");
            rect.setAttribute('x', line.bbox[0]);
            rect.setAttribute('y', line.bbox[1]);
            rect.setAttribute('width', line.bbox[2]);
            rect.setAttribute('height', line.bbox[3]);
            rect.classList.add('bbox');
            rect.dataset.index = index;
            rect.onclick = (e) => {
                e.stopPropagation();
                activateLine(index);
            };
            overlaySvg.appendChild(rect);
        }

        // 2. Create Editor Input with confidence styling
        const div = document.createElement('div');
        div.className = 'line-editor';
        div.id = 'line-editor-' + index;
        div.dataset.confidence = line.confidence || 0;
        div.dataset.index = index;

        // Add confidence-based background class
        const conf = line.confidence || 0;
        let confClass = 'conf-low';
        let confBgClass = 'conf-low-bg';
        if (conf > 0.8) {
            confClass = 'conf-high';
            confBgClass = 'conf-high-bg';
        } else if (conf >= 0.6) {
            confClass = 'conf-medium';
            confBgClass = 'conf-medium-bg';
        }
        div.classList.add(confBgClass);

        div.innerHTML = `
            <div style="display:flex; justify-content:space-between; font-size: 0.8em; color: #666; margin-bottom: 3px;">
                <span>Zeile ${index + 1}</span>
                <span class="${confClass}">Conf: ${Math.round((line.confidence || 0) * 100)}%</span>
            </div>
            <textarea 
                style="width:100%; border: 1px solid #ddd; border-radius: 2px; padding: 5px; font-family: monospace;" 
                rows="2"
                onfocus="highlightBox(${index})"
                oninput="updateLineText(${index}, this.value)"
            >${line.text || ''}</textarea>
        `;
        textLines.appendChild(div);
    });

    if (lines.length === 0) {
        textLines.innerHTML = '<div style="padding:20px;">Keine Textelemente erkannt.</div>';
    }

    // Update stats
    updateFilterStats();
}

// Filter by confidence
function filterByConfidence(filter) {
    const editors = document.querySelectorAll('.line-editor');

    editors.forEach(editor => {
        const conf = parseFloat(editor.dataset.confidence) || 0;
        let show = true;

        switch (filter) {
            case 'low':
                show = conf < 0.6;
                break;
            case 'medium':
                show = conf >= 0.6 && conf <= 0.8;
                break;
            case 'high':
                show = conf > 0.8;
                break;
            case 'all':
            default:
                show = true;
        }

        if (show) {
            editor.classList.remove('hidden');
        } else {
            editor.classList.add('hidden');
        }
    });

    updateFilterStats();
}

// Sort lines
function sortLines(sortOrder) {
    const container = document.getElementById('text-lines');
    const editors = Array.from(document.querySelectorAll('.line-editor'));

    editors.sort((a, b) => {
        const confA = parseFloat(a.dataset.confidence) || 0;
        const confB = parseFloat(b.dataset.confidence) || 0;
        const indexA = parseInt(a.dataset.index) || 0;
        const indexB = parseInt(b.dataset.index) || 0;

        switch (sortOrder) {
            case 'confidence-asc':
                return confA - confB;
            case 'confidence-desc':
                return confB - confA;
            case 'position':
            default:
                return indexA - indexB;
        }
    });

    // Re-append in sorted order
    editors.forEach(editor => container.appendChild(editor));

    updateFilterStats();
}

// Update filter statistics
function updateFilterStats() {
    const editors = document.querySelectorAll('.line-editor');
    const visible = document.querySelectorAll('.line-editor:not(.hidden)');

    document.getElementById('total-count').textContent = editors.length;
    document.getElementById('visible-count').textContent = visible.length;
}
