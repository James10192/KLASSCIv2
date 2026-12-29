<div x-cloak x-show="stale || (!ready && !busy)" class="jhm-bar jhm-info">
    <p>Vérifiez l’état du jury avant de poursuivre. Les dossiers à valider devront être cochés à nouveau.</p>
    <button type="button" class="jhm-btn" :disabled="busy" @click="run(()=>read())">Reprendre la revue</button>
</div>
<template x-if="recovery && !stale">
    <section class="jhm-sheet jhm-stack" aria-labelledby="jhm-review-title">
        <div class="jhm-bar">
            <h2 id="jhm-review-title" x-ref="reviewTitle" tabindex="-1">Revoir les saisies en attente</h2>
            <small x-text="'Version '+recovery.from+' → '+recovery.to"></small>
        </div>
        <p class="jhm-info">Choisissez les éléments à remettre dans le formulaire. Aucune proposition ne sera enregistrée ni projetée. Les simulations, votes et sélections sont à refaire.</p>
        <template x-if="recovery.row">
            <div class="jhm-stack">
                <h3 x-text="recovery.title"></h3>
                <div class="jhm-grid">
                    <div>Note précédente<strong class="d-block" x-text="fmt(recovery.before)"></strong></div>
                    <div>Note actuelle<strong class="d-block" x-text="fmt(recovery.now)"></strong></div>
                    <div>Votre ajout<strong class="d-block" x-text="fmt(recovery.row.points)"></strong></div>
                    <div x-show="recovery.other != null">Ajout déjà proposé<strong class="d-block" x-text="fmt(recovery.other)"></strong></div>
                </div>
                <p x-show="recovery.row.motif">Votre motif · <span x-text="recovery.row.motif"></span></p>
                <label x-show="recovery.canEdit" class="jhm-check"><input type="checkbox" x-model="recovery.keepRow">Reprendre la saisie pour une nouvelle simulation</label>
                <p x-show="!recovery.canEdit" class="jhm-error" x-text="recovery.other != null ? 'Un brouillon existe déjà pour cette cible. Consultez-le dans la revue.' : 'Les nouvelles conditions ne permettent plus cette saisie.'"></p>
            </div>
        </template>
        <template x-if="recovery.rules || recovery.previousRules !== recovery.currentRules">
            <div class="jhm-stack">
                <h3>Conditions du jury</h3>
                <div class="jhm-grid">
                    <div><strong>Avant</strong><p x-text="recovery.previousRules"></p></div>
                    <div><strong>Actuellement</strong><p x-text="recovery.currentRules"></p></div>
                    <div x-show="recovery.rules"><strong>Votre saisie</strong><p x-text="describeRules(recovery.rules || {})"></p></div>
                </div>
                <label class="jhm-check" x-show="recovery.rules"><input type="checkbox" x-model="recovery.keepRules">Reprendre mes conditions dans le formulaire</label>
            </div>
        </template>
        <template x-if="recovery.pv !== null">
            <div>
                <h3>Référence du PV</h3>
                <p>Référence actuelle · <span x-text="etat.reference || 'Non renseignée'"></span></p>
                <label class="jhm-check"><input type="checkbox" x-model="recovery.keepPv">Reprendre ma référence · <span x-text="recovery.pv || 'Vide'"></span></label>
            </div>
        </template>
        <div class="jhm-row">
            <button type="button" class="jhm-btn jhm-main" :disabled="busy" x-show="recovery.keepRow || recovery.keepRules || recovery.keepPv" @click="resolveReview(true)">Reprendre les éléments cochés</button>
            <button type="button" class="jhm-btn" :disabled="busy" @click="resolveReview(false)">Écarter mes saisies locales</button>
        </div>
    </section>
</template>
