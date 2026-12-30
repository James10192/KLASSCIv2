@extends('layouts.app')
@section('title', 'Départements académiques')
@push('styles')
    @include('esbtp.lmd.harmonisation.style')
    @include('esbtp.lmd.departements.style')
@endpush
@push('scripts')
    <script src="{{ asset('js/lmd-departements.js') }}?v={{ filemtime(public_path('js/lmd-departements.js')) }}"></script>
@endpush
@section('content')
@php
    $urlsDepartements = collect(['etat', 'personnes', 'enregistrer'])->mapWithKeys(fn($action) => [$action => route('departements.'.$action)]);
@endphp
<div class="jhm jhm-stack dpt" x-data="departementsLmd(@js($etat),@js($urlsDepartements))" :aria-busy="busy">
    <header class="jhm-hero jhm-stack">
        <div class="jhm-bar">
            <div class="jhm-row">
                <div class="jhm-hero-icon"><i class="fas fa-sitemap" aria-hidden="true"></i></div>
                <div><h1>Départements académiques</h1>
                    <p><span x-text="year"></span> · <span x-text="state.actif ? 'Regroupement actif' : 'Regroupement inactif'"></span></p>
                </div>
            </div>
            <div class="jhm-row">
                @canany(['lmd.departements.resultats','lmd.departements.pedagogie','lmd.departements.statistiques'])
                    <a class="jhm-btn jhm-glass" href="{{ route('departements.suivi') }}">Suivi pédagogique</a>
                @endcanany
                @if($etat['droits']['manage'])
                    <button class="jhm-btn" @click="create()" :disabled="busy || !state.annee"><i class="fas fa-plus" aria-hidden="true"></i>Nouveau département</button>
                @endif
            </div>
        </div>
        <div class="dpt-totals">
            <span><b x-text="active"></b> <span x-text="active===1?'département actif':'départements actifs'"></span></span>
            <span><b x-text="counts.reduce((sum,c)=>sum+c.parcours,0)"></b> <span x-text="counts.reduce((sum,c)=>sum+c.parcours,0)===1?'parcours rattaché':'parcours rattachés'"></span></span>
            <span><b x-text="attached"></b> <span x-text="attached===1?'classe rattachée':'classes rattachées'"></span></span>
        </div>
    </header>
    <div role="alert" tabindex="-1" class="jhm-error" x-ref="error" x-show="error" x-text="error" x-cloak></div>
    <div role="status" class="jhm-info" x-show="message" x-text="message" x-cloak></div>
    <p class="jhm-info" x-show="!state.annee" x-cloak>Aucune année universitaire disponible. Demandez à la scolarité de vérifier le calendrier.</p>
    <div class="jhm-bar jhm-controls" x-show="state.annee">
        <div class="jhm-row" aria-label="Année universitaire" role="group">
            <template x-for="a in state.annees" :key="a.id">
                <button class="jhm-btn" :aria-pressed="state.annee==a.id" :disabled="busy" @click="if(state.annee!=a.id) changeYear(a.id)" x-text="a.nom"></button>
            </template>
        </div>
        @if($etat['droits']['manage'])
            <label class="jhm-check"><input type="checkbox" x-ref="grouping" x-model="state.actif" @change="touch()" :disabled="busy">Regrouper les jurys par département</label>
        @endif
    </div>
    @if($etat['droits']['manage'])
        @include('esbtp.lmd.departements.diagnostic')
    @endif
    @include('esbtp.lmd.departements.preparation')
    <div class="dpt-work" x-show="state.annee">
        <aside class="jhm-stack">
            <div class="jhm-sheet jhm-stack">
                <h2 x-ref="departmentList" tabindex="-1">Départements</h2>
                <div class="dpt-list">
                    <template x-for="(d,i) in list" :key="i">
                        <button class="dpt-choice" :aria-pressed="i===current" @click="select(i)" :disabled="busy">
                            <strong x-text="d.nom || 'Nouveau département'"></strong>
                            <small x-text="[d.code,d.archive ? 'Archivé' : (counts[i]?.parcours ?? 0)+' parcours · '+(counts[i]?.classes ?? 0)+(counts[i]?.classes===1?' classe':' classes')].filter(Boolean).join(' · ')"></small>
                        </button>
                    </template>
                    <p x-show="!list.length">Aucun département visible pour cette année.</p>
                </div>
                @if($etat['droits']['manage'])
                    <details x-show="!list.length && state.annees.length>1">
                        <summary>Reprendre une autre année</summary>
                        <p>Les responsables devront être désignés à nouveau.</p>
                        <div class="jhm-row"><template x-for="a in state.annees.filter(a=>a.id!=state.annee)" :key="a.id">
                            <button class="jhm-btn" :disabled="busy" @click="copy(a.id)" x-text="a.nom"></button>
                        </template></div>
                    </details>
                @endif
            </div>
            @include('esbtp.lmd.departements.a-rattacher')
        </aside>
        <div>
            <section class="jhm-sheet jhm-stack" x-show="!item">
                <h2>Organisation de l’année</h2>
                @if($etat['droits']['manage'])
                    <p><span x-show="state.domaines.length">Choisissez « Nouveau département », puis sélectionnez les domaines, mentions ou parcours à rattacher.</span>
                        <span x-show="!state.domaines.length">Aucune formation à rattacher pour cette année. Vérifiez l’année sélectionnée et le catalogue des formations LMD avant de créer un département.</span></p>
                @else
                    <p>Vérifiez l’année sélectionnée. Si un département manque, demandez à la scolarité de vérifier votre affectation.</p>
                @endif
            </section>
            <template x-if="item">
                <fieldset class="jhm-stack" :disabled="busy">
                    <section class="jhm-sheet jhm-stack">
                        <div class="jhm-bar">
                            <h2 x-text="item.nom || 'Nouveau département'"></h2>
                            @if($etat['droits']['manage'])
                                <label x-show="item.id" class="jhm-check"><input type="checkbox" x-model="item.archive" @change="touch(true)">Archiver ce département</label>
                            @endif
                        </div>
                        @if($etat['droits']['manage'])
                            <div class="dpt-fields">
                                <label>Nom du département<input maxlength="150" x-ref="name" x-model="item.nom" @input="touch()" @change="compute()" required placeholder="Ex. Département scientifique"></label>
                                <label>Code<input maxlength="40" x-model="item.code" @input="touch()" required placeholder="Ex. SCI"></label>
                            </div>
                            <details x-show="state.origines?.length">
                                <summary x-text="'Référentiel · '+(state.origines?.find(o=>o.id===item.origine)?.nom || 'Aucun lien')"></summary>
                                <label>Rechercher dans le référentiel<input type="search" x-model.debounce.180ms="originSearch"></label>
                                <div class="dpt-options">
                                    <label class="jhm-check"><input type="radio" name="origine" :checked="!item.origine" @change="item.origine=null;touch()">Aucun lien</label>
                                    <template x-for="o in origins" :key="o.id">
                                        <label class="jhm-check"><input type="radio" name="origine" :checked="item.origine===o.id" @change="item.origine=o.id;touch()"><span x-text="o.nom"></span></label>
                                    </template>
                                </div>
                            </details>
                        @endif
                        <template x-if="!busy && !dirty && item?.id && state.preparations[item.id]">
                            <div class="jhm-row">
                                <a x-show="counts[current]?.classes" class="jhm-btn" :href="state.preparations[item?.id]"
                                   :aria-label="'Préparer un jury pour ' + item?.nom + ' · ' + year">
                                    <i class="fas fa-gavel" aria-hidden="true"></i>Préparer un jury
                                </a>
                                <small x-show="!counts[current]?.classes">Aucune classe rattachée pour cette année. Vérifiez les formations avant de préparer un jury.</small>
                            </div>
                        </template>
                        <details x-ref="owners" @toggle="if(!$el.open)clearLookup()" x-show="rights.assign || item.responsables.length">
                            <summary x-text="'Responsables ('+item.responsables.length+')'"></summary>
                            <div class="jhm-stack">
                                @if($etat['droits']['assign'])
                                    <p>Les périmètres ci-dessous nécessitent les permissions correspondantes du compte.</p>
                                    <div @keydown.escape="clearLookup()" @click.outside="clearLookup()">
                                        <label>Ajouter une personne<input type="search" x-ref="person" placeholder="Au moins deux caractères" autocomplete="off" x-model="person" @input.debounce.300ms="search()"></label>
                                        <small role="status" x-text="lookup"></small>
                                        <div class="dpt-options"><template x-for="u in people" :key="u.id">
                                            <button class="dpt-choice" @click="add(u)" x-text="u.nom+' · #'+u.id"></button>
                                        </template></div>
                                    </div>
                                @endif
                                <template x-for="(u,index) in item.responsables" :key="u.id">
                                    <div class="dpt-person">
                                        <div class="jhm-bar"><strong x-text="u.nom"></strong>
                                            @if($etat['droits']['assign'])
                                                <button class="jhm-btn" @click="item.responsables.splice(index,1); touch()">Retirer</button>
                                            @endif
                                        </div>
                                        <div class="jhm-row">
                                            <template x-for="(label,key) in usages" :key="key">
                                                <label class="jhm-check"><input type="checkbox" x-model="u.usages" :value="key" :disabled="!rights.assign" @change="touch()"><span x-text="label"></span></label>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </details>
                    </section>
                    @include('esbtp.lmd.departements.arbre')
                </fieldset>
            </template>
        </div>
    </div>
    <div class="jhm-bar jhm-sheet jhm-controls dpt-save" x-show="dirty" x-cloak>
        <strong>Modifications en attente</strong>
        <div class="jhm-row">
            <button class="jhm-btn" :disabled="busy" @click="reset()">Tout annuler</button>
            <button class="jhm-btn jhm-main" :disabled="busy" @click="preview()">Vérifier les changements</button>
        </div>
    </div>
    <dialog x-ref="modal" aria-labelledby="dpt-review" @cancel="if(busy)$event.preventDefault()">
        <div class="jhm-stack">
            <h2 id="dpt-review" x-text="review?'Vérifier les changements':'Changer d’année ?'"></h2>
            <template x-if="review">
                <div class="jhm-stack">
                    <p x-text="year+' · '+active+(active===1?' département actif':' départements actifs')+' · Regroupement '+(state.actif?'activé':'désactivé')"></p>
                    <p x-show="!state.actif">L’aperçu compare les rattachements prévus. Le regroupement reste désactivé.</p>
                    <details x-show="review.modifications?.length">
                        <summary x-text="'Départements modifiés ('+(review.modifications?.length || 0)+')'"></summary>
                        <div class="dpt-options">
                            <template x-for="m in review.modifications || []" :key="m.nom">
                                <p><strong x-text="m.nom"></strong> · <span x-text="m.motifs.join(' · ')"></span></p>
                            </template>
                        </div>
                    </details>
                    <p>La confirmation suspend les projections de cette année. Les pilotes devront reprendre la main.</p>
                    <small x-text="review.changements.length+(review.changements.length===1?' classe concernée':' classes concernées')+' · '+review.figes+(review.figes===1?' jury conservé':' jurys conservés')+' dans le périmètre initial'"></small>
                    <div class="jhm-row" x-show="review.changements.length">
                        <template x-for="c in changeTotals" :key="c.action"><span class="dpt-count" x-text="c.action+' · '+c.n"></span></template>
                    </div>
                    <p class="jhm-info" x-show="review.sans_rattachement && state.actif" x-text="review.sans_rattachement+(review.sans_rattachement===1?' classe restera à rattacher.':' classes resteront à rattacher.')"></p>
                    <div class="jhm-scroll" x-show="review.changements.length">
                        <table class="dpt-changes"><thead><tr><th>Classe</th><th>Avant</th><th>Après</th></tr></thead>
                            <tbody><template x-for="(c,i) in review.changements" :key="i"><tr>
                                <td><strong x-text="c.classe"></strong><small x-text="c.action"></small></td><td data-label="Avant" x-text="c.avant || 'À rattacher'"></td><td data-label="Après" x-text="c.apres || 'À rattacher'"></td>
                            </tr></template></tbody>
                        </table>
                    </div>
                    <p>La confirmation enregistre également les modifications des responsables et de leurs périmètres.</p>
                </div>
            </template>
            <p x-show="!review">Les modifications non enregistrées seront perdues.</p>
            <div class="jhm-row">
                <button class="jhm-btn" @click="$refs.modal.close()" :disabled="busy" autofocus>Retour</button>
                <button class="jhm-btn jhm-main" @click="review ? save() : fetchYear(discardYear)" :disabled="busy" x-text="review?'Confirmer et enregistrer':'Abandonner et changer'"></button>
            </div>
        </div>
    </dialog>
</div>
@endsection
