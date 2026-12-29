<div class="jhm-work">
    <section class="jhm-sheet jhm-stack">
        <div class="jhm-bar">
            <h2>Dossiers (<span x-text="filtered.length"></span>)</h2>
            <span x-text="'Éligibles · '+etat.dossiers.filter(d=>d.eligible).length"></span>
        </div>
        <div class="jhm-grid">
            <label>Recherche<input type="search" placeholder="N° de dossier ou étudiant" x-model.debounce.200ms="search" @input="resetFilter()"></label>
            <div>
                <x-au-select label="État du dossier" value="all" x-model="filter" @change="resetFilter()" :placeholder-is-first-option="false"
                    :options="['all'=>'Tous les dossiers','eligible'=>'Éligibles','other'=>'Hors critères','draft'=>'Avec proposition']"/>
            </div>
        </div>
        <div class="jhm-scroll" style="max-height:44rem">
            <table x-show="filtered.length">
                <thead style="position:sticky;top:0"><tr><th>Dossier</th><th class="jhm-num">Moyenne</th><th class="jhm-num">Crédits</th><th>Critères</th></tr></thead>
                <tbody><template x-for="d in filtered.slice(0,limit)" :key="d.etudiant_id">
                    <tr :aria-current="selected?.etudiant_id===d.etudiant_id">
                        <td><button class="jhm-btn" @click="open(d,true)" :disabled="busy" x-text="d.code"></button>
                            <small x-text="[d.nom,d.matricule].filter(Boolean).join(' · ')"></small></td>
                        <td class="jhm-num" x-text="fmt(d.moyenne)"></td>
                        <td class="jhm-num" x-text="(d.credits??'—')+' / '+(d.attendus??'—')"></td>
                        <td x-text="d.moyenne===null?'Incomplet':(d.eligible?'Éligible':'Hors critères')"></td>
                    </tr>
                </template></tbody>
            </table>
            <p x-show="!filtered.length" x-text="etat.dossiers.length?'Aucun résultat. Modifiez les filtres.':'Aucun dossier. Vérifiez les inscriptions et les bulletins de cette classe.'"></p>
            <button class="jhm-btn" x-show="filtered.length>limit" @click="limit+=30">Charger plus</button>
        </div>
    </section>
    <section class="jhm-sheet jhm-stack" x-ref="detail" tabindex="-1">
        <div x-show="!selected">
            <h2>Examen du dossier</h2>
            <p>Choisissez un numéro dans la liste pour examiner les matières et les conditions.</p>
        </div>
        <template x-if="selected">
            <div class="jhm-stack">
                <div class="jhm-bar"><h2 x-text="identify(selected)"></h2><strong x-text="fmt(selected.moyenne)+' / 20'"></strong></div>
                <div class="jhm-info">
                    <strong x-text="selected.moyenne===null?'Dossier incomplet':(selected.eligible?'Dossier éligible':'Dossier hors critères')"></strong>
                    <p x-text="(selected.raisons || []).join(' · ')"></p>
                    <p x-text="(selected.ue_manquantes??'—')+' UE non acquises · '+fmt(selected.cumul)+' points accordés'"></p>
                    <strong x-show="selected.eliminatoire">Note éliminatoire détectée</strong>
                </div>
                <label>Matières du dossier<input type="search" placeholder="Filtrer par UE ou matière" x-model.debounce.200ms="subject"></label>
                <p x-show="!subjects.length">Aucune matière disponible pour cette sélection.</p>
                <div style="overflow:auto;max-height:19rem">
                    <template x-for="group in subjects" :key="group.name">
                        <details :open="subjects.length===1 || !!subject">
                            <summary x-text="group.name"></summary>
                            <template x-for="m in group.items" :key="m.matiere_id">
                                <div class="jhm-bar mb-2">
                                    <button class="jhm-btn" :disabled="busy || stale || etat.verrouille || selected.moyenne===null || !@js($droits['enter'] || $droits['propose']) || (!selected.eligible && !@js($droits['override']))" :aria-pressed="mat?.matiere_id===m.matiere_id && mat?.semestre===m.semestre" @click="choose(m)" x-text="m.matiere"></button>
                                    <span x-text="fmt(m.moyenne)"></span>
                                </div>
                            </template>
                        </details>
                    </template>
                </div>
                @if($droits['enter'] || $droits['propose'])
                @if(!$droits['override'])
                    <p x-show="selected.moyenne!==null && !selected.eligible">Ce dossier exige une dérogation. Votre compte ne permet pas de la saisir.</p>
                @endif
                <template x-if="mat && selected.moyenne!==null && !etat.verrouille && (selected.eligible || @js($droits['override']))">
                    <form class="jhm-stack" @submit.prevent="simulate()" x-ref="editor" tabindex="-1">
                        <h3 x-text="mat.matiere+' · S'+mat.semestre"></h3>
                        <fieldset class="jhm-stack" :disabled="busy || stale" @input="result=null" @change="result=null">
                            <div class="jhm-row">
                                @foreach(['td'=>'TD','cm'=>'CM','tp'=>'TP','evaluation'=>'Évaluation'] as $val=>$label)
                                <label class="jhm-check"><input type="radio" x-model="row.composante" value="{{ $val }}">
                                    {{ $label }} @if($val!=='evaluation') <span x-text="fmt(mat.{{ $val }})"></span>@endif
                                </label>
                                @endforeach
                            </div>
                            <template x-if="row.composante==='evaluation'">
                                <div>
                                    <p x-show="!mat.evaluations.length">Aucune évaluation disponible.</p>
                                    <template x-for="e in mat.evaluations" :key="e.id">
                                        <label class="jhm-check"><input type="radio" :value="e.id" x-model.number="row.evaluation_id"><span x-text="e.titre+' · '+fmt(e.note)"></span></label>
                                    </template>
                                </div>
                            </template>
                            <div><h3>Objectif de validation</h3>
                                <div class="jhm-row">
                                @foreach(['matiere'=>'Matière','ue'=>'UE','semestre'=>'Semestre','annee'=>'Année'] as $val=>$label)
                                    @continue($jury->semestre && $val==='annee')
                                    <label class="jhm-check"><input type="radio" x-model="row.objectif" value="{{ $val }}">{{ $label }}</label>
                                @endforeach
                                </div>
                            </div>
                            <label>Points à ajouter<input type="number" min="0.01" max="20" step="0.01" placeholder="Vide pour une suggestion" x-model.number="row.points"></label>
                            <label>Motif ou référence de la décision (5 caractères min.)<textarea rows="2" maxlength="1000" x-model="row.motif"></textarea></label>
                            @if($droits['override'])
                                <label class="jhm-check"><input type="checkbox" x-model="row.derogation">Dérogation motivée</label>
                                <div x-show="row.derogation">
                                    <x-au-select x-model="row.vote" label="Vote" placeholder="Résultat du vote" :options="['unanime'=>'Unanimité','majorite'=>'Majorité','partage_voix_president'=>'Partage, voix du président']"/>
                                </div>
                            @endif
                            <button class="jhm-btn" :disabled="row.composante==='evaluation' && !row.evaluation_id" x-text="row.points?'Simuler cet ajout':'Suggérer les points'"></button>
                        </fieldset>
                        <template x-if="result">
                            <div class="jhm-stack" aria-live="polite">
                                <div class="jhm-info"><strong>Simulation non publiée</strong>
                                    <p x-text="row.composante.toUpperCase()+' · '+fmt(result.avant)+' → '+fmt(result.apres)+' (+'+fmt(result.points)+')'"></p>
                                </div>
                                <table><thead><tr><th>Résultat</th><th class="jhm-num">Simulé</th></tr></thead><tbody>
                                    @foreach(['moyenne_matiere'=>'Matière','moyenne_ue'=>'UE','moyenne_semestre'=>'Semestre','moyenne'=>'Moyenne du jury'] as $key=>$label)
                                    <tr><td>{{ $label }}</td><td class="jhm-num" x-text="fmt(result.{{ $key }})"></td></tr>
                                    @endforeach
                                    <tr><td>Crédits</td><td class="jhm-num" x-text="result.credits"></td></tr>
                                </tbody></table>
                                <strong x-text="'Décision proposée · '+verdict(result.decision)"></strong>
                                <p class="jhm-error" x-show="result.alerte" x-text="result.alerte"></p>
                                <button type="button" :disabled="busy || stale" class="jhm-btn jhm-main" @click="save()">Enregistrer le brouillon</button>
                            </div>
                        </template>
                    </form>
                </template>
                @endif
            </div>
        </template>
    </section>
</div>
