@extends('layouts.app')

@section('title', 'Édition Groupée — ' . $classe->name . ' — KLASSCI')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard-moderne.css') }}?v={{ @filemtime(public_path('css/dashboard-moderne.css')) ?: '1' }}">
<link rel="stylesheet" href="{{ asset('css/student-results.css') }}?v={{ @filemtime(public_path('css/student-results.css')) ?: '1' }}">
<style>
.student-checkbox { width: 18px; height: 18px; cursor: pointer; }
.loading-overlay { position: absolute; inset: 0; background: rgba(255,255,255,0.8); display: none; align-items: center; justify-content: center; z-index: 1000; }
.loading-overlay.active { display: flex; }
</style>
@endsection

@section('content')
<div class="dashboard-acasi">
    <div class="main-content">

        {{-- Hero --}}
        <div class="sr-hero sr-animate">
            <div class="sr-hero-content">
                <div class="sr-hero-left">
                    <div class="sr-hero-avatar"><i class="fas fa-edit"></i></div>
                    <div class="sr-hero-info">
                        <h1>Édition Groupée</h1>
                        <p>{{ $classe->name }} · {{ $classe->filiere->name ?? '' }} · {{ $classe->niveau->name ?? '' }}</p>
                        <div class="sr-breadcrumb">
                            <a href="{{ route('esbtp.resultats.index') }}">Résultats</a>
                            <i class="fas fa-chevron-right"></i>
                            <a href="{{ route('esbtp.resultats.classes') }}">Classes</a>
                            <i class="fas fa-chevron-right"></i>
                            <a href="{{ route('esbtp.resultats.classe', $classe->id) }}">{{ $classe->name }}</a>
                            <i class="fas fa-chevron-right"></i>
                            <span>Édition</span>
                        </div>
                    </div>
                </div>
                <div class="sr-hero-actions">
                    <a href="{{ route('esbtp.resultats.classe', $classe->id) }}?annee_universitaire_id={{ $annee_universitaire_id }}" class="sr-hero-btn">
                        <i class="fas fa-arrow-left"></i>Retour
                    </a>
                </div>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i>{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>{{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        {{-- KPIs — classe "kpi-grid" gardée pour le JS refreshPageContent --}}
        <div class="kpi-grid sr-animate sr-animate-delay-1" style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 0.75rem; margin-bottom: 1.5rem;">
            <div class="sr-stat sr-stat--primary">
                <div class="sr-stat-icon"><i class="fas fa-user-graduate"></i></div>
                <div class="sr-stat-value">{{ $kpis['total_students'] }}</div>
                <div class="sr-stat-label">Étudiants</div>
            </div>
            <div class="sr-stat sr-stat--info">
                <div class="sr-stat-icon"><i class="fas fa-book"></i></div>
                <div class="sr-stat-value">{{ $kpis['total_matieres'] }}</div>
                <div class="sr-stat-label">Matières</div>
            </div>
            <div class="sr-stat sr-stat--success">
                <div class="sr-stat-icon"><i class="fas fa-chart-line"></i></div>
                <div class="sr-stat-value">{{ $kpis['total_resultats'] }}</div>
                <div class="sr-stat-label">Moyennes</div>
            </div>
            <div class="sr-stat sr-stat--warning">
                <div class="sr-stat-icon"><i class="fas fa-chart-pie"></i></div>
                <div class="sr-stat-value">{{ $kpis['completion_rate'] }}%</div>
                <div class="sr-stat-label">Complétion</div>
            </div>
        </div>

        {{-- Filtres --}}
        <div class="sr-filter-bar sr-animate sr-animate-delay-2">
            <form method="GET" action="{{ route('esbtp.resultats.classe.edit', $classe->id) }}" id="filterForm">
                <div class="sr-filter-row">
                    <div class="sr-filter-group">
                        <label class="sr-filter-label">Année académique</label>
                        <select name="annee_universitaire_id" id="annee_universitaire_id" class="sr-filter-select">
                            @foreach($annees_universitaires as $annee)
                                <option value="{{ $annee->id }}" {{ $annee->id == $annee_universitaire_id ? 'selected' : '' }}>
                                    {{ $annee->name ?? ($annee->annee_debut . '-' . $annee->annee_fin) }}{{ $annee->is_current ? ' *' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sr-filter-group">
                        <label class="sr-filter-label">Période <span style="color: var(--sr-danger);">*</span></label>
                        <select name="semestre" id="semestre" class="sr-filter-select" required>
                            <option value="" disabled {{ !$semestre ? 'selected' : '' }}>— Choisir un semestre —</option>
                            <option value="1" {{ $semestre == 1 ? 'selected' : '' }}>Semestre 1</option>
                            <option value="2" {{ $semestre == 2 ? 'selected' : '' }}>Semestre 2</option>
                        </select>
                    </div>
                    <div class="sr-filter-group" style="flex: 0 0 auto; min-width: auto;">
                        <label class="sr-filter-label">&nbsp;</label>
                        <button type="submit" class="sr-filter-btn">
                            <i class="fas fa-sync-alt"></i>Actualiser
                        </button>
                    </div>
                </div>
                <label class="sr-filter-toggle">
                    <input type="checkbox" name="include_all_statuses" id="include_all_statuses" {{ $include_all_statuses ? 'checked' : '' }}>
                    <span class="sr-toggle-track"></span>
                    <span>Inclure tous les statuts</span>
                </label>
            </form>
        </div>

        {{-- Alerte si aucun semestre sélectionné --}}
        @if(!$semestre)
            <div class="sr-callout sr-animate sr-animate-delay-3" style="margin-bottom: 1.5rem; border-left-color: var(--sr-warning); background: var(--sr-warning-light);">
                <i class="fas fa-exclamation-triangle" style="color: var(--sr-warning);"></i>
                <div>
                    <h6 style="color: #92400e;">Sélectionnez un semestre</h6>
                    <p style="color: #92400e;">Vous devez choisir un semestre (Semestre 1 ou Semestre 2) pour pouvoir éditer les moyennes, professeurs, absences et configuration des matières.</p>
                </div>
            </div>
        @endif

        {{-- Actions rapides --}}
        <div class="sr-actions-card sr-animate sr-animate-delay-3" style="margin-bottom: 1.5rem; {{ !$semestre ? 'opacity: 0.5; pointer-events: none;' : '' }}">
            <div class="sr-actions-header">
                <i class="fas fa-bolt"></i>
                <h3>Actions groupées</h3>
                <span class="sr-table-count" style="margin-left: auto;"><span id="selected-count">0</span> sélectionné(s)</span>
            </div>
            <div class="sr-actions-body" style="padding: 1rem 1.5rem;">
                <div class="sr-actions-grid" style="grid-template-columns: repeat(4, 1fr); margin-bottom: 0;">
                    <button class="sr-action-btn" onclick="openMoyennesModal()" id="btnMoyennes" {{ !$semestre ? 'disabled' : '' }}>
                        <div class="sr-action-btn-icon sr-action-btn-icon--primary"><i class="fas fa-calculator"></i></div>
                        <span class="sr-action-btn-text">Éditer Moyennes</span>
                    </button>
                    <button class="sr-action-btn" onclick="openProfesseursModal()" id="btnProfesseurs" {{ !$semestre ? 'disabled' : '' }}>
                        <div class="sr-action-btn-icon sr-action-btn-icon--info"><i class="fas fa-chalkboard-teacher"></i></div>
                        <span class="sr-action-btn-text">Professeurs</span>
                    </button>
                    <button class="sr-action-btn" onclick="openAbsencesModal()" id="btnAbsences" {{ !$semestre ? 'disabled' : '' }}>
                        <div class="sr-action-btn-icon sr-action-btn-icon--warning"><i class="fas fa-calendar-times"></i></div>
                        <span class="sr-action-btn-text">Absences</span>
                    </button>
                    <button class="sr-action-btn" onclick="openMatieresModal()" id="btnMatieres" {{ !$semestre ? 'disabled' : '' }}>
                        <div class="sr-action-btn-icon sr-action-btn-icon--secondary"><i class="fas fa-cog"></i></div>
                        <span class="sr-action-btn-text">Config. Matières</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- Table étudiants — classe "main-card mb-4" gardée pour le JS refreshPageContent --}}
        <div class="main-card mb-4">
            <div class="sr-table-header">
                <div class="sr-table-header-left">
                    <i class="fas fa-users"></i>
                    <h3>Étudiants</h3>
                </div>
                <span class="sr-table-count">{{ $students->count() }} étudiants</span>
            </div>
            <div class="main-card-body" style="position: relative; padding: 0;">
                <div class="loading-overlay" id="loadingOverlay">
                    <div class="sr-loading-spinner" style="box-shadow: none; border: none;">
                        <div class="sr-loading-spinner-circle"></div>
                        <div class="sr-loading-spinner-text">Chargement...</div>
                    </div>
                </div>

                @if($students->count() > 0)
                    <div class="sr-table-responsive">
                        <table class="sr-table">
                            <thead>
                                <tr>
                                    <th style="width: 45px; padding-left: 1rem;">
                                        <input type="checkbox" class="student-checkbox" id="selectAll">
                                    </th>
                                    <th>Matricule</th>
                                    <th>Étudiant</th>
                                    <th class="text-center">Moyennes</th>
                                    <th class="text-center">Absences</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($students as $student)
                                    <tr>
                                        <td style="padding-left: 1rem;">
                                            <input type="checkbox" class="student-checkbox student-select"
                                                   value="{{ $student->id }}"
                                                   data-name="{{ $student->nom }} {{ $student->prenoms }}"
                                                   data-matricule="{{ $student->matricule }}">
                                        </td>
                                        <td>
                                            <span class="sr-subject-code">{{ $student->matricule }}</span>
                                        </td>
                                        <td>
                                            <div class="sr-subject-cell">
                                                <div class="sr-subject-icon" style="border-radius: 50%; font-size: 0.7rem; width: 34px; height: 34px;">
                                                    {{ strtoupper(substr($student->nom ?? 'N', 0, 1)) }}{{ strtoupper(substr($student->prenoms ?? 'A', 0, 1)) }}
                                                </div>
                                                <div class="sr-subject-info">
                                                    <div class="sr-subject-name">{{ $student->nom }} {{ $student->prenoms }}</div>
                                                    @if($student->genre)
                                                        <span style="font-size: 0.7rem; color: var(--sr-muted);">{{ $student->genre == 'M' ? 'Masculin' : 'Féminin' }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            @php
                                                $studentResultats = $resultats->get($student->id);
                                                $moyennesCount = $studentResultats ? $studentResultats->count() : 0;
                                                $total = $matieres->count();
                                                $pct = $total > 0 ? round(($moyennesCount / $total) * 100) : 0;
                                            @endphp
                                            <div class="sr-avg-cell">
                                                <span class="sr-eval-count">{{ $moyennesCount }}/{{ $total }}</span>
                                                <div class="sr-avg-progress" style="width: 50px;">
                                                    <div class="sr-avg-progress-fill sr-avg-progress-fill--{{ $pct >= 50 ? 'success' : 'danger' }}"
                                                         style="width: {{ $pct }}%"></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            @php
                                                $studentBulletin = $absences->get($student->id);
                                                $totalHeures = $studentBulletin ? $studentBulletin->total_absences : 0;
                                            @endphp
                                            @if($totalHeures > 0)
                                                <span class="sr-assiduity-badge sr-assiduity-badge--negative" style="margin-top: 0;">{{ $totalHeures }}h</span>
                                            @else
                                                <span style="color: var(--sr-success); font-weight: 600; font-size: 0.8rem;">0h</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <a href="{{ route('esbtp.resultats.etudiant', $student->id) }}?classe_id={{ $classe->id }}&annee_universitaire_id={{ $annee_universitaire_id }}&periode={{ $periode }}"
                                               class="sr-hero-btn" style="padding: 0.3rem 0.65rem; font-size: 0.72rem; background: var(--sr-primary-gradient); border-color: var(--sr-primary);">
                                                <i class="fas fa-eye"></i>Détails
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="sr-empty">
                        <i class="fas fa-inbox"></i>
                        <h3>Aucun étudiant</h3>
                        <p>Aucun étudiant trouvé avec les filtres sélectionnés.</p>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

@include('esbtp.resultats.modals.edit-moyennes')
@include('esbtp.resultats.modals.edit-professeurs')
@include('esbtp.resultats.modals.edit-absences')
@include('esbtp.resultats.modals.edit-matieres')

@endsection

@push('scripts')
<script>
    // Global variables
    let selectedStudents = [];
    const classeId = {{ $classe->id }};
    const anneeUniversitaireId = {{ $annee_universitaire_id }};
    let semestre = {{ $semestre ?? 'null' }}; // let au lieu de const pour permettre la mise à jour
    let periode = semestre ? 'semestre' + semestre : null;

    $(document).ready(function() {
        initializeCheckboxes();
        initializeFilterForm();
        initializeModalCleanup();
    });

    // Initialize modal cleanup on close
    function initializeModalCleanup() {
        // Modal moyennes : réinitialiser le contenu à la fermeture
        $('#modalEditMoyennes').on('hidden.bs.modal', function() {
            // Vider les tables
            $('#gradesTableBody').empty();
            $('#studentAccordion').empty();
            $('#studentsGradesTable').hide();

            // Réinitialiser le select de matière
            $('#selectMatiere').val('').trigger('change');

            // Réinitialiser le mode à "Par Matière" (par défaut)
            $('input[name="editMode"][value="matiere"]').prop('checked', true);
            $('#modeByMatiereContent').show();
            $('#modeByStudentContent').hide();
            updateModeCardStyles();

            debugLog('✅ Modal moyennes nettoyé');
        });

        // Modal absences : réinitialiser le contenu à la fermeture
        $('#modalEditAbsences').on('hidden.bs.modal', function() {
            $('#absencesTableBody').empty();
            debugLog('✅ Modal absences nettoyé');
        });

        // Modal professeurs : réinitialiser le contenu à la fermeture
        $('#modalEditProfesseurs').on('hidden.bs.modal', function() {
            // Vider le tableau des professeurs
            $('#professeursTableBody').empty();
            debugLog('✅ Modal professeurs nettoyé');
        });
    }

    // Initialize filter form AJAX submission
    function initializeFilterForm() {
        $('#filterForm').on('submit', function(e) {
            e.preventDefault(); // Empêcher le rechargement complet

            showLoading();

            const formData = $(this).serialize();
            const url = $(this).attr('action') + '?' + formData;

            // Pattern AJAX documenté dans CLAUDE.md
            fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => response.text())
            .then(html => {
                // Parser le HTML retourné
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');

                // Mettre à jour les KPIs
                const newKpis = doc.querySelector('.kpi-grid');
                if (newKpis) {
                    document.querySelector('.kpi-grid').innerHTML = newKpis.innerHTML;
                }

                // Mettre à jour la table des étudiants
                const newTable = doc.querySelector('.main-card.mb-4:last-of-type .main-card-body');
                if (newTable) {
                    document.querySelector('.main-card.mb-4:last-of-type .main-card-body').innerHTML = newTable.innerHTML;

                    // Rebind events après mise à jour du DOM
                    initializeCheckboxes();
                }

                // Mettre à jour l'URL sans recharger
                history.pushState({}, '', url);

                // Mettre à jour les variables globales semestre et periode
                const semestreInput = document.getElementById('semestre');
                semestre = semestreInput.value ? parseInt(semestreInput.value) : null;
                periode = semestre ? 'semestre' + semestre : null;

                debugLog('✅ Semestre mis à jour:', semestre, '- Periode:', periode);

                hideLoading();
                showToast('✅ Filtres appliqués avec succès', 'success');
            })
            .catch(error => {
                hideLoading();
                showToast('❌ Erreur lors du chargement des données', 'error');
                debugError('Error:', error);
            });
        });

        // Auto-submit sur changement des filtres
        $('#semestre, #annee_universitaire_id, #include_all_statuses').on('change', function() {
            $('#filterForm').submit();
        });
    }

    // Initialize checkbox functionality
    function initializeCheckboxes() {
        // Select all checkbox
        $('#selectAll').on('change', function() {
            const isChecked = $(this).prop('checked');
            $('.student-select').prop('checked', isChecked);
            updateSelectedStudents();
        });

        // Individual checkboxes
        $('.student-select').on('change', function() {
            updateSelectedStudents();

            // Update "select all" checkbox
            const totalCheckboxes = $('.student-select').length;
            const checkedCheckboxes = $('.student-select:checked').length;
            $('#selectAll').prop('checked', totalCheckboxes === checkedCheckboxes);
        });
    }

    // Update selected students array and UI
    function updateSelectedStudents() {
        selectedStudents = [];
        $('.student-select:checked').each(function() {
            selectedStudents.push({
                id: $(this).val(),
                name: $(this).data('name'),
                matricule: $(this).data('matricule')
            });
        });

        $('#selected-count').text(selectedStudents.length);

        // Enable/disable action buttons
        const hasSelection = selectedStudents.length > 0;
        $('#btnMoyennes').prop('disabled', !hasSelection);
        $('#btnAbsences').prop('disabled', !hasSelection);

        // Professeurs and Matieres don't require student selection
        $('#btnProfesseurs').prop('disabled', false);
        $('#btnMatieres').prop('disabled', false);
    }

    // Reset student selection after save
    function resetStudentSelection() {
        // Vider le tableau des étudiants sélectionnés
        selectedStudents = [];

        // Décocher toutes les checkboxes étudiants
        $('.student-select').prop('checked', false);

        // Décocher la checkbox "sélectionner tout"
        $('#selectAll').prop('checked', false);

        // Mettre à jour le compteur
        $('#selected-count').text('0');

        // Désactiver les boutons d'action qui nécessitent une sélection
        $('#btnMoyennes').prop('disabled', true);
        $('#btnAbsences').prop('disabled', true);

        debugLog('✅ Sélection des étudiants réinitialisée');
    }

    // Show loading overlay
    function showLoading() {
        $('#loadingOverlay').addClass('active');
    }

    // Hide loading overlay
    function hideLoading() {
        $('#loadingOverlay').removeClass('active');
    }

    // Display toast notification
    function showToast(message, type = 'success') {
        const bgColor = type === 'success' ? 'bg-success' : 'bg-danger';
        const toast = $(`
            <div class="toast align-items-center text-white ${bgColor} border-0" role="alert" aria-live="assertive" aria-atomic="true" style="position: fixed; top: 20px; right: 20px; z-index: 9999;">
                <div class="d-flex">
                    <div class="toast-body">
                        ${message}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            </div>
        `);

        $('body').append(toast);
        const toastInstance = new bootstrap.Toast(toast[0]);
        toastInstance.show();

        // Remove from DOM after hiding
        toast.on('hidden.bs.toast', function() {
            $(this).remove();
        });
    }

    // Update mode card styles based on selection
    function updateModeCardStyles() {
        const selectedMode = $('input[name="editMode"]:checked').val();

        // Reset both cards to default state (gris transparent)
        $('#labelModeByMatiere').css({
            'background': 'transparent',
            'border-color': '#dee2e6',
            'box-shadow': '0 2px 8px rgba(0, 0, 0, 0.05)',
            'transform': 'none'
        });
        $('#labelModeByMatiere').find('h6').css('color', '#6c757d');
        $('#labelModeByMatiere').find('small').css('color', '#6c757d');
        $('#labelModeByMatiere').find('.d-flex > div').css({
            'background': 'linear-gradient(135deg, #6c757d, #495057)'
        });

        $('#labelModeByStudent').css({
            'background': 'transparent',
            'border-color': '#dee2e6',
            'box-shadow': '0 2px 8px rgba(0, 0, 0, 0.05)',
            'transform': 'none'
        });
        $('#labelModeByStudent').find('h6').css('color', '#6c757d');
        $('#labelModeByStudent').find('small').css('color', '#6c757d');
        $('#labelModeByStudent').find('.d-flex > div').css({
            'background': 'linear-gradient(135deg, #6c757d, #495057)'
        });

        // Apply active state to selected card (bleu avec fond bleu)
        if (selectedMode === 'matiere') {
            $('#labelModeByMatiere').css({
                'background': 'linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%)',
                'border-color': '#0d6efd',
                'box-shadow': '0 8px 20px rgba(13, 110, 253, 0.4)',
                'transform': 'translateY(-4px)'
            });
            $('#labelModeByMatiere').find('h6').css('color', 'white');
            $('#labelModeByMatiere').find('small').css('color', 'white');
            $('#labelModeByMatiere').find('.d-flex > div').css({
                'background': 'rgba(255, 255, 255, 0.2)'
            });
        } else {
            $('#labelModeByStudent').css({
                'background': 'linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%)',
                'border-color': '#0d6efd',
                'box-shadow': '0 8px 20px rgba(13, 110, 253, 0.4)',
                'transform': 'translateY(-4px)'
            });
            $('#labelModeByStudent').find('h6').css('color', 'white');
            $('#labelModeByStudent').find('small').css('color', 'white');
            $('#labelModeByStudent').find('.d-flex > div').css({
                'background': 'rgba(255, 255, 255, 0.2)'
            });
        }
    }

    // Modal opening functions
    function openMoyennesModal() {
        // Validation obligatoire du semestre
        if (!semestre || semestre === null || semestre === '') {
            showToast('⚠️ Veuillez sélectionner un semestre avant d\'éditer les moyennes', 'error');
            return;
        }

        if (selectedStudents.length === 0) {
            showToast('Veuillez sélectionner au moins un étudiant', 'error');
            return;
        }

        // Populate mode display
        $('#studentModeCount').text(selectedStudents.length);

        // Setup mode switching
        $('input[name="editMode"]').on('change', function() {
            updateModeCardStyles();

            if ($(this).val() === 'matiere') {
                $('#modeByMatiereContent').show();
                $('#modeByStudentContent').hide();
            } else {
                $('#modeByMatiereContent').hide();
                $('#modeByStudentContent').show();
                populateStudentAccordion();
            }
        });

        // Initialize mode card styles
        updateModeCardStyles();

        // Setup matiere selection
        $('#selectMatiere').on('change', function() {
            const matiereId = $(this).val();
            if (matiereId) {
                const matiereName = $(this).find('option:selected').data('name');
                const matiereCoeff = $(this).find('option:selected').data('coeff');

                $('#selectedMatiereName').text(matiereName);
                $('#selectedMatiereCoeff').text(matiereCoeff);
                $('#studentsGradesTable').show();

                populateGradesTable(matiereId);
            } else {
                $('#studentsGradesTable').hide();
            }
        });

        $('#modalEditMoyennes').modal('show');
    }

    function populateGradesTable(matiereId) {
        showLoading();

        // Fetch existing moyennes for selected students and matiere
        $.ajax({
            url: '{{ route("esbtp.resultats.get-moyennes") }}',
            method: 'GET',
            data: {
                classe_id: classeId,
                annee_universitaire_id: anneeUniversitaireId,
                semestre: semestre,
                matiere_id: matiereId,
                etudiant_ids: selectedStudents.map(s => s.id)
            },
            success: function(response) {
                const tbody = $('#gradesTableBody');
                tbody.empty();

                selectedStudents.forEach(student => {
                    const resultat = response.resultats && response.resultats.find ? response.resultats.find(r => r.etudiant_id == student.id) : null;
                    const moyenne = resultat ? resultat.moyenne : null;
                    const moyenneCalculee = resultat ? resultat.moyenne_calculee : null;
                    const source = resultat ? resultat.source : 'manuelle';

                    // Badge Auto/Manuel basé sur la source
                    let badgeHtml = '';
                    if (source === 'calculee' && moyenneCalculee !== null) {
                        badgeHtml = '<span class="badge bg-success bg-opacity-10 text-success" style="font-size: 0.7rem;"><i class="fas fa-calculator me-1"></i>Auto</span>';
                    } else {
                        badgeHtml = '<span class="badge bg-warning bg-opacity-10 text-warning" style="font-size: 0.7rem;"><i class="fas fa-edit me-1"></i>Manuel</span>';
                    }

                    // Affichage moyenne calculée
                    let moyenneCalculeeHtml = '';
                    if (moyenneCalculee !== null) {
                        const badgeClass = moyenneCalculee >= 10 ? 'bg-success' : 'bg-danger';
                        moyenneCalculeeHtml = `<span class="badge rounded-pill ${badgeClass} px-3 py-2">${parseFloat(moyenneCalculee).toFixed(2)}/20</span>`;
                    } else {
                        moyenneCalculeeHtml = '<span class="text-muted fst-italic"><i class="fas fa-minus"></i> Aucune évaluation</span>';
                    }

                    tbody.append(`
                        <tr>
                            <td><strong>${student.matricule}</strong></td>
                            <td>
                                <div>${student.name}</div>
                                ${badgeHtml}
                            </td>
                            <td class="text-center">
                                ${moyenneCalculeeHtml}
                            </td>
                            <td>
                                <input type="number" class="form-control" min="0" max="20" step="0.01"
                                       name="moyenne_${student.id}"
                                       data-student-id="${student.id}"
                                       data-matiere-id="${matiereId}"
                                       value="${moyenne ?? moyenneCalculee ?? ''}"
                                       placeholder="0.00">
                            </td>
                        </tr>
                    `);
                });

                hideLoading();
            },
            error: function() {
                hideLoading();
                showToast('Erreur lors du chargement des moyennes', 'error');
            }
        });
    }

    function populateStudentAccordion() {
        const accordion = $('#studentAccordion');
        accordion.empty();
        showLoading();

        const matieres = @json($matieres);
        const matiereIds = matieres.map(m => m.id);

        // Fetch all existing moyennes for selected students and all matières
        $.ajax({
            url: '{{ route("esbtp.resultats.get-moyennes") }}',
            method: 'GET',
            data: {
                classe_id: classeId,
                annee_universitaire_id: anneeUniversitaireId,
                semestre: semestre,
                matiere_ids: matiereIds,
                etudiant_ids: selectedStudents.map(s => s.id)
            },
            success: function(response) {
                selectedStudents.forEach((student, index) => {
                    let matieresHtml = '';

                    matieres.forEach((matiere, mIndex) => {
                        // Find existing resultat for this student and matiere
                        const resultat = response.resultats && response.resultats.find ? response.resultats.find(r =>
                            r.etudiant_id == student.id && r.matiere_id == matiere.id
                        ) : null;
                        const moyenne = resultat ? resultat.moyenne : '';

                        // Pas de champ 'type' en BDD - détecter via existence résultat
                        let badgeHtml = '';
                        const hasMoyenne = resultat && resultat.moyenne != null;
                        if (hasMoyenne) {
                            badgeHtml = '<span class="badge bg-success ms-2" style="font-size: 0.65rem;">Saisi</span>';
                        }

                        matieresHtml += `
                            <div class="row mb-3 align-items-center" style="
                                background: ${mIndex % 2 === 0 ? '#f8f9fa' : 'white'};
                                padding: 0.75rem;
                                border-radius: 8px;
                                border: 1px solid #e9ecef;
                            ">
                                <div class="col-md-5">
                                    <div class="d-flex align-items-center gap-2">
                                        <div style="
                                            width: 35px;
                                            height: 35px;
                                            border-radius: 50%;
                                            background: linear-gradient(135deg, #0d6efd, #0a58ca);
                                            display: flex;
                                            align-items: center;
                                            justify-content: center;
                                            color: white;
                                            font-weight: bold;
                                            font-size: 0.75rem;
                                        ">
                                            <i class="fas fa-book"></i>
                                        </div>
                                        <div>
                                            <div class="fw-bold" style="font-size: 0.9rem; color: #2d3748;">
                                                ${matiere.name} ${badgeHtml}
                                            </div>
                                            <div class="d-flex align-items-center gap-2">
                                                <small class="text-muted">Coeff:</small>
                                                <input type="number" 
                                                       class="form-control form-control-sm coeff-input" 
                                                       style="width: 60px; font-size: 0.8rem;"
                                                       min="0" 
                                                       max="20" 
                                                       step="0.5" 
                                                       data-student-id="${student.id}"
                                                       data-matiere-id="${matiere.id}"
                                                       data-original-coefficient="${matiere.pivot.coefficient ?? 1}"
                                                       value="${matiere.pivot.coefficient ?? 1}"
                                                       onchange="handleCoefficientChange(this)">
                                                <button type="button" 
                                                        class="btn btn-sm btn-outline-secondary sync-single-coeff"
                                                        title="Synchroniser avec la configuration"
                                                        data-student-id="${student.id}"
                                                        data-matiere-id="${matiere.id}"
                                                        onclick="syncSingleCoefficient(this)">
                                                    <i class="fas fa-sync" style="font-size: 0.7rem;"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-7">
                                    <div class="input-group">
                                        <span class="input-group-text" style="background: linear-gradient(135deg, #f8f9fa, #e9ecef); border: 2px solid ${hasMoyenne ? '#198754' : '#dee2e6'}; border-right: none;">
                                            <i class="fas fa-chart-line" style="color: ${hasMoyenne ? '#198754' : '#0d6efd'};"></i>
                                        </span>
                                        <input type="number" class="form-control" min="0" max="20" step="0.01"
                                               name="student_${student.id}_matiere_${matiere.id}"
                                               data-student-id="${student.id}"
                                               data-matiere-id="${matiere.id}"
                                               value="${moyenne}"
                                               placeholder="0.00"
                                               style="font-weight: 600; color: #495057; border: 2px solid ${hasMoyenne ? '#198754' : '#dee2e6'}; border-left: none; border-right: none;">
                                        <span class="input-group-text" style="background: linear-gradient(135deg, #f8f9fa, #e9ecef); border: 2px solid ${hasMoyenne ? '#198754' : '#dee2e6'}; border-left: none;">/ 20</span>
                                    </div>
                                </div>
                            </div>
                        `;
                    });

                    accordion.append(`
                        <div class="accordion-item" style="
                            border: 2px solid #e3f2fd;
                            border-radius: 12px;
                            margin-bottom: 1rem;
                            overflow: hidden;
                            box-shadow: 0 2px 8px rgba(13, 110, 253, 0.1);
                        ">
                            <h2 class="accordion-header" id="heading${index}">
                                <button class="accordion-button ${index > 0 ? 'collapsed' : ''}" type="button" data-bs-toggle="collapse" data-bs-target="#collapse${index}"
                                        style="
                                            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
                                            color: #0d6efd;
                                            font-weight: 600;
                                            font-size: 1rem;
                                            padding: 1.25rem;
                                            border: none;
                                        ">
                                    <div class="d-flex align-items-center gap-3 w-100">
                                        <div style="
                                            width: 45px;
                                            height: 45px;
                                            border-radius: 50%;
                                            background: linear-gradient(135deg, #0d6efd, #0a58ca);
                                            display: flex;
                                            align-items: center;
                                            justify-content: center;
                                            color: white;
                                            font-size: 1.25rem;
                                        ">
                                            <i class="fas fa-user-graduate"></i>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div>${student.name}</div>
                                            <small style="color: #6c757d; font-weight: 400;">Matricule: ${student.matricule}</small>
                                        </div>
                                    </div>
                                </button>
                            </h2>
                            <div id="collapse${index}" class="accordion-collapse collapse ${index === 0 ? 'show' : ''}" data-bs-parent="#studentAccordion">
                                <div class="accordion-body" style="padding: 1.5rem; background: white;">
                                    ${matieresHtml}
                                </div>
                            </div>
                        </div>
                    `);
                });

                hideLoading();
            },
            error: function() {
                hideLoading();
                showToast('Erreur lors du chargement des moyennes', 'error');
            }
        });
    }

    function openProfesseursModal() {
        // Validation obligatoire du semestre
        if (!semestre || semestre === null || semestre === '') {
            showToast('⚠️ Veuillez sélectionner un semestre avant d\'assigner les professeurs', 'error');
            return;
        }

        $('#modalEditProfesseurs').modal('show');
    }

    function openAbsencesModal() {
        // Validation obligatoire du semestre
        if (!semestre || semestre === null || semestre === '') {
            showToast('⚠️ Veuillez sélectionner un semestre avant d\'éditer les absences', 'error');
            return;
        }

        if (selectedStudents.length === 0) {
            showToast('Veuillez sélectionner au moins un étudiant', 'error');
            return;
        }

        $('#absencesStudentCount').text(selectedStudents.length);
        showLoading();

        // Fetch existing absences for selected students
        $.ajax({
            url: '{{ route("esbtp.bulletins.edit-absences") }}',
            method: 'GET',
            data: {
                classe_id: classeId,
                annee_universitaire_id: anneeUniversitaireId,
                semestre: semestre,
                etudiant_ids: selectedStudents.map(s => s.id)
            },
            success: function(response) {
                const tbody = $('#absencesTableBody');
                tbody.empty();

                selectedStudents.forEach(student => {
                    const bulletin = response.bulletins && response.bulletins.find ? response.bulletins.find(b => b.etudiant_id == student.id) : null;
                    const justifiees = bulletin && bulletin.absences_justifiees !== null ? bulletin.absences_justifiees : '';
                    const nonJustifiees = bulletin && bulletin.absences_non_justifiees !== null ? bulletin.absences_non_justifiees : '';

                    tbody.append(`
                        <tr>
                            <td><strong>${student.matricule}</strong></td>
                            <td>${student.name}</td>
                            <td>
                                <input type="number" class="form-control" min="0" step="0.5"
                                       name="absences_justifiees_${student.id}"
                                       data-student-id="${student.id}"
                                       value="${justifiees}"
                                       placeholder="0">
                            </td>
                            <td>
                                <input type="number" class="form-control" min="0" step="0.5"
                                       name="absences_non_justifiees_${student.id}"
                                       data-student-id="${student.id}"
                                       value="${nonJustifiees}"
                                       placeholder="0">
                            </td>
                        </tr>
                    `);
                });

                hideLoading();
                $('#modalEditAbsences').modal('show');
            },
            error: function(xhr, status, error) {
                hideLoading();
                debugError('Erreur AJAX getAbsences:', {
                    status: xhr.status,
                    statusText: xhr.statusText,
                    responseText: xhr.responseText,
                    error: error
                });

                const errorMessage = xhr.responseJSON?.message || xhr.responseText || 'Erreur lors du chargement des absences';
                showToast(errorMessage, 'error');
            }
        });
    }

    function openMatieresModal() {
        $('#modalEditMatieres').modal('show');

        // Setup coefficient calculation
        $('input[name^="coeff_"]').on('input', function() {
            let total = 0;
            $('input[name^="coeff_"]').each(function() {
                total += parseFloat($(this).val()) || 0;
            });
            $('#totalCoefficient').text(total.toFixed(1));
        });

        // Setup type enseignement stats calculation
        function updateTypeEnseignementStats() {
            const generalCount = $('.matiere-type-radio[value="general"]:checked').length;
            const techniqueCount = $('.matiere-type-radio[value="technique"]:checked').length;
            const excludedCount = $('.matiere-type-radio[value="none"]:checked').length;

            $('#generalCount').text(generalCount);
            $('#techniqueCount').text(techniqueCount);
            $('#excludedCount').text(excludedCount);
        }

        // Update stats on load
        updateTypeEnseignementStats();

        // Update stats on change
        $('.matiere-type-radio').on('change', function() {
            updateTypeEnseignementStats();
        });

        // Boutons d'action rapide
        $('#btnToutesGenerales').on('click', function() {
            $('.matiere-type-radio[value="general"]').prop('checked', true);
            updateTypeEnseignementStats();
            showToast('Toutes les matières définies comme générales', 'success');
        });

        $('#btnToutesTechniques').on('click', function() {
            $('.matiere-type-radio[value="technique"]').prop('checked', true);
            updateTypeEnseignementStats();
            showToast('Toutes les matières définies comme techniques', 'success');
        });

        $('#btnAucuneType').on('click', function() {
            $('.matiere-type-radio[value="none"]').prop('checked', true);
            updateTypeEnseignementStats();
            showToast('Aucune matière sélectionnée', 'warning');
        });
    }

    // Refresh page content with AJAX (pattern CLAUDE.md)
    function refreshPageContent(affectedStudentIds = [], shouldResetSelection = true) {
        showLoading();

        const formData = $('#filterForm').serialize();
        const url = $('#filterForm').attr('action') + '?' + formData;

        fetch(url, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => response.text())
        .then(html => {
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');

            // Mettre à jour les KPIs
            const newKpis = doc.querySelector('.kpi-grid');
            if (newKpis) {
                document.querySelector('.kpi-grid').innerHTML = newKpis.innerHTML;
            }

            // Mettre à jour la table des étudiants
            const newTable = doc.querySelector('.main-card.mb-4:last-of-type .main-card-body');
            if (newTable) {
                document.querySelector('.main-card.mb-4:last-of-type .main-card-body').innerHTML = newTable.innerHTML;

                // Rebind events après mise à jour du DOM
                initializeCheckboxes();

                // Animation "travelling light" sur les lignes modifiées
                if (affectedStudentIds.length > 0) {
                    affectedStudentIds.forEach(studentId => {
                        const row = $(`input.student-select[value="${studentId}"]`).closest('tr');
                        if (row.length > 0) {
                            triggerRowHighlight(row);
                        }
                    });
                }

                // Réinitialiser la sélection après le refresh si demandé
                if (shouldResetSelection) {
                    setTimeout(() => {
                        resetStudentSelection();
                    }, 100); // Petit délai pour s'assurer que le DOM est bien mis à jour
                }
            }

            hideLoading();
        })
        .catch(error => {
            hideLoading();
            debugError('Error refreshing content:', error);
        });
    }

    // Animation "travelling light" pour highlighter une ligne (pattern CLAUDE.md)
    function triggerRowHighlight(row) {
        // Ajouter l'animation
        row.css({
            'position': 'relative',
            'overflow': 'hidden'
        });

        // Créer l'élément de lumière qui traverse
        const light = $('<div></div>').css({
            'position': 'absolute',
            'top': 0,
            'left': '-100%',
            'width': '100%',
            'height': '100%',
            'background': 'linear-gradient(90deg, transparent, rgba(13, 110, 253, 0.3), transparent)',
            'z-index': 1,
            'pointer-events': 'none'
        });

        row.append(light);

        // Animation de traversée
        light.animate({
            left: '100%'
        }, 1500, function() {
            $(this).remove();
        });

        // Flash de fond
        const originalBg = row.css('background-color');
        row.css('background-color', 'rgba(13, 110, 253, 0.1)');
        setTimeout(() => {
            row.css('background-color', originalBg);
        }, 1500);
    }

    // Save functions
    function saveMoyennes() {
        // IMPORTANT: Vérifier que le semestre est sélectionné
        if (!semestre || semestre === null) {
            showToast('⚠️ Veuillez d\'abord sélectionner un semestre dans les filtres en haut de la page avant d\'éditer les moyennes. Cela évite toute confusion sur quelle période vous modifiez.', 'error');
            return;
        }

        showLoading();

        const mode = $('input[name="editMode"]:checked').val();
        const moyennes = [];

        if (mode === 'matiere') {
            const matiereId = $('#selectMatiere').val();
            if (!matiereId) {
                hideLoading();
                showToast('Veuillez sélectionner une matière', 'error');
                return;
            }

            $('input[name^="moyenne_"]').each(function() {
                const value = $(this).val();
                if (value) {
                    moyennes.push({
                        etudiant_id: $(this).data('student-id'),
                        matiere_id: $(this).data('matiere-id'),
                        moyenne: parseFloat(value),
                        coefficient: 1
                    });
                }
            });
        } else {
            $('input[name^="student_"]').each(function() {
                const value = $(this).val();
                if (value) {
                    moyennes.push({
                        etudiant_id: $(this).data('student-id'),
                        matiere_id: $(this).data('matiere-id'),
                        moyenne: parseFloat(value),
                        coefficient: 1
                    });
                }
            });
        }

        if (moyennes.length === 0) {
            hideLoading();
            showToast('Aucune moyenne à enregistrer', 'error');
            return;
        }

        $.ajax({
            url: '{{ url("/esbtp-special/resultats/bulk-update-moyennes") }}',
            method: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                classe_id: classeId,
                annee_universitaire_id: anneeUniversitaireId,
                semestre: semestre,
                moyennes: moyennes
            },
            success: function(response) {
                hideLoading();
                $('#modalEditMoyennes').modal('hide');
                showToast(response.message || 'Moyennes enregistrées avec succès', 'success');

                // Refresh AJAX partiel au lieu de recharger toute la page
                refreshPageContent(moyennes.map(m => m.etudiant_id));
            },
            error: function(xhr) {
                hideLoading();
                const message = xhr.responseJSON?.message || 'Erreur lors de l\'enregistrement';
                showToast(message, 'error');
            }
        });
    }

    function saveProfesseurs() {
        showLoading();

        const professeurs = [];
        $('select[name^="professeur_"]').each(function() {
            const matiereId = $(this).data('matiere-id');
            const enseignantId = $(this).val();
            if (enseignantId) {
                professeurs.push({
                    matiere_id: matiereId,
                    enseignant_id: enseignantId
                });
            }
        });

        if (professeurs.length === 0) {
            hideLoading();
            showToast('Veuillez assigner au moins un enseignant', 'error');
            return;
        }

        $.ajax({
            url: '{{ url("/esbtp-special/resultats/bulk-update-professeurs") }}',
            method: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                classe_id: classeId,
                annee_universitaire_id: anneeUniversitaireId,
                periode: 'semestre' + semestre,  // Backend attend 'semestre1' ou 'semestre2'
                professeurs: professeurs
            },
            success: function(response) {
                hideLoading();
                $('#modalEditProfesseurs').modal('hide');
                showToast(response.message || 'Professeurs assignés avec succès', 'success');

                // Refresh AJAX partiel - NE PAS réinitialiser la sélection (pas basé sur étudiants)
                refreshPageContent([], false);
            },
            error: function(xhr) {
                hideLoading();
                const message = xhr.responseJSON?.message || 'Erreur lors de l\'assignation';
                showToast(message, 'error');
            }
        });
    }

    function saveAbsences() {
        showLoading();

        const absences = [];
        selectedStudents.forEach(student => {
            const justifiees = $(`input[name="absences_justifiees_${student.id}"]`).val();
            const nonJustifiees = $(`input[name="absences_non_justifiees_${student.id}"]`).val();

            if (justifiees || nonJustifiees) {
                absences.push({
                    etudiant_id: student.id,
                    absences_justifiees: parseFloat(justifiees) || 0,
                    absences_non_justifiees: parseFloat(nonJustifiees) || 0
                });
            }
        });

        if (absences.length === 0) {
            hideLoading();
            showToast('Aucune absence à enregistrer', 'error');
            return;
        }

        $.ajax({
            url: '{{ route("esbtp.bulletins.save-absences") }}',
            method: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                classe_id: classeId,
                annee_universitaire_id: anneeUniversitaireId,
                semestre: semestre,
                absences: absences
            },
            success: function(response) {
                hideLoading();
                $('#modalEditAbsences').modal('hide');
                showToast(response.message || 'Absences enregistrées avec succès', 'success');

                // Refresh AJAX partiel avec animation sur lignes modifiées
                refreshPageContent(absences.map(a => a.etudiant_id));
            },
            error: function(xhr) {
                hideLoading();
                const message = xhr.responseJSON?.message || 'Erreur lors de l\'enregistrement';
                showToast(message, 'error');
            }
        });
    }

    function saveMatieres() {
        showLoading();

        const coefficients = {};
        $('input[name^="coeff_"]').each(function() {
            const matiereId = $(this).data('matiere-id');
            const coefficient = parseFloat($(this).val());
            if (coefficient >= 0) {
                coefficients[matiereId] = coefficient;
            }
        });

        // Collecter les types d'enseignement
        const matiereTypes = {};
        $('.matiere-type-radio:checked').each(function() {
            const matiereId = $(this).data('matiere-id');
            const type = $(this).val();
            if (type && type !== 'none') {
                matiereTypes[matiereId] = type;
            }
        });

        if (Object.keys(coefficients).length === 0 && Object.keys(matiereTypes).length === 0) {
            hideLoading();
            showToast('Aucune modification à enregistrer', 'error');
            return;
        }

        $.ajax({
            url: '{{ url("/esbtp-special/resultats/bulk-update-matieres-config") }}',
            method: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                classe_id: classeId,
                annee_universitaire_id: anneeUniversitaireId,
                semestre: semestre,
                coefficients: coefficients,
                matiere_types: matiereTypes
            },
            success: function(response) {
                hideLoading();
                $('#modalEditMatieres').modal('hide');
                showToast(response.message || 'Configuration des matières mise à jour avec succès', 'success');

                // Refresh AJAX partiel - NE PAS réinitialiser la sélection (pas basé sur étudiants)
                refreshPageContent([], false);
            },
            error: function(xhr) {
                hideLoading();
                const message = xhr.responseJSON?.message || 'Erreur lors de la mise à jour';
                showToast(message, 'error');
            }
        });
    }

    // === GESTION DES COEFFICIENTS INDIVIDUELS (MODE PAR ÉTUDIANT) ===
    
    // Stocker les coefficients modifiés
    const modifiedCoefficients = {};
    
    // Fonction pour gérer le changement de coefficient
    function handleCoefficientChange(input) {
        const studentId = $(input).data('student-id');
        const matiereId = $(input).data('matiere-id');
        const newCoefficient = parseFloat($(input).val());
        const originalCoefficient = parseFloat($(input).data('original-coefficient'));
        
        const key = `${studentId}_${matiereId}`;
        
        if (newCoefficient !== originalCoefficient) {
            modifiedCoefficients[key] = newCoefficient;
            $(input).addClass('is-warning').removeClass('is-normal');
            $(input).next('.sync-single-coeff').addClass('btn-warning').removeClass('btn-outline-secondary');
        } else {
            delete modifiedCoefficients[key];
            $(input).removeClass('is-warning').addClass('is-normal');
            $(input).next('.sync-single-coeff').removeClass('btn-warning').addClass('btn-outline-secondary');
        }
    }
    
    // Fonction pour synchroniser un coefficient avec la configuration
    function syncSingleCoefficient(button) {
        const $button = $(button);
        const studentId = $button.data('student-id');
        const matiereId = $button.data('matiere-id');
        const $input = $button.prev('.coeff-input');
        
        // Animation du bouton
        $button.html('<i class="fas fa-spinner fa-spin"></i>').prop('disabled', true);
        
        // Appel AJAX pour récupérer le coefficient configuré
        $.ajax({
            url: '{{ url("/esbtp-special/resultats/get-matiere-coefficient") }}',
            method: 'GET',
            data: {
                matiere_id: matiereId,
                classe_id: classeId
            },
            success: function(response) {
                if (response.success) {
                    $input.val(response.coefficient);
                    $input.data('original-coefficient', response.coefficient);
                    
                    // Feedback visuel
                    $button.html('<i class="fas fa-check text-success"></i>');
                    setTimeout(() => {
                        $button.html('<i class="fas fa-sync"></i>').prop('disabled', false);
                        $button.removeClass('btn-warning').addClass('btn-outline-secondary');
                    }, 1500);
                    
                    // Retirer des modifications
                    const key = `${studentId}_${matiereId}`;
                    delete modifiedCoefficients[key];
                    $input.removeClass('is-warning').addClass('is-normal');
                    
                    showToast(`Coefficient synchronisé: ${response.coefficient}`, 'success');
                } else {
                    $button.html('<i class="fas fa-exclamation-triangle text-warning"></i>');
                    setTimeout(() => {
                        $button.html('<i class="fas fa-sync"></i>').prop('disabled', false);
                    }, 1500);
                    showToast('Erreur: ' + response.message, 'warning');
                }
            },
            error: function(xhr) {
                const message = xhr.responseJSON?.message || 'Erreur réseau';
                $button.html('<i class="fas fa-times text-danger"></i>');
                setTimeout(() => {
                    $button.html('<i class="fas fa-sync"></i>').prop('disabled', false);
                }, 1500);
                showToast('Erreur: ' + message, 'error');
            }
        });
    }
    
    // Modifier la fonction saveStudents() pour inclure les coefficients
    const originalSaveStudents = saveStudents;
    saveStudents = function() {
        // Appeler la fonction originale
        originalSaveStudents.apply(this, arguments);
        
        // Si des coefficients ont été modifiés, les sauvegarder
        if (Object.keys(modifiedCoefficients).length > 0) {
            $.ajax({
                url: '{{ url("/esbtp-special/resultats/bulk-update-coefficients") }}',
                method: 'POST',
                data: {
                    _token: '{{ csrf_token() }}',
                    classe_id: classeId,
                    coefficients: Object.keys(modifiedCoefficients).reduce((acc, key) => {
                        const [studentId, matiereId] = key.split('_');
                        // Pour l'instant, on utilise le même coefficient pour tous les étudiants
                        // À améliorer: gestion individuelle par étudiant si nécessaire
                        acc[matiereId] = modifiedCoefficients[key];
                        return acc;
                    }, {})
                },
                success: function(response) {
                    showToast(response.message, 'success');
                    // Vider le cache des modifications
                    Object.keys(modifiedCoefficients).forEach(key => delete modifiedCoefficients[key]);
                },
                error: function(xhr) {
                    const message = xhr.responseJSON?.message || 'Erreur lors de la mise à jour des coefficients';
                    showToast(message, 'error');
                }
            });
        }
    };
</script>
@endpush
