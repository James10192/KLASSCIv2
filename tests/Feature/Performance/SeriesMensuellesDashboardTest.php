<?php

namespace Tests\Feature\Performance;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Services\Dashboard\SeriesMensuellesInscriptions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeriesMensuellesDashboardTest extends TestCase
{
    use DatabaseTransactions;

    public function test_les_trois_series_preservent_le_calcul_et_le_perimetre_en_trois_requetes(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 31)->startOfDay());
        try {
            $annee = ESBTPAnneeUniversitaire::factory()->create();
            $autre = ESBTPAnneeUniversitaire::factory()->create();
            $vide = ESBTPAnneeUniversitaire::factory()->create();

            $this->inscrire($annee->id, '2025-10-01 00:00:00', null);
            $attente = $this->inscrire($annee->id, '2026-01-01 00:00:00', '2026-02-01');
            $mixte = $this->inscrire($annee->id, '2026-02-28 23:59:59', '2026-03-01');
            $rejet = $this->inscrire($annee->id, '2026-12-31 23:59:59', null);
            $supprimee = $this->inscrire($annee->id, '2026-12-01 00:00:00', '2026-12-02');
            DB::table('esbtp_inscriptions')->where('id', $supprimee->id)->update(['deleted_at' => now()]);
            $this->inscrire($autre->id, '2026-12-01 00:00:00', '2026-12-02');

            ESBTPPaiement::factory()->pour($attente)->enAttente()->create();
            ESBTPPaiement::factory()->pour($mixte)->enAttente()->create();
            ESBTPPaiement::factory()->pour($mixte)->create();
            ESBTPPaiement::factory()->pour($rejet)->create(['status' => 'rejeté']);

            foreach ([$annee->id, $autre->id, $vide->id, null] as $anneeId) {
                $attendu = $this->ancienCalcul($anneeId);
                $db = DB::connection();
                $db->flushQueryLog();
                $db->enableQueryLog();
                try {
                    $obtenu = app(SeriesMensuellesInscriptions::class)->pour($anneeId);
                    $requetes = $db->getQueryLog();
                } finally {
                    $db->disableQueryLog();
                    $db->flushQueryLog();
                }
                $this->assertSame($attendu, $obtenu);
                $this->assertCount(3, $requetes);
                $this->assertCount(12, $obtenu);
                if ($anneeId === $annee->id) {
                    $this->assertSame(2, $obtenu[11]['pending_payments']);
                    $this->assertSame(1, $obtenu[11]['inscriptions']);
                }
            }
        } finally {
            $this->travelBack();
        }
    }

    private function inscrire(int $annee, string $creation, ?string $validation): ESBTPInscription
    {
        $inscription = ESBTPInscription::factory()->create(['annee_universitaire_id' => $annee]);
        DB::table('esbtp_inscriptions')->where('id', $inscription->id)->update([
            'created_at' => $creation,
            'date_validation' => $validation,
        ]);

        return $inscription;
    }

    private function ancienCalcul(?int $anneeId): array
    {
        $base = ESBTPInscription::query()->when($anneeId !== null, fn ($q) => $q->where('annee_universitaire_id', $anneeId));
        $resultat = [];
        for ($i = 11; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $resultat[] = [
                'month' => $date->format('M'),
                'year' => $date->format('Y'),
                'students' => (clone $base)->where('workflow_step', 'etudiant_cree')
                    ->whereNotNull('date_validation')->whereYear('date_validation', $date->year)->whereMonth('date_validation', $date->month)->count(),
                'inscriptions' => (clone $base)->whereYear('created_at', $date->year)->whereMonth('created_at', $date->month)->count(),
                'pending_payments' => (clone $base)->where('created_at', '<=', $date->copy()->endOfMonth())
                    ->where(function ($q) {
                        $q->whereDoesntHave('paiements')
                            ->orWhereHas('paiements', fn ($p) => $p->where('status', 'en_attente'), '>', 0)
                            ->whereDoesntHave('paiements', fn ($p) => $p->whereIn('status', ['validé', 'validated', 'payé', 'paid']));
                    })->count(),
            ];
        }

        return $resultat;
    }
}
