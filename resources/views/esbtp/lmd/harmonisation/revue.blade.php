<section class="jhm-sheet jhm-stack">
    <div class="jhm-bar">
        <h2>Revue des ajustements (<span x-text="etat.lignes.length"></span>)</h2>
        @if($droits['validate'])
            <button class="jhm-btn" x-show="!etat.verrouille && drafts.length" @click="ids=ids.length ? [] : conforming" x-text="ids.length?'Désélectionner':'Cocher les propositions conformes'"></button>
        @endif
    </div>
    <p x-show="!etat.lignes.length">Aucune proposition enregistrée pour ce jury.</p>
    <div class="jhm-scroll" x-show="etat.lignes.length">
        <table>
            <thead><tr><th>Dossier</th><th>Matière</th><th>Avant → Après</th><th>Résultat</th><th>État</th><th>Actions</th></tr></thead>
            <tbody><template x-for="l in etat.lignes" :key="l.id">
                <tr><td>
                    <label class="jhm-check">
                        @if($droits['validate'] || $droits['enter'] || $droits['propose'])
                        <input x-show="l.statut==='brouillon' && !etat.verrouille" type="checkbox" x-model.number="ids" :value="l.id">
                        @endif
                        <span x-text="label(l.etudiant_id)"></span>
                    </label>
                </td>
                <td><strong x-text="l.resultat?.matiere"></strong><small x-text="'S'+l.semestre+' · '+l.composante.toUpperCase()+' +'+fmt(l.points)"></small></td>
                <td x-text="fmt(l.resultat?.avant)+' → '+fmt(l.resultat?.apres)"></td>
                <td><strong x-text="fmt(l.resultat?.moyenne)"></strong><small x-text="verdict(l.resultat?.decision)"></small><small x-text="l.resultat?.alerte"></small></td>
                <td><span x-text="({brouillon:'Brouillon',valide:'Validé',annule:'Annulé'})[l.statut]"></span><small x-show="l.derogation">Dérogation</small>
                    <details x-show="l.motif"><summary>Justification</summary><span x-text="l.motif"></span><small x-text="l.vote"></small></details>
                </td>
                <td><button class="jhm-btn" x-show="pilot && l.statut!=='annule'" :disabled="busy || stale" @click="project('dossier',{id:l.id})">Projeter</button></td></tr>
            </template></tbody>
        </table>
    </div>
    <div x-show="ids.length && !etat.verrouille" class="jhm-bar">
        <span x-text="'Sélection · '+ids.length"></span>
        <div class="jhm-row">
            @if($droits['propose'] || $droits['enter'])
            <button class="jhm-btn" :disabled="busy || stale" @click="batch('annuler')">Annuler les brouillons</button>
            @endif
            @if($droits['validate'])
            <button class="jhm-btn jhm-main" :disabled="busy || stale || isolatedException || selfReview" @click="batch('valider')">Valider la sélection</button>
            @endif
        </div>
    </div>
    <p class="jhm-info" x-show="isolatedException">Examinez les dérogations un étudiant à la fois.</p>
    @if($droits['validate'])
        <p class="jhm-info" x-show="selfReview">Une autre personne doit valider vos saisies. Cochez toutes les propositions du même dossier ensemble.</p>
    @endif
    @if($droits['issue'])
        <div class="jhm-bar" x-show="!etat.verrouille && !drafts.length">
            <small>Vérifiez les décisions et les signatures avant l’émission.</small>
            <button class="jhm-btn" :disabled="busy || stale" @click="issue()">Émettre le PV officiel</button>
        </div>
    @endif
</section>
