@if($droits['configure'])
<details class="jhm-sheet" x-data="{compte:''}">
    <summary>Affectations complémentaires au jury</summary>
    <p>Donnez accès à cette séance sans modifier le quorum. Chaque compte conserve ses propres permissions.</p>
    <form class="jhm-row" @submit.prevent="run(()=>mutate('affecter',{user_id:compte,retirer:false}))">
        <label>Identifiant du compte<input type="number" min="1" x-model.number="compte" required></label>
        <button class="jhm-btn" :disabled="busy || etat.verrouille">Affecter à ce jury</button>
    </form>
    <template x-for="uid in (etat.affectations || [])" :key="uid">
        <button type="button" class="jhm-btn" :disabled="busy || etat.verrouille" @click="run(()=>mutate('affecter',{user_id:uid,retirer:true}))" x-text="'Retirer le compte '+uid"></button>
    </template>
</details>
@endif
@if($droits['rules'])
<details class="jhm-sheet">
    <summary>Conditions du jury et plafonds</summary>
    <form @submit.prevent="saveRules()" @input="rulesDirty=true" class="jhm-stack">
        <fieldset class="jhm-stack" :disabled="busy || stale || etat.verrouille">
            <p>Un seul groupe doit être satisfait. Dans chaque groupe, toutes les conditions s’appliquent.</p>
            <template x-for="(group,gi) in rules.groupes" :key="gi">
                <div class="jhm-stack">
                    <div class="jhm-bar"><h3 x-text="(gi?'OU · ':'')+'Groupe '+(gi+1)"></h3>
                        <button type="button" class="jhm-btn" @click="rules.groupes.splice(gi,1); rulesDirty=true">Retirer le groupe</button>
                    </div>
                    <template x-for="(c,ci) in group" :key="ci">
                        <div class="jhm-grid">
                            <div><x-au-select label="Critère" placeholder="Critère" x-model="c.champ" :placeholder-is-first-option="false" :options="['moyenne'=>'Moyenne','credits'=>'Crédits','ue_manquantes'=>'UE non acquises','eliminatoire'=>'Note éliminatoire']"/></div>
                            <div><x-au-select label="Comparaison" placeholder="Comparer" x-model="c.operateur" :placeholder-is-first-option="false" :options="['>='=>'Au moins','<='=>'Au plus','='=>'Égal à']"/></div>
                            <label><span x-text="c.champ==='eliminatoire'?'Non = 0, oui = 1':'Valeur'"></span><input type="number" required min="0" :max="c.champ==='eliminatoire'?1:null" step="0.01" x-model.number="c.valeur"></label>
                            <button type="button" class="jhm-btn" @click="group.splice(ci,1);rulesDirty=true" :disabled="group.length===1">Retirer</button>
                        </div>
                    </template>
                    <div><button class="jhm-btn" type="button" @click="addCondition(group)">+ Condition ET</button></div>
                </div>
            </template>
            <div><button type="button" class="jhm-btn" @click="rules.groupes.push([]); addCondition(rules.groupes.at(-1))">+ Groupe de conditions</button></div>
            <h3>Plafonds facultatifs</h3>
            <div class="jhm-grid">
                <label>Points par étudiant<input type="number" min="0" step="0.01" x-model.number="rules.max_etudiant"></label>
                <label>Points par matière<input type="number" min="0" step="0.01" x-model.number="rules.max_matiere"></label>
                <label>Nombre de matières<input type="number" min="1" step="1" x-model.number="rules.max_matieres"></label>
            </div>
            <h3>Types d’évaluation par composante</h3>
            <small>Séparez les codes par une virgule. Exemple possible selon la maquette : devoir en TD, examen en CM.</small>
            <div class="jhm-grid">
                @foreach(['td','cm','tp'] as $part)
                <label>{{ strtoupper($part) }}<input type="text" :value="(rules.mapping?.{{ $part }} || []).join(', ')" @change="rules.mapping.{{ $part }}=$event.target.value.split(',').map(t=>t.trim()).filter(Boolean)"></label>
                @endforeach
            </div>
            <div><button class="jhm-btn jhm-main">Appliquer les conditions</button></div>
        </fieldset>
        <p role="status" x-show="change" x-text="change"></p>
    </form>
</details>
@endif
@if($droits['enter'] || $droits['import'] || $droits['export'] || $droits['audit'])
<details class="jhm-sheet">
    <summary>Documents de travail et procès-verbal</summary>
    <div class="jhm-stack">
        @if($droits['export'])
        <h3>Exporter la sélection filtrée (<span x-text="filtered.length"></span>)</h3>
        @if($droits['identity'])
        <label class="jhm-check"><input type="checkbox" x-model="nominatif">Inclure les identités dans le fichier de travail</label>
        @endif
        <template x-if="filtered.length"><div class="jhm-row">
            <a class="jhm-btn" :href="url+'/export/pdf'+exportQuery" target="_blank" rel="noopener">Aperçu PDF</a>
            <a class="jhm-btn" :href="url+'/export/excel'+exportQuery">Classeur Excel</a>
        </div></template>
        @endif
        @if($droits['audit'] && $droits['identity'])
            <div><a class="jhm-btn" :href="url+'/export/annexe?nominatif=1'" target="_blank" rel="noopener">Annexe confidentielle</a></div>
        @endif
        @if($droits['audit'])
            <div x-show="etat.piece"><a :href="url+'/piece'" target="_blank" rel="noopener">Consulter le PV signé</a></div>
        @endif
        @if($droits['enter'])
        <form x-ref="justif" @submit.prevent="upload()" class="jhm-stack">
            <div class="jhm-bar"><h3>PV reçu</h3></div>
            <fieldset :disabled="etat.verrouille || stale || busy" class="jhm-grid">
                <label>Référence du PV<input name="reference" required x-model="pv"></label>
                <label>PDF signé · 10 Mo max.<input name="fichier" type="file" accept="application/pdf,.pdf" :required="!etat.piece && options.pv"></label>
                <button class="jhm-btn">Enregistrer le PV</button>
            </fieldset>
        </form>
        @endif
        @if($droits['import'])
        <form @submit.prevent="importSheet(false)" x-show="!etat.verrouille" class="jhm-stack">
            <fieldset class="jhm-grid" :disabled="busy || stale">
                <label>Classeur KLASSCI · 10 Mo max.<input type="file" accept=".xlsx" x-ref="xlsx" @change="preview=null;file=$event.target.files[0]" required></label>
                <button class="jhm-btn">Contrôler le classeur</button>
            </fieldset>
            <template x-if="preview"><div class="jhm-stack">
                <strong x-text="preview.length+' propositions à vérifier'"></strong>
                <div class="jhm-scroll" style="max-height:22rem"><table>
                    <thead><tr><th>Dossier</th><th>Matière</th><th>Cible</th><th>Points</th><th>Motif</th></tr></thead>
                    <tbody><template x-for="(l,i) in preview" :key="i"><tr>
                        <td x-text="etat.dossiers.find(d=>d.etudiant_id===l.etudiant_id)?.code"></td>
                        <td x-text="l.resultat?.matiere || etat.dossiers.find(d=>d.etudiant_id===l.etudiant_id)?.matieres.find(m=>m.matiere_id===l.matiere_id)?.matiere"></td>
                        <td x-text="l.composante.toUpperCase()"></td><td x-text="fmt(l.points)"></td><td x-text="l.motif"></td>
                    </tr></template></tbody>
                </table></div>
                <button class="jhm-btn jhm-main" type="button" :disabled="busy || stale || !preview.length" @click="importSheet(true)">Créer les brouillons</button>
            </div></template>
        </form>
        @endif
    </div>
</details>
@endif
@if($droits['project'])
@push('scripts')
    <script src="{{ asset('js/lmd-salle.js') }}?v={{ filemtime(public_path('js/lmd-salle.js')) }}"></script>
@endpush
<section class="jhm-sheet jhm-stack" x-data="salleJury()" x-show="!etat.verrouille">
    <div class="jhm-bar">
        <h2><i class="fas fa-display"></i> Projection</h2>
        <button class="jhm-btn" :disabled="busy || stale" x-show="!etat.pilote" @click="project('prendre')">Prendre la main</button>
        <span x-show="etat.pilote && !pilot">Projection pilotée par un autre compte</span>
        @if($droits['configure'])
            <button class="jhm-btn" x-show="etat.pilote && !pilot" :disabled="busy" @click="ask('Reprendre la main et suspendre la projection en cours ?',()=>project('prendre'))">Reprendre le pilotage</button>
        @endif
        <div class="jhm-row" x-show="pilot">
            <a class="jhm-btn" :href="url+'/salle'" @click="prepare($el,url)" target="_blank" rel="noopener">Ouvrir l’écran de salle</a>
            <button type="button" class="jhm-btn" x-show="connected" :disabled="busy || stale" @click="attach()">Relier l’écran déjà ouvert</button>
            <button type="button" class="jhm-btn" :disabled="busy || stale" @click="leaveRoom()">Changer de classe</button>
            <button class="jhm-btn jhm-main" :disabled="busy" @click="project('pause')"><i class="fas fa-pause"></i> Pause</button>
        </div>
    </div>
    <div x-show="pilot" class="jhm-stack">
        <p class="jhm-info" x-show="notice" role="status" x-text="notice"></p>
        <small x-show="canLink">Pour poursuivre dans la même fenêtre, changez de classe, prenez la main sur le jury suivant puis reliez l’écran déjà ouvert. La reprise se fait en pause.</small>
        <small x-show="!canLink">Ce navigateur nécessite une nouvelle fenêtre de salle à chaque changement de classe.</small>
        <small>Sur écran dupliqué, coupez le partage avant toute saisie privée. Sur écran étendu, déplacez uniquement la fenêtre de salle vers le projecteur.</small>
        <p class="jhm-info" role="status" x-show="!filtered.length" x-text="etat.dossiers.length ? 'Aucun dossier à projeter avec ces filtres. Modifiez la recherche dans la liste des dossiers.' : 'Aucun dossier à projeter pour ce jury.'"></p>
        <div class="jhm-row" x-show="filtered.length">
            <button class="jhm-btn" :disabled="busy || !roomPage" @click="roomPage--" aria-label="Page précédente">‹</button>
            <button class="jhm-btn" :disabled="busy || !roomIds.length" @click="project('tableau',{ids:roomIds})" x-text="roomIds.length ? 'Projeter les dossiers '+(roomPage*8+1)+' à '+(roomPage*8+roomIds.length) : 'Revenez à la page précédente'"></button>
            <button class="jhm-btn" :disabled="busy || (roomPage+1)*8 >= filtered.length" @click="roomPage++" aria-label="Page suivante">›</button>
            <small>Pour projeter un dossier, choisissez sa proposition dans la revue.</small>
        </div>
        <form class="jhm-grid" @submit.prevent="ask('Transférer le pilotage au compte '+recipient+' ?',()=>project('ceder',{user_id:recipient}))">
            <label>Identifiant du prochain pilote<input type="number" min="1" required x-model.number="recipient"></label>
            <button class="jhm-btn" :disabled="busy">Transférer la main</button>
        </form>
    </div>
    <small x-text="'Votre identifiant de pilotage · '+etat.acteur"></small>
    <button class="jhm-btn" :disabled="busy" x-show="!pilot && etat.pilote" @click="run(()=>read(true))">Vérifier le transfert</button>
</section>
@endif
