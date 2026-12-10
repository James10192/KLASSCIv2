<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\Feature\Bts\Concerns\AvecResultatsLegacy;
use Tests\TestCase;

class ResultatsNormaliserPeriodesTest extends TestCase
{
    use AvecResultatsLegacy, MonteUneClasseBts, RefreshDatabase;

    private function dossier(): array
    {
        $this->monterLaClasse();
        $eleve = $this->etudiantInscrit();
        $matiere = $this->matiereConfiguree();
        $acteur = User::findOrFail(1);
        $acteur->assignRole(Role::findOrCreate('superAdmin', 'web'));
        $args = ['--etudiant' => (string) $eleve->id, '--classe' => (string) $this->classe->id,
            '--annee' => (string) $this->annee->id];
        $base = ['etudiant_id' => $eleve->id, 'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id, 'matiere_id' => $matiere->id,
            'periode' => '1', 'moyenne' => 0, 'coefficient' => 2];

        return [$args, $base, $acteur];
    }

    private function appel(array $args, int $code = 0): array
    {
        self::assertSame($code, Artisan::call('resultats:normaliser-periodes', $args));

        return json_decode(trim(Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_simulation_et_application_preservent_valeur_id_et_archives(): void
    {
        [$args, $base, $acteur] = $this->dossier();
        $id = DB::table('esbtp_resultats')->insertGetId($base);
        $archive = DB::table('esbtp_resultats')->insertGetId($base + ['archived_at' => now()]);
        $supprime = DB::table('esbtp_resultats')->insertGetId($base + ['deleted_at' => now()]);
        $avant = DB::table('esbtp_resultats')->orderBy('id')->get()->toArray();
        $plan = $this->appel($args);
        self::assertSame(1, $plan['alias']);
        self::assertSame('simulation', $plan['statut']);
        self::assertEquals($avant, DB::table('esbtp_resultats')->orderBy('id')->get()->toArray());
        $options = $args + ['--appliquer' => true, '--empreinte' => $plan['empreinte'],
            '--acteur' => (string) $acteur->id, '--motif' => 'Régularisation validée en recette'];
        $r = $this->appel($options);
        self::assertSame(1, $r['modifiees']);
        $this->assertDatabaseHas('esbtp_resultats', ['id' => $id, 'periode' => 'semestre1',
            'moyenne' => 0, 'coefficient' => 2, 'updated_by' => $acteur->id]);
        $this->assertDatabaseHas('esbtp_resultats', ['id' => $archive, 'periode' => '1']);
        $this->assertDatabaseHas('esbtp_resultats', ['id' => $supprime, 'periode' => '1']);
        self::assertSame('plan_perime', $this->appel($options, 1)['statut']);
        self::assertSame(0, $this->appel($args)['alias']);
    }

    public function test_conflit_et_plan_perime_ne_modifient_rien(): void
    {
        [$args, $base, $acteur] = $this->dossier();
        $id = DB::table('esbtp_resultats')->insertGetId($base);
        $plan = $this->appel($args);
        $options = $args + ['--appliquer' => true, '--empreinte' => $plan['empreinte'],
            '--acteur' => (string) $acteur->id, '--motif' => 'Régularisation validée en recette'];
        DB::table('esbtp_resultats')->where('id', $id)->update(['moyenne' => 12]);
        self::assertSame('plan_perime', $this->appel($options, 1)['statut']);
        $this->avecResultatsLegacy(function () use ($args, $base, $options): void {
            DB::table('esbtp_resultats')->insert($base);
            DB::table('esbtp_resultats')->insert(array_replace($base, ['periode' => 'semestre1', 'moyenne' => 12]));
            $avant = DB::table('esbtp_resultats')->orderBy('id')->get()->toArray();
            self::assertSame(1, $this->appel($args, 1)['conflits']);
            self::assertSame('conflit', $this->appel($options, 1)['statut']);
            self::assertEquals($avant, DB::table('esbtp_resultats')->orderBy('id')->get()->toArray());
        });
        $this->artisan('resultats:normaliser-periodes', $args + ['--appliquer' => true])->assertExitCode(2);
    }
}
