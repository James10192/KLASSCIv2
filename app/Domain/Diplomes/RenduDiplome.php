<?php

namespace App\Domain\Diplomes;

use App\Support\CodeQr;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Validation\ValidationException;

final class RenduDiplome
{
    public function __construct(private readonly ImagesModele $images, private readonly CodeQr $qr) {}

    public function modelePublie(string $type): ModeleDiplome
    {
        $modele = ModeleDiplome::where('type', $type)->where('actif', true)->first();
        if (! $modele) {
            $nom = ModeleDiplome::TYPES[$type] ?? 'Document';
            throw ValidationException::withMessages(['modele' => "Publiez le modèle « {$nom} » dans Diplômes › Modèles avant de poursuivre."]);
        }
        ConfigurationModele::valider($type, $modele->configuration, true);

        return $modele;
    }

    public function pdf(ModeleDiplome $modele, array $donnees, string $numero, string $urlVerification): string
    {
        abort_unless(in_array($modele->type, ['diplome', 'authenticite'], true), 422);
        $brouillon = trim($urlVerification) === '';
        $code = $brouillon ? null : $this->qr->svg($urlVerification, 320);
        if (! $brouillon && ! $code) {
            throw ValidationException::withMessages(['qr' => 'Le QR de vérification ne peut pas être créé. Vérifiez le module QR.']);
        }

        return $this->composer($modele, $donnees, $brouillon, $brouillon ? 'BROUILLON' : $numero, $code);
    }

    public function pv(ModeleDiplome $modele, array $entete, iterable $lignes, bool $brouillon = true): string
    {
        abort_unless($modele->type === 'pv', 422);

        return $this->composer($modele, $entete, $brouillon, $entete['reference_pv'] ?? 'BROUILLON', null, $lignes);
    }

    public function exemple(ModeleDiplome $modele, ?string $simulation = null): string
    {
        $donnees = [
            'nom' => 'KOUAMÉ-EXEMPLE', 'prenoms' => 'Éléonore Marie-Christine', 'matricule' => 'FICTIF-001',
            'civilite' => 'Madame', 'date_naissance' => '12/04/2002', 'lieu_naissance' => 'Ville Exemple',
            'nationalite' => 'ivoirienne',
            'annee' => '2025-2026', 'reference_pv' => 'PV-FICTIF-001', 'date_jury' => '2026-06-30',
            'diplome' => 'Licence', 'specialite' => 'Sciences et technologies', 'mention' => 'Bien',
            'date_emission' => '2026-07-01', 'promotion' => 'Promotion fictive', 'type_jury' => 'Session ordinaire',
            'classe' => 'Licence 3', 'decision' => 'Admis', 'moyenne' => 'S1 14,50 · S2 15,00',
        ];

        if ($simulation !== null) {
            $fiche = SimulationCev::dossier($modele->type);
            abort_unless($fiche, 404);
            $qr = $this->qr->svg($simulation, 320);
            abort_unless($qr, 422);
            $donnees['simulation_cev'] = true;
            $donnees['matricule'] = $fiche->matricule;
            $donnees['specialite'] = $fiche->specialite;
            return $this->composer($modele, $donnees, true, $fiche->matricule, $qr);
        }

        return $modele->type === 'pv'
            ? $this->pv($modele, $donnees, [$donnees, ['nom' => 'DIALLO', 'prenoms' => 'Ali', 'matricule' => 'FICTIF-002'] + $donnees])
            : $this->pdf($modele, $donnees, 'BROUILLON', '');
    }

    private function composer(ModeleDiplome $modele, array $donnees, bool $brouillon, string $numero, ?string $code, iterable $lignes = []): string
    {
        abort_unless($modele->instance === ModeleDiplome::instance(), 404);
        if (! $brouillon && (! $modele->actif || ! $modele->publie_le || blank($numero))) {
            throw ValidationException::withMessages(['modele' => 'Vérifiez la référence et la publication de ce modèle.']);
        }
        $config = ConfigurationModele::valider($modele->type, $modele->configuration, ! $brouillon);
        $images = $this->images->embarquer($modele->configuration);
        if (SimulationCev::fictif($donnees)) {
            unset($images['signature'], $images['cachet']);
        }
        $type = $modele->type;
        $personnalise = ($config['style'] ?? 'classique') !== 'classique';
        if ($type !== 'pv') {
            $config['titre'] = str_replace('{diplome}', $donnees['diplome'], $config['titre'] ?? ModeleDiplome::TYPES[$type]);
        }
        $vue = $personnalise ? 'attestation' : 'pdf';
        $pdf = Pdf::loadView('esbtp.diplomes.modeles.'.$vue, compact(
            'config', 'images', 'donnees', 'type', 'lignes', 'brouillon', 'numero', 'code'
        ))->setPaper(strtolower($config['format']), $config['orientation'])
            ->setOptions([
                'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false,
                'isFontSubsettingEnabled' => true, 'defaultFont' => 'DejaVu Sans',
            ], true);
        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        if ($type !== 'pv' && $canvas->get_page_count() !== 1) {
            throw ValidationException::withMessages([
                'modele' => 'Le document dépasse une page. Réduisez les textes, les marges, le corps ou les espacements puis relancez l’aperçu.',
            ]);
        }
        if ($type === 'pv') {
            $font = $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans', 'normal');
            $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 22, '{PAGE_NUM} / {PAGE_COUNT}', $font, 8);
        }

        if ($personnalise || ($type !== 'pv' && isset($config['retrait_cadre']))) {
            CadreAttestation::dessiner($canvas, $config);
        }

        return $pdf->output();
    }
}
