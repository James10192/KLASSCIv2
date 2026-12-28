<h2 tabindex="-1">Vérifiez l’ouverture de la classe</h2>
<dl>
    <dt>Année universitaire</dt>
    <dd>{{ $plan['annee']['name'] }} · {{ $plan['annee']['courante'] ? 'Courante' : ($plan['annee']['id'] ? 'À définir comme courante' : 'À créer et définir comme courante') }}
        @if($plan['annee']['start_date'] && $plan['annee']['end_date'])
            <br>Du {{ \Illuminate\Support\Carbon::parse($plan['annee']['start_date'])->format('d/m/Y') }} au {{ \Illuminate\Support\Carbon::parse($plan['annee']['end_date'])->format('d/m/Y') }}
        @endif
    </dd>
    @foreach ($plan['structure'] + ['niveau' => $plan['niveau'], 'classe' => $plan['classe']] as $cle => $fiche)
        <dt>{{ ['filiere'=>'Filière BTS','domaine'=>'Domaine','mention'=>'Mention','parcours'=>'Parcours','niveau'=>'Niveau','classe'=>'Classe'][$cle] }}</dt>
        <dd class="text-break">{{ $fiche['name'] }} ({{ $fiche['code'] }}) · {{ $fiche['id'] ? 'Existant' : 'À créer' }}
            @if($cle === 'classe') · {{ $fiche['places_totales'] }} places @endif
            @if($cle === 'mention' && !isset($plan['structure']['parcours'])) · Tronc commun @endif
        </dd>
    @endforeach
</dl>
@if($demo ?? false)
    <p>Simulation uniquement. Aucun changement dans votre école.</p>
@elseif(!$plan['annee']['courante'])
    <p>Cette année deviendra l’année courante pour toute l’école.</p>
@endif
<form action="{{ ($demo ?? false) ? route('demo.action', 'confirmer') : route('onboarding.academique.confirmer') }}" method="post" class="ob-actions">
    @csrf
    <input type="hidden" name="ticket" value="{{ $ticket }}">
    <a data-correct href="{{ route(($demo ?? false) ? 'demo.index' : 'onboarding.index', ['step'=>'academique']) }}" class="ob-secondary">Corriger</a>
    <button class="ob-primary">Confirmer et continuer</button>
</form>
