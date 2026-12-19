<?php

namespace Tests\Unit\Paiements;

use App\Helpers\SettingsHelper;
use App\Services\Paiements\LogoRecu;
use App\Services\Paiements\ReceiptPdf;
use App\Services\Paiements\ReceiptSample;
use App\Support\ReceiptPrintProfile;
use App\Support\ReceiptPrintSettings;
use App\Support\ReceiptTemplate;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Les deux modèles de reçu : même contenu financier, même moteur, préférences séparées. */
final class RecuModelesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        foreach (array_replace(SettingsHelper::getPdfDefaults(), [
            'pdf_signature_director' => '', 'pdf_signature_secretary' => '', 'school_logo' => '',
        ]) as $cle => $valeur) {
            Cache::put('setting_'.$cle, $valeur, 600);
        }
    }

    /** @return array<string, array{0: ReceiptTemplate, 1: string, 2: int}> modèle, cas, adaptation la plus forte admise */
    public static function recus(): array
    {
        return [
            'classique court' => [ReceiptTemplate::Classic, 'court', 0],
            'classique normal' => [ReceiptTemplate::Classic, 'normal', 0],
            'classique chargé' => [ReceiptTemplate::Classic, 'charge', 3],
            'classique très ventilé' => [ReceiptTemplate::Classic, 'ventile', 3],
            'moderne très ventilé' => [ReceiptTemplate::Modern, 'ventile', 3],
            'classique polices maximales' => [ReceiptTemplate::Classic, 'grand', 1],
            'moderne court' => [ReceiptTemplate::Modern, 'court', 0],
            'moderne normal' => [ReceiptTemplate::Modern, 'normal', 0],
            'moderne chargé' => [ReceiptTemplate::Modern, 'charge', 3],
            'moderne grandes polices' => [ReceiptTemplate::Modern, 'grand', 3],
        ];
    }

    #[DataProvider('recus')]
    public function test_chaque_modele_remplit_les_deux_demi_pages(ReceiptTemplate $template, string $cas, int $adaptationMax): void
    {
        $resultat = app(ReceiptPdf::class)->composer($this->donnees($cas), $this->preferences($template, $cas), $template);

        // composer() refuse toute feuille dont la découpe ou les marges sont hors tolérance.
        $this->assertSame(1, app(ReceiptPdf::class)->pages($resultat['pdf']));
        $this->assertLessThanOrEqual($adaptationMax, $resultat['adaptation']);
        if (getenv('RECEIPT_VISUAL_ARTIFACTS')) {
            $dossier = storage_path('app/receipt-visual');
            is_dir($dossier) || mkdir($dossier, 0755, true);
            file_put_contents($dossier.'/'.$template->value.'-'.$cas.'.pdf', $resultat['pdf']->output());
        }
    }

    public function test_une_imputation_unique_prime_sur_le_frais_designe_sur_les_deux_exemplaires(): void
    {
        $data = $this->donnees('court');
        $data['recuVentilation'] = collect([['nom' => 'Scolarité réellement servie', 'montant' => 60000]]);
        foreach (ReceiptTemplate::cases() as $template) {
            $html = view('esbtp.paiements.recu', $data + ['receiptTemplate' => $template])->render();
            $this->assertSame(2, substr_count($html, 'Scolarité réellement servie'), $template->value);
        }
    }

    public function test_les_deux_modeles_impriment_les_memes_donnees(): void
    {
        $data = $this->donnees('charge');
        $data['paiement']->mode_paiement = 'prise_en_charge';
        $data['paiement']->organisme_financeur_libelle = 'Fondation pour la réussite des étudiants';
        foreach (ReceiptTemplate::cases() as $template) {
            $html = view('esbtp.paiements.recu', $data + ['receiptTemplate' => $template])->render();
            foreach ([
                'DEMO-0001', 'RESSOURCES HUMAINES ET COMMUNICATION', 'BTS deuxième année', '60 000', 'Soixante mille', '365 000 FCFA', '100 000 FCFA',
                'Prise en charge – Fondation pour la réussite des étudiants', 'Scolarité du premier semestre : 40 000',
                'Fournitures pédagogiques : 20 000', 'Ventilation rectifiée le 01/11/2026', 'REF-CAISSE-2026-0008', 'Première tranche',
                'Saisi le 22/10/2026 à 11:21', 'Validé le 22/10/2026 à 11:21', 'CHEMISE CARTONNEE', 'exempté', 'Signature et Cachet',
            ] as $texte) {
                $this->assertSame(2, substr_count($html, $texte), $template->value.' : « '.$texte.' » attendu sur chaque exemplaire');
            }
            $this->assertStringNotContainsString('overflow', $html);
        }
    }

    public function test_un_recu_impossible_est_refuse_dans_les_deux_modeles(): void
    {
        $data = $this->donnees('normal');
        $data['fraisLignes'] = collect(range(1, 150))->map(fn ($i) => ['name' => 'Frais numéro '.$i, 'checked' => false, 'restant' => 1000]);
        foreach (ReceiptTemplate::cases() as $template) {
            try {
                app(ReceiptPdf::class)->composer($data, ReceiptPrintSettings::defaults($template), $template);
                $this->fail('Un reçu qui ne tient pas ne doit jamais être délivré.');
            } catch (HttpException $e) {
                $this->assertSame(422, $e->getStatusCode());
            }
        }
    }

    public function test_le_classique_borne_les_polices_sans_toucher_au_moderne(): void
    {
        $classique = ReceiptPrintSettings::fields(ReceiptTemplate::Classic);
        $moderne = ReceiptPrintSettings::fields();
        $this->assertSame(array_keys($moderne), array_keys($classique));
        foreach ($classique as $cle => $champ) {
            if (str_starts_with($cle, 'font_')) {
                $this->assertGreaterThanOrEqual(7, $champ['min'], $cle);
                $this->assertLessThan($moderne[$cle]['max'], $champ['max'], $cle);
            }
        }
        $this->assertSame([14, 18], [$moderne['font_student']['max'], $moderne['font_amount']['max']]);
        $grand = array_replace(ReceiptPrintSettings::defaults(ReceiptTemplate::Classic), ['font_student' => 14]);
        $this->assertNull(ReceiptPrintSettings::valider($grand, ReceiptTemplate::Classic));
        foreach (ReceiptTemplate::cases() as $template) {
            $this->assertNotNull(ReceiptPrintSettings::valider(ReceiptPrintSettings::defaults($template), $template));
            $this->assertNotNull(ReceiptPrintSettings::valider(ReceiptPrintSettings::minimumLisible(ReceiptPrintSettings::defaults($template), $template), $template));
        }
    }

    public function test_chaque_modele_garde_ses_preferences(): void
    {
        $moderne = array_replace(ReceiptPrintSettings::defaults(), ['font_student' => 13]);
        $classique = array_replace(ReceiptPrintSettings::defaults(ReceiptTemplate::Classic), ['font_student' => 9]);

        // Profil enregistré avant l'arrivée du modèle classique.
        $profil = ReceiptPrintProfile::decode(json_encode($moderne));
        $this->assertSame(ReceiptTemplate::Modern, $profil->active);
        $this->assertSame(array_map('floatval', $moderne), $profil->valeurs());

        $profil = ReceiptPrintProfile::decode($profil->avec(ReceiptTemplate::Classic, $classique)->json());
        $this->assertSame(ReceiptTemplate::Classic, $profil->active);
        $this->assertSame(9.0, $profil->valeurs()['font_student']);
        $this->assertSame(13.0, $profil->valeurs(ReceiptTemplate::Modern)['font_student']);
    }

    public function test_un_profil_altere_est_refuse(): void
    {
        $valide = json_decode(ReceiptPrintProfile::defaut()->json(), true);
        $this->assertNotNull(ReceiptPrintProfile::decode(json_encode($valide)));
        $horsBornes = $valide;
        $horsBornes['profiles']['classic']['font_amount'] = 18;
        $incomplet = $valide;
        unset($incomplet['profiles']['classic']);
        foreach ([
            $horsBornes, $incomplet,
            array_replace($valide, ['active_template' => '../../etc/passwd']),
            array_replace($valide, ['active_template' => ['classic']]),
            array_replace($valide, ['version' => 3]),
            $valide + ['intrus' => 1],
            ['signature_space' => 1], [],
        ] as $altere) {
            $this->assertNull(ReceiptPrintProfile::decode(json_encode($altere)));
        }
        $this->assertNull(ReceiptPrintProfile::decode('pas du json'));
    }

    private function preferences(ReceiptTemplate $template, string $cas): array
    {
        $defauts = ReceiptPrintSettings::defaults($template);
        if ($cas !== 'grand') {
            return $defauts;
        }
        if ($template === ReceiptTemplate::Modern) {
            return array_replace($defauts, ['font_student' => 12, 'font_amount' => 16, 'font_number' => 14, 'font_filiere' => 10]);
        }

        return collect(ReceiptPrintSettings::fields($template))
            ->map(fn ($champ, $cle) => str_starts_with($cle, 'font_') ? $champ['max'] : $champ['default'])->all();
    }

    private function donnees(string $cas): array
    {
        $logo = app(LogoRecu::class)->preparer('images/LOGO-KLASSCI-PNG.png', true, true);
        $data = app(ReceiptSample::class)->donnees([
            'school_name' => 'Institut supérieur de démonstration', 'school_address' => 'Abidjan, Cocody',
            'school_phone' => '+225 01 02 03 04 05', 'school_email' => 'contact@example.com',
            'show_logo' => true, 'logo_base64' => $logo['entete'], 'logo_watermark_base64' => $logo['filigrane'],
        ]);
        if ($cas === 'court') {
            $data['fraisLignes'] = $data['fraisLignes']->take(1);
            $data['paiement']->reference_paiement = null;
            $data['paiement']->tranche = null;
            $data['versementsAvant'] = collect();
        }
        if ($cas === 'ventile') {
            $data['recuVentilation'] = collect(range(1, 8))->map(fn ($i) => ['nom' => 'Frais de démonstration '.$i, 'montant' => 7500]);
        }
        if ($cas === 'charge') {
            $data['paiement']->ventilation_rectifiee_le = Carbon::parse('2026-11-01');
            $data['paiement']->etudiant->prenoms = 'MARIE ANGE NOËLLE RICHMONDE ÉPOUSE DE DÉMONSTRATION';
            $data['recuVentilation'] = collect([
                ['nom' => 'Scolarité du premier semestre', 'montant' => 40000],
                ['nom' => 'Fournitures pédagogiques', 'montant' => 20000],
            ]);
            $data['fraisLignes'] = $data['fraisLignes']->concat(collect(range(1, 6))
                ->map(fn ($i) => ['name' => 'FRAIS COMPLÉMENTAIRE '.$i, 'checked' => false, 'in_kind' => false, 'restant' => 5000 * $i, 'current' => false, 'non_configure' => false]));
            $data['versementsApres'] = $data['versementsAvant'];
        }

        return $data;
    }
}
