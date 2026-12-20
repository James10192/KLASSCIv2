@extends('diplomes.controle-cev', [
    'emetteur' => $resultat['etablissement'] ?? 'Vérification d’une attestation',
    'etat' => ($resultat['fictif'] ?? false) ? 'test' : ($resultat['statut'] ?? 'inconnu'),
    'titre' => $resultat ? ['valide' => $resultat['fictif'] ? 'Attestation de test reconnue' : 'Attestation valide', 'annule' => 'Attestation annulée', 'remplace' => 'Attestation remplacée'][$resultat['statut']] : 'Attestation non vérifiable',
])

@section('avertissement')
    @if($resultat['fictif'] ?? false)<strong class="warning">TEST · SANS VALEUR OFFICIELLE</strong>@endif
@endsection
@section('controle')
        @if($resultat)
            <dl>
                <div><dt>Document</dt><dd>{{ $resultat['type'] }}</dd></div>
                <div><dt>Référence</dt><dd>{{ $resultat['reference'] }}</dd></div>
                <div><dt>Date d’émission</dt><dd>{{ $resultat['date'] }}</dd></div>
            </dl>
            @if($resultat['fictif'])
                <p>Exercice sur données fictives. Ce document ne certifie aucun diplôme.</p>
            @elseif($resultat['statut'] === 'valide')
                <p>Comparez la référence et la date avec votre exemplaire. Pour confirmer l’identité du titulaire, contactez l’établissement.</p>
            @else
                <p>Ce document n’est plus valable. Demandez un exemplaire à jour au titulaire.</p>
            @endif
        @else
            <p>Vérifiez le lien du QR ou contactez l’établissement émetteur.</p>
        @endif
@endsection
@section('portee')
    Ce contrôle porte sur l’attestation émise par l’établissement. Il ne certifie ni une équivalence ni une accréditation.
@endsection
