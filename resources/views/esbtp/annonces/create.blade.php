@extends('layouts.app')

@section('title', 'Créer une annonce — KLASSCI')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard-moderne.css') }}?v={{ @filemtime(public_path('css/dashboard-moderne.css')) ?: '1' }}">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css" />

{{-- Shared CSS partial — namespace ac-* (~600 lignes) extrait pour DRY avec edit.blade.php --}}
@include('esbtp.annonces._form-styles')
@endsection

@section('content')
<div class="dashboard-acasi">
    <div class="main-content">

        {{-- Header standard (rule premium-redesign : pages create utilisent dashboard-header) --}}
        <div class="dashboard-header">
            <div class="header-left">
                <h1><i class="fas fa-bullhorn me-2"></i>Créer une annonce</h1>
                <p class="header-subtitle">Diffuser un message aux étudiants ciblés. Brouillon enregistré tant que vous n'envoyez pas.</p>
            </div>
            <div class="header-actions">
                <a href="{{ route('esbtp.annonces.index') }}" class="btn-acasi secondary">
                    <i class="fas fa-arrow-left"></i>Retour à la liste
                </a>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert-modern error">
                <i class="fas fa-exclamation-triangle"></i>
                <div>
                    <h4>Erreur de validation</h4>
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <noscript>
            <div class="alert alert-info">
                <strong>Destinataires nominatifs : {{ $etudiants->count() }} sélectionné(s).</strong>
                <p class="mb-2">Choisissez les destinataires avant de saisir ou modifier le contenu : la recherche sans JavaScript ouvre une page séparée.</p>
                @if($etudiants->isNotEmpty())
                    <ul>
                        @foreach($etudiants as $etudiant)
                            <li>{{ $etudiant->nom }} {{ $etudiant->prenoms }} · {{ $etudiant->matricule }}</li>
                        @endforeach
                    </ul>
                @endif
                <a class="btn-acasi secondary" href="{{ route('esbtp.annonces.destinataires.recherche', ['retour' => 'create', 'selected' => $etudiants->modelKeys()]) }}">Choisir les étudiants</a>
            </div>
        </noscript>

        <form action="{{ route('esbtp.annonces.store') }}" method="POST" enctype="multipart/form-data" id="annonceForm">
            @csrf

            <div class="ac-grid">

                {{-- =================== COLONNE PRINCIPALE =================== --}}
                <div class="ac-main">

                    {{-- ===== Carte 1 : Message ===== --}}
                    <div class="ac-card">
                        <div class="ac-card-head">
                            <span class="ac-card-icon"><i class="fas fa-pen-nib"></i></span>
                            <div>
                                <div class="ac-card-title">Composer le message</div>
                                <div class="ac-card-sub">Objet, contenu et pièce jointe optionnelle</div>
                            </div>
                        </div>
                        <div class="ac-card-body">

                            <div class="ac-field">
                                <label for="titre" class="ac-label">
                                    Objet de l'annonce <span class="ac-req">*</span>
                                </label>
                                <input type="text" id="titre" name="titre"
                                       class="ac-input @error('titre') is-invalid @enderror"
                                       value="{{ old('titre') }}"
                                       placeholder="Ex : Conseil pédagogique du 15 mai, Rentrée 2026..."
                                       maxlength="255" required>
                                <div class="ac-counter" data-counter-for="titre" data-max="255">
                                    Soyez clair et concis · <strong><span data-counter-current>0</span></strong>/255
                                </div>
                                @error('titre')<div class="ac-error">{{ $message }}</div>@enderror
                            </div>

                            <div class="ac-field">
                                <label for="contenu" class="ac-label">
                                    Corps du message <span class="ac-req">*</span>
                                </label>
                                <textarea id="contenu" name="contenu"
                                          class="ac-textarea @error('contenu') is-invalid @enderror"
                                          rows="8" required
                                          placeholder="Rédigez votre annonce. Soyez précis sur la date, le lieu et le public concerné.">{{ old('contenu') }}</textarea>
                                <div class="ac-counter" data-counter-for="contenu">
                                    <span><strong><span data-counter-current>0</span></strong> caractères</span>
                                    <span class="ac-help">Markdown léger non interprété — texte brut</span>
                                </div>
                                @error('contenu')<div class="ac-error">{{ $message }}</div>@enderror
                            </div>

                            <div class="ac-field">
                                <label for="piece_jointe" class="ac-label">Pièce jointe (optionnelle)</label>
                                <label class="ac-file" id="ac-file-zone" for="piece_jointe">
                                    <input type="file" id="piece_jointe" name="piece_jointe"
                                           accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png">
                                    <div class="ac-file-icon"><i class="fas fa-cloud-upload-alt"></i></div>
                                    <div class="ac-file-label" id="ac-file-label">Cliquez ou déposez un fichier</div>
                                    <div class="ac-file-hint">PDF · Word · Excel · Image — 5 MB max</div>
                                    <div class="ac-file-pill" id="ac-file-pill">
                                        <i class="fas fa-paperclip"></i><span id="ac-file-name"></span>
                                    </div>
                                </label>
                                @error('piece_jointe')<div class="ac-error">{{ $message }}</div>@enderror
                            </div>

                        </div>
                    </div>

                    {{-- ===== Carte 2 : Ciblage ===== --}}
                    <div class="ac-card">
                        <div class="ac-card-head">
                            <span class="ac-card-icon"><i class="fas fa-users"></i></span>
                            <div>
                                <div class="ac-card-title">Destinataires</div>
                                <div class="ac-card-sub">À qui envoyer cette annonce ?</div>
                            </div>
                        </div>
                        <div class="ac-card-body">

                            <div class="ac-field">
                                <span class="ac-label">Type de diffusion <span class="ac-req">*</span></span>
                                <div class="ac-audience">
                                    <label class="ac-audience-opt">
                                        <input type="radio" name="type" value="general" required
                                               {{ old('type', request()->query('selection_repli') === '1' ? 'etudiant' : 'general') === 'general' ? 'checked' : '' }}>
                                        <span class="ac-audience-opt-head">
                                            <span class="ac-audience-opt-icon"><i class="fas fa-globe"></i></span>
                                            <span class="ac-audience-opt-name">Tous les étudiants</span>
                                        </span>
                                        <span class="ac-audience-opt-desc">Diffusion générale à l'ensemble de l'école.</span>
                                        <span class="ac-audience-opt-tick"><i class="fas fa-check"></i></span>
                                    </label>
                                    <label class="ac-audience-opt">
                                        <input type="radio" name="type" value="classe" required
                                               {{ old('type') === 'classe' ? 'checked' : '' }}>
                                        <span class="ac-audience-opt-head">
                                            <span class="ac-audience-opt-icon"><i class="fas fa-chalkboard"></i></span>
                                            <span class="ac-audience-opt-name">Classes ciblées</span>
                                        </span>
                                        <span class="ac-audience-opt-desc">Une ou plusieurs classes spécifiques.</span>
                                        <span class="ac-audience-opt-tick"><i class="fas fa-check"></i></span>
                                    </label>
                                    <label class="ac-audience-opt">
                                        <input type="radio" name="type" value="etudiant" required
                                               {{ old('type', request()->query('selection_repli') === '1' ? 'etudiant' : 'general') === 'etudiant' ? 'checked' : '' }}>
                                        <span class="ac-audience-opt-head">
                                            <span class="ac-audience-opt-icon"><i class="fas fa-user-graduate"></i></span>
                                            <span class="ac-audience-opt-name">Étudiants nominatifs</span>
                                        </span>
                                        <span class="ac-audience-opt-desc">Sélection individuelle d'étudiants.</span>
                                        <span class="ac-audience-opt-tick"><i class="fas fa-check"></i></span>
                                    </label>
                                </div>
                                @error('type')<div class="ac-error">{{ $message }}</div>@enderror
                            </div>

                            {{-- Picker Classes --}}
                            <div id="classes_picker" class="ac-picker">
                                <div class="ac-picker-row">
                                    <div class="ac-picker-meta">
                                        <span class="ac-picker-title">
                                            <i class="fas fa-chalkboard"></i> Classes destinataires
                                            <span class="ac-picker-count-badge ac-picker-count-badge--empty" id="classes_count_badge">0</span>
                                        </span>
                                        <div class="ac-picker-summary" id="classes_summary">Aucune classe sélectionnée</div>
                                    </div>
                                    <button type="button" class="ac-btn ac-btn-secondary"
                                            data-bs-toggle="modal" data-bs-target="#classesModal">
                                        <i class="fas fa-layer-group"></i>Choisir les classes
                                    </button>
                                </div>
                                @error('classes')<div class="ac-error mt-2">{{ $message }}</div>@enderror
                            </div>

                            {{-- Picker Étudiants --}}
                            <div id="etudiants_picker" class="ac-picker">
                                <div class="ac-picker-row">
                                    <div class="ac-picker-meta">
                                        <span class="ac-picker-title">
                                            <i class="fas fa-user-graduate"></i> Étudiants destinataires
                                            <span class="ac-picker-count-badge ac-picker-count-badge--empty" id="etudiants_count_badge">0</span>
                                        </span>
                                        <div class="ac-picker-summary" id="etudiants_summary">Aucun étudiant sélectionné</div>
                                    </div>
                                    <button type="button" class="ac-btn ac-btn-secondary"
                                            data-bs-toggle="modal" data-bs-target="#etudiantsModal">
                                        <i class="fas fa-user-check"></i>Choisir les étudiants
                                    </button>
                                </div>
                                @error('etudiants')<div class="ac-error mt-2">{{ $message }}</div>@enderror
                            </div>

                        </div>
                    </div>

                </div>

                {{-- =================== COLONNE LATÉRALE =================== --}}
                <aside class="ac-aside">

                    {{-- ===== Sidebar — Actions ===== --}}
                    <div class="ac-card">
                        <div class="ac-card-head">
                            <span class="ac-card-icon"><i class="fas fa-paper-plane"></i></span>
                            <div>
                                <div class="ac-card-title">Actions</div>
                                <div class="ac-card-sub">Enregistrer ou diffuser maintenant</div>
                            </div>
                        </div>
                        <div class="ac-card-body">

                            <div class="ac-notice">
                                <i class="fas fa-info-circle"></i>
                                <div class="ac-notice-text">
                                    <strong>Mode brouillon par défaut.</strong>
                                    Votre annonce reste invisible aux étudiants tant que vous n'avez pas cliqué « Envoyer maintenant ».
                                </div>
                            </div>

                            {{-- Filtre des destinataires des courriels, sans changement de la visibilité KLASSCI. --}}
                            <div class="ac-field" style="margin-bottom:1rem;">
                                <label for="email_audience_scope" class="ac-label">Destinataires de l'e-mail</label>
                                <select class="form-select" id="email_audience_scope" name="email_audience_scope">
                                    <option value="active_current_year" {{ old('email_audience_scope', 'active_current_year') === 'active_current_year' ? 'selected' : '' }}>Uniquement les inscriptions actives de l'année en cours</option>
                                    <option value="all" {{ old('email_audience_scope') === 'all' ? 'selected' : '' }}>Tout le public de l'annonce (y compris anciens inscrits)</option>
                                </select>
                                <small class="ac-help">Recommandé : inscriptions actives. Le filtre concerne uniquement l'e-mail, pas la visibilité de l'annonce dans KLASSCI. Une adresse valide par destinataire, sans doublon.</small>
                                @error('email_audience_scope')<div class="ac-error">{{ $message }}</div>@enderror
                            </div>

                            {{-- Diffusion facultative par MailPulse, sans pièce jointe. --}}
                            <div class="ac-field" style="margin-bottom:1rem;">
                                <input type="hidden" name="send_email" value="0" >
                                <label for="send_email" class="ac-label" style="display:flex;align-items:flex-start;gap:.75rem;cursor:pointer;">
                                    <input type="checkbox" id="send_email" name="send_email" value="1"
                                        {{ old('send_email', false) ? 'checked' : '' }} 
                                        style="width:1.1rem;height:1.1rem;flex-shrink:0;margin-top:.2rem;">
                                    <span><strong>Envoyer aussi par e-mail (MailPulse)</strong>
                                        <span class="ac-help" style="display:block;margin-top:.25rem;">Un courriel par adresse valide du public choisi. Les pièces jointes restent consultables dans KLASSCI. Envoi en arrière-plan lors de la première publication.</span>
                                    </span>
                                </label>
                                @error('send_email')<div class="ac-error">{{ $message }}</div>@enderror
                            </div>

                            <div class="ac-actions">
                                <button type="submit" name="action" value="publish" class="ac-btn ac-btn-primary">
                                    <i class="fas fa-paper-plane"></i>Envoyer maintenant
                                </button>
                                <button type="submit" name="action" value="save_draft"
                                        class="ac-btn ac-btn-secondary" id="saveDraftButton">
                                    <i class="fas fa-save"></i>Sauvegarder en brouillon
                                </button>
                                <button type="reset" class="ac-btn ac-btn-ghost">
                                    <i class="fas fa-undo"></i>Réinitialiser le formulaire
                                </button>
                            </div>

                            <div class="ac-actions-help">
                                <i class="fas fa-clock me-1"></i>
                                Pensez à sauvegarder si vous quittez la page sans envoyer — sinon vos modifications seront perdues.
                            </div>

                            <input type="hidden" name="is_published" value="0">

                        </div>
                    </div>

                    {{-- ===== Sidebar — Publication ===== --}}
                    <div class="ac-card">
                        <div class="ac-card-head">
                            <span class="ac-card-icon"><i class="fas fa-cog"></i></span>
                            <div>
                                <div class="ac-card-title">Paramètres de publication</div>
                                <div class="ac-card-sub">Date d'expiration & priorité</div>
                            </div>
                        </div>
                        <div class="ac-card-body">

                            <div class="ac-field">
                                <label for="date_expiration" class="ac-label">
                                    Date d'expiration <span class="ac-req">*</span>
                                </label>
                                <input type="datetime-local" id="date_expiration" name="date_expiration"
                                       class="ac-input @error('date_expiration') is-invalid @enderror"
                                       value="{{ old('date_expiration', now()->addMonths(1)->format('Y-m-d\TH:i')) }}"
                                       required>
                                <div class="ac-help">L'annonce sera retirée des fils étudiants après cette date.</div>
                                @error('date_expiration')<div class="ac-error">{{ $message }}</div>@enderror
                            </div>

                            <div class="ac-field">
                                <label for="priorite" class="ac-label">Niveau d'urgence</label>
                                <x-au-select
                                    name="priorite"
                                    :value="old('priorite', '0')"
                                    icon="fa-flag"
                                    :options="[
                                        '0' => 'Normale — visible dans le fil',
                                        '1' => 'Importante — épinglée en haut',
                                        '2' => 'Urgente — notification renforcée',
                                    ]" />
                                @error('priorite')<div class="ac-error">{{ $message }}</div>@enderror
                            </div>

                        </div>
                    </div>

                    {{-- ===== Sidebar — Conseils ===== --}}
                    <div class="ac-card">
                        <div class="ac-card-head">
                            <span class="ac-card-icon"><i class="fas fa-lightbulb"></i></span>
                            <div>
                                <div class="ac-card-title">Bonnes pratiques</div>
                                <div class="ac-card-sub">Pour une annonce efficace</div>
                            </div>
                        </div>
                        <div class="ac-card-body">
                            <div class="ac-tips">
                                <div class="ac-tip">
                                    <i class="fas fa-bullseye"></i>
                                    <div class="ac-tip-text"><strong>Ciblez précisément</strong> — préférez « Classes » ou « Étudiants » plutôt que « Tous » pour éviter le bruit.</div>
                                </div>
                                <div class="ac-tip">
                                    <i class="fas fa-clock"></i>
                                    <div class="ac-tip-text"><strong>Date d'expiration courte</strong> — une annonce visible 6 mois perd son caractère urgent.</div>
                                </div>
                                <div class="ac-tip">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <div class="ac-tip-text"><strong>Urgence rare</strong> — réservez « Urgente » aux infos critiques (annulation cours, sécurité).</div>
                                </div>
                            </div>
                        </div>
                    </div>

                </aside>
            </div>

            {{-- =================== MODAL CLASSES =================== --}}
            <div class="modal fade ac-modal" id="classesModal" tabindex="-1"
                 aria-labelledby="classesModalLabel" aria-hidden="true" data-bs-backdrop="true">
                <div class="modal-dialog modal-xl modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header">
                            <div class="ac-modal-titlewrap">
                                <span class="ac-modal-title" id="classesModalLabel">
                                    <i class="fas fa-chalkboard"></i> Sélectionner les classes
                                </span>
                                <span class="ac-modal-sub">Filtrez par filière et niveau, puis cochez les classes destinataires.</span>
                            </div>
                            <div class="ac-modal-actions">
                                <button type="button" class="ac-modal-btn-glass" id="select_all_classes">
                                    <i class="fas fa-check-double"></i>Tout sélectionner
                                </button>
                                <button type="button" class="ac-modal-btn-glass" id="clear_classes_selection">
                                    <i class="fas fa-eraser"></i>Vider
                                </button>
                                <button type="button" class="ac-modal-close" data-bs-dismiss="modal" aria-label="Fermer">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                        <div class="modal-body">

                            <div class="ac-filters">
                                <select id="filiere_filter" aria-label="Filtrer par filière">
                                    <option value="">Toutes les filières</option>
                                    @foreach($filieres as $filiere)
                                        <option value="{{ $filiere->id }}">{{ $filiere->name }}</option>
                                    @endforeach
                                </select>
                                <select id="niveau_filter" aria-label="Filtrer par niveau">
                                    <option value="">Tous les niveaux</option>
                                    @foreach($niveaux as $niveau)
                                        <option value="{{ $niveau->id }}">{{ $niveau->name }}</option>
                                    @endforeach
                                </select>
                                <button type="button" class="ac-bulk-btn reset-filters" title="Réinitialiser les filtres">
                                    <i class="fas fa-rotate-left"></i>Réinitialiser
                                </button>
                            </div>

                            <div class="ac-bulk">
                                <div class="ac-bulk-info">
                                    <i class="fas fa-list"></i>
                                    <span><strong id="classes_total_visible">{{ $classes->count() }}</strong> classes disponibles</span>
                                </div>
                            </div>

                            <div class="ac-field">
                                <label for="classes" class="ac-label">
                                    Classes destinataires <span class="ac-req">*</span>
                                </label>
                                <select class="ac-multi-native @error('classes') is-invalid @enderror"
                                        id="classes" name="classes[]" multiple>
                                    @foreach($classes as $classe)
                                        <option value="{{ $classe->id }}"
                                                data-filiere="{{ $classe->filiere_id }}"
                                                data-niveau="{{ $classe->niveau_etude_id }}"
                                                data-current-count="{{ $classe->current_inscriptions_count ?? 0 }}"
                                                {{ (old('classes') && in_array($classe->id, old('classes'))) ? 'selected' : '' }}>
                                            {{ $classe->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('classes')<div class="ac-error">{{ $message }}</div>@enderror
                            </div>

                        </div>
                        <div class="modal-footer">
                            <span class="ac-help"><i class="fas fa-info-circle me-1"></i>Vous pouvez sélectionner jusqu'à 20 classes.</span>
                            <button type="button" class="ac-btn ac-btn-primary" data-bs-dismiss="modal">
                                <i class="fas fa-check"></i>Terminer
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- =================== MODAL ÉTUDIANTS =================== --}}
            <div class="modal fade ac-modal" id="etudiantsModal" tabindex="-1"
                 aria-labelledby="etudiantsModalLabel" aria-hidden="true" data-bs-backdrop="true">
                <div class="modal-dialog modal-xl modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header">
                            <div class="ac-modal-titlewrap">
                                <span class="ac-modal-title" id="etudiantsModalLabel">
                                    <i class="fas fa-user-graduate"></i> Sélectionner les étudiants
                                </span>
                                <span class="ac-modal-sub">Recherchez par nom ou matricule, puis sélectionnez les destinataires.</span>
                            </div>
                            <div class="ac-modal-actions">
                                <button type="button" class="ac-modal-btn-glass" id="select_all_etudiants">
                                    <i class="fas fa-check-double"></i>Sélectionner les résultats
                                </button>
                                <button type="button" class="ac-modal-btn-glass" id="clear_etudiants_selection">
                                    <i class="fas fa-eraser"></i>Vider
                                </button>
                                <button type="button" class="ac-modal-close" data-bs-dismiss="modal" aria-label="Fermer">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                        <div class="modal-body">

                            <div class="ac-filters ac-filters--single">
                                <x-au-select id="classe_etudiant_filter" 
                                    placeholder="Toutes les classes" :options="$classes->pluck('name', 'id')->all()" searchable />
                                <button type="button" class="ac-bulk-btn reset-filters" title="Réinitialiser le filtre">
                                    <i class="fas fa-rotate-left"></i>Réinitialiser
                                </button>
                            </div>

                            <div class="ac-bulk">
                                <div class="ac-bulk-info">
                                    <i class="fas fa-list"></i>
                                    <span id="etudiants-info" role="status" aria-live="polite">Ouvrez la recherche pour afficher les étudiants de l’année courante.</span>
                                </div>
                            </div>

                            <div class="ac-field">
                                <label for="etudiants_search" class="ac-label">Rechercher un étudiant</label>
                                <input id="etudiants_search" class="ac-input mb-3" type="search" maxlength="100"
                                       placeholder="Nom, prénoms ou matricule" autocomplete="off"
                                       aria-describedby="etudiants-info">
                                <label for="etudiants" class="ac-label">
                                    Étudiants destinataires <span class="ac-req">*</span>
                                </label>
                                <select class="ac-multi-native @error('etudiants') is-invalid @enderror"
                                        id="etudiants" name="etudiants[]" multiple
                                        data-search-url="{{ route('esbtp.annonces.destinataires.recherche') }}">
                                    @foreach($etudiants as $etudiant)
                                        <option value="{{ $etudiant->id }}" data-current-year="{{ $etudiant->current_year ? 1 : 0 }}" selected>
                                            {{ $etudiant->nom }} {{ $etudiant->prenoms }} · {{ $etudiant->matricule }}
                                        </option>
                                    @endforeach
                                </select>
                                <button type="button" class="ac-bulk-btn mt-2" id="etudiants_load_more" hidden>
                                    <i class="fas fa-chevron-down" aria-hidden="true"></i> Charger plus
                                </button>
                                <button type="button" class="ac-bulk-btn mt-2" id="etudiants_retry" hidden>
                                    <i class="fas fa-rotate-right" aria-hidden="true"></i> Réessayer
                                </button>
                                @error('etudiants')<div class="ac-error">{{ $message }}</div>@enderror
                            </div>

                        </div>
                        <div class="modal-footer">
                            <span class="ac-help"><i class="fas fa-info-circle me-1"></i>Sélection multiple jusqu'à 50 étudiants.</span>
                            <button type="button" class="ac-btn ac-btn-primary" data-bs-dismiss="modal">
                                <i class="fas fa-check"></i>Terminer
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- =================== MODAL LEAVE DRAFT =================== --}}
            <div class="modal fade ac-modal" id="leaveDraftModal" tabindex="-1"
                 aria-labelledby="leaveDraftModalLabel" aria-hidden="true" data-bs-backdrop="static">
                <div class="modal-dialog modal-md">
                    <div class="modal-content">
                        <div class="modal-header">
                            <div class="ac-modal-titlewrap">
                                <span class="ac-modal-title" id="leaveDraftModalLabel">
                                    <i class="fas fa-exclamation-triangle"></i> Quitter sans enregistrer ?
                                </span>
                                <span class="ac-modal-sub">Vos modifications ne sont pas encore sauvegardées.</span>
                            </div>
                            <button type="button" class="ac-modal-close" data-bs-dismiss="modal" aria-label="Fermer">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <div class="modal-body">
                            <p class="mb-0" style="font-size: .9rem; color: #475569; line-height: 1.5;">
                                Voulez-vous conserver cette annonce en brouillon ? Vous pourrez la retrouver dans la liste des annonces et la publier plus tard.
                            </p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="ac-btn ac-btn-ghost" id="leaveDiscard">
                                Quitter sans sauver
                            </button>
                            <button type="button" class="ac-btn ac-btn-primary" id="leaveSaveDraft">
                                <i class="fas fa-save"></i>Sauvegarder le brouillon
                            </button>
                        </div>
                    </div>
                </div>
            </div>

        </form>
    </div>
</div>
@endsection

@push('scripts')
{{-- Shared JS partial — Choices.js init, snapshots, filters, bulk, validation, etc. --}}
@include('esbtp.annonces._form-scripts', ['debugTag' => 'annonces:create'])

{{-- Comportement spécifique create : leave-draft modal + beforeunload guard. --}}
<script>
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('annonceForm');
        if (!form) return;

        let formDirty = false;
        let isSubmitting = false;
        let pendingNavigation = null;

        const setDirty = () => { if (!isSubmitting) formDirty = true; };

        document.querySelectorAll('input, textarea, select').forEach(el => {
            if (el.getAttribute('type') === 'hidden') return;
            el.addEventListener('input', setDirty);
            el.addEventListener('change', setDirty);
        });

        form.addEventListener('submit', () => { isSubmitting = true; });

        document.addEventListener('click', function (e) {
            const a = e.target.closest('a[href]');
            if (!a) return;
            const href = a.getAttribute('href');
            const target = a.getAttribute('target');
            if (!href || href.startsWith('#') || href.startsWith('javascript:') || target === '_blank') return;
            if (formDirty && !isSubmitting) {
                e.preventDefault();
                pendingNavigation = href;
                const modalEl = document.getElementById('leaveDraftModal');
                if (modalEl && window.bootstrap) {
                    new bootstrap.Modal(modalEl).show();
                }
            }
        });

        window.addEventListener('beforeunload', function (e) {
            if (formDirty && !isSubmitting) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        document.getElementById('leaveSaveDraft')?.addEventListener('click', function () {
            isSubmitting = true;
            document.getElementById('saveDraftButton')?.click();
        });

        document.getElementById('leaveDiscard')?.addEventListener('click', function () {
            formDirty = false;
            const modalEl = document.getElementById('leaveDraftModal');
            const inst = window.bootstrap && bootstrap.Modal.getInstance(modalEl);
            if (inst) inst.hide();
            if (pendingNavigation) window.location.href = pendingNavigation;
        });
    });
})();
</script>
@endpush
