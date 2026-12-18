<?php

namespace Tests\Unit\Services\LMD;

use App\Models\ESBTPLMDResultatUE;
use App\Services\LMD\LmdAcademicRuleProfile;
use App\Services\LMDBulletinService;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Verrouille la compensation entre unites d'enseignement.
 *
 * Une unite sous le seuil dont la moyenne generale de l'etudiant atteint le seuil est
 * « acquise par compensation » : ses credits sont capitalises et son statut passe a APC.
 * Ce marquage est une ecriture groupee en base, donc ce fichier monte une base SQLite
 * en memoire (aucune migration, aucune base de l'etablissement) pour verifier que le
 * statut est reellement persiste, et pas seulement que le total de credits est bon.
 */
class LMDBulletinServiceCompensationTest extends TestCase
{
    private Capsule $base;

    private ?ConnectionResolverInterface $resolveurInitial = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Capsule::setAsGlobal() pose un resolveur de connexion global sur Eloquent :
        // on garde le precedent pour le rendre intact aux autres tests du meme processus.
        $this->resolveurInitial = Model::getConnectionResolver();

        $conteneur = new Container();
        Container::setInstance($conteneur);
        Facade::setFacadeApplication($conteneur);
        $conteneur->instance('app', $conteneur);

        $this->base = new Capsule($conteneur);
        $this->base->addConnection([
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $this->base->setAsGlobal();
        $this->base->bootEloquent();

        $this->base->schema()->create('esbtp_lmd_resultats_ues', function (Blueprint $table) {
            $table->id();
            $table->string('statut')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    protected function tearDown(): void
    {
        if ($this->resolveurInitial !== null) {
            Model::setConnectionResolver($this->resolveurInitial);
        } else {
            Model::unsetConnectionResolver();
        }

        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);

        parent::tearDown();
    }

    /** Construit le service avec les reglages d'une ecole donnee. */
    private function service(array $reglages = []): LMDBulletinService
    {
        $profil = new LmdAcademicRuleProfile(
            fn (string $cle, mixed $defaut = null): mixed => $reglages[$cle] ?? $defaut
        );

        return new LMDBulletinService($profil);
    }

    /**
     * Insere une ligne de resultat d'unite et renvoie l'objet que le service consomme.
     * Le statut initial est celui pose avant compensation (AQ ou NAQ).
     */
    private function resultatUe(int $id, ?float $moyenne, int $credit, string $statut): stdClass
    {
        $this->base->table('esbtp_lmd_resultats_ues')->insert([
            'id' => $id,
            'statut' => $statut,
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-01 00:00:00',
            'deleted_at' => null,
        ]);

        $resultat = new stdClass();
        $resultat->id = $id;
        $resultat->moyenne = $moyenne;
        $resultat->credit = $credit;

        return $resultat;
    }

    private function statutEnBase(int $id): ?string
    {
        return $this->base->table('esbtp_lmd_resultats_ues')->where('id', $id)->value('statut');
    }

    // Capitalisation des credits
    // ---------------------------------------------------------------------

    public function test_une_unite_au_dessus_du_seuil_capitalise_ses_credits(): void
    {
        $credits = $this->service()->appliquerCompensation(
            [$this->resultatUe(1, 12.0, 6, ESBTPLMDResultatUE::STATUT_NAQ), $this->resultatUe(2, 10.0, 4, ESBTPLMDResultatUE::STATUT_NAQ)],
            12.0
        );

        $this->assertSame(10, $credits);
    }

    public function test_une_unite_sous_le_seuil_ne_capitalise_rien_quand_la_moyenne_generale_est_insuffisante(): void
    {
        $credits = $this->service()->appliquerCompensation(
            [$this->resultatUe(1, 8.0, 6, ESBTPLMDResultatUE::STATUT_NAQ), $this->resultatUe(2, 9.5, 4, ESBTPLMDResultatUE::STATUT_NAQ)],
            8.6
        );

        $this->assertSame(0, $credits);
    }

    public function test_une_unite_sans_moyenne_est_ignoree_et_ne_capitalise_rien(): void
    {
        $credits = $this->service()->appliquerCompensation(
            [$this->resultatUe(1, null, 6, ESBTPLMDResultatUE::STATUT_NAQ), $this->resultatUe(2, 11.0, 4, ESBTPLMDResultatUE::STATUT_NAQ)],
            11.0
        );

        $this->assertSame(4, $credits);
    }

    public function test_la_compensation_desactivee_prive_l_unite_faible_de_ses_credits(): void
    {
        $service = $this->service(['lmd_compensation_inter_ue' => '0']);

        $credits = $service->appliquerCompensation(
            [$this->resultatUe(1, 14.0, 6, ESBTPLMDResultatUE::STATUT_NAQ), $this->resultatUe(2, 8.0, 4, ESBTPLMDResultatUE::STATUT_NAQ)],
            11.6
        );

        // Sans compensation, seule l'unite acquise directement compte.
        $this->assertSame(6, $credits);
    }

    // ---------------------------------------------------------------------
    // Le seuil de validation appartient a l'ecole
    // ---------------------------------------------------------------------

    public function test_relever_le_seuil_de_validation_declasse_une_unite_jusque_la_acquise(): void
    {
        $unites = [$this->resultatUe(1, 11.0, 6, ESBTPLMDResultatUE::STATUT_NAQ), $this->resultatUe(2, 9.0, 4, ESBTPLMDResultatUE::STATUT_NAQ)];

        // Seuil par defaut (10) : l'unite a 11 est acquise, celle a 9 ne l'est pas.
        // La moyenne generale (9.8) reste sous le seuil, aucune compensation ne joue.
        $this->assertSame(6, $this->service()->appliquerCompensation($unites, 9.8));

        // La meme ecole releve son seuil a 12 : plus aucune unite n'est acquise.
        $seuilReleve = $this->service(['lmd_validation_threshold' => '12']);
        $this->assertSame(0, $seuilReleve->appliquerCompensation($unites, 9.8));
    }

    public function test_l_ancienne_cle_de_seuil_reste_lue_pour_les_ecoles_qui_l_ont_renseignee(): void
    {
        $service = $this->service(['lmd_seuil_validation_ecue' => '11']);

        // 10.5 passait avec un seuil a 10, plus avec un seuil a 11.
        $this->assertSame(0, $service->appliquerCompensation([$this->resultatUe(1, 10.5, 6, ESBTPLMDResultatUE::STATUT_NAQ)], 10.5));
    }

    /**
     * Caracterisation d'un manque, pas d'une regle souhaitee.
     *
     * Le reglage « note eliminatoire » existe dans le profil de regles mais le service
     * de bulletin ne le consulte jamais : seul le service de deliberation du jury
     * l'applique. Une unite au-dessus du seuil capitalise donc ses credits meme si
     * sa moyenne est sous la note eliminatoire configuree. Si cette regle est un jour
     * branchee sur le bulletin, ce test doit echouer et etre reecrit.
     */
    public function test_la_note_eliminatoire_n_influence_pas_le_calcul_du_bulletin(): void
    {
        $service = $this->service(['lmd_note_eliminatoire' => '12']);

        $credits = $service->appliquerCompensation([$this->resultatUe(1, 11.0, 6, ESBTPLMDResultatUE::STATUT_NAQ)], 11.0);

        $this->assertSame(6, $credits);
    }

    public function test_une_unite_faible_est_acquise_par_compensation_et_marquee_en_base(): void
    {
        $unites = [
            $this->resultatUe(1, 14.0, 6, ESBTPLMDResultatUE::STATUT_AQ),
            $this->resultatUe(2, 8.0, 4, ESBTPLMDResultatUE::STATUT_NAQ),
        ];

        // Moyenne generale ponderee : (14 x 6 + 8 x 4) / 10 = 11.6, au-dessus du seuil.
        $credits = $this->service()->appliquerCompensation($unites, 11.6);

        $this->assertSame(10, $credits, 'Les credits de l\'unite compensee sont capitalises.');
        $this->assertSame(ESBTPLMDResultatUE::STATUT_AQ, $this->statutEnBase(1));
        $this->assertSame(ESBTPLMDResultatUE::STATUT_APC, $this->statutEnBase(2));
    }

    public function test_plusieurs_unites_faibles_sont_compensees_en_une_seule_ecriture(): void
    {
        $unites = [
            $this->resultatUe(1, 15.0, 10, ESBTPLMDResultatUE::STATUT_AQ),
            $this->resultatUe(2, 9.0, 5, ESBTPLMDResultatUE::STATUT_NAQ),
            $this->resultatUe(3, 7.5, 5, ESBTPLMDResultatUE::STATUT_NAQ),
        ];

        $credits = $this->service()->appliquerCompensation($unites, 11.75);

        $this->assertSame(20, $credits);
        $this->assertSame(ESBTPLMDResultatUE::STATUT_APC, $this->statutEnBase(2));
        $this->assertSame(ESBTPLMDResultatUE::STATUT_APC, $this->statutEnBase(3));
    }

    public function test_le_plancher_apc_laisse_7_5_naq_et_compense_8_5(): void
    {
        $unites = [
            $this->resultatUe(1, 14.0, 6, ESBTPLMDResultatUE::STATUT_AQ),
            $this->resultatUe(2, 7.5, 4, ESBTPLMDResultatUE::STATUT_NAQ),
            $this->resultatUe(3, 8.5, 4, ESBTPLMDResultatUE::STATUT_NAQ),
        ];

        $service = $this->service(['lmd_compensation_inter_ue_minimum' => '8']);
        $credits = $service->appliquerCompensation($unites, 11.0);

        $this->assertSame(10, $credits);
        $this->assertSame(ESBTPLMDResultatUE::STATUT_NAQ, $this->statutEnBase(2));
        $this->assertSame(ESBTPLMDResultatUE::STATUT_APC, $this->statutEnBase(3));
    }

    public function test_un_ancien_apc_devient_naq_apres_durcissement_du_plancher(): void
    {
        $unites = [
            $this->resultatUe(1, 14.0, 6, ESBTPLMDResultatUE::STATUT_AQ),
            $this->resultatUe(2, 7.5, 4, ESBTPLMDResultatUE::STATUT_APC),
        ];

        $service = $this->service([
            'lmd_compensation_inter_ue_minimum' => '10',
            'lmd_compensation_inter_ue' => '0',
        ]);

        $credits = $service->appliquerCompensation($unites, 11.4);

        $this->assertSame(6, $credits);
        $this->assertSame(ESBTPLMDResultatUE::STATUT_AQ, $this->statutEnBase(1));
        $this->assertSame(ESBTPLMDResultatUE::STATUT_NAQ, $this->statutEnBase(2));
    }

    public function test_sans_compensation_l_unite_faible_reste_non_acquise(): void
    {
        $unites = [
            $this->resultatUe(1, 14.0, 6, ESBTPLMDResultatUE::STATUT_AQ),
            $this->resultatUe(2, 8.0, 4, ESBTPLMDResultatUE::STATUT_NAQ),
        ];

        $service = $this->service(['lmd_compensation_inter_ue' => '0']);
        $credits = $service->appliquerCompensation($unites, 11.6);

        $this->assertSame(6, $credits);
        $this->assertSame(ESBTPLMDResultatUE::STATUT_NAQ, $this->statutEnBase(2));
    }

    public function test_l_ancienne_cle_de_compensation_desactive_toujours_la_compensation(): void
    {
        $unites = [
            $this->resultatUe(1, 14.0, 6, ESBTPLMDResultatUE::STATUT_AQ),
            $this->resultatUe(2, 8.0, 4, ESBTPLMDResultatUE::STATUT_APC),
        ];

        $this->assertSame(6, $this->service(['lmd_compensation_enabled' => '0'])->appliquerCompensation($unites, 11.6));
        $this->assertSame(ESBTPLMDResultatUE::STATUT_AQ, $this->statutEnBase(1));
        $this->assertSame(ESBTPLMDResultatUE::STATUT_NAQ, $this->statutEnBase(2));
    }

    public function test_une_moyenne_generale_sous_le_seuil_ne_compense_rien(): void
    {
        $unites = [
            $this->resultatUe(1, 9.5, 6, ESBTPLMDResultatUE::STATUT_NAQ),
            $this->resultatUe(2, 8.0, 4, ESBTPLMDResultatUE::STATUT_NAQ),
        ];

        $credits = $this->service()->appliquerCompensation($unites, 8.9);

        $this->assertSame(0, $credits);
        $this->assertSame(ESBTPLMDResultatUE::STATUT_NAQ, $this->statutEnBase(1));
        $this->assertSame(ESBTPLMDResultatUE::STATUT_NAQ, $this->statutEnBase(2));
    }

    public function test_relever_le_seuil_de_l_ecole_deplace_la_frontiere_de_la_compensation(): void
    {
        $unites = fn (): array => [
            $this->resultatUe(1, 11.0, 6, ESBTPLMDResultatUE::STATUT_AQ),
            $this->resultatUe(2, 9.0, 4, ESBTPLMDResultatUE::STATUT_NAQ),
        ];

        // Seuil par defaut (10) : moyenne generale 10.2, l'unite a 9 est compensee.
        $this->assertSame(10, $this->service()->appliquerCompensation($unites(), 10.2));
        $this->assertSame(ESBTPLMDResultatUE::STATUT_APC, $this->statutEnBase(2));

        // Meme dossier dans une ecole qui valide a 12 : plus rien n'est acquis.
        $this->base->table('esbtp_lmd_resultats_ues')->delete();
        $seuilReleve = $this->service(['lmd_validation_threshold' => '12']);

        $this->assertSame(0, $seuilReleve->appliquerCompensation($unites(), 10.2));
        $this->assertSame(ESBTPLMDResultatUE::STATUT_NAQ, $this->statutEnBase(2));
    }

    public function test_une_unite_sans_moyenne_n_est_ni_compensee_ni_touchee(): void
    {
        $unites = [
            $this->resultatUe(1, 14.0, 6, ESBTPLMDResultatUE::STATUT_AQ),
            $this->resultatUe(2, null, 4, ESBTPLMDResultatUE::STATUT_NAQ),
        ];

        $credits = $this->service()->appliquerCompensation($unites, 14.0);

        $this->assertSame(6, $credits, 'Une unite non evaluee n\'apporte aucun credit.');
        $this->assertSame(ESBTPLMDResultatUE::STATUT_NAQ, $this->statutEnBase(2));
    }

    public function test_une_unite_archivee_n_est_pas_remarquee_par_la_mise_a_jour_groupee(): void
    {
        $unites = [
            $this->resultatUe(1, 14.0, 6, ESBTPLMDResultatUE::STATUT_AQ),
            $this->resultatUe(2, 8.0, 4, ESBTPLMDResultatUE::STATUT_NAQ),
        ];

        $this->base->table('esbtp_lmd_resultats_ues')
            ->where('id', 2)
            ->update(['deleted_at' => '2026-02-01 00:00:00']);

        $credits = $this->service()->appliquerCompensation($unites, 11.6);

        // Le total de credits ignore l'archivage (il se calcule en memoire),
        // mais la ligne archivee n'est pas reecrite en base.
        $this->assertSame(10, $credits);
        $this->assertSame(ESBTPLMDResultatUE::STATUT_NAQ, $this->statutEnBase(2));
    }
}
