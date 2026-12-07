<?php

namespace Tests\Unit\Paiements;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPInscription;
use App\Models\ESBTPNiveauEtude;
use App\Models\ESBTPPaiement;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RecuDeuxExemplairesUnePageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $valeurs = \App\Helpers\SettingsHelper::getPdfDefaults();
        $valeurs['pdf_signature_director'] = '';
        $valeurs['pdf_signature_secretary'] = '';
        $valeurs['school_logo'] = '';
        $valeurs['school_name'] = 'Institut Supérieur Louis Le Grand';
        $valeurs['school_address'] = 'Abidjan';
        $valeurs['school_phone'] = '01020304';
        $valeurs['school_email'] = 'contact@example.com';
        foreach ($valeurs as $cle => $valeur) {
            Cache::put('setting_'.$cle, $valeur, 600);
        }
    }

    public function test_les_deux_exemplaires_tiennent_sur_une_page_a4(): void
    {
        $html = view('esbtp.paiements.recu', $this->donneesRecuChargé())->render();

        $pdf = Pdf::loadHTML($html)->setPaper('a4', 'portrait')->setOptions([
            'dpi' => 150,
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isHtml5ParserEnabled' => true,
            'isPhpEnabled' => false,
            'isFontSubsettingEnabled' => true,
        ]);

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();

        $this->assertSame(
            1,
            $dompdf->getCanvas()->get_page_count(),
            'Les deux exemplaires du recu doivent tenir sur une seule page A4.'
        );
        $this->assertStringContainsString('EXEMPLAIRE ÉLÈVE / PARENT', $html);
        $this->assertSame(2, substr_count($html, 'class="pdf-banner"'));
        $this->assertSame(12, substr_count($html, 'class="receipt-air"'));
        $this->assertStringContainsString('EXEMPLAIRE CAISSE', $html);
        $this->assertStringContainsString('exempté', $html);
        $this->assertSame(2, substr_count($html, 'Saisi le 22/10/2026 à 11:21'));
        $this->assertSame(2, substr_count($html, 'Validé le 22/10/2026 à 11:21'));
        $this->assertSame(1, substr_count($html, 'EXEMPLAIRE CAISSE — à archiver'));
        $this->assertSame(2, substr_count($html, 'Signature et Cachet'));
        $this->assertStringNotContainsString('à définir', $html);
    }

    public function test_les_deux_exemplaires_portent_le_libelle_fige_du_financeur(): void
    {
        $data = $this->donneesRecuChargé();
        $data['paiement']->mode_paiement = 'prise_en_charge';
        $data['paiement']->organisme_financeur_libelle = 'Fondation pour la réussite des étudiants';
        $html = view('esbtp.paiements.recu', $data)->render();
        $this->assertSame(2, substr_count($html, 'Prise en charge – Fondation pour la réussite des étudiants'));

        $renderer = app(\App\Services\Paiements\ReceiptPdf::class);
        $pdf = $renderer->forPayment($data, \App\Support\ReceiptPrintProfile::defaut());
        $this->assertSame(1, $renderer->pages($pdf));
    }

    public function test_logo_reel_partage_et_filigrane_independant_du_logo_entete(): void
    {
        $service = app(\App\Services\Paiements\LogoRecu::class);
        $chemin = 'images/LOGO-KLASSCI-PNG.png';
        $attendu = $service->preparer($chemin, true, false)['entete'];
        $this->assertNotNull($attendu);

        $logos = $service->preparer($chemin, true, true);
        $this->assertSame(['entete' => $attendu, 'filigrane' => $attendu], $logos);
        $this->assertSame(['entete' => null, 'filigrane' => $attendu], $service->preparer($chemin, false, true));
        $this->assertSame(['entete' => $attendu, 'filigrane' => null], $service->preparer('logo-absent-test.png', true, true));
        $this->assertSame(['entete' => null, 'filigrane' => null], $service->preparer(null, true, true));
        $this->assertSame(['entete' => null, 'filigrane' => null], $service->preparer($chemin, false, false));

        // Le document emploie le filigrane préparé, même si le réglage du
        // logo d'en-tête est désactivé, et les deux exemplaires partagent
        // la ventilation préparée par le service de lecture.
        $data = $this->donneesRecuChargé();
        $data['settings']['logo_watermark_base64'] = $logos['filigrane'];
        $data['recuVentilation'] = collect([
            ['nom' => 'Scolarité test', 'montant' => 40000],
            ['nom' => 'Tenue test', 'montant' => 20000],
        ]);
        $html = view('esbtp.paiements.recu', $data)->render();
        $this->assertSame(2, substr_count($html, $attendu));
        $this->assertSame(2, substr_count($html, 'Scolarité test : 40 000'));
        $this->assertSame(2, substr_count($html, 'Tenue test : 20 000'));

        // Le null explicite évite une deuxième résolution du fichier.
        Cache::put('setting_school_logo', $chemin, 600);
        $data['settings']['logo_watermark_base64'] = null;
        $this->assertStringNotContainsString($attendu, view('esbtp.paiements.recu', $data)->render());
    }

    public function test_logo_png_volumineux_reduit_sans_perdre_transparence_ni_proportions(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD indisponible');
        }

        $chemin = 'logo-recu-test-'.bin2hex(random_bytes(8)).'.png';
        $path = storage_path('app/public/'.$chemin);
        $source = imagecreatetruecolor(1600, 1000);
        imagealphablending($source, false);
        imagesavealpha($source, true);
        imagefill($source, 0, 0, imagecolorallocatealpha($source, 0, 0, 0, 127));
        imagefilledrectangle($source, 300, 200, 1200, 800, imagecolorallocate($source, 4, 83, 203));
        try {
            imagepng($source, $path, 0);
            $original = file_get_contents($path);
            $this->assertGreaterThan(256 * 1024, strlen($original));
            $service = app(\App\Services\Paiements\LogoRecu::class);
            $logos = $service->preparer($chemin, true, true);
            $this->assertSame($logos['entete'], $logos['filigrane']);
            $this->assertStringStartsWith('data:image/png;base64,', $logos['entete']);
            $binaire = base64_decode(substr($logos['entete'], strlen('data:image/png;base64,')), true);
            $this->assertLessThan(strlen($original) / 4, strlen($binaire));
            $this->assertSame($original, file_get_contents($path));
            $image = imagecreatefromstring($binaire);
            $this->assertSame(1040, imagesx($image));
            $this->assertSame(650, imagesy($image));
            $this->assertSame(127, imagecolorsforindex($image, imagecolorat($image, 0, 0))['alpha']);
            $this->assertSame(0, imagecolorsforindex($image, imagecolorat($image, 520, 325))['alpha']);
            imagedestroy($image);

            $data = $this->donneesRecuChargé();
            $data['settings']['show_logo'] = true;
            $data['settings']['logo_base64'] = $logos['entete'];
            $data['settings']['logo_watermark_base64'] = $logos['filigrane'];
            $renderer = app(\App\Services\Paiements\ReceiptPdf::class);
            $pdf = $renderer->forPayment($data, \App\Support\ReceiptPrintProfile::defaut());
            $this->assertSame(1, $renderer->pages($pdf));
            $this->assertStringStartsWith('%PDF-', $pdf->output());

            // Un petit logo doit rester strictement identique.
            $petit = imagecreatetruecolor(32, 32);
            imagepng($petit, $path);
            imagedestroy($petit);
            $this->assertSame('data:image/png;base64,'.base64_encode(file_get_contents($path)),
                $service->preparer($chemin, true, true)['entete']);
        } finally {
            imagedestroy($source);
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_le_service_document_utilise_une_seule_lecture_et_conserve_le_pdf_a4(): void
    {
        $data = $this->donneesRecuChargé();
        $etat = $this->mock(\App\Services\Paiements\EtatRecuPaiement::class);
        $etat->shouldReceive('construire')->once()->with($data['paiement'])->andReturn([
            'lignes' => $data['fraisLignes'],
            'ventilation' => collect(),
            'reste' => $data['resteAPayer'],
            'totalDu' => 465000.0,
            'totalVerse' => $data['totalVerse'],
            'versementsAvant' => $data['versementsAvant'],
            'versementsApres' => $data['versementsApres'],
            'affectationLabel' => $data['affectationLabel'],
        ]);
        Cache::put('setting_receipt_show_logo', '0', 600);
        $this->mock(\App\Support\ReceiptPrintSettings::class)->shouldReceive('read')->once()
            ->andReturn(\App\Support\ReceiptPrintProfile::defaut());
        $document = app(\App\Services\Paiements\DocumentRecuPaiement::class);
        $this->assertSame($data['settings'], $document->parametresEntete());
        $pdf = $document->construire($data['paiement']);
        $dompdf = $pdf->getDomPDF();
        $this->assertSame(1, $dompdf->getCanvas()->get_page_count());
        $this->assertStringStartsWith('%PDF-', $pdf->output());
    }

    public function test_le_gabarit_interdit_un_saut_de_page_entre_exemplaires(): void
    {
        $css = file_get_contents(resource_path('views/esbtp/paiements/recu.blade.php'));

        $this->assertStringContainsString('page-break-inside: avoid', $css);
        $this->assertSame(15, \App\Support\ReceiptPrintSettings::defaults()['signature_space']);
        $this->assertSame(15, \App\Support\ReceiptPrintSettings::fields()['signature_space']['min']);
        $this->assertStringContainsString("margin-bottom: {{ \$print['signature_space'] }}mm", $css);
        $this->assertStringNotContainsString('margin-bottom: 14mm', $css);
        $this->assertStringNotContainsString('height: 128mm', $css);
    }

    public function test_le_profil_adaptatif_conserve_la_ventilation_et_une_page(): void
    {
        $data = $this->donneesRecuChargé();
        $data['recuVentilation'] = collect([
            ['nom' => 'Scolarité', 'montant' => 40000],
            ['nom' => 'Fournitures pédagogiques', 'montant' => 20000],
        ]);
        $data['paiement']->ventilation_rectifiee_le = Carbon::parse('2026-11-01');
        $print = \App\Support\ReceiptPrintSettings::defaults();
        $print['font_student'] = 14;
        $print['font_amount'] = 14;
        $print['padding'] = 1.5;
        $print['gap'] = 1.5;
        $print['signature_space'] = 20;
        $renderer = app(\App\Services\Paiements\ReceiptPdf::class);
        $html = view('esbtp.paiements.recu', array_replace($data, ['receiptPrint' => $print]))->render();
        $this->assertStringContainsString('font-size: 14pt', $html);
        $this->assertSame(2, substr_count($html, 'Fournitures pédagogiques : 20 000'));
        $this->assertSame(2, substr_count($html, 'Ventilation rectifiée le'));
        $this->assertSame(1, $renderer->pages($renderer->composer($data, $print)['pdf']));
        $this->assertSame(20, $print['signature_space']);
    }

    public function test_la_feuille_est_repartie_autour_de_la_decoupe_centrale(): void
    {
        $data = $this->donneesRecuChargé();
        $renderer = app(\App\Services\Paiements\ReceiptPdf::class);
        $print = \App\Support\ReceiptPrintSettings::defaults();
        $layout = new \App\Services\Paiements\ReceiptSheetLayout;
        $naturel = $renderer->render($data, $print, $layout);
        $espaces = $layout->espaces($naturel->getDomPDF()->getCanvas(), $print);
        $this->assertNotNull($espaces, 'Le cas chargé doit tenir naturellement dans les deux demi-pages.');
        $this->assertGreaterThan(0, array_sum($espaces));
        $layoutFinal = new \App\Services\Paiements\ReceiptSheetLayout;
        $pdf = $renderer->render($data, $print, $layoutFinal, $espaces);
        $this->assertTrue($layoutFinal->conforme($pdf->getDomPDF()->getCanvas(), $print));
        $this->assertSame(1, $renderer->pages($pdf));
    }

    public function test_recette_visuelle_polices_normales_et_grandes(): void
    {
        $data = $this->donneesRecuChargé();
        $data['settings']['school_name'] = 'Institut supérieur de démonstration';
        $data['paiement']->etudiant->nom = 'EXEMPLE';
        $data['paiement']->etudiant->prenoms = 'Étudiante fictive';
        $data['paiement']->creator->name = 'Agent de démonstration';
        $logo = app(\App\Services\Paiements\LogoRecu::class)->preparer('images/LOGO-KLASSCI-PNG.png', true, true);
        $data['settings']['show_logo'] = true;
        $data['settings']['logo_base64'] = $logo['entete'];
        $data['settings']['logo_watermark_base64'] = $logo['filigrane'];
        $data['receiptDemo'] = true;
        $renderer = app(\App\Services\Paiements\ReceiptPdf::class);
        $normal = \App\Support\ReceiptPrintSettings::defaults();
        $grand = array_replace($normal, ['font_student' => 12, 'font_amount' => 16, 'font_number' => 14, 'font_filiere' => 10]);
        $this->assertSame(9.5, $normal['font_student']);
        $this->assertGreaterThan($normal['font_amount'], $grand['font_amount']);
        $intermediaire = \App\Support\ReceiptPrintSettings::equilibre($grand);
        $this->assertGreaterThan(10, $intermediaire['font_amount']);
        foreach (['normal' => $normal, 'grand' => $grand] as $nom => $profil) {
            $pdf = $renderer->composer($data, $profil)['pdf'];
            $this->assertSame(1, $renderer->pages($pdf));
            $this->assertStringStartsWith('%PDF-', $pdf->output());
            if (getenv('RECEIPT_VISUAL_ARTIFACTS')) {
                $dir = storage_path('app/receipt-visual');
                if (! is_dir($dir)) mkdir($dir, 0755, true);
                file_put_contents($dir.'/'.$nom.'.pdf', $pdf->output());
            }
        }
        // Un reçu court doit remplir les deux demi-pages, pas seulement le cas dense.
        $data['fraisLignes'] = $data['fraisLignes']->take(1);
        $data['paiement']->reference_paiement = null;
        $data['paiement']->tranche = null;
        $data['versementsAvant'] = collect($data['versementsAvant'])->take(1);
        $data['versementsApres'] = collect();
        $pdf = $renderer->composer($data, $normal)['pdf'];
        $this->assertSame(1, $renderer->pages($pdf));
        if (getenv('RECEIPT_VISUAL_ARTIFACTS')) {
            file_put_contents(storage_path('app/receipt-visual/court.pdf'), $pdf->output());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function donneesRecuChargé(): array
    {
        $etudiant = new ESBTPEtudiant;
        $etudiant->matricule = 'TRAY1107000002';
        $etudiant->nom = 'TRAORE';
        $etudiant->prenoms = 'YAFOUAN';
        $user = new User;
        $user->name = 'TRAORE ANGE NOELLE RICHMONDE KONAN';
        $etudiant->setRelation('user', $user);

        $filiere = new ESBTPFiliere;
        $filiere->name = 'RESSOURCES HUMAINES ET COMMUNICATION';
        $niveau = new ESBTPNiveauEtude;
        $niveau->name = 'BTS deuxième année';
        $annee = new ESBTPAnneeUniversitaire;
        $annee->name = '2026-2027';

        $inscription = new ESBTPInscription;
        $inscription->affectation_status = 'affecté';
        $inscription->setRelation('filiere', $filiere);
        $inscription->setRelation('niveauEtude', $niveau);
        $inscription->setRelation('anneeUniversitaire', $annee);

        $emetteur = new User;
        $emetteur->name = 'SALL AMINATA';

        $paiement = new ESBTPPaiement;
        $paiement->numero_recu = 'REC-2026-0008';
        $paiement->montant = 60000;
        $paiement->date_paiement = Carbon::parse('2026-10-22');
        $paiement->created_at = Carbon::parse('2026-10-22 11:21:00');
        $paiement->date_validation = Carbon::parse('2026-10-22');
        $paiement->validation_recorded_at = Carbon::parse('2026-10-22 11:21:00');
        $paiement->reference_paiement = 'REF-CAISSE-2026-0008';
        $paiement->status = 'validé';
        $paiement->mode_paiement = 'Espèces';
        $paiement->tranche = 'Première tranche';
        $paiement->setRelation('etudiant', $etudiant);
        $paiement->setRelation('inscription', $inscription);
        $paiement->setRelation('fraisCategory', null);
        $paiement->setRelation('creator', $emetteur);
        $paiement->setRelation('allocations', collect());

        $avant = new ESBTPPaiement;
        $avant->date_paiement = Carbon::parse('2026-09-01');
        $avant->montant = 40000;
        $avant->numero_recu = 'REC-2026-0007';

        $avantSecond = new ESBTPPaiement;
        $avantSecond->date_paiement = Carbon::parse('2026-10-21');
        $avantSecond->montant = 123000;
        $avantSecond->numero_recu = 'REC-2026-0006';

        $frais = collect([
            ['name' => 'FRAIS D\'iNSCRIPTION', 'checked' => true, 'in_kind' => false, 'restant' => 0, 'current' => true, 'non_configure' => false],
            ['name' => 'FRAIS DE TENUE', 'checked' => true, 'in_kind' => false, 'restant' => 0, 'current' => false, 'non_configure' => false],
            ['name' => 'SCOLARITE', 'checked' => false, 'in_kind' => false, 'restant' => 350000, 'current' => false, 'non_configure' => false],
            ['name' => 'PAQUET DE RAM', 'checked' => false, 'in_kind' => true, 'restant' => 0, 'current' => false, 'non_configure' => false],
            ['name' => 'CHEMISE CARTONNEE', 'checked' => false, 'in_kind' => true, 'restant' => 0, 'current' => false, 'non_configure' => false],
            ['name' => 'ASSURANCE', 'checked' => false, 'in_kind' => false, 'restant' => 0, 'current' => false, 'non_configure' => true],
        ]);

        return [
            'paiement' => $paiement,
            'settings' => [
                'school_name' => 'Institut Supérieur Louis Le Grand',
                'school_address' => 'Abidjan',
                'school_phone' => '01020304',
                'school_email' => 'contact@example.com',
                'show_logo' => false,
            ],
            'fraisLignes' => $frais,
            'resteAPayer' => 365000,
            'totalVerse' => 100000,
            'versementsAvant' => collect([$avantSecond, $avant]),
            'versementsApres' => collect(),
            'affectationLabel' => 'Affecté',
        ];
    }
}
