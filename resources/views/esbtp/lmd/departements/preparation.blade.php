@if($etat['droits']['manage'] || $etat['droits']['assign'])
    <section class="jhm-sheet dpt-guide" x-show="state.annee && (rights.manage || rights.assign)" x-cloak aria-labelledby="dpt-guide-heading">
        <div class="jhm-bar">
            <h2 id="dpt-guide-heading">Préparer l’année <span x-text="year"></span></h2>
            <small x-text="dirty ? 'Brouillon · non enregistré' : list.length ? 'Organisation enregistrée' : 'Aucune configuration'"></small>
        </div>
        <div class="dpt-track">
            @if($etat['droits']['manage'])
                <button class="dpt-step" :disabled="busy" @click="!list.length ? create() : jump(incomplete>=0?'name':(!state.actif?'grouping':'departmentList'), incomplete)">
                    <i class="fas fa-sitemap" aria-hidden="true"></i>
                    <span>Départements
                        <small x-text="!list.length ? 'Créer le premier département' : incomplete>=0 ? 'Compléter le nom et le code' : !state.actif ? 'Regroupement désactivé' : active ? 'Voir la liste' : 'Tous archivés'"></small>
                    </span>
                </button>
            @endif
            <button class="dpt-step" :disabled="busy || (!outside.length && !conflicts.length && !item)"
                    @click="outside.length || conflicts.length ? jump('outside') : jump('formation')">
                <i class="fas fa-route" aria-hidden="true"></i>
                <span>Formations
                    <small x-text="conflicts.length ? 'Résoudre les conflits ('+conflicts.length+')' : outside.length ? outside.length+(outside.length===1?' classe à rattacher':' classes à rattacher') : attached ? 'Toutes les classes rattachées' : 'Aucune classe LMD'"></small>
                </span>
            </button>
            <button class="dpt-step" :disabled="busy || !active || !rights.assign"
                    @click="jump('owners',missingOwner>=0 ? missingOwner : list.findIndex(d=>!d.archive))">
                <i class="fas fa-users" aria-hidden="true"></i>
                <span>Suivi des jurys
                    <small x-text="!active ? 'Aucun département actif' : missingOwner<0 ? 'Responsables désignés' : 'Sans responsable · '+(list[missingOwner]?.nom || 'Nouveau département')"></small>
                </span>
            </button>
            <button class="dpt-step" :disabled="busy || !dirty" @click="preview()">
                <i class="fas fa-clipboard-check" aria-hidden="true"></i>
                <span>Vérification
                    <small x-text="dirty ? 'Voir les changements' : 'Aucun changement en attente'"></small>
                </span>
            </button>
        </div>
        <small x-show="!state.actif">Les rattachements restent en préparation tant que le regroupement est désactivé.</small>
    </section>
@endif
