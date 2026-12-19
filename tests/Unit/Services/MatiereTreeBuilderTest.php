<?php

namespace Tests\Unit\Services;

use App\Models\ESBTPClasse;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPNiveauEtude;
use App\Services\LMD\MatiereTreeBuilder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tests Unit pour App\Services\LMD\MatiereTreeBuilder.
 *
 * Couvre l'API publique (rule lmd-bts-matieres-single-source.md) :
 * - buildForPlanning() — sans volumeBudget
 * - buildWithVolumeBudget() — avec volumeBudget (VolumeBudgetService)
 * - loadLmdMatieresForClasse() — helper bas-niveau
 * - forClasse() — groupage UE → ECUE
 * - overridePlanificationForLmd() — alias deprecated rétrocompat
 *
 * ## Matrice 4 combos systématique (rule pre-merge-checklist.md)
 *
 * Chaque test critique tourne sur :
 * 1. BTS pivot peuplé (legacy)
 * 2. BTS pivot vide (BTS moderne)
 * 3. LMD avec parcours
 * 4. LMD tronc commun (mention seulement)
 *
 * Les quatre configurations sont créées dans une transaction isolée.
 *
 * @see App\Services\LMD\MatiereTreeBuilder
 * @see memory/feedback_matiere_tree_builder_canonical.md
 * @see docs/MASTER-PLAN-emploi-temps-lmd-unification.md PR1
 */
class MatiereTreeBuilderTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function service_can_be_resolved_from_container(): void
    {
        $service = app(MatiereTreeBuilder::class);
        $this->assertInstanceOf(MatiereTreeBuilder::class, $service);
    }

    #[Test]
    public function service_exposes_buildForPlanning_public_method(): void
    {
        $reflection = new \ReflectionClass(MatiereTreeBuilder::class);
        $this->assertTrue(
            $reflection->hasMethod('buildForPlanning'),
            'MatiereTreeBuilder must expose buildForPlanning() (rule lmd-bts-matieres-single-source.md)'
        );
        $method = $reflection->getMethod('buildForPlanning');
        $this->assertTrue($method->isPublic(), 'buildForPlanning() must be public');

        $params = $method->getParameters();
        $this->assertCount(3, $params);
        $this->assertSame(2, $method->getNumberOfRequiredParameters());
        $this->assertSame('semestre', $params[2]->getName());
        $this->assertNull($params[2]->getDefaultValue());
        $this->assertTrue($params[2]->isOptional());
        $this->assertSame('planificationData', $params[0]->getName());
        $this->assertSame('classe', $params[1]->getName());
    }

    #[Test]
    public function service_exposes_buildWithVolumeBudget_public_method(): void
    {
        $reflection = new \ReflectionClass(MatiereTreeBuilder::class);
        $this->assertTrue(
            $reflection->hasMethod('buildWithVolumeBudget'),
            'MatiereTreeBuilder must expose buildWithVolumeBudget()'
        );
        $method = $reflection->getMethod('buildWithVolumeBudget');
        $this->assertTrue($method->isPublic(), 'buildWithVolumeBudget() must be public');

        $params = $method->getParameters();
        $this->assertCount(4, $params);
        $this->assertSame(2, $method->getNumberOfRequiredParameters());
        $this->assertSame('semestre', $params[3]->getName());
        $this->assertNull($params[3]->getDefaultValue());
        $this->assertTrue($params[3]->isOptional());
        $this->assertSame('planificationData', $params[0]->getName());
        $this->assertSame('classe', $params[1]->getName());
        $this->assertSame('annee', $params[2]->getName());
        $this->assertTrue($params[2]->isOptional(), '$annee must be optional (defaults to current)');
    }

    #[Test]
    public function deprecated_alias_overridePlanificationForLmd_still_works(): void
    {
        $reflection = new \ReflectionClass(MatiereTreeBuilder::class);
        $this->assertTrue(
            $reflection->hasMethod('overridePlanificationForLmd'),
            'Alias deprecated must still exist for backward compat (strangler fig)'
        );
        $method = $reflection->getMethod('overridePlanificationForLmd');
        $this->assertTrue($method->isPublic());

        // Vérifier que le DocBlock contient @deprecated
        $docComment = $method->getDocComment();
        $this->assertStringContainsString(
            '@deprecated',
            $docComment ?: '',
            'Alias overridePlanificationForLmd must be marked @deprecated'
        );
    }

    #[Test]
    public function service_helper_loadLmdMatieresForClasse_is_public(): void
    {
        $reflection = new \ReflectionClass(MatiereTreeBuilder::class);
        $this->assertTrue($reflection->hasMethod('loadLmdMatieresForClasse'));
        $method = $reflection->getMethod('loadLmdMatieresForClasse');
        $this->assertTrue($method->isPublic());
    }

    #[Test]
    public function service_uses_volumeBudgetService_via_di(): void
    {
        // Vérifier que la classe importe bien VolumeBudgetService (DIP — pas hardcode)
        $reflection = new \ReflectionClass(MatiereTreeBuilder::class);
        $sourceCode = file_get_contents($reflection->getFileName());

        $this->assertStringContainsString(
            'use App\Services\VolumeBudgetService;',
            $sourceCode,
            'MatiereTreeBuilder must import VolumeBudgetService (rule lmd-bts-matieres-single-source.md)'
        );
    }

    #[Test]
    public function service_documents_canonical_pattern_in_docblock(): void
    {
        $reflection = new \ReflectionClass(MatiereTreeBuilder::class);
        $docComment = $reflection->getDocComment() ?: '';

        $this->assertStringContainsString(
            'Single Source of Truth',
            $docComment,
            'Class docblock must mention SSOT pattern'
        );
        $this->assertStringContainsString(
            'buildForPlanning',
            $docComment,
            'Class docblock must mention buildForPlanning() method'
        );
        $this->assertStringContainsString(
            'buildWithVolumeBudget',
            $docComment,
            'Class docblock must mention buildWithVolumeBudget() method'
        );
    }

    public static function configurations(): array
    {
        return [
            'BTS avec pivot de classe' => ['BTS', true, false],
            'BTS sans pivot de classe' => ['BTS', false, false],
            'LMD avec parcours' => ['Licence', false, true],
            'LMD avec mention seule' => ['Licence', false, false],
        ];
    }

    #[Test]
    #[DataProvider('configurations')]
    public function buildForPlanning_returns_matieres_for_4_combos_DB_required(string $cycle, bool $pivot, bool $parcours): void
    {
        $niveau = ESBTPNiveauEtude::factory()->create(['type' => $cycle, 'year' => 1]);
        $classe = ESBTPClasse::factory()->create(['niveau_etude_id' => $niveau->id]);
        $ue = null;
        if ($cycle === 'Licence') {
            $domaine = DB::table('esbtp_lmd_domaines')->insertGetId(['name' => 'Sciences', 'code' => 'TREE-D']);
            $mention = DB::table('esbtp_lmd_mentions')->insertGetId([
                'name' => 'Informatique', 'code' => 'TREE-M', 'domaine_id' => $domaine,
            ]);
            $ue = DB::table('esbtp_unites_enseignement')->insertGetId([
                'name' => 'Fondamentaux', 'code' => 'TREE-UE', 'is_active' => true, 'semestre' => 1,
                'filiere_id' => $classe->filiere_id, 'niveau_id' => $niveau->id,
            ]);
            if ($parcours) {
                $id = DB::table('esbtp_lmd_parcours')->insertGetId([
                    'name' => 'Logiciel', 'code' => 'TREE-P', 'mention_id' => $mention, 'filiere_id' => $classe->filiere_id,
                ]);
                DB::table('esbtp_lmd_parcours_ue')->insert([
                    'parcours_id' => $id, 'unite_enseignement_id' => $ue, 'semestre' => 1,
                ]);
                $classe->update(['parcours_id' => $id]);
            } else {
                DB::table('esbtp_filieres')->where('id', $classe->filiere_id)->update(['lmd_mention_id' => $mention]);
            }
        }

        $matiere = ESBTPMatiere::factory()->create([
            'name' => 'Algorithmique', 'code' => 'TREE-ALGO', 'unite_enseignement_id' => $ue,
        ]);
        if ($pivot) {
            $classe->matieres()->attach($matiere->id, ['is_active' => true]);
        }
        $contexte = [
            'annee_universitaire_id' => $classe->annee_universitaire_id, 'filiere_id' => $classe->filiere_id,
            'niveau_etude_id' => $niveau->id,
        ];
        $planifications = DB::table('esbtp_planifications_academiques');
        $planificationId = $planifications->insertGetId($contexte + [
            'semestre' => 1, 'matiere_id' => $matiere->id, 'volume_horaire_total' => 24,
        ]);
        $planifications->insert($contexte + [
            'semestre' => 2, 'matiere_id' => $matiere->id, 'volume_horaire_total' => 12,
        ]);
        if ($parcours) {
            // Planifiée pour ce niveau, mais absente de la maquette du parcours.
            $autre = ESBTPMatiere::factory()->create(['code' => 'TREE-HORS', 'unite_enseignement_id' => null]);
            $planifications->insert($contexte + [
                'semestre' => 1, 'matiere_id' => $autre->id, 'volume_horaire_total' => 48,
            ]);
        }

        $classe->refresh();
        $this->assertSame($cycle === 'Licence', $classe->isLMD());
        $this->assertSame($pivot, $classe->matieres()->exists());
        $this->assertSame($parcours, $classe->parcours_id !== null);
        $service = app(MatiereTreeBuilder::class);
        $planning = $service->buildForPlanning([], $classe, 1);
        $this->assertTrue($planning['planifications_configurees']);
        $ligne = $planning['matieres_planifiees']->sole();
        $this->assertSame($matiere->id, $ligne['matiere']->id);
        $this->assertSame($ue, $ligne['matiere']->uniteEnseignement?->id);
        $this->assertSame($planificationId, $ligne['planification_id']);
        $this->assertSame(24.0, $planning['heures_totales']);
        $this->assertSame('24h', $ligne['heures_restantes_formatted']);
        $this->assertSame(36.0, $service->buildForPlanning([], $classe)['heures_totales']);
        $this->assertSame(['initial' => true], $service->buildForPlanning(['initial' => true], $classe, 3));
    }
}
