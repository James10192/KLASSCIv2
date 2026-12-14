<template x-if="review.votes?.length > 0">
    <div class="juy-review-panel">
        <div class="juy-review-chips" style="justify-content:space-between;">
            <button type="button" class="juy-btn juy-btn--secondary h-11" :disabled="busy || review.index === 0" @click="review.index--">Précédent</button>
            <strong x-text="(review.index+1)+' / '+review.votes.length"></strong>
            <button type="button" class="juy-btn juy-btn--secondary h-11" :disabled="busy || review.index+1 >= review.votes.length" @click="review.index++">Suivant</button>
        </div>
        <strong x-text="review.voteDossiers[review.index].nom || 'Dossier #'+review.votes[review.index].etudiant_id"></strong>
        <div class="juy-review-summary" style="grid-template-columns:repeat(2,minmax(0,1fr));">
            <div><span>Décision précédente</span><strong x-text="decisionLabels[review.voteDossiers[review.index].ancienne_decision]"></strong><span x-text="'Moyenne : '+review.voteDossiers[review.index].ancienne_moyenne+' /20'"></span><span x-text="'Crédits : '+review.voteDossiers[review.index].anciens_credits"></span></div>
            <div><span>Nouvelle proposition</span><strong x-text="decisionLabels[review.voteDossiers[review.index].nouvelle_proposition]"></strong><span x-text="'Moyenne : '+review.voteDossiers[review.index].nouvelle_moyenne+' /20'"></span><span x-text="'Crédits : '+review.voteDossiers[review.index].nouveaux_credits+'/'+review.voteDossiers[review.index].credits_attendus"></span></div>
        </div>
        <p class="juy-review-muted">Motif précédent : <span x-text="review.voteDossiers[review.index].ancien_motif"></span></p>
        <p class="juy-review-muted">Notes effectives actuelles — les anciennes notes détaillées ne sont pas reconstituées.</p>
        <div class="juy-review-table">
            <template x-for="ecue in review.voteDossiers[review.index].ecues_actuelles" :key="(ecue.semestre ?? '')+':'+ecue.matiere_id">
                <div class="juy-review-row"><strong x-text="(ecue.semestre ? 'S'+ecue.semestre+' · ' : '')+ecue.nom"></strong><span x-text="Number(ecue.note).toFixed(2)+' /20'"></span></div>
            </template>
        </div>
        <x-au-select name="revue_nouvelle_decision" label="Nouvelle décision du jury" placeholder="Choisir une décision" icon="fa-scale-balanced" :options="\App\Models\ESBTPLMDJuryDecision::LIBELLES_DECISIONS" x-model="review.votes[review.index].decision" />
        <label for="nouveau_motif_vote" class="juy-field-label">Nouveau motif (5 caractères minimum)</label>
        <textarea id="nouveau_motif_vote" x-model="review.votes[review.index].motif" rows="3" maxlength="1000" style="width:100%;padding:.65rem;border:1px solid #cbd5e1;border-radius:10px;" placeholder="Motif du nouveau vote"></textarea>
        <x-au-select name="revue_nouveau_vote" label="Résultat du nouveau vote" placeholder="Choisir le vote" icon="fa-check-to-slot" :options="['unanime'=>'Unanime','majorite'=>'Majorité','partage_voix_president'=>'Voix du président']" x-model="review.votes[review.index].vote_resultat" />
        <p class="juy-review-muted" x-text="review.votes.filter(v => v.decision && v.motif.trim().length >= 5 && v.vote_resultat).length+' vote(s) renseigné(s) sur '+review.votes.length"></p>
    </div>
</template>
