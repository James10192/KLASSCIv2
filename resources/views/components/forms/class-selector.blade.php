<!-- resources/views/components/forms/class-selector.blade.php -->

<div class="form-group">
    <label for="classe_display">Classe <span class="text-danger">*</span></label>
    <div class="km-class-trigger">
        <input type="hidden" id="classe_id" name="classe_id" value="{{ old('classe_id') }}">
        <input type="text" id="classe_display" name="classe_display" class="form-control @error('classe_id') is-invalid @enderror" value="{{ old('classe_display') }}" readonly placeholder="Aucune classe sélectionnée">
        <button class="btn btn-primary" type="button" id="selectClasseBtn" 
                data-bs-toggle="modal" data-bs-target="#classeSelectorModal" 
                >
            <i class="fas fa-search"></i> Sélectionner
        </button>
    </div>
    <div id="available-places-info" class="mt-2" role="status" aria-live="polite" aria-atomic="true"></div>
    @error('classe_id')
    <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>

@include('components.partials.modal-premium-select-template')

<!-- Modal de confirmation de transfert -->
<div class="modal fade km-modal km-sheet" id="transfertConfirmationModal" tabindex="-1" aria-labelledby="transfertConfirmationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header km-header">
                <div class="km-heading"><span class="km-icon" aria-hidden="true"><i class="fas fa-exchange-alt"></i></span><div>
                    <h5 class="modal-title" id="transfertConfirmationModalLabel">Transfert d’établissement</h5>
                    <p class="km-subtitle">Précisez le parcours de l’étudiant</p>
                </div></div>
                <button type="button" class="km-close" data-bs-dismiss="modal" aria-label="Fermer"><i class="fas fa-times" aria-hidden="true"></i></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    Vous avez sélectionné une classe de <strong id="transfert-niveau-nom"></strong>.
                </div>
                <p class="mb-3">L'étudiant vient-il d'un <strong>transfert d'un autre établissement</strong> ?</p>

                <!-- Options de transfert -->
                <div class="form-check mb-2">
                    <input class="form-check-input" type="radio" name="est_transfert_choice" id="transfert_oui" value="oui">
                    <label class="form-check-label" for="transfert_oui">
                        <strong>Oui</strong>, c'est un transfert d'un autre établissement
                    </label>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="radio" name="est_transfert_choice" id="transfert_non" value="non" checked>
                    <label class="form-check-label" for="transfert_non">
                        <strong>Non</strong>, l'étudiant était déjà inscrit ici l'année dernière
                    </label>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="radio" name="est_transfert_choice" id="transfert_inconnu" value="inconnu">
                    <label class="form-check-label" for="transfert_inconnu">
                        <strong>Je ne sais pas</strong> (à préciser plus tard)
                    </label>
                </div>

                <!-- Champ établissement d'origine (visible si "Oui") -->
                <div id="etablissement-origine-container" style="display: none;">
                    <label for="etablissement_origine_input" class="form-label">
                        Nom de l'établissement d'origine <small class="text-muted">(optionnel)</small>
                    </label>
                    <input type="text" class="form-control" id="etablissement_origine_input" placeholder="Ex: Lycée Technique d'Abidjan">
                    <small class="text-muted">Vous pourrez modifier cette information plus tard si nécessaire.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="button" class="btn btn-primary" id="confirmer-transfert-btn">
                    <i class="fas fa-check me-1"></i>Confirmer
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Champs cachés pour stocker les infos de transfert -->
<input type="hidden" id="est_transfert" name="est_transfert" value="0">
<input type="hidden" id="etablissement_origine" name="etablissement_origine" value="">

<!-- Modal -->
<div class="modal fade km-modal km-fullscreen" id="classeSelectorModal" tabindex="-1" aria-labelledby="classeSelectorModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header km-header">
                <div class="km-heading"><span class="km-icon" aria-hidden="true"><i class="fas fa-chalkboard"></i></span><div>
                    <h5 class="modal-title" id="classeSelectorModalLabel">Sélectionner une classe</h5>
                    <p class="km-subtitle">Recherchez une classe et vérifiez les places disponibles.</p>
                </div></div>
                <button type="button" class="km-close" data-bs-dismiss="modal" aria-label="Fermer"><i class="fas fa-times" aria-hidden="true"></i></button>
            </div>
            <div class="modal-body">
                <!-- Filtres pour la recherche de classe -->
                <div class="row g-2 mb-3 km-class-filters">
                    <div class="col-md-6">
                        <label for="classe_search_filter">Filtrer par :</label>
                        <select class="form-control" id="classe_search_filter">
                            <option value="all">Toutes les classes</option>
                            <option value="nom">Nom de la classe</option>
                            <option value="filiere">Filière</option>
                            <option value="niveau">Niveau</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="classe_search_query">Rechercher :</label>
                        <input type="text" class="form-control" id="classe_search_query" placeholder="Nom de la classe, filière, niveau...">
                    </div>
                </div>
                <!-- Tableau pour afficher les classes -->
                <div id="km-classes-status" class="km-list-status" role="status" aria-live="polite"></div>
                <div id="km-class-mobile" class="km-class-mobile" hidden></div>
                <div class="table-responsive km-class-desktop">
                    <table class="table table-hover km-class-table">
                        <thead>
                            <tr>
                                <th class="sortable" data-column="name" style="cursor: pointer;">
                                    Classe <i class="fas fa-sort text-muted"></i>
                                </th>
                                <th class="sortable" data-column="filiere" style="cursor: pointer;">
                                    Filière <i class="fas fa-sort text-muted"></i>
                                </th>
                                <th class="sortable" data-column="niveau" style="cursor: pointer;">
                                    Niveau <i class="fas fa-sort text-muted"></i>
                                </th>
                                <th>Places</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="classes-table-body">
                            <!-- Les classes seront chargées ici par AJAX -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/adaptive-modal.css') }}?v={{ @filemtime(public_path('css/adaptive-modal.css')) ?: '1' }}">
    @endpush
@endonce

<script>
    // Les places se comptent sur l'année choisie dans le formulaire, quand il en a une.
    function anneeDesPlaces() {
        const champ = document.getElementById('annee_universitaire_id');
        return champ && champ.value ? champ.value : '';
    }

    // Vérifier les places disponibles (debounced, seuils Vert/Jaune/Orange/Rouge)
    let fetchPlacesTimer = null;
    let lastFetchedClasseId = null;
    let placesRequest = null;
    let placesVersion = 0;
    function fetchAvailablePlaces(classeId, targetDiv) {
        if (!classeId || !targetDiv) return;
        clearTimeout(fetchPlacesTimer);
        placesRequest?.abort();
        const version = ++placesVersion;
        fetchPlacesTimer = setTimeout(() => {
            const annee = anneeDesPlaces();
            lastFetchedClasseId = classeId + '|' + annee;
            const controller = new AbortController();
            placesRequest = controller;
            fetch(`/esbtp/classes/${classeId}/available-places` + (annee ? `?annee_universitaire_id=${encodeURIComponent(annee)}` : ''), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: controller.signal
            })
                .then(response => {
                    if (!response.ok) throw new Error(`HTTP ${response.status}`);
                    return response.json();
                })
                .then(data => {
                    // Ignorer une réponse obsolète si l'utilisateur a re-sélectionné une autre classe
                    if (controller.signal.aborted || version !== placesVersion || classeId + '|' + annee !== lastFetchedClasseId || String(document.getElementById('classe_id')?.value) !== String(classeId) || anneeDesPlaces() !== annee) return;
                    debugLog('Places disponibles:', data);
                    if (data.available_places === undefined) {
                        targetDiv.innerHTML = `<div class="alert alert-warning p-2 mt-2 mb-0" role="alert"><i class="fas fa-exclamation-circle me-1"></i>Réponse invalide du serveur.</div>`;
                        toggleSubmitButton(true);
                        return;
                    }
                    const available = Number(data.available_places) || 0;
                    const capacity = Number(data.capacity) || 0;
                    const ratio = capacity > 0 ? available / capacity : 0;

                    let alertClass, message;
                    if (available <= 0) {
                        alertClass = 'alert-danger';
                        message = `<i class="fas fa-times-circle me-1"></i><strong>Classe complète.</strong> Aucune place disponible (${capacity}/${capacity}). Veuillez choisir une autre classe.`;
                    } else if (ratio < 0.10) {
                        alertClass = 'alert-danger';
                        message = `<i class="fas fa-exclamation-triangle me-1"></i><strong>Places très limitées :</strong> ${available} / ${capacity} restantes.`;
                    } else if (ratio < 0.30) {
                        alertClass = 'alert-warning';
                        message = `<i class="fas fa-exclamation-circle me-1"></i>Places bientôt épuisées : <strong>${available}</strong> / ${capacity} restantes.`;
                    } else {
                        alertClass = 'alert-success';
                        message = `<i class="fas fa-chair me-1"></i>Places disponibles : <strong>${available}</strong> / ${capacity}`;
                    }

                    targetDiv.innerHTML = `<div class="alert ${alertClass} p-2 mt-2 mb-0" role="alert">${message}</div>`;
                    toggleSubmitButton(available > 0);
                })
                .catch(error => {
                    if (controller.signal.aborted || version !== placesVersion || classeId + '|' + annee !== lastFetchedClasseId || String(document.getElementById('classe_id')?.value) !== String(classeId) || anneeDesPlaces() !== annee) return;
                    debugError('Erreur de vérification des places:', error);
                    targetDiv.innerHTML = `<div class="alert alert-warning p-2 mt-2 mb-0" role="alert"><i class="fas fa-exclamation-circle me-1"></i>Impossible de vérifier les places disponibles. La soumission sera revalidée côté serveur.</div>`;
                    toggleSubmitButton(true);
                });
        }, 250);
    }

    // Bloquer/débloquer le bouton submit du formulaire
    function toggleSubmitButton(enabled) {
        const form = document.getElementById('classe_id')?.form;
        const submitBtn = form?.querySelector('button[type="submit"], input[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = !enabled;
            submitBtn.setAttribute('aria-disabled', String(!enabled));
            submitBtn.title = enabled ? '' : 'Classe complète — veuillez choisir une autre classe';
        }
    }

    let selectionVersion = 0;
    let transferVersion = null;
    function selectClasse(classeId, classeName) {
        const version = ++selectionVersion;
        transferVersion = null;
        clearTimeout(fetchPlacesTimer);
        placesRequest?.abort();
        ++placesVersion;
        debugLog(`Classe sélectionnée : ${classeName} (ID: ${classeId})`);
        document.getElementById('classe_id').value = classeId;
        document.getElementById('classe_display').value = classeName;
        try {
            sessionStorage.setItem('inscription_classe_id', String(classeId));
            sessionStorage.setItem('inscription_classe_label', classeName);
        } catch (e) {
            debugWarn('SessionStorage indisponible pour classe sélectionnée');
        }

        // Fermer le modal de sélection
        const selector = document.getElementById('classeSelectorModal');
        const modal = bootstrap.Modal.getInstance(selector);
        const selectorHidden = modal && selector.classList.contains('show')
            ? new Promise(resolve => selector.addEventListener('hidden.bs.modal', resolve, {once:true}))
            : Promise.resolve();
        if (modal) modal.hide();

        // Mettre à jour l'UI — spinner puis check places
        const placesInfo = document.getElementById('available-places-info');
        if (placesInfo) {
            placesInfo.innerHTML = '<div class="alert alert-light p-2 mt-2 mb-0" role="status"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Vérification des places disponibles...</div>';
            // Le change canonique ci-dessous déclenche le contrôle une seule fois.
        }

        // Vérifier si la classe nécessite confirmation de transfert (2e année ou plus)
        fetch(`/esbtp/inscriptions/check-transfert/${classeId}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(r => r.json())
            .then(data => {
                if (version !== selectionVersion) return;
                debugLog('Vérification transfert:', data);
                if (data.success && data.necessite_confirmation) {
                    document.getElementById('transfert-niveau-nom').textContent = data.niveau_nom || data.niveau_code;
                    const transfertModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('transfertConfirmationModal'));
                    selectorHidden.then(() => {
                        if (version === selectionVersion) {
                            transferVersion = version;
                            transfertModal.show();
                        }
                    });
                } else {
                    triggerClasseChangeEvent(version);
                }
            })
            .catch(error => {
                if (version !== selectionVersion) return;
                debugError('Erreur vérification transfert:', error);
                triggerClasseChangeEvent(version);
            });
    }

    document.addEventListener('DOMContentLoaded', function () {
        const classeField = document.getElementById('classe_id');
        const availablePlacesDiv = document.getElementById('available-places-info');

        // Changer d'année recompte les places de la classe déjà choisie.
        const anneeField = document.getElementById('annee_universitaire_id');
        if (anneeField && classeField) {
            anneeField.addEventListener('change', function () {
                if (classeField.value && availablePlacesDiv) fetchAvailablePlaces(classeField.value, availablePlacesDiv);
            });
        }

        if (classeField) {
            classeField.addEventListener('change', function() {
                const classeId = this.value;
                if (classeId && availablePlacesDiv) {
                    fetchAvailablePlaces(classeId, availablePlacesDiv);
                } else if (availablePlacesDiv) {
                    availablePlacesDiv.innerHTML = '';
                    toggleSubmitButton(true);
                }
            });
        }
    });

    // Variables globales pour la gestion des classes
    let allClasses = [];
    let currentSort = { column: null, direction: 'asc' };

    let classListRequest = null;
    let classListLoading = false;

    async function loadClasses() {
        if (classListRequest) classListRequest.abort();
        const request = new AbortController();
        classListRequest = request;
        classListLoading = true;
        const status = document.getElementById('km-classes-status');
        status.textContent = 'Chargement des classes…';
        document.getElementById('classes-table-body').replaceChildren();
        document.getElementById('km-class-mobile').replaceChildren();
        const anneePlaces = anneeDesPlaces();
        try {
            const response = await fetch('/esbtp/inscriptions/getClasses' + (anneePlaces ? '?annee_places=' + encodeURIComponent(anneePlaces) : ''), {
                signal: request.signal, headers: {Accept: 'application/json'}
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const classes = await response.json();
            if (classListRequest !== request) return;
            allClasses = classes;
            classListLoading = false;
            filterClasses();
        } catch (error) {
            if (request.signal.aborted || classListRequest !== request) return;
            allClasses = [];
            classListLoading = false;
            status.textContent = 'Impossible de charger les classes. ';
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.className = 'btn btn-outline-primary btn-sm';
            retry.textContent = 'Réessayer';
            retry.addEventListener('click', loadClasses, {once: true});
            status.append(retry);
        }
    }

    function displayClasses(classes) {
        if (classListLoading) return;
        const tableBody = document.getElementById('classes-table-body');
        const mobileList = document.getElementById('km-class-mobile');
        const mobile = window.matchMedia('(max-width: 767.98px)').matches;
        tableBody.replaceChildren();
        mobileList.replaceChildren();
        mobileList.hidden = !mobile;
        document.getElementById('km-classes-status').textContent = classes.length ? classes.length + ' classe(s)' : 'Aucune classe trouvée';
        const fragment = document.createDocumentFragment();
        for (const classe of classes) {
            const values = [classe.name || '', classe.filiere_name || 'N/A', classe.niveau_name || 'N/A'];
            const places = classe.places_disponibles ?? '?';
            const total = classe.places_totales ?? '?';
            const full = places !== '?' && Number(places) <= 0;
            const low = !full && places !== '?' && total !== '?' && Number(places) <= Number(total) * .2;
            const badge = document.createElement('span');
            badge.className = 'badge ' + (full ? 'bg-danger' : low ? 'bg-warning text-dark' : 'bg-success');
            badge.textContent = full ? 'Complet' : places + ' / ' + total + ' places';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn ' + (full ? 'btn-secondary' : 'btn-primary');
            button.disabled = full;
            button.textContent = full ? 'Indisponible' : 'Sélectionner';
            button.setAttribute('aria-label', button.textContent + ' ' + values.join(' — '));
            button.addEventListener('click', () => selectClasse(classe.id, values.join(' - ')));
            if (mobile) {
                const card = document.createElement('article');
                card.className = 'km-class-card';
                const name = document.createElement('strong');
                name.textContent = values[0];
                const meta = document.createElement('p');
                meta.textContent = values.slice(1).join(' · ');
                const actions = document.createElement('div');
                actions.className = 'km-class-actions';
                actions.append(badge, button);
                card.append(name, meta, actions);
                fragment.append(card);
            } else {
                const row = document.createElement('tr');
                for (const value of values) {
                    const cell = document.createElement('td');
                    cell.textContent = value;
                    row.append(cell);
                }
                const capacity = document.createElement('td');
                capacity.append(badge);
                const action = document.createElement('td');
                action.append(button);
                row.append(capacity, action);
                fragment.append(row);
            }
        }
        (mobile ? mobileList : tableBody).append(fragment);
    }

    // Function to filter classes
    function filterClasses() {
        const filterType = document.getElementById('classe_search_filter').value;
        const query = document.getElementById('classe_search_query').value.toLowerCase();

        let filteredClasses = allClasses;

        // Filter by search query if provided
        if (query) {
            filteredClasses = filteredClasses.filter(classe => {
                switch (filterType) {
                    case 'nom':
                        return (classe.name || '').toLowerCase().includes(query);
                    case 'filiere':
                        return (classe.filiere_name || '').toLowerCase().includes(query);
                    case 'niveau':
                        return (classe.niveau_name || '').toLowerCase().includes(query);
                    default: // 'all'
                        return (classe.name || '').toLowerCase().includes(query) ||
                               (classe.filiere_name || '').toLowerCase().includes(query) ||
                               (classe.niveau_name || '').toLowerCase().includes(query);
                }
            });
        }

        // Apply current sort if any
        if (currentSort.column) {
            sortClasses(filteredClasses, currentSort.column, currentSort.direction);
        } else {
            displayClasses(filteredClasses);
        }
    }

    // Function to sort classes
    function sortClasses(classes, column, direction) {
        const sortedClasses = [...classes].sort((a, b) => {
            let aValue, bValue;

            switch (column) {
                case 'name':
                    aValue = a.name || '';
                    bValue = b.name || '';
                    break;
                case 'filiere':
                    aValue = a.filiere_name || '';
                    bValue = b.filiere_name || '';
                    break;
                case 'niveau':
                    aValue = a.niveau_name || '';
                    bValue = b.niveau_name || '';
                    break;
                default:
                    return 0;
            }

            if (direction === 'asc') {
                return aValue.localeCompare(bValue);
            } else {
                return bValue.localeCompare(aValue);
            }
        });

        displayClasses(sortedClasses);
        updateSortIcons(column, direction);
    }

    // Function to update sort icons
    function updateSortIcons(activeColumn, direction) {
        // Reset all icons
        document.querySelectorAll('#classeSelectorModal .sortable i').forEach(icon => {
            icon.className = 'fas fa-sort text-muted';
        });

        // Update active column icon
        const activeHeader = document.querySelector(`#classeSelectorModal [data-column="${activeColumn}"] i`);
        if (activeHeader) {
            if (direction === 'asc') {
                activeHeader.className = 'fas fa-sort-up text-primary';
            } else {
                activeHeader.className = 'fas fa-sort-down text-primary';
            }
        }
    }

    // Event listeners for filters and search
    document.addEventListener('DOMContentLoaded', function() {
        // Search input event listener
        const searchQuery = document.getElementById('classe_search_query');
        if (searchQuery) {
            searchQuery.addEventListener('input', filterClasses);
        }

        // Filter type change event listener
        const searchFilter = document.getElementById('classe_search_filter');
        if (searchFilter) {
            searchFilter.addEventListener('change', filterClasses);
        }

        // Sort headers click event listeners
        document.querySelectorAll('#classeSelectorModal .sortable').forEach(header => {
            header.addEventListener('click', function() {
                const column = this.getAttribute('data-column');
                let direction = 'asc';

                // Toggle direction if clicking the same column
                if (currentSort.column === column) {
                    direction = currentSort.direction === 'asc' ? 'desc' : 'asc';
                }

                currentSort = { column, direction };

                // Apply sort to currently visible classes
                const filterType = document.getElementById('classe_search_filter').value;
                const query = document.getElementById('classe_search_query').value.toLowerCase();

                let filteredClasses = allClasses;

                // Apply same filters as filterClasses()
                if (query) {
                    filteredClasses = filteredClasses.filter(classe => {
                        switch (filterType) {
                            case 'nom':
                                return (classe.name || '').toLowerCase().includes(query);
                            case 'filiere':
                                return (classe.filiere_name || '').toLowerCase().includes(query);
                            case 'niveau':
                                return (classe.niveau_name || '').toLowerCase().includes(query);
                            default: // 'all'
                                return (classe.name || '').toLowerCase().includes(query) ||
                                       (classe.filiere_name || '').toLowerCase().includes(query) ||
                                       (classe.niveau_name || '').toLowerCase().includes(query);
                        }
                    });
                }

                sortClasses(filteredClasses, column, direction);
            });
        });
    });

    // Bootstrap owns the backdrop, scroll lock and focus lifecycle.
    document.getElementById('classeSelectorModal').addEventListener('show.bs.modal', loadClasses);
    const classMobileMedia = window.matchMedia('(max-width: 767.98px)');
    classMobileMedia.addEventListener('change', () => {
        if (document.getElementById('classeSelectorModal').classList.contains('show') && !classListLoading) filterClasses();
    });

    // ============================================
    // GESTION DU MODAL DE TRANSFERT D'ÉTABLISSEMENT
    // ============================================

    // Fonction helper pour déclencher l'événement de changement de classe
    function triggerClasseChangeEvent(version = selectionVersion) {
        setTimeout(() => {
            if (version !== selectionVersion) return;
            const classeElement = document.getElementById('classe_id');
            if (classeElement) {
                const changeEvent = new Event('change', { bubbles: true });
                classeElement.dispatchEvent(changeEvent);
            }
        }, 100);
    }

    // Gestion de l'affichage du champ établissement d'origine
    document.addEventListener('DOMContentLoaded', function() {
        const radioButtons = document.querySelectorAll('input[name="est_transfert_choice"]');
        const etablissementContainer = document.getElementById('etablissement-origine-container');
        const classeField = document.getElementById('classe_id');
        const classeDisplay = document.getElementById('classe_display');

        if (classeField && !classeField.value) {
            try {
                const storedClasseId = sessionStorage.getItem('inscription_classe_id');
                const storedClasseLabel = sessionStorage.getItem('inscription_classe_label');
                if (storedClasseId && storedClasseLabel) {
                    classeField.value = storedClasseId;
                    if (classeDisplay) {
                        classeDisplay.value = storedClasseLabel;
                    }
                    triggerClasseChangeEvent();
                }
            } catch (e) {
                debugWarn('SessionStorage indisponible pour restauration classe');
            }
        }

        radioButtons.forEach(radio => {
            radio.addEventListener('change', function() {
                if (this.value === 'oui') {
                    etablissementContainer.style.display = 'block';
                } else {
                    etablissementContainer.style.display = 'none';
                }
            });
        });

        // Gestion du bouton de confirmation du modal de transfert
        const confirmerBtn = document.getElementById('confirmer-transfert-btn');
        if (confirmerBtn) {
            confirmerBtn.addEventListener('click', function() {
                const selectedChoice = document.querySelector('input[name="est_transfert_choice"]:checked').value;
                const etablissementInput = document.getElementById('etablissement_origine_input').value;

                // Stocker les valeurs dans les champs cachés
                const estTransfertField = document.getElementById('est_transfert');
                const etablissementOrigineField = document.getElementById('etablissement_origine');

                if (selectedChoice === 'oui') {
                    estTransfertField.value = '1';
                    etablissementOrigineField.value = etablissementInput;
                } else if (selectedChoice === 'non') {
                    estTransfertField.value = '0';
                    etablissementOrigineField.value = '';
                } else { // inconnu
                    estTransfertField.value = '0'; // Par défaut non
                    etablissementOrigineField.value = '';
                }

                debugLog('Transfert confirmé:', {
                    est_transfert: estTransfertField.value,
                    etablissement_origine: etablissementOrigineField.value
                });

                // Fermer le modal
                const transfertModal = bootstrap.Modal.getInstance(document.getElementById('transfertConfirmationModal'));
                transfertModal.hide();

                // Le dialogue hidden.bs.modal déclenche le change canonique après fermeture.
            });
        }

        // Reset du modal quand il se ferme
        document.getElementById('transfertConfirmationModal')?.addEventListener('hidden.bs.modal', function() {
            // Même en cas de fermeture sans confirmation, terminer la vérification de capacité.
            if (transferVersion === selectionVersion) triggerClasseChangeEvent(transferVersion);
            transferVersion = null;
            // Reset du formulaire
            document.getElementById('transfert_non').checked = true;
            document.getElementById('etablissement_origine_input').value = '';
            document.getElementById('etablissement-origine-container').style.display = 'none';
        });
    });

</script> 
