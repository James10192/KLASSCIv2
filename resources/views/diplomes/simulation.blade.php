@extends('diplomes.controle-cev', [
    'emetteur' => $school,
    'etat' => 'test',
    'titre' => 'CEV de test reconnu',
])

@section('controle')
        <strong class="warning">SIMULATION · SANS VALEUR OFFICIELLE</strong>
        <p>Ce lien correspond à une démonstration. Il ne certifie aucun diplôme.</p>
        <dl>
            <div><dt>Document</dt><dd>{{ $type }}</dd></div>
            <div><dt>Modèle LMD</dt><dd>Version {{ $version }}</dd></div>
            <div><dt>Dossier fictif</dt><dd>{{ $reference }}</dd></div>
        </dl>
@endsection
