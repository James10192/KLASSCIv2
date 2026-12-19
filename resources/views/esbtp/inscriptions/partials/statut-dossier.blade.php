<div class="is-card-body">
    <div class="is-section-header">
        <div class="is-section-icon"><i class="fas fa-chart-line"></i></div>
        <div class="is-section-title">Statut de l'inscription</div>
    </div>

    <div class="is-status-row">
        <span class="is-status-lbl">Statut</span>
        <span class="is-badge {{ $inscription->status === 'active' ? 'success' : ($inscription->status === 'en_attente' ? 'warning' : 'danger') }}">
            <i class="fas fa-{{ $inscription->status === 'active' ? 'check-circle' : ($inscription->status === 'en_attente' ? 'clock' : 'times-circle') }}"></i>
            {{ $inscription->status === 'active' ? 'Actif' : ucfirst(str_replace('_', ' ', $inscription->status)) }}
        </span>
    </div>

    @php
        $steps = [
            'prospect' => ['label' => 'Prospect', 'icon' => 'fas fa-user-plus'],
            'documents_complets' => ['label' => 'Documents', 'icon' => 'fas fa-file-check'],
            'en_validation' => ['label' => 'Validation', 'icon' => 'fas fa-hourglass-half'],
            'valide' => ['label' => 'Décision finale', 'icon' => 'fas fa-check'],
            'etudiant_cree' => ['label' => 'Créé', 'icon' => 'fas fa-graduation-cap']
        ];
        $stepKeys = array_keys($steps);
        $currentStepIndex = array_search($inscription->workflow_step, $stepKeys);
        $progress = $currentStepIndex !== false ? (($currentStepIndex + 1) / count($stepKeys)) * 100 : 0;
    @endphp

    <div class="is-progress-wrap" title="{{ round($progress) }}%">
        <div class="is-progress-bar" style="width: {{ $progress }}%"></div>
    </div>

    <!-- Desktop : Stepper horizontal premium -->
    <div class="is-stepper d-none d-md-flex">
        @foreach($steps as $stepKey => $stepInfo)
            @php
                $stepIndex = array_search($stepKey, $stepKeys);
                $isCompleted = $stepIndex < $currentStepIndex;
                $isCurrent = $stepKey === $inscription->workflow_step;
            @endphp
            <div class="is-step {{ $isCompleted ? 'completed' : ($isCurrent ? 'current' : 'pending') }}">
                <div class="is-step-circle">
                    @if($isCompleted)
                        <i class="fas fa-check"></i>
                    @else
                        <i class="{{ $stepInfo['icon'] }}"></i>
                    @endif
                </div>
                <div class="is-step-label">{{ $stepInfo['label'] }}</div>
            </div>
        @endforeach
    </div>

    <!-- Mobile : Stepper vertical -->
    <div class="is-stepper-mobile d-md-none">
        @foreach($steps as $stepKey => $stepInfo)
            @php
                $stepIndex = array_search($stepKey, $stepKeys);
                $isCompleted = $stepIndex < $currentStepIndex;
                $isCurrent = $stepKey === $inscription->workflow_step;
            @endphp
            <div class="d-flex align-items-center mb-3 pb-3 {{ !$loop->last ? 'border-bottom' : '' }}">
                <div class="me-3 flex-shrink-0">
                    <div class="is-step-circle" style="width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:0.85rem;{{ $isCompleted ? 'background:#10b981;color:#fff;' : ($isCurrent ? 'background:linear-gradient(135deg,#0453cb,#5e91de);color:#fff;' : 'background:#f1f5f9;color:#94a3b8;border:2px solid #e2e8f0;') }}">
                        @if($isCompleted)
                            <i class="fas fa-check"></i>
                        @else
                            <i class="{{ $stepInfo['icon'] }}"></i>
                        @endif
                    </div>
                </div>
                <div class="flex-grow-1">
                    <div class="fw-bold" style="color:{{ $isCompleted ? '#059669' : ($isCurrent ? '#0453cb' : '#94a3b8') }};font-size:0.88rem;">
                        {{ $stepInfo['label'] }}
                    </div>
                    <small style="color:#94a3b8;font-size:0.75rem;">
                        @if($isCompleted) <i class="fas fa-check-circle me-1"></i>Complété
                        @elseif($isCurrent) <i class="fas fa-arrow-right me-1"></i>En cours
                        @else <i class="fas fa-clock me-1"></i>En attente
                        @endif
                    </small>
                </div>
            </div>
        @endforeach
    </div>

    @if($inscription->paiement_validation_id)
        <div class="is-validation-box success">
            <div class="is-validation-box-icon"><i class="fas fa-check-circle"></i></div>
            <div class="is-validation-box-text">Paiement associé à cette inscription</div>
        </div>
    @else
        <div class="is-validation-box warning">
            <div class="is-validation-box-icon"><i class="fas fa-exclamation-triangle"></i></div>
            <div class="is-validation-box-text">Aucun paiement associé</div>
        </div>
    @endif

    @if($inscription->date_validation)
        <div class="is-info-row" style="margin-top:8px;">
            <span class="is-info-lbl">Date de validation</span>
            <span class="is-info-val">{{ \Carbon\Carbon::parse($inscription->date_validation)->format('d/m/Y') }}</span>
        </div>
    @endif

    @if($inscription->validated_by)
        <div class="is-info-row">
            <span class="is-info-lbl">Validé par</span>
            <span class="is-info-val">{{ ($inscription->validated_by == auth()->id() ? auth()->user()?->name : \App\Models\User::whereKey($inscription->validated_by)->value('name')) ?? 'Utilisateur inconnu' }}</span>
        </div>
    @endif
</div>
