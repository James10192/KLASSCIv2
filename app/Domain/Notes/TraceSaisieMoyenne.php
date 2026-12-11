<?php

declare(strict_types=1);

namespace App\Domain\Notes;

use App\Models\ESBTPResultat;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Événements métier synchrones, distincts des audits CRUD. */
final class TraceSaisieMoyenne
{
    public static function etat(ESBTPResultat $resultat): array
    {
        return [
            'moyenne' => $resultat->moyenne === null ? null : (float) $resultat->moyenne,
            'coefficient' => (float) $resultat->coefficient,
        ];
    }

    public static function ligne(ESBTPResultat $resultat, ?array $avant, string $action, int $auteurId, string $canal, ?string $motif = null): ?array
    {
        if (DB::transactionLevel() === 0 || $auteurId <= 0
            || ! in_array($canal, ['cli', 'assistant', 'web_individuel', 'web_groupe', 'web_retrait'], true)
            || ! in_array($action, ['creee', 'modifiee', 'retiree'], true)) {
            throw new LogicException('Contexte de trace de moyenne invalide.');
        }
        $apres = $action === 'retiree' ? ['moyenne' => null, 'coefficient' => (float) $resultat->coefficient] : self::etat($resultat);
        if ($action === 'modifiee' && $avant === $apres) {
            return null;
        }
        $coordonnees = [
            'etudiant_id' => (int) $resultat->etudiant_id, 'classe_id' => (int) $resultat->classe_id,
            'annee_universitaire_id' => (int) $resultat->annee_universitaire_id,
            'periode' => $resultat->periode, 'matiere_id' => (int) $resultat->matiere_id,
        ];
        $instant = now();

        return [
            'user_type' => User::class, 'user_id' => $auteurId,
            'auditable_type' => ESBTPResultat::class, 'auditable_id' => $resultat->id,
            'event' => 'bts_saisie_manuelle', 'tags' => 'bts_saisie_manuelle',
            'old_values' => json_encode($coordonnees + ($avant ?? ['moyenne' => null, 'coefficient' => null]), JSON_THROW_ON_ERROR),
            'new_values' => json_encode($coordonnees + $apres + ['action' => $action,
                'canal' => $canal, 'motif_sha256' => $motif === null ? null : hash('sha256', trim($motif)), 'schema' => 1], JSON_THROW_ON_ERROR),
            'created_at' => $instant, 'updated_at' => $instant,
        ];
    }

    public static function enregistrer(array $traces): void
    {
        if ($traces !== [] && DB::transactionLevel() === 0) {
            throw new LogicException('Transaction de saisie obligatoire.');
        }
        foreach (array_chunk(array_values(array_filter($traces)), 40) as $lot) {
            DB::table('audits')->insert($lot);
        }
    }
}
