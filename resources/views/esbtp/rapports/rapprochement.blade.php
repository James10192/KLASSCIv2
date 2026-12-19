@if($report['annee_id'])
    <section class="rp-detail">
        <h2>Comment lire les effectifs</h2>
        <p><strong>{{ $report['actifs'] }} dossiers actifs − {{ $report['non_finalises'] }} non finalisés = {{ $report['inscrits_valides'] }} inscriptions validées.</strong>
            Ces inscriptions concernent {{ $report['etudiants_distincts'] }} étudiants distincts.</p>
        <p>La liste des inscriptions validées retient les dossiers actifs de {{ $report['annee'] }} dont la création du dossier étudiant est terminée. Les dossiers supprimés sont exclus. Un étudiant inscrit plusieurs fois compte une fois dans l’effectif distinct.</p>
        <p>Les classes comptées ont au moins une inscription validée. Un planning enregistré dans l’année compte même s’il est inactif ou expiré. Les enseignants sont ceux associés à au moins une séance de l’année. Une séance planifiée ne prouve pas qu’elle a eu lieu.</p>
        @if($report['avec_solde'])
            <p>Le solde porte sur les souscriptions facturables des inscriptions validées, déduction faite des paiements validés nets d’avoirs. Les dépôts en nature sont exclus. Ce solde inclut les échéances à venir.</p>
        @endif
        @if($kind !== 'trimestre')
        <h2>Suivi des évaluations</h2>
        <p>Sur {{ $report['evaluations'] }} évaluations passées de l’année, {{ $report['notes_manquantes'] }} n’ont aucune note non archivée.
            Les brouillons et annulations sont exclus. Une saisie partielle ne permet pas de conclure à la réussite des étudiants.</p>
        @endif
        @if($kind === 'annuel' && count($report['detail']))
            <div class="table-responsive">
                <table class="table-modern rp-table">
                    <thead><tr><th>Classe</th><th>Inscriptions validées</th><th>Évaluations passées</th><th>Sans saisie</th></tr></thead>
                    <tbody>
                    @foreach($report['detail'] as $ligne)
                        <tr><td>{{ $ligne['classe'] }}</td><td>{{ $ligne['inscriptions'] }}</td><td>{{ $ligne['evaluations'] }}</td><td>{{ $ligne['vides'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <p>Calcul au {{ now()->format('d/m/Y') }} sur les données disponibles. Les corrections ultérieures peuvent modifier ces chiffres.</p>
    </section>
@else
    <p role="status">Aucune année courante définie. Sélectionnez une année pour calculer les indicateurs.</p>
@endif
