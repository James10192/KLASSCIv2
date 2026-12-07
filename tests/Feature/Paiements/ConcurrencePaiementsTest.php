<?php

namespace Tests\Feature\Paiements;

use App\Domain\Comptabilite\Paiements\Actions\RejeterPaiement;
use App\Domain\Comptabilite\Paiements\Actions\SupprimerPaiement;
use App\Domain\Comptabilite\Paiements\Actions\ValiderPaiement;
use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\PaywallMiddleware;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Deux agents au même instant, sur deux vraies connexions SQL.
 *
 * Sans transaction de test : la seconde connexion doit voir les lignes. Tout ce
 * que le test crée est donc noté, puis effacé.
 */
class ConcurrencePaiementsTest extends TestCase
{
    private Connection $autreAgent;

    /** @var list<array{string, string, mixed}> */
    private array $crees = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            CheckInstalled::class,
            EnsureInstalled::class,
            PaywallMiddleware::class,
        ]);

        Event::listen('eloquent.created: *', function (string $evenement, array $donnees) {
            $modele = $donnees[0];
            if (! $modele instanceof Permission) {
                $this->crees[] = [$modele->getTable(), $modele->getKeyName(), $modele->getKey()];
            }
        });

        config(['database.connections.autre_agent' => config('database.connections.'.config('database.default'))]);
        $this->autreAgent = DB::connection('autre_agent');
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
    }

    protected function tearDown(): void
    {
        while ($this->autreAgent->transactionLevel() > 0) {
            $this->autreAgent->rollBack();
        }
        $this->autreAgent->disconnect();

        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        foreach (array_reverse($this->crees) as [$table, $cle, $id]) {
            DB::table($table)->where($cle, $id)->delete();
            if ($table === 'users') {
                DB::table('model_has_permissions')->where('model_id', $id)->delete();
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS = 1');

        parent::tearDown();
    }

    public function test_un_encaissement_attend_celui_qui_est_en_cours_puis_relit_le_solde(): void
    {
        [$inscription, $frais, $agent] = $this->dossier(100000);
        $this->actingAs($agent);
        $saisie = [
            'etudiant_id' => $inscription->etudiant_id, 'inscription_id' => $inscription->id,
            'frais_category_id' => $frais->id, 'montant' => 100000,
            'date_paiement' => now()->toDateString(), 'mode_paiement' => 'Wave',
        ];

        // L'autre caisse tient l'inscription et y solde la dette.
        $this->autreAgent->beginTransaction();
        $this->autreAgent->table('esbtp_inscriptions')->where('id', $inscription->id)->lockForUpdate()->first();
        $this->versementDeLAutreCaisse($inscription, $frais, 100000);

        $this->assertGreaterThanOrEqual(400, $this->postJson(route('esbtp.paiements.store'), $saisie)->status());
        $this->assertSame(0, ESBTPPaiement::where('inscription_id', $inscription->id)->count(), 'Rien ne passe pendant que l’autre caisse écrit.');

        $this->autreAgent->commit();
        $this->postJson(route('esbtp.paiements.store'), $saisie)->assertUnprocessable();
        $this->assertSame(100000.0, (float) ESBTPPaiement::where('inscription_id', $inscription->id)->sum('montant'));
    }

    public function test_validation_rejet_et_suppression_ne_se_croisent_pas(): void
    {
        [$inscription, $frais, $agent] = $this->dossier(100000);
        $paiement = ESBTPPaiement::factory()->pour($inscription)->surCategorie($frais->id)->enAttente()->montant(10000)->create(['mode_paiement' => 'wave']);

        // L'autre agent valide ; son écriture n'est pas encore enregistrée.
        $this->autreAgent->beginTransaction();
        $this->autreAgent->table('esbtp_paiements')->where('id', $paiement->id)->lockForUpdate()->first();
        $this->autreAgent->table('esbtp_paiements')->where('id', $paiement->id)->update(['status' => 'validé']);

        $gestes = [
            'rejet' => fn () => app(RejeterPaiement::class)->execute($paiement, $agent, 'Pièce justificative absente'),
            'validation' => fn () => app(ValiderPaiement::class)->execute($paiement, $agent, false),
            'suppression' => fn () => app(SupprimerPaiement::class)->execute($paiement, $agent, 'Saisie en double au guichet'),
        ];
        foreach ($gestes as $nom => $geste) {
            try {
                $geste();
                $this->fail("Le geste « {$nom} » n'a pas attendu le verrou.");
            } catch (QueryException $e) {
                $this->assertSame(1205, $e->errorInfo[1], $nom);
            }
        }

        $this->autreAgent->commit();
        foreach (['rejet', 'validation'] as $nom) {
            try {
                $gestes[$nom]();
                $this->fail("Le geste « {$nom} » a écrasé une validation.");
            } catch (\DomainException) {
                $this->assertSame('validé', $paiement->fresh()->status);
            }
        }
    }

    private function dossier(float $montant): array
    {
        $agent = User::factory()->create(['must_change_password' => false, 'password_changed_at' => now()]);
        foreach (['admin.access', 'module.caisse.access', 'paiements.create'] as $nom) {
            $agent->givePermissionTo(Permission::findOrCreate($nom, 'web'));
        }
        $inscription = ESBTPInscription::factory()->create();
        $frais = ESBTPFraisCategory::factory()->create();
        ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $inscription->id, 'frais_category_id' => $frais->id, 'amount' => $montant,
        ]);

        return [$inscription, $frais, $agent];
    }

    private function versementDeLAutreCaisse(ESBTPInscription $inscription, ESBTPFraisCategory $frais, float $montant): void
    {
        $ligne = ESBTPPaiement::factory()->pour($inscription)->surCategorie($frais->id)->enAttente()->montant($montant)
            ->make(['mode_paiement' => 'wave', 'created_at' => now(), 'updated_at' => now()])->getAttributes();
        $this->crees[] = ['esbtp_paiements', 'id', $this->autreAgent->table('esbtp_paiements')->insertGetId($ligne)];
    }
}
