<template x-if="state.diagnostic?.total > 0">
    <details class="jhm-sheet dpt-diagnostic">
        <summary>
            Classes d’une autre année
            <span class="dpt-count" x-text="diagnosticResume"></span>
        </summary>
        <div class="jhm-stack">
            <p>Les jurys de <strong x-text="year"></strong> prennent en compte les inscriptions actives de cette année, même si la classe a été créée pour une autre année. Chaque étudiant est compté une fois par classe.</p>
            <div class="jhm-scroll" tabindex="0" role="region" aria-label="Inscriptions par classe et année d’origine">
                <table class="dpt-changes">
                    <thead><tr><th scope="col">Classe et parcours</th><th scope="col">Année de la classe</th><th scope="col">Inscriptions actives en <span x-text="year"></span></th></tr></thead>
                    <tbody>
                        <template x-for="ligne in state.diagnostic.classes" :key="ligne.id">
                            <tr>
                                <td><strong x-text="ligne.nom"></strong><small x-text="ligne.parcours"></small></td>
                                <td data-label="Année de la classe" x-text="ligne.origine"></td>
                                <td :data-label="'Inscrits en '+year" x-text="ligne.effectif"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <small>Vérifiez ces rattachements avec la scolarité avant la délibération. Cette liste ne modifie ni les inscriptions ni les années des classes.</small>
        </div>
    </details>
</template>
