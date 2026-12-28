@php
    $guide = match ($step ?? 'inscription') {
        'mode' => 'Bonjour ! Dites-moi si vous proposez des BTS, des formations LMD ou les deux.',
        'academique' => match (request('branche')) {
            'bts' => 'Indiquez l’année, la filière BTS, le niveau, la classe et le nombre de places.',
            'lmd' => 'Précisez le domaine, la mention, le niveau et la classe. Tronc commun ou spécialisation ?',
            default => 'Choisissez une formation ci-dessous. Nous garderons la même année pour les deux systèmes.',
        },
        'personnel' => 'Quelle fonction souhaitez-vous confier à votre collègue ?',
        'bilan' => 'Relisons votre configuration ensemble. Que souhaitez-vous vérifier ?',
        default => 'Vérifions la classe et l’année avant de confirmer l’inscription.',
    };
@endphp
<x-chatbot.assistant :guide="$guide" :simulation="$simulation ?? null" />
