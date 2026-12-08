<table class="hdr" width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr>
        <td class="hdr-logo">
            @if(!empty($settings['show_logo']) && !empty($settings['logo_base64']))
                <img src="{{ $settings['logo_base64'] }}" alt="Logo">
            @else
                <div class="hdr-k">{{ mb_strtoupper(mb_substr($settings['school_name'] ?? 'K', 0, 1, 'UTF-8'), 'UTF-8') }}</div>
            @endif
        </td>
        <td class="hdr-info">
            <div class="hdr-school">{{ $settings['school_name'] ?? 'KLASSCI' }}</div>
            <div class="hdr-contact">
                {{ collect([
                    $settings['school_address'] ?? null,
                    !empty($settings['school_phone']) ? 'Tél: '.$settings['school_phone'] : null,
                    !empty($settings['school_email']) ? 'Email: '.$settings['school_email'] : null,
                ])->filter()->implode(' | ') }}
            </div>
            <table class="hdr-title" width="100%" border="0" cellspacing="0" cellpadding="0">
                <tr>
                    <td class="t">REÇU DE PAIEMENT</td>
                    <td class="y">{{ $paiement->inscription->anneeUniversitaire->name ?? '' }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>
