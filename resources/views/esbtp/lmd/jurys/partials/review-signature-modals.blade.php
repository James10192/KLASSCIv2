<div class="juy-modal" x-show="reviewOpen" x-cloak @keydown.escape.window="closeReview()">
    <div class="juy-modal-body juy-review-body" role="dialog" aria-modal="true" aria-label="Revue du jury" @click.outside="closeReview()">
        <h2><i class="fas fa-shield-halved"></i> <span x-text="review.title"></span></h2>
        <p style="color:#475569;font-size:.9rem;line-height:1.55;" x-text="review.message"></p>
        <div x-show="review.kind === 'auto'" class="juy-review-panel">
            <template x-if="!review.loaded && !review.error"><p class="juy-review-muted" role="status">Chargement des référentiels disponibles…</p></template>
            <template x-if="review.loaded">
                <div class="juy-review-choices">
                    <button type="button" class="juy-review-choice" x-show="!review.pinned" :class="review.mode === 'current' ? 'is-selected' : ''" :aria-pressed="review.mode === 'current'" :disabled="busy" @click="choisirCourant()">
                        <strong><i class="fas fa-sliders"></i> Paramètres actuels</strong>
                        <span>Calcul courant, sans référence historique approuvée.</span>
                    </button>
                    <template x-if="review.annuel">
                        <div>
                            <p class="juy-review-muted">Choisissez une référence approuvée pour chacun des deux semestres.</p>
                            <template x-for="groupe in review.groupes" :key="groupe.semestre">
                                <div class="juy-review-panel" style="margin-top:.5rem;">
                                    <strong x-text="'Semestre '+groupe.semestre"></strong>
                                    <p class="juy-review-muted" x-show="!groupe.references.length">Aucune référence approuvée disponible.</p>
                                    <template x-for="ref in groupe.references" :key="ref.reference_id">
                                        <button type="button" class="juy-review-choice" :class="review.selections[groupe.semestre]?.reference_id === ref.reference_id ? 'is-selected' : ''" :aria-pressed="review.selections[groupe.semestre]?.reference_id === ref.reference_id" :disabled="busy" @click="choisirReferenceAnnuelle(groupe.semestre, ref)">
                                            <strong><i class="fas fa-shield-halved"></i> Référence v<span x-text="ref.version"></span></strong>
                                            <span x-text="'Capturée le '+ref.capturee_le+' · Approbation #'+ref.approval_id"></span>
                                        </button>
                                    </template>
                                    <button type="button" class="juy-btn juy-btn--secondary" x-show="groupe.suivant" :disabled="busy" @click="chargerReferencesAnnuellesSuivantes(groupe)">Versions précédentes</button>
                                </div>
                            </template>
                            <button type="button" class="juy-btn juy-btn--primary h-11" :disabled="busy || review.groupes.length !== 2 || !review.groupes.every(g => review.selections[g.semestre])" @click="revoirAnnuel()">Vérifier les deux semestres</button>
                        </div>
                    </template>
                    <template x-for="ref in review.references" :key="ref.reference_id">
                        <button type="button" class="juy-review-choice" :class="review.selected?.reference_id === ref.reference_id ? 'is-selected' : ''" :aria-pressed="review.selected?.reference_id === ref.reference_id" :disabled="busy" @click="choisirReference(ref)">
                            <strong><i class="fas fa-shield-halved"></i> Référence v<span x-text="ref.version"></span></strong>
                            <span x-text="'Capturée le '+ref.capturee_le+' · Approbation #'+ref.approval_id"></span>
                            <span x-show="review.pinned">Référence épinglée du jury</span>
                        </button>
                    </template>
                    <button type="button" class="juy-btn juy-btn--secondary" x-show="review.nextReference" :disabled="busy" @click="chargerReferencesSuivantes()">Charger les versions précédentes</button>
                    <p class="juy-review-muted" x-show="review.pinned && !review.annuel && review.references.length === 0">La référence épinglée n’est plus disponible : contactez le SuperAdmin.</p>
                </div>
            </template>
            <p role="alert" class="juy-review-error" x-show="review.error" x-text="review.error"></p>
            <template x-if="review.preview">
                <div class="juy-review-result">
                    <div class="juy-review-summary">
                        <div><strong x-text="review.preview.effectif"></strong><span>Dossiers vérifiés</span></div>
                        <div><strong x-text="review.preview.a_calculer"></strong><span>À appliquer</span></div>
                        <div><strong x-text="review.preview.derogations_preservees"></strong><span>Votes conservés</span></div>
                    </div>
                    <p class="juy-review-muted">Validation : <strong x-text="review.preview.parametres.validation"></strong>/20 · Éliminatoire : <strong x-text="review.preview.parametres.eliminatoire"></strong>/20. La revue est valable 10 minutes.</p>
                    <div class="juy-review-chips">
                        <template x-for="[code, total] in Object.entries(review.preview.synthese)" :key="code"><span class="juy-dec-chip" x-text="(code === 'a_revoir' ? 'À revoter' : (decisionLabels[code] || code))+' : '+total"></span></template>
                    </div>
                    <p class="juy-review-muted" x-text="'Dossiers '+((review.page-1)*25+1)+' à '+Math.min(review.page*25,review.preview.effectif)+' sur '+review.preview.effectif+' — revue complète consultable.'"></p>
                    <div class="juy-review-table">
                        <template x-for="item in review.preview.exemples" :key="item.etudiant_id">
                            <div class="juy-review-row"><strong x-text="item.nom || 'Étudiant #'+item.etudiant_id"></strong><span x-text="Number(item.moyenne).toFixed(2)+' /20 · '+item.credits_obtenus+'/'+item.credits_attendus+' crédits'"></span><span x-text="item.vote_obsolete ? 'Vote à renouveler' : (decisionLabels[item.decision] || item.decision)"></span></div>
                        </template>
                    </div>
                    <div class="juy-review-chips" style="justify-content:space-between">
                        <button type="button" class="juy-btn juy-btn--secondary" :disabled="busy || review.page <= 1" @click="chargerPageRevue(review.page-1)">Précédent</button>
                        <button type="button" class="juy-btn juy-btn--secondary" :disabled="busy || !review.preview.suivant" @click="chargerPageRevue(review.preview.suivant)">Suivant</button>
                    </div>
                    <p class="juy-review-muted" x-show="review.votes?.length > 0">Les dossiers suivants nécessitent un nouveau vote avant toute application.</p>
                    @include('esbtp.lmd.jurys.partials.revue-votes-obsoletes')
                    <p class="juy-review-muted" x-show="review.preview.aggregate_verification_available">Moyennes et crédits vérifiés sur les ECUE effectifs, les coefficients et les règles d’acquisition conservés. La génération initiale du bulletin n’est pas certifiée.</p>
                    <p class="juy-review-muted" x-show="!review.preview.aggregate_verification_available">Cette référence ne conserve pas les coefficients nécessaires au contrôle des agrégats. La génération initiale du bulletin n’est pas certifiée.</p>
                    <p class="juy-review-muted">Une modification des données avant confirmation impose une nouvelle revue.</p>
                </div>
            </template>
        </div>
        <div x-show="review.kind === 'rectify'" style="margin-top:1rem;">
            <label for="rectification_motif" style="display:block;font-size:.78rem;font-weight:700;color:#475569;margin-bottom:.35rem;">Motif de rectification</label>
            <textarea id="rectification_motif" x-model="review.motif" rows="4" maxlength="1000" style="width:100%;padding:.65rem;border:1px solid #cbd5e1;border-radius:10px;font-size:.9rem;" placeholder="Ex: erreur matérielle détectée après publication, correction validée par le jury."></textarea>
            <p style="margin:.35rem 0 0;color:#64748b;font-size:.78rem;">Le motif sera conservé dans le cycle de vie du document remplacé.</p>
            <p class="juy-review-muted" x-show="busy && !review.rectification" role="status">Analyse des décisions et des nouvelles notes…</p>
            <div x-show="review.error" class="juy-review-error" role="alert">
                <span x-text="review.error"></span>
                <button type="button" class="juy-btn juy-btn--secondary h-11" :disabled="busy" @click="chargerRectification()">Relancer la revue</button>
            </div>
            <template x-if="review.kind === 'rectify' && review.rectification?.requise">
                <div class="juy-review-result" style="margin-top:.75rem;">
                    <p class="juy-review-muted" x-text="'PV v'+review.rectification.version_pv+' · '+review.rectification.effectif+' dossiers vérifiés · '+review.votes.length+' vote(s) à renouveler. Revue valable 10 minutes.'"></p>
                    <p x-show="review.votes.length === 0" class="juy-review-muted">Aucune dérogation obsolète détectée. Les votes existants sont conservés.</p>
                    @include('esbtp.lmd.jurys.partials.revue-votes-obsoletes')
                </div>
            </template>
        </div>
        <div style="margin-top:1.25rem;display:flex;gap:.5rem;justify-content:flex-end;">
            <button type="button" class="juy-btn juy-btn--secondary h-11" @click="closeReview()">Annuler</button>
            <button type="button" class="juy-btn juy-btn--primary h-11" @click="confirmReview()" :disabled="busy || (review.kind === 'rectify' && !rectificationComplete()) || (review.kind === 'auto' && (!review.loaded || !review.mode || (review.mode === 'approved' && (!review.preview || !votesComplets()))))">
                <span x-text="busy ? 'Traitement…' : review.actionLabel"></span>
            </button>
        </div>
    </div>
</div>

<div class="juy-modal" x-show="signatureOpen" x-cloak @keydown.escape.window="closeSignature()">
    <div class="juy-modal-body" role="dialog" aria-modal="true" aria-label="Signer ma présence" @click.outside="closeSignature()">
        <h2><i class="fas fa-signature"></i> Signer ma présence</h2>
        <p style="color:#475569;font-size:.85rem;line-height:1.5;">
            Cette signature sera liée à votre compte, à la date, à l'adresse IP et à votre navigateur.
        </p>
        <canvas x-ref="signatureCanvas" class="juy-signature-canvas"
                @pointerdown="startSignature($event)" @pointermove="drawSignature($event)"
                @pointerup="stopSignature()" @pointerleave="stopSignature()"></canvas>
        <div style="margin-top:1rem;display:flex;gap:.5rem;justify-content:space-between;">
            <button type="button" class="juy-btn juy-btn--secondary h-11" @click="clearSignature()">Effacer</button>
            <div style="display:flex;gap:.5rem;">
                <button type="button" class="juy-btn juy-btn--secondary h-11" @click="closeSignature()">Annuler</button>
                <button type="button" class="juy-btn juy-btn--primary h-11" @click="saveSignature()" :disabled="busy || !signatureDrawn">
                    <i class="fas fa-check"></i> Enregistrer ma signature
                </button>
            </div>
        </div>
    </div>
</div>
