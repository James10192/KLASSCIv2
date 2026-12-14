<table class="doc-student-card">
    <tr>
        <td class="doc-student-photo">
            @if(!empty($photoEtudiantBase64))
                <img src="{{ $photoEtudiantBase64 }}" alt="{{ ($photoEtudiantEstAvatar ?? false) ? 'Avatar étudiant' : 'Photo étudiant' }}">
            @else
                <span class="doc-student-label">Photo non disponible</span>
            @endif
        </td>
        <td class="doc-student-info">
            <div class="doc-student-label">Nom et prénoms</div>
            <div class="doc-student-name">{{ $etudiant->nom }} {{ $etudiant->prenoms }}</div>
            <div class="doc-student-meta">Matricule : {{ $etudiant->matricule ?? $etudiant->numero_etudiant ?? 'Non renseigné' }}</div>
            @if($etudiant->date_naissance || $etudiant->lieu_naissance)
                <div class="doc-student-meta">
                    Né(e)@if($etudiant->date_naissance) le {{ $etudiant->date_naissance->format('d/m/Y') }}@endif
                    @if($etudiant->lieu_naissance) à {{ $etudiant->lieu_naissance }}@endif
                </div>
            @endif
        </td>
    </tr>
</table>
