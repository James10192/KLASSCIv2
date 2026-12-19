@php
    $jury = ($config['instance_jury'] ?? null) ?: (($donnees['type_jury'] ?? null) ?: 'jury');
    $autorite = preg_match('/^(jury|conseil)\b/iu', $jury) ? 'du '.$jury : 'de l’instance « '.$jury.' »';
    $nomEcole = preg_match('/^[aeiouyéèêàîô]/iu', $ecole) ? 'de l’'.$ecole : 'de l’établissement '.$ecole;
    $mention = isset($visible['mention']) && filled($donnees['mention'] ?? null);
@endphp
@foreach($config['blocs'] as $bloc)
    @switch($bloc)
        @case('texte')
            @if(filled($config['texte'] ?? null))
                <div>{!! nl2br(e($config['texte'])) !!}</div>
            @else
                <div>La Direction {{ $nomEcole }}@if(filled($config['sigle'] ?? null)) ({{ $config['sigle'] }})@endif,</div>
                @if($auth)
                    atteste que
                @else
                    certifie que, conformément à la décision {{ $autorite }} en sa séance du {{ $dateFr($donnees['date_jury']) }}@if(filled($config['lieu_jury'] ?? null)) à {{ $config['lieu_jury'] }}@endif,
                @endif
            @endif
            @break
        @case('identite')
            @unless($auth)<br>@endunless
            @isset($visible['civilite']){{ $donnees['civilite'] ?? '' }}@endisset
            <strong>{{ $donnees['nom'] }} {{ $donnees['prenoms'] }}</strong>@isset($visible['matricule']) ({{ $donnees['matricule'] ?? '' }})@endisset
            @include('esbtp.diplomes.modeles.naissance')
            @break
        @case('resultat')
            @if($auth)
                a régulièrement suivi les cours et a obtenu le diplôme de <strong>{{ $donnees['diplome'] }}</strong>@if(filled($donnees['specialite'] ?? null)) {{ $config['libelle_specialite'] ?? 'option' }} <strong>{{ $donnees['specialite'] }}</strong>@endif
            @else
                <div class="resultat">A obtenu le diplôme de {{ $donnees['diplome'] }} {{ $nomEcole }}</div>
                @if(filled($donnees['specialite'] ?? null))<div><strong>{{ $config['libelle_specialite'] ?? 'Spécialité' }} : {{ mb_strtoupper($donnees['specialite']) }}</strong></div>@endif
            @endif
            @break
        @case('details')
            @if($auth)
                @if($mention){{ $config['libelle_mention'] ?? 'avec la mention' }} <strong>{{ $donnees['mention'] }}</strong>,@endif conformément au procès-verbal {{ $autorite }} du {{ $dateFr($donnees['date_jury']) }}@if(filled($config['lieu_jury'] ?? null)) à {{ $config['lieu_jury'] }}@endif.
            @else
                @if($mention)<div class="mention"><strong>{{ $config['libelle_mention'] ?? 'Avec la mention' }} : {{ $donnees['mention'] }}</strong></div>@endif
                @if(filled($config['texte'] ?? null))<div>{{ $jury }} du {{ $dateFr($donnees['date_jury']) }} {{ $config['lieu_jury'] ?? '' }}</div>@endif
            @endif
            @isset($visible['annee'])<div>Année universitaire {{ $donnees['annee'] ?? '' }}</div>@endisset
            @isset($visible['reference_pv'])<div>Référence du PV {{ $donnees['reference_pv'] ?? '' }}</div>@endisset
            @break
    @endswitch
@endforeach
