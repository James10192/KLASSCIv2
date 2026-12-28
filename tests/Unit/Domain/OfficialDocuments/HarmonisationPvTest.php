<?php

namespace Tests\Unit\Domain\OfficialDocuments;

use App\Domain\OfficialDocuments\Exceptions\JuryPvNotIssuableException;
use App\Domain\OfficialDocuments\Services\OfficialDocumentService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class HarmonisationPvTest extends OfficialDocumentDatabaseTestCase
{
    public function test_brouillon_bloque_le_pv_et_seule_empreinte_est_publiee(): void
    {
        (require database_path('migrations/2026_12_28_155443_create_lmd_harmonisations_tables.php'))->up();
        $jury = $this->seedIssuableJury();
        $lignes = DB::table('lmd_harmonisations');
        $lignes->insert([
            'jury_id' => $jury->id, 'etudiant_id' => 1, 'annee_universitaire_id' => 1,
            'classe_id' => 1, 'matiere_id' => 1, 'auteur_id' => 1, 'semestre' => 1,
            'composante' => 'cm', 'points' => 0.5, 'statut' => 'brouillon',
            'ligne' => '{"motif":"CONFIDENTIEL-83"}', 'resultat' => '{}', 'regles' => '{}',
        ]);
        try {
            app(OfficialDocumentService::class)->issueJuryPv($jury, User::findOrFail(1));
            self::fail('Le PV a été émis avec un brouillon.');
        } catch (JuryPvNotIssuableException $e) {
            self::assertNull($jury->fresh()->pv_genere_at);
        }
        $lignes->update(['statut' => 'valide', 'validateur_id' => 2]);
        $document = app(OfficialDocumentService::class)->issueJuryPv($jury, User::findOrFail(1));
        self::assertSame(1, $document->snapshot['harmonisation']['count']);
        self::assertSame(hash('sha256', $lignes->get()->toJson()), $document->snapshot['harmonisation']['digest']);
        self::assertStringNotContainsString('CONFIDENTIEL-83', json_encode($document->snapshot));
        self::assertStringStartsWith('%PDF-', Storage::disk('local')->get($document->path));
    }
}
