<div class="juy-actions-bar">
    @can('lmd.jury.deliberate')
    @if(!$jury->isLocked())
    <button type="button" class="juy-btn juy-btn--primary h-11" x-show="!juryLocked" @click="requestAutoDecisions()" :disabled="busy || juryLocked">
        <i class="fas fa-bolt"></i> <span x-text="busy ? 'Calcul…' : 'Appliquer décisions auto'"></span>
    </button>
    @endif
    @endcan

    @can('lmd.jury.publish')
    <button type="button" class="juy-btn juy-btn--success h-11" x-show="!pvGenere && !juryLocked" @click="requestPv()" :disabled="busy || !readiness.ok || juryLocked">
        <i class="fas fa-file-signature"></i> <span x-text="busy ? 'Génération…' : 'Générer PV'"></span>
    </button>
    <a x-show="officialDocument" href="{{ route('esbtp.lmd.jurys.pv-preview', $jury) }}" target="_blank" rel="noopener" class="juy-btn juy-btn--secondary h-11">
        <i class="fas fa-eye"></i> Aperçu PDF du PV officiel
    </a>
    <a x-show="officialDocument" href="{{ route('esbtp.lmd.jurys.pv-download', $jury) }}" class="juy-btn juy-btn--secondary h-11">
        <i class="fas fa-download"></i> Télécharger le PV officiel (PDF)
    </a>
    <button type="button" class="juy-btn juy-btn--success h-11" x-show="officialDocument && !['publie','archive'].includes(juryStatus)" @click="requestPublication()" :disabled="busy || !readiness.ok">
        <i class="fas fa-flag-checkered"></i> <span x-text="busy ? 'Publication…' : 'Publier les décisions'"></span>
    </button>
    @endcan

    <a x-show="juryStatus === 'publie'" href="{{ route('esbtp.lmd.bulletins.index', array_filter(['classe_id' => $jury->classe_id, 'annee_universitaire_id' => $jury->annee_universitaire_id, 'semestre' => $jury->semestre])) }}" class="juy-btn juy-btn--primary h-11">
        <i class="fas fa-file-alt"></i> Voir les bulletins de ce jury
    </a>

    @can('lmd.pv.export')
    @if($jury->semestre)
    <a href="{{ route('esbtp.lmd.jurys.pv-semestre.pdf', $jury) }}?inline=1" target="_blank" rel="noopener" class="juy-btn juy-btn--secondary h-11">
        <i class="fas fa-table"></i> PV détaillé du semestre (PDF)
    </a>
    <a href="{{ route('esbtp.lmd.jurys.pv-semestre.excel', $jury) }}" class="juy-btn juy-btn--secondary h-11">
        <i class="fas fa-file-excel"></i> PV détaillé du semestre (Excel)
    </a>
    <a href="{{ route('esbtp.lmd.jurys.releve-detaille', $jury) }}?inline=1" target="_blank" rel="noopener" class="juy-btn juy-btn--secondary h-11">
        <i class="fas fa-list-ol"></i> Relevés de notes détaillés (PDF)
    </a>
    @endif
    <a href="{{ route('esbtp.lmd.jurys.pv-annuel.pdf', $jury) }}?inline=1" target="_blank" rel="noopener" class="juy-btn juy-btn--secondary h-11">
        <i class="fas fa-eye"></i> Aperçu PDF du PV annuel
    </a>
    <a href="{{ route('esbtp.lmd.jurys.pv-annuel.pdf', $jury) }}" class="juy-btn juy-btn--secondary h-11">
        <i class="fas fa-download"></i> Télécharger le PV annuel (PDF)
    </a>
    <a href="{{ route('esbtp.lmd.jurys.pv-annuel.excel', $jury) }}" class="juy-btn juy-btn--secondary h-11">
        <i class="fas fa-file-excel"></i> Télécharger le PV annuel (Excel)
    </a>
    @endcan
    @can('notes.edit')
    <a href="{{ route('esbtp.classes.fiche-notes-excel.index', $jury->classe_id) }}" class="juy-btn juy-btn--secondary h-11">
        <i class="fas fa-file-excel"></i> Fiche de notes Excel
    </a>
    @endcan

    <span class="pv-numero" x-show="pvNumero"><i class="fas fa-stamp"></i> <span x-text="pvNumero"></span></span>
</div>
