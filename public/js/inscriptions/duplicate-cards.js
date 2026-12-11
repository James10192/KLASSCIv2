/* Rendu canonique des résultats de doublons ; valeurs serveur échappées. */
(() => {
    const escape = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    function getInitials(fullName) {
        return (fullName || '?')
            .split(' ')
            .slice(0, 2)
            .map(p => p[0] || '')
            .join('')
            .toUpperCase();
    }

    window.klassciRenderDuplicateCards = function (duplicateModalContent, results) {
        if (!duplicateModalContent) return;

        if (results.length === 0) {
            duplicateModalContent.innerHTML = `
                <div class="alert-kl alert-kl-success">
                    <i class="fas fa-check-circle"></i>
                    <span>Aucun doublon détecté.</span>
                </div>`;
            return;
        }

        const confidenceColors = {
            'quasi-certain': { cls: 'score-high',  icon: 'fa-exclamation-triangle', label: 'Quasi-certain', color: '#dc3545' },
            'probable':      { cls: 'score-high',  icon: 'fa-exclamation-circle',   label: 'Probable',      color: '#e67e22' },
            'possible':      { cls: 'score-med',   icon: 'fa-question-circle',       label: 'Possible',      color: '#f39c12' },
            'faible':        { cls: 'score-low',   icon: 'fa-info-circle',           label: 'Faible',        color: '#6c757d' },
        };

        const cards = results.map(item => {
            const score      = Math.max(0, Math.min(100, Number(item.score) || 0));
            const confidence = item.confidence || (score >= 75 ? 'probable' : (score >= 55 ? 'possible' : 'faible'));
            const conf       = confidenceColors[confidence] || confidenceColors['faible'];
            const initials   = getInitials(item.full_name);
            const matricule  = item.matricule  || 'N/A';
            const date       = item.date_naissance || 'N/A';
            const sexe       = item.sexe === 'M' ? 'Masculin' : (item.sexe === 'F' ? 'Féminin' : 'N/A');
            let showUrl = '#';
            try {
                if (item.show_url) {
                    const url = new URL(item.show_url, location.href);
                    if (url.origin === location.origin && ['http:','https:'].includes(url.protocol)) {
                        // Conserver l'origine validee : un pathname commencant par //
                        // serait autrement reinterprete comme une autre origine au clic.
                        showUrl = url.origin + url.pathname + url.search + url.hash;
                    }
                }
            } catch (_) { /* Pas de navigation externe. */ }

            // Détail des champs qui ont matché
            const breakdown = item.breakdown || {};
            const matchDetails = [];
            if (breakdown.nom   > 0) matchDetails.push(`Nom (${Number(breakdown.nom) || 0} pts)`);
            if (breakdown.prenoms > 0) matchDetails.push(`Prénom (${Number(breakdown.prenoms) || 0} pts)`);
            if (breakdown.date  > 0) matchDetails.push(`Date naissance (${Number(breakdown.date) || 0} pts)`);
            const matchSummary = matchDetails.length
                ? `<span style="color:#555;font-size:.78rem"><i class="fas fa-check-double me-1"></i>${matchDetails.join(' · ')}</span>`
                : '';

            return `
                <div class="dupe-card ${conf.cls}" style="border-left:4px solid ${conf.color}">
                    <div class="dupe-avatar" style="background:${conf.color}">${escape(initials)}</div>
                    <div class="dupe-info">
                        <div class="dupe-name">${escape(item.full_name ?? '')}</div>
                        <div class="dupe-meta">
                            <span><i class="fas fa-id-card"></i> ${escape(matricule)}</span>
                            <span><i class="fas fa-calendar"></i> ${escape(date)}</span>
                            <span><i class="fas fa-venus-mars"></i> ${escape(sexe)}</span>
                        </div>
                        ${matchSummary ? `<div class="mt-1">${matchSummary}</div>` : ''}
                        <div class="dupe-score-bar mt-2">
                            <div class="dupe-score-fill" style="width:${Math.min(score, 100)}%;background:${conf.color}"></div>
                        </div>
                        <div class="dupe-score-label">
                            <i class="fas ${conf.icon} me-1" style="color:${conf.color}"></i>
                            Doublon ${conf.label.toLowerCase()} — score ${Math.round(score)}/100
                        </div>
                    </div>
                    <div class="dupe-actions">
                        <button type="button" class="btn-dupe-same mark-duplicate" data-show-url="${escape(showUrl)}">
                            <i class="fas fa-user-check me-1"></i>C'est la même personne
                        </button>
                        <button type="button" class="btn-dupe-view view-duplicate" data-show-url="${escape(showUrl)}">
                            <i class="fas fa-external-link-alt me-1"></i>Voir la fiche
                        </button>
                    </div>
                </div>
            `;
        }).join('');

        duplicateModalContent.innerHTML = cards;
    }
})();
