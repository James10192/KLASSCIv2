<?php

namespace App\Services\Annonces;

use App\Mail\Transport\CorpsPourMailPulse;
use App\Mail\Transport\MailPulseTransport;
use App\Models\ESBTPAnnonce;
use App\Services\Vitrine\IdentitePublique;
use Illuminate\Support\Facades\View;

/**
 * Un seul rendu pour la prévisualisation KLASSCI et la remise via MailPulse.
 * Les annonces sont du texte brut : aucun HTML utilisateur n'est exécuté.
 */
final class CourrielAnnonce
{
    public function __construct(private readonly IdentitePublique $identite)
    {
    }

    public function chargePourMailPulse(ESBTPAnnonce $annonce, string $email, string $reference, \App\Services\MailPulse\MailPulseClient $client, ?string $precedente = null): array
    {
        $ecole = (string) \App\Models\Setting::get('school_name', config('app.name'));
        $contenu = trim(html_entity_decode(strip_tags((string) $annonce->contenu), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $texte = $annonce->titre."\n\n".$contenu."\n\nConsultez l'annonce dans votre espace étudiant : "
            .route('esbtp.mes-annonces.index')."\n\n".$ecole;
        $metadata = array_filter([
            'source' => 'klassci',
            'workflow_event' => 'announcement_email',
            'external_tenant_id' => (string) config('app.tenant_code', ''),
            'subject' => 'Annonce - '.$annonce->titre,
            'sender_email' => $client->getSetting('mailpulse_sender_email', 'sender_email', ''),
            'sender_name' => $client->getSetting('mailpulse_sender_name', 'sender_name', 'KLASSCI'),
            'external_reference' => $reference,
        ], fn ($v) => $v !== '');
        if ($precedente !== null) {
            $metadata['retry_of'] = $precedente;
        }
        $html = $this->htmlPourMailPulse($annonce, $metadata);
        if ($html !== null) {
            $metadata['email_html'] = $html;
        }

        return [
            'channel' => 'email', 'recipient' => ['type' => 'email', 'value' => $email],
            'content' => ['type' => 'text', 'text' => $texte], 'metadata' => $metadata,
        ];
    }

    public function html(ESBTPAnnonce $annonce): string
    {
        $identite = $this->identite->decrire();
        $infos = \App\Helpers\SettingsHelper::getSchoolInfo();
        $pdf = \App\Helpers\SettingsHelper::getPdfSettings();

        $donnees = [
            'annonce' => $annonce,
            'lien' => route('esbtp.mes-annonces.index'),
            'schoolName' => trim((string) ($infos['name'] ?? $identite['nom'] ?? 'KLASSCI')),
            'schoolLogoUrl' => $identite['logo']['url'] ?? null,
            'emailPrimaryColor' => $pdf['primary_color'] ?? '#0453cb',
        ];

        return CorpsPourMailPulse::resserrer(View::make('esbtp.emails.annonce', $donnees)->render());
    }

    public function htmlPourMailPulse(ESBTPAnnonce $annonce, array $metadonnees): ?string
    {
        $html = $this->html($annonce);
        if (CorpsPourMailPulse::octetsJson($metadonnees + ['email_html' => $html])
            > MailPulseTransport::PLAFOND_METADATA - 512) {
            return null;
        }

        return $html;
    }
}
