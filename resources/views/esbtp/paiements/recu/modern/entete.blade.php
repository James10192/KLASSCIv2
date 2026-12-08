@include('pdf.partials.banner', [
    'school' => [
        'name' => $settings['school_name'] ?? config('app.name'),
        'address' => $settings['school_address'] ?? '',
        'phone' => $settings['school_phone'] ?? '',
        'email' => $settings['school_email'] ?? '',
    ],
    'pdfSettings' => $pdfCfg,
    'logo' => !empty($settings['show_logo']) && !empty($settings['logo_base64'])
        ? ['data_uri' => $settings['logo_base64']] : false,
    'title' => 'Reçu de paiement',
    'subtitle' => $paiement->inscription->anneeUniversitaire->name ?? '',
    'compact' => true,
])
