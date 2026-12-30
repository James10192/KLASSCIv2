<?php

namespace App\Services\Paiements;

use App\Helpers\SettingsHelper;
use App\Models\ESBTPPaiement;
use Barryvdh\DomPDF\PDF;
use App\Support\ReceiptPrintSettings;

final class DocumentRecuPaiement
{
    public function __construct(private EtatRecuPaiement $etat, private LogoRecu $logo, private ReceiptPdf $pdf, private ReceiptPrintSettings $print)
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

    public function parametresDocument(): array
    {
        $settings = $this->parametres();
        $logos = $this->logo->preparer(SettingsHelper::get('school_logo'), $settings['show_logo'], true);
        if ($settings['show_logo']) {
            $settings['logo_base64'] = $logos['entete'];
        }
        $settings['logo_watermark_base64'] = $logos['filigrane'];
        return $settings;
    }

    public function construire(ESBTPPaiement $paiement): PDF
    {
        $settings = $this->parametresDocument();
        $etat = $this->etat->construire($paiement);

        return $this->pdf->forPayment([
            'paiement' => $paiement,
            'settings' => $settings,
            'fraisLignes' => $etat['lignes'],
            'recuVentilation' => $etat['ventilation'],
            'resteAPayer' => $etat['reste'],
            'totalVerse' => $etat['totalVerse'],
            'creditAnnee' => $etat['creditAnnee'] ?? 0,
            'autresAnnees' => $etat['autresAnnees'] ?? 0,
            'attenteAnnee' => $etat['attenteAnnee'] ?? 0,
            'aVentiler' => $etat['aVentiler'] ?? 0,
            'versementsAvant' => $etat['versementsAvant'],
            'versementsApres' => $etat['versementsApres'],
            'affectationLabel' => $etat['affectationLabel'],
        ], $this->print->read());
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
