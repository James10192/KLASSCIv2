@if(!empty($affectationsSaisie) && $affectationsSaisie->isNotEmpty())
    <section class="main-card p-3 mb-3" aria-labelledby="nm-affectations-title">
        <h2 class="h6" id="nm-affectations-title">Mes affectations de saisie · {{ $anneeAcademique }}</h2>
        <p>Ouvrez les fiches de la classe et sélectionnez le semestre, même si aucune séance n’est planifiée.</p>
        <div class="d-flex flex-wrap gap-2">
            @foreach($affectationsSaisie as $affectation)
                @php($systeme = strtoupper($affectation->systeme_academique ?? 'BTS'))
                <a class="btn-acasi secondary" href="{{ route('esbtp.pilotage-academique.fiches', [
                    'year_id' => $anneeSelectionneeId, 'class_id' => $affectation->id, 'system' => $systeme,
                ]) }}#sheets">
                    {{ $affectation->name }} · {{ $systeme }}
                </a>
            @endforeach
        </div>
    </section>
@endif
