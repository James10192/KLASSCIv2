@php
    $isEmbedded = $isEmbedded ?? false;
    $formWrapperId = 'student-edit-form-wrapper-' . ($etudiant->id ?? uniqid());
    $successNoticeId = 'student-edit-success-' . ($etudiant->id ?? uniqid());
    $embeddedSuccessMessage = $isEmbedded ? session('embedded_success_student') : null;
@endphp

@if($isEmbedded && $embeddedSuccessMessage)
    <div class="alert alert-success d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3" id="{{ $successNoticeId }}">
        <div>
            <strong class="d-block mb-1">
                <i class="fas fa-check-circle me-1"></i>
                Fiche étudiant mise à jour
            </strong>
            <span>{{ $embeddedSuccessMessage }}</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary btn-sm" data-embedded-toggle="form" data-target="{{ $formWrapperId }}" data-notice="{{ $successNoticeId }}">
                <i class="fas fa-edit me-1"></i>Modifier à nouveau
            </button>
            <a href="{{ route('esbtp.etudiants.show', $etudiant) }}" target="_blank" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-external-link-alt me-1"></i>Voir la fiche
            </a>
        </div>
    </div>
@endif

<div id="{{ $formWrapperId }}" class="{{ $isEmbedded && $embeddedSuccessMessage ? 'd-none' : '' }}">
<form action="{{ route('esbtp.etudiants.update', $etudiant) }}" method="POST" enctype="multipart/form-data" id="editEtudiantForm">
    @csrf
    @method('PUT')
    <input type="hidden" name="embedded_mode" value="{{ $isEmbedded ? 1 : 0 }}">
    <input type="hidden" name="id" value="{{ $etudiant->id }}">
    <input type="hidden" name="form_submit_token" value="{{ md5(uniqid(mt_rand(), true)) }}">

    {{-- ═══ SECTION 1 : Informations personnelles ═══ --}}
    <div class="se-section">
        <div class="se-section-header">
            <div class="se-section-icon"><i class="fas fa-user"></i></div>
            <div>
                <div class="se-section-title">Informations personnelles</div>
                <div class="se-section-desc">Identité, état civil et coordonnées de l'étudiant</div>
            </div>
        </div>
        <div class="se-section-body eqe-personal-fields">
            {{-- Row 1 : Matricule, Nom, Prénoms --}}
            <div class="row eqe-personal-row">
                <div class="col-md-4 mb-3" id="matriculeContainer">
                    <label for="matriculeInput" class="form-label">
                        Matricule
                        <span id="matriculeMode" class="badge bg-info ms-1"></span>
                    </label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="matriculeInput" name="matricule" value="{{ old('matricule', $etudiant->matricule) }}" {{ auth()->user()->can('students.edit') ? '' : 'readonly' }}>
                        @if(auth()->user()->can('students.edit'))
                            <button type="button" class="btn btn-outline-primary" id="generateMatriculeBtn" style="display: none;">
                                <i class="fas fa-magic"></i> Générer
                            </button>
                            <button type="button" class="btn btn-outline-secondary" id="checkMatriculeBtn" style="display: none;">
                                <i class="fas fa-search"></i> Vérifier
                            </button>
                        @endif
                    </div>
                    <small class="form-text text-muted" id="matriculeHelp">
                        @if(auth()->user()->can('students.edit'))
                            Matricule unique de l'étudiant
                        @else
                            Le matricule ne peut pas être modifié.
                        @endif
                    </small>
                    <div id="matriculeStatus" class="mt-1"></div>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="nom" class="form-label">Nom</label>
                    <input type="text" class="form-control" id="nom" name="nom" value="{{ old('nom', $etudiant->nom) }}" {{ auth()->user()->can('students.edit') ? '' : 'readonly' }}>
                    @if(!auth()->user()->can('students.edit'))
                        <small class="form-text text-muted">Le nom ne peut pas être modifié.</small>
                    @endif
                </div>
                <div class="col-md-4 mb-3">
                    <label for="prenoms" class="form-label">Prénom(s)</label>
                    <input type="text" class="form-control" id="prenoms" name="prenoms" value="{{ old('prenoms', $etudiant->prenoms) }}" {{ auth()->user()->can('students.edit') ? '' : 'readonly' }}>
                    @if(!auth()->user()->can('students.edit'))
                        <small class="form-text text-muted">Les prénoms ne peuvent pas être modifiés.</small>
                    @endif
                </div>
            </div>

            {{-- Row 2 : Genre, Date naissance, Lieu naissance --}}
            <div class="row eqe-personal-row">
                <div class="col-md-4 mb-3">
                    <label for="sexe" class="form-label">Genre</label>
                    <select class="form-select" id="sexe" name="sexe" {{ auth()->user()->can('students.edit') ? '' : 'disabled' }}>
                        <option value="M" {{ old('sexe', $etudiant->sexe) == 'M' ? 'selected' : '' }}>Masculin</option>
                        <option value="F" {{ old('sexe', $etudiant->sexe) == 'F' ? 'selected' : '' }}>Féminin</option>
                    </select>
                    @if(!auth()->user()->can('students.edit'))
                        <small class="form-text text-muted">Le genre ne peut pas être modifié.</small>
                    @endif
                </div>
                <div class="col-md-4 mb-3">
                    <label for="date_naissance" class="form-label">Date de naissance</label>
                    <input type="date" class="form-control" id="date_naissance" name="date_naissance" value="{{ old('date_naissance', $etudiant->date_naissance ? $etudiant->date_naissance->format('Y-m-d') : '') }}" {{ auth()->user()->can('students.edit') ? '' : 'readonly' }}>
                    @if(!auth()->user()->can('students.edit'))
                        <small class="form-text text-muted">La date de naissance ne peut pas être modifiée.</small>
                    @endif
                </div>
                <div class="col-md-4 mb-3">
                    <label for="lieu_naissance" class="form-label">Lieu de naissance</label>
                    <input type="text" class="form-control" id="lieu_naissance" name="lieu_naissance" value="{{ old('lieu_naissance', $etudiant->lieu_naissance) }}" {{ auth()->user()->can('students.edit') ? '' : 'readonly' }}>
                    @if(!auth()->user()->can('students.edit'))
                        <small class="form-text text-muted">Le lieu de naissance ne peut pas être modifié.</small>
                    @endif
                </div>
            </div>

            {{-- Row 3 : Nationalité --}}
            <div class="row eqe-personal-row">
                <div class="col-md-4 mb-3">
                    <label for="nationalite" class="form-label">Nationalité</label>
                    <select class="form-select @error('nationalite') is-invalid @enderror" id="nationalite" name="nationalite" {{ auth()->user()->can('students.edit') ? '' : 'disabled' }}>
                        @include('esbtp.partials.nationality-options', ['selected' => old('nationalite', $etudiant->nationalite)])
                    </select>
                    @if(auth()->user()->can('students.edit'))
                        @error('nationalite')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    @else
                        <small class="form-text text-muted">La nationalité ne peut pas être modifiée.</small>
                    @endif
                    @unless(auth()->user()->can('students.edit'))
                        <input type="hidden" name="nationalite" value="{{ old('nationalite', $etudiant->nationalite) }}">
                    @endunless
                </div>
            </div>

            {{-- Row 4 : Téléphone --}}
            <div class="row eqe-personal-row">
                <div class="col-md-4 mb-3">
                    <label for="telephone" class="form-label">Téléphone <span class="text-danger">*</span></label>
                    <input type="text" class="form-control @error('telephone') is-invalid @enderror" id="telephone" name="telephone" value="{{ old('telephone', $etudiant->telephone) }}" required>
                    @error('telephone')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            {{-- Row 5 : Email, Ville, Commune --}}
            <div class="row eqe-personal-row">
                <div class="col-md-4 mb-3">
                    <label for="email_personnel" class="form-label">Email</label>
                    <input type="email" class="form-control @error('email_personnel') is-invalid @enderror" id="email_personnel" name="email_personnel" value="{{ old('email_personnel', $etudiant->email_personnel) }}">
                    @error('email_personnel')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-4 mb-3">
                    <label for="ville" class="form-label">Ville de résidence</label>
                    <input type="text" class="form-control @error('ville') is-invalid @enderror" id="ville" name="ville" value="{{ old('ville', $etudiant->ville) }}">
                    @error('ville')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-4 mb-3">
                    <label for="commune" class="form-label">Commune de résidence</label>
                    <input type="text" class="form-control @error('commune') is-invalid @enderror" id="commune" name="commune" value="{{ old('commune', $etudiant->commune) }}">
                    @error('commune')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            {{-- Row 6 : Adresse, Photo, Photo preview --}}
            <div class="row eqe-personal-tail">
                <div class="col-md-4 mb-3">
                    <label for="adresse" class="form-label">Adresse complète</label>
                    <input type="text" class="form-control @error('adresse') is-invalid @enderror" id="adresse" name="adresse" value="{{ old('adresse', $etudiant->adresse) }}">
                    @error('adresse')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-4 mb-3">
                    <label for="photo" class="form-label">Photo de profil</label>
                    <input type="file" class="form-control @error('photo') is-invalid @enderror" id="photo" name="photo" accept="image/*">
                    @error('photo')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <small class="form-text text-muted">Laissez vide pour conserver la photo actuelle.</small>
                </div>
                <div class="col-md-2 mb-3 eqe-photo-preview" @if(!$etudiant->photo_url) hidden @endif>
                    {{-- `photo_url` et non `asset('storage/'.$etudiant->photo)` : la
                         colonne porte des formes historiques (URL complete, nom de
                         fichier nu), et concatener produisait /storage//storage/... —
                         le double prefixe que la resolution unifiee corrige. Elle rend
                         null quand le fichier a disparu, d ou le test sur elle. --}}
                    @if($etudiant->photo_url)
                        <div class="mt-2">
                            <label class="form-label">Photo actuelle</label>
                            <div>
                                <img src="{{ $etudiant->photo_url }}" alt="Photo de profil" class="img-thumbnail" style="width: 100px; height: 100px; object-fit: cover; border-radius: 10px;">
                            </div>
                        </div>
                    @endif
                </div>
                <div class="col-md-2 mb-3">
                    <label for="statut" class="form-label">Statut <span class="text-danger">*</span></label>
                    <select class="form-select @error('statut') is-invalid @enderror" id="statut" name="statut" required>
                        <option value="actif" {{ old('statut', $etudiant->statut) == 'actif' ? 'selected' : '' }}>Actif</option>
                        <option value="inactif" {{ old('statut', $etudiant->statut) == 'inactif' ? 'selected' : '' }}>Inactif</option>
                    </select>
                    @error('statut')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>
    </div>

    {{-- ═══ SECTION 2 : Parents / Tuteurs ═══ --}}
    <div class="se-section">
        <div class="se-section-header">
            <div class="se-section-icon"><i class="fas fa-user-friends"></i></div>
            <div style="flex:1;">
                <div class="se-section-title">Parents / Tuteurs</div>
                <div class="se-section-desc">Gérez les représentants légaux de l'étudiant. Deux entrées maximum.</div>
            </div>
            <div class="btn-group" role="group" id="add-parent-group" {{ $etudiant->parents->count() >= 2 ? 'style="display:none;"' : '' }}>
                <button type="button" class="btn btn-sm btn-primary" id="add-new-parent" style="border-radius:8px 0 0 8px;">
                    <i class="fas fa-plus me-1"></i>Nouveau
                </button>
                @if($isEmbedded)
                <button type="button" class="btn btn-sm btn-outline-primary" id="add-existing-parent" onclick="var p=document.getElementById('searchParentModal');p.classList.add('open');p.scrollIntoView({behavior:'smooth',block:'nearest'})" style="border-radius:0 8px 8px 0;">
                    <i class="fas fa-search me-1"></i>Existant
                </button>
                @else
                <button type="button" class="btn btn-sm btn-outline-primary" id="add-existing-parent" data-bs-toggle="modal" data-bs-target="#parentSearchBootstrapModal" style="border-radius:0 8px 8px 0;">
                    <i class="fas fa-search me-1"></i>Existant
                </button>
                @endif
            </div>
        </div>
        <div class="se-section-body">
            <div id="parents-container">
                @forelse($etudiant->parents as $index => $parent)
                    @include('esbtp.etudiants.partials.parent-card', ['parent' => $parent, 'index' => $index])
                @empty
                    <div class="alert alert-info" style="border-radius:10px; border:1.5px solid #bae6fd; background:linear-gradient(135deg,#f0f9ff,#e0f2fe);">
                        <i class="fas fa-info-circle me-2"></i>Aucun parent enregistré. Ajoutez un parent en utilisant les boutons ci-dessus.
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- ═══ SUBMIT ═══ --}}
    <div class="se-submit-wrap">
        <button type="submit" class="se-submit-btn">
            <i class="fas fa-save"></i> Mettre à jour l'étudiant
        </button>
    </div>
</form>

{{-- ═══ SECTION 3 : Accessibilité (form séparé pour ne pas mélanger avec le form principal) ═══ --}}
@can('students.accessibility.view')
    @include('esbtp.etudiants.partials.accessibility-section', ['etudiant' => $etudiant])
@endcan

@if($isEmbedded)
{{-- Panel overlay pour la version embedded (PAS un modal Bootstrap — évite le flash z-index dans iframe) --}}
<div id="searchParentModal" class="parent-search-overlay">
    <div class="parent-search-panel">
        <div class="parent-search-header">
            <h5 style="margin:0;font-weight:700;font-size:1rem;">
                <i class="fas fa-user-friends me-2"></i>Sélectionner un Parent Existant
            </h5>
            <button type="button" class="parent-search-close" onclick="document.getElementById('searchParentModal').classList.remove('open')">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="parent-search-body">
            <div class="row mb-3">
                <div class="col-md-6">
                    <label for="parent_search_filter">Filtrer par :</label>
                    <select class="form-control" id="parent_search_filter" style="border-radius:8px;">
                        <option value="all">Tous les champs</option>
                        <option value="nom">Nom</option>
                        <option value="prenoms">Prénom(s)</option>
                        <option value="telephone">Téléphone</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="parent_search_query">Rechercher :</label>
                    <input type="text" class="form-control" id="parent_search_query" placeholder="Nom, prénom, téléphone..." style="border-radius:8px;">
                </div>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th class="sortable-parent" data-column="nom" style="cursor:pointer;">Nom <i class="fas fa-sort text-muted"></i></th>
                            <th class="sortable-parent" data-column="prenoms" style="cursor:pointer;">Prénom(s) <i class="fas fa-sort text-muted"></i></th>
                            <th class="sortable-parent" data-column="telephone" style="cursor:pointer;">Téléphone <i class="fas fa-sort text-muted"></i></th>
                            <th>Enfants</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="parents-table-body">
                        <tr><td colspan="5" class="text-center">Chargement...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@else
{{-- Modal Bootstrap pour la page edit normale --}}
<style>
#parentSearchBootstrapModal .modal-dialog { max-width: 85vw !important; width: 85vw !important; }
</style>
<div class="modal fade" id="parentSearchBootstrapModal" tabindex="-1" aria-labelledby="parentSearchLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border:none; border-radius:16px; overflow:hidden; box-shadow:0 8px 40px rgba(4,83,203,.2);">
            <div class="modal-header" style="background:linear-gradient(135deg, #0453cb 0%, #5e91de 100%); border:none; padding:18px 24px;">
                <h5 class="modal-title" id="parentSearchLabel" style="color:#fff; font-weight:700; font-size:1rem;">
                    <i class="fas fa-user-friends me-2"></i>Sélectionner un Parent Existant
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px;">
                <div class="row mb-3 g-3">
                    <div class="col-md-5">
                        <label style="font-size:.8rem; font-weight:600; color:#475569; margin-bottom:4px;">Filtrer par</label>
                        <select class="form-select" id="parent_search_filter" style="border-radius:8px; font-size:.88rem;">
                            <option value="all">Tous les champs</option>
                            <option value="nom">Nom</option>
                            <option value="prenoms">Prénom(s)</option>
                            <option value="telephone">Téléphone</option>
                        </select>
                    </div>
                    <div class="col-md-7">
                        <label style="font-size:.8rem; font-weight:600; color:#475569; margin-bottom:4px;">Rechercher</label>
                        <div style="position:relative;">
                            <input type="text" class="form-control" id="parent_search_query" placeholder="Nom, prénom, téléphone..." style="border-radius:8px; font-size:.88rem; padding-left:36px;">
                            <i class="fas fa-search" style="position:absolute; left:12px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:.85rem;"></i>
                        </div>
                    </div>
                </div>
                <div class="table-responsive" style="max-height:400px; overflow-y:auto; border:1px solid #e2e8f0; border-radius:10px;">
                    <table class="table table-hover mb-0" style="font-size:.88rem;">
                        <thead style="position:sticky; top:0; z-index:1;">
                            <tr style="background:linear-gradient(135deg, #0453cb, #5e91de);">
                                <th class="sortable-parent" data-column="nom" style="cursor:pointer; color:#fff; font-weight:600; font-size:.78rem; border:none; padding:10px 14px;">
                                    Nom <i class="fas fa-sort" style="opacity:.6;"></i>
                                </th>
                                <th class="sortable-parent" data-column="prenoms" style="cursor:pointer; color:#fff; font-weight:600; font-size:.78rem; border:none; padding:10px 14px;">
                                    Prénom(s) <i class="fas fa-sort" style="opacity:.6;"></i>
                                </th>
                                <th class="sortable-parent" data-column="telephone" style="cursor:pointer; color:#fff; font-weight:600; font-size:.78rem; border:none; padding:10px 14px;">
                                    Téléphone <i class="fas fa-sort" style="opacity:.6;"></i>
                                </th>
                                <th style="color:#fff; font-weight:600; font-size:.78rem; border:none; padding:10px 14px;">Enfants</th>
                                <th style="color:#fff; font-weight:600; font-size:.78rem; border:none; padding:10px 14px; text-align:center;">Action</th>
                            </tr>
                        </thead>
                        <tbody id="parents-table-body">
                            <tr><td colspan="5" class="text-center py-4" style="color:#94a3b8;"><i class="fas fa-spinner fa-spin me-2"></i>Chargement...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer" style="border-top:1px solid #e2e8f0; padding:12px 24px; background:#f8fafc;">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" style="border-radius:8px; font-size:.85rem;">
                    <i class="fas fa-times me-1"></i>Fermer
                </button>
            </div>
        </div>
    </div>
</div>
<script>
// Déplacer le modal vers body pour éviter le stacking context (CSS animation/transform du parent)
document.addEventListener('DOMContentLoaded', function() {
    var modal = document.getElementById('parentSearchBootstrapModal');
    if (modal) document.body.appendChild(modal);
});
</script>
@endif
