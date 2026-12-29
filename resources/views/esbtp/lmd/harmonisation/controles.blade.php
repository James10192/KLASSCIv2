<template x-if="etat.preparation">
    <details class="jhm-sheet">
        <summary>
            <i class="fas fa-clipboard-check me-2" aria-hidden="true"></i>Contrôles du jury
            <span x-text="' · Dossiers incomplets : '+etat.preparation.incomplets+' / '+etat.dossiers.length"></span>
            <span x-show="etat.preparation.publies.length"> · Résultats publiés</span>
            <span x-show="etat.preparation.quorum?.ok === false"> · Quorum non atteint</span>
        </summary>
        <div class="jhm-stack">
            <p x-show="!etat.dossiers.length">Vérifiez les inscriptions actives et les bulletins de cette classe.</p>
            <template x-if="etat.preparation.incomplets">
                <div class="jhm-info">
                    <strong x-text="'Dossiers avec au moins un bulletin manquant : '+etat.preparation.sans_bulletin"></strong>
                    <p>Vérifiez les bulletins et les notes détaillées avant de simuler ces dossiers.</p>
                    <div class="jhm-row">
                        <template x-for="d in etat.dossiers.filter(d=>d.moyenne===null).slice(0,10)" :key="d.etudiant_id">
                            <button type="button" class="jhm-btn" :disabled="busy || stale" @click="open(d,true)" x-text="d.code"></button>
                        </template>
                    </div>
                    <small x-show="etat.preparation.incomplets>10">Seuls les dix premiers dossiers incomplets sont affichés ici.</small>
                </div>
            </template>
            <p x-text="'Dossiers avec note éliminatoire : '+etat.preparation.eliminatoires"></p>
            <p x-show="!etat.regles?.groupes?.length">Aucun groupe de critères défini. Vérifiez les conditions retenues par le jury.</p>
            <template x-if="etat.preparation.quorum">
                <div>
                    <strong x-text="etat.preparation.quorum.ok?'Quorum atteint':'Quorum non atteint'"></strong>
                    <span x-text="' · Membres présents : '+etat.preparation.quorum.present+' (minimum '+etat.preparation.quorum.min+')'"></span>
                    <p x-show="!etat.preparation.quorum.has_president">Vérifiez la présence de la présidence du jury.</p>
                    <p x-show="etat.preparation.quorum.assesseurs_count < etat.preparation.quorum.assesseurs_min">Vérifiez la présence des assesseurs.</p>
                </div>
            </template>
            @if($jury->semestre)
                <p x-show="options.pv" x-text="etat.piece && etat.reference ? 'PV joint et référence renseignée.' : 'La validation nécessite le PV signé et sa référence.'"></p>
            @endif
            <p x-show="options.double">Chaque saisie doit être validée par une autre personne.</p>
            <template x-if="etat.preparation.publies.length">
                <div class="jhm-info">
                    <strong x-text="'Résultats publiés · S'+etat.preparation.publies.join(', S')"></strong>
                    <p>Les ajustements sont bloqués sur ces semestres tant que les bulletins restent publiés. Pour une rectification, conservez les originaux et faites vérifier le périmètre avant toute dépublication.</p>
                    <p>Après validation, contrôlez le PV rectificatif et les bulletins avant de publier à nouveau.</p>
                </div>
            </template>
        </div>
    </details>
</template>
