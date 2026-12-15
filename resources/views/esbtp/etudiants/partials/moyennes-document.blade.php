@php
    $moyennesHistoriques = $inscriptions->filter(
        fn ($inscription) => (bool) ($inscription->moyenne_historique_saisissable ?? false)
    );
@endphp
@if(auth()->user()->can('bulletins.edit') && auth()->user()->can('students.view'))
@if($moyennesHistoriques->isNotEmpty())
<div class="doc-history no-print">
    <div class="doc-history-head">
        <i class="fas fa-clock-rotate-left"></i>
        <div>
            <div class="doc-history-title">Compléter une ancienne moyenne annuelle</div>
            <div class="doc-history-help">Uniquement pour une année BTS terminée dont la moyenne annuelle ne peut pas être reconstruite depuis les semestres. Cette saisie ne modifie aucune note et devient secondaire dès que S1/S2 permettent un calcul officiel.</div>
        </div>
    </div>
    @foreach($moyennesHistoriques as $inscription)
    <form method="POST"
          action="{{ route('esbtp.etudiants.certificat.moyenne-historique', ['etudiant' => $etudiant->id, 'inscription' => $inscription->id]) }}"
          class="doc-history-row d-flex flex-wrap align-items-center gap-2 py-2">
        @csrf
        @method('PATCH')
        <div class="doc-history-label">
            <strong>{{ $inscription->anneeUniversitaire?->display_name ?? 'Annee historique' }}</strong>
            <span>{{ $inscription->classe?->name ?? $inscription->niveauEtude?->name ?? 'BTS' }}</span>
        </div>
        <input class="doc-history-input" type="number" name="moyenne" min="0" max="20" step="0.01"
               value="{{ $inscription->moyenne_historique_existante !== null ? number_format((float) $inscription->moyenne_historique_existante, 2, '.', '') : '' }}"
               placeholder="Moyenne /20" required aria-label="Moyenne annuelle sur 20">
        <button class="btn-acasi primary" type="submit"><i class="fas fa-save me-1"></i>Enregistrer</button>
    </form>
    @endforeach
</div>
@endif
@endif

