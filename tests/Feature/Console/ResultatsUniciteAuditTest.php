<?php

namespace Tests\Feature\Console;

use App\Models\ESBTPClasse;
use App\Models\ESBTPResultat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\Feature\Bts\Concerns\AvecResultatsLegacy;
use Tests\TestCase;

class ResultatsUniciteAuditTest extends TestCase
{
    use AvecResultatsLegacy, MonteUneClasseBts, RefreshDatabase;

    public function test_le_diagnostic_compte_les_doublons_actifs_sans_modifier_les_donnees(): void
    {
        $this->monterLaClasse();
        $a = $this->etudiantInscrit();
        $b = $this->etudiantInscrit();
        $matiere = $this->matiereConfiguree();
        $autreClasse = ESBTPClasse::factory()->create([
            'filiere_id' => $this->filiere->id,
            'niveau_etude_id' => $this->niveau->id,
            'annee_universitaire_id' => $this->annee->id,
        ]);
        $base = [
            'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id,
            'matiere_id' => $matiere->id,
            'periode' => 'semestre1', 'coefficient' => 2, 'moyenne' => 0,
        ];

        $this->avecResultatsLegacy(function () use ($base, $a, $b, $autreClasse): void {
            // Reproduire les anomalies que l'ancien index nullable permet.
            DB::table('esbtp_resultats')->insert($base + ['etudiant_id' => $a->id]);
            DB::table('esbtp_resultats')->insert(array_replace($base, ['etudiant_id' => $a->id, 'moyenne' => 13]));
            DB::table('esbtp_resultats')->insert($base + ['etudiant_id' => $b->id]);
            DB::table('esbtp_resultats')->insert($base + ['etudiant_id' => $b->id, 'deleted_at' => now()]);
            DB::table('esbtp_resultats')->insert($base + ['etudiant_id' => $b->id, 'archived_at' => now()]);
            DB::table('esbtp_resultats')->insert(array_replace($base, ['etudiant_id' => $a->id, 'classe_id' => $autreClasse->id]));
            DB::table('esbtp_resultats')->insert(array_replace($base, ['etudiant_id' => $a->id, 'classe_id' => $autreClasse->id]));
            $avant = DB::table('esbtp_resultats')->orderBy('id')->get()->toArray();

            $this->artisan('resultats:audit-unicite', [
                '--annee' => (string) $this->annee->id, '--classe' => (string) $this->classe->id, '--json' => true,
            ])->expectsOutput(json_encode([
                'annee_universitaire_id' => (int) $this->annee->id,
                'classe_id' => (int) $this->classe->id,
                'groupes_doublons' => 1, 'lignes_concernees' => 2,
                'lignes_excedentaires' => 1, 'groupes_contradictoires' => 1,
            ]))->assertExitCode(1);

            $this->artisan('resultats:audit-unicite', [
                '--annee' => (string) $this->annee->id, '--json' => true,
            ])->expectsOutput(json_encode([
                'annee_universitaire_id' => (int) $this->annee->id,
                'classe_id' => null, 'groupes_doublons' => 2, 'lignes_concernees' => 4,
                'lignes_excedentaires' => 2, 'groupes_contradictoires' => 1,
            ]))->assertExitCode(1);

            self::assertEquals($avant, DB::table('esbtp_resultats')->orderBy('id')->get()->toArray());
        });
    }

    public function test_audit_periodes_detecte_alias_conflits_et_valeurs_inconnues_sans_ecrire(): void
    {
        $this->monterLaClasse();
        $a = $this->etudiantInscrit();
        $b = $this->etudiantInscrit();
        $matiere = $this->matiereConfiguree();
        $base = ['classe_id' => $this->classe->id, 'annee_universitaire_id' => $this->annee->id,
            'matiere_id' => $matiere->id, 'coefficient' => 2, 'moyenne' => 0];
        $this->avecResultatsLegacy(function () use ($base, $a, $b): void {
            foreach ([
                ['etudiant_id' => $a->id, 'periode' => 'semestre1'],
                ['etudiant_id' => $a->id, 'periode' => 'S-01', 'moyenne' => 13],
                ['etudiant_id' => $b->id, 'periode' => '2'],
                ['etudiant_id' => $b->id, 'periode' => 'année'],
                ['etudiant_id' => $b->id, 'periode' => 'hors-cursus'],
                ['etudiant_id' => $a->id, 'periode' => 'semestre1', 'archived_at' => now()],
                ['etudiant_id' => $a->id, 'periode' => '1', 'deleted_at' => now()],
            ] as $ligne) {
                DB::table('esbtp_resultats')->insert(array_replace($base, $ligne));
            }
            $avant = DB::table('esbtp_resultats')->orderBy('id')->get()->toArray();
            $this->artisan('resultats:audit-unicite', ['--annee' => (string) $this->annee->id, '--json' => true])->assertSuccessful();
            $this->artisan('resultats:audit-unicite', ['--annee' => (string) $this->annee->id, '--periodes' => true, '--json' => true])
                ->expectsOutput(json_encode([
                    'annee_universitaire_id' => (int) $this->annee->id, 'classe_id' => null,
                    'lignes_actives' => 5, 'lignes_non_canoniques' => 3, 'lignes_periode_inconnue' => 1,
                    'groupes_doublons_normalises' => 1, 'groupes_alias' => 1, 'groupes_contradictoires' => 1,
                ]))->assertExitCode(1);
            self::assertEquals($avant, DB::table('esbtp_resultats')->orderBy('id')->get()->toArray());
        });
    }

    public function test_audit_periodes_distingue_vide_et_perimetre_canonique(): void
    {
        $this->monterLaClasse();
        $args = ['--annee' => (string) $this->annee->id, '--classe' => (string) $this->classe->id, '--periodes' => true, '--json' => true];
        $rapport = ['annee_universitaire_id' => (int) $this->annee->id, 'classe_id' => (int) $this->classe->id,
            'lignes_actives' => 0, 'lignes_non_canoniques' => 0, 'lignes_periode_inconnue' => 0,
            'groupes_doublons_normalises' => 0, 'groupes_alias' => 0, 'groupes_contradictoires' => 0];
        $this->artisan('resultats:audit-unicite', $args)->expectsOutput(json_encode($rapport))->assertSuccessful();
        $eleve = $this->etudiantInscrit();
        ESBTPResultat::create([
            'etudiant_id' => $eleve->id, 'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id, 'matiere_id' => $this->matiereConfiguree()->id,
            'periode' => 'semestre1', 'moyenne' => 0, 'coefficient' => 2,
        ]);
        $this->artisan('resultats:audit-unicite', $args)
            ->expectsOutput(json_encode(array_replace($rapport, ['lignes_actives' => 1])))->assertSuccessful();
    }

    public function test_le_diagnostic_refuse_un_perimetre_invalide_et_accepte_un_perimetre_sans_doublon(): void
    {
        $this->monterLaClasse();
        $this->artisan('resultats:audit-unicite')->assertExitCode(2);
        $this->artisan('resultats:audit-unicite', ['--annee' => '0'])->assertExitCode(2);
        $this->artisan('resultats:audit-unicite', ['--annee' => (string) $this->annee->id, '--classe' => 'abc'])->assertExitCode(2);

        $etudiant = $this->etudiantInscrit();
        $matiere = $this->matiereConfiguree();
        ESBTPResultat::create([
            'etudiant_id' => $etudiant->id, 'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id, 'matiere_id' => $matiere->id,
            'periode' => 'semestre1', 'moyenne' => 0, 'coefficient' => 2,
        ]);
        $this->artisan('resultats:audit-unicite', ['--annee' => (string) $this->annee->id, '--json' => true])
            ->expectsOutput(json_encode([
                'annee_universitaire_id' => (int) $this->annee->id, 'classe_id' => null,
                'groupes_doublons' => 0, 'lignes_concernees' => 0,
                'lignes_excedentaires' => 0, 'groupes_contradictoires' => 0,
            ]))->assertSuccessful();
    }
}
