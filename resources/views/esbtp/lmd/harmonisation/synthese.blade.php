@can('lmd.departements.statistiques')
@can('lmd.departements.view')
<script src="{{ asset('js/synthese-departements.js') }}?v={{ filemtime(public_path('js/synthese-departements.js')) }}"></script>
<details class="jhm-sheet" x-show="enabled" x-cloak x-data="syntheseDepartements(@js(route('synthese_departements.index')))" @toggle.self="if ($el.open) charger()">
    <summary><i class="fas fa-building-columns me-2" aria-hidden="true"></i>Synthèse des départements</summary>
    <div class="jhm-stack" :aria-busy="attente">
        <p class="jhm-error" x-show="alerte" x-text="alerte" role="alert"></p>
        <p class="jhm-info" x-show="retour" x-text="retour" role="status"></p>
        <div class="jhm-bar">
            <strong x-text="attente ? 'Chargement…' : bilan.classes+' classes · '+bilan.etudiants+' étudiants distincts avec bulletin'"></strong>
            <div class="jhm-row">
                <button class="jhm-btn" :disabled="attente" @click="charger()"><i class="fas fa-rotate" aria-hidden="true"></i>Actualiser</button>
                @can('lmd.departements.export')
                    @can('lmd.harmonisation.export')
                        <button class="jhm-btn" @click="excel()" :disabled="attente || !bilan.rows.length"><i class="fas fa-file-excel" aria-hidden="true"></i>Exporter la synthèse</button>
                    @endcan
                @endcan
            </div>
        </div>
        <div class="jhm-grid jhm-controls">
            @foreach(['annee'=>'Année', 'departement'=>'Département', 'domaine'=>'Domaine', 'mention'=>'Mention', 'parcours'=>'Parcours', 'niveau'=>'Niveau', 'classe'=>'Classe'] as $champ=>$titre)
                <div x-show="bilan.choix.{{ $champ }}">
                    <small>{{ $titre }}</small>
                    <button class="jhm-btn w-100 justify-content-between" :disabled="attente" @click="ouvrir('{{ $champ }}','{{ $titre }}'); $refs.filtre.showModal()" aria-haspopup="dialog">
                        <span x-text="bilan.choix.{{ $champ }}?.[bilan.selection.{{ $champ }}] || 'Tous'"></span><i class="fas fa-angle-down" aria-hidden="true"></i>
                    </button>
                </div>
            @endforeach
        </div>
        <dialog x-ref="filtre" aria-labelledby="jds-title">
            <div class="jhm-stack">
                <div class="jhm-bar"><h3 id="jds-title" x-text="titre"></h3><button class="jhm-btn" @click="$refs.filtre.close()">Fermer</button></div>
                <label>Rechercher<input type="search" autofocus x-model="recherche"></label>
                <button class="jhm-btn" x-show="champ!=='annee'" @click="$refs.filtre.close(); filtrer('')">Tous</button>
                <template x-for="[k,label] in possibilites" :key="k">
                    <button class="jhm-btn" :aria-pressed="String(bilan.selection[champ])===k" x-text="label" @click="$refs.filtre.close(); filtrer(k)"></button>
                </template>
                <p role="status" x-show="!possibilites.length">Aucun résultat. Essayez un autre terme.</p>
            </div>
        </dialog>
        <div class="jhm-info jhm-bar" x-show="charge && !attente && !alerte && !bilan.rows.length">
            <p role="status" x-text="filtreActif ? 'Aucun jury ne correspond aux filtres sélectionnés.' : 'La synthèse sera disponible dès qu’un jury de classe figurera dans votre périmètre.'"></p>
            <button type="button" class="jhm-btn" x-show="filtreActif" @click="charger({})">Réinitialiser les filtres</button>
        </div>
        <template x-for="g in bilan.rows" :key="g.id">
            <details>
                <summary><span x-text="g.nom"></span>
                    <small x-text="g.classes+' classes · '+g.etudiants+' étudiants · '+g.clos+' / '+g.jurys.length+' jurys clôturés'"></small>
                    <progress class="w-100" style="accent-color:#0453cb" :value="g.clos" :max="g.jurys.length" :aria-label="'Jurys clôturés de '+g.nom"></progress>
                </summary>
                <div class="jhm-stack">
                    <template x-for="j in g.jurys" :key="j.id">
                        <div class="jhm-bar border-bottom pb-2">
                            <a :href="@js(route('harmonisation.index'))+'/'+j.id" x-text="j.libelle"></a>
                            <small x-text="j.etat"></small>
                            @can('lmd.departements.distribute')
                                @can('lmd.harmonisation.rules')
                                    <div class="jhm-row jhm-controls" x-show="g.id && g.jurys.length>1">
                                        <button class="jhm-btn" :aria-pressed="source===j.id" @click="reference(g,j)" :disabled="attente">Jury de référence</button>
                                        <label class="jhm-check" x-show="j.ouvert && groupe===g.id && source!==j.id"><input type="checkbox" :value="j.id" x-model.number="cibles" :disabled="attente" @change="comparaison=null">Destinataire</label>
                                    </div>
                                @endcan
                            @endcan
                        </div>
                    </template>
                    <div class="jhm-stack" x-show="groupe===g.id">
                        <p class="jhm-info">Seuls les critères et plafonds sont repris. Les pondérations et correspondances TD, CM et TP restent propres à chaque formation. Traitez les brouillons avant diffusion.</p>
                        <button class="jhm-btn" :disabled="attente || !cibles.length" @click="diffuser(false)">Comparer les conditions</button>
                        <template x-if="comparaison && groupe===g.id">
                            <div class="jhm-stack">
                                <h3>Conditions proposées</h3>
                                <p x-text="decrire(comparaison.proposition)"></p>
                                <h3>Conditions actuelles</h3>
                                <template x-for="ligne in comparaison.apercu" :key="ligne.id">
                                    <div><strong x-text="ligne.jury"></strong><small x-text="decrire(ligne.avant)"></small></div>
                                </template>
                                <button class="jhm-btn jhm-main" :disabled="attente" @click="diffuser(true)" x-text="'Confirmer pour '+cibles.length+' jury(s)'"></button>
                            </div>
                        </template>
                    </div>
                </div>
            </details>
        </template>
    </div>
</details>
@endcan
@endcan
