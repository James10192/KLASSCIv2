<?php

namespace Tests\Feature\Students;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPBulletin;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPInscription;
use App\Models\ESBTPLMDBulletin;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPNiveauEtude;
use App\Models\ESBTPResultat;
use App\Services\EtudiantAcademicJourneyPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EtudiantAcademicJourneyPresenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_presents_flat_bts_lmd_and_result_rows_from_the_production_path(): void
    {
        $etudiant = ESBTPEtudiant::factory()->create();

        [$btsBulletinClasse, $btsBulletinAnnee] = $this->makeClasse('BTS', 1, '2023-2024');
        $btsResultatClasse = $this->makeClasseForAnnee('BTS', 2, $btsBulletinAnnee);
        [$lmdClasse, $lmdAnnee] = $this->makeClasse('Licence', 3, '2025-2026');

        $this->inscrire($etudiant, $btsBulletinClasse, $btsBulletinAnnee, '2023-09-10');
        $this->inscrire($etudiant, $btsResultatClasse, $btsBulletinAnnee, '2023-09-11');
        $this->inscrire($etudiant, $lmdClasse, $lmdAnnee, '2025-09-10');

        ESBTPBulletin::factory()->create([
            'etudiant_id' => $etudiant->id,
            'classe_id' => $btsBulletinClasse->id,
            'annee_universitaire_id' => $btsBulletinAnnee->id,
            'periode' => 'semestre1',
            'moyenne_generale' => 12.5,
        ]);

        ESBTPResultat::create([
            'etudiant_id' => $etudiant->id,
            'classe_id' => $btsResultatClasse->id,
            'matiere_id' => ESBTPMatiere::factory()->create()->id,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $btsBulletinAnnee->id,
            'moyenne' => 14,
            'coefficient' => 2,
        ]);

        ESBTPBulletin::factory()->create([
            'etudiant_id' => $etudiant->id,
            'classe_id' => $btsBulletinClasse->id,
            'annee_universitaire_id' => $lmdAnnee->id,
            'periode' => 'semestre1',
            'moyenne_generale' => 19.5,
        ]);

        ESBTPLMDBulletin::create([
            'etudiant_id' => $etudiant->id,
            'classe_id' => $lmdClasse->id,
            'annee_universitaire_id' => $lmdAnnee->id,
            'semestre' => 5,
            'moyenne_generale' => 13,
            'credits_capitalises' => 30,
            'credits_totaux' => 30,
        ]);

        $journey = app(EtudiantAcademicJourneyPresenter::class)->present($etudiant->fresh());

        // Le bilan BTS officiel a remplacé le repli sur la moyenne brute :
        // un bulletin seul ne suffit plus et un seul semestre est provisoire.
        $this->assertSame(['Aucun résultat', 'Moyenne provisoire (un semestre)', 'Bulletins LMD'], $journey['items']->pluck('metrics.source')->all());
        $this->assertNull($journey['items'][0]['metrics']['moyenne']);
        $bilan = app(\App\Domain\Bulletins\BilanAnnuelBts::class)->pour(
            (int) $etudiant->id, (int) $btsResultatClasse->id, (int) $btsBulletinAnnee->id
        );
        $this->assertTrue($bilan['provisoire']);
        $this->assertNotNull($bilan['moyenne']);
        $this->assertSame((float) $bilan['moyenne'], (float) $journey['items'][1]['metrics']['moyenne']);
        $this->assertSame(13.0, (float) $journey['items'][2]['metrics']['moyenne']);
    }

    public function test_bulletins_lmd_de_fiche_reutilises_sans_melanger_classes_annees_ni_etudiants(): void
    {
        $etudiant = ESBTPEtudiant::factory()->create();
        $autre = ESBTPEtudiant::factory()->create();
        [$c1, $a1] = $this->makeClasse('Licence', 1, '2023-2024');
        [$c2, $a2] = $this->makeClasse('Licence', 2, '2024-2025');
        $c3 = $this->makeClasseForAnnee('Licence', 3, $a2);
        $creer = fn ($etu, $classe, $annee, $semestre, $moyenne) => ESBTPLMDBulletin::create([
            'etudiant_id' => $etu->id,
            'classe_id' => $classe->id,
            'annee_universitaire_id' => $annee->id,
            'semestre' => $semestre,
            'moyenne_generale' => $moyenne,
            'credits_totaux' => 30,
            'credits_capitalises' => 15,
        ]);
        $s2 = $creer($etudiant, $c1, $a1, 2, 0);
        $s1 = $creer($etudiant, $c1, $a1, 1, 10);
        $s3 = $creer($etudiant, $c2, $a2, 3, 12);
        $croise = $creer($etudiant, $c1, $a2, 1, 19);
        $creer($autre, $c1, $a1, 1, 18);
        $creer($etudiant, $c3, $a2, 5, 20);
        $creer($etudiant, $c2, $a2, 4, 16)->delete();

        $lecteur = app(\App\Services\LMD\BulletinsFicheEtudiant::class);
        $db = \Illuminate\Support\Facades\DB::connection();
        $db->enableQueryLog();
        $db->flushQueryLog();
        try {
            $lot = $lecteur->charger((int) $etudiant->id, [$c1->id, $c2->id, $c1->id]);
            $this->assertCount(1, $db->getQueryLog());
            $this->assertEqualsCanonicalizing([$s1->id, $s2->id, $s3->id, $croise->id], $lot->modelKeys());
            $db->flushQueryLog();
            $annee1 = $lecteur->pourClasseAnnee($lot, $c1->id, $a1->id);
            $this->assertSame([$s1->id, $s2->id], $annee1->modelKeys());
            $this->assertSame([$s3->id], $lecteur->pourClasseAnnee($lot, $c2->id, $a2->id)->modelKeys());
            $this->assertTrue($lecteur->pourClasseAnnee($lot, $c2->id, $a1->id)->isEmpty());
            $this->assertSame(5.0, \App\Services\LMD\AgregatDeLaPeriode::moyenne(
                \App\Services\LMD\AgregatDeLaPeriode::parSemestre($annee1)));
            $this->assertTrue($lecteur->charger((int) $etudiant->id, [])->isEmpty());
            $this->assertCount(0, $db->getQueryLog());
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
    }

    /**
     * @return array{0: ESBTPClasse, 1: ESBTPAnneeUniversitaire}
     */
    private function makeClasse(string $type, int $year, string $anneeName): array
    {
        [$startYear, $endYear] = array_map('intval', explode('-', $anneeName));
        $annee = ESBTPAnneeUniversitaire::factory()->create([
            'name' => $anneeName,
            'start_date' => "{$startYear}-09-01",
            'end_date' => "{$endYear}-07-31",
        ]);
        return [
            $this->makeClasseForAnnee($type, $year, $annee),
            $annee,
        ];
    }

    private function makeClasseForAnnee(string $type, int $year, ESBTPAnneeUniversitaire $annee): ESBTPClasse
    {
        $filiere = ESBTPFiliere::factory()->create();
        $niveau = ESBTPNiveauEtude::factory()->create([
            'name' => "{$type} {$year}",
            'type' => $type,
            'year' => $year,
        ]);

        return ESBTPClasse::factory()->create([
            'filiere_id' => $filiere->id,
            'niveau_etude_id' => $niveau->id,
            'annee_universitaire_id' => $annee->id,
            'systeme_academique' => $type === 'BTS' ? 'BTS' : 'LMD',
        ]);
    }

    private function inscrire(ESBTPEtudiant $etudiant, ESBTPClasse $classe, ESBTPAnneeUniversitaire $annee, string $date): void
    {
        ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id,
            'filiere_id' => $classe->filiere_id,
            'niveau_id' => $classe->niveau_etude_id,
            'classe_id' => $classe->id,
            'annee_universitaire_id' => $annee->id,
            'date_inscription' => $date,
        ]);
    }
}
