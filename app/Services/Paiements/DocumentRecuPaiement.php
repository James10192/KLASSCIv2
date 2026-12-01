<?php

namespace App\Services\Paiements;

use App\Helpers\SettingsHelper;
use App\Models\ESBTPPaiement;
use Barryvdh\DomPDF\PDF;
use Barryvdh\DomPDF\Facade\Pdf as PdfFacade;

final class DocumentRecuPaiement
{
    public function __construct(private EtatRecuPaiement $etat, private LogoRecu $logo)
    {
    }

    public function parametresEntete(): array
    {
        $settings = $this->parametres();
        if ($settings['show_logo']) {
            $settings['logo_base64'] = $this->logo->preparer(SettingsHelper::get('school_logo'), true, false)['entete'];
        }

        return $settings;
    }

    public function construire(ESBTPPaiement $paiement): PDF
    {
        $settings = $this->parametres();
        $logos = $this->logo->preparer(SettingsHelper::get('school_logo'), $settings['show_logo'], true);
        if ($settings['show_logo']) {
            $settings['logo_base64'] = $logos['entete'];
        }
        $settings['logo_watermark_base64'] = $logos['filigrane'];
        $etat = $this->etat->construire($paiement);

        return PdfFacade::loadView('esbtp.paiements.recu', [
            'paiement' => $paiement,
            'settings' => $settings,
            'fraisLignes' => $etat['lignes'],
            'recuVentilation' => $etat['ventilation'],
            'resteAPayer' => $etat['reste'],
            'totalVerse' => $etat['totalVerse'],
            'versementsAvant' => $etat['versementsAvant'],
            'versementsApres' => $etat['versementsApres'],
            'affectationLabel' => $etat['affectationLabel'],
        ])->setPaper('a4', 'portrait')->setOptions([
            'dpi' => 150,
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isHtml5ParserEnabled' => true,
            'isPhpEnabled' => false,
            'isFontSubsettingEnabled' => true,
        ]);
    }

    private function parametres(): array
    {
        return [
            'school_name' => SettingsHelper::get('school_name', config('app.name', 'KLASSCI')),
            'school_address' => SettingsHelper::get('school_address', ''),
            'school_phone' => SettingsHelper::get('school_phone', ''),
            'school_email' => SettingsHelper::get('school_email', ''),
            'show_logo' => SettingsHelper::drapeau('receipt_show_logo', true),
        ];
    }
}
