<section class="jhm-sheet jhm-stack">
    <div class="jhm-bar">
        <h2>Formations du département</h2>
        <span x-text="(counts[current]?.parcours ?? 0)+' parcours · '+(counts[current]?.classes ?? 0)+(counts[current]?.classes===1?' classe':' classes')"></span>
    </div>
    <p x-show="item.archive" class="jhm-info">Ce département est archivé. Ses rattachements sont suspendus.</p>
    @if($etat['droits']['manage'])
        <p>Un domaine inclut ses mentions et leurs parcours actuels et futurs. Une règle plus précise reste prioritaire. Utilisez « Hériter » pour retirer une exception.</p>
    @endif
    <div class="jhm-row jhm-controls">
        <label class="dpt-search">Rechercher une formation ou une classe<input type="search" x-ref="formation" x-model="query" placeholder="Ex. Génie civil" @keydown.escape="clearFilters()"></label>
        @if($etat['droits']['manage'])
            <button class="jhm-btn" :aria-pressed="unresolved" :disabled="!rows.length" @click="unresolved=!unresolved">À rattacher</button>
        @endif
        <button class="jhm-btn" @click="openKeys=openKeys.length ? [] : rows.filter(r=>r.children).map(r=>r.key)" x-text="openKeys.length ? 'Tout replier' : 'Tout déplier'" :disabled="!!query || unresolved || !rows.length"></button>
    </div>
    <div class="dpt-tree" x-ref="tree">
        <div class="jhm-row" x-show="!visible.length" x-cloak>
            <p role="status" x-text="rows.length && unresolved && !query ? 'Aucun parcours à rattacher.' : rows.length ? 'Aucune formation ni classe ne correspond à votre recherche.' : 'Aucune formation disponible dans ce périmètre. Vérifiez l’année et les rattachements avec la scolarité.'"></p>
            <button type="button" class="jhm-btn" x-show="rows.length && (query || unresolved)" @click="clearFilters()">Effacer la recherche</button>
        </div>
        <template x-for="r in visible" :key="r.key">
            <div class="dpt-node" :class="'dpt-level-'+r.parents.length">
                <button class="dpt-folder" x-show="r.children" :disabled="!!query || unresolved" @click="expand(r.key)" :aria-expanded="!!query || unresolved || openKeys.includes(r.key)" :aria-label="'Afficher ou masquer '+r.nom">
                    <i class="fas" :class="query || unresolved || openKeys.includes(r.key) ? 'fa-folder-open' : 'fa-folder'" aria-hidden="true"></i>
                </button>
                <span class="dpt-folder" x-show="!r.children"><i class="fas fa-route" aria-hidden="true"></i></span>
                <label class="jhm-check">
                    <input type="checkbox" :data-path="r.key" :checked="r.checked" x-effect="$el.indeterminate=r.partial" :disabled="r.id===null || !rights.manage || item.archive" @change="toggle(r)">
                    <span><strong x-text="r.nom"></strong>
                        <small :class="{'dpt-alert':r.conflict}" x-text="r.type+' · '+r.detail+(r.children ? ' · '+r.matched+'/'+r.total+' parcours':'')"></small>
                        <small x-show="r.classes.length" x-text="r.classes.map(c=>c.nom).join(' · ')"></small>
                    </span>
                </label>
                @if($etat['droits']['manage'])
                    <button class="dpt-inherit" x-show="r.own!==undefined && !item.archive" @click="toggle(r,true)" :aria-label="'Retirer la règle de '+r.nom" x-text="r.parents.length ? 'Hériter' : 'Retirer'"></button>
                @endif
            </div>
        </template>
    </div>
</section>
