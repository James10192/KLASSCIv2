<details class="jhm-sheet dpt-outside" x-ref="outside" x-show="outside.length || conflicts.length">
    <summary x-text="conflicts.length ? 'Conflits et classes à rattacher' : 'Classes à rattacher ('+outside.length+')'"></summary>
    <div class="jhm-stack">
        <div x-show="conflicts.length">
            <strong>Rattachements en double</strong>
            <small>Conservez une seule règle directe par formation. Retirez les autres avant de confirmer.</small>
            <template x-for="c in conflicts" :key="c.key">
                <button type="button" class="dpt-choice" :disabled="busy || !rights.manage || !item || item.archive" @click="inspectPath(c)">
                    <strong x-text="c.nom"></strong><small x-text="c.names"></small>
                </button>
            </template>
        </div>
        <small x-show="state.sans_parcours.length" x-text="state.sans_parcours.length+(state.sans_parcours.length===1?' classe sans parcours complet. Vérifiez sa fiche.':' classes sans parcours complet. Vérifiez leurs fiches.')"></small>
        <small x-show="unassigned && rights.manage" x-text="!item || item.archive ? 'Sélectionnez un département actif pour consulter les parcours.' : 'Choisissez une classe pour retrouver son parcours dans l’arbre.'"></small>
        <label x-show="outside.length>6">Rechercher une classe à rattacher
            <input type="search" x-model="issueSearch" @keydown.escape="issueSearch=''">
        </label>
        <p role="status" x-show="outside.length && !issues.length">Aucune classe trouvée.</p>
        <div class="dpt-options" x-show="issues.length">
            <template x-for="c in issues" :key="c.id">
                <button type="button" class="dpt-choice" :disabled="busy || !c.path || !rights.manage || !item || item.archive" @click="inspectPath(c)">
                    <strong x-text="c.nom"></strong>
                    <small x-text="c.path ? (c.conflict ? 'Conflit · ' : '') + c.parcours : 'Parcours incomplet'"></small>
                </button>
            </template>
        </div>
    </div>
</details>
