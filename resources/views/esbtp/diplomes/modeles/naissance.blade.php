@if(isset($visible['naissance']) && (filled($donnees['date_naissance'] ?? null) || filled($donnees['lieu_naissance'] ?? null)))
    <br>{{ match (isset($visible['civilite']) ? ($donnees['civilite'] ?? '') : '') { 'Madame' => 'née', 'Monsieur' => 'né', default => 'né(e)' } }}
    @if(filled($donnees['date_naissance'] ?? null)) le {{ $donnees['date_naissance'] }}@endif
    @if(filled($donnees['lieu_naissance'] ?? null)) à {{ $donnees['lieu_naissance'] }}@endif{{ isset($auth) && $auth ? ',' : '' }}
@endif
@if(isset($visible['nationalite']) && filled($donnees['nationalite'] ?? null))
    de nationalité {{ $donnees['nationalite'] }}{{ isset($auth) && $auth ? ',' : '' }}
@endif
